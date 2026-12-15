<?php
namespace DynamicFilterSEOBridge\SEO;

require_once dirname( __DIR__ ) . '/Runtime/RuntimeQueryBindingResolver.php';
require_once dirname( __DIR__ ) . '/Identifiers/QueryId.php';

use DynamicFilterSEOBridge\Identifiers\QueryId;
use DynamicFilterSEOBridge\JetEngine\QueryIdentityResolver;
use DynamicFilterSEOBridge\Runtime\RuntimeQueryBindingResolver;

final class JetEngineResultCountAdapter {
    private $bindingResolver;

    public function __construct( $resolver = null ) {
        if ( $resolver instanceof RuntimeQueryBindingResolver ) { $this->bindingResolver = $resolver; }
        elseif ( $resolver instanceof QueryIdentityResolver ) { $this->bindingResolver = new RuntimeQueryBindingResolver( null, $resolver ); }
        else { $this->bindingResolver = new RuntimeQueryBindingResolver(); }
    }

    public function capable(): bool {
        if ( ! function_exists( 'jet_smart_filters' ) || ! $this->bindingResolver->capable() ) { return false; }
        $jsf = jet_smart_filters();
        return is_object( $jsf ) && isset( $jsf->query ) && is_object( $jsf->query ) && method_exists( $jsf->query, 'get_query_from_request' );
    }

    public function resolve( array $context ): array {
        // A synthetic candidate URI is not the live JetSmartFilters request.
        // PublicationRegistry obtains its exact count from the native
        // Query Builder background probe, not ambient request arguments.
        if ( ! empty( $context['synthetic'] ) || 'synthetic_uri' === ( $context['evidence_origin'] ?? '' ) ) {
            return $this->unavailable( 'synthetic_uri_has_no_live_filtered_request' );
        }
        if ( ! function_exists( 'jet_smart_filters' ) ) { return $this->unavailable( 'jet_smart_filters_unavailable' ); }
        $jsf = jet_smart_filters();
        if ( ! is_object( $jsf ) || ! isset( $jsf->query ) || ! is_object( $jsf->query ) || ! method_exists( $jsf->query, 'get_query_from_request' ) ) {
            return $this->unavailable( 'filtered_request_runtime_unavailable' );
        }
        $filtered = $jsf->query->get_query_from_request();
        if ( ! is_array( $filtered ) || empty( $filtered ) ) { return $this->unavailable( 'filtered_request_unavailable' ); }
        if ( ! empty( $context['multi_value_filters'] ) && ! $this->matchesNativeMultiTermRequest( $context, $filtered ) ) {
            return $this->unavailable( 'multi_value_url_native_state_mismatch' );
        }
        return $this->resolveFilteredQuery( $context, $filtered );
    }

    /** Only a complete observed native request may supply a direct multi-term count. */
    private function matchesNativeMultiTermRequest( array $context, array $filtered ): bool {
        if ( empty( $context['provider_server_observed'] ) || empty( $context['provider_observation_matches_url'] )
            || empty( $context['scope_valid'] ) || empty( $context['runtime_ready'] )
            || ! empty( $context['malformed'] ) || ! empty( $context['unknown_filters'] )
            || ! empty( $context['missing_terms'] ) || ! empty( $context['translation_fallback'] )
            || ! empty( $context['unsupported_query_params'] ) ) { return false; }
        // Do not silently omit unsupported date, meta, search or other query clauses.
        if ( array_diff( array_keys( $filtered ), array( 'jet_smart_filters', 'suppress_filters', 'tax_query' ) ) ) { return false; }
        if ( ! array_key_exists( 'suppress_filters', $filtered ) || false !== $filtered['suppress_filters'] ) { return false; }
        if ( ( $filtered['jet_smart_filters'] ?? '' ) !== ( $context['provider'] ?? '' ) . '/' . ( $context['query_id'] ?? '' ) ) { return false; }
        $clauses = $filtered['tax_query'] ?? array();
        if ( ! is_array( $clauses ) || strtoupper( (string) ( $clauses['relation'] ?? 'AND' ) ) !== 'AND' ) { return false; }
        unset( $clauses['relation'] );
        $expected = (array) ( $context['filter_values'] ?? array() );
        if ( ( ! $expected && empty($context['commerce_date_params']) ) || count( $clauses ) !== count( $expected ) ) { return false; }
        $seen = array();
        foreach ( $clauses as $clause ) {
            if ( ! is_array( $clause ) || array_diff( array_keys( $clause ), array( 'taxonomy', 'field', 'terms', 'operator', 'include_children' ) ) ) { return false; }
            $tax = (string) ( $clause['taxonomy'] ?? '' );
            if ( isset( $seen[$tax] ) || ! isset( $expected[$tax] ) || 'term_id' !== ( $clause['field'] ?? '' ) ) { return false; }
            $operator = (string) ( $context['filter_operators'][$tax] ?? 'IN' );
            if ( ! in_array( $operator, array( 'AND', 'IN' ), true ) || $operator !== strtoupper( (string) ( $clause['operator'] ?? 'IN' ) )
                || ( 'AND' !== $operator ) !== (bool) ( $clause['include_children'] ?? true ) ) { return false; }
            $role = (string) ( $context['taxonomy_roles'][$tax] ?? '' );
            $terms = (array) ( $context['term_sets'][$role] ?? array() );
            $ids = array(); $slugs = array();
            foreach ( $terms as $term ) {
                if ( ( $term['taxonomy'] ?? '' ) !== $tax || empty( $term['term_id'] ) || empty( $term['slug'] ) ) { return false; }
                $ids[] = (int) $term['term_id']; $slugs[] = (string) $term['slug'];
            }
            $wanted = array_values( (array) $expected[$tax] );
            sort( $wanted, SORT_STRING ); sort( $slugs, SORT_STRING );
            if ( $wanted !== $slugs ) { return false; }
            $nativeIds = (array) ( $clause['terms'] ?? array() );
            foreach ( $nativeIds as $id ) { if ( ! is_scalar( $id ) || ! ctype_digit( (string) $id ) || (int) $id < 1 ) { return false; } }
            $nativeIds = array_map( 'intval', $nativeIds );
            sort( $ids, SORT_NUMERIC ); sort( $nativeIds, SORT_NUMERIC );
            if ( ! $ids || $ids !== $nativeIds ) { return false; }
            $seen[$tax] = true;
        }
        return count( $seen ) === count( $expected );
    }

    /** Explicit presentation-only Commerce count, using native Query Builder. */
    public function resolveCommerceDate( array $context, ?array $filtered = null ): array {
        if ( empty( $context['commerce_date_params'] ) || ! empty( $context['synthetic'] )
            || empty( $context['scope_valid'] ) || empty( $context['runtime_ready'] )
            || ! empty( $context['malformed'] ) || ! empty( $context['unknown_filters'] )
            || ! empty( $context['missing_terms'] ) || ! empty( $context['translation_fallback'] ) ) {
            return $this->unavailable( 'commerce_date_state_unqualified' );
        }
        $legacy = isset( $context['commerce_date_params']['legacy_archive_date'] );
        $direct = null === $filtered;
        $projectionContext = $context;
        if ( $direct ) {
            if ( ! $this->capable() || empty( $context['provider_server_observed'] ) ) { return $this->unavailable( 'commerce_date_native_provider_unavailable' ); }
            $filtered = jet_smart_filters()->query->get_query_from_request();
            if ( ! is_array( $filtered ) ) { return $this->unavailable( 'commerce_date_native_state_mismatch' ); }
            if ( $legacy ) {
                if ( empty( $filtered['meta_query'] ) || ! is_array( $filtered['meta_query'] ) ) { return $this->unavailable( 'commerce_date_native_meta_unavailable' ); }
                $projectionContext['commerce_native_meta_query'] = $filtered['meta_query'];
            }
        } elseif ( empty( $context['ajax_only'] ) || empty( $context['provider_observation_matches_state'] )
            || array_diff( array_keys( $filtered ), array( 'tax_query' ) )
            || array_diff( (array) ( $context['unsupported_filter_props'] ?? array() ), array( 'commerce_date_intent_unqualified' ) ) ) {
            return $this->unavailable( 'commerce_date_ajax_state_mismatch' );
        }
        if ( ! function_exists( 'apply_filters' ) ) { return $this->unavailable( 'commerce_date_provider_unavailable' ); }
        $projection = apply_filters( 'dfsb_commerce_date_count_projection', null, $projectionContext );
        if ( ! is_array( $projection ) || ( $projection['contract'] ?? '' ) !== 'mad4b.date-count-projection.v1'
            || ( $projection['language'] ?? null ) !== ( $context['language'] ?? null )
            || false !== ( $projection['authorizing'] ?? null ) || false !== ( $projection['booking_authorized'] ?? null )
            || ! is_array( $projection['post_ids'] ?? null ) ) { return $this->unavailable( 'commerce_date_provider_unavailable' ); }
        if ( $direct ) {
            $exact = $context;
            $exact['unsupported_query_params'] = array_diff_key( (array) ( $context['unsupported_query_params'] ?? array() ), $context['commerce_date_params'] );
            if ( $legacy ) {
                if ( true !== ( $projection['native_meta_consumed'] ?? null ) ) { return $this->unavailable( 'commerce_date_native_meta_unqualified' ); }
                unset( $filtered['meta_query'], $exact['unsupported_query_params']['native_meta'] );
            }
            if ( ! $this->matchesNativeMultiTermRequest( $exact, $filtered ) ) { return $this->unavailable( 'commerce_date_native_state_mismatch' ); }
        }
        $ids = array();
        foreach ( $projection['post_ids'] as $id ) {
            if ( ! is_int( $id ) || $id < 1 ) { return $this->unavailable( 'commerce_date_projection_invalid' ); }
            $ids[] = $id;
        }
        $filtered['post__in'] = $ids ? array_values( array_unique( $ids ) ) : array( PHP_INT_MAX );
        $result = $this->resolveFilteredQuery( $context, $filtered );
        if ( ! empty( $result['authoritative'] ) ) { $result['detail'] = 'commerce_date_projected_query_count'; }
        return $result;
    }

    public function resolveFilteredQuery( array $context, array $filtered ): array {
        $provider = sanitize_key( (string) ( $context['provider'] ?? '' ) );
        if ( 'jet-engine' !== $provider ) { return $this->unavailable( 'unsupported_provider' ); }
        $providerMatched = ! empty( $context['provider_observation_matches_url'] ) || ! empty( $context['provider_observation_matches_state'] );
        if ( ! $providerMatched ) { return $this->unavailable( 'provider_mismatch' ); }
        $providerQueryId = QueryId::normalize( $context['query_id'] ?? '' );
        if ( '' === $providerQueryId ) { return $this->unavailable( 'missing_query_id' ); }
        if ( empty( $filtered ) ) { return $this->unavailable( 'filtered_request_unavailable', $providerQueryId ); }

        $binding = $this->bindingResolver->resolve( $provider, $providerQueryId, (array) ( $context['profile'] ?? array() ) );
        $customId = (string) ( $binding['query_builder_custom_query_id'] ?? '' );
        $internalId = (string) ( $binding['query_builder_internal_id'] ?? '' );
        if ( empty( $binding['resolved'] ) || ! is_object( $binding['query'] ?? null ) ) {
            return $this->unavailable( (string) ( $binding['reason'] ?? 'query_identity_inventory_unavailable' ), $providerQueryId, $customId, $internalId );
        }
        $query = $binding['query'];
        if ( ! method_exists( $query, 'setup_query' ) || ! method_exists( $query, 'set_filtered_prop' ) || ! method_exists( $query, 'get_items_total_count' ) ) {
            return $this->unavailable( 'query_builder_query_unavailable', $providerQueryId, $customId, $internalId );
        }
        try {
            $query = clone $query;
            $query->setup_query();
            foreach ( $filtered as $prop => $value ) {
                $prop = preg_replace( '/[^A-Za-z0-9_\-]/', '', (string) $prop );
                if ( '' === $prop ) { continue; }
                $query->set_filtered_prop( $prop, $value );
            }
            // JetEngine can retain a saved OR relation between taxonomies
            // even when JetSmartFilters' live multi-facet provider runs AND.
            // Respect explicit OR evidence; otherwise keep the filtered query
            // count aligned with the provider's intersection semantics.
            $taxQuery = is_array( $filtered['tax_query'] ?? null ) ? $filtered['tax_query'] : array();
            $taxNames = array();
            foreach ( $taxQuery as $clause ) {
                if ( is_array( $clause ) && ! empty( $clause['taxonomy'] ) ) {
                    $taxNames[ sanitize_key( (string) $clause['taxonomy'] ) ] = true;
                }
            }
            $relation = strtoupper( (string) ( $taxQuery['relation'] ?? 'AND' ) );
            if ( count( $taxNames ) > 1 && 'AND' === $relation ) {
                $query->set_filtered_prop( 'tax_query_relation', 'and' );
            }
            $count = $query->get_items_total_count();
            if ( ! is_numeric( $count ) ) { return $this->unavailable( 'non_numeric_count', $providerQueryId, $customId, $internalId ); }
            return array(
                'count'=>max(0,(int)$count), 'source'=>'jet_engine_query_builder', 'authoritative'=>true,
                'detail'=>!empty($context['ajax_only'])?'ajax_filtered_query_builder_count':'filtered_query_builder_count',
                'provider_query_id'=>$providerQueryId, 'custom_query_id'=>$customId, 'query_builder_custom_query_id'=>$customId,
                'internal_query_id'=>$internalId, 'binding_source'=>(string)($binding['source']??'unavailable'), 'query_identity_source'=>(string)($binding['identity_source']??'unavailable')
            );
        } catch ( \Throwable $e ) { return $this->unavailable( 'adapter_exception', $providerQueryId, $customId, $internalId ); }
    }

    private function unavailable( string $detail = 'unavailable', string $providerQueryId = '', string $customQueryId = '', string $internalQueryId = '' ): array {
        return array(
            'count'=>null, 'source'=>'unavailable', 'authoritative'=>false, 'detail'=>$detail,
            'provider_query_id'=>$providerQueryId, 'custom_query_id'=>$customQueryId, 'query_builder_custom_query_id'=>$customQueryId, 'internal_query_id'=>$internalQueryId
        );
    }
}
