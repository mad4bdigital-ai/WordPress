<?php
if ( ! defined( 'ABSPATH' ) ) { exit; }
/** Read-only routing before any package plan. No grant, network call or install. */
final class MAD4B_SCP_Package_Route_Resolver {
    /** Local routing is a restriction, not proof of site enrollment. */
    public static function local_source_selected() {
        return !defined('MAD4B_SCP_RELEASE_SOURCE_PROVIDER') || constant('MAD4B_SCP_RELEASE_SOURCE_PROVIDER')!=='github';
    }
    /**
     * Normal official updates default to the published repository channel
     * only when no source has been explicitly selected. Preserve stored
     * Local Git / candidate choices and fail closed on malformed settings.
     * Selected-HEAD retains its separate existing explicit opt-in policy.
     */
    public static function official_release_selected() {
        if ( defined( 'MAD4B_SCP_RELEASE_SOURCE_PROVIDER' ) )
            return 'github' === constant( 'MAD4B_SCP_RELEASE_SOURCE_PROVIDER' );
        if ( ! function_exists( 'get_option' ) ) return false;
        $stored = get_option( 'mad4b_release_source_request_v1', null );
        $selector = 'MAD4B_Release_Source_Admission';
        if ( is_callable( array( $selector, 'request' ) ) ) {
            $request = $selector::request();
            if ( ! is_array( $request ) ) return false;
            if ( ! empty( $request ) ) {
                $selection = self::source_selection( $request );
                return $selection['selection_valid'] && 'github_master' === $selection['kind'];
            }
        }
        // A missing selector must not hide an existing or invalid setting.
        return null === $stored;
    }

    public static function staging_local_route() {
        if(self::official_release_selected())return false;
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

    /** Shared source-selection observation, not immutable source proof. */
    public static function source_selection($request):array {
        $source='unobserved';$reference='';$selection_valid=false;
        $selector='MAD4B_Release_Source_Admission';
        if(is_callable([$selector,'validate_selection']) && is_array($request)
            && ($request['contract']??'')==='mad4b.release-source-request.v1'
            && ($request['authorizing']??null)===false
            && is_string($request['type']??null) && is_string($request['reference']??null)) {
            $valid=$selector::validate_selection($request['type'],$request['reference']);
            if(is_array($valid)) {
                $source=$valid['type'];$reference=$valid['reference'];$selection_valid=true;
            }
        }
        return ['kind'=>$source,'reference'=>$reference,'selection_valid'=>$selection_valid];
    }

    /** Observe source selection separately from installed provider capabilities.
     * No route switching, certificate substitution or write admission occurs here.
     */
    public static function release_dimensions($environment):array {
        $selector='MAD4B_Release_Source_Admission';
        $request=is_callable([$selector,'request'])?$selector::request():null;
        $selection=self::source_selection($request);
        $source=$selection['kind'];$reference=$selection['reference'];$selection_valid=$selection['selection_valid'];
        // Reuse the existing request-bound Host observation, not a caller SHA.
        // A pinned comparison remains nonauthorizing even when both hashes match.
        $local_observation=null;
        if($source==='local_integration') {
            $pinned=strpos($reference,'@')!==false;
            $requested=$pinned?substr($reference,strrpos($reference,'@')+1):'';
            $local_observation=['selection_mode'=>$pinned?'pinned':'latest',
                'requested_commit'=>$requested,'comparison_commit'=>'','report_commit'=>'',
                'state'=>'AWAITING_CURRENT_SOURCE_OBSERVATION','report_matches_selection'=>false,
                'observation_only'=>true,'authorizing'=>false];
            if(is_callable([$selector,'can_read']) && $selector::can_read()===true
                && is_callable([$selector,'dynamic_source_status'])) {
                $o=$selector::dynamic_source_status();
                if(is_array($o) && ($o['authorizing']??null)===false
                    && $selector::request()===$request
                    && in_array($o['state']??null,['CURRENT_SOURCE_REPORT','SOURCE_PREFLIGHT_REFRESH_REQUIRED'],true)
                    && is_string($o['current_head']??null) && preg_match('/^[a-f0-9]{40}$/D',$o['current_head'])) {
                    $comparison=$o['current_head'];
                    $reported=$o['report_source_sha']??'';
                    $local_observation['comparison_commit']=$comparison;
                    $local_observation['report_commit']=is_string($reported)&&preg_match('/^[a-f0-9]{40}$/D',$reported)?$reported:'';
                    $matches_pin=!$pinned||hash_equals($requested,$comparison);
                    $local_observation['state']=$matches_pin?$o['state']:'PINNED_COMPARISON_MISMATCH';
                    $local_observation['report_matches_selection']=$matches_pin
                        && $o['state']==='CURRENT_SOURCE_REPORT'
                        && hash_equals($comparison,$local_observation['report_commit']);
                    if($local_observation['report_matches_selection']
                        && is_callable([$selector,'selected_package_observation'])) {
                        $package=$selector::selected_package_observation($comparison);
                        if(is_array($package)
                            && ($package['contract']??null)==='mad4b.local-package-identity-observation.v1'
                            && ($package['source_commit_sha']??null)===$comparison
                            && ($package['authorizing']??null)===false
                            && ($package['observation_only']??null)===true
                            && ($package['release_certified']??null)===false
                            && $selector::request()===$request)
                            $local_observation['package_identity']=$package;
                    }
                }
            }
        }
        $registered=static function($ability) {
            return function_exists('wp_has_ability') && wp_has_ability($ability);
        };
        $native='MAD4B_SCP_WordPress_Native_Opt_In';
        $native_enabled=$environment==='staging' && is_callable([$native,'enabled']) && $native::enabled()===true;
        $github_source=in_array($source,['github_master','github_candidate'],true);
        $local_source=in_array($source,['local_integration','live_toursdev'],true);
        return [
            'contract'=>'mad4b.release-route-dimensions.v1',
            'source'=>['kind'=>$source,'reference'=>$reference,'selection_valid'=>$selection_valid,
                'immutable_source_verified'=>false,'local_observation'=>$local_observation],
            // Verification providers are declared independently of deployment admission.
            // Availability of the external CLI is not observed by WordPress.
            'source_verification_providers'=>[
                ['id'=>'exact_git_archive','source_compatible'=>$source==='local_integration',
                    'verification_boundary'=>'external_cli','runtime_availability_verified'=>false,
                    'host_signature_required_for_observation'=>false,'deployment_policy_evaluated'=>false,
                    'execution_authorized'=>false],
                ['id'=>'github_release','source_compatible'=>$github_source,
                    'verification_boundary'=>'external_release_verifier','runtime_availability_verified'=>false,
                    'cryptographic_attestation_required_for_verified_release'=>true,
                    'host_signature_required_for_observation'=>false,'deployment_policy_evaluated'=>false,
                    'execution_authorized'=>false],
                ['id'=>'legacy_host_preflight','source_compatible'=>$selection_valid,
                    'verification_boundary'=>'enrolled_host','runtime_availability_verified'=>false,
                    'host_signature_required_for_observation'=>true,'deployment_policy_evaluated'=>false,
                    'execution_authorized'=>false],
            ],
            'build_providers'=>[
                ['id'=>'host_local_builder','source_compatible'=>$source==='local_integration',
                    'provider_registration_verified'=>false,'requires_exact_host_source'=>true],
                ['id'=>'wordpress_native_builder','plan_ability'=>'mad4b/wp-native-build-plan',
                    'registered'=>$registered('mad4b/wp-native-build-plan'),
                    'source_compatible'=>$github_source,'build_is_certification'=>false],
                ['id'=>'standalone_builder','plan_ability'=>'mad4b/standalone-build-plan',
                    'registered'=>$registered('mad4b/standalone-build-plan'),
                    'source_compatibility_verified'=>false,'requires_exact_source'=>true],
            ],
            'deployment_providers'=>[
                ['id'=>'host_native','operation'=>'host.source.release',
                    'provider_observation'=>self::host_release_evidence(),
                    'exact_plan_required'=>true,'execution_authorized'=>false],
                ['id'=>'wordpress_native','enabled'=>$native_enabled,
                    'plan_ability'=>'mad4b/control-plane-selected-head-plan',
                    'registered'=>$registered('mad4b/control-plane-selected-head-plan'),
                    'selected_local_package_binding_supported'=>false,
                    'source_compatibility_blocker'=>$local_source?'local_package_binding_not_qualified':null,
                    'requires_independently_certified_package'=>true,'exact_plan_required'=>true,
                    'execution_authorized'=>false],
            ],
            'selected_route_changed'=>false,'automatic_fallback_allowed'=>false,
            'release_certified'=>false,'authorizing'=>false,'mutation_performed'=>false,
        ];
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
            $row=['id'=>'package-route:'.$id,'source_identity'=>$id,'selector'=>'','planner'=>'','executor'=>'',
                'related_ability'=>$route['plan_ability'],'kind'=>'release_route_declaration',
                'capability_family'=>'release_package_routes','available'=>false,'capability_verified'=>false,
                'discovery_only'=>true,'authorizing'=>false,'route_observation'=>$route,
                'declared_target_version'=>is_string($contract['version']??null)?$contract['version']:null,
                'classification_overrides'=>['family'=>'release','semantic_family'=>'release','provider'=>$id,
                    'provider_basis'=>'existing_package_route_resolver','source_family'=>$route['source_provider'],
                    'environment'=>$environment,'target_scope'=>'wordpress','classification_basis'=>'route_declaration_only']];
            if($id==='mad4b-site-control-plane')$row['release_dimensions']=self::release_dimensions($environment);
            $rows[]=$row;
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
        // Match Self Update's existing explicit GitHub selection. The
        // resolver cannot change a site's configured source or grant access.
        $official = $self && self::official_release_selected();
        $host = $self && ! $official;
        if ( '' === $target ) {
            $blockers[] = 'target_required';
        } elseif ( $self ) {
            // Local-first Host release router: the Host is the source resolver,
            // WordPress remains a non-authorizing consumer of signed handoffs.
            // No user path, direct archive, or unsigned Git receipt is accepted.
            $route = $official ? 'control_plane_official_release' : 'control_plane_host_local_git';
            // An explicit official source points to the dedicated native
            // planner, not the third-party provider installer.
            $ability = $official ? 'mad4b/control-plane-native-plan' : '';
        } elseif ( is_array( $certified_providers ) && array_key_exists( $target, $certified_providers ) ) {
            $route = 'certified_provider_package';
            $ability = 'mad4b/plugin-package-plan';
        } else {
            $blockers[] = 'uncertified_provider';
        }
        if ( $official ) {
            if ( ! in_array( $environment, array( 'local', 'development', 'staging', 'production' ), true ) )
                $blockers[] = 'environment_unverified';
            // This is guidance only. The native planner must evaluate
            // the release, lineage, actor and environment requirements.
            $blockers[] = 'dedicated_native_plan_required';
        } else {
            if ( 'staging' !== $environment ) $blockers[] = 'staging_required';
            if ( $host ) $blockers[] = 'independent_host_signed_release_required';
        }
        return array(
            'contract' => 'mad4b.package-route-resolution.v1',
            'target' => $target,
            'environment' => $environment,
            'route' => $route,
            'plan_ability' => $ability,
            'blockers' => $blockers,
            'eligible_to_plan' => '' !== $ability && empty( $blockers ),
            'source_provider' => $official ? 'github_official_release' : ( $host ? 'host_pinned_local_git' : 'certified_provider_registry' ),
            'host_operation_id' => $host ? 'host.source.release' : '',
            'host_route_is_external' => $host,
            'remote_git_required' => false,
            'github_fallback_automatic' => false,
            'host_release_signed_required' => $host,
            'host_release_certified' => false,
            'site_write_authorized' => false,
            'route_is_authority' => false,
            'auto_apply_allowed' => false,
            'caller_supplied_package_allowed' => false,
            'mutation_performed' => false,
        );
    }
}
