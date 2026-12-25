<?php
namespace DynamicFilterSEOBridge\JetSmartFilters;

require_once dirname( __DIR__ ) . '/Identifiers/QueryId.php';

use DynamicFilterSEOBridge\Identifiers\QueryId;

final class FilterUrlParser {
	private $allowedTaxonomies;
	private $allowedQueryParams;
	private $trackingQueryParams;
	private $managedResolver;

	public function __construct( array $allowedTaxonomies = array(), array $allowedQueryParams = array(), array $trackingQueryParams = array(), ?callable $managedResolver = null ) {
		$this->managedResolver = $managedResolver;
		$this->allowedTaxonomies = array_values( array_unique( array_filter( array_map( 'sanitize_key', $allowedTaxonomies ) ) ) );
		$this->allowedQueryParams = array_values( array_filter( array_map( 'sanitize_key', $allowedQueryParams ) ) );
		$this->trackingQueryParams = $trackingQueryParams ?: array( 'gclid', 'fbclid', 'msclkid' );
	}

	public function parse( ?string $uri = null ): array {
		if ( null === $uri ) {
			$uri = isset( $_SERVER['REQUEST_URI'] ) ? wp_unslash( (string) $_SERVER['REQUEST_URI'] ) : '';
		}
		if ($this->managedResolver) {
			$technical = call_user_func($this->managedResolver, $uri);
			if (is_string($technical) && '' !== $technical) $uri = $technical;
		}
		$path = parse_url( $uri, PHP_URL_PATH );
		$path = is_string( $path ) ? rawurldecode( $path ) : '';
		$queryString = parse_url( $uri, PHP_URL_QUERY );
		$query = array();
		if ( is_string( $queryString ) && '' !== $queryString ) { parse_str( $queryString, $query ); }
		$queryState = $this->classifyQueryParams( $query );
		$empty = array_merge( array(
			'active' => false, 'request_path' => $path, 'archive_path' => '', 'archive' => '', 'provider' => '', 'query_id' => '',
			'filters' => array(), 'filter_values' => array(), 'filter_operators' => array(), 'native_route_segments' => array(), 'multi_value_filters' => array(), 'unknown_filters' => array(), 'malformed' => array(), 'duplicates' => array(),
		), $queryState );

		$jsfPos = strpos( $path, '/jsf/' );
		if ( false === $jsfPos ) { return $empty; }

		$archivePath = '/' . trim( substr( $path, 0, $jsfPos ), '/' ) . '/';
		$archiveBits = array_values( array_filter( explode( '/', trim( $archivePath, '/' ) ), 'strlen' ) );
		$archive = $archiveBits ? (string) end( $archiveBits ) : '';
		$segments = explode( '/', trim( substr( $path, $jsfPos + strlen( '/jsf/' ) ), '/' ) );
		$providerRaw = (string) array_shift( $segments );
		$provider = '';
		$queryId = '';
		if ( preg_match( '/^[A-Za-z0-9_-]+:[A-Za-z0-9_-]+$/D', $providerRaw ) ) {
			$parts = explode( ':', $providerRaw, 2 );
			$provider = sanitize_key( $parts[0] );
			$queryId = QueryId::normalize( $parts[1] );
		}
		$filters = array(); $values = array(); $operators = array(); $multi = array(); $unknown = array(); $malformed = array(); $duplicates = array();
		$nativeSegments = array(); $taxString = ''; $seenSegments = array();
		// Separate native route segments instead of treating dates or page
		// numbers as taxonomy slugs. Non-tax state stays non-authorizing.
		if ( count( $segments ) % 2 || count( $segments ) > 16 ) { $malformed[] = 'native_route_segments_invalid'; }
		for ( $i = 0; $i + 1 < count( $segments ); $i += 2 ) {
			$key = $segments[$i]; $value = $segments[$i+1];
			if ( ! in_array( $key, array( 'tax','meta','date','sort','alphabet','_s','search','pagenum','plain_query' ), true )
				|| '' === $value || strlen( $value ) > 2000 ) { $malformed[] = 'native_route_segment_invalid'; continue; }
			if ( 'meta' !== $key && isset( $seenSegments[$key] ) ) { $malformed[] = 'native_route_segment_duplicate:' . $key; continue; }
			$seenSegments[$key] = true;
			if ( 'tax' === $key ) { $taxString = $value; continue; }
			if ( 'pagenum' === $key ) {
				if ( ! preg_match( '/^[1-9][0-9]{0,3}$/D', $value ) ) { $malformed[] = 'native_page_invalid'; continue; }
				$queryState['pagination_page'] = max( $queryState['pagination_page'], (int) $value );
			}
			$nativeSegments[] = array( 'kind'=>$key, 'value'=>$value );
			$queryState['unsupported_query_params']['native_' . $key] = 'native_path_state';
		}
		$pairs = '' !== $taxString ? explode( ';', $taxString ) : array();
		if ( '' === $provider ) { $malformed[] = 'missing_provider'; }
		if ( '' === $queryId ) { $malformed[] = 'missing_or_invalid_query_id'; }
		$allowed = $this->allowedTaxonomies();
		foreach ( $pairs as $pair ) {
			$pair = trim( $pair );
			if ( '' === $pair ) { continue; }
			if ( false === strpos( $pair, ':' ) ) { $malformed[] = sanitize_text_field( $pair ); continue; }
			list( $taxonomyRaw, $slugRaw ) = explode( ':', $pair, 2 );
			$taxonomy = sanitize_key( $taxonomyRaw );
			// JetSmartFilters uses comma-separated terms, optionally ending
			// with operator_AND or operator_IN. Never treat a marker as a slug.
			$items = explode( ',', $slugRaw );
			$operator = 'IN';
			$last = end( $items );
			if ( in_array( $last, array( 'operator_AND', 'operator_IN' ), true ) ) {
				$operator = substr( array_pop( $items ), strlen( 'operator_' ) );
			}
			if ( ! $items || count( $items ) > 20 || ( strlen( $slugRaw ) > 500 ) ) {
				$malformed[] = 'term_list_invalid:' . $taxonomy; continue;
			}
			$slugs = array();
			foreach ( $items as $item ) {
				if ( '' === trim( $item ) || preg_match( '/[\+|\/:]/', $item ) || 0 === stripos( $item, 'operator_' ) ) {
					$malformed[] = 'term_list_invalid:' . $taxonomy; continue 2;
				}
				$slug = sanitize_title( $item );
				if ( '' === $slug ) { $malformed[] = 'term_list_invalid:' . $taxonomy; continue 2; }
				$slugs[] = $slug;
			}
			$slugs = array_values( array_unique( $slugs ) );
			$slug = $slugs[0];
			if ( '' === $taxonomy ) { $malformed[] = sanitize_text_field( $pair ); continue; }
			if ( isset( $filters[ $taxonomy ] ) || isset( $unknown[ $taxonomy ] ) ) {
				$duplicates[ $taxonomy ] = $slug; $malformed[] = 'duplicate:' . $taxonomy; continue;
			}
			if ( ! in_array( $taxonomy, $allowed, true ) ) { $unknown[ $taxonomy ] = $slug; continue; }
			$filters[ $taxonomy ] = $slug;
			$values[ $taxonomy ] = $slugs;
			$operators[ $taxonomy ] = $operator;
			if ( count( $slugs ) > 1 ) { $multi[] = $taxonomy; }
		}

		return array_merge( array(
			'active' => '' !== $provider && '' !== $queryId,
			'request_path' => $path,
			'archive_path' => $archivePath,
			'archive' => sanitize_title( $archive ),
			'provider' => $provider,
			'query_id' => $queryId,
			'filters' => $filters,
			'filter_values' => $values,
			'filter_operators' => $operators,
			'native_route_segments' => $nativeSegments,
			'multi_value_filters' => $multi,
			'unknown_filters' => $unknown,
			'malformed' => array_values( array_unique( $malformed ) ),
			'duplicates' => $duplicates,
		), $queryState );
	}

	private function classifyQueryParams( array $query ): array {
		$tracking = array(); $allowed = array(); $unsupported = array(); $paginationPage = 1;
		foreach ( $query as $rawKey => $value ) {
			$key = sanitize_key( (string) $rawKey );
			if ( '' === $key ) { continue; }
			if ( 0 === strpos( $key, 'utm_' ) || in_array( $key, $this->trackingQueryParams, true ) ) { $tracking[ $key ] = $value; continue; }
			if ( in_array( $key, array( 'paged', 'page' ), true ) ) {
				$page = is_numeric( $value ) ? max( 1, (int) $value ) : 1;
				$paginationPage = max( $paginationPage, $page );
				if ( $page > 1 ) { $unsupported[ $key ] = $value; }
				continue;
			}
			if ( in_array( $key, $this->allowedQueryParams, true ) && is_scalar( $value ) ) { $allowed[ $key ] = sanitize_text_field( (string) $value ); continue; }
			$unsupported[ $key ] = is_scalar( $value ) ? sanitize_text_field( (string) $value ) : '[complex]';
		}
		ksort( $allowed ); ksort( $tracking ); ksort( $unsupported );
		return array(
			'query_params' => $query,
			'canonical_query_params' => $allowed,
			'tracking_query_params' => $tracking,
			'unsupported_query_params' => $unsupported,
			'pagination_page' => $paginationPage,
		);
	}

	private function allowedTaxonomies(): array {
		$allowed = function_exists( 'apply_filters' ) ? apply_filters( 'etg_filter_seo_allowed_taxonomies', $this->allowedTaxonomies ) : $this->allowedTaxonomies;
		if ( function_exists( 'apply_filters' ) ) {
			$allowed = apply_filters( 'dfsb_filter_seo_allowed_taxonomies', $allowed );
		}
		return array_values( array_filter( array_map( 'sanitize_key', (array) $allowed ) ) );
	}
}
