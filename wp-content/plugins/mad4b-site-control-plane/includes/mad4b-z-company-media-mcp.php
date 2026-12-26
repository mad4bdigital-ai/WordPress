<?php
/**
 * Plugin Name: MAD4B Company Media Review MCP Client
 * Description: Exact Site-Profile-bound company-only media policy read/plan/apply Abilities over existing OAuth/MCP.
 * Version: 1.0.0
 */
defined('ABSPATH') || exit;

final class MAD4B_Company_Media_MCP_V1 {
    const CONTRACT = 'mad4b.company-media-mcp.v1';
    const STATUS_ABILITY = 'mad4b/company-media-review-status';
    const PLAN_ABILITY = 'mad4b/company-media-review-plan';
    const APPLY_ABILITY = 'mad4b/company-media-review-apply';

    public static function boot():void {
        add_action('wp_abilities_api_init',[__CLASS__,'register_abilities'],45);
    }
    private static function error($code,$message='This company media operation is not authorized.'):WP_Error {
        return new WP_Error($code,$message,['status'=>403]);
    }
    public static function company_site():bool {
        if(!class_exists('MAD4B_SCP_Site_Profile',false)
           || !class_exists('MAD4B_Media_Review_Hierarchy_V1',false)
           || !MAD4B_SCP_Site_Profile::configured()
           || !MAD4B_SCP_Site_Profile::origin_enrolled()
           || !MAD4B_SCP_Site_Profile::site_urls_match_enrollment())
            return false;
        if(class_exists('MAD4B_Company_Portfolio_Manager_V1',false)
           && MAD4B_Company_Portfolio_Manager_V1::staging())
            return false;
        $state=MAD4B_SCP_Site_Profile::status();
        $effective=MAD4B_Media_Review_Hierarchy_V1::effective();
        return !empty($state['origin_match'])
            && !empty($state['environment_match'])
            && !empty($state['deployment_binding_match'])
            && !empty($effective['policy_ready'])
            && hash_equals((string)$state['site_uuid'],(string)$effective['site_uuid']);
    }
    public static function read_permission($input=[]){
        if(!self::company_site())return self::error('mad4b_company_mcp_site_profile_not_bound');
        if(!class_exists('MAD4B_SCP_OAuth_Resource_Bridge',false)
            || !MAD4B_SCP_Site_Profile::oauth_enabled()
            || !MAD4B_SCP_OAuth_Resource_Bridge::verified_bearer_active())
            return self::error('mad4b_company_mcp_verified_oauth_required');
        if(!MAD4B_SCP_OAuth_Resource_Bridge::verified_bearer_has_scope(
            MAD4B_SCP_OAuth_Resource_Bridge::READ_SCOPE))
            return self::error('mad4b_company_mcp_read_scope_required');
        $id=get_current_user_id();
        if($id<1 || !MAD4B_SCP_Site_Profile::user_is_enrolled($id)
           || !current_user_can('manage_options'))
            return self::error('mad4b_company_mcp_enrolled_admin_required');
        if(class_exists('MAD4B_SCP_OAuth_Subject_User_Bridge',false)){
            $ctx=MAD4B_SCP_OAuth_Subject_User_Bridge::mapped_context();
            if(!is_array($ctx)||empty($ctx['authenticated'])
               ||(int)($ctx['wp_user_id']??0)!==$id
               ||!hash_equals((string)MAD4B_SCP_Site_Profile::site_uuid(),
                  (string)($ctx['site_uuid']??'')))
                return self::error('mad4b_company_mcp_verified_subject_site_mismatch');
        }
        return true;
    }
    public static function write_permission($input=[]){
        $r=self::read_permission($input);
        if(is_wp_error($r))return $r;
        if(!MAD4B_SCP_OAuth_Resource_Bridge::verified_bearer_has_scope(
            MAD4B_SCP_OAuth_Resource_Bridge::AUTHORITY_STEP_UP_SCOPE))
            return self::error('mad4b_company_mcp_authority_step_up_required');
        if(!MAD4B_SCP_Site_Profile::write_enabled()
           || !MAD4B_SCP_Site_Profile::governed_write_ready())
            return self::error('mad4b_company_mcp_site_profile_write_not_enabled');
        $gate=class_exists('MAD4B_SCP_Policy',false)
            ? MAD4B_SCP_Policy::mutation_gate_status():[];
        if(empty($gate['effective']))
            return self::error('mad4b_company_mcp_governed_mutation_gate_disabled');
        return true;
    }
    private static function ability_meta(bool $write):array {
        return [
            'public'=>false,'show_in_rest'=>false,
            'mcp'=>[
                'public'=>false,'type'=>'tool',
                'surface'=>$write?'write':'read',
                'site_profile_bound'=>true,
                'company_local_only'=>true,
                'central_policy_mutation_allowed'=>false,
                'production_mutation_allowed'=>true,
                'verified_oauth_bearer_required'=>true,
                'oauth_authority_step_up_required'=>$write,
            ],
            'annotations'=>[
                'readonly'=>!$write,'destructive'=>false,
                'idempotent'=>!$write
            ]
        ];
    }
    public static function register_abilities():void {
        if(!self::company_site()||!function_exists('wp_register_ability'))
            return;
        $schema=[
            'type'=>'object','additionalProperties'=>false,
            'properties'=>[
                'mode'=>['type'=>'string','enum'=>[
                    'inherit','human_only','human_and_ai','ai_only'
                ]]
            ],'required'=>['mode']
        ];
        if(!function_exists('wp_has_ability')||!wp_has_ability(self::STATUS_ABILITY))
            wp_register_ability(self::STATUS_ABILITY,[
                'label'=>'Company Media Review — Current State',
                'description'=>'Read the connected company Site Profile, inherited/local review policy, media jobs and exact apply receipts. No central mutations.',
                'category'=>'mad4b-governance',
                'execute_callback'=>[__CLASS__,'status'],
                'permission_callback'=>[__CLASS__,'read_permission'],
                'input_schema'=>['type'=>'object','additionalProperties'=>false],
                'output_schema'=>['type'=>'object','additionalProperties'=>true],
                'meta'=>self::ability_meta(false),
            ]);
        if(!function_exists('wp_has_ability')||!wp_has_ability(self::PLAN_ABILITY))
            wp_register_ability(self::PLAN_ABILITY,[
                'label'=>'Company Media Review — Change Plan',
                'description'=>'Prepare one exact policy change to this company only with revision and fingerprint; no write.',
                'category'=>'mad4b-governance',
                'execute_callback'=>[__CLASS__,'plan'],
                'permission_callback'=>[__CLASS__,'read_permission'],
                'input_schema'=>$schema,
                'output_schema'=>['type'=>'object','additionalProperties'=>true],
                'meta'=>self::ability_meta(false),
            ]);
        if(!function_exists('wp_has_ability')||!wp_has_ability(self::APPLY_ABILITY))
            wp_register_ability(self::APPLY_ABILITY,[
                'label'=>'Company Media Control — Save Company Strategy',
                'description'=>'Save this connected company’s own review strategy under its independently enrolled OAuth identity and Site Profile, after exact plan checks. Central access policy and inherited defaults remain unchanged.',
                'category'=>'mad4b-governance',
                'execute_callback'=>[__CLASS__,'apply'],
                'permission_callback'=>[__CLASS__,'write_permission'],
                'input_schema'=>[
                    'type'=>'object','additionalProperties'=>false,
                    'properties'=>array_merge($schema['properties'],[
                        'site_uuid'=>['type'=>'string','pattern'=>'^[a-f0-9-]{36}$'],
                        'expected_company_revision'=>['type'=>'integer','minimum'=>0],
                        'expected_policy_fingerprint'=>['type'=>'string','pattern'=>'^[a-f0-9]{64}$'],
                        'plan_sha256'=>['type'=>'string','pattern'=>'^[a-f0-9]{64}$'],
                    ]),
                    'required'=>[
                        'mode','site_uuid','expected_company_revision',
                        'expected_policy_fingerprint','plan_sha256'
                    ]
                ],
                'output_schema'=>['type'=>'object','additionalProperties'=>true],
                'meta'=>self::ability_meta(true),
            ]);
    }
    /** Discover separately registered native media abilities from the canonical
     * descriptor registry. These are not aliases for signed review/apply. */
    private static function native_media_transport_snapshot():array {
        $result=['state'=>'native_catalog_unavailable','abilities'=>[],'count'=>0,
            'observation_only'=>true,'execution_authorized'=>false,'signed_review_substitution'=>false];
        $mode='MAD4B_SCP_Delegation_Mode';$registry='MAD4B_SCP_Capability_Descriptor_Registry';
        if(!is_callable([$mode,'native_write_abilities'])||
            !is_callable([$registry,'native_principal_observation'])||!function_exists('wp_has_ability'))return $result;
        try{
            $names=$mode::native_write_abilities();
            if(!is_array($names))return $result;
            foreach($names as $name){
                if(!is_string($name)||!preg_match('~^media/[a-z0-9][a-z0-9_-]*$~D',$name)||!wp_has_ability($name))continue;
                $row=$registry::native_principal_observation($name);
                if(!is_array($row)||($row['provider']??null)!=='wordpress_native_principal'
                    ||($row['scope']??null)!=='local_wordpress_only'
                    ||($row['actor_and_operation_revalidation_required']??null)!==true
                    ||($row['authorizing']??null)!==false)continue;
                $result['abilities'][$name]=[
                    'provider'=>'wordpress_native_principal',
                    'principal_mode'=>($row['principal_mode']??null)==='delegated_user'?'delegated_user':'not_delegated_user',
                    'scope'=>'local_wordpress_only','actor_and_operation_revalidation_required'=>true,
                    'execution_authorized'=>false,'signed_review_substitution'=>false];
            }
            ksort($result['abilities']);$result['count']=count($result['abilities']);$result['state']='observed';
            return $result;
        }catch(Throwable $e){return array_replace($result,['state'=>'native_catalog_observation_failed','abilities'=>[],'count'=>0]);}
    }
    /** Exact independent native operation references, not signed adapter aliases.
     * Consumers must invoke the original registered Ability with its own schema
     * and permission checks; this projection neither executes nor grants access.
     */
    private static function native_route_for_adapter(string $name,array $native):array {
        $route=['state'=>'no_exact_native_route_observed','ability'=>null,
            'execution_authorized'=>false,'signed_review_substitution'=>false];
        if($name!=='post_featured_image')return $route;
        $ability='media/set-featured';
        $row=$native['abilities'][$ability]??null;
        if(($native['state']??null)!=='observed'||!is_array($row)
            ||($row['provider']??null)!=='wordpress_native_principal'
            ||($row['scope']??null)!=='local_wordpress_only'
            ||($row['actor_and_operation_revalidation_required']??null)!==true
            ||($row['execution_authorized']??null)!==false)return $route;
        return array_replace($route,['state'=>'independent_native_ability_observed',
            'ability'=>$ability,'scope'=>'local_wordpress_only',
            'principal_mode'=>$row['principal_mode'],
            'original_permission_and_input_schema_required'=>true,
            'expected_thumbnail_id_cas_required'=>true]);
    }
    /** Existing governed acquisition and context-review abilities are separate
     * from the signed association ledger. Observe canonical bindings only. */
    private static function original_media_capabilities():array {
        $result=['state'=>'descriptor_unavailable','abilities'=>[],
            'observation_only'=>true,'execution_authorized'=>false,'signed_review_substitution'=>false];
        $registry='MAD4B_SCP_Capability_Descriptor_Registry';
        if(!is_callable([$registry,'binding'])||!function_exists('wp_has_ability'))return $result;
        $names=['media/remote-import-plan'=>'acquisition_plan',
            'media/remote-import-apply'=>'library_acquisition',
            'media/remote-provenance-get'=>'acquisition_provenance',
            'mad4b/context-ai-review'=>'context_asset_review'];
        foreach($names as $name=>$role){
            try{
                if(!wp_has_ability($name))continue;
                $row=$registry::binding($name,'company-media-catalog');
                if(!is_array($row)||($row['ability_name']??null)!==$name
                    ||($row['authorizing']??null)!==false
                    ||($row['authority_revalidation_required']??null)!==true
                    ||($row['authority_snapshot_is_grant']??null)!==false
                    ||!is_string($row['descriptor_sha256']??null)
                    ||!preg_match('/^[a-f0-9]{64}$/D',$row['descriptor_sha256']))continue;
                $result['abilities'][$name]=['role'=>$role,'descriptor_sha256'=>$row['descriptor_sha256'],
                    'execution_lane'=>$row['execution_lane']??'none',
                    'authority_revalidation_required'=>true,'signed_review_substitution'=>false,
                    'execution_authorized'=>false];
            }catch(Throwable $e){continue;}
        }
        $result['state']='observed';
        return $result;
    }
    /** Observe the existing router; never substitute a binding for request authority. */
    public static function media_transport_snapshot():array {
        $result=['state'=>'router_unavailable','adapters'=>[],'count'=>0,
            'observation_only'=>true,'execution_authorized'=>false,
            'native_transport'=>self::native_media_transport_snapshot(),
            'original_capabilities'=>self::original_media_capabilities()];
        if(!class_exists('MAD4B_Universal_Media_Apply_V1',false)
            ||!is_callable(['MAD4B_Universal_Media_Apply_V1','adapters']))return $result;
        try{$rows=MAD4B_Universal_Media_Apply_V1::adapters();}catch(Throwable $e){return array_replace($result,['state'=>'router_observation_failed']);}
        if(!is_array($rows))return array_replace($result,['state'=>'router_observation_failed']);
        foreach($rows as $name=>$row){
            if(!is_string($name)||!preg_match('/^[a-z][a-z0-9_-]{2,63}$/D',$name)||!is_array($row))continue;
            $observed=array_key_exists('signed_transport_ready',$row)&&is_bool($row['signed_transport_ready']);
            $state=$row['signed_transport_state']??'';
            $allowed=['provider_unavailable','policy_or_declaration_pending','signed_transport_binding_pending','binding_observed_request_proof_required'];
            $result['adapters'][$name]=[
                'declared'=>($row['signed_write_declared']??$row['signed_write']??null)===true,
                'binding_observed'=>$observed&&$row['signed_transport_ready']===true&&$state==='binding_observed_request_proof_required',
                'state'=>$observed&&in_array($state,$allowed,true)?$state:'transport_not_observed',
                'independent_native_route'=>self::native_route_for_adapter($name,$result['native_transport']),
                'execution_authorized'=>false];
        }
        $result['count']=count($result['adapters']);$result['state']='observed';
        return $result;
    }
    public static function state_snapshot():array {
        $effective=MAD4B_Media_Review_Hierarchy_V1::effective();
        $profile=MAD4B_SCP_Site_Profile::status();
        $oauth=class_exists('MAD4B_SCP_OAuth_Resource_Bridge',false)
            ? MAD4B_SCP_OAuth_Resource_Bridge::runtime_identity_status():[];
        $gate=class_exists('MAD4B_SCP_Policy',false)
            ? MAD4B_SCP_Policy::mutation_gate_status():[];
        return [
            'contract'=>self::CONTRACT,'site_uuid'=>$effective['site_uuid']??'',
            'company_origin'=>home_url('/'),
            'site_profile_revision'=>(int)($profile['revision']??0),
            'site_profile_oauth_enabled'=>(bool)MAD4B_SCP_Site_Profile::oauth_enabled(),
            'oauth_runtime_ready'=>(bool)($oauth['effective']??false),
            'site_profile_write_enabled'=>(bool)MAD4B_SCP_Site_Profile::write_enabled(),
            'governed_write_ready'=>(bool)($gate['effective']??false),
            'effective_media_policy'=>$effective,
            'content_jobs'=>MAD4B_Media_Review_Hierarchy_V1::media_queue_snapshot(),
            'media_apply_progress'=>MAD4B_Media_Review_Hierarchy_V1::applied_media_snapshot(),
            'media_transport'=>self::media_transport_snapshot(),
            'central_policy_mutation_allowed'=>false,
            'company_local_control_supported'=>true,
            'mcp_oauth_write_available'=>!empty($oauth['effective'])
                &&MAD4B_SCP_Site_Profile::write_enabled()
                &&!empty($gate['effective']),
            'read_only'=>true,'mutation_performed'=>false
        ];
    }
    public static function status($input=[]){
        $r=self::read_permission($input);
        if(is_wp_error($r))return $r;
        return self::state_snapshot();
    }
    public static function planned_state($input){
        if(!self::company_site()||!is_array($input)
           ||array_keys($input)!==['mode'])
            return self::error('mad4b_company_mcp_plan_invalid');
        $mode=(string)$input['mode'];
        if(!in_array($mode,['inherit','ai_only','human_and_ai','human_only'],true))
            return self::error('mad4b_company_mcp_mode_invalid');
        $current=MAD4B_Media_Review_Hierarchy_V1::effective();
        $material=[
            'contract'=>self::CONTRACT,'site_uuid'=>$current['site_uuid'],
            'expected_company_revision'=>$current['company_revision'],
            'expected_policy_fingerprint'=>$current['policy_fingerprint'],
            'mode'=>$mode
        ];
        return array_merge($material,[
            'plan_sha256'=>hash('sha256',wp_json_encode($material,JSON_UNESCAPED_SLASHES)),
            'old_effective_mode'=>$current['mode'],
            'current_source'=>$current['source'],
            'central_revision'=>$current['central_revision'],
            'central_policy_mutation_allowed'=>false,
            'images_changed'=>false,
            'photos_reviewed'=>false,
            'content_jobs_changed'=>false,
            'mutation_performed'=>false
        ]);
    }
    public static function plan($input=[]){
        $r=self::read_permission($input);
        if(is_wp_error($r))return $r;
        return self::planned_state($input);
    }
    public static function apply($input=[]){
        $permission=self::write_permission($input);
        if(is_wp_error($permission))return $permission;
        if(!is_array($input)||count($input)!==5)
            return self::error('mad4b_company_mcp_apply_payload_invalid');
        $keys=['mode','site_uuid','expected_company_revision',
            'expected_policy_fingerprint','plan_sha256'];
        $given=array_keys($input);sort($given);sort($keys);
        if($given!==$keys || !is_int($input['expected_company_revision']))
            return self::error('mad4b_company_mcp_apply_schema_invalid');
        $expected=self::planned_state(['mode'=>(string)$input['mode']]);
        if(is_wp_error($expected))return $expected;
        foreach(['mode','site_uuid','expected_company_revision',
                  'expected_policy_fingerprint','plan_sha256'] as $field) {
            if(!is_string($input[$field])&&!is_int($input[$field]))
                return self::error('mad4b_company_mcp_wrong_input_type');
            if((string)$input[$field]!== (string)$expected[$field])
                return self::error('mad4b_company_mcp_plan_stale_or_wrong_site');
        }
        return MAD4B_Media_Review_Hierarchy_V1::remote_company_apply(
            $input['mode'],$input['site_uuid'],
            $input['expected_company_revision'],
            $input['expected_policy_fingerprint'],
            $input['plan_sha256']
        );
    }
}
MAD4B_Company_Media_MCP_V1::boot();

