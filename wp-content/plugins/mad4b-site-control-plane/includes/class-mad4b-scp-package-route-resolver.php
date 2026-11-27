<?php
if ( ! defined( 'ABSPATH' ) ) { exit; }
/** Read-only routing before any package plan. No grant, network call or install. */
final class MAD4B_SCP_Package_Route_Resolver {
    /** Local routing is a restriction, not proof of site enrollment. */
    public static function local_source_selected() {
        return !defined('MAD4B_SCP_RELEASE_SOURCE_PROVIDER') || constant('MAD4B_SCP_RELEASE_SOURCE_PROVIDER')!=='github';
    }
    public static function staging_local_route() {
        if(!self::local_source_selected())return false;
        if(function_exists('wp_get_environment_type') && wp_get_environment_type()==='staging')return true;
        if(is_callable(array('MAD4B_SCP_Site_Profile','environment_resolution'))) {
            $site=MAD4B_SCP_Site_Profile::environment_resolution();
            return is_array($site) && ($site['effective_environment']??'')==='staging'
                && ($site['profile_environment_authoritative']??false)===true
                && empty($site['wordpress_profile_mismatch']);
        }
        return false;
    }

    /** Observe the existing signed provider readiness, never a release approval.
     * WordPress has no exact external Job/plan here: do not infer its owner
     * authorization, certificate or 312/313 handoff from provider readiness.
     */
    public static function host_release_evidence():array {
        $provider='MAD4B_Original_Native_Operation_Providers_V1';
        $state='PROVIDER_READBACK_UNAVAILABLE';
        if (class_exists($provider,false) && is_callable(array($provider,'legacy_admitted'))) {
            try {
                $state=$provider::legacy_admitted('host.source.release','host','host.source.ref.v1')===true
                    ? 'SIGNED_PROVIDER_READY' : 'SIGNED_PROVIDER_NOT_ADMITTED';
            } catch (Throwable $e) {}
        }
        $incident='UNAVAILABLE';
        $review='MAD4B_SCP_Original305_Incident_Review';
        if (class_exists($review,false) && is_callable(array($review,'operational_health'))) {
            try {
                $row=$review::operational_health();
                $code=is_array($row)?($row['code']??null):null;
                if (is_string($code) && preg_match('/^ORIGINAL305_[A-Z0-9_]{1,100}$/D',$code))
                    $incident=$code;
            } catch (Throwable $e) {}
        }
        return array(
            'provider_readiness'=>$state,
            'incident_observation'=>$incident,
            'exact_site_owner_authorization'=>'NOT_EVALUATED_EXTERNAL_PLAN_REQUIRED',
            'independent_host_signed_release'=>'NOT_EVALUATED_EXTERNAL_PLAN_REQUIRED',
            'original312_313_host_handoff'=>'NOT_EVALUATED_EXTERNAL_PLAN_REQUIRED',
            'exact_external_plan_bound'=>false,
            'authorizing'=>false,
        );
    }

    /** Inventory of routing declarations, not package certification or admission.
     * Provider identities come from the existing certified-provider registry.
     */
    public static function inventory($environment,array $providers):array {
        $targets=['mad4b-site-control-plane'=>[]];
        foreach($providers as $id=>$contract) {
            if(!is_string($id)||!preg_match('/^[a-z][a-z0-9_-]{1,79}$/D',$id)
                ||!is_array($contract)||in_array($id,['mad4b','mad4b_site_control_plane','mad4b-site-control-plane'],true))continue;
            $targets[$id]=$contract;
        }
        ksort($targets,SORT_STRING);
        $rows=[];
        foreach($targets as $id=>$contract){
            $route=self::resolve($id,$environment,$providers);
            $rows[]=['id'=>'package-route:'.$id,'source_identity'=>$id,'selector'=>'','planner'=>'','executor'=>'',
                'related_ability'=>$route['plan_ability'],'kind'=>'release_route_declaration',
                'capability_family'=>'release_package_routes','available'=>false,'capability_verified'=>false,
                'discovery_only'=>true,'authorizing'=>false,'route_observation'=>$route,
                'declared_target_version'=>is_string($contract['version']??null)?$contract['version']:null,
                'classification_overrides'=>['family'=>'release','semantic_family'=>'release','provider'=>$id,
                    'provider_basis'=>'existing_package_route_resolver','source_family'=>$route['source_provider'],
                    'environment'=>$environment,'target_scope'=>'wordpress','classification_basis'=>'route_declaration_only']];
        }
        return $rows;
    }

    public static function resolve( $target, $environment, $certified_providers ) {
        $target = strtolower( trim( (string) $target ) );
        $environment = strtolower( trim( (string) $environment ) );
        $self = in_array( $target, array( 'mad4b', 'mad4b-site-control-plane', 'mad4b_site_control_plane' ), true );
        $route = 'none';
        $ability = '';
        $blockers = array();
        if ( '' === $target ) {
            $blockers[] = 'target_required';
        } elseif ( $self ) {
            // Local-first Host release router: the Host is the source resolver,
            // WordPress remains a non-authorizing consumer of signed handoffs.
            // No user path, direct archive, or unsigned Git receipt is accepted.
            $route = 'control_plane_host_local_git';
            // A Host operation is not a registered WordPress Ability.
            $ability = '';
        } elseif ( is_array( $certified_providers ) && array_key_exists( $target, $certified_providers ) ) {
            $route = 'certified_provider_package';
            $ability = 'mad4b/plugin-package-plan';
        } else {
            $blockers[] = 'uncertified_provider';
        }
        if ( 'staging' !== $environment ) $blockers[] = 'staging_required';
        if ( $self ) $blockers[] = 'independent_host_signed_release_required';
        return array(
            'contract' => 'mad4b.package-route-resolution.v1',
            'target' => $target,
            'environment' => $environment,
            'route' => $route,
            'plan_ability' => $ability,
            'blockers' => $blockers,
            'eligible_to_plan' => '' !== $ability && empty( $blockers ),
            'source_provider' => $self ? 'host_pinned_local_git' : 'certified_provider_registry',
            'host_operation_id' => $self ? 'host.source.release' : '',
            'host_route_is_external' => $self,
            'remote_git_required' => false,
            'github_fallback_automatic' => false,
            'host_release_signed_required' => $self,
            'host_release_certified' => false,
            'site_write_authorized' => false,
            'route_is_authority' => false,
            'auto_apply_allowed' => false,
            'caller_supplied_package_allowed' => false,
            'mutation_performed' => false,
        );
    }
}
