<?php
define('ABSPATH',__DIR__);
function add_action(...$args){}
require dirname(__DIR__).'/includes/class-mad4b-company-reconcile-work-plan.php';
function ck($ok,$m){if(!$ok)throw new Exception($m);echo "PASS $m\n";}
$c=MAD4B_Company_Reconcile_Work_Plan_V1::class;
$r=$c::authority_mode_assessment('example','production',null);
ck($r['central_design_review']===[]&&!$r['scope_registered'],'missing source or binding is not inferred');
require dirname(__DIR__,2).'/mad4b-site-control-plane/includes/class-mad4b-authority-enrollment-read-interface.php';
$a=$c::authority_mode_assessment('example','staging',['site_uuid'=>'11111111-1111-4111-8111-111111111111']);
$b=$c::authority_mode_assessment('example','production',['site_uuid'=>'22222222-2222-4222-8222-222222222222']);
ck(count($a['central_design_review'])===3,'reuse source mode review');
ck($a['environment']!==$b['environment']&&$a['site_uuid']!==$b['site_uuid'],'exact scope preserved');
foreach([$a,$b] as $x){ck($x['scope_registered']&&$x['effective_policy']===null&&$x['provider_readiness']==='EXACT_TARGET_OBSERVATION_REQUIRED','no central policy inheritance inferred');ck($x['delegation_status']==='NOT_VERIFIED'&&$x['read_only']&&!$x['activation_supported']&&!$x['authorizing'],'no authority or delegation conferred');}

class MAD4B_SCP_Site_Profile{
 static $enrolled=true;
 static function origin_enrolled(){return self::$enrolled;}
 static function site_uuid(){return '11111111-1111-4111-8111-111111111111';}
 static function current_origin(){return 'https://example.test';}
 static function current_environment(){return 'staging';}
}
class MAD4B_SCP_Delegation_Mode{
 static function selected_mode(){return 'delegated_user';}
 static function native_write_abilities(){return ['seo/update-meta'];}
}
class FixtureAbility{function get_name(){return 'seo/update-meta';}}
function wp_get_ability($name){return $name==='seo/update-meta'?new FixtureAbility():null;}
$target=['site_uuid'=>MAD4B_SCP_Site_Profile::site_uuid(),'canonical_origin'=>'https://example.test','environment'=>'staging'];
$x=$c::authority_mode_assessment('example','staging',$target);
ck($x['target_native_provider_observation']==='EXACT_LOCAL_RUNTIME'&&$x['target_native_provider_inventory']['registered_abilities']===['seo/update-meta'],'exact local provider inventory');
ck(!$x['authorizing']&&$x['effective_policy']===null,'inventory never grants authority');
foreach([array_replace($target,['site_uuid'=>'other']),array_replace($target,['canonical_origin'=>'https://other.test']),array_replace($target,['environment'=>'production'])] as $other){
 $x=$c::authority_mode_assessment('example','staging',$other);
 ck($x['target_native_provider_inventory']===null&&$x['central_native_provider_inventory']['registered_abilities']===['seo/update-meta'],'central inventory not inherited across binding mismatch');
}
MAD4B_SCP_Site_Profile::$enrolled=false;
ck($c::authority_mode_assessment('example','staging',$target)['target_native_provider_inventory']===null,'unverified origin rejected');

function get_option($key,$default=[]){return $GLOBALS['authority_fixture_options'][$key]??$default;}
$remote=['site_uuid'=>'22222222-2222-4222-8222-222222222222','canonical_origin'=>'https://remote.test','environment'=>'production'];
$plan=$remote+['plan_hash'=>str_repeat('a',64)];
$inventory=['contract'=>'mad4b.native-wordpress-principal-inventory.v1','scope'=>'local_wordpress_only','registered_abilities'=>['media/set-featured'],'unobserved_abilities'=>[],'authorization_conferred'=>false,'execution_ready'=>false];
$row=$plan+['contract'=>'mad4b.company-plugin-target-readback.v1','company'=>'example','readback_kind'=>'LIVE_COOLIFY_WPCLI_OBSERVATION','native_313_certified'=>false,'production_mutated'=>false,'native_principal_observed_epoch'=>time(),'native_principal_inventory'=>$inventory];
$GLOBALS['authority_fixture_options']['mad4b_company_plugin_sync_plan_v1']=['example:production'=>$plan];
$store='mad4b_company_plugin_target_inventory_readback_v1';
$GLOBALS['authority_fixture_options'][$store]=['example:production'=>$row];
$x=$c::authority_mode_assessment('example','production',$remote);
ck($x['target_native_provider_observation']==='FRESH_HOST_WPCLI_UNSIGNED'&&$x['target_native_provider_inventory']['registered_abilities']===['media/set-featured']&&!$x['authorizing'],'fresh remote advisory inventory');
foreach([['native_principal_observed_epoch'=>time()-3601],['native_principal_observed_epoch'=>time()+60],['site_uuid'=>'other'],['canonical_origin'=>'https://other.test'],['plan_hash'=>str_repeat('b',64)],['environment'=>'staging'],['native_principal_inventory'=>array_replace($inventory,['authorization_conferred'=>true])]] as $bad){
 $GLOBALS['authority_fixture_options'][$store]=['example:production'=>array_replace($row,$bad)];
 ck($c::authority_mode_assessment('example','production',$remote)['target_native_provider_inventory']===null,'reject stale or mismatched remote observation');
}
$ext=$remote+['contract'=>'mad4b.native-principal-runtime-observation.v1','company'=>'example','transport'=>'pinned_ssh_wpcli','observed_epoch'=>time(),'read_only'=>true,'authorizing'=>false,'inventory'=>array_replace($inventory,['registered_abilities'=>['seo/update-meta']])];
$GLOBALS['authority_fixture_options'][$store]=['example:production'=>['external_native_principal_observation'=>$ext]];
$x=$c::authority_mode_assessment('example','production',$remote);
ck($x['target_native_provider_observation']==='FRESH_PINNED_SSH_WPCLI_UNSIGNED'&&$x['target_native_provider_inventory']['registered_abilities']===['seo/update-meta']&&!$x['authorizing'],'external observation without plugin evidence');
$GLOBALS['authority_fixture_options'][$store]=['example:production'=>array_replace($row,['native_principal_observed_epoch'=>time()-10,'external_native_principal_observation'=>$ext])];
ck($c::authority_mode_assessment('example','production',$remote)['target_native_provider_observation']==='FRESH_PINNED_SSH_WPCLI_UNSIGNED','newest external observation preferred');
$GLOBALS['authority_fixture_options'][$store]=['example:production'=>array_replace($row,['native_principal_observed_epoch'=>time(),'external_native_principal_observation'=>array_replace($ext,['observed_epoch'=>time()-10])])];
ck($c::authority_mode_assessment('example','production',$remote)['target_native_provider_observation']==='FRESH_HOST_WPCLI_UNSIGNED','newest local observation preferred');
foreach([['site_uuid'=>'other'],['observed_epoch'=>time()-3601],['authorizing'=>true],['environment'=>'staging']] as $bad){
 $GLOBALS['authority_fixture_options'][$store]=['example:production'=>['external_native_principal_observation'=>array_replace($ext,$bad)]];
 ck($c::authority_mode_assessment('example','production',$remote)['target_native_provider_inventory']===null,'reject external mismatch '.array_key_first($bad));
}
$routes=$c::native_operation_routes(null);
ck($routes['operation_count']===0&&!$routes['authorizing'],'no route without target observation');
$native=array_replace($inventory,['provider_loaded'=>true,'registry_available'=>true,'principal_mode'=>'delegated_user',
 'registered_abilities'=>['media/set-featured','seo/update-meta'],'unobserved_abilities'=>['seo/update-meta','mad4b/content-job-create']]);
$routes=$c::native_operation_routes($native);
ck($routes['operation_count']===3&&$routes['candidate_count']===1,'exact registered ability only; conflicts remain unobserved');
foreach($routes['operations'] as $op)ck(!$op['execution_authorized']&&!$op['host_intent_equivalence_inferred']&&!$op['automatic_fallback_after_denial'],'no execution or broad host intent inferred');
foreach([['principal_mode'=>'independent_nhi'],['registry_available'=>false],['provider_loaded'=>false]] as $change)
 ck($c::native_operation_routes(array_replace($native,$change))['candidate_count']===0,'inactive native route '.array_key_first($change));
$GLOBALS['authority_fixture_options'][$store]=['example:production'=>['external_native_principal_observation'=>array_replace($ext,['inventory'=>$native])]];
$x=$c::authority_mode_assessment('example','production',$remote);
ck($x['native_operation_routes']['candidate_count']===1,'route uses exact remote provider');
class MAD4B_Company_Portfolio_Manager_V1{static function staging(){return true;}}
class MAD4B_Company_Environment_Registry_V2{
 static function target($c,$e){return $GLOBALS['fixture_operation_target'];}
 static function discover(){return ['example'=>['environments'=>['production'=>$GLOBALS['fixture_operation_target'],'staging'=>array_replace($GLOBALS['fixture_operation_target'],['environment'=>'wrong'])]]];}
}
function wp_is_uuid($s){return (bool)preg_match('/^[a-f0-9]{8}(-[a-f0-9]{4}){3}-[a-f0-9]{12}$/D',$s);}
function is_wp_error($r){return $r instanceof WP_Error;}
$GLOBALS['fixture_operation_target']=$remote+['company_id'=>'example'];
require dirname(__DIR__).'/includes/class-mad4b-company-reconcile-operation-readiness.php';
$remoteDigest=str_repeat('d',64);
$remoteBound=$remote+['identity_evidence'=>['profile_digest'=>$remoteDigest]];
$remoteInventory=['contract'=>'mad4b.provider-compatibility-certification.v1',
 'read_only'=>true,'authorizing'=>false,'catalog_digest'=>str_repeat('c',64),
 'provider_count'=>1,'providers'=>['example'=>['provider_id'=>'example','available'=>true,
 'compatibility_state'=>'compatible_unattested','exact_runtime_certified'=>false]],
 'observation_scope'=>['contract'=>'mad4b.provider-observation-scope.v1',
 'state'=>'EXACT_PROFILE_OBSERVED','environment'=>'production','site_uuid'=>$remote['site_uuid'],
 'canonical_origin'=>$remote['canonical_origin'],'profile_digest'=>$remoteDigest,
 'read_only'=>true,'authorizing'=>false,'mutation_performed'=>false]];
$providerRow=array_replace($row,['provider_compatibility_observed_epoch'=>time(),
 'provider_compatibility_inventory'=>$remoteInventory]);
$originalStore=$GLOBALS['authority_fixture_options'][$store];
$originalTarget=$GLOBALS['fixture_operation_target'];
$GLOBALS['fixture_operation_target']=$remoteBound+['company_id'=>'example'];
$GLOBALS['authority_fixture_options'][$store]=['example:production'=>$providerRow];
$readerClass=MAD4B_Company_Reconcile_Operation_Readiness_V1::class;
$remoteReport=$readerClass::inspect('example','production',$remote['site_uuid']);
$observed=$remoteReport['release_reconciliation']['provider_compatibility_observation'];
ck($observed['source']==='FRESH_HOST_WPCLI_UNSIGNED'&&$observed['provider_count']===1
 &&!$observed['certification_issued']&&!$observed['execution_authorized'],'original remote provider readback correlated in reconciliation');
foreach([['provider_compatibility_observed_epoch'=>time()-3601],
 ['provider_compatibility_observed_epoch'=>time()+60],['plan_hash'=>str_repeat('f',64)],
 ['site_uuid'=>'other'],['native_313_certified'=>true],
 ['provider_compatibility_inventory'=>array_replace($remoteInventory,['authorizing'=>true])],
 ['provider_compatibility_inventory'=>array_replace($remoteInventory,['observation_scope'=>array_replace($remoteInventory['observation_scope'],['profile_digest'=>str_repeat('e',64)])])]] as $bad){
 $GLOBALS['authority_fixture_options'][$store]=['example:production'=>array_replace($providerRow,$bad)];
 $report=$readerClass::inspect('example','production',$remote['site_uuid']);
 ck($report['release_reconciliation']['provider_compatibility_observation']['provider_count']===0,'reject remote provider mismatch '.array_key_first($bad));
}
// Same original consumer must accept fresh external SSH evidence even
// where no local Coolify plugin observation is available.
$externalProvider=['contract'=>'mad4b.external-provider-compatibility-observation.v1',
 'company'=>'example','environment'=>'production','site_uuid'=>$remote['site_uuid'],
 'canonical_origin'=>$remote['canonical_origin'],'transport'=>'pinned_ssh_wpcli',
 'observed_epoch'=>time(),'read_only'=>true,'authorizing'=>false,'inventory'=>$remoteInventory];
$GLOBALS['authority_fixture_options'][$store]=['example:production'=>['external_provider_compatibility_observation'=>$externalProvider]];
$report=$readerClass::inspect('example','production',$remote['site_uuid']);
$observed=$report['release_reconciliation']['provider_compatibility_observation'];
ck($observed['source']==='FRESH_PINNED_SSH_WPCLI_UNSIGNED'&&$observed['provider_count']===1
 &&!$observed['execution_authorized'],'external provider readback without local plugin observation');
$GLOBALS['authority_fixture_options'][$store]=['example:production'=>array_replace($providerRow,[
 'provider_compatibility_observed_epoch'=>time()-30,'external_provider_compatibility_observation'=>$externalProvider])];
ck($c::remote_provider_compatibility_readback('example','production',$remoteBound)['source']==='FRESH_PINNED_SSH_WPCLI_UNSIGNED','newer external provider evidence preferred');
$GLOBALS['authority_fixture_options'][$store]=['example:production'=>array_replace($providerRow,[
 'provider_compatibility_observed_epoch'=>time(),'external_provider_compatibility_observation'=>array_replace($externalProvider,['observed_epoch'=>time()-30])])];
ck($c::remote_provider_compatibility_readback('example','production',$remoteBound)['source']==='FRESH_HOST_WPCLI_UNSIGNED','newer local provider evidence preferred');
foreach([['site_uuid'=>'other'],['transport'=>'other'],['authorizing'=>true],['observed_epoch'=>time()-3601],
 ['inventory'=>array_replace($remoteInventory,['observation_scope'=>array_replace($remoteInventory['observation_scope'],['profile_digest'=>str_repeat('f',64)])])]] as $bad){
 $GLOBALS['authority_fixture_options'][$store]=['example:production'=>['external_provider_compatibility_observation'=>array_replace($externalProvider,$bad)]];
 ck($c::remote_provider_compatibility_readback('example','production',$remoteBound)===null,'reject external compatibility mismatch '.array_key_first($bad));
}
$GLOBALS['authority_fixture_options'][$store]=$originalStore;
$GLOBALS['fixture_operation_target']=$originalTarget;

$reader=MAD4B_Company_Reconcile_Operation_Readiness_V1::class;
foreach(['local','development','staging','production'] as $env){
 $targetProvider=['environment'=>$env,'site_uuid'=>'11111111-1111-4111-8111-111111111111',
  'canonical_origin'=>'https://'.$env.'.example.org','identity_evidence'=>['profile_digest'=>str_repeat('a',64)]];
 $scope=['contract'=>'mad4b.provider-observation-scope.v1','state'=>'EXACT_PROFILE_OBSERVED',
  'environment'=>$env,'site_uuid'=>$targetProvider['site_uuid'],'canonical_origin'=>$targetProvider['canonical_origin'],
  'profile_digest'=>str_repeat('a',64),'read_only'=>true,'authorizing'=>false,'mutation_performed'=>false];
 $inv=['contract'=>'mad4b.provider-compatibility-certification.v1','read_only'=>true,'authorizing'=>false,
  'observation_scope'=>$scope,'catalog_digest'=>str_repeat('b',64),'provider_count'=>1,
  'providers'=>['example'=>['provider_id'=>'example','available'=>true,'compatibility_state'=>'compatible_unattested','exact_runtime_certified'=>false]]];
 $projection=$reader::provider_evidence_projection($targetProvider,$inv);
 ck($projection['state']==='EXACT_TARGET_PROVIDER_INVENTORY_OBSERVED'&&$projection['provider_count']===1,'provider inventory correlates '.$env);
 ck(!$projection['certification_issued']&&!$projection['execution_authorized']&&$projection['providers'][0]['next_action']==='REVIEW_ORIGINAL_PROVIDER_COMPATIBILITY','advisory remediation only');
 foreach(['environment'=>'unknown','canonical_origin'=>'https://other.example.org','site_uuid'=>'other','profile_digest'=>str_repeat('c',64),'authorizing'=>true] as $key=>$value){
  $bad=array_replace($inv,['observation_scope'=>array_replace($scope,[$key=>$value])]);
  ck($reader::provider_evidence_projection($targetProvider,$bad)['provider_count']===0,'reject provider observation mismatch '.$key);
 }
 $release=$reader::release_reconciliation([],[],[],$projection);
 ck($release['provider_compatibility_observation']===$projection&&!$release['execution_authorized'],'existing reconciliation projects advisory evidence');
}

$readiness=MAD4B_Company_Reconcile_Operation_Readiness_V1::inspect('example','production',$remote['site_uuid']);
ck($readiness['ready_operation_count']===0&&$readiness['native_wordpress_routes']['candidate_count']===1,'missing host executor does not hide native route candidates');
ck($readiness['operation_count']===5&&$readiness['native_wordpress_route_count']===3&&!$readiness['execution_authorized_by_this_report'],'separate original host and native ability matrices');

if(true){
class MAD4B_Company_Native_Write_Executor_V1 {
 static function supported_operation($intent){return $intent==='example.resource.write';}
 static function preflight_status($company,$environment,$intent){
  $t=$GLOBALS['fixture_operation_target'];
  $row=['contract'=>'mad4b.company-native-write-preflight.v1','company_code'=>$company,
    'environment'=>$environment,'intent'=>$intent,'site_uuid'=>$t['site_uuid'],
    'canonical_origin'=>$t['canonical_origin'],'scope_preflight_passed'=>true,
    'original_transport_verified'=>true,'exact_grant_principal_intent_delegation_verified'=>true,
    'operation_provider_ready'=>true,'transport_provider_ready'=>true,
    'target_wordpress_actor_capability_verified'=>true,'state'=>'AUTHORITY_AND_EXECUTOR_READY_FOR_EXACT_JOB'];
  if($intent==='strategy.write')return array_replace($row,['operation_provider_ready'=>false,'state'=>'AUTHORITY_READY_EXECUTOR_NOT_READY']);
  if($intent==='commerce.write')return array_replace($row,['exact_grant_principal_intent_delegation_verified'=>false,'state'=>'EXACT_OWNER_INTENT_DELEGATION_REQUIRED']);
  if($intent==='plugin.install')return array_replace($row,['environment'=>'staging']);
  if($intent==='operations.write')return array_replace($row,['original_transport_verified'=>false]);
  return $row;
 }
}
class MAD4B_SCP_Live_Acceptance_Observer {
 static $ready=false;
 static function build_provenance_status(){return ['manifest_present'=>true,'manifest_valid'=>true,
 'runtime_manifest_match'=>self::$ready,'stale'=>!self::$ready,'source_commit_sha'=>str_repeat('a',40),
 'build_fingerprint'=>str_repeat('b',64),'provenance_mismatch'=>self::$ready?[]:['runtime_file_mismatch:a','package_manifest_digest_mismatch']];}
}
}
$r=MAD4B_Company_Reconcile_Operation_Readiness_V1::inspect('example','production',$remote['site_uuid']);
$g=$r['release_reconciliation'];$groups=$g['ordinary_operation_groups'];
ck($r['ready_operation_count']===1&&$g['exact_existing_delegations_verified']===2,'reuse only verified original exact grants');
ck($groups['REUSE_DELEGATION_PREPARE_EXACT_JOB']===['content.write'],'valid delegation reused for exact job preparation');
ck($groups['REUSE_DELEGATION_REPAIR_ORIGINAL_PROVIDER']===['strategy.write'],'provider failure does not require new owner approval');
ck($groups['REVIEW_EXACT_MISSING_COMPANY_RIGHT']===['commerce.write'],'explicit missing right is distinct from provider repair');
ck($groups['REOBSERVE_EXACT_GRANT_AND_TRANSPORT']===['operations.write','plugin.install'],'unverified transport and wrong scope cannot reuse delegation');
ck($g['source_package']['state']==='SOURCE_PACKAGE_RECONCILIATION_REQUIRED'&&$g['source_package']['runtime_file_mismatch_count']===1,'original central manifest mismatch counted separately');
ck($r['ready_operation_count']===1&&$g['protected_release_does_not_block_ordinary_operations'],'source mismatch does not disable unrelated native routes');
MAD4B_SCP_Live_Acceptance_Observer::$ready=true;
$g=MAD4B_Company_Reconcile_Operation_Readiness_V1::release_reconciliation($r['operations'],[['operation'=>'host.source.release','next_step'=>'VERIFY_SIGNED_EXACT_HOST_RELEASE_ADMISSION']]);
ck($g['source_package']['state']==='EXACT_BUILD_OBSERVED'&&$g['protected_release_operations'][0]['standing_wordpress_delegation_is_not_host_release_grant'],'central source parity is not host grant');
ck(!$g['authorizing']&&!$g['execution_authorized']&&!$g['automatic_retry_after_denial']&&$g['new_artifact_admission_still_required'],'no implicit authorization or retry');

$f=MAD4B_Company_Reconcile_Operation_Readiness_V1::fleet_observation();
ck($f['state']==='FLEET_OBSERVATION_COMPLETE'&&count($f['targets'])===1,'fleet uses exact original registry scope only');
ck($f['targets'][0]['state']==='ORIGINAL_PREFLIGHT_OBSERVED'&&$f['targets'][0]['assessment']['exact_existing_delegations_verified']===2,'fleet reuses existing preflight assessment');
ck(!$f['authorizing']&&!$f['mutation_performed']&&$f['read_only'],'fleet never executes repairs or grants');
ck(MAD4B_Company_Reconcile_Operation_Readiness_V1::fleet_observation('example','staging')['targets']===[],'no cross-environment fallback');
ck(MAD4B_Company_Reconcile_Operation_Readiness_V1::fleet_observation('example','production')['targets'][0]['site_uuid']===$remote['site_uuid'],'explicit fleet scope preserved');

if(true){
class MAD4B_Original_Native_Operation_Providers_V1 {
 static $rows=[];
 static function profile($op){
  foreach(self::$rows as $r)if(($r['operation']??null)===$op)return $r;
  return null;
 }
 static function discover(){
  return ['contract'=>'mad4b.original-native-operation-providers.v1','state'=>'DISCOVERY_ONLY',
   'provider_count'=>count(self::$rows),'operations'=>self::$rows,
   'authority_issued'=>false,'execution_performed'=>false];
 }
}
}
$registry=MAD4B_Original_Native_Operation_Providers_V1::class;
$example=['operation'=>'example.resource.write','provider'=>'example.provider','authority_family'=>'original_305',
 'target_scope'=>'wordpress','command_format'=>'wpcli.argv.json.v1','evidence_contract'=>'example.evidence.v1',
 'registration_verified'=>true];
$registry::$rows=[$example,array_replace($example,['operation'=>'host.source.release','target_scope'=>'host']),
 array_replace($example,['operation'=>'company.remote.wpcli.full','evidence_contract'=>'original_305_claim']),
 array_replace($example,['operation'=>'unsupported.resource.write'])];
$readiness=MAD4B_Company_Reconcile_Operation_Readiness_V1::inspect('example','production',$remote['site_uuid']);
ck($readiness['operation_count']===6&&$readiness['operations'][5]['operation']==='example.resource.write',
 'dynamic original provider enters same exact preflight');
ck($readiness['operations'][5]['can_submit_governed_exact_job']===true&&!$readiness['execution_authorized_by_this_report'],
 'discovered operation uses original readiness without dispatch');
foreach([['registration_verified'=>false],['target_scope'=>'host'],['command_format'=>'maintenance.shell.text.v1'],
 ['authority_family'=>'certified_operation'],['evidence_contract'=>'original_305_claim']] as $change){
 $registry::$rows=[array_replace($example,$change)];
 ck(count(MAD4B_Company_Reconcile_Operation_Readiness_V1::operation_catalog())===5,
 'invalid extra provider excluded '.array_key_first($change));
}
$registry::$rows=[$example,$example,$example];
ck(count(MAD4B_Company_Reconcile_Operation_Readiness_V1::operation_catalog())===5,'duplicate cannot resurrect ambiguous operation');
$registry::$rows=[];
ck(count(MAD4B_Company_Reconcile_Operation_Readiness_V1::operation_catalog())===5,'baseline survives empty discovery');

$catalogInventory=array_replace($native,['registered_abilities'=>['media/set-featured','seo/update-meta'],
 'unobserved_abilities'=>[],'write_catalog_observed'=>true,'mounted_write_providers'=>['seo/update-meta'=>'seo-adapter'],
 'registered_not_mounted'=>['media/set-featured']]);
$r=$c::native_operation_routes($catalogInventory);
ck($r['write_catalog_observed']&&$r['mounted_count']===1&&$r['registered_not_mounted_count']===1,'exact catalog partition');
ck($r['candidate_count']===2&&!$r['authorizing'],'catalog observation does not alter route policy');
ck($r['operations'][0]['write_catalog_state']==='REGISTERED_NOT_MOUNTED'&&$r['operations'][1]['mounted_provider']==='seo-adapter','catalog state per ability');
foreach([['registered_not_mounted'=>[]],['registered_not_mounted'=>['seo/update-meta']],['mounted_write_providers'=>['foreign/ability'=>'core']],['mounted_write_providers'=>['seo/update-meta'=>true]],['unobserved_abilities'=>['seo/update-meta']]] as $bad){
 $r=$c::native_operation_routes(array_replace($catalogInventory,$bad));
 ck(!$r['write_catalog_observed']&&$r['mounted_count']===0&&$r['registered_not_mounted_count']===0,'malformed optional evidence remains unknown');
}
ck(!$c::native_operation_routes($inventory)['write_catalog_observed'],'legacy inventory remains unknown');
$GLOBALS['authority_fixture_options'][$store]=['example:production'=>['external_native_principal_observation'=>array_replace($ext,['inventory'=>$catalogInventory])]];
$r=$c::authority_mode_assessment('example','production',$remote);
ck($r['native_operation_routes']['mounted_count']===1&&!$r['authorizing'],'exact remote catalog observation preserved');

$readiness=MAD4B_Company_Reconcile_Operation_Readiness_V1::inspect('example','production',$remote['site_uuid']);
$review=$readiness['release_reconciliation']['native_catalog_review'];
ck($review['groups']['CATALOG_MOUNT_OBSERVED']===['seo/update-meta'],'mounted catalog evidence reaches original reconciliation');
ck($review['groups']['REVIEW_ORIGINAL_CATALOG_ELIGIBILITY']===['media/set-featured'],'unmounted is eligibility review not automatic repair');
ck($review['read_only']&&!$review['authorizing'],'catalog review remains advisory');
$rc=MAD4B_Company_Reconcile_Operation_Readiness_V1::class;
ck($rc::native_catalog_review([])['state']==='TARGET_OBSERVATION_REQUIRED','missing evidence requests observation');
$legacy=$rc::native_catalog_review($c::native_operation_routes($native));
ck($legacy['groups']['REFRESH_TARGET_CATALOG_OBSERVATION']===['media/set-featured'],'legacy catalog requests observation');
ck($legacy['groups']['REVIEW_ORIGINAL_REGISTRATION']===['mad4b/content-job-create','seo/update-meta'],'missing and conflicting registration separated');
$inactive=$rc::native_catalog_review($c::native_operation_routes(array_replace($catalogInventory,['principal_mode'=>'independent_nhi'])));
ck($inactive['groups']['REVIEW_TARGET_PRINCIPAL_MODE']===['media/set-featured','seo/update-meta'],'inactive mode review remains separate');
$fleet=$rc::fleet_observation('example','production');
ck($fleet['targets'][0]['assessment']['native_catalog_review']===$review,'original fleet assessment retains exact catalog review');

foreach([
 [['provider_loaded'=>false,'registered_abilities'=>[],'unobserved_abilities'=>[]],'TARGET_PROVIDER_NOT_LOADED','REVIEW_ORIGINAL_PROVIDER_LOADING'],
 [['registry_available'=>false],'TARGET_ABILITY_REGISTRY_UNAVAILABLE','REVIEW_TARGET_REGISTRY_AVAILABILITY'],
 [['provider_loaded'=>null],'TARGET_PROVIDER_OBSERVATION_INCOMPLETE','REFRESH_TARGET_PROVIDER_OBSERVATION'],
 [['registered_abilities'=>[],'unobserved_abilities'=>[]],'TARGET_NATIVE_ABILITY_INVENTORY_EMPTY','REVIEW_ORIGINAL_ABILITY_DECLARATION']
] as [$change,$state,$dependency]){
 $routes=$c::native_operation_routes(array_replace($catalogInventory,$change));
 ck($routes['state']===$state&&$routes['candidate_count']===0&&!$routes['authorizing'],'distinct provider dependency '.$state);
 ck($rc::native_catalog_review($routes)['state']===$dependency,'distinct reconciliation dependency '.$dependency);
}
