<?php
/**
 * On-demand exact-provider readiness for Company Reconcile and Start Company.
 * Does not issue a job, grant an executor, or change target WordPress state.
 */
defined('ABSPATH') || exit;
if(!class_exists('MAD4B_Company_Reconcile_Operation_Readiness_V1',false)){
final class MAD4B_Company_Reconcile_Operation_Readiness_V1 {
 const CONTRACT='mad4b.company-reconcile.operation-readiness.v1';
 const OPERATIONS=['content.write','operations.write','strategy.write','commerce.write','plugin.install'];
 /** The baseline remains visible during provider outages. Only the original
  * registered WordPress executor can extend it, never a transport or UI name. */
 public static function operation_catalog():array {
  $ops=self::OPERATIONS;
  $registry='MAD4B_Original_Native_Operation_Providers_V1';
  $executor='MAD4B_Company_Native_Write_Executor_V1';
  if(!is_callable([$registry,'discover'])||!is_callable([$registry,'profile'])
    ||!is_callable([$executor,'supported_operation']))return $ops;
  try{$found=$registry::discover();}catch(Throwable $e){return $ops;}
  if(!is_array($found)||($found['contract']??null)!=='mad4b.original-native-operation-providers.v1'
    ||($found['state']??null)!=='DISCOVERY_ONLY'||($found['authority_issued']??null)!==false
    ||($found['execution_performed']??null)!==false||!is_array($found['operations']??null)
    ||count($found['operations'])>128||($found['provider_count']??null)!==count($found['operations']))return $ops;
  $seen=[];$extra=[];
  foreach($found['operations'] as $row){
   $op=$row['operation']??null;
   if(!is_string($op)||!preg_match('/^[a-z][a-z0-9._-]{2,119}$/D',$op))continue;
   if(isset($seen[$op])){unset($extra[$op]);continue;}
   $seen[$op]=true;
   if(in_array($op,$ops,true)||in_array($op,['maintenance.shell','company.remote.wpcli.full'],true)
     ||($row['registration_verified']??null)!==true)continue;
   try{$profile=$registry::profile($op);
    if(!is_array($profile)||($profile['operation']??null)!==$op
      ||($profile['authority_family']??null)!=='original_305'
      ||($profile['target_scope']??null)!=='wordpress'
      ||($profile['command_format']??null)!=='wpcli.argv.json.v1'
      ||!is_string($profile['evidence_contract']??null)
      ||$profile['evidence_contract']==='original_305_claim')continue;
    foreach(['provider','authority_family','target_scope','command_format','evidence_contract'] as $key)
     if(($row[$key]??null)!==($profile[$key]??null))continue 2;
    if($executor::supported_operation($op)!==true)continue;
   }catch(Throwable $e){continue;}
   $extra[$op]=true;
  }
  ksort($extra,SORT_STRING);
  return array_merge($ops,array_keys($extra));
 }
 public static function inspect(string $company,string $environment,string $expectedSite='') {
  if(!class_exists('MAD4B_Company_Portfolio_Manager_V1',false)||
   !MAD4B_Company_Portfolio_Manager_V1::staging())
   return new WP_Error('central_source_not_verified','Central source identity is not verified',['status'=>403]);
  if(!preg_match('/^[a-z][a-z0-9-]{2,47}$/D',$company)||
   !in_array($environment,['production','staging'],true)||
   ($expectedSite!==''&&!wp_is_uuid($expectedSite)))
   return new WP_Error('invalid_company_scope','Invalid company scope',['status'=>422]);
  if(!class_exists('MAD4B_Company_Environment_Registry_V2',false))
   return new WP_Error('original_provider_unavailable','Original registry is unavailable',['status'=>503]);
  $site=MAD4B_Company_Environment_Registry_V2::target($company,$environment);
  if(!is_array($site)||($site['company_id']??'')!==$company||
   ($site['environment']??'')!==$environment||
   !wp_is_uuid((string)($site['site_uuid']??'')))
   return new WP_Error('target_binding_unverified','Target registry binding not verified',['status'=>409]);
  $uuid=(string)$site['site_uuid'];
  if($expectedSite!==''&&!hash_equals($uuid,$expectedSite))
   return new WP_Error('target_uuid_mismatch','Exact Site UUID does not match',['status'=>409]);
  $result=[];$ready=0;
  $operations=self::operation_catalog();
  foreach($operations as $op){
   $status=class_exists('MAD4B_Company_Native_Write_Executor_V1',false)
    ?MAD4B_Company_Native_Write_Executor_V1::preflight_status($company,$environment,$op)
    :['state'=>'ORIGINAL_HOST_PROVIDER_UNAVAILABLE','site_uuid'=>$uuid,'canonical_origin'=>$site['canonical_origin']??null,
      'reason'=>'original_host_executor_unavailable','next_stage'=>'RECHECK_PROVIDER_REGISTRATION'];
   if(is_wp_error($status))$status=['state'=>'PROVIDER_PREFLIGHT_ERROR',
     'reason'=>$status->get_error_code(),'next_stage'=>'RECHECK_PROVIDER_REGISTRATION'];
   elseif(!is_array($status))$status=['state'=>'PROVIDER_PREFLIGHT_UNAVAILABLE',
     'reason'=>'non_structured_preflight','next_stage'=>'RECHECK_PROVIDER_REGISTRATION'];
   $matched=($status['contract']??null)==='mad4b.company-native-write-preflight.v1'
    &&($status['company_code']??null)===$company
    &&($status['environment']??null)===$environment&&($status['intent']??null)===$op
    &&($status['site_uuid']??null)===$uuid
    &&!empty($site['canonical_origin'])
    &&($status['canonical_origin']??null)===$site['canonical_origin'];
   $delegationVerified=$matched&&($status['scope_preflight_passed']??false)===true
    &&($status['original_transport_verified']??false)===true
    &&($status['exact_grant_principal_intent_delegation_verified']??false)===true;
   $unavailable=in_array(($status['state']??null),['ORIGINAL_HOST_PROVIDER_UNAVAILABLE',
    'PROVIDER_PREFLIGHT_ERROR','PROVIDER_PREFLIGHT_UNAVAILABLE'],true);
   $observedState=$matched||$unavailable?($status['state']??'UNKNOWN'):'TARGET_IDENTITY_MISMATCH';
   $observedReason=$matched||$unavailable?($status['reason']??null):'TARGET_IDENTITY_MISMATCH';
   $provider=$matched&&($status['operation_provider_ready']??false)===true;
   $transport=$matched&&($status['transport_provider_ready']??false)===true;
   $actor=$matched&&($status['target_wordpress_actor_capability_verified']??false)===true;
   $admitted=$delegationVerified&&$provider&&$transport&&$actor&&
    ($status['scope_preflight_passed']??false)===true&&
    ($status['state']??'')==='AUTHORITY_AND_EXECUTOR_READY_FOR_EXACT_JOB';
   $ready+=(int)$admitted;
   $providerDiagnostics=null;
   if($op==='plugin.install'&&
      class_exists('MAD4B_Company_Native_Plugin_Install_Handler_V1',false)&&
      class_exists('MAD4B_Company_Native_Plugin_Install_Provider_V1',false)){
    // Distinguish historic installation from a usable, fresh 312 capability.
    $health=MAD4B_Company_Native_Plugin_Install_Handler_V1::capability_status();
    $resource=MAD4B_Company_Native_Plugin_Install_Provider_V1::readback();
    if(is_wp_error($health))$health=['handler_ready'=>false,'reason'=>$health->get_error_code()];
    elseif(!is_array($health))$health=['handler_ready'=>false,'reason'=>'handler_status_unavailable'];
    if(is_wp_error($resource))$resource=['state'=>'UNVERIFIED','reason'=>$resource->get_error_code()];
    elseif(!is_array($resource))$resource=['state'=>'UNVERIFIED'];
    $providerDiagnostics=[
     'exact_handler_registered'=>($status['operation_provider_registered']??false)===true,
     'capability_heartbeat_accepted'=>($health['handler_ready']??false)===true,
     'capability_health_reason'=>$health['reason']??null,
     'historic_resource_state'=>$resource['state']??'UNKNOWN',
     'historic_resource_does_not_authorize_new_job'=>true,
     'signed_312_heartbeat_must_be_fresh_and_bound'=>true,
    ];
   }
   // A registered native provider may become temporarily unavailable when
   // its exact signed 312 heartbeat expires. Expose the real health reason,
   // not only the generic executor-not-ready projection.
   if($op!=='plugin.install'&&class_exists('MAD4B_Company_Native_Scoped_Write_Handler_V1',false)){
    try{$health=MAD4B_Company_Native_Scoped_Write_Handler_V1::capability_status($op,$company,$environment);}
    catch(Throwable $e){$health=['reason'=>'native_handler_health_probe_failed'];}
    if(is_wp_error($health))$health=['reason'=>$health->get_error_code()];
    if(!is_array($health))$health=['reason'=>'native_handler_health_unavailable'];
    $providerDiagnostics=[
     'exact_handler_registered'=>($status['operation_provider_registered']??false)===true,
     'capability_health_reason'=>$health['reason']??null,
     'capability_heartbeat_accepted'=>($health['handler_ready']??false)===true,
     'signed_312_heartbeat_must_be_fresh_and_bound'=>true,
    ];
   }
   // Only inspect timestamp and exact-scope metadata from the local
   // signed-proof option. Do not expose its signature, nonce, or raw payload.
   $proof=null;$ttl=null;
   if($op==='plugin.install'&&class_exists('MAD4B_Company_Native_Plugin_Install_Provider_V1',false)
      &&class_exists('MAD4B_Company_Native_Plugin_Install_Handler_V1',false)){
    $proof=get_option(MAD4B_Company_Native_Plugin_Install_Provider_V1::OPTION,false);
    $ttl=MAD4B_Company_Native_Plugin_Install_Handler_V1::MAX_AGE_SECONDS;
   }elseif($op!=='plugin.install'&&class_exists('MAD4B_Company_Native_Scoped_Write_Handler_V1',false)){
    $handler='MAD4B_Company_Native_Scoped_Write_Handler_V1';
    if(isset($handler::OPERATIONS[$op])){
     $proof=get_option($handler::scoped_key($op,$company,$environment,$uuid),false);
     $ttl=$handler::MAX_AGE_SECONDS;
    }
   }
   $epoch=is_array($proof)&&is_int($proof['heartbeat_epoch']??null)
    ?$proof['heartbeat_epoch']:null;
   $age=$epoch!==null?time()-$epoch:null;
   if(is_array($providerDiagnostics)){
    $providerDiagnostics['heartbeat_present']=is_array($proof);
    $providerDiagnostics['heartbeat_age_seconds']=$age;
    $providerDiagnostics['heartbeat_ttl_seconds']=$ttl;
    $providerDiagnostics['heartbeat_expired']=$age!==null&&is_int($ttl)&&$age>$ttl;
   }
   $historicInstalled=$op==='plugin.install'&&
    ($providerDiagnostics['historic_resource_state']??'')==='INSTALLED_HISTORICALLY_RECONCILED';
   $delegationMissing=$matched&&
      ($status['state']??'')==='EXACT_OWNER_INTENT_DELEGATION_REQUIRED';
   $result[]=[
    'operation'=>$op,'state'=>$admitted?'READY_FOR_EXACT_JOB':
      ($delegationMissing?'EXACT_OWNER_INTENT_DELEGATION_REQUIRED':
       ($historicInstalled?'HISTORIC_RESOURCE_PRESENT_CAPABILITY_UNVERIFIED':'REPAIR_PROVIDER_OR_CAPABILITY')),
    'required_company_right'=>$status['required_company_right']??null,
    'grant_principal_intent_delegation_verified'=>$delegationVerified,
    'standing_delegation_reuse'=>$delegationVerified?'REUSE_EXACT_EXISTING_DELEGATION':
      ($delegationMissing?'ORIGINAL_SCOPE_REVIEW_REQUIRED':'REOBSERVE_ORIGINAL_DELEGATION'),
    'standing_delegation_revalidation_required'=>true,
    'new_install_required'=>'UNVERIFIED',
    'historical_installation_is_not_fresh_target_inventory'=>$historicInstalled,
    'original_preflight_state'=>$observedState,
    'transport_ready'=>$transport,'operation_provider_ready'=>$provider,
    'target_actor_verified'=>$actor,
    'provider_reason'=>$observedReason,
    'provider_diagnostics'=>$providerDiagnostics,
    'next_step'=>$delegationMissing
       ?'OWNER_APPROVE_EXACT_COMPANY_INTENT_RIGHT'
       :($historicInstalled
       ?'VERIFY_EXACT_TARGET_PLUGIN_INVENTORY_BEFORE_SCHEDULING_NEW_INSTALL'
       :(!$admitted&&($providerDiagnostics['heartbeat_expired']??false)===true
        ?'RENEW_SIGNED_312_CAPABILITY_THROUGH_ORIGINAL_ADMISSION'
        :(!$admitted&&!empty($providerDiagnostics['exact_handler_registered'])
           ?'VERIFY_SIGNED_312_HEARTBEAT_FRESHNESS_AND_EXACT_SITE_SCOPE'
           :($matched||$unavailable?($status['next_stage']??'COLLECT_NATIVE_EVIDENCE'):'REVALIDATE_TARGET_REGISTRY')))),
    'can_submit_governed_exact_job'=>$admitted,
    'prior_exact_313_observed'=>$matched&&($status['last_original_313_job_verified']??false)===true,
    'new_job_submitted'=>false,
    'new_job_313_verified'=>false,
   ];
  }
  // Dynamic Original 313 is a separate provider family from the five
  // baseline and dynamically registered WP-CLI 312 lanes. Discover it from the enrolled central verifier rather
  // than inferring dispatch from a similarly named operation.
  $dynamicOperations=[];
  if(class_exists('MAD4B_Dynamic_WP_313_Readback_V1',false)){
   try{$v=MAD4B_Dynamic_WP_313_Readback_V1::status();}
   catch(Throwable $e){$v=null;}
   if(is_array($v)&&($v['contract']??null)==='mad4b.dynamic-313-wordpress.v1'){
    $op=(string)($v['operation_id']??'');
    if(preg_match('/^[a-z][a-z0-9]+(?:\.[a-z][a-z0-9]+)+$/D',$op)){
     $ability='mad4b/'.str_replace('.','-',$op).'-dispatch';
     $registered=function_exists('wp_get_ability')&&wp_get_ability($ability)!==null;
     $central=($v['operational_ready']??false)===true;
     $dynamicOperations[]=[
      'operation'=>$op,'provider_family'=>'Original Dynamic 313',
      'state'=>!$central?'CENTRAL_VERIFIER_NOT_READY':
        ($registered?'CENTRAL_VERIFIER_READY_DISPATCH_REGISTERED_UNVERIFIED':
        'CENTRAL_VERIFIER_READY_DISPATCH_MISSING'),
      'central_313_verifier_ready'=>$central,
      'dispatch_ability'=>$ability,
      'dispatch_ability_registered'=>$registered,
      'host_exact_target_grant_verified'=>false,
      'per_job_original_313_receipt_verified'=>false,
      'execution_allowed_by_readiness'=>false,
      'next_step'=>!$central?'RESTORE_ORIGINAL_DYNAMIC_313_PROVIDER':
        ($registered?'VERIFY_SIGNED_EXACT_HOST_RELEASE_ADMISSION':
        'ENROLL_GOVERNED_CODE_RELEASE_DISPATCH_PROVIDER'),
     ];
    }
   }
  }
  $authority=class_exists('MAD4B_Company_Reconcile_Work_Plan_V1',false)
   ?MAD4B_Company_Reconcile_Work_Plan_V1::authority_mode_assessment($company,$environment,$site):null;
  $nativeRoutes=$authority['native_operation_routes']??['state'=>'TARGET_PROVIDER_NOT_OBSERVED','operations'=>[],'operation_count'=>0,'authorizing'=>false];
  $providerEvidence=self::local_provider_evidence($site);
  $providerEvidence['source']=$providerEvidence['state']==='EXACT_TARGET_PROVIDER_INVENTORY_OBSERVED'
   ?'EXACT_LOCAL_RUNTIME':null;
  if($providerEvidence['source']===null&&is_callable(['MAD4B_Company_Reconcile_Work_Plan_V1','remote_provider_compatibility_readback'])){
   $readback=MAD4B_Company_Reconcile_Work_Plan_V1::remote_provider_compatibility_readback($company,$environment,$site);
   if(is_array($readback)){
    $projected=self::provider_evidence_projection($site,$readback['inventory']);
    if($projected['state']==='EXACT_TARGET_PROVIDER_INVENTORY_OBSERVED'){
     $providerEvidence=$projected;
     $providerEvidence['source']=$readback['source'];
     $providerEvidence['observed_epoch']=$readback['observed_epoch'];
    }
   }
  }
  return [
   'release_reconciliation'=>self::release_reconciliation($result,$dynamicOperations,$nativeRoutes,$providerEvidence),
   'native_wordpress_routes'=>$nativeRoutes,
   'native_wordpress_route_count'=>$nativeRoutes['operation_count'],
   'native_wordpress_observation'=>$authority['target_native_provider_observation']??'NOT_OBSERVED_FOR_EXACT_TARGET',
   'native_wordpress_routes_are_not_host_intents'=>true,
   'contract'=>self::CONTRACT,'company_code'=>$company,
   'site_uuid'=>$uuid,'environment'=>$environment,
   'canonical_origin'=>$site['canonical_origin']??null,
   'collected_at_utc'=>gmdate('c'),
   'operations'=>$result,'ready_operation_count'=>$ready,
   'operation_count'=>count($operations),
   'dynamic_operations'=>$dynamicOperations,
   'dynamic_operation_count'=>count($dynamicOperations),
   'total_discovered_operation_count'=>count($operations)+count($dynamicOperations),
   'dynamic_313_is_not_a_312_capability'=>true,
   'state'=>$ready===count($operations)?'ALL_OPERATIONS_PREFLIGHT_READY':'PARTIAL_OPERATION_READINESS',
   'one_blocked_provider_does_not_block_other_ready_operations'=>true,
   'execution_authorized_by_this_report'=>false,
   'target_provider_receipts_verified'=>false,
   'company_publication_authorized'=>false,
   'mutation_performed'=>false,
  ];
 }
 /** Group fresh original preflight decisions by repair dependency. Standing
  * authority is reused only for the exact intent, never for a different
  * release, new artifact or independently protected Host operation. */
 public static function release_reconciliation(array $operations,array $dynamic=[],array $nativeRoutes=[],?array $providerEvidence=null):array {
  $source='MAD4B_SCP_Live_Acceptance_Observer';
  $package=null;
  if(is_callable([$source,'build_provenance_status'])){
   try{$p=$source::build_provenance_status();}catch(Throwable $e){$p=null;}
   if(is_array($p)){
    $ready=($p['manifest_present']??null)===true&&($p['manifest_valid']??null)===true
     &&($p['runtime_manifest_match']??null)===true&&($p['stale']??null)===false
     &&is_string($p['source_commit_sha']??null)&&preg_match('/^[a-f0-9]{40}$/D',$p['source_commit_sha'])
     &&is_string($p['build_fingerprint']??null)&&preg_match('/^[a-f0-9]{64}$/D',$p['build_fingerprint']);
    $reasons=is_array($p['provenance_mismatch']??null)?$p['provenance_mismatch']:[];
    $package=['state'=>$ready?'EXACT_BUILD_OBSERVED':'SOURCE_PACKAGE_RECONCILIATION_REQUIRED',
     'runtime_file_mismatch_count'=>count(array_filter($reasons,static fn($v)=>is_string($v)&&str_starts_with($v,'runtime_file_mismatch:'))),
     'source_commit_sha'=>$ready?$p['source_commit_sha']:null,'authorizing'=>false];
   }
  }
  $groups=[];$reuse=0;
  foreach($operations as $op){
   $verified=($op['grant_principal_intent_delegation_verified']??null)===true
    &&($op['standing_delegation_reuse']??null)==='REUSE_EXACT_EXISTING_DELEGATION';
   $reuse+=(int)$verified;
   if($verified)$action=($op['can_submit_governed_exact_job']??false)===true
    ?'REUSE_DELEGATION_PREPARE_EXACT_JOB':'REUSE_DELEGATION_REPAIR_ORIGINAL_PROVIDER';
   elseif(($op['standing_delegation_reuse']??null)==='ORIGINAL_SCOPE_REVIEW_REQUIRED')
    $action='REVIEW_EXACT_MISSING_COMPANY_RIGHT';
   else $action='REOBSERVE_EXACT_GRANT_AND_TRANSPORT';
   $groups[$action][]=$op['operation'];
  }
  $protected=[];
  foreach($dynamic as $op)$protected[]=['operation'=>$op['operation'],'next_step'=>$op['next_step'],
   'standing_wordpress_delegation_is_not_host_release_grant'=>true];
  return ['contract'=>'mad4b.company-release-reconciliation.v1','source_package'=>$package,
   'source_package_scope'=>'central_runtime_only','protected_release_operations'=>$protected,
   'ordinary_operation_groups'=>$groups,'exact_existing_delegations_verified'=>$reuse,
   'native_catalog_review'=>self::native_catalog_review($nativeRoutes),
   'provider_compatibility_observation'=>$providerEvidence??self::provider_evidence_projection([],null),
   'reuse_valid_delegations_before_owner_review'=>true,'new_artifact_admission_still_required'=>true,
   'protected_release_does_not_block_ordinary_operations'=>true,
   'automatic_retry_after_denial'=>false,'execution_authorized'=>false,'authorizing'=>false,
   'mutation_performed'=>false];
 }
 /** Only observe the exact local target. Never inherit Central evidence remotely. */
 private static function local_provider_evidence(array $target):array {
  $profile='MAD4B_SCP_Site_Profile';
  $provider='MAD4B_SCP_Provider_Compatibility_Certification';
  if(!is_callable([$profile,'origin_enrolled'])||!is_callable([$profile,'site_uuid'])
   ||!is_callable([$profile,'current_origin'])||!is_callable([$profile,'current_environment'])
   ||!is_callable([$provider,'inventory'])||$profile::origin_enrolled()!==true
   ||$profile::site_uuid()!==($target['site_uuid']??null)
   ||$profile::current_origin()!==($target['canonical_origin']??null)
   ||$profile::current_environment()!==($target['environment']??null))
   return self::provider_evidence_projection($target,null);
  try{$inventory=$provider::inventory();}catch(Throwable $e){$inventory=null;}
  return self::provider_evidence_projection($target,is_array($inventory)?$inventory:null);
 }
 /** Pure evidence reducer; no authority, certification or remote execution. */
 public static function provider_evidence_projection(array $target,?array $inventory):array {
  $out=['contract'=>'mad4b.company-provider-reconciliation-observation.v1',
   'state'=>'EXACT_TARGET_PROVIDER_OBSERVATION_REQUIRED','providers'=>[],
   'provider_count'=>0,'catalog_digest'=>null,'read_only'=>true,'authorizing'=>false,
   'certification_issued'=>false,'execution_authorized'=>false,'mutation_performed'=>false];
  $scope=$inventory['observation_scope']??null;
  $digest=$target['identity_evidence']['profile_digest']??null;
  if(!is_array($inventory)||($inventory['contract']??null)!=='mad4b.provider-compatibility-certification.v1'
   ||($inventory['read_only']??null)!==true||($inventory['authorizing']??null)!==false
   ||!is_array($scope)||($scope['contract']??null)!=='mad4b.provider-observation-scope.v1'
   ||($scope['state']??null)!=='EXACT_PROFILE_OBSERVED'||($scope['authorizing']??null)!==false
   ||($scope['read_only']??null)!==true||($scope['mutation_performed']??null)!==false
   ||!in_array($target['environment']??null,['local','development','staging','production'],true)
   ||!is_string($digest)||!preg_match('/^[a-f0-9]{64}$/D',$digest)
   ||($scope['profile_digest']??null)!==$digest
   ||empty($target['site_uuid'])||empty($target['canonical_origin'])
   ||($scope['site_uuid']??null)!==$target['site_uuid']
   ||($scope['canonical_origin']??null)!==$target['canonical_origin']
   ||($scope['environment']??null)!==$target['environment']
   ||!is_string($inventory['catalog_digest']??null)||!preg_match('/^[a-f0-9]{64}$/D',$inventory['catalog_digest'])
   ||!is_array($inventory['providers']??null)||count($inventory['providers'])>128
   ||($inventory['provider_count']??null)!==count($inventory['providers']))return $out;
  $rows=[];
  foreach($inventory['providers'] as $id=>$p){
   if(!is_string($id)||!preg_match('/^[a-z0-9_-]{1,64}$/D',$id)||!is_array($p)
    ||($p['provider_id']??null)!==$id||!is_bool($p['available']??null)
    ||!is_string($p['compatibility_state']??null)||!preg_match('/^[a-z0-9_]{1,64}$/D',$p['compatibility_state'])
    ||!is_bool($p['exact_runtime_certified']??null))return $out;
   $rows[]=['provider_id'=>$id,'available'=>$p['available'],
    'compatibility_state'=>$p['compatibility_state'],'exact_runtime_certified_observed'=>$p['exact_runtime_certified'],
    'next_action'=>!$p['available']?'INSPECT_TARGET_PROVIDER_AVAILABILITY':
     (!$p['exact_runtime_certified']?'REVIEW_ORIGINAL_PROVIDER_COMPATIBILITY':'REOBSERVE_ON_ARTIFACT_OR_PROFILE_CHANGE'),
    'execution_authorized'=>false];
  }
  $out['state']='EXACT_TARGET_PROVIDER_INVENTORY_OBSERVED';
  $out['providers']=$rows;$out['provider_count']=count($rows);
  $out['catalog_digest']=$inventory['catalog_digest'];
  return $out;
 }
 /** Advisory catalog diagnostics; not a grant or a repair command. */
 public static function native_catalog_review(array $routes):array {
  $out=['state'=>'TARGET_OBSERVATION_REQUIRED','groups'=>[],'read_only'=>true,'authorizing'=>false];
  if(($routes['authorizing']??null)!==false||!is_array($routes['operations']??null))return $out;
  $dependencies=['TARGET_PROVIDER_NOT_LOADED'=>'REVIEW_ORIGINAL_PROVIDER_LOADING',
   'TARGET_ABILITY_REGISTRY_UNAVAILABLE'=>'REVIEW_TARGET_REGISTRY_AVAILABILITY',
   'TARGET_PROVIDER_OBSERVATION_INCOMPLETE'=>'REFRESH_TARGET_PROVIDER_OBSERVATION',
   'TARGET_NATIVE_ABILITY_INVENTORY_EMPTY'=>'REVIEW_ORIGINAL_ABILITY_DECLARATION'];
  $state=$routes['state']??null;
  if(is_string($state)&&isset($dependencies[$state])){
   $out['state']=$dependencies[$state];return $out;
  }
  if($state!=='TARGET_PROVIDER_OBSERVED')return $out;
  $out['state']='TARGET_CATALOG_REVIEW';
  $groups=[];
  foreach($routes['operations'] as $row){
   if(!is_array($row)||($row['execution_authorized']??null)!==false
    ||!is_string($row['ability_name']??null))continue;
   $name=$row['ability_name'];
   if(($row['state']??null)==='TARGET_ABILITY_NOT_OBSERVED')$group='REVIEW_ORIGINAL_REGISTRATION';
   elseif(($row['state']??null)==='TARGET_NATIVE_MODE_NOT_OBSERVED_ACTIVE')$group='REVIEW_TARGET_PRINCIPAL_MODE';
   elseif(($routes['write_catalog_observed']??null)!==true)$group='REFRESH_TARGET_CATALOG_OBSERVATION';
   elseif(($row['write_catalog_state']??null)==='REGISTERED_NOT_MOUNTED')$group='REVIEW_ORIGINAL_CATALOG_ELIGIBILITY';
   elseif(($row['write_catalog_state']??null)==='MOUNTED')$group='CATALOG_MOUNT_OBSERVED';
   else $group='REFRESH_TARGET_CATALOG_OBSERVATION';
   $groups[$group][]=$name;
  }
  ksort($groups,SORT_STRING);
  $out['groups']=$groups;
  return $out;
 }
 /** Bounded fleet observation for the existing host inventory worker. */
 public static function fleet_observation(string $company='',string $environment=''):array {
  $out=['contract'=>'mad4b.company-release-reconciliation-fleet.v1','state'=>'DEFERRED',
   'observed_epoch'=>time(),'targets'=>[],'read_only'=>true,'authorizing'=>false,'mutation_performed'=>false];
  if(!class_exists('MAD4B_Company_Portfolio_Manager_V1',false)
   ||!MAD4B_Company_Portfolio_Manager_V1::staging()
   ||!is_callable(['MAD4B_Company_Environment_Registry_V2','discover']))return $out;
  if(($company!==''||$environment!=='')&&(!preg_match('/^[a-z][a-z0-9-]{2,47}$/D',$company)
    ||!in_array($environment,['production','staging'],true)))return $out;
  $scopes=[];
  foreach(MAD4B_Company_Environment_Registry_V2::discover() as $c=>$entry){
   foreach(($entry['environments']??[]) as $e=>$t){
    if(!is_string($c)||!preg_match('/^[a-z][a-z0-9-]{2,47}$/D',$c)||!in_array($e,['production','staging'],true)
     ||!is_array($t)||($t['company_id']??null)!==$c||($t['environment']??null)!==$e
     ||!wp_is_uuid((string)($t['site_uuid']??''))||empty($t['canonical_origin'])
     ||($company!==''&&($c!==$company||$e!==$environment)))continue;
    $scopes[$c.':'.$e]=[$c,$e,$t['site_uuid'],$t['canonical_origin']];
   }
  }
  if(count($scopes)>40||!$scopes)return $out;
  ksort($scopes);$scopes=array_values($scopes);
  // Rotate independent scopes; no per-site CLI boot or unbounded fleet sweep.
  $offset=intdiv(time(),900)%count($scopes);
  $scopes=array_merge(array_slice($scopes,$offset),array_slice($scopes,0,$offset));
  $deadline=microtime(true)+20;$checked=0;
  foreach($scopes as [$c,$e,$uuid,$origin]){
   $row=['company'=>$c,'environment'=>$e,'site_uuid'=>$uuid,'canonical_origin'=>$origin,
    'state'=>'DEFERRED_BUDGET','assessment'=>null];
   if(microtime(true)<$deadline&&$checked<8){
    $checked++;
    try{$r=self::inspect($c,$e,$uuid);}catch(Throwable $ex){$r=null;}
    if(is_array($r)&&($r['contract']??null)===self::CONTRACT&&($r['company_code']??null)===$c
     &&($r['environment']??null)===$e&&($r['site_uuid']??null)===$uuid&&($r['canonical_origin']??null)===$origin
     &&($r['execution_authorized_by_this_report']??null)===false&&($r['mutation_performed']??null)===false){
     $a=$r['release_reconciliation']??null;
     if(is_array($a)&&($a['contract']??null)==='mad4b.company-release-reconciliation.v1'
       &&($a['authorizing']??null)===false&&($a['execution_authorized']??null)===false&&($a['mutation_performed']??null)===false){
      $row['state']='ORIGINAL_PREFLIGHT_OBSERVED';$row['assessment']=$a;
     }
    }
    if($row['assessment']===null)$row['state']='ORIGINAL_PREFLIGHT_DEFERRED';
   }
   $out['targets'][]=$row;
  }
  $out['state']='FLEET_OBSERVATION_COMPLETE';$out['observed_epoch']=time();
  return $out;
 }
 public static function routes():void {
  if(!class_exists('MAD4B_Company_Portfolio_Manager_V1',false)||
   !MAD4B_Company_Portfolio_Manager_V1::staging())return;
  register_rest_route('mad4b/v1',
   '/company-brand-readiness/companies/(?P<company>[a-z][a-z0-9-]{2,47})/reconcile-operations',[
    'methods'=>'GET',
    'permission_callback'=>['MAD4B_Company_Readiness_Governance','guard'],
    'callback'=>static function(WP_REST_Request $request){
     $result=self::inspect((string)$request->get_param('company'),
      (string)$request->get_param('environment'),(string)$request->get_param('expected_site_uuid'));
     if(is_wp_error($result))return $result;
     $response=rest_ensure_response($result);
     $response->header('Cache-Control','private, no-store');
     return $response;
    }
   ]);
 }
 public static function boot():void {
  add_action('rest_api_init',[__CLASS__,'routes'],95);
  if(defined('WP_CLI')&&WP_CLI&&class_exists('WP_CLI')){
   WP_CLI::add_command('mad4b company-reconcile-operations-fleet',static function($args,$assoc){
    if($assoc||!in_array(count($args),[0,2],true))WP_CLI::error('EXACT_OPTIONAL_COMPANY_ENVIRONMENT_REQUIRED');
    WP_CLI::line(wp_json_encode(self::fleet_observation((string)($args[0]??''),(string)($args[1]??'')),JSON_UNESCAPED_SLASHES));
   });
   WP_CLI::add_command('mad4b company-reconcile-operations',static function($args){
    $r=self::inspect((string)($args[0]??''),(string)($args[1]??''),(string)($args[2]??''));
    if(is_wp_error($r))WP_CLI::error($r->get_error_code());
    WP_CLI::line(wp_json_encode($r,JSON_PRETTY_PRINT|JSON_UNESCAPED_SLASHES));
   });
  }
 }
}
}
MAD4B_Company_Reconcile_Operation_Readiness_V1::boot();
