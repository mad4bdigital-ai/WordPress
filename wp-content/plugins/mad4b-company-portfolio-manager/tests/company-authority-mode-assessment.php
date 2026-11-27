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
