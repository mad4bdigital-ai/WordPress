<?php
/** Review candidate: read-only projection of existing original owner review interfaces. */
if (!defined('ABSPATH')) exit;
final class MAD4B_Authority_Enrollment_Read_Interface {
    const API='mad4b-host-v3/v1';
    const ABILITY='mad4b/authority-enrollment-status';
    const DELEGATION_ABILITY='mad4b/authority-delegation-preview';
    public static function boot(){
        add_action('rest_api_init',array(__CLASS__,'routes'));
        add_action('wp_abilities_api_init',array(__CLASS__,'ability'),46);
        add_action('wp_abilities_api_init',array(__CLASS__,'delegation_ability'),46);
        if (defined('WP_CLI') && WP_CLI) {
            WP_CLI::add_command('mad4b authority enrollment-status', array(__CLASS__, 'cli_status'));
        }
        add_action('admin_footer',array(__CLASS__,'panel'),40);
        add_action('admin_post_mad4b_save_authority_mode_draft',array(__CLASS__,'handle_mode_draft'));
    }
    public static function cli_status($args, $assoc_args) {
        if ($args || $assoc_args) WP_CLI::error('No target or business arguments accepted.');
        $result = self::read();
        if (is_wp_error($result)) WP_CLI::error($result->get_error_message());
        WP_CLI::line(wp_json_encode($result, JSON_UNESCAPED_SLASHES));
    }
    public static function permission(){
        if(!class_exists('MAD4B_Host_V3_Owner_Console',false) || !class_exists('MAD4B_Host_V3_Remote_Handoff',false))return new WP_Error('original_enrollment_read_provider_missing','Original review provider unavailable.',array('status'=>503));
        $p=MAD4B_Host_V3_Owner_Console::view_permission();
        return $p===true || is_wp_error($p) ? $p : new WP_Error('original_enrollment_permission_denied','Original review permission denied.',array('status'=>403));
    }
    /** Inventory of the original native principal path, never a permission decision. */
    public static function native_provider_inventory():array{
        $provider='MAD4B_SCP_Delegation_Mode';
        $loaded=class_exists($provider,false)&&is_callable([$provider,'native_write_abilities'])&&is_callable([$provider,'selected_mode']);
        $registry=function_exists('wp_get_ability');
        $declared=$loaded?$provider::native_write_abilities():array();
        $registered=array();$missing=array();
        foreach($declared as $name){
            if(!is_string($name))continue;
            $ability=$registry?wp_get_ability($name):null;
            if(is_object($ability)&&is_callable([$ability,'get_name'])&&$ability->get_name()===$name)$registered[]=$name;else $missing[]=$name;
        }
        $management=$loaded&&defined($provider.'::PAGE_SLUG')&&is_callable([$provider,'page'])?constant($provider.'::PAGE_SLUG'):null;
        $catalog=null;
        // Eligibility can change until both registration phases finish.
        // A CLI or Admin request without REST initialization cannot prove
        // negative mount evidence; do not initialize REST merely to observe it.
        $registration_settled=function_exists('did_action')&&function_exists('doing_action')
            &&did_action('wp_abilities_api_init')>0&&did_action('rest_api_init')>0
            &&!doing_action('wp_abilities_api_init')&&!doing_action('rest_api_init');
        if($loaded&&$registry&&$registration_settled&&is_callable(['MAD4B_SCP_Servers','live_write_provider_snapshot'])){
            try{$snapshot=MAD4B_SCP_Servers::live_write_provider_snapshot();if(is_array($snapshot))$catalog=$snapshot;}catch(Throwable $e){$catalog=null;}
        }
        $mounted=array();$not_mounted=array();
        if($catalog!==null)foreach($registered as $name){
            if(!array_key_exists($name,$catalog)){$not_mounted[]=$name;continue;}
            if(!is_string($catalog[$name])||!preg_match('~^[a-zA-Z0-9_.:/-]{1,160}$~D',$catalog[$name])){
                $catalog=null;$mounted=array();$not_mounted=array();break;
            }
            $mounted[$name]=$catalog[$name];
        }
        return array('contract'=>'mad4b.native-wordpress-principal-inventory.v1','management_page_slug'=>$management,'scope'=>'local_wordpress_only','provider_loaded'=>$loaded,'registry_available'=>$registry,
            'principal_mode'=>$loaded?$provider::selected_mode():null,'registered_abilities'=>$registered,'unobserved_abilities'=>$missing,
            'write_catalog_observed'=>$catalog!==null,'mounted_write_providers'=>$mounted,'registered_not_mounted'=>$not_mounted,
            'registration_complete'=>$loaded&&$registry&&count($declared)>0&&!$missing,'execution_ready'=>false,'authorization_conferred'=>false);
    }
    /** Recovery requirements are distinct from the normal execution policy. */
    public static function administrative_recovery_review():array{
        return array('contract'=>'mad4b.administrative-recovery-review.v1',
            'state'=>'INDEPENDENT_RECOVERY_PROVIDER_NOT_VERIFIED',
            'requirements'=>array('authenticated_administrator','independent_policy_admission',
                'exact_component_scope','backup_and_rollback','independent_audit_readback'),
            'normal_execution_policy_preserved'=>true,'activation_supported'=>false,
            'authorization_conferred'=>false);
    }
    public static function authority_mode_review(){
        $principal = class_exists('MAD4B_SCP_Delegation_Mode',false) ? MAD4B_SCP_Delegation_Mode::selected_mode() : null;
        return array('contract'=>'mad4b.authority-mode-review.v1','observed_mcp_principal_mode'=>$principal,'native_provider_inventory'=>self::native_provider_inventory(),
            'administrative_recovery'=>self::administrative_recovery_review(),
            'current_host_policy_unchanged'=>true,'modes'=>array(
                array('id'=>'independent','state'=>'EXISTING_HOST_AUTHORITY'),
                array('id'=>'wordpress_native','state'=>'DESIGN_REVIEW_ONLY'),
                array('id'=>'hybrid','state'=>'DESIGN_REVIEW_ONLY')),
            'protected_host_operations_use_original_policy'=>true,'automatic_fallback'=>false,
            'activation_supported'=>false,'authorization_conferred'=>false,'dispatch_attempted'=>false);
    }
    /** Resolve a proposed policy for review only. Never an execution decision. */
    public static function proposed_mode(array $proposal,string $company,string $environment){
        $modes=array_column(self::authority_mode_review()['modes'],'id');
        if(!preg_match('/^[a-z][a-z0-9-]{2,47}$/D',$company)||!in_array($environment,array('staging','production'),true)
            ||array_diff(array_keys($proposal),array('central','companies','environments'))
            ||!in_array($proposal['central']??null,$modes,true)
            ||!is_array($proposal['companies']??array())||!is_array($proposal['environments']??array()))
            return new WP_Error('authority_mode_proposal_invalid','Invalid authority policy proposal.');
        foreach($proposal['companies']??array() as $key=>$mode)
            if(!is_string($key)||!preg_match('/^[a-z][a-z0-9-]{2,47}$/D',$key)||!in_array($mode,$modes,true))return new WP_Error('authority_mode_proposal_invalid','Invalid company mode.');
        foreach($proposal['environments']??array() as $key=>$mode)
            if(!is_string($key)||!preg_match('/^[a-z][a-z0-9-]{2,47}:(staging|production)$/D',$key)||!in_array($mode,$modes,true))return new WP_Error('authority_mode_proposal_invalid','Invalid environment mode.');
        $exact=$company.':'.$environment;
        $level=isset($proposal['environments'][$exact])?'environment':(isset($proposal['companies'][$company])?'company':'central');
        $mode=$proposal['environments'][$exact]??$proposal['companies'][$company]??$proposal['central'];
        return array('contract'=>'mad4b.authority-mode-migration-preview.v1','company'=>$company,'environment'=>$environment,
            'proposed_mode'=>$mode,'proposed_source'=>$level,'effective_policy_changed'=>false,'activation_supported'=>false,
            'original_checks_preserved'=>true,'authorization_conferred'=>false,'automatic_fallback'=>false);
    }
    /** Immutable, scoped policy review snapshot; never read by execution providers. */
    public static function save_policy_review_snapshot(array $proposal){
        $permission=self::permission();if($permission!==true)return $permission;
        if(!current_user_can('manage_options'))return new WP_Error('mode_draft_denied','Administrative permission required.');
        $identity=MAD4B_Host_V3_Owner_Console::status_data();
        if(!is_array($identity)||($identity['site_identity_verified']??null)!==true||($identity['site_uuid']??null)!==MAD4B_Host_V3_Owner_Console::SITE||($identity['company']??null)!=='mad4b-central'||($identity['environment']??null)!=='staging')return new WP_Error('mode_draft_scope_invalid','Exact central review scope required.');
        $preview=self::proposed_mode($proposal,'mad4b-central','staging');if(is_wp_error($preview))return $preview;
        $companies=$proposal['companies']??array();$environments=$proposal['environments']??array();
        if(count($companies)+count($environments)>500)return new WP_Error('mode_draft_scope_limit','Too many scope overrides.');
        ksort($companies,SORT_STRING);ksort($environments,SORT_STRING);
        $snapshot=array('contract'=>'mad4b.authority-policy-review-snapshot.v1','site_uuid'=>$identity['site_uuid'],
            'proposal'=>array('central'=>$proposal['central'],'companies'=>$companies,'environments'=>$environments),
            'state'=>'DRAFT_ONLY','authorization_conferred'=>false,'effective_policy_changed'=>false);
        $snapshot['snapshot_sha256']=hash('sha256',wp_json_encode($snapshot,JSON_UNESCAPED_SLASHES));
        $key='mad4b_authority_policy_review_snapshot_'.$snapshot['snapshot_sha256'];
        // Insert only; simultaneous identical requests reuse the same immutable record.
        add_option($key,$snapshot,'',false);
        if(get_option($key)!==$snapshot)return new WP_Error('mode_draft_snapshot_conflict','Immutable draft readback differs.');
        return $snapshot;
    }
    const MODE_DRAFT_OPTION='mad4b_authority_mode_review_draft_v1';
    /** Store an administrative design draft only; no runtime reader consumes it. */
    public static function save_mode_draft($mode){
        $permission=self::permission();if($permission!==true)return $permission;
        if(!current_user_can('manage_options'))return new WP_Error('mode_draft_denied','Administrative permission required.');
        $identity=MAD4B_Host_V3_Owner_Console::status_data();
        if(!is_array($identity)||($identity['site_identity_verified']??null)!==true||($identity['site_uuid']??null)!==MAD4B_Host_V3_Owner_Console::SITE||($identity['company']??null)!=='mad4b-central'||($identity['environment']??null)!=='staging')return new WP_Error('mode_draft_scope_invalid','Exact central review scope required.');
        $preview=self::proposed_mode(array('central'=>$mode),'mad4b-central','staging');if(is_wp_error($preview))return $preview;
        $draft=array('contract'=>'mad4b.authority-mode-review-draft.v1','site_uuid'=>$identity['site_uuid'],'proposed_central_mode'=>$mode,'state'=>'DRAFT_ONLY','authorization_conferred'=>false);
        $draft['draft_sha256']=hash('sha256',wp_json_encode($draft,JSON_UNESCAPED_SLASHES));
        update_option(self::MODE_DRAFT_OPTION,$draft,false);
        if(get_option(self::MODE_DRAFT_OPTION)!==$draft)return new WP_Error('mode_draft_readback_failed','Draft readback failed.');
        return $draft;
    }
    private static function saved_mode_draft(string $uuid):?array{
        $draft=get_option(self::MODE_DRAFT_OPTION,false);
        if(!is_array($draft)||array_keys($draft)!==array('contract','site_uuid','proposed_central_mode','state','authorization_conferred','draft_sha256')||($draft['contract']??null)!=='mad4b.authority-mode-review-draft.v1'||$draft['site_uuid']!==$uuid||$draft['state']!=='DRAFT_ONLY'||$draft['authorization_conferred']!==false||!in_array($draft['proposed_central_mode'],array_column(self::authority_mode_review()['modes'],'id'),true)||!is_string($draft['draft_sha256']))return null;
        $digest=$draft['draft_sha256'];unset($draft['draft_sha256']);
        if(!hash_equals(hash('sha256',wp_json_encode($draft,JSON_UNESCAPED_SLASHES)),$digest))return null;
        return $draft+array('draft_sha256'=>$digest);
    }
    public static function handle_mode_draft(){
        check_admin_referer('mad4b_save_authority_mode_draft');
        $mode=is_string($_POST['proposed_mode']??null)?wp_unslash($_POST['proposed_mode']):null;
        $result=self::save_mode_draft($mode);if(is_wp_error($result))wp_die(esc_html($result->get_error_message()));
        wp_safe_redirect(admin_url('admin.php?page=mad4b-host-v3-owner-review'),303);exit;
    }
    public static function read($input=array()){
        $p=self::permission();if($p!==true)return $p;
        if(!is_array($input) || $input!==array())return new WP_Error('exact_local_scope_only','No target override is accepted.',array('status'=>422));
        $s=MAD4B_Host_V3_Owner_Console::status_data();
        $remote=MAD4B_Host_V3_Remote_Handoff::remote_status(null);
        if(is_wp_error($remote))return $remote;
        if(!is_object($remote) || !method_exists($remote,'get_data'))return new WP_Error('original_enrollment_reader_invalid','Original response unavailable.',array('status'=>503));
        $r=$remote->get_data();
        if(!is_array($s) || !is_array($r) || ($s['contract']??null)!=='mad4b.original305.owner-v3-console-status.v1' || ($r['contract']??null)!=='mad4b.original305.remote-owner-status.v1' || !is_string($r['plan_sha256']??null) || !preg_match('/^[a-f0-9]{64}$/D',$r['plan_sha256']))return new WP_Error('original_enrollment_reader_invalid','Original response contract invalid.',array('status'=>503));
        $p=self::permission();if($p!==true)return $p;
        if(($s['site_uuid']??null)!==MAD4B_Host_V3_Owner_Console::SITE || ($r['site_uuid']??null)!==$s['site_uuid'] || ($s['environment']??null)!=='staging' || ($s['company']??null)!=='mad4b-central' || ($s['site_identity_verified']??null)!==true)return new WP_Error('original_enrollment_scope_mismatch','Original scope could not be verified.',array('status'=>409));
        if(!is_array($s['current']??null) || !is_string($s['current']['state']??null) || !is_bool($s['standing_write_enabled']??null) || !is_bool($r['signed_root_offer_present']??null))return new WP_Error('original_enrollment_evidence_invalid','Original evidence fields invalid.',array('status'=>503));
        $offer=$r['signed_root_offer_present'];
        return array('contract'=>'mad4b.authority-enrollment-read-interface.v1','company'=>$s['company'],'environment'=>$s['environment'],'site_uuid'=>$s['site_uuid'],'read_only'=>true,'original_review_plan_sha256'=>$r['plan_sha256'],'original318_reported_state'=>$s['current']['state']??'UNKNOWN','root_offer_reported_by_original_reader'=>$offer,'exact_offer_binding_verified_by_interface'=>false,'next_step'=>$offer?'VERIFY_EXACT_ORIGINAL_OFFER_AND_REVIEW_RECEIVER':'CHECK_CENTRAL_OWNER_REGISTRATION','operator_action'=>$offer
            ? 'Verify the existing signed offer against this exact plan and its original approval receiver.'
            : 'On the enrolled central host, run the registrar register action with --operation owner.identity.enroll. It reuses the active owner or verifies a signed first registration from the fixed issuer intake.',
            'review_scope'=>'EXISTING_ORIGINAL_HOST_REVIEW','authority_mode_review'=>self::authority_mode_review(),'foundational_owner_registration_verified_by_interface'=>false,'approval_receiver_verified_by_interface'=>false,'request_user_approval_now'=>false,'responsibility'=>'technical_operator','standing_write_reported_by_original_reader'=>($s['standing_write_enabled']??null)===true,'approval_issued'=>false,'enrollment_issued'=>false,'write_authorized_by_interface'=>false,'dispatch_attempted'=>false);
    }
    public static function delegation_preview($input=array()){
        $r=self::read($input);if(is_wp_error($r))return $r;
        return self::delegation_from_read($r);
    }
    private static function delegation_from_read(array $r){
        $plan=MAD4B_Host_V3_Owner_Console::plan_data();
        if(is_wp_error($plan))return $plan;
        if(!is_array($plan) || !is_array($plan['plan']??null))return new WP_Error('original_delegation_plan_invalid','Original review plan response invalid.',array('status'=>503));
        $p=self::permission();if($p!==true)return $p;
        if(($plan['plan']['site_uuid']??null)!==$r['site_uuid'] || ($plan['plan']['company']??null)!==$r['company'] || ($plan['plan']['environment']??null)!==$r['environment'] || !is_string($plan['plan_sha256']??null) || !preg_match('/^[a-f0-9]{64}$/D',$plan['plan_sha256']))return new WP_Error('original_delegation_plan_mismatch','Original review plan is unavailable or mismatched.',array('status'=>409));
        if(($plan['contract']??null)!=='mad4b.original305.owner-v3-review-plan-result.v1' || ($plan['plan']['contract']??null)!=='mad4b.original305.owner-v3-review-plan.v1' || ($plan['plan']['original318_state']??null)!==$r['original318_reported_state'] || ($plan['plan']['write_authorized']??null)!==false || !hash_equals($r['original_review_plan_sha256'],$plan['plan_sha256']) || !hash_equals($plan['plan_sha256'],hash('sha256',wp_json_encode($plan['plan'],JSON_UNESCAPED_SLASHES))))return new WP_Error('original_delegation_plan_generation_changed','Original review plan changed during the read.',array('status'=>409));
        $record=$plan['existing_request']??null;
        $recorded=is_array($record) && is_string($record['request_id']??null) && preg_match('/^[a-f0-9]{32}$/D',$record['request_id'])===1;
        $freshness='NOT_RECORDED';
        if($recorded){
            $created=$record['created_epoch']??null;
            $ttl=$plan['expires_review_request_after_seconds']??null;
            $freshness='UNVERIFIED';
            if(is_int($created) && is_int($ttl) && $ttl>0 && $created>0 && $created<=time()){
                $freshness=time()-$created<$ttl?'WITHIN_REPORTED_WINDOW':'EXPIRED_REPORTED_WINDOW';
            }
        }
        return array('contract'=>'mad4b.authority-delegation-preview.v1','delegating_site_uuid'=>$r['site_uuid'],'activation_operation'=>'authority.persistent.activate','revocation_operation'=>'authority.persistent.revoke','delegation_receipt_state'=>'NOT_VERIFIED_BY_THIS_INTERFACE','company'=>$r['company'],'environment'=>$r['environment'],'site_uuid'=>$r['site_uuid'],'statement'=>'I request standing delegation for the registered principal to perform operations already authorized within this exact company and environment, until revoked.','original_review_plan_sha256'=>$plan['plan_sha256'],'review_already_recorded'=>$recorded,'original_review_request_id'=>$recorded?$record['request_id']:null,'review_record_freshness'=>$freshness,'repeat_review_recommended'=>false,'next_step'=>$r['next_step'],'review_only'=>true,'not_valid_as_owner_intent'=>true,'authorization_conferred'=>false,'approval_issued'=>false,'enrollment_issued'=>false,'write_authorized'=>false);
    }
    private static function rest_input($request){
        if(!($request instanceof WP_REST_Request))return new WP_Error('invalid_rest_request','REST request required.',array('status'=>400));
        if(!in_array($request->get_method(),array('GET','HEAD'),true))return new WP_Error('read_only_method_required','Read-only method required.',array('status'=>405));
        // WordPress routing and cookie nonce are transport parameters, not business input.
        $query=$request->get_query_params();
        unset($query['rest_route'],$query['_wpnonce']);
        if($query!==array() || $request->get_body()!=='' || $request->get_body_params()!==array() || $request->get_file_params()!==array())return new WP_Error('exact_local_scope_only','No business input or request body is accepted.',array('status'=>422));
        return true;
    }
    public static function delegation_rest($request){
        $p=self::permission();if($p!==true)return $p;
        $valid=self::rest_input($request);if(is_wp_error($valid))return $valid;
        $r=self::delegation_preview();if(is_wp_error($r))return $r;$response=rest_ensure_response($r);$response->header('Cache-Control','private, no-store, max-age=0');return $response;
    }
    public static function rest($request){
        $p=self::permission();if($p!==true)return $p;
        $valid=self::rest_input($request);if(is_wp_error($valid))return $valid;
        $r=self::read();if(is_wp_error($r))return $r;$response=rest_ensure_response($r);$response->header('Cache-Control','private, no-store, max-age=0');return $response;
    }
    public static function routes(){register_rest_route(self::API,'/enrollment-status',array('methods'=>WP_REST_Server::READABLE,'callback'=>array(__CLASS__,'rest'),'permission_callback'=>array(__CLASS__,'permission')));register_rest_route(self::API,'/delegation-preview',array('methods'=>WP_REST_Server::READABLE,'callback'=>array(__CLASS__,'delegation_rest'),'permission_callback'=>array(__CLASS__,'permission')));}
    // Track the exact objects created by this source, not names supplied by
    // another plugin. Discovery is structural; it never grants a tools/call.
    private static $owned_read_abilities=array();
    private static function register_owned_read($name,array $args){
        $ability=wp_register_ability($name,$args);
        if($ability instanceof WP_Ability)self::$owned_read_abilities[$name]=$ability;
        return $ability;
    }
    public static function read_ability_names(){
        if(!class_exists('MAD4B_Host_V3_Owner_Console',false) || !class_exists('MAD4B_Host_V3_Remote_Handoff',false)
            || !class_exists('WP_Abilities_Registry',false))return array();
        $registry=WP_Abilities_Registry::get_instance();
        if(!is_object($registry) || !method_exists($registry,'get_all_registered'))return array();
        $names=array();
        foreach($registry->get_all_registered() as $name=>$ability){
            if(!($ability instanceof WP_Ability) || ($ability!== (self::$owned_read_abilities[$name]??null))
                || $ability!==wp_get_ability($name) || $ability->get_name()!==$name || $ability->get_category()!=='mad4b-read')continue;
            $meta=$ability->get_meta();$mcp=$meta['mcp']??array();$annotations=$meta['annotations']??array();
            if(($meta['public']??null)!==false || ($meta['show_in_rest']??null)!==false
                || ($mcp['public']??null)!==false || ($mcp['type']??null)!=='tool' || ($mcp['surface']??null)!=='read'
                || ($annotations['readonly']??null)!==true || ($annotations['destructive']??null)!==false
                || ($annotations['idempotent']??null)!==true)continue;
            $names[]=$name;
        }
        sort($names,SORT_STRING);
        // Discovery only. The original server validates descriptors after catalog composition.
        return $names;
    }
    public static function ability(){
        if(!function_exists('wp_register_ability') || (function_exists('wp_has_ability') && wp_has_ability(self::ABILITY)))return;
        self::register_owned_read(self::ABILITY,array('label'=>'Authority Enrollment Status','description'=>'Read existing original local enrollment review state; no authority issued.','category'=>'mad4b-read','execute_callback'=>array(__CLASS__,'read'),'permission_callback'=>array(__CLASS__,'permission'),'input_schema'=>array('type'=>'object','additionalProperties'=>false,'default'=>array()),'output_schema'=>array('type'=>'object','additionalProperties'=>true),'meta'=>array('public'=>false,'show_in_rest'=>false,'mcp'=>array('public'=>false,'type'=>'tool','surface'=>'read'),'annotations'=>array('readonly'=>true,'destructive'=>false,'idempotent'=>true))));
    }
    public static function delegation_ability(){
        if(!function_exists('wp_register_ability') || (function_exists('wp_has_ability') && wp_has_ability(self::DELEGATION_ABILITY)))return;
        self::register_owned_read(self::DELEGATION_ABILITY,array('label'=>'Authority Delegation Preview','description'=>'Preview an unsigned original-scope review statement. No approval or grant.','category'=>'mad4b-read','execute_callback'=>array(__CLASS__,'delegation_preview'),'permission_callback'=>array(__CLASS__,'permission'),'input_schema'=>array('type'=>'object','additionalProperties'=>false,'default'=>array()),'output_schema'=>array('type'=>'object','additionalProperties'=>true),'meta'=>array('public'=>false,'show_in_rest'=>false,'mcp'=>array('public'=>false,'type'=>'tool','surface'=>'read'),'annotations'=>array('readonly'=>true,'destructive'=>false,'idempotent'=>true))));
    }
    // Presentation only: these rows describe observed evidence, never authorize actions.
    private static function lifecycle_rows(array $r, $draft){
        $preview_ok=is_array($draft);
        $recorded=$preview_ok && ($draft['review_already_recorded']??false)===true;
        return array(
            array('Global Owner Registration','Not verified by this interface','Technical operator','Qualify the foundational registration reader and approval receiver.','Owner review after receiver verification.'),
            array('Authority Policy','Not verified by this interface','Technical operator','Read the applicable authoritative policy.','Owner decision only for an actual policy review.'),
            array('Persistent Delegation',$recorded?'Review recorded — not a grant ('.$draft['review_record_freshness'].')':($preview_ok?'Unsigned preview available':'Review status unavailable'),'Technical operator','Verify the original grant and revocation state.','Do not repeat a recorded review.'),
            array('Company & Environment Scope','Local review scope verified','Technical operator',$r['company'].' / '.$r['environment'].' / '.$r['site_uuid'],'Other companies and environments are not assessed here.'),
            array('Activation & Verification',($r['standing_write_reported_by_original_reader']?'Standing Write reported — not independently verified here':'Standing Write not reported'),'Technical operator','Original318: '.$r['original318_reported_state'].'. Exact grant and execution verification required.','No activation action is supplied by this interface.'),
            array('Revocation & Recovery','Not verified by this interface','Technical operator','Verify the original revocation and recovery providers.','Owner decision through an authorized receiver when applicable.'),
        );
    }
    private static function mode_review_panel(array $review){
        echo '<section class="notice notice-info inline" aria-label="Authority mode review"><h2>Authority Mode — policy review</h2><p>Host authorization remains unchanged. WordPress principal selection is not host authority.</p><table class="widefat striped"><thead><tr><th>Mode</th><th>Readiness</th></tr></thead><tbody>';
        foreach($review['modes'] as $mode)echo '<tr><th scope="row">'.esc_html($mode['id']).'</th><td>'.esc_html($mode['state']).'</td></tr>';
        $inventory=$review['native_provider_inventory'];
        echo '</tbody></table>';
        $recovery=$review['administrative_recovery'];
        echo '<h3>Administrative Recovery</h3><p>'.esc_html($recovery['state']).'. Normal execution policy remains unchanged.</p><ul>';
        foreach($recovery['requirements'] as $requirement)echo '<li>'.esc_html($requirement).'</li>';
        echo '</ul><p>Recovery activation is not available in this review interface.</p>';
        if(!empty($inventory['management_page_slug'])&&current_user_can('manage_options')){
            echo '<p><a href="'.esc_url(admin_url('admin.php?page='.$inventory['management_page_slug'])).'">Manage original WordPress principal mode</a></p>';
        }
        if($inventory['registered_abilities']||$inventory['unobserved_abilities']){
            echo '<details><summary>Local WordPress capability inventory</summary><ul>';
            foreach($inventory['registered_abilities'] as $name)echo '<li>'.esc_html($name).' — Registered</li>';
            foreach($inventory['unobserved_abilities'] as $name)echo '<li>'.esc_html($name).' — Not observed</li>';
            echo '</ul><p>Registration is local to this site. Exact actor and operation permissions still apply.</p></details>';
        }
        if($inventory['write_catalog_observed']){
            echo '<p>Write catalog: '.esc_html((string)count($inventory['mounted_write_providers'])).' mounted / '.esc_html((string)count($inventory['registered_abilities'])).' registered.</p>';
            if($inventory['registered_not_mounted']){
                echo '<details><summary>Registered but not mounted</summary><ul>';
                foreach($inventory['registered_not_mounted'] as $name)echo '<li>'.esc_html($name).'</li>';
                echo '</ul></details>';
            }
        }else echo '<p>Write catalog observation unavailable.</p>';
        echo '<p>Native WordPress provider: '.esc_html((string)count($inventory['registered_abilities'])).' registered / '.esc_html((string)(count($inventory['registered_abilities'])+count($inventory['unobserved_abilities']))).' declared. Registration is not execution permission.</p><p>Observed MCP principal mode: '.esc_html($review['observed_mcp_principal_mode']??'Unavailable').'. No mode activation or automatic fallback is available here.</p></section>';
    }
    private static function mode_draft_panel(array $r){
        if(!current_user_can('manage_options')||self::permission()!==true)return;
        $saved=self::saved_mode_draft($r['site_uuid']);
        echo '<section class="notice notice-info inline"><h2>Central Authority Policy — draft only</h2><p>Save a proposed default mode for review. This does not activate a mode, grant access or change any site policy.</p>';
        if($saved)echo '<p>Saved draft: '.esc_html($saved['proposed_central_mode']).'</p>';
        echo '<form method="post" action="'.esc_url(admin_url('admin-post.php')).'"><input type="hidden" name="action" value="mad4b_save_authority_mode_draft"><label for="mad4b-mode-draft">Proposed central mode</label> <select id="mad4b-mode-draft" name="proposed_mode">';
        foreach($r['authority_mode_review']['modes'] as $mode)echo '<option value="'.esc_attr($mode['id']).'"'.selected($saved['proposed_central_mode']??'independent',$mode['id'],false).'>'.esc_html($mode['id']).'</option>';
        echo '</select>';wp_nonce_field('mad4b_save_authority_mode_draft');submit_button('Save draft only','secondary');echo '</form></section>';
    }
    private static function lifecycle_panel(array $r,$draft){
        echo '<section class="notice notice-info" aria-labelledby="mad4b-lifecycle-title"><h2 id="mad4b-lifecycle-title">Authority lifecycle — readiness and responsibilities</h2>';
        echo '<p><strong>Owner action:</strong> no new approval request is verified by this interface. The technical operator must establish the applicable receiver. The table is read-only and does not replace original approval controls.</p>';
        echo '<div style="overflow-x:auto"><table class="widefat striped"><caption>Exact local review scope only; not a fleet-wide authority assessment.</caption><thead><tr>';
        foreach(array('Stage','Evidence status','Current responsibility','Next technical step','Owner involvement') as $heading)echo '<th scope="col">'.esc_html($heading).'</th>';
        echo '</tr></thead><tbody>';
        foreach(self::lifecycle_rows($r,$draft) as $row){
            echo '<tr><th scope="row">'.esc_html($row[0]).'</th>';
            foreach(array_slice($row,1) as $cell)echo '<td>'.esc_html($cell).'</td>';
            echo '</tr>';
        }
        echo '</tbody></table></div></section>';
    }
    public static function panel(){
        if(!is_admin() || ($_GET['page']??'')!=='mad4b-host-v3-owner-review' || self::permission()!==true)return;
        echo '<div id="mad4b-authority-enrollment-diagnostics" style="min-width:0;max-width:100%;overflow-wrap:anywhere">';
        $r=self::read();if(is_wp_error($r)){
            echo '<section class="notice notice-warning" aria-label="Authority enrollment status"><p><strong>Original review status unavailable.</strong> Technical verification required. This interface cannot confirm a new owner action.</p></section>';
            self::finish_diagnostics();
            return;
        }
        echo '<section class="notice notice-info" aria-label="Authority enrollment status"><p><strong>Authority Enrollment — Read-only</strong> · '.esc_html($r['next_step']).'</p><p>Original318: '.esc_html($r['original318_reported_state']).' · Signed Root offer: '.($r['root_offer_reported_by_original_reader']?'reported; exact review binding not verified here':'not reported').'. No authority is issued by this interface.</p><p>Central WordPress: review and status only. VPS Root: technical maintenance and authorized recovery. Foundational registration and its approval receiver are not verified by this interface. Do not treat a recorded review as Global Owner registration or active standing Write.</p></section>';
        $draft=self::delegation_from_read($r);if(self::permission()!==true){self::finish_diagnostics();return;}self::mode_review_panel($r['authority_mode_review']);self::mode_draft_panel($r);self::lifecycle_panel($r,$draft);if(!is_wp_error($draft))echo '<section class="notice notice-info"><p><strong>Delegation review preview — not approval</strong></p><p>'.esc_html($draft['statement']).'</p><p>'.($draft['review_already_recorded']?'Review already recorded; do not repeat it.':'Technical operator: verify the applicable original review receiver before requesting any owner action.').' This preview is not a signed intent.</p></section>';
        self::finish_diagnostics();
    }
    private static function finish_diagnostics(){
        echo '</div>';
        echo <<<'HTML'
<script>
(function(){
 function place(){
  const panel=document.getElementById('mad4b-authority-enrollment-diagnostics');
  const page=document.querySelector('.mad4b-host-v3');
  if(!panel||!page)return;
  const advanced=page.querySelector('.mad4b-human .human-extra');
  if(advanced)advanced.appendChild(panel);
  else page.appendChild(panel);
 }
 if(document.readyState==='loading')document.addEventListener('DOMContentLoaded',place);
 else place();
})();
</script>
HTML;
    }
}
MAD4B_Authority_Enrollment_Read_Interface::boot();
