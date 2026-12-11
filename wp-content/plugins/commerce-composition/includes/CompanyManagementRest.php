<?php
declare(strict_types=1);
namespace Commerce\Composition;
require_once __DIR__.'/LifecycleAccess.php';

/**
 * Tenant-bound, read-oriented admin REST facade. The canonical Site Profile
 * owns tenant identity. Domain providers own rules, data and all mutations.
 * Company definitions only narrow what is visible; never grant abilities.
 */
final class CompanyManagementRest
{
    private const PROFILE_OPTION='commerce_management_company_definitions_v1';
    private const CONTRACT='commerce.management.company.v1';
    private const ROUTE='commerce-composition/v1';
    private const DOMAINS=[
        'forms'=>['owner'=>'fluent_forms','source'=>'native_form_submissions','mode'=>'source_read'],
        'services'=>['owner'=>'wordpress_cpts','source'=>'published_service_products','mode'=>'source_read'],
        'rates'=>['owner'=>'domain_rate_providers','source'=>'canonical_cpt_rates','mode'=>'provider_read'],
        'reviews'=>['owner'=>'commerce_request_review','source'=>'request_registry','mode'=>'native_review'],
        'quotes'=>['owner'=>'domain_pricing_engines','source'=>'verified_quote_receipts','mode'=>'preview_only'],
        'tasks'=>['owner'=>'fluentboards','source'=>'native_task_links','mode'=>'native_task'],
        'orders'=>['owner'=>'woocommerce_hpos','source'=>'woocommerce_orders','mode'=>'not_authorized'],
        'inventory'=>['owner'=>'domain_inventory_providers','source'=>'provider_inventory','mode'=>'not_authorized'],
        'payments'=>['owner'=>'woocommerce_payment_provider','source'=>'gateway_receipts','mode'=>'not_authorized'],
        'suppliers'=>['owner'=>'supplier_provider','source'=>'provider_confirmation','mode'=>'not_authorized'],
        'crm'=>['owner'=>'fluentcrm','source'=>'consent_bound_contact_links','mode'=>'read_only'],
        'workflows'=>['owner'=>'commerce_workflow_jobs','source'=>'native_queue','mode'=>'governed_existing'],
        'accounting'=>['owner'=>'accounting_provider','source'=>'certified_financial_ledger','mode'=>'not_authorized'],
        'users'=>['owner'=>'wordpress_core','source'=>'effective_site_capabilities','mode'=>'governed_read']
    ];
    private static function auth():bool {
        // An enrolled tenant may configure its sources before Request Review is on.
        return current_user_can('manage_options')||
            current_user_can('commerce_review_requests');
    }
    private static function reviewAuth():bool {
        return self::auth()&&RequestReview::enabled();
    }
    private static function profile():array|\WP_Error {
        if(!class_exists('MAD4B_SCP_Site_Profile'))
            return new \WP_Error('management_site_profile_unavailable');
        $p=\MAD4B_SCP_Site_Profile::profile();
        $s=\MAD4B_SCP_Site_Profile::status();
        if(!is_array($p)||!is_array($s)||
           ($p['contract']??null)!=='mad4b.site-profile.v2'||
           !is_string($p['site_uuid']??null)||$p['site_uuid']===''||
           (int)($p['revision']??0)<1)
            return new \WP_Error('management_site_profile_unenrolled');
        return ['uuid'=>$p['site_uuid'],'revision'=>(int)$p['revision'],
            'environment'=>(string)($p['environment']??'unknown'),
            'digest'=>(string)($s['profile_digest']??''),
            'status'=>$s];
    }
    private static function definition(array $profile):array {
        $raw=get_option(self::PROFILE_OPTION,[]);
        $source='canonical_defaults';
        $issues=[];
        $visible=array_fill_keys(array_keys(self::DOMAINS),false);
        $formRoles=[];
        $sourceTypes=['services'=>[],'rates'=>[]];
        $rolePersonas=[];
        $revision=0;
        if(is_array($raw)&&$raw!==[]){
            $bound=($raw['contract']??null)===self::CONTRACT
                &&is_string($raw['site_uuid']??null)
                &&hash_equals($profile['uuid'],$raw['site_uuid'])
                &&(int)($raw['site_profile_revision']??-1)===$profile['revision']
                &&is_string($raw['site_profile_digest']??null)
                &&$profile['digest']!==''
                &&hash_equals($profile['digest'],$raw['site_profile_digest'])
                &&($raw['environment']??null)===$profile['environment']
                &&is_int($raw['revision']??null)&&$raw['revision']>=1;
            if(!$bound){
                // A copied, stale or foreign policy cannot authorize a route.
                $source='definition_invalid';
                $issues[]='company_definition_binding_mismatch';
                $visible=array_fill_keys(array_keys(self::DOMAINS),false);
            }else{
                $source='site_bound_definition';
                $revision=$raw['revision'];
                $domains=$raw['domains']??[];
                if(!is_array($domains)){
                    $source='definition_invalid';$issues[]='company_domains_invalid';
                    $visible=array_fill_keys(array_keys(self::DOMAINS),false);
                }else{
                    foreach($visible as $domain=>$on)
                        if(array_key_exists($domain,$domains))$visible[$domain]=$domains[$domain]===true;
                }
                $sources=$raw['source_types']??[];
                if(is_array($sources)){
                    foreach($sourceTypes as $domain=>$_){
                        $candidates=$sources[$domain]??[];
                        if(!is_array($candidates))continue;
                        foreach(array_slice($candidates,0,16) as $type){
                            if(!is_string($type)||!preg_match('/^[a-z][a-z0-9_-]{1,31}$/D',$type)
                                ||in_array($type,['post','page','attachment','shop_order',
                                    'shop_order_refund','revision','user_request'],true)
                                ||!post_type_exists($type))continue;
                            $postType=get_post_type_object($type);
                            if(!is_object($postType)||!($postType->show_ui??false))continue;
                            $sourceTypes[$domain][]=$type;
                        }
                        $sourceTypes[$domain]=array_values(array_unique($sourceTypes[$domain]));
                    }
                }
                $assignments=$raw['role_personas']??[];
                if(is_array($assignments)){
                    foreach($assignments as $persona=>$slug)
                        if(is_string($persona)&&preg_match('/^[a-z][a-z0-9_]{1,48}$/D',$persona)
                            &&is_string($slug)&&preg_match('/^[a-z][a-z0-9_-]{1,60}$/D',$slug)
                            &&get_role($slug)!==null&&count($rolePersonas)<30)
                            $rolePersonas[$persona]=$slug;
                }
                $roles=$raw['form_roles']??[];
                if(is_array($roles)){
                    foreach($roles as $name=>$id)
                        if(is_string($name)&&preg_match('/^[a-z][a-z0-9_]{1,48}$/D',$name)
                            &&is_int($id)&&$id>0&&count($formRoles)<30)
                            $formRoles[$name]=$id;
                }
            }
        }
        // The canonical source for configured intake forms stays the
        // native Request Inbox policy. Only include true cross-references.
        $inquiries=get_option('commerce_unqualified_inquiry_form_ids',[]);
        $formIds=is_array($inquiries)?array_values(array_unique(array_filter(
            array_map('intval',$inquiries),static fn($n)=>$n>0))):[];
        return ['contract'=>self::CONTRACT,'source'=>$source,'revision'=>$revision,
            'issues'=>$issues,'domains'=>$visible,'form_roles'=>$formRoles,
            'source_types'=>$sourceTypes,'role_personas'=>$rolePersonas,'inquiry_form_ids'=>array_slice($formIds,0,50),
            'read_only_definition'=>true];
    }
    /** Administrative read scope shared with source-owned engine diagnostics. */
    public static function inspectorContext():array|\WP_Error {
        if(!LifecycleAccess::can('commerce_manage_operations'))
            return new \WP_Error('management_engine_admin_required');
        return self::context();
    }
    private static function context():array|\WP_Error {
        $p=self::profile();
        if(is_wp_error($p))return $p;
        $d=self::definition($p);
        $s=$p['status'];
        $writeReady=$d['source']==='site_bound_definition'
            &&($s['authority_ready']??false)===true
            &&($s['write_enabled']??false)===true
            &&($s['origin_match']??false)===true
            &&($s['environment_match']??false)===true
            &&($s['deployment_binding_match']??false)===true
            &&($s['profile_authority_quarantined']??true)===false;
        $blockers=$d['issues'];
        if($d['source']!=='site_bound_definition')
            $blockers[]='company_definition_not_site_bound';
        foreach(['authority_ready','write_enabled','origin_match','environment_match',
                 'deployment_binding_match'] as $field)
            if(($s[$field]??false)!==true)$blockers[]='site_profile_'.$field.'_missing';
        if(($s['profile_authority_quarantined']??true)!==false)
            $blockers[]='site_profile_authority_quarantined';
        return ['site_uuid'=>$p['uuid'],'site_profile_revision'=>$p['revision'],
            'environment'=>$p['environment'],'definition'=>$d,
            'write_ready'=>$writeReady,'write_blockers'=>array_values(array_unique($blockers))];
    }
    private static function respond(array $payload):\WP_REST_Response {
        $res=new \WP_REST_Response(['schema'=>'commerce.management.rest.v1']+$payload,200);
        $res->header('Cache-Control','private,no-store');
        return $res;
    }
    private static function nativeRoutes():array
    {
        return [
            'form_configuration'=>'GET /configuration/{parent_id}',
            'request_review'=>'GET /request-reviews/{request_id}',
            'request_lifecycle'=>'GET /request-reviews/{request_id}/lifecycle',
            'review_decision'=>'POST /request-reviews/{request_id}/decide',
            'task_inspection'=>'GET /request-reviews/{request_id}/task',
            'supplier_readiness'=>'GET /request-reviews/{request_id}/supplier-readiness',
            'intake_case'=>'GET /intake-cases/{request_id}',
            'workflow_definitions'=>'GET /workflow-actions',
            'workflow_jobs'=>'GET /workflow-jobs',
            'company_definitions'=>'GET /management/definitions',
            'company_resources'=>'GET /management/resources',
            'company_catalog'=>'GET /management/catalog',
            'company_roles'=>'GET /management/roles',
            'company_engines'=>'GET /management/engines',
            'company_commerce_policy'=>'GET /management/commerce-policy',
            'company_commerce_policy_resolve'=>'GET /management/commerce-policy/resolve/{source_id}',
            'company_commerce_policy_validate'=>'POST /management/commerce-policy/validate',
            'company_commerce_policy_commands'=>'POST /management/commerce-policy/commands',
            'company_product_context'=>'GET /management/product-context/{source_id}',
            'company_requests'=>'GET /management/requests',
            'company_request_actions'=>'GET /management/requests/{request_id}/actions',
            'company_command'=>'POST /management/requests/{request_id}/commands'
        ];
    }
    /** Read-only initial company definition from the original Rate registry.
     * The enrolled Control Plane remains the owner of definition writes.
     */
    public static function onboardingPreview():array|\WP_Error {
        return self::onboardingCandidate(false);
    }
    private static function onboardingCandidate(bool $allowExisting):array|\WP_Error {
        if(!current_user_can('manage_options')||!current_user_can('manage_woocommerce'))
            return new \WP_Error('management_onboarding_permission_denied');
        $p=self::profile();if(is_wp_error($p))return $p;
        $existing=get_option(self::PROFILE_OPTION,null);
        if(!$allowExisting&&$existing!==null)
            return new \WP_Error('management_onboarding_existing_definition_requires_review');
        if(!preg_match('/^[a-f0-9]{64}$/D',$p['digest']))
            return new \WP_Error('management_onboarding_profile_digest_invalid');
        $registry=RateProvenance::registry();if(is_wp_error($registry))return $registry;
        $services=[];$rates=[];$relations=[];
        foreach($registry['definitions'] as $row){
            if(!is_array($row))return new \WP_Error('management_onboarding_rate_mapping_invalid');
            $rate=$row['rate_post_type']??null;$parent=$row['parent_post_type']??null;$meta=$row['parent_meta']??null;
            foreach([$rate,$parent] as $type){
                if(!is_string($type)||!preg_match('/^[a-z][a-z0-9_-]{1,31}$/D',$type)
                    ||in_array($type,['post','page','attachment','shop_order','shop_order_refund','revision','user_request'],true)
                    ||!post_type_exists($type)||!(get_post_type_object($type)->show_ui??false))
                    return new \WP_Error('management_onboarding_source_type_invalid');
            }
            if($rate===$parent||isset($relations[$rate])||!is_string($meta)||!preg_match('/^_?[a-zA-Z][a-zA-Z0-9_-]{0,119}$/D',$meta))
                return new \WP_Error('management_onboarding_rate_mapping_invalid');
            $rates[]=$rate;$services[]=$parent;$relations[$rate]=['parent_post_type'=>$parent,'parent_meta'=>$meta];
        }
        $services=array_values(array_unique($services));sort($services);sort($rates);ksort($relations);
        if(!$rates||count($rates)>16||count($services)>16||array_intersect($rates,$services))
            return new \WP_Error('management_onboarding_source_scope_invalid');
        $domains=array_fill_keys(array_keys(self::DOMAINS),false);$domains['services']=$domains['rates']=true;
        $candidate=['contract'=>self::CONTRACT,'site_uuid'=>$p['uuid'],'site_profile_revision'=>$p['revision'],
            'site_profile_digest'=>$p['digest'],'environment'=>$p['environment'],'revision'=>1,
            'domains'=>$domains,'form_roles'=>[],'source_types'=>['services'=>$services,'rates'=>$rates],'role_personas'=>[]];
        $fresh=self::profile();$r2=RateProvenance::registry();
        if(is_wp_error($fresh)||$fresh!==$p||is_wp_error($r2)||$r2!==$registry||get_option(self::PROFILE_OPTION,null)!==$existing)
            return new \WP_Error('management_onboarding_source_changed');
        return ['contract'=>'commerce.management.onboarding-preview.v1','definition_candidate'=>$candidate,
            'native_rate_relations'=>$relations,'candidate_sha256'=>hash('sha256',wp_json_encode([$candidate,$relations])),
            'definition_owner'=>'enrolled_control_plane','requires_owner_review'=>true,
            'mutation_performed'=>false,'financial_execution_authorized'=>false];
    }
    /** Typed create-only CAS. No caller-supplied option key, value or identity.
     * Local authenticated owner path only until a remote exact-job provider is admitted.
     */
    public static function onboardingInitializePermission():bool {
        if(!current_user_can('manage_options')||!current_user_can('manage_woocommerce')
            ||!is_callable(['MAD4B_SCP_Policy','can_mutate'])
            ||!is_callable(['MAD4B_SCP_Policy','can_approve_mutations'])
            ||!is_callable(['MAD4B_SCP_Identity_Context','current'])
            ||!is_callable(['MAD4B_SCP_Delegation_Mode','verified_wordpress_user'])
            ||!is_callable(['MAD4B_SCP_Site_Profile','user_is_enrolled']))return false;
        $identity=\MAD4B_SCP_Identity_Context::current();
        if(!is_array($identity)||!empty($identity['authenticated'])
            ||''!==(string)($identity['subject_type']??'')
            ||'mcp'===(string)($identity['origin']??''))return false;
        $user=\MAD4B_SCP_Delegation_Mode::verified_wordpress_user($identity);
        return is_object($user)&&(int)($user->ID??0)>0&&(int)$user->ID===get_current_user_id()
            &&\MAD4B_SCP_Site_Profile::user_is_enrolled((int)$user->ID)
            &&\MAD4B_SCP_Policy::can_approve_mutations()===true
            &&\MAD4B_SCP_Policy::can_mutate()===true;
    }
    public static function initializeOnboardingDefinition($input):array|\WP_Error {
        global $wpdb;
        if(!self::onboardingInitializePermission())return new \WP_Error('management_onboarding_write_permission_denied');
        if(!is_array($input)||count($input)!==1||!is_string($input['expected_candidate_sha256']??null)
            ||!preg_match('/^[a-f0-9]{64}$/D',$input['expected_candidate_sha256']))
            return new \WP_Error('management_onboarding_write_input_invalid');
        $p=self::profile();if(is_wp_error($p))return $p;
        $status=$p['status'];
        foreach(['authority_ready','write_enabled','origin_match','environment_match','deployment_binding_match'] as $key)
            if(($status[$key]??null)!==true)return new \WP_Error('management_onboarding_site_write_not_ready');
        if(($status['profile_authority_quarantined']??null)!==false)return new \WP_Error('management_onboarding_site_write_not_ready');
        $review=self::onboardingCandidate(true);if(is_wp_error($review))return $review;
        if(!hash_equals($review['candidate_sha256'],$input['expected_candidate_sha256']))
            return new \WP_Error('management_onboarding_candidate_changed');
        $candidate=$review['definition_candidate'];
        $existing=get_option(self::PROFILE_OPTION,null);
        if($existing!==null){
            if($existing!==$candidate)return new \WP_Error('management_onboarding_existing_definition_requires_review');
            $ctx=CompanyCommercePolicy::context();
            if(is_wp_error($ctx)||!$ctx['site_write_ready'])return new \WP_Error('management_onboarding_readback_unconfirmed');
            return ['contract'=>'commerce.management.onboarding-initialize.v1','state'=>'unchanged',
                'candidate_sha256'=>$review['candidate_sha256'],'definition_revision'=>1,
                'mutation_performed'=>false,'financial_execution_authorized'=>false];
        }
        $fresh=self::onboardingCandidate(false);
        if(is_wp_error($fresh)||$fresh!==$review||self::profile()!==$p||!self::onboardingInitializePermission())
            return new \WP_Error('management_onboarding_source_changed');
        $changed=$wpdb->query($wpdb->prepare(
            "INSERT IGNORE INTO {$wpdb->options} (option_name, option_value, autoload) VALUES (%s, %s, %s)",
            self::PROFILE_OPTION,maybe_serialize($candidate),'no'
        ));
        wp_cache_delete(self::PROFILE_OPTION,'options');wp_cache_delete('notoptions','options');wp_cache_delete('alloptions','options');
        if($changed!==1||!empty($wpdb->last_error))return new \WP_Error('management_onboarding_concurrent_create_conflict');
        $ctx=CompanyCommercePolicy::context();$after=self::onboardingCandidate(true);
        if(get_option(self::PROFILE_OPTION,null)!==$candidate||is_wp_error($ctx)||!$ctx['site_write_ready']
            ||is_wp_error($after)||$after!==$review||self::profile()!==$p)
            return new \WP_Error('management_onboarding_readback_unconfirmed');
        return ['contract'=>'commerce.management.onboarding-initialize.v1','state'=>'initialized',
            'candidate_sha256'=>$review['candidate_sha256'],'definition_revision'=>1,
            'mutation_performed'=>true,'financial_execution_authorized'=>false];
    }
    public static function definitions():\WP_REST_Response|\WP_Error {
        $context=self::context();
        if(is_wp_error($context))return self::error($context);
        $domains=[];
        foreach(self::DOMAINS as $id=>$v){
            $domains[$id]=$v+['enabled'=>$context['definition']['domains'][$id]===true,
                'mutation_authorized'=>false];
        }
        $onboarding=null;
        if(current_user_can('manage_options')&&current_user_can('manage_woocommerce')&&$context['definition']['source']==='canonical_defaults'){
            $preview=self::onboardingPreview();
            $onboarding=is_wp_error($preview)?['error'=>$preview->get_error_code()]:$preview;
        }
        return self::respond(['site_uuid'=>$context['site_uuid'],
            'onboarding_preview'=>$onboarding,
            'site_profile_revision'=>$context['site_profile_revision'],
            'environment'=>$context['environment'],
            'definition'=>$context['definition'],
            'provider_catalog'=>$domains,
            'native_routes'=>self::nativeRoutes(),
            'write_ready'=>$context['write_ready'],
            'write_blockers'=>$context['write_blockers']]);
    }
    public static function resources(\WP_REST_Request $r):\WP_REST_Response|\WP_Error {
        $ctx=self::context();
        if(is_wp_error($ctx))return self::error($ctx);
        $domain=(string)$r->get_param('domain');
        if($domain!==''&&!array_key_exists($domain,self::DOMAINS))
            return self::failure('management_domain_not_registered',404);
        $provider=$domain!==''?[$domain=>self::DOMAINS[$domain]]:self::DOMAINS;
        $data=[];
        foreach($provider as $name=>$definition){
            $enabled=$ctx['definition']['domains'][$name]===true;
            $data[$name]=$definition+['enabled'=>$enabled,
                'state'=>$enabled?'provider_owned':'disabled_by_company_definition',
                'commerce_write_authorized'=>false,
                'source_verified'=>false];
        }
        return self::respond(['site_uuid'=>$ctx['site_uuid'],'resources'=>$data,
            'no_implicit_capability_grants'=>true]);
    }
    /** Paginated, published source identities; no private post content/prices. */
    /** Effective role definitions, not personal WP_User records. */
    public static function roles():\WP_REST_Response|\WP_Error
    {
        $ctx=self::context();
        if(is_wp_error($ctx))return self::error($ctx);
        if($ctx['definition']['domains']['users']!==true)
            return self::failure('management_resource_disabled',403);
        if(!current_user_can('manage_options'))
            return self::failure('management_role_audit_admin_required',403);
        $wpRoles=wp_roles();
        if(!$wpRoles||!is_array($wpRoles->roles))
            return self::failure('management_roles_unavailable',422);
        $caps=[
            'edit_posts','publish_posts','edit_users','list_users',
            'promote_users','manage_options','manage_woocommerce',
            'commerce_review_requests','commerce_manage_request_tasks',
            'commerce_approve_request_processing'
        ];
        $results=[];
        foreach(array_slice($wpRoles->roles,0,100,true) as $slug=>$role){
            if(!is_string($slug)||!is_array($role))continue;
            $permissions=[];
            $defined=get_role($slug);
            if(!$defined)continue;
            foreach($caps as $cap)$permissions[$cap]=$defined->has_cap($cap);
            $personas=[];
            foreach($ctx['definition']['role_personas'] as $persona=>$roleSlug)
                if($roleSlug===$slug)$personas[]=$persona;
            $results[]=[
                'role_slug'=>$slug,
                'personas'=>$personas,
                'capabilities'=>$permissions,
                'excess_privilege_review'=>($permissions['edit_users']||
                    $permissions['promote_users'])&&!$permissions['manage_options'],
                'wp_user_records_disclosed'=>false,
                'role_mutation_authorized'=>false
            ];
        }
        return self::respond([
            'site_uuid'=>$ctx['site_uuid'],'source'=>'wordpress_site_role_definitions',
            'roles'=>$results,'wp_user_records_disclosed'=>false,
            'role_mutation_authorized'=>false
        ]);
    }
    public static function catalog(\WP_REST_Request $r):\WP_REST_Response|\WP_Error {
        $ctx=self::context();
        if(is_wp_error($ctx))return self::error($ctx);
        $domain=(string)$r->get_param('domain');
        if(!in_array($domain,['services','rates'],true))
            return self::failure('management_catalog_domain_invalid',400);
        if($ctx['definition']['domains'][$domain]!==true)
            return self::failure('management_resource_disabled',403);
        $allowed=$ctx['definition']['source_types'][$domain];
        if(!$allowed)
            return self::respond(['site_uuid'=>$ctx['site_uuid'],'domain'=>$domain,
                'items'=>[],'pagination'=>['page'=>1,'page_size'=>0,'total'=>0],
                'source_status'=>'company_source_types_not_configured']);
        $type=(string)$r->get_param('type');
        if($type!==''&&!in_array($type,$allowed,true))
            return self::failure('management_source_type_not_registered',403);
        $page=max(1,(int)$r->get_param('page'));
        $limit=max(1,min(50,(int)$r->get_param('page_size')));
        $query=new \WP_Query([
            'post_type'=>$type!==''?$type:$allowed,
            'post_status'=>'publish','posts_per_page'=>$limit,
            'paged'=>$page,'fields'=>'ids','orderby'=>'ID','order'=>'DESC',
            'ignore_sticky_posts'=>true,'suppress_filters'=>true,
            'no_found_rows'=>false
        ]);
        $items=[];
        foreach($query->posts as $id){
            $id=(int)$id;
            if(!in_array(get_post_type($id),$allowed,true))continue;
            $items[]=['id'=>$id,'source_type'=>get_post_type($id),
                'title'=>wp_strip_all_tags((string)get_the_title($id)),
                'published'=>true,'price_authorized'=>false,
                'supplier_booking_authorized'=>false];
        }
        return self::respond(['site_uuid'=>$ctx['site_uuid'],
            'domain'=>$domain,'items'=>$items,
            'pagination'=>['page'=>$page,'page_size'=>$limit,
                'total'=>(int)$query->found_posts],
            'source_status'=>'company_registered_wp_cpt',
            'no_financial_authority'=>true]);
    }
    public static function requestList(\WP_REST_Request $r):\WP_REST_Response|\WP_Error {
        $ctx=self::context();
        if(is_wp_error($ctx))return self::error($ctx);
        if($ctx['definition']['domains']['reviews']!==true)
            return self::failure('management_resource_disabled',403);
        $rows=RequestReview::listing((int)$r->get_param('page'),
            (int)$r->get_param('page_size'));
        if(is_wp_error($rows))return self::error($rows);
        return self::respond(['site_uuid'=>$ctx['site_uuid'],
            'results'=>$rows,'source_owner'=>'commerce_request_review']);
    }
    public static function requestRead(\WP_REST_Request $r):\WP_REST_Response|\WP_Error {
        $ctx=self::context();
        if(is_wp_error($ctx))return self::error($ctx);
        if($ctx['definition']['domains']['reviews']!==true)
            return self::failure('management_resource_disabled',403);
        $id=(int)$r['request_id'];
        $item=LifecycleReadiness::inspect($id);
        if(is_wp_error($item))return self::error($item);
        return self::respond(['site_uuid'=>$ctx['site_uuid'],
            'request'=>$item,'source_owner'=>'commerce_lifecycle_readiness',
            'write_ready'=>$ctx['write_ready']]);
    }
    public static function actions(\WP_REST_Request $r):\WP_REST_Response|\WP_Error {
        $ctx=self::context();
        if(is_wp_error($ctx))return self::error($ctx);
        if($ctx['definition']['domains']['reviews']!==true)
            return self::failure('management_resource_disabled',403);
        $id=(int)$r['request_id'];
        $read=RequestReview::read($id);
        if(is_wp_error($read))return self::error($read);
        $reviewer=current_user_can('commerce_review_requests')||
            current_user_can('manage_options');
        $manager=current_user_can('commerce_approve_request_processing')||
            current_user_can('manage_options');
        $taskUser=current_user_can('commerce_manage_request_tasks')||
            current_user_can('manage_options');
        $transitions=[];
        foreach(RequestReview::transitionsFor((string)$read['review_state']) as $state){
            $permitted=$reviewer&&($manager||
                !in_array($state,['accepted_for_processing','rejected'],true));
            $transitions[]=['to_state'=>$state,'eligible'=>$permitted,
                'executable'=>$permitted&&$ctx['write_ready'],
                'requires_idempotency_key'=>true,'source_owner'=>'request_review'];
        }
        $task=$ctx['definition']['domains']['tasks']===true&&$taskUser;
        return self::respond(['site_uuid'=>$ctx['site_uuid'],
            'request_id'=>$id,'review_revision'=>$read['revision'],
            'review_state'=>$read['review_state'],'transitions'=>$transitions,
            'reason_codes'=>RequestReview::reasonCodes(),
            'task_ensure'=>['eligible'=>$task,'executable'=>$task&&$ctx['write_ready'],
                'source_owner'=>'fluentboards_task_bridge'],
            'commercial_actions'=>['quote_final_approve'=>false,'traveler_accept'=>false,
                'woo_order_create'=>false,'payment_capture'=>false,
                'supplier_booking_create'=>false,'accounting_post'=>false],
            'write_ready'=>$ctx['write_ready'],
            'write_blockers'=>$ctx['write_blockers']]);
    }
    public static function command(\WP_REST_Request $r):\WP_REST_Response|\WP_Error {
        $ctx=self::context();
        if(is_wp_error($ctx))return self::error($ctx);
        // The Site Profile authority and deployment binding gate is
        // mandatory even for existing bounded review/task operations.
        if(!$ctx['write_ready'])return self::failure('management_site_authority_not_ready',409);
        $body=$r->get_json_params();
        if(!is_array($body)||array_is_list($body))
            return self::failure('management_command_payload_invalid',400);
        $key=(string)$r->get_header('idempotency-key');
        if(!preg_match('/^[A-Za-z0-9._:-]{16,128}$/D',$key))
            return self::failure('management_idempotency_key_required',400);
        $uuid=$body['site_uuid']??null;
        $revision=$body['site_profile_revision']??null;
        if(!is_string($uuid)||!hash_equals($ctx['site_uuid'],$uuid)||
            !is_int($revision)||$revision!==$ctx['site_profile_revision'])
            return self::failure('management_company_context_mismatch',409);
        if(!is_int($body['expected_review_revision']??null)||
            $body['expected_review_revision']<0)
            return self::failure('management_revision_required',400);
        $action=$body['action']??null;
        if(!is_string($action)||!in_array($action,['review.transition','task.ensure'],true))
            return self::failure('management_command_not_registered',404);
        $id=(int)$r['request_id'];
        $read=RequestReview::read($id);
        if(is_wp_error($read))return self::error($read);
        if($read['revision']!==$body['expected_review_revision'])
            return self::failure('management_revision_conflict',409);
        if($action==='review.transition'){
            if($ctx['definition']['domains']['reviews']!==true)
                return self::failure('management_resource_disabled',403);
            $expected=['action','expected_review_revision','reason_code',
                'site_profile_revision','site_uuid','to_state'];
            $given=array_keys($body);sort($expected);sort($given);
            if($expected!==$given||!is_string($body['to_state'])||
                !is_string($body['reason_code']))
                return self::failure('management_command_schema_invalid',400);
            $result=RequestReview::decide($id,$body['to_state'],
                $body['expected_review_revision'],$body['reason_code'],$key);
        }else{
            if($ctx['definition']['domains']['tasks']!==true)
                return self::failure('management_resource_disabled',403);
            $expected=['action','expected_review_revision',
                'site_profile_revision','site_uuid'];
            $given=array_keys($body);sort($expected);sort($given);
            if($expected!==$given||!(
                current_user_can('commerce_manage_request_tasks')||
                current_user_can('manage_options')))
                return self::failure('management_task_action_forbidden',403);
            $result=FluentBoardsTaskBridge::ensure($id);
        }
        if(is_wp_error($result))return self::error($result);
        return self::respond(['source_owner'=>$action==='review.transition'?
            'request_review':'fluentboards_task_bridge','result'=>$result,
            'financial_authority_granted'=>false]);
    }
    private static function error(\WP_Error $error):\WP_Error {
        $code=$error->get_error_code();
        return self::failure($code,str_contains($code,'conflict')?409:422);
    }
    private static function failure(string $code,int $status):\WP_Error {
        return new \WP_Error($code,'Management operation unavailable',
            ['status'=>$status]);
    }
    public static function routes():void {
        $auth=static fn()=>self::auth();
        $reviewAuth=static fn()=>self::reviewAuth();
        $paged=['page'=>['type'=>'integer','minimum'=>1,'default'=>1],
            'page_size'=>['type'=>'integer','minimum'=>1,'maximum'=>50,'default'=>20]];
        register_rest_route(self::ROUTE,'/management/definitions',[
            'methods'=>\WP_REST_Server::READABLE,
            'permission_callback'=>$auth,
            'callback'=>[self::class,'definitions']]);
        register_rest_route(self::ROUTE,'/management/resources',[
            'methods'=>\WP_REST_Server::READABLE,
            'permission_callback'=>$auth,
            'callback'=>[self::class,'resources'],
            'args'=>['domain'=>['type'=>'string','default'=>'']]]);
        register_rest_route(self::ROUTE,'/management/roles',[
            'methods'=>\WP_REST_Server::READABLE,
            'permission_callback'=>static fn()=>self::auth()&&current_user_can('manage_options'),
            'callback'=>[self::class,'roles']]);
        register_rest_route(self::ROUTE,'/management/catalog',[
            'methods'=>\WP_REST_Server::READABLE,
            'permission_callback'=>$auth,
            'callback'=>[self::class,'catalog'],
            'args'=>[
                'domain'=>['type'=>'string','required'=>true],
                'type'=>['type'=>'string','default'=>''],
                'page'=>['type'=>'integer','minimum'=>1,'default'=>1],
                'page_size'=>['type'=>'integer','minimum'=>1,'maximum'=>50,'default'=>20]
            ]]);
        register_rest_route(self::ROUTE,'/management/requests',[
            'methods'=>\WP_REST_Server::READABLE,'permission_callback'=>$reviewAuth,
            'callback'=>[self::class,'requestList'],'args'=>$paged]);
        register_rest_route(self::ROUTE,'/management/requests/(?P<request_id>[1-9][0-9]*)',[
            'methods'=>\WP_REST_Server::READABLE,'permission_callback'=>$reviewAuth,
            'callback'=>[self::class,'requestRead']]);
        register_rest_route(self::ROUTE,
            '/management/requests/(?P<request_id>[1-9][0-9]*)/actions',[
            'methods'=>\WP_REST_Server::READABLE,'permission_callback'=>$reviewAuth,
            'callback'=>[self::class,'actions']]);
        register_rest_route(self::ROUTE,
            '/management/requests/(?P<request_id>[1-9][0-9]*)/commands',[
            'methods'=>\WP_REST_Server::CREATABLE,
            'permission_callback'=>$reviewAuth,'callback'=>[self::class,'command']]);
    }
    public static function onboardingAbilityAvailable():bool {
        return is_callable(['MAD4B_SCP_Site_Profile','profile'])
            &&is_callable(['MAD4B_SCP_Site_Profile','status'])
            &&is_callable([RateProvenance::class,'registry']);
    }
    public static function executeOnboardingPreview($input=[]):array|\WP_Error {
        if(!is_array($input)||$input!==[])return new \WP_Error('management_onboarding_input_invalid');
        if(!self::onboardingAbilityAvailable())return new \WP_Error('management_onboarding_provider_unavailable');
        return self::onboardingPreview();
    }
    public static function registerAbilities():void {
        if(!function_exists('wp_register_ability')||!self::onboardingAbilityAvailable())return;
        $name='mad4b/commerce-onboarding-preview';
        if(!function_exists('wp_has_ability')||!wp_has_ability($name))wp_register_ability($name,[
            'label'=>'Commerce onboarding preview',
            'description'=>'Discover the exact tenant-bound initial Commerce definition from native Rate relations. Read only; no policy writes, authority grants or sales.',
            'category'=>'mad4b-read',
            'input_schema'=>['type'=>'object','additionalProperties'=>false],
            'output_schema'=>['type'=>'object','additionalProperties'=>true],
            'permission_callback'=>static fn()=>self::onboardingAbilityAvailable()&&current_user_can('manage_options')&&current_user_can('manage_woocommerce'),
            'execute_callback'=>[self::class,'executeOnboardingPreview'],
            'meta'=>['show_in_rest'=>true,'mcp'=>['public'=>false,'type'=>'tool','surface'=>'read'],
                'annotations'=>['readonly'=>true,'destructive'=>false,'idempotent'=>true]]
        ]);
        $name='mad4b/commerce-onboarding-initialize';
        if(!is_callable(['MAD4B_SCP_Policy','can_mutate'])||!is_callable(['MAD4B_SCP_Delegation_Mode','verified_wordpress_user'])
            ||(function_exists('wp_has_ability')&&wp_has_ability($name)))return;
        wp_register_ability($name,[
            'label'=>'Initialize reviewed Commerce definition',
            'description'=>'Create the exact reviewed tenant-local definition once. Existing local WordPress owner authority only; no remote execution or sale activation.',
            'category'=>'mad4b-write',
            'input_schema'=>['type'=>'object','additionalProperties'=>false,'required'=>['expected_candidate_sha256'],
                'properties'=>['expected_candidate_sha256'=>['type'=>'string','pattern'=>'^[a-f0-9]{64}$']]],
            'output_schema'=>['type'=>'object','additionalProperties'=>true],
            'permission_callback'=>[self::class,'onboardingInitializePermission'],
            'execute_callback'=>[self::class,'initializeOnboardingDefinition'],
            'meta'=>['show_in_rest'=>false,'public'=>false,'annotations'=>['readonly'=>false,'destructive'=>false,'idempotent'=>true]]
        ]);
    }
    public static function bootstrap():void {
        add_action('rest_api_init',[self::class,'routes']);
        add_action('wp_abilities_api_init',[self::class,'registerAbilities'],61);
    }
}
