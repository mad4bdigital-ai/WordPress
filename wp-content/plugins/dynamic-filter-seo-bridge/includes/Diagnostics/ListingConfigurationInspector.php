<?php
namespace DynamicFilterSEOBridge\Diagnostics;

require_once dirname( __DIR__ ) . '/Identifiers/QueryId.php';

use DynamicFilterSEOBridge\Identifiers\QueryId;

final class ListingConfigurationInspector {
    const CONTRACT = 'etg.dfsb.elementor-listing-configuration-inspection.v1';
    const MAX_TEMPLATES = 50;
    const MAX_ELEMENTS = 5000;
    const MAX_DRIFT = 100;

    private $templateMemoryCache = array();
    private $listingMemoryCache = array();

    public function inspectRoute( string $providerQueryId, array $topology, array $taxonomies ): array {
        $providerQueryId = QueryId::normalize( $providerQueryId );
        $base = array(
            'contract' => self::CONTRACT,
            'authorizing' => false,
            'read_only' => true,
            'profile_mutation' => false,
            'available' => false,
            'source' => 'elementor_saved_configuration_unavailable',
            'provider_query_id' => $providerQueryId,
            'templates_scanned' => 0,
            'elements_scanned' => 0,
            'truncated' => false,
            'drift_count' => 0,
            'drift' => array(),
        );
        $shared = array_key_exists( 'listing_documents', $topology );
        if ( '' === $providerQueryId || ( ! $shared && ! function_exists( 'get_post_meta' ) ) ) { return $base; }
        if ( $shared && ( ! is_array( $topology['listing_documents'] ) || empty( $topology['available'] ) || ! empty( $topology['truncated'] ) ) ) {
            $base['truncated'] = true;
            return $base;
        }

        $bindings = array();
        foreach ( (array) ( $topology['bindings'] ?? array() ) as $binding ) {
            if ( ! is_array( $binding ) || 'jet-engine' !== sanitize_key( (string) ( $binding['provider'] ?? '' ) ) ) { continue; }
            if ( $providerQueryId !== QueryId::normalize( $binding['provider_query_id'] ?? '' ) ) { continue; }
            if ( 'verified' !== (string) ( $binding['status'] ?? '' ) ) { continue; }
            $bindings[] = $binding;
        }
        if ( ! $bindings ) {
            $base['available'] = ! empty( $topology['available'] );
            $base['source'] = 'verified_listing_binding_not_observed';
            return $base;
        }

        $expectedPostTypes = array();
        $templateIds = array();
        foreach ( $bindings as $binding ) {
            $expectedPostTypes = array_merge( $expectedPostTypes, $this->cleanKeys( (array) ( $binding['post_types'] ?? array() ) ) );
            foreach ( (array) ( $binding['template_ids'] ?? array() ) as $templateId ) {
                $templateId = absint( $templateId );
                if ( $templateId ) { $templateIds[$templateId] = true; }
            }
        }
        $expectedPostTypes = array_values( array_unique( $expectedPostTypes ) );
        sort( $expectedPostTypes, SORT_STRING );
        $templateIds = array_keys($templateIds);
        sort( $templateIds, SORT_NUMERIC );
        if ( ! $templateIds || ! $expectedPostTypes ) {
            $base['available'] = true;
            $base['source'] = 'verified_listing_binding_incomplete';
            return $base;
        }

        $drift = array();
        $elementsScanned = 0;
        $truncated = false;
        $templatesScanned = 0;
        foreach ( $templateIds as $templateId ) {
            $sources = null;
            if ( $shared ) {
                $document = $topology['listing_documents'][$templateId] ?? null;
                if ( ! is_array( $document ) || ! is_array( $document['nodes'] ?? null ) || ! is_array( $document['sources'] ?? null ) || ! is_int( $document['elements_scanned'] ?? null ) ) { $truncated = true; continue; }
                $raw = $document['nodes'];
                $sources = $document['sources'];
            } else {
                $raw = $this->templateData( $templateId );
                if ( ! $raw ) { $truncated = true; continue; }
            }
            $templatesScanned++;
            $walked = 0;
            $this->walk(
                $raw,
                $templateId,
                $providerQueryId,
                $expectedPostTypes,
                $taxonomies,
                $drift,
                $walked,
                $truncated,
                $sources
            );
            $elementsScanned += $shared ? $document['elements_scanned'] : $walked;
        }

        usort( $drift, static function ( $a, $b ) {
            $ak = sprintf( '%010d|%s|%s|%s|%010d', (int) ( $a['template_id'] ?? 0 ), (string) ( $a['node_id'] ?? '' ), (string) ( $a['reason'] ?? '' ), (string) ( $a['taxonomy'] ?? '' ), (int) ( $a['listing_id'] ?? 0 ) );
            $bk = sprintf( '%010d|%s|%s|%s|%010d', (int) ( $b['template_id'] ?? 0 ), (string) ( $b['node_id'] ?? '' ), (string) ( $b['reason'] ?? '' ), (string) ( $b['taxonomy'] ?? '' ), (int) ( $b['listing_id'] ?? 0 ) );
            return strcmp( $ak, $bk );
        } );

        return array(
            'contract' => self::CONTRACT,
            'authorizing' => false,
            'read_only' => true,
            'profile_mutation' => false,
            'available' => true,
            'source' => $shared ? 'shared_topology_listing_documents' : 'elementor_library_elementor_data_via_verified_topology_binding',
            'provider_query_id' => $providerQueryId,
            'expected_post_types' => $expectedPostTypes,
            'templates_scanned' => $templatesScanned,
            'elements_scanned' => $elementsScanned,
            'truncated' => $truncated,
            'drift_count' => count( $drift ),
            'drift' => $drift,
        );
    }

    /** Persist only the observations required by route inspection, never the full Elementor document. */
    public function scanDocument( array $nodes ): array {
        $record = array( 'elements_scanned' => 0, 'nodes' => array(), 'sources' => array() );
        $this->collectDocument( $nodes, $record );
        return $record;
    }

    private function collectDocument( array $nodes, array &$record ): void {
        foreach ( $nodes as $node ) {
            if ( ! is_array( $node ) ) { continue; }
            $record['elements_scanned']++;
            $settings = is_array( $node['settings'] ?? null ) ? $node['settings'] : array();
            $provider = QueryId::normalize( $settings['_element_id'] ?? '' );
            if ( 'jet-listing-grid' === sanitize_key( (string) ( $node['widgetType'] ?? '' ) ) && '' !== $provider
                && ! empty( $settings['custom_query'] ) && in_array( strtolower( trim( (string) $settings['custom_query'] ) ), array( '1', 'yes', 'true', 'on' ), true ) ) {
                $id = $this->listingId( $settings );
                $taxonomies = array();
                foreach ( $this->localTaxonomies( (array) ( $settings['posts_query'] ?? array() ) ) as $taxonomy ) {
                    $taxonomies[] = array( 'type' => 'tax_query', 'tax_query_taxonomy' => $taxonomy );
                }
                $record['nodes'][] = array(
                    'id' => sanitize_text_field( (string) ( $node['id'] ?? '' ) ),
                    'widgetType' => 'jet-listing-grid',
                    'settings' => array( '_element_id' => $provider, 'custom_query' => 'yes',
                        'custom_post_types' => $this->cleanKeys( (array) ( $settings['custom_post_types'] ?? array() ) ),
                        'posts_query' => $taxonomies, 'listing_id' => $id ),
                );
                if ( $id && ! array_key_exists( $id, $record['sources'] ) ) {
                    $data = $this->listingData( $id );
                    $record['sources'][$id] = array( 'source' => sanitize_key( (string) ( $data['source'] ?? '' ) ),
                        'post_type' => $this->cleanKeys( (array) ( $data['post_type'] ?? array() ) ) );
                }
            }
            if ( is_array( $node['elements'] ?? null ) ) { $this->collectDocument( $node['elements'], $record ); }
        }
    }

    private function walk( array $nodes, int $templateId, string $providerQueryId, array $expectedPostTypes, array $taxonomies, array &$drift, int &$elementsScanned, bool &$truncated, ?array $listingSources = null ): void {
        foreach ( $nodes as $node ) {
            if ( ! is_array( $node ) ) { continue; }
            $elementsScanned++;
            $settings = isset( $node['settings'] ) && is_array( $node['settings'] ) ? $node['settings'] : array();
            $widgetType = sanitize_key( (string) ( $node['widgetType'] ?? '' ) );
            $nodeId = sanitize_text_field( (string) ( $node['id'] ?? '' ) );
            $observedProvider = QueryId::normalize( $settings['_element_id'] ?? '' );
            $customQueryEnabled = ! empty( $settings['custom_query'] ) && in_array( strtolower( trim( (string) $settings['custom_query'] ) ), array( '1', 'yes', 'true', 'on' ), true );

            if ( 'jet-listing-grid' === $widgetType && $customQueryEnabled && $providerQueryId === $observedProvider ) {
                $localPostTypes = $this->cleanKeys( (array) ( $settings['custom_post_types'] ?? array() ) );
                if ( $localPostTypes && $localPostTypes !== $expectedPostTypes ) {
                    $drift[] = array(
                        'status' => 'drift',
                        'reason' => 'listing_custom_post_type_mismatch',
                        'severity_hint' => 'blocking',
                        'template_id' => $templateId,
                        'node_id' => $nodeId,
                        'widget_type' => $widgetType,
                        'provider_query_id' => $providerQueryId,
                        'expected_post_types' => $expectedPostTypes,
                        'observed_local_post_types' => $localPostTypes,
                        'authorizing' => false,
                    );
                }

                foreach ( $this->localTaxonomies( (array) ( $settings['posts_query'] ?? array() ) ) as $taxonomy ) {
                    if ( ! isset( $taxonomies[$taxonomy] ) || ! is_array( $taxonomies[$taxonomy] ) ) {
                        $drift[] = array(
                            'status' => 'review',
                            'reason' => 'listing_taxonomy_authority_unresolved',
                            'severity_hint' => 'warning',
                            'template_id' => $templateId,
                            'node_id' => $nodeId,
                            'widget_type' => $widgetType,
                            'provider_query_id' => $providerQueryId,
                            'taxonomy' => $taxonomy,
                            'expected_post_types' => $expectedPostTypes,
                            'authorizing' => false,
                        );
                        continue;
                    }
                    $objectTypes = $this->cleanKeys( (array) ( $taxonomies[$taxonomy]['object_type'] ?? array() ) );
                    if ( $objectTypes && ! array_intersect( $expectedPostTypes, $objectTypes ) ) {
                        $drift[] = array(
                            'status' => 'drift',
                            'reason' => 'listing_taxonomy_post_type_mismatch',
                            'severity_hint' => 'blocking',
                            'template_id' => $templateId,
                            'node_id' => $nodeId,
                            'widget_type' => $widgetType,
                            'provider_query_id' => $providerQueryId,
                            'taxonomy' => $taxonomy,
                            'taxonomy_object_types' => $objectTypes,
                            'expected_post_types' => $expectedPostTypes,
                            'authorizing' => false,
                        );
                    }
                }

                $listingId = $this->listingId( $settings );
                if ( $listingId ) {
                    $listingData = null === $listingSources ? $this->listingData( $listingId ) : ( $listingSources[$listingId] ?? array() );
                    if ( null !== $listingSources && ! array_key_exists( $listingId, $listingSources ) ) { $truncated = true; }
                    $source = sanitize_key( (string) ( $listingData['source'] ?? '' ) );
                    $listingPostTypes = 'posts' === $source ? $this->cleanKeys( (array) ( $listingData['post_type'] ?? array() ) ) : array();
                    if ( $listingPostTypes && $listingPostTypes !== $expectedPostTypes ) {
                        $drift[] = array(
                            'status' => 'review',
                            'reason' => 'listing_item_source_post_type_mismatch',
                            'severity_hint' => 'warning',
                            'template_id' => $templateId,
                            'node_id' => $nodeId,
                            'widget_type' => $widgetType,
                            'listing_id' => $listingId,
                            'provider_query_id' => $providerQueryId,
                            'expected_post_types' => $expectedPostTypes,
                            'observed_listing_source_post_types' => $listingPostTypes,
                            'listing_source' => $source,
                            'source_meta_key' => '_listing_data',
                            'authorizing' => false,
                        );
                    }
                }
            }

            if ( isset( $node['elements'] ) && is_array( $node['elements'] ) ) {
                $this->walk( $node['elements'], $templateId, $providerQueryId, $expectedPostTypes, $taxonomies, $drift, $elementsScanned, $truncated, $listingSources );
            }
        }
    }

    private function templateData( int $templateId ): array {
        if ( isset( $this->templateMemoryCache[$templateId] ) ) { return $this->templateMemoryCache[$templateId]; }
        $raw = array();
        try { $raw = get_post_meta( $templateId, '_elementor_data', true ); } catch ( \Throwable $error ) { $raw = array(); }
        if ( is_string( $raw ) ) { $decoded = json_decode( $raw, true ); $raw = is_array( $decoded ) ? $decoded : array(); }
        if ( ! is_array( $raw ) ) { $raw = array(); }
        return $raw;
    }

    private function listingData( int $listingId ): array {
        if ( isset( $this->listingMemoryCache[$listingId] ) ) { return $this->listingMemoryCache[$listingId]; }
        $raw = array();
        try { $raw = get_post_meta( $listingId, '_listing_data', true ); } catch ( \Throwable $error ) { $raw = array(); }
        if ( is_string( $raw ) && function_exists( 'maybe_unserialize' ) ) {
            $candidate = maybe_unserialize( $raw );
            if ( $candidate !== $raw ) { $raw = $candidate; }
        }
        if ( is_string( $raw ) ) { $decoded = json_decode( $raw, true ); $raw = is_array( $decoded ) ? $decoded : array(); }
        if ( ! is_array( $raw ) ) { $raw = array(); }
        $this->listingMemoryCache[$listingId] = $raw;
        return $raw;
    }

    private function listingId( array $settings ): int {
        foreach ( array( 'lisitng_id', 'listing_id' ) as $key ) {
            if ( ! array_key_exists( $key, $settings ) || ! is_scalar( $settings[$key] ) || ! is_numeric( $settings[$key] ) ) { continue; }
            $id = absint( $settings[$key] );
            if ( $id ) { return $id; }
        }
        return 0;
    }

    private function localTaxonomies( array $postsQuery ): array {
        $out = array();
        foreach ( $postsQuery as $row ) {
            if ( ! is_array( $row ) ) { continue; }
            $type = sanitize_key( (string) ( $row['type'] ?? '' ) );
            if ( 'tax_query' !== $type && ! array_key_exists( 'tax_query_taxonomy', $row ) ) { continue; }
            $taxonomy = sanitize_key( (string) ( $row['tax_query_taxonomy'] ?? '' ) );
            if ( '' !== $taxonomy ) { $out[$taxonomy] = true; }
        }
        $out = array_keys( $out );
        sort( $out, SORT_STRING );
        return $out;
    }

    private function cleanKeys( array $values ): array {
        $out = array();
        foreach ( $values as $value ) {
            if ( ! is_scalar( $value ) ) { continue; }
            $key = sanitize_key( (string) $value );
            if ( '' !== $key && 'any' !== $key ) { $out[$key] = true; }
        }
        $out = array_keys( $out );
        sort( $out, SORT_STRING );
        return $out;
    }
}
