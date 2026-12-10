<?php
namespace DynamicFilterSEOBridge\Runtime;

require_once dirname( __DIR__ ) . '/JetEngine/QueryIdentityResolver.php';
require_once dirname( __DIR__ ) . '/Identifiers/QueryId.php';
require_once __DIR__ . '/RuntimeTopologyDiscoverer.php';
require_once dirname(__DIR__).'/Diagnostics/InventoryNativeQueryBinding.php';
use DynamicFilterSEOBridge\Diagnostics\InventoryNativeQueryBinding;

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

        $topology = $this->topology->discoverBinding($provider,$providerQueryId);
        $lookup=function(string $id,bool $internal):array{
            $identity=$internal?$this->identity->resolveInternal($id):$this->identity->resolve($id);
            if(empty($identity['resolved']))return $identity;
            $query=$identity['query']??null;
            try{
                $identity['type']=is_object($query)&&method_exists($query,'get_query_type')?sanitize_key((string)$query->get_query_type()):'';
                $args=$identity['type']==='posts'&&method_exists($query,'get_query_args')?$query->get_query_args():[];
                $identity['post_types']=is_array($args)?($args['post_type']??[]):[];
            }catch(\Throwable $error){return ['resolved'=>false,'reason'=>'query_identity_inventory_unavailable'];}
            return $identity;
        };
        $decision=InventoryNativeQueryBinding::resolveTopology($provider,$providerQueryId,$topology,$direct,$lookup);
        if(empty($decision['resolved']))return $this->failure($decision['reason'],$provider,$providerQueryId,$decision['match_count'],$topology,$decision['evidence']);
        return $this->success($provider,$providerQueryId,$decision['identity'],$decision['source'],$decision['evidence']);
    }

    private function explicitProfileBinding( string $provider, string $providerQueryId, array $profile ): array {
        $customIds = array();
        $evidence = array();
        foreach ( (array) ( $profile['routes'] ?? array() ) as $route ) {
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
