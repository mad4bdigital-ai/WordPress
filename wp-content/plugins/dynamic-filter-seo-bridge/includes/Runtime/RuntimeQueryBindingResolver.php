<?php
namespace DynamicFilterSEOBridge\Runtime;

require_once dirname( __DIR__ ) . '/JetEngine/QueryIdentityResolver.php';
require_once dirname( __DIR__ ) . '/Identifiers/QueryId.php';
require_once __DIR__ . '/RuntimeTopologyDiscoverer.php';

use DynamicFilterSEOBridge\Identifiers\QueryId;
use DynamicFilterSEOBridge\JetEngine\QueryIdentityResolver;

final class RuntimeQueryBindingResolver {
    private $topology;
    private $identity;

    public function __construct( ?RuntimeTopologyDiscoverer $topology = null, ?QueryIdentityResolver $identity = null ) {
        $this->topology = $topology ?: new RuntimeTopologyDiscoverer();
        $this->identity = $identity ?: new QueryIdentityResolver();
    }

    public function capable(): bool { return $this->identity->capable(); }

    public function resolve( string $provider, string $providerQueryId, array $profile = array() ): array {
        $provider = sanitize_key( $provider );
        $providerQueryId = QueryId::normalize( $providerQueryId );
        if ( '' === $providerQueryId ) { return $this->failure( 'missing_or_invalid_provider_query_id', $provider, $providerQueryId ); }
        if ( 'jet-engine' !== $provider ) { return $this->failure( 'unsupported_provider', $provider, $providerQueryId ); }

        // An exact matching Profile route may explicitly bridge the JetSmartFilters
        // provider namespace to a distinct Query Builder custom ID. When present,
        // that mapping is authoritative for this route and must fail closed rather
        // than silently falling back to a coincidentally equal provider/query ID.
        $explicit = $this->explicitProfileBinding( $provider, $providerQueryId, $profile );
        if ( ! empty( $explicit['matched'] ) ) {
            $evidence = (array) ( $explicit['evidence'] ?? array() );
            $customIds = (array) ( $explicit['query_builder_custom_query_ids'] ?? array() );
            if ( 1 !== count( $customIds ) ) {
                return $this->failure( 'profile_explicit_query_binding_ambiguous', $provider, $providerQueryId, count( $customIds ), array(), $evidence );
            }
            $customId = (string) reset( $customIds );
            $identity = $this->identity->resolve( $customId );
            if ( empty( $identity['resolved'] ) ) {
                $reason = sanitize_key( (string) ( $identity['reason'] ?? 'query_identity_inventory_unavailable' ) );
                return $this->failure( 'profile_explicit_' . ( $reason ?: 'query_identity_inventory_unavailable' ), $provider, $providerQueryId, (int) ( $identity['match_count'] ?? 0 ), array(), $evidence );
            }
            return $this->success( $provider, $providerQueryId, $identity, 'profile_explicit_query_builder_query_id', $evidence );
        }

        // Backward-compatible fast path: some sites use the same identifier in
        // JetSmartFilters and Query Builder. Exact custom-ID resolution remains
        // the only authority; an internal numeric ID is never a fallback.
        $direct = $this->identity->resolve( $providerQueryId );
        if ( ! empty( $direct['resolved'] ) ) {
            return $this->success( $provider, $providerQueryId, $direct, 'provider_query_id_equals_query_builder_custom_id', array() );
        }

        $topology = $this->topology->discover();
        if(empty($topology['available'])||!empty($topology['truncated']))return $this->failure('topology_inventory_pending_or_incomplete',$provider,$providerQueryId,0,$topology);
        $matches = array();
        $blocked = array();
        foreach ( (array) ( $topology['bindings'] ?? array() ) as $binding ) {
            if ( ! is_array( $binding ) ) { continue; }
            if ( $provider !== sanitize_key( (string) ( $binding['provider'] ?? '' ) ) ) { continue; }
            if ( $providerQueryId !== QueryId::normalize( (string) ( $binding['provider_query_id'] ?? '' ) ) ) { continue; }
            if ( 'verified' === (string) ( $binding['status'] ?? '' ) ) { $matches[] = $binding; }
            else { $blocked[] = $binding; }
        }

        $unique = array();
        foreach ( $matches as $binding ) {
            $internal=(string)($binding['query_builder_internal_id']??'');
            if($internal==='')continue;
            $unique['id:'.$internal][]=$binding;
        }
        // Do not infer a unique native binding from a partial topology scan.
        // A missing/ambiguous custom name must not silently select another ID.
        if(count($unique)===1){
            $records=reset($unique);
            $record=$records[0];
            if(empty($record['query_builder_custom_query_id'])){
                if($blocked||!empty($topology['truncated'])||!empty($topology['bindings_truncated'])||!empty($topology['query_surfaces_truncated'])
                    ||($direct['reason']??'')!=='query_identity_not_found')
                    return $this->failure('topology_internal_binding_unverified',$provider,$providerQueryId,1,$topology,$matches);
                $documents=(array)($record['template_ids']??[]);
                $correlated=false;
                foreach((array)($topology['query_surfaces']??[]) as $surface){
                    if(in_array((int)($surface['template_id']??0),$documents,true)
                        &&($surface['query_id']??'')===$providerQueryId&&($surface['content_provider']??'')===$provider
                        &&strpos((string)($surface['widget_type']??''),'jet-smart-filters-')===0){$correlated=true;break;}
                }
                if(!$correlated)return $this->failure('topology_internal_filter_unbound',$provider,$providerQueryId,1,$topology,$records);
                $identity=$this->identity->resolveInternal((string)$record['query_builder_internal_id']);
                if(empty($identity['resolved'])||($identity['custom_query_id']??'')!==''||
                    !is_object($identity['query']??null)||$identity['query']->get_query_type()!=='posts')
                    return $this->failure('topology_internal_identity_changed',$provider,$providerQueryId,1,$topology,$records);
                return $this->success($provider,$providerQueryId,$identity,'elementor_runtime_topology_internal',$records);
            }
        }
        if ( 1 !== count( $unique ) ) {
            if ( count( $unique ) > 1 ) { return $this->failure( 'topology_binding_ambiguous', $provider, $providerQueryId, count( $unique ), $topology, $matches ); }
            if ( $blocked ) {
                $reason = sanitize_key( (string) ( $blocked[0]['reason'] ?? 'topology_binding_blocked' ) );
                return $this->failure( $reason ?: 'topology_binding_blocked', $provider, $providerQueryId, 0, $topology, $blocked );
            }
            return $this->failure( ! empty( $topology['available'] ) ? 'topology_binding_not_found' : 'runtime_topology_unavailable', $provider, $providerQueryId, 0, $topology );
        }

        $record=reset($unique)[0];
        $customId = (string)$record['query_builder_custom_query_id'];
        $identity = $this->identity->resolve( $customId );
        if ( empty( $identity['resolved'] ) ) {
            return $this->failure( (string) ( $identity['reason'] ?? 'query_identity_inventory_unavailable' ), $provider, $providerQueryId, (int) ( $identity['match_count'] ?? 0 ), $topology, reset( $unique ) );
        }
        if((string)($identity['internal_query_id']??'')!==(string)$record['query_builder_internal_id'])
            return $this->failure('topology_identity_changed',$provider,$providerQueryId,1,$topology,reset($unique));
        return $this->success( $provider, $providerQueryId, $identity, 'elementor_runtime_topology', reset( $unique ) );
    }

    private function explicitProfileBinding( string $provider, string $providerQueryId, array $profile ): array {
        $customIds = array();
        $evidence = array();
        foreach ( array_slice( (array) ( $profile['routes'] ?? array() ), 0, 50 ) as $route ) {
            if ( ! is_array( $route ) ) { continue; }
            if ( $provider !== sanitize_key( (string) ( $route['provider'] ?? '' ) ) ) { continue; }
            $routeProviderQueryId = QueryId::normalize( ( $route['provider_query_id'] ?? '' ) ?: ( $route['query_id'] ?? '' ) );
            if ( $providerQueryId !== $routeProviderQueryId ) { continue; }
            $customId = QueryId::normalize( $route['query_builder_query_id'] ?? '' );
            if ( '' === $customId ) { continue; }
            $customIds[$customId] = true;
            if ( count( $evidence ) < 20 ) {
                $evidence[] = array(
                    'profile_id' => sanitize_key( (string) ( $profile['id'] ?? '' ) ),
                    'provider' => $provider,
                    'provider_query_id' => $providerQueryId,
                    'query_builder_custom_query_id' => $customId,
                    'authorizing' => false,
                );
            }
        }
        return array(
            'matched' => ! empty( $customIds ),
            'query_builder_custom_query_ids' => array_keys( $customIds ),
            'evidence' => $evidence,
        );
    }

    private function success( string $provider, string $providerQueryId, array $identity, string $source, array $evidence ): array {
        return array(
            'resolved' => true,
            'reason' => 'resolved',
            'provider' => $provider,
            'provider_query_id' => $providerQueryId,
            'query_builder_custom_query_id' => (string) ( $identity['custom_query_id'] ?? '' ),
            'query_builder_internal_id' => (string) ( $identity['internal_query_id'] ?? '' ),
            'query' => $identity['query'] ?? null,
            'source' => $source,
            'identity_source' => (string) ( $identity['source'] ?? 'unavailable' ),
            'match_count' => 1,
            'evidence' => array_slice( $evidence, 0, 20 ),
        );
    }

    private function failure( string $reason, string $provider, string $providerQueryId, int $matchCount = 0, array $topology = array(), array $evidence = array() ): array {
        return array(
            'resolved' => false,
            'reason' => sanitize_key( $reason ) ?: 'unavailable',
            'provider' => $provider,
            'provider_query_id' => $providerQueryId,
            'query_builder_custom_query_id' => '',
            'query_builder_internal_id' => '',
            'query' => null,
            'source' => 'unavailable',
            'identity_source' => 'unavailable',
            'match_count' => $matchCount,
            'topology_available' => ! empty( $topology['available'] ),
            'evidence' => array_slice( $evidence, 0, 20 ),
        );
    }
}
