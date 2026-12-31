<?php
/**
 * Source-bound, non-authorizing work plan for Company Reconcile and Start Company.
 * Uses the original staged capability policy; never copies tenant values or
 * accepts caller-supplied PASS as an independent target provider receipt.
 */
defined('ABSPATH') || exit;
require_once __DIR__ . '/class-mad4b-company-reconcile-depth-audit.php';
if(!class_exists('MAD4B_Company_Reconcile_Work_Plan_V1',false)){
final class MAD4B_Company_Reconcile_Work_Plan_V1 {
 const CONTRACT='mad4b.company-reconcile.work-plan.v1';
 const ABILITY='mad4b/company-managed-solution-review';
 private static $registered_solution_ability=null;
 public static function registration_matches():bool {
  return is_object(self::$registered_solution_ability)&&function_exists('wp_get_ability')
    &&wp_get_ability(self::ABILITY)===self::$registered_solution_ability;
 }
 public static function solution_permission():bool {
  return self::permission()===true&&function_exists('is_user_logged_in')&&is_user_logged_in()
    &&class_exists('MAD4B_SCP_Policy',false)&&MAD4B_SCP_Policy::can_read()===true&&MAD4B_SCP_Policy::can_admin()===true;
 }
 public static function register_abilities():void {
  if(!class_exists('MAD4B_Company_Portfolio_Manager_V1',false)||!MAD4B_Company_Portfolio_Manager_V1::staging()
     ||!function_exists('wp_register_ability')||!function_exists('wp_has_ability')
     ||wp_has_ability(self::ABILITY)||!is_callable([__CLASS__,'managed_solution_groups']))return;
  self::$registered_solution_ability=wp_register_ability(self::ABILITY,[
   'label'=>'Company Managed Solution Review',
   'description'=>'Group supplied source-level MAD4B solution lifecycle plans by stable identity, preserving exact candidate evidence and conflicts. Does not probe installed sites, grant execution or retire solutions.',
   'category'=>'mad4b-read','permission_callback'=>[__CLASS__,'solution_permission'],
   'execute_callback'=>[__CLASS__,'solution_review'],
   'input_schema'=>['type'=>'object','additionalProperties'=>false,'required'=>['plans'],
     'properties'=>['plans'=>['type'=>'array','maxItems'=>200,'items'=>['type'=>'object','additionalProperties'=>true]]]],
   'output_schema'=>['type'=>'object','additionalProperties'=>true],
   'meta'=>['public'=>false,'show_in_rest'=>false,'mcp'=>['public'=>false,'type'=>'tool','surface'=>'read'],
     'annotations'=>['readonly'=>true,'destructive'=>false,'idempotent'=>true]]
  ]);
 }
 public static function solution_review($input=[]){
  if(!self::solution_permission())return new WP_Error('mad4b_solution_review_denied','Central administrative read permission required',['status'=>403]);
  if(!is_array($input)||array_diff(array_keys($input),['plans'])||!is_array($input['plans']??null)
     ||!array_is_list($input['plans'])||count($input['plans'])>200)
   return new WP_Error('mad4b_solution_review_invalid','Expected a bounded list of lifecycle plans',['status'=>422]);
  $encoded=wp_json_encode($input);
  if(!is_string($encoded)||strlen($encoded)>1048576)
   return new WP_Error('mad4b_solution_review_too_large','Lifecycle plans exceed the review budget',['status'=>413]);
  return self::managed_solution_groups($input['plans']);
 }
 public static function solution_rest($request){
  if(!self::solution_permission())return new WP_Error('mad4b_solution_review_denied','Central administrative read permission required',['status'=>403]);
  if(strlen($request->get_body())>1048576)
   return new WP_Error('mad4b_solution_review_too_large','Lifecycle plans exceed the review budget',['status'=>413]);
  $result=self::solution_review($request->get_json_params());
  if(is_wp_error($result))return $result;
  $response=rest_ensure_response($result);
  if($response instanceof WP_REST_Response)$response->header('Cache-Control','private, no-store, max-age=0');
  return $response;
 }

 private static function scope(string $stage,string $check,array $policy):string {
  $custom=$policy['reconcile_ownership_by_check'][$check]??null;
  if(is_string($custom)&&in_array($custom,['shared_definition','tenant_owned','site_generated','reconnect','never_clone','inspect_only','mixed'],true))return $custom;
  if(in_array($check,['wpml_translations','post_taxonomy_schema','jetengine_queries_options','fluent_form_definitions',
   'elementor_theme_conditions','provider_dependency_graph','plugin_activation','source_scope','dynamic_tag_bindings','mu_presentation_dependencies','frontend_shortcodes'],true))return 'shared_definition';
  if(in_array($check,['hero_and_css_assets','elementor_visual_css_source_readback','elementor_initial_ajax_css_parity','jetsmartfilters_target_index'],true))return 'site_generated';
  if(in_array($check,['payment_checkout','outbound_notifications','provider_account_connections'],true))return 'reconnect';
  if(in_array($check,['user_verifier_continuity','original_authority'],true))return 'never_clone';
  if(in_array($check,['brand_kit_page_options','eligible_content_manifest','post_term_relationships','internal_link_target_readback','tenant_field_mapping','pricing_and_booking','media_provenance'],true))return 'tenant_owned';
  return $stage==='bootstrap'?'inspect_only':'tenant_owned';
 }
 private static function action(string $scope):string {
  return match($scope){
   'shared_definition'=>'diff_semantic_definition_then_governed_transfer',
   'mixed'=>'separate_generic_definitions_from_company_values_then_remap_local_references',
   'site_generated'=>'regenerate_target_native_cache_then_visual_readback',
   'tenant_owned'=>'preserve_company_values_and_reconcile_references',
   'reconnect'=>'reconnect_via_company_approved_provider',
   'never_clone'=>'verify_original_local_authority_without_copy',
   default=>'collect_source_target_evidence_and_review'
  };
 }
 private static function acceptance(string $check):string {
  if(in_array($check,['desktop_visual_render','mobile_visual_render','all_public_languages_render','interactive_filters_and_forms','elementor_initial_ajax_css_parity'],true))
   return 'target_browser_locale_interaction_and_independent_readback';
  if(in_array($check,['payment_checkout','pricing_and_booking','outbound_notifications'],true))
   return 'tenant_authorized_commerce_contract_readback_no_test_charge';
  if(in_array($check,['media_provenance','hero_and_css_assets'],true))
   return 'target_attachment_identity_license_and_display_readback';
  return 'target_original_provider_readback_bound_to_site_and_manifest';
 }
 /**
  * Reuses the existing center-only, identity-bound host WP-CLI observation.
  * No remote REST GET, credentials or shell execution from HTTP requests.
  * A fresh unsigned observation can advance diagnostics but never close a
  * required Original 313 provider receipt.
  */
 public static function original_policy():array {
  $file=WPMU_PLUGIN_DIR.'/company-start-reconcile/policy.json';
  if(!is_file($file)||is_link($file)||!is_readable($file))return [];
  $size=filesize($file);
  if(!is_int($size)||$size<10||$size>120000)return [];
  $decoded=json_decode((string)file_get_contents($file),true);
  if(!is_array($decoded)
    ||($decoded['contract']??'')!=='mad4b.company-start-reconcile-completeness.v1'
    ||!is_array($decoded['stages']??null))return [];
  return $decoded;
 }
 /** Fast, synchronous and mutation-free company admission assessment. */
 public static function inspect(string $company,string $requestedEnvironment='production'):array|WP_Error {
  if(!class_exists('MAD4B_Company_Portfolio_Manager_V1',false)
    ||!MAD4B_Company_Portfolio_Manager_V1::staging())
   return new WP_Error('mad4b_reconcile_central_identity_required',
     'Exact central Company Manager identity is required',['status'=>403]);
  if(!preg_match('/^[a-z][a-z0-9-]{2,47}$/D',$company)
    ||!in_array($requestedEnvironment,['staging','production'],true))
   return new WP_Error('mad4b_reconcile_invalid_scope',
     'Valid exact company/environment required',['status'=>422]);
  $policy=self::original_policy();
  if(!$policy)return new WP_Error('mad4b_reconcile_policy_missing',
      'Original source policy unavailable',['status'=>503]);
  $registered=[];
  if(class_exists('MAD4B_Company_Environment_Registry_V2',false))
   foreach(['staging','production'] as $env){
    $row=MAD4B_Company_Environment_Registry_V2::target($company,$env);
    if(is_array($row))$registered[$env]=$row;
   }
  $report=[];
  if(class_exists('MAD4B_Company_Readiness_Governance',false)){
   $all=get_option(MAD4B_Company_Readiness_Governance::STORE,[]);
   if(is_array($all)&&is_array($all[$company]??null))$report=$all[$company];
  }
  $plan=self::build($company,$registered,$policy,$report);
  $matchedBinding=null;
  if($registered){
   $binding=MAD4B_Company_Portfolio_Manager_V1::company_binding($company);
   $matchedBinding=!is_wp_error($binding)
    &&is_array($binding)
    &&($binding['company_code']??'')===$company;
  }
  $target=$plan['environment_inventory'][$requestedEnvironment]??null;
  $plan['requested_environment']=$requestedEnvironment;
  $plan['requested_environment_registered']=is_array($target);
  $plan['company_binding_verified']=$matchedBinding;
  // A Production-local WP-CLI observation is never reused as a Staging
  // observation, even if the same company appears in both environments.
  if($requestedEnvironment!=='production'
     ||!is_array($target)
     ||($plan['observed_runtime']['environment']??'')!==$requestedEnvironment
        &&($plan['observed_runtime']['state']??'')==='LOCAL_WORDPRESS_OBSERVED_UNSIGNED'){
   $plan['observed_runtime']=[
    'state'=>'NOT_OBSERVED_FOR_REQUESTED_ENVIRONMENT',
    'environment'=>$requestedEnvironment,
    'evidence_level'=>'none',
    'original_313_signed'=>false,
    'full_company_reconcile_verified'=>false,
    'write_authorized'=>false,
    'reason'=>'do_not_reuse_other_environment_readback',
   ];
   if(!$target){
    $plan['next_action']='REGISTER_OR_VERIFY_EXACT_ENVIRONMENT_SITE_IDENTITY';
   }
  }
  if($registered && $matchedBinding!==true){
   $plan['state']='IDENTITY_REGISTRY_REVIEW_REQUIRED';
   $plan['next_action']='RECONCILE_COMPANY_BINDING_BEFORE_SITE_OPERATIONS';
  }
  $plan['authority_mode_assessment']=self::authority_mode_assessment($company,$requestedEnvironment,$matchedBinding===true?$target:null);
  $plan['managed_solution_observation']=self::managed_solution_observation($company,$requestedEnvironment,$matchedBinding===true?$target:null);
  $plan['federated_catalog_observation']=self::federated_catalog_observation($company,$requestedEnvironment,$matchedBinding===true?$target:null);
  $plan['environment_is_not_interchangeable']=true;
  $plan['full_clone_admission']='NOT_AUTHORIZED_BY_RECONCILE_PLAN';
  $plan['clone_preservation_contract']=[
   'code_and_generic_schema'=>'compare_semantically_before_transfer',
   'company_woocommerce_settings'=>'preserve_company',
   'fluent_form_submissions_and_destinations'=>'preserve_company',
   'elementor_kit_and_brand_options'=>'preserve_company',
   'rank_math_and_seo_metadata'=>'preserve_company',
   'site_uuid_and_owner_users'=>'never_clone',
   'wpml_languages_and_translation_links'=>'target_identity_remap',
   'currency_and_tax_policies'=>'preserve_company',
   'guest_rendered_css_and_filters'=>'regenerate_on_target',
   'payment_secrets_and_api_credentials'=>'reconnect_explicitly',
  ];
  $plan['operation_readiness_path']=
    '/wp-json/mad4b/v1/company-brand-readiness/companies/'.$company.'/reconcile-operations';
  $plan['operation_readiness_is_on_demand']=true;
  // Reuse the original exact-scope readiness reader during an assessment.
  // No separate approval store, grant issuance or execution from this view.
  $plan['release_reconciliation']=null;
  if($matchedBinding===true&&is_array($target)&&!empty($target['site_uuid'])
     &&is_callable(['MAD4B_Company_Reconcile_Operation_Readiness_V1','inspect'])){
   $readiness=MAD4B_Company_Reconcile_Operation_Readiness_V1::inspect($company,$requestedEnvironment,$target['site_uuid']);
   if(is_array($readiness))$plan['release_reconciliation']=$readiness['release_reconciliation']??null;
  }
  $plan['operation_readiness_not_a_release_receipt']=true;
  $plan['source_is_master_for_code_not_company_options']=true;
  $plan['existing_target_must_not_be_recreated']=is_array($target);
  $plan['no_company_site_mutation']=true;
  $plan['no_new_site_reserved']=true;
  $plan['no_new_grants_created']=true;
  $plan['native_313_receipts_required_before_publication']=true;
  return $plan;
 }
 /** Existing reconciliation consumes the exact-site catalog; never uses a
  * registration or alert count as a successful repair or execution receipt. */
 public static function federated_catalog_observation(string $company,string $environment,?array $target):array {
  $base=['state'=>'NOT_OBSERVED','read_only'=>true,'authorizing'=>false,'reconciliation_verified'=>false,'alert_closure_verified'=>false];
  if(!$target||!is_callable(['MAD4B_Company_Site_Operations_V1','catalog_inspection']))return $base;
  $r=MAD4B_Company_Site_Operations_V1::catalog_inspection(['company'=>$company,'environment'=>$environment,'limit'=>1]);
  if(!is_array($r)||($r['plan']['site_uuid']??null)!==($target['site_uuid']??null)
    ||($r['plan']['canonical_origin']??null)!==($target['canonical_origin']??null)
    ||($r['plan']['environment']??null)!==$environment||($r['authorization_conferred']??null)!==false
    ||($r['registered_count']??null)===null)return $base;
  $base['state']=($r['summary_fresh']??false)===true?'OBSERVED':'STALE';
  return $base+['evidence_sha256'=>$r['evidence_sha256'],'registered_count'=>$r['registered_count'],
   'candidate_count'=>$r['candidate_count'],'operation_count'=>$r['operation_count'],
   'alerts'=>$r['alerts'],'alert_sources'=>$r['alert_sources']??null,
   'configuration_routing'=>$r['configuration_routing']??null,
   'provider_observations'=>$r['provider_observations']??null,'native_observations'=>$r['native_observations']??null,'alert_routes'=>$r['alert_routes']??[],
   'next_action'=>'review_original_provider_and_reconcile_exact_issue','catalog_ability'=>'mad4b/company-remote-catalog'];
 }
 /** Read-only target assessment; central design inventory is not target evidence. */
 public static function authority_mode_assessment(string $company,string $environment,?array $target):array {
  $reader='MAD4B_Authority_Enrollment_Read_Interface';
  $review=is_callable([$reader,'authority_mode_review'])?$reader::authority_mode_review():null;
  $valid=is_array($review)&&($review['contract']??null)==='mad4b.authority-mode-review.v1'
   &&($review['authorization_conferred']??null)===false&&($review['activation_supported']??null)===false;
  $inventory=$valid?($review['native_provider_inventory']??null):null;
  $local=is_array($inventory)&&($inventory['contract']??null)==='mad4b.native-wordpress-principal-inventory.v1'
   &&($inventory['authorization_conferred']??null)===false&&($inventory['execution_ready']??null)===false;
  $profile='MAD4B_SCP_Site_Profile';
  $exact=$target!==null&&is_callable([$profile,'origin_enrolled'])&&is_callable([$profile,'site_uuid'])
   &&is_callable([$profile,'current_origin'])&&is_callable([$profile,'current_environment'])
   &&$profile::origin_enrolled()===true&&!empty($target['site_uuid'])&&!empty($target['canonical_origin'])
   &&$profile::site_uuid()===$target['site_uuid']&&$profile::current_origin()===$target['canonical_origin']
   &&$profile::current_environment()===$environment&&($target['environment']??null)===$environment;
  $remote=$target!==null&&!$exact?self::remote_native_inventory($company,$environment,$target):null;
  $external=$target!==null&&!$exact?self::external_native_inventory($company,$environment,$target):null;
  if($external!==null&&($remote===null||$external['observed_epoch']>$remote['observed_epoch']))$remote=$external;
  return ['contract'=>'mad4b.company-authority-mode-assessment.v1','company'=>$company,'environment'=>$environment,
   'site_uuid'=>$target['site_uuid']??null,'scope_registered'=>$target!==null,
   'central_design_review'=>$valid?array_values($review['modes']??[]):[],
   'central_native_provider_inventory'=>$local?$inventory:null,
   'target_native_provider_inventory'=>$local&&$exact?$inventory:($remote['inventory']??null),
   'target_native_provider_observation'=>$local&&$exact?'EXACT_LOCAL_RUNTIME':($remote['state']??'NOT_OBSERVED_FOR_EXACT_TARGET'),
   'native_operation_routes'=>self::native_operation_routes($local&&$exact?$inventory:($remote['inventory']??null)),
   'central_principal_mode_is_not_target_policy'=>true,'effective_policy'=>null,
   'provider_readiness'=>'EXACT_TARGET_OBSERVATION_REQUIRED','delegation_status'=>'NOT_VERIFIED',
   'activation_supported'=>false,'authorizing'=>false,'read_only'=>true];
 }
 /** Exact Ability names are not equivalent to broad native-host intents. */
 public static function native_operation_routes(?array $inventory):array {
  $i=self::native_inventory_projection($inventory);
  $empty=['operations'=>[],'operation_count'=>0,'candidate_count'=>0,'write_catalog_observed'=>false,
   'mounted_count'=>0,'registered_not_mounted_count'=>0,'authorizing'=>false];
  if($i===null)return ['state'=>'TARGET_PROVIDER_NOT_OBSERVED']+$empty;
  if(($i['provider_loaded']??null)===false)return ['state'=>'TARGET_PROVIDER_NOT_LOADED']+$empty;
  if(($i['registry_available']??null)===false)return ['state'=>'TARGET_ABILITY_REGISTRY_UNAVAILABLE']+$empty;
  if(($i['provider_loaded']??null)!==true||($i['registry_available']??null)!==true)
   return ['state'=>'TARGET_PROVIDER_OBSERVATION_INCOMPLETE']+$empty;
  $registered=array_unique($i['registered_abilities']);
  $missing=array_unique($i['unobserved_abilities']);
  $names=array_values(array_unique(array_merge($registered,$missing)));
  sort($names,SORT_STRING);
  if(!$names)return ['state'=>'TARGET_NATIVE_ABILITY_INVENTORY_EMPTY']+$empty;
  $rows=[];
  foreach($names as $name){
   $present=in_array($name,$registered,true)&&!in_array($name,$missing,true);
   $candidate=$present&&($i['provider_loaded']??null)===true&&($i['registry_available']??null)===true
    &&($i['principal_mode']??null)==='delegated_user';
   $catalogState='NOT_OBSERVED';
   if($present&&($i['write_catalog_observed']??false)===true)
    $catalogState=isset($i['mounted_write_providers'][$name])?'MOUNTED':'REGISTERED_NOT_MOUNTED';
   $rows[]=['ability_name'=>$name,'provider'=>'wordpress_native_principal',
    'write_catalog_state'=>$catalogState,'mounted_provider'=>$catalogState==='MOUNTED'?$i['mounted_write_providers'][$name]:null,
    'state'=>$candidate?'TARGET_NATIVE_PROVIDER_CANDIDATE':(!$present?'TARGET_ABILITY_NOT_OBSERVED':'TARGET_NATIVE_MODE_NOT_OBSERVED_ACTIVE'),
    'route_candidate'=>$candidate?'exact_target_wordpress_ability':null,
    'target_actor_revalidation_required'=>true,'target_operation_permission_required'=>true,
    'target_dispatch_and_schema_revalidation_required'=>true,'host_intent_equivalence_inferred'=>false,
    'execution_authorized'=>false,'automatic_fallback_after_denial'=>false];
  }
  return ['state'=>'TARGET_PROVIDER_OBSERVED','operations'=>$rows,'operation_count'=>count($rows),
   'candidate_count'=>count(array_filter($rows,static fn($r)=>$r['route_candidate']!==null)),
   'write_catalog_observed'=>($i['write_catalog_observed']??false)===true,
   'mounted_count'=>count(array_filter($rows,static fn($r)=>$r['write_catalog_state']==='MOUNTED')),
   'registered_not_mounted_count'=>count(array_filter($rows,static fn($r)=>$r['write_catalog_state']==='REGISTERED_NOT_MOUNTED')),
   'authorizing'=>false];
 }
 /** Reuse the existing host-published inventory, never an execution receipt. */
 private static function exact_host_readback(string $company,string $environment,array $target):?array {
  if(!function_exists('get_option')||empty($target['site_uuid'])||empty($target['canonical_origin'])
   ||($target['environment']??null)!==$environment)return null;
  $key=$company.':'.$environment;
  $store=get_option('mad4b_company_plugin_target_inventory_readback_v1',[]);
  $plans=get_option('mad4b_company_plugin_sync_plan_v1',[]);
  $row=is_array($store)?($store[$key]??null):null;
  $plan=is_array($plans)?($plans[$key]??null):null;
  if(!is_array($row)||!is_array($plan)||($row['contract']??null)!=='mad4b.company-plugin-target-readback.v1'
   ||($row['company']??null)!==$company||($row['environment']??null)!==$environment
   ||($row['site_uuid']??null)!==$target['site_uuid']||($row['canonical_origin']??null)!==$target['canonical_origin']
   ||($plan['site_uuid']??null)!==$target['site_uuid']||($plan['canonical_origin']??null)!==$target['canonical_origin']
   ||!is_string($plan['plan_hash']??null)||!preg_match('/^[a-f0-9]{64}$/D',$plan['plan_hash'])
   ||($row['plan_hash']??null)!==$plan['plan_hash']
   ||($row['readback_kind']??null)!=='LIVE_COOLIFY_WPCLI_OBSERVATION'
   ||($row['native_313_certified']??null)!==false||($row['production_mutated']??null)!==false)return null;
  return $row;
 }
 /** Optional provider inventory on the existing exact host readback.
  * No new store, remote request, credential, or signed receipt is created. */
 public static function remote_provider_compatibility_readback(string $company,string $environment,array $target):?array {
  $reader='MAD4B_Company_Reconcile_Operation_Readiness_V1';
  if(!is_callable([$reader,'provider_evidence_projection']))return null;
  $row=self::exact_host_readback($company,$environment,$target);
  $candidates=[];
  if($row!==null)$candidates[]=['inventory'=>$row['provider_compatibility_inventory']??null,
   'observed_epoch'=>$row['provider_compatibility_observed_epoch']??null,'source'=>'FRESH_HOST_WPCLI_UNSIGNED'];
  if(function_exists('get_option')){
   $store=get_option('mad4b_company_plugin_target_inventory_readback_v1',[]);
   $o=is_array($store)?($store[$company.':'.$environment]['external_provider_compatibility_observation']??null):null;
   if(is_array($o)&&($o['contract']??null)==='mad4b.external-provider-compatibility-observation.v1'
    &&($o['company']??null)===$company&&($o['environment']??null)===$environment
    &&($o['site_uuid']??null)===($target['site_uuid']??null)
    &&($o['canonical_origin']??null)===($target['canonical_origin']??null)
    &&($o['transport']??null)==='pinned_ssh_wpcli'&&($o['read_only']??null)===true&&($o['authorizing']??null)===false)
    $candidates[]=['inventory'=>$o['inventory']??null,'observed_epoch'=>$o['observed_epoch']??null,'source'=>'FRESH_PINNED_SSH_WPCLI_UNSIGNED'];
  }
  $best=null;
  foreach($candidates as $candidate){
   $epoch=$candidate['observed_epoch'];$inventory=$candidate['inventory'];
   if(!is_int($epoch)||$epoch>time()||time()-$epoch>3600||!is_array($inventory))continue;
   $projection=$reader::provider_evidence_projection($target,$inventory);
   if(($projection['state']??null)!=='EXACT_TARGET_PROVIDER_INVENTORY_OBSERVED')continue;
   if($best===null||$epoch>$best['observed_epoch'])$best=$candidate;
  }
  return $best;
 }
 private static function remote_native_inventory(string $company,string $environment,array $target):?array {
  $row=self::exact_host_readback($company,$environment,$target);
  if($row===null)return null;
  $epoch=$row['native_principal_observed_epoch']??null;
  if(!is_int($epoch)||$epoch>time()||time()-$epoch>3600)return null;
  $i=self::native_inventory_projection($row['native_principal_inventory']??null);
  return $i===null?null:['inventory'=>$i,'observed_epoch'=>$epoch,'state'=>'FRESH_HOST_WPCLI_UNSIGNED'];
 }
 private static function external_native_inventory(string $company,string $environment,array $target):?array {
  if(!function_exists('get_option')||empty($target['site_uuid'])||empty($target['canonical_origin'])
   ||($target['environment']??null)!==$environment)return null;
  $store=get_option('mad4b_company_plugin_target_inventory_readback_v1',[]);
  $row=is_array($store)?($store[$company.':'.$environment]['external_native_principal_observation']??null):null;
  if(!is_array($row)||($row['contract']??null)!=='mad4b.native-principal-runtime-observation.v1'
   ||($row['company']??null)!==$company||($row['environment']??null)!==$environment
   ||($row['site_uuid']??null)!==$target['site_uuid']||($row['canonical_origin']??null)!==$target['canonical_origin']
   ||($row['transport']??null)!=='pinned_ssh_wpcli'||($row['read_only']??null)!==true||($row['authorizing']??null)!==false)return null;
  $epoch=$row['observed_epoch']??null;
  if(!is_int($epoch)||$epoch>time()||time()-$epoch>3600)return null;
  $i=self::native_inventory_projection($row['inventory']??null);
  return $i===null?null:['inventory'=>$i,'observed_epoch'=>$epoch,'state'=>'FRESH_PINNED_SSH_WPCLI_UNSIGNED'];
 }
 private static function native_inventory_projection($i):?array {
  if(!is_array($i)||($i['contract']??null)!=='mad4b.native-wordpress-principal-inventory.v1'
   ||($i['authorization_conferred']??null)!==false||($i['execution_ready']??null)!==false
   ||($i['scope']??null)!=='local_wordpress_only')return null;
  foreach(['registered_abilities','unobserved_abilities'] as $k){
   if(!is_array($i[$k]??null)||!array_is_list($i[$k])||count($i[$k])>1000)return null;
   foreach($i[$k] as $name)if(!is_string($name)||!preg_match('~^[a-z0-9_-]+/[a-z0-9_-]+$~D',$name))return null;
  }
  $out=array_intersect_key($i,array_flip(['contract','scope','provider_loaded','registry_available','principal_mode',
   'registered_abilities','unobserved_abilities','registration_complete','execution_ready','authorization_conferred']));
  $out['write_catalog_observed']=false;
  $out['mounted_write_providers']=[];
  $out['registered_not_mounted']=[];
  // Optional additive observation: older runtimes remain unknown, not absent.
  if(($i['write_catalog_observed']??null)!==true)return $out;
  $mounted=$i['mounted_write_providers']??null;$unmounted=$i['registered_not_mounted']??null;
  if(!is_array($mounted)||!is_array($unmounted)||!array_is_list($unmounted)
   ||count($mounted)>1000||count($unmounted)>1000)return $out;
  $seen=[];
  foreach($mounted as $name=>$provider){
   if(!is_string($name)||!in_array($name,$i['registered_abilities'],true)
    ||in_array($name,$i['unobserved_abilities'],true)||!is_string($provider)
    ||!preg_match('~^[a-zA-Z0-9_.:/-]{1,160}$~D',$provider))return $out;
   $seen[$name]=true;
  }
  foreach($unmounted as $name){
   if(!is_string($name)||isset($seen[$name])||!in_array($name,$i['registered_abilities'],true)
    ||in_array($name,$i['unobserved_abilities'],true))return $out;
   $seen[$name]=true;
  }
  if(count($seen)!==count(array_unique($i['registered_abilities'])))return $out;
  $out['write_catalog_observed']=true;
  $out['mounted_write_providers']=$mounted;$out['registered_not_mounted']=$unmounted;
  return $out;
 }
 /** Read the existing exact-site host observation. No remote call from Admin. */
 public static function managed_solution_observation(string $company,string $environment,?array $target):array {
  $out=['contract'=>'mad4b.company-managed-solution-observation.v1','company'=>$company,'environment'=>$environment,
   'state'=>'NOT_OBSERVED_FOR_EXACT_TARGET','catalog_identity_matched'=>false,'solutions'=>[],
   'read_only'=>true,'authorizing'=>false,'runtime_acceptance_verified'=>false,'retirement_allowed'=>false];
  if($target===null)return $out;
  $row=self::exact_host_readback($company,$environment,$target);
  $epoch=$row['managed_solution_observed_epoch']??null;
  $inventory=$row['managed_solution_inventory']??null;
  if(!is_int($epoch)||$epoch>time()||time()-$epoch>3600||!is_array($inventory)
   ||($inventory['contract']??null)!=='mad4b.managed-solution-runtime-inventory.v1'
   ||($inventory['state']??null)!=='local_runtime_observed'||($inventory['read_only']??null)!==true
   ||($inventory['authorizing']??null)!==false||($inventory['mutation_performed']??null)!==false
   ||($inventory['runtime_acceptance_verified']??null)!==false)return $out;
  $path=defined('MAD4B_SCP_DIR')?MAD4B_SCP_DIR.'config/managed-compatibility-solutions.json':null;
  if(!$path||!is_file($path)||is_link($path)||filesize($path)>262144)return array_replace($out,['state'=>'CENTRAL_CATALOG_UNAVAILABLE']);
  $raw=file_get_contents($path);$catalog=json_decode((string)$raw,true);
  if(!is_string($raw)||!is_array($catalog)||($catalog['contract']??null)!=='mad4b.staging-vendor-repair-recipes.v1'
   ||!is_array($catalog['solutions']??null)||!is_array($catalog['patches']??null)
   ||count($catalog['solutions'])>100||count($catalog['patches'])>200)return array_replace($out,['state'=>'CENTRAL_CATALOG_UNAVAILABLE']);
  if(($inventory['catalog_sha256']??null)!==hash('sha256',$raw))
   return array_replace($out,['state'=>'TARGET_CATALOG_DRIFT']);
  $observed=$inventory['solutions']??null;
  if(!is_array($observed)||!array_is_list($observed)||count($observed)!==count($catalog['solutions']))return $out;
  $solutions=[];$seen=[];$decision_counts=[];$shared_files=[];$provider_identity=[];
  foreach($observed as $item){
   $id=$item['solution_id']??null;$spec=is_string($id)?($catalog['solutions'][$id]??null):null;
   if(!is_array($item)||!is_array($spec)||isset($seen[$id])||($item['revision']??null)!==($spec['revision']??null)
    ||($item['provider']??null)!==($spec['provider']??null)||!is_bool($item['provider_active_bound']??null)
    ||!is_string($item['installed_version']??null)||!is_string($item['main_file_sha256']??null)
    ||($item['runtime_acceptance_verified']??null)!==false||!is_array($item['files']??null)
    ||!array_key_exists('native_hook_registered',$item)||!in_array($item['native_hook_registered'],[null,true,false],true))return $out;
   $paths=[];
   foreach($catalog['patches'] as $patch)if(($patch['solution_id']??null)===$id){
    $relative=$patch['entry'];$prefix=$item['provider'].'/';
    if(str_starts_with($relative,$prefix))$relative=substr($relative,strlen($prefix));
    $paths[$relative]=true;
   }
   $actual=array_keys($item['files']);$wanted=array_keys($paths);sort($actual);sort($wanted);
   if($actual!==$wanted)return $out;
   $complete=true;
   foreach($item['files'] as $hash){
    if($hash===null){$complete=false;continue;}
    if(!$item['provider_active_bound']||!is_string($hash)||!preg_match('/^[a-f0-9]{64}$/D',$hash))return $out;
   }
   if($item['provider_active_bound']&&(!preg_match('/^[A-Za-z0-9.+_-]{1,80}$/D',$item['installed_version'])
    ||!preg_match('/^[a-f0-9]{64}$/D',$item['main_file_sha256'])))return $out;
   $provider=$item['provider'];
   $identity=[$item['provider_active_bound'],$item['installed_version'],$item['main_file_sha256']];
   if(isset($provider_identity[$provider])&&$provider_identity[$provider]!==$identity)return $out;
   $provider_identity[$provider]=$identity;
   foreach($item['files'] as $path=>$hash){
    $key=$provider.'/'.$path;
    if(array_key_exists($key,$shared_files)&&$shared_files[$key]!==$hash)return $out;
    $shared_files[$key]=$hash;
   }
   $seen[$id]=true;
   $decision=self::managed_solution_target_decision($catalog,$id,$spec,$item);
   $decision_counts[$decision['action']]=($decision_counts[$decision['action']]??0)+1;
   $solutions[]=['solution_id'=>$id,'revision'=>$item['revision'],'provider'=>$item['provider'],
    'reconcile_decision'=>$decision,
    'installed_version'=>$item['installed_version'],'main_file_sha256'=>$item['main_file_sha256'],'files'=>$item['files'],
    'native_hook_registered'=>$item['native_hook_registered'],'state'=>!$item['provider_active_bound']?'PROVIDER_NOT_OBSERVED_ACTIVE':
      ($complete?'TARGET_FILES_OBSERVED':'TARGET_FILE_EVIDENCE_INCOMPLETE'),'runtime_acceptance_verified'=>false];
  }
  return array_replace($out,['state'=>'FRESH_HOST_WPCLI_UNSIGNED','catalog_identity_matched'=>true,
   'site_uuid'=>$target['site_uuid'],'observed_epoch'=>$epoch,'catalog_sha256'=>hash('sha256',$raw),
   'solutions'=>$solutions,'decision_counts'=>$decision_counts,
   'overlay_candidates'=>self::managed_overlay_candidates($catalog,$solutions)]);
 }
 /** Exact source-derived transitions for the existing site observation.
  * These are review inputs to the original release process, not executable
  * instructions or evidence of admission. No code bytes are accepted. */
 private static function managed_overlay_candidates(array $catalog,array $solutions):array {
  $providers=[];
  foreach($solutions as $row){
   if(($row['reconcile_decision']['action']??null)!=='EXISTING_SOLUTION_REPAIR_CANDIDATE')continue;
   $providers[$row['provider']][]=$row;
  }
  ksort($providers,SORT_STRING);$out=[];
  foreach($providers as $provider=>$rows){
   $selected=array_column($rows,'solution_id');sort($selected,SORT_STRING);
   $files=[];$blocked=false;
   foreach($rows as $row)foreach($row['files'] as $path=>$before){
    if(isset($files[$path]))continue;
    $profiles=$catalog['implementation_profiles'][$provider][$path]??null;
    $present=is_array($profiles)&&is_string($before)?($profiles[$before]??null):null;
    if(!is_array($present)||!array_is_list($present)){$blocked=true;continue;}
    $applicable=[];
    foreach($catalog['patches'] as $patch){
     if(($patch['plugin']??null)!==$provider)continue;
     $entry=$patch['entry'];$prefix=$provider.'/';
     if(str_starts_with($entry,$prefix))$entry=substr($entry,strlen($prefix));
     if($entry===$path&&in_array($patch['solution_id'],$selected,true))$applicable[]=$patch['solution_id'];
    }
    $desired=array_values(array_unique(array_merge($present,$applicable)));sort($desired,SORT_STRING);
    $matches=[];
    foreach($profiles as $sha=>$ids)if($ids===$desired&&is_string($sha)&&preg_match('/^[a-f0-9]{64}$/D',$sha))$matches[]=$sha;
    if(count($matches)!==1){$blocked=true;continue;}
    $added=array_values(array_diff($desired,$present));
    $files[$path]=['path'=>$path,'before_sha256'=>$before,'after_sha256'=>$matches[0],
      'preserved_solution_ids'=>$present,'added_solution_ids'=>$added];
   }
   ksort($files,SORT_STRING);
   $transitions=array_values(array_filter($files,static fn($f)=>$f['before_sha256']!==$f['after_sha256']));
   $out[]=['provider'=>$provider,'installed_version'=>$rows[0]['installed_version'],
    'main_file_sha256'=>$rows[0]['main_file_sha256'],'requested_solution_ids'=>$selected,
    'file_preimages'=>array_values($files),'files'=>$transitions,
    'changed_count'=>count($transitions),
    'state'=>$blocked?'TRANSITION_EVIDENCE_INCOMPLETE':'EXACT_TRANSITION_REVIEW_CANDIDATE',
    'candidate_bytes_verified'=>false,'runtime_acceptance_verified'=>false,
    'executor_admission_verified'=>false,'execution_authorized'=>false];
  }
  return $out;
 }
 /** Source-derived variant evidence determines only the affected solution action.
  * A file digest is not a behavioral receipt and must never retire a solution. */
 private static function managed_solution_target_decision(array $catalog,string $id,array $spec,array $item):array {
  $files=[];$has=[];$unknown=false;
  foreach($item['files'] as $path=>$digest){
   $variants=$catalog['implementation_profiles'][$item['provider']][$path]??null;
   $applied=is_array($variants)&&is_string($digest)?($variants[$digest]??null):null;
   if(!is_array($applied)||!array_is_list($applied)){
    $unknown=true;$state=$digest===null?'NOT_OBSERVED':'UNREVIEWED_IMPLEMENTATION';
   }else{
    $present=in_array($id,$applied,true);$has[]=$present;
    $state=$present?'SOLUTION_BYTES_MATCH':'KNOWN_VARIANT_WITHOUT_SOLUTION';
   }
   $files[$path]=$state;
  }
  $all_present=!$unknown&&count($has)>0&&!in_array(false,$has,true);
  $all_known=!$unknown&&count($has)===count($item['files'])&&count($has)>0;
  $action='REVIEW_AFFECTED_SOLUTION_ONLY';$rewrite=null;
  if(!$item['provider_active_bound']){$action='PROVIDER_NOT_ACTIVE_OR_UNRESOLVED';}
  elseif(($spec['preferred_delivery']??null)==='wordpress_hook'){
   $action=$item['native_hook_registered']===true?'QUALIFY_REGISTERED_NATIVE_HOOK':'QUALIFY_CENTRAL_NATIVE_HOOK';
   // Never recommend rewriting the vendor as a substitute for a native hook.
   $rewrite=false;
  }elseif($all_present){
   $action='NO_REPEAT_REPAIR_VERIFY_RUNTIME';$rewrite=false;
  }elseif($all_known){
   $action='EXISTING_SOLUTION_REPAIR_CANDIDATE';$rewrite=true;
  }
  // Existing delivery routes have different ownership and admission boundaries.
  // Do not route a vendor overlay through the first-party release allowlist or
  // a generic filesystem mutation ability.
  $route=['state'=>'NO_EXECUTION_REQUESTED','operation'=>null,'component'=>null,
   'exact_site_admission_required'=>true,'execution_authorized'=>false];
  if($action==='QUALIFY_CENTRAL_NATIVE_HOOK'){
   $route['state']='REVIEW_FIRST_PARTY_RELEASE_COMPONENT';
   $route['operation']='company.code.release';
   $route['component']=$spec['native_release_component']??null;
   $route['capability']=$spec['native_release_capability']??null;
   $route['source']=$spec['native_release_source']??null;
   $route['catalog_registration_is_authority']=false;
  }elseif($action==='EXISTING_SOLUTION_REPAIR_CANDIDATE'){
   $route['state']='SELECTIVE_VENDOR_OVERLAY_ADMISSION_REQUIRED';
   $route['first_party_release_supports_vendor_overlay']=false;
   $route['certified_full_package_route_is_separate']=true;
   $route['automatic_package_replacement']=false;
  }
  return ['action'=>$action,'preferred_delivery'=>$spec['preferred_delivery']??null,'release_route'=>$route,
   'file_evidence'=>$files,'repair_candidate'=>$rewrite===true,
   'vendor_rewrite_needed_from_known_bytes'=>$rewrite,
   'preserve_other_managed_solutions'=>true,'runtime_acceptance_required'=>true,
   'retirement_allowed'=>false,'execution_authorized'=>false];
 }
 /**
  * Advisory fleet projection of original provider plans. Supplied observations
  * are never treated as verified site identities, signed receipts or grants.
  */
 public static function provider_review_groups(array $observations):array {
  $groups=[];$unresolved=[];$seen=[];$count=0;
  if(count($observations)>200) return ['state'=>'observation_limit_exceeded','read_only'=>true,'authorizing'=>false];
  foreach($observations as $row){
   $site=is_array($row)?($row['site_uuid']??null):null;
   $environment=is_array($row)?($row['environment']??null):null;
   $plan=is_array($row)?($row['plan']??null):null;
   if(!is_string($site)||!preg_match('/^[a-f0-9]{8}-[a-f0-9]{4}-[a-f0-9]{4}-[a-f0-9]{4}-[a-f0-9]{12}$/D',$site)
      ||!in_array($environment,['staging','production'],true)
      ||!is_array($plan)||($plan['contract']??null)!=='mad4b.provider-recertification-plan.v1'
      ||($plan['read_only']??null)!==true||($plan['authorizing']??null)!==false){
    $unresolved[]=['reason'=>'invalid_observation'];continue;
   }
   $target=['site_uuid'=>$site,'environment'=>$environment];
   $candidates=$plan['technical_review_candidates']??null;
   if(!is_array($candidates)||count($candidates)>100){
    $unresolved[]=$target+['reason'=>'technical_review_identity_unavailable'];continue;
   }
   foreach($candidates as $id=>$candidate){
    $identity=[];
    foreach(['provider_id','capability_id','artifact_fingerprint','structural_fingerprint','capability_contract_digest','ability','action'] as $key)
     $identity[$key]=is_array($candidate)?($candidate[$key]??null):null;
    $valid=is_array($candidate)&&is_string($id)&&$id!==''&&($identity['capability_id']===$id)
       &&is_string($identity['provider_id'])&&$identity['provider_id']!==''&&($plan['provider_id']??null)===$identity['provider_id']
       &&is_string($identity['ability'])&&($plan['selected_ability']??null)===$identity['ability']
       &&in_array($id,(array)($plan['selected_capability_ids']??[]),true)
       &&($plan['artifact_fingerprint']??null)===$identity['artifact_fingerprint']
       &&($plan['structural_fingerprint']??null)===$identity['structural_fingerprint']
       &&in_array($identity['action'],['run_behavioral_and_rollback_probe','run_behavioral_probe_and_owner_review'],true)
       &&($candidate['technical_review_only']??null)===true&&($candidate['site_verification_required']??null)===true
       &&($candidate['authorizing']??null)===false&&($candidate['certification_reuse_authorized']??null)===false;
    foreach(['artifact_fingerprint','structural_fingerprint','capability_contract_digest'] as $key)
     $valid=$valid&&is_string($identity[$key])&&preg_match('/^[a-f0-9]{64}$/D',$identity[$key]);
    $steps=array_filter((array)($plan['steps']??[]),static fn($step)=>is_array($step)&&($step['capability_id']??null)===$id&&($step['action']??null)===$identity['action']);
    $encoded=wp_json_encode($identity);
    $digest=is_string($encoded)?hash('sha256',$encoded):'';
    if(!$valid||count($steps)!==1||!is_string($candidate['review_key']??null)||!hash_equals($digest,$candidate['review_key'])){
     $unresolved[]=$target+['reason'=>'review_identity_mismatch'];continue;
    }
    $member=$site.':'.$environment.':'.$digest;
    if(isset($seen[$member]))continue;
    $seen[$member]=true;$count++;
    if(!isset($groups[$digest]))$groups[$digest]=['review_key'=>$digest,'identity'=>$identity,'targets'=>[],
       'site_verification_required'=>true,'certification_reuse_authorized'=>false];
    $groups[$digest]['targets'][]=$target;
   }
  }
  ksort($groups,SORT_STRING);
  foreach($groups as &$group)usort($group['targets'],static fn($a,$b)=>strcmp($a['site_uuid'].':'.$a['environment'],$b['site_uuid'].':'.$b['environment']));
  unset($group);
  return ['contract'=>'mad4b.company-reconcile.provider-review-groups.v1','state'=>'advisory_plan',
    'review_group_count'=>count($groups),'candidate_count'=>$count,'potential_review_deduplication'=>$count-count($groups),
    'groups'=>array_values($groups),'unresolved'=>$unresolved,'observations_independently_verified'=>false,
    'read_only'=>true,'authorizing'=>false,'mutation_performed'=>false,'certification_reuse_authorized'=>false];
 }
 /** Group source-level managed solutions without mistaking candidate evidence
  * for installed site observations, provenance, or permission to retire a fix. */
 public static function managed_solution_groups(array $plans):array {
  $groups=[];$unresolved=[];$count=0;
  $sha=static fn($v)=>is_string($v)&&preg_match('/^[a-f0-9]{64}$/D',$v);
  $decisions=['retain_existing_solution','review_existing_solution_implementation','retain_observed_managed_solution',
    'review_possible_upstream_resolution','review_affected_solution_only','qualify_existing_central_hook'];
  if(count($plans)>200)return ['state'=>'observation_limit_exceeded','read_only'=>true,'authorizing'=>false];
  foreach($plans as $plan){
   if(!is_array($plan)||($plan['contract']??null)!=='mad4b.managed-solution-lifecycle-plan.v1'
      ||($plan['read_only']??null)!==true||($plan['authorizing']??null)!==false
      ||($plan['mutation_performed']??null)!==false||!$sha($plan['catalog_sha256']??null)
      ||!$sha($plan['candidate_archive_sha256']??null)
      ||!is_string($plan['provider']??null)||!preg_match('/^[a-z0-9-]{1,64}$/D',$plan['provider'])
      ||!is_string($plan['candidate_version']??null)||!preg_match('/^[A-Za-z0-9.+_-]{1,80}$/D',$plan['candidate_version'])
      ||!is_array($plan['solutions']??null)||count($plan['solutions'])>100){
    $unresolved[]=['reason'=>'invalid_lifecycle_plan'];continue;
   }
   foreach($plan['solutions'] as $row){
    if(!is_array($row)||!is_string($row['solution_id']??null)||!preg_match('/^[a-z0-9]+[.][a-z0-9-]+$/D',$row['solution_id'])
       ||strlen($row['solution_id'])>100||!is_int($row['revision']??null)||$row['revision']<1
       ||($row['owner']??null)!=='mad4b'||!in_array($row['preferred_delivery']??null,['wordpress_hook','managed_patch'],true)
       ||!in_array($row['decision']??null,$decisions,true)
       ||!is_string($row['implementation_observation']??null)
       ||!in_array($row['implementation_observation'],['qualify_central_hook_before_vendor_fallback','verify_solution_behavior_on_changed_source','managed_implementation_observed','existing_solution_applicable_candidate'],true)
       ||($row['solution_identity_depends_on_vendor_version']??null)!==false
       ||($row['retirement_allowed']??null)!==false||($row['execution_authorized']??null)!==false
       ||($row['upstream_resolution_verified']??null)!==false||($row['runtime_acceptance_verified']??null)!==false){
     $unresolved[]=['reason'=>'invalid_solution_observation'];continue;
    }
    $probe=$row['probe']??null;
    if($probe!==null&&(!is_array($probe)||($probe['contract']??null)!=='mad4b.managed-solution-behavior-probe.v1'
       ||($probe['solution_id']??null)!==$row['solution_id']||($probe['revision']??null)!==$row['revision']
       ||($probe['provider']??null)!==$plan['provider']||($probe['archive_sha256']??null)!==$plan['candidate_archive_sha256']
       ||($probe['read_only']??null)!==true||($probe['authorizing']??null)!==false
       ||($probe['retirement_allowed']??null)!==false||($probe['runtime_acceptance_verified']??null)!==false
       ||($probe['vendor_origin_verified']??null)!==false
       ||!in_array($probe['state']??null,['problem_observed','behavior_contract_passed','unresolved'],true))){
     $unresolved[]=['reason'=>'probe_identity_or_scope_mismatch','solution_id'=>$row['solution_id']];continue;
    }
    // Recompute the advisory decision using the observed implementation and probe state.
    $observation=$row['implementation_observation'];$behavior=$probe['state']??null;
    if($row['preferred_delivery']==='wordpress_hook')$expected='qualify_existing_central_hook';
    elseif($behavior==='problem_observed')$expected=$observation==='existing_solution_applicable_candidate'
       ?'retain_existing_solution':'review_existing_solution_implementation';
    elseif($behavior==='behavior_contract_passed')$expected=$observation==='managed_implementation_observed'
       ?'retain_observed_managed_solution':'review_possible_upstream_resolution';
    else $expected='review_affected_solution_only';
    if($row['decision']!==$expected){$unresolved[]=['reason'=>'decision_mismatch','solution_id'=>$row['solution_id']];continue;}
    $identity=['solution_id'=>$row['solution_id'],'revision'=>$row['revision'],'provider'=>$plan['provider'],
      'owner'=>'mad4b','preferred_delivery'=>$row['preferred_delivery']];
    $key=hash('sha256',wp_json_encode($identity));
    if(!isset($groups[$key]))$groups[$key]=['solution_key'=>$key,'identity'=>$identity,'candidate_evidence'=>[],
      'site_runtime_association_verified'=>false,'retirement_allowed'=>false,'execution_authorized'=>false];
    $evidence=['archive_sha256'=>$plan['candidate_archive_sha256'],'version'=>$plan['candidate_version'],
      'catalog_sha256'=>$plan['catalog_sha256'],'implementation_observation'=>$observation,
      'probe_state'=>$behavior,'decision'=>$expected];
    $evidence_key=hash('sha256',wp_json_encode($evidence));
    if(!isset($groups[$key]['candidate_evidence'][$evidence_key])){
     $groups[$key]['candidate_evidence'][$evidence_key]=$evidence;$count++;
    }
   }
  }
  ksort($groups,SORT_STRING);
  foreach($groups as &$group){
   ksort($group['candidate_evidence'],SORT_STRING);
   $group['candidate_evidence']=array_values($group['candidate_evidence']);
   $by_archive=[];
   foreach($group['candidate_evidence'] as $row)$by_archive[$row['archive_sha256']][$row['decision']]=true;
   $group['conflicting_candidate_evidence']=count(array_filter($by_archive,static fn($v)=>count($v)>1))>0;
  }unset($group);
  return ['contract'=>'mad4b.company-reconcile.managed-solution-groups.v1','state'=>'source_advisory_plan',
    'solution_count'=>count($groups),'candidate_evidence_count'=>$count,'groups'=>array_values($groups),
    'unresolved'=>$unresolved,'observations_independently_verified'=>false,'catalog_identity_independently_verified'=>false,
    'site_runtime_association_verified'=>false,'retirement_allowed'=>false,'read_only'=>true,
    'authorizing'=>false,'mutation_performed'=>false];
 }
 /**
  * Central read-only grouping of already collected plans from standard input.
  *
  * ## OPTIONS
  *
  * [--solution-lifecycle]
  * : Group source-level managed solution lifecycle plans instead of provider observations.
  */
 public static function provider_review_cli($args,$assoc_args):void {
  $solutions=($assoc_args['solution-lifecycle']??false)===true;
  if($solutions)unset($assoc_args['solution-lifecycle']);
  if($args||$assoc_args||self::permission()!==true||!MAD4B_Company_Portfolio_Manager_V1::staging())
   WP_CLI::error('Central administrator and JSON observations on stdin required.');
  $raw=stream_get_contents(STDIN,1048577);
  if(!is_string($raw)||strlen($raw)>1048576)WP_CLI::error('Observation input too large.');
  $rows=json_decode($raw,true);
  if(!is_array($rows)||!array_is_list($rows))WP_CLI::error('Expected JSON array of provider plan observations.');
  WP_CLI::line(wp_json_encode($solutions?self::managed_solution_groups($rows):self::provider_review_groups($rows)));
 }
 public static function permission(){
  return class_exists('MAD4B_Company_Portfolio_Manager_V1',false)
   ?MAD4B_Company_Portfolio_Manager_V1::admin_permission()
   :new WP_Error('mad4b_company_reconcile_missing_manager',
       'Company Manager is unavailable',['status'=>503]);
 }
 public static function rest($request){
  $company=(string)$request->get_param('company');
  $environment=(string)($request->get_param('environment')?:'production');
  $result=self::inspect($company,$environment);
  if(is_wp_error($result))return $result;
  $response=rest_ensure_response($result);
  if($response instanceof WP_REST_Response)
   $response->header('Cache-Control','private, no-store, max-age=0');
  return $response;
 }
 public static function routes():void {
  if(!class_exists('MAD4B_Company_Portfolio_Manager_V1',false)
    ||!MAD4B_Company_Portfolio_Manager_V1::staging())return;
  register_rest_route('mad4b/v1','/company-management/reconcile/managed-solutions',[
   'methods'=>'POST','permission_callback'=>[__CLASS__,'solution_permission'],
   'callback'=>[__CLASS__,'solution_rest']]);
  register_rest_route('mad4b/v1',
   '/company-management/companies/(?P<company>[a-z][a-z0-9-]{2,47})/reconcile/assessment',[
    'methods'=>'GET','permission_callback'=>[__CLASS__,'permission'],
    'callback'=>[__CLASS__,'rest'],
   ]);
 }
 public static function admin_menu():void {
  if(!class_exists('MAD4B_Company_Portfolio_Manager_V1',false)
    ||!MAD4B_Company_Portfolio_Manager_V1::staging())return;
  add_submenu_page('mad4b-company-brand-readiness',
    'Start Company / Reconcile','Start / Reconcile','manage_options',
    'mad4b-company-reconcile-start',[__CLASS__,'screen']);
 }
 public static function screen():void {
  $allow=self::permission();
  if(is_wp_error($allow))wp_die(esc_html($allow->get_error_message()),403);
  echo '<div class="wrap"><h1>Company Reconcile / Start Company</h1>';
  if ( class_exists( 'MAD4B_Company_Brand_Readiness_Hub' ) && method_exists( 'MAD4B_Company_Brand_Readiness_Hub', 'render_company_nav' ) ) { MAD4B_Company_Brand_Readiness_Hub::render_company_nav( 'mad4b-company-reconcile-start' ); }
  echo '<p>Source-owned code vs company-owned options. Inspect independent Staging/Production identities and repair plans. '
      .'Local WP-CLI observations are NOT Original 313 signed receipts. This screen never clones or writes.</p>';
  echo '<p><a href="'.esc_url(admin_url('tools.php?page=mad4b-tourism-company-launch')).'">Start Company applications</a></p>';
  echo '<form id="mad4b-reconcile-assess" style="display:flex;align-items:center;gap:8px;flex-wrap:wrap">';
  echo '<label for="mad4b-reconcile-code">Company code</label>'
      .'<input id="mad4b-reconcile-code" name="company" pattern="[a-z][a-z0-9-]{2,47}" required'
      .' autocomplete="off" placeholder="company-code" maxlength="47">';
  echo '<label for="mad4b-reconcile-env">Environment</label><select id="mad4b-reconcile-env" name="environment">'
      .'<option value="production">Production</option><option value="staging">Staging</option></select>';
  echo '<button class="button button-primary" type="submit">Inspect exact-site readiness</button></form>';
  echo '<p id="mad4b-reconcile-state" role="status" aria-live="polite">No assessment requested.</p>';
  echo '<div id="mad4b-reconcile-result"></div>';
  if(self::solution_permission()){
   echo '<h2>Managed Compatibility Solutions</h2><p>Review source-level lifecycle plans exported by the central verification tool. No installation or retirement is performed.</p>';
   echo '<form id="mad4b-solution-review"><label for="mad4b-solution-plans">Lifecycle plans JSON array</label><br>'
    .'<textarea id="mad4b-solution-plans" rows="6" class="large-text code" required></textarea>'
    .'<p><button type="submit" class="button">Review managed solutions</button></p></form>'
    .'<p id="mad4b-solution-status" role="status" aria-live="polite"></p><div id="mad4b-solution-result"></div>';
  }

  echo '<p><strong>Boundary:</strong> No automatic Full Clone, tenant settings overwrite, '
      .'payment activation, company creation or native Grant from this view.</p></div>';
 }
 public static function assets():void {
  if(!is_admin()||!current_user_can('manage_options')
   ||sanitize_key((string)($_GET['page']??''))!=='mad4b-company-reconcile-start')
   return;
  $config=['url'=>rest_url('mad4b/v1/company-management/companies/'),
   'solutionsUrl'=>rest_url('mad4b/v1/company-management/reconcile/managed-solutions'),
   'nonce'=>wp_create_nonce('wp_rest')];
  $script='(()=>{const f=document.getElementById("mad4b-reconcile-assess");'
   .'const state=document.getElementById("mad4b-reconcile-state");'
   .'const box=document.getElementById("mad4b-reconcile-result");'
   .'if(!f||!state||!box)return;const cfg='.wp_json_encode($config).';'
   .'f.addEventListener("submit",async e=>{e.preventDefault();box.replaceChildren();'
   .'const code=f.elements.company.value.trim().toLowerCase();'
   .'const env=f.elements.environment.value;'
   .'if(!/^[a-z][a-z0-9-]{2,47}$/.test(code)||!["staging","production"].includes(env))return;'
   .'const button=f.querySelector("button");button.disabled=true;'
   .'state.textContent="Reading exact company readiness (no writes)…";'
   .'try{const url=cfg.url+encodeURIComponent(code)+"/reconcile/assessment?environment="+env;'
   .'const res=await fetch(url,{credentials:"same-origin",cache:"no-store",'
   .'headers:{"X-WP-Nonce":cfg.nonce}});'
   .'if(!res.ok)throw new Error("not_authorized_or_missing");const r=await res.json();'
   .'state.textContent=String(r.state||"UNVERIFIED")+" · "+String(r.next_action||"")'
   .'+" · Signed Original313 receipt: NOT VERIFIED by this assessment";'
   .'const summary=document.createElement("p");'
   .'summary.textContent="Lane: "+String(r.start_company_lane||"?")'
   .'+" · Registered: "+String(r.requested_environment_registered)'
   .'+" · Local WordPress: "+String(r.observed_runtime?.state||"NOT_OBSERVED")'
   .'+" · "+String(r.work_count||0)+" checks · "+String(r.scenario_count||0)+" scenarios"'
   .'+" · "+String(r.depth_audit?.dependency_wave_count||0)+" diagnostic waves"'
   .'+" · "+String(r.depth_audit?.incident_scenarios_without_named_probe||0)+" incident probes undeclared";'
   .'box.appendChild(summary);'
   .'const ar=r.authority_mode_assessment;if(ar){const a=document.createElement("p");a.textContent="Authority Mode: "+String(ar.effective_policy||"Not verified for exact target")+" · Provider: "+String(ar.provider_readiness)+" · Delegation: "+String(ar.delegation_status);box.appendChild(a);const n=document.createElement("p");const local=ar.central_native_provider_inventory;const target=ar.target_native_provider_inventory;n.textContent="Native WordPress provider · Central: "+(local?String(local.registered_abilities?.length||0)+" registered":"Unavailable")+" · Exact target: "+(target?String(target.registered_abilities?.length||0)+" registered":"Not observed");box.appendChild(n);const routes=ar.native_operation_routes;if(routes){const m=document.createElement("p");m.textContent="Exact target write catalog: "+(routes.write_catalog_observed?String(routes.mounted_count)+" mounted · "+String(routes.registered_not_mounted_count)+" registered not mounted":"Not observed");box.appendChild(m);}}'
   .'const rr=r.release_reconciliation;if(rr){const p=document.createElement("p");p.textContent="Release reconciliation · "+String(rr.source_package?.state||"Source observation unavailable")+" · "+String(rr.exact_existing_delegations_verified||0)+" exact existing delegations verified";box.appendChild(p);const ul=document.createElement("ul");for(const [action,ops] of Object.entries(rr.ordinary_operation_groups||{})){const li=document.createElement("li");li.textContent=action+": "+ops.join(", ");ul.appendChild(li)}box.appendChild(ul);}'
   .'const so=r.managed_solution_observation;if(so){const p=document.createElement("p");p.textContent="Managed solutions: "+String(so.state)+" · "+String((so.solutions||[]).length)+" observed · Runtime acceptance not verified";box.appendChild(p);'
   .'if((so.solutions||[]).length){const t=document.createElement("table");t.className="widefat striped";const h=document.createElement("tr");'
   .'for(const x of ["Solution","Installed version","Selective next action"]){const th=document.createElement("th");th.textContent=x;h.appendChild(th)}t.appendChild(h);'
   .'for(const s of so.solutions){const tr=document.createElement("tr");for(const x of [s.solution_id,s.installed_version,s.reconcile_decision?.action||"Unresolved"]){const td=document.createElement("td");td.textContent=String(x);tr.appendChild(td)}t.appendChild(tr)}box.appendChild(t)}}'
   .'const depth=r.depth_audit||{};'
   .'const evidence=document.createElement("p");'
   .'const lanes=depth.incident_evidence_lane_counts||{};'
   .'evidence.textContent="Incident coverage: "+String(depth.checks_with_incident_playbook||0)'
   .'+" of "+String(depth.policy_checks||0)+" checks have named incident playbooks"'
   .'+" · Local probes "+String(lanes.target_local||0)'
   .'+" · Probe design pending "+String(lanes.target_probe_design_pending||0)'
   .'+" · Original provider "+String(lanes.original_provider||0)'
   .'+" · Before/after digest "+String(lanes.company_pre_post_signed_digest||0)'
   .'+" · No automatic publication approval";box.appendChild(evidence);'
   .'if(depth.dependency_graph_valid && Array.isArray(depth.dependency_waves)){'
   .'const waves=document.createElement("details");'
   .'const ws=document.createElement("summary");ws.textContent="Diagnostic dependency order ("+depth.dependency_wave_count+" waves)";'
   .'waves.appendChild(ws);const ol=document.createElement("ol");'
   .'for(const wave of depth.dependency_waves){const li=document.createElement("li");'
   .'li.textContent=(wave.checks||[]).join(", ");ol.appendChild(li)}'
   .'waves.appendChild(ol);box.appendChild(waves)}'
   .'const table=document.createElement("table");table.className="widefat striped";'
   .'const head=document.createElement("tr");'
   .'for(const x of ["Check","Stage","Ownership","Depends on","Required action","Evidence"]){'
   .'const th=document.createElement("th");th.textContent=x;head.appendChild(th)}table.appendChild(head);'
   .'for(const item of r.work_items||[]){const tr=document.createElement("tr");'
   .'for(const k of ["check","stage","ownership_scope","depends_on","proposed_repair","target_state"]){'
   .'const td=document.createElement("td");td.textContent=Array.isArray(item[k])?item[k].join(", "):String(item[k]||"");tr.appendChild(td)}'
   .'table.appendChild(tr)}box.appendChild(table);'
   .'}catch(err){state.textContent="Assessment unavailable or forbidden. No readiness inferred.";}'
   .'finally{button.disabled=false;}});'
   .'const sf=document.getElementById("mad4b-solution-review");if(sf){'
   .'const ss=document.getElementById("mad4b-solution-status"),sr=document.getElementById("mad4b-solution-result");'
   .'sf.addEventListener("submit",async e=>{e.preventDefault();sr.replaceChildren();const b=sf.querySelector("button");'
   .'try{const raw=document.getElementById("mad4b-solution-plans").value;if(raw.length>1048576)throw new Error("budget");'
   .'const plans=JSON.parse(raw);if(!Array.isArray(plans)||plans.length>200)throw new Error("invalid");'
   .'b.disabled=true;ss.textContent="Reviewing source evidence only…";'
   .'const res=await fetch(cfg.solutionsUrl,{method:"POST",credentials:"same-origin",cache:"no-store",'
   .'headers:{"X-WP-Nonce":cfg.nonce,"Content-Type":"application/json"},body:JSON.stringify({plans})});'
   .'if(!res.ok)throw new Error("unavailable");const r=await res.json();'
   .'ss.textContent=String(r.solution_count||0)+" solutions · "+String(r.candidate_evidence_count||0)+" candidate observations · "+String((r.unresolved||[]).length)+" unresolved · No runtime acceptance inferred";'
   .'const t=document.createElement("table");t.className="widefat striped";const h=document.createElement("tr");'
   .'for(const x of ["Solution","Revision","Provider","Candidate version","Decision","Conflict"]){const th=document.createElement("th");th.textContent=x;h.appendChild(th)}t.appendChild(h);'
   .'for(const g of r.groups||[]){for(const v of g.candidate_evidence||[]){const tr=document.createElement("tr");'
   .'for(const x of [g.identity.solution_id,g.identity.revision,g.identity.provider,v.version,v.decision,g.conflicting_candidate_evidence?"Review":""]){const td=document.createElement("td");td.textContent=String(x??"");tr.appendChild(td)}t.appendChild(tr)}}sr.appendChild(t);'
   .'}catch(err){ss.textContent="Invalid, unavailable or forbidden review. No readiness inferred.";}finally{b.disabled=false;}});}'
   .'})();';
  wp_register_script('mad4b-company-reconcile-start',false,[],null,true);
  wp_enqueue_script('mad4b-company-reconcile-start');
  wp_add_inline_script('mad4b-company-reconcile-start',$script);
 }
 public static function boot():void {
  if(defined('WP_CLI')&&WP_CLI&&class_exists('WP_CLI'))
   WP_CLI::add_command('mad4b company-provider-review-plan',[__CLASS__,'provider_review_cli']);
  add_action('wp_abilities_api_init',[__CLASS__,'register_abilities'],85);
  add_action('rest_api_init',[__CLASS__,'routes'],93);
  add_action('admin_menu',[__CLASS__,'admin_menu'],94);
  add_action('admin_enqueue_scripts',[__CLASS__,'assets'],24);
 }
 public static function native_runtime_observation(string $company,array $environments):array {
  $base=[
   'state'=>'NOT_OBSERVED',
   'environment'=>null,'site_uuid'=>null,'observed_utc'=>null,
   'evidence_level'=>'none','original_313_signed'=>false,
   'full_company_reconcile_verified'=>false,'write_authorized'=>false,
  ];
  if(!isset($environments['production'])
     ||!class_exists('MAD4B_Company_Service_Catalog_V1',false)
     ||!MAD4B_Company_Service_Catalog_V1::observation_enabled($company))
     return $base+['reason'=>'no_enrolled_production_observation_pilot'];
  $row=MAD4B_Company_Service_Catalog_V1::native_observation($company);
  if(!is_array($row)
     ||($row['state']??'')!=='fresh_local_wordpress_wpcli_unsigned'
     ||($row['original313_signed_receipt']??true)!==false
     ||($row['company_plan_applied']??true)!==false)
     return $base+['reason'=>$row['reason']??'stale_or_unverified'];
  $expected=$environments['production'];
  if(($row['site_uuid']??'')!==$expected['site_uuid']
     ||($row['site_host']??'')!==wp_parse_url($expected['canonical_origin'],PHP_URL_HOST)
     ||!is_int($row['observed_epoch']??null))
     return $base+['reason'=>'identity_or_observation_envelope_mismatch'];
  $snap=$row['snapshot']??[];
  $options=$snap['related_options_live_status']??[];
  if(!is_array($snap)||!is_array($options)
      ||($options['pricing_configuration']['schema_fields']??0)<1)
      return $base+['reason'=>'company_configuration_readback_missing'];
  return array_replace($base,[
   'state'=>'LOCAL_WORDPRESS_OBSERVED_UNSIGNED',
   'environment'=>'production',
   'site_uuid'=>$expected['site_uuid'],
   'observed_utc'=>$row['observed_utc']??null,
   'evidence_level'=>'bounded_same_vps_wpcli_digest_not_cryptographic_signature',
   'schema_fields'=>$options['pricing_configuration']['schema_fields'],
   'destination_hierarchy_consistent'=>($options['destinations']['hierarchy_and_public_flags_consistent']??false)===true,
   'financial_policy_complete'=>($options['pricing_configuration']['financial_policy_complete']??false)===true,
   'company_values_preserved_by_observer'=>true,
  ]);
 }
 public static function build(string $company,array $registered,array $policy,array $report=[]):array {
  $stages=(array)($policy['stages']??[]);
  if(!preg_match('/^[a-z][a-z0-9-]{2,47}$/D',$company)||!$stages)
   return ['contract'=>self::CONTRACT,'state'=>'UNAVAILABLE','authority_granted'=>false];
  // Different environments may legitimately have different Site UUIDs.
  // An old report matches one *exact* environment/origin/UUID, never just
  // any company's UUID and never a user-submitted PASS.
  $uuid=(string)($report['site_uuid']??'');
  $reportedEnv=(string)($report['environment']??'');
  $reportedOrigin=rtrim((string)($report['canonical_origin']??''),'/');
  $bound=false;$matchingEnvironments=[];
  $environmentInventory=[];$invalidTargets=[];
  foreach($registered as $env=>$row){
   if(!is_array($row) || !in_array($env,['staging','production'],true)
    || ($row['company_id']??'')!==$company
    || ($row['environment']??'')!==$env
    || !wp_is_uuid((string)($row['site_uuid']??''))
    || !is_string($row['canonical_origin']??null)
    || !preg_match('~^https://[a-z0-9][a-z0-9.-]*\\.[a-z]{2,}$~iD',$row['canonical_origin'])){
      $invalidTargets[]=(string)$env;continue;
   }
   $environmentInventory[$env]=[
     'environment'=>$env,'site_uuid'=>$row['site_uuid'],
     'canonical_origin'=>$row['canonical_origin'],'identity_record_present'=>true,
     'independent_wpcli_verified'=>false,'native_release_authorized'=>false
   ];
   if($reportedEnv===$env && $reportedOrigin===$row['canonical_origin']
      && $uuid!=='' && hash_equals((string)$row['site_uuid'],$uuid))
     $matchingEnvironments[]=$env;
  }
  $bound=count($matchingEnvironments)===1;
  $hints=(array)($report['stages']??[]);
  $work=[];$seen=[];
  foreach(['bootstrap','functional','presentation','commercial'] as $stage){
   foreach((array)($stages[$stage]??[]) as $check){
    if(!is_string($check)||!preg_match('/^[a-z][a-z0-9_]{1,63}$/D',$check)||isset($seen[$check]))continue;
    $seen[$check]=true;
    $scope=self::scope($stage,$check,$policy);
    $owner=(string)($policy['provider_owners'][$check]??match($scope){
     'shared_definition'=>'Native WordPress / shared provider',
     'mixed'=>'Source definitions + company data owner',
     'site_generated'=>'Target local renderer',
     'tenant_owned'=>'Company content owner',
     'reconnect'=>'Company provider owner',
     'never_clone'=>'Original site authority',
     default=>'Company Reconcile',
    });
    $hint=$hints[$check]??null;
    $hint=is_array($hint)?(string)($hint['state']??'UNKNOWN'):'UNKNOWN';
    if(!in_array($hint,['PASS','HOLD','MISSING','FAILED','DRIFT','UNKNOWN'],true))$hint='UNKNOWN';
    $work[]=[
     'check'=>$check,'stage'=>$stage,'priority'=>$stage==='bootstrap'?'P0':($stage==='commercial'?'P1':'P1'),
     'owner'=>$owner,'ownership_scope'=>$scope,
     'depends_on'=>(array)($policy['check_dependencies'][$check]??[]),
     'dependencies_are_advisory_not_release_authority'=>true,
     'ownership_split_required'=>$scope==='mixed',
     'tenant_values_preserved'=>in_array($scope,
        ['mixed','tenant_owned','reconnect','never_clone'],true),
     'proposed_repair'=>self::action($scope),
     'target_state'=>'INDEPENDENT_READBACK_REQUIRED',
     'existing_stage_hint'=>$bound?$hint:'UNBOUND',
     'stage_hint_is_not_target_proof'=>true,
     'acceptance'=>self::acceptance($check),
     'original_305_312_313_required_for_mutation'=>true,
     'reversible_apply_required'=>true,
     'auto_apply'=>false,
    ];
   }
  }
  // Extend without growing the mandatory gate. These scenario candidates are
  // discovered from policy, not hardcoded execution instructions or grants.
  $scenarios=[];
  foreach(array_slice((array)($policy['incident_scenarios']??[]),0,30) as $candidate){
   if(!is_array($candidate))continue;
   $code=(string)($candidate['code']??'');
   $stageCheck=(string)($candidate['related_check']??'');
   if(!preg_match('/^[a-z][a-z0-9_]{2,63}$/D',$code)||!isset($seen[$stageCheck]))continue;
   $scope=(string)($candidate['ownership_scope']??'');
   if(!in_array($scope,['shared_definition','tenant_owned','site_generated','reconnect','never_clone','inspect_only','company_policy'],true))continue;
   $priority=(string)($candidate['priority']??'P1');
   if(!in_array($priority,['P0','P1','P2'],true))$priority='P1';
   $probe=$candidate['target_probe_check']??null;
   if($probe!==null&&(!is_string($probe)||!preg_match('/^[a-z][a-z0-9_]{2,63}$/D',$probe)))$probe=null;
   $scenarios[]=[
    'code'=>$code,'priority'=>$priority,'related_check'=>$stageCheck,
    'target_probe_check'=>$probe,'ownership_scope'=>$scope,
    'owner'=>substr((string)($candidate['owner']??'Company Reconcile'),0,120),
    'repair_strategy'=>substr((string)($candidate['repair_strategy']??'collect_evidence'),0,160),
    'acceptance'=>substr((string)($candidate['acceptance']??'independent_readback'),0,160),
    'state'=>'DISCOVERY_REQUIRED','auto_apply'=>false,
    'native_execution_authorized'=>false,
   ];
  }
  // Source-plan digest must cover the ownership/acceptance definitions too.
  // A change of provider owner or explicit preservation rules changes the plan.
  $sourceHash=hash('sha256',wp_json_encode([$company,$environmentInventory,$policy['contract']??'',
   $stages,$policy['ownership_rules']??[],$policy['provider_owners']??[],
   $policy['reconcile_ownership_by_check']??[],
   $policy['incident_scenarios']??[],
   $policy['check_dependencies']??[],
   $policy['dependency_policy_kind']??null,
   $policy['evidence_levels']??[],
   $policy['incident_evidence_lanes']??[],
   $policy['repair_provider_discovery_contract']??null,
   $policy['repair_provider_discovery_mode']??null,
   $policy['repair_ambiguous_provider_policy']??null],JSON_UNESCAPED_SLASHES|JSON_UNESCAPED_UNICODE));
  $newCompany=!$environmentInventory;
  $depth=MAD4B_Company_Reconcile_Depth_Audit_V1::evaluate($policy,$work,$scenarios);
  $policyInvalid=($depth['dependency_graph_valid']??false)!==true;
  $runtime=self::native_runtime_observation($company,$environmentInventory);
  $scopeTotals=array_count_values(array_column($work,'ownership_scope'));
  $stageTotals=array_count_values(array_column($work,'stage'));
  $p0=count(array_filter($work,static fn($x)=>($x['priority']??'')==='P0'));
  return [
   'contract'=>self::CONTRACT,
   'state'=>$policyInvalid?'SOURCE_POLICY_INTEGRITY_REVIEW_REQUIRED':
      ($invalidTargets?'IDENTITY_REGISTRY_REVIEW_REQUIRED':
      ($newCompany?'START_COMPANY_TARGET_PROFILE_PENDING':'READY_FOR_EVIDENCE_COLLECTION')),
   'company_code'=>$company,
   'registered_targets'=>$registered,
   'environment_inventory'=>$environmentInventory,
   'invalid_environment_records'=>$invalidTargets,
   'environments_are_independent_site_identities'=>true,
   'start_company_lane'=>$newCompany?'new_company_private_bootstrap':'existing_company_reconcile',
   'new_company_not_implicitly_enrolled'=>$newCompany,
   'legacy_report_bound_to_target'=>$bound,
   'legacy_report_matching_environment'=>$bound?$matchingEnvironments[0]:null,
   'work_plan_sha256'=>$sourceHash,
   'work_count'=>count($work),
   'work_items'=>$work,
   'scenario_count'=>count($scenarios),
   'incident_scenarios'=>$scenarios,
   'depth_audit'=>$depth,
   'depth_audit_is_non_authorizing'=>true,
   'stage_totals'=>$stageTotals,'ownership_totals'=>$scopeTotals,
   'bootstrap_priority_count'=>$p0,
   'observed_runtime'=>$runtime,
   'observed_runtime_not_signed_grant'=>true,
   'live_status_is_separate_from_policy_stage_hints'=>true,
   'all_work_items_still_require_independent_acceptance'=>true,
   'idempotent_noop_requires_exact_postcondition_readback'=>true,
   'next_action'=>$policyInvalid?'REPAIR_SOURCE_DEPENDENCY_POLICY_BEFORE_EXECUTION':
      ($invalidTargets?'VERIFY_ENVIRONMENT_TARGET_ORIGIN_AND_UUID':
      ($newCompany?'ENROLL_EXACT_TARGET_SITE_PROFILE_THEN_RUN_PRIVATE_BOOTSTRAP':
        (($runtime['state']??'')==='LOCAL_WORDPRESS_OBSERVED_UNSIGNED'
          ?'COLLECT_SIGNED_313_RECEIPTS_AND_BROWSER_ACCEPTANCE':
            'COLLECT_FRESH_TARGET_WORDPRESS_AND_ORIGINAL_RECEIPTS'))),
   'scenarios_are_advisory_until_verified'=>true,
   'required_target_probe_contract'=>'mad4b.company-reconcile.target-evidence.v1',
   'target_probe_is_advisory_not_an_original_receipt'=>true,
   'requires_semantic_source_target_diff'=>true,
   'requires_tenant_ownership_preservation'=>true,
   'stale_html_css_index_invalidation_is_target_local'=>true,
   'target_receipt_state'=>'UNVERIFIED',
   'execution_path'=>'Original 305/312/313 or explicitly enrolled native WP-CLI executor',
   'post_apply_readback'=>'separate exact_site manifest + locale/browser acceptance',
   'no_full_clone_of_tenant_owned_data'=>true,
   'authority_granted'=>false,
   'ready_to_publish'=>false,
   'mutation_performed'=>false,
  ];
 }
}
}

require_once __DIR__ . '/class-mad4b-company-repair-jobs.php';
