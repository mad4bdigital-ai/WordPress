<?php
/** Execute the embedded publication code against an isolated WordPress fixture. */
$code=stream_get_contents(STDIN);
if(!$code)throw new RuntimeException('Publisher source required on stdin');
function home_url($path){return 'https://tours.dev.mad4b.com'.$path;}
function untrailingslashit($s){return rtrim($s,'/');}
function wp_is_uuid($s){return (bool)preg_match('/^[a-f0-9]{8}(-[a-f0-9]{4}){3}-[a-f0-9]{12}$/D',$s);}
function wp_json_encode($v){return json_encode($v);}
function get_option($key,$default=[]){return $GLOBALS['fixture_options'][$key]??$default;}
function update_option($key,$value,$autoload){$GLOBALS['fixture_options'][$key]=$value;return true;}
class WP_CLI{static function error($message){throw new RuntimeException($message);}}
class MAD4B_Company_Environment_Registry_V2{
 static function target($company,$environment){return $GLOBALS['fixture_targets'][$company.':'.$environment]??null;}
}
function ck($ok,$label){if(!$ok)throw new RuntimeException($label);echo "PASS $label\n";}
function record($company,$environment,$uuid,$hash){
 return ['contract'=>'mad4b.company-plugin-target-readback.v1','company'=>$company,'environment'=>$environment,
 'site_uuid'=>$uuid,'canonical_origin'=>'https://'.$company.'-'.$environment.'.test','plan_hash'=>str_repeat($hash,64),
 'target_identity_verified'=>true,'coolify_runtime_verified'=>true,'production_mutated'=>false,'original_305_issued'=>false,
 'plugins'=>[['slug'=>'mad4b-fixture','installed'=>true,'active'=>true,'state'=>'ACTIVE']],
 'install_missing_count'=>0,'activation_needed_count'=>0];
}
$store='mad4b_company_plugin_target_inventory_readback_v1';
$plans='mad4b_company_plugin_sync_plan_v1';
$a=record('first-company','production','11111111-1111-4111-8111-111111111111','a');
$b=record('second-company','staging','22222222-2222-4222-8222-222222222222','b');
foreach([$a,$b] as $row){
 $key=$row['company'].':'.$row['environment'];
 $GLOBALS['fixture_targets'][$key]=['company_id'=>$row['company'],'environment'=>$row['environment'],'site_uuid'=>$row['site_uuid'],'canonical_origin'=>$row['canonical_origin']];
 $GLOBALS['fixture_options'][$plans][$key]=array_replace($row,['contract'=>'mad4b.company-plugin-sync-plan.v1','portable_plugins'=>[['slug'=>'mad4b-fixture']]]);
}
$run=function($record)use($code){
 putenv('MAD4B_PLUGIN_TARGET_READBACK='.json_encode($record));
 ob_start();
 try{eval($code);return json_decode(ob_get_clean(),true);}
 catch(Throwable $e){ob_end_clean();throw $e;}
};
foreach([$a,$b] as $row){
 $reply=$run($row);
 ck($reply['state']==='SCOPED_TARGET_READBACK_PUBLISHED'&&$reply['company']===$row['company']&&$reply['environment']===$row['environment'],'exact publication '.$row['company'].':'.$row['environment']);
}
$before=$GLOBALS['fixture_options'][$store];
ck(count($before)===2&&$before['first-company:production']['site_uuid']===$a['site_uuid']&&$before['second-company:staging']['site_uuid']===$b['site_uuid'],'separate scoped records');
foreach([['site_uuid'=>$a['site_uuid']],['canonical_origin'=>$a['canonical_origin']],['plan_hash'=>$a['plan_hash']],['environment'=>'production'],['company'=>'unknown-company']] as $change){
 try{$run(array_replace($b,$change));throw new LogicException('mismatch accepted');}
 catch(RuntimeException $e){ck($e->getMessage()==='EXACT_READBACK_OR_PLAN_MISMATCH'&&$GLOBALS['fixture_options'][$store]===$before,'reject mismatch '.array_key_first($change));}
}
unset($GLOBALS['fixture_targets']['second-company:staging']);
try{$run($b);throw new LogicException('missing registry accepted');}
catch(RuntimeException $e){ck($e->getMessage()==='EXACT_READBACK_OR_PLAN_MISMATCH'&&$GLOBALS['fixture_options'][$store]===$before,'missing registry rejected');}
$obs=['contract'=>'mad4b.native-principal-runtime-observation.v1','company'=>$a['company'],'environment'=>$a['environment'],
 'site_uuid'=>$a['site_uuid'],'canonical_origin'=>$a['canonical_origin'],'transport'=>'pinned_ssh_wpcli','observed_epoch'=>time(),
 'read_only'=>true,'authorizing'=>false,'inventory'=>['contract'=>'mad4b.native-wordpress-principal-inventory.v1','scope'=>'local_wordpress_only',
 'registered_abilities'=>['seo/update-meta'],'unobserved_abilities'=>[],'execution_ready'=>false,'authorization_conferred'=>false]];
$batch=['contract'=>'mad4b.external-native-principal-observations.v1','observations'=>[$obs]];
$reply=$run($batch);
ck($reply['accepted']===1&&!$reply['authorizing'],'external observation published');
ck($GLOBALS['fixture_options'][$store]['first-company:production']['plugins']===$before['first-company:production']['plugins'],'preserve plugin evidence');
ck($run($batch)['accepted']===0,'idempotent external publication');
$run($a);
ck($GLOBALS['fixture_options'][$store]['first-company:production']['external_native_principal_observation']===$obs,'local publication preserves external observation');
$before=$GLOBALS['fixture_options'][$store];
foreach([['site_uuid'=>$b['site_uuid']],['observed_epoch'=>time()-3601],['authorizing'=>true]] as $change){
 try{$run(array_replace($batch,['observations'=>[array_replace($obs,$change)]]));throw new LogicException('mismatch accepted');}
 catch(RuntimeException $e){ck($e->getMessage()==='EXTERNAL_OBSERVATION_IDENTITY_OR_CONTRACT_MISMATCH'&&$GLOBALS['fixture_options'][$store]===$before,'reject external '.array_key_first($change));}
}

$GLOBALS['fixture_targets']['second-company:staging']=['company_id'=>$b['company'],'environment'=>$b['environment'],'site_uuid'=>$b['site_uuid'],'canonical_origin'=>$b['canonical_origin']];
$inventory=['contract'=>'mad4b.managed-solution-runtime-inventory.v1','state'=>'local_runtime_observed','catalog_sha256'=>str_repeat('c',64),
 'solutions'=>[['solution_id'=>'jetengine.block-identity','revision'=>1,'provider'=>'jet-engine','provider_active_bound'=>true,'installed_version'=>'3.9.0','main_file_sha256'=>str_repeat('d',64),
 'files'=>['includes/manager.php'=>str_repeat('e',64)],'native_hook_registered'=>null,'runtime_acceptance_verified'=>false]],
 'read_only'=>true,'authorizing'=>false,'runtime_acceptance_verified'=>false,'mutation_performed'=>false];
$observed=$b+['managed_solution_inventory'=>$inventory,'managed_solution_observed_epoch'=>time()];
$run($observed);
$stored=$GLOBALS['fixture_options'][$store]['second-company:staging'];
ck($stored['managed_solution_inventory']===$inventory&&$stored['managed_solution_observed_epoch']===$observed['managed_solution_observed_epoch'],'exact solution inventory preserved');
$before=$GLOBALS['fixture_options'][$store];
foreach([['managed_solution_observed_epoch'=>time()-3601],['managed_solution_inventory'=>array_replace($inventory,['authorizing'=>true])],['managed_solution_inventory'=>array_replace($inventory,['runtime_acceptance_verified'=>true])]] as $bad){
 try{$run(array_replace($observed,$bad));throw new LogicException('invalid solution inventory accepted');}
 catch(RuntimeException $e){ck($e->getMessage()==='MANAGED_SOLUTION_OBSERVATION_INVALID'&&$GLOBALS['fixture_options'][$store]===$before,'invalid solution observation rejected');}
}
$run($b);
ck($GLOBALS['fixture_options'][$store]['second-company:staging']['managed_solution_inventory']===null,'old runtime clears stale solution observation');

/* Reuse the production reducer, not a second test-only policy. */
define('ABSPATH',__DIR__);
function add_action(...$args){}
require dirname(__DIR__,3).'/wp-content/plugins/mad4b-company-portfolio-manager/includes/class-mad4b-company-reconcile-operation-readiness.php';
$digest=str_repeat('d',64);
$GLOBALS['fixture_targets']['second-company:staging']['identity_evidence']=['profile_digest'=>$digest];
$compat=['contract'=>'mad4b.provider-compatibility-certification.v1','read_only'=>true,'authorizing'=>false,
 'catalog_digest'=>str_repeat('e',64),'provider_count'=>1,
 'providers'=>['fixture'=>['provider_id'=>'fixture','available'=>true,'compatibility_state'=>'compatible_unattested','exact_runtime_certified'=>false]],
 'observation_scope'=>['contract'=>'mad4b.provider-observation-scope.v1','state'=>'EXACT_PROFILE_OBSERVED',
 'environment'=>$b['environment'],'site_uuid'=>$b['site_uuid'],'canonical_origin'=>$b['canonical_origin'],
 'profile_digest'=>$digest,'read_only'=>true,'authorizing'=>false,'mutation_performed'=>false]];
$record=$b+['provider_compatibility_inventory'=>$compat,'provider_compatibility_observed_epoch'=>time()];
$run($record);
ck($GLOBALS['fixture_options'][$store]['second-company:staging']['provider_compatibility_inventory']===$compat,'provider observation stored under exact original scope');
foreach([['provider_compatibility_observed_epoch'=>time()-3601],
 ['provider_compatibility_inventory'=>array_replace($compat,['authorizing'=>true])],
 ['provider_compatibility_inventory'=>array_replace($compat,['observation_scope'=>array_replace($compat['observation_scope'],['profile_digest'=>str_repeat('f',64)])])]] as $bad){
 $run(array_replace($record,$bad));
 ck($GLOBALS['fixture_options'][$store]['second-company:staging']['provider_compatibility_inventory']===null,'invalid provider observation deferred without blocking original inventory');
}
$run($record);$run($b);
ck($GLOBALS['fixture_options'][$store]['second-company:staging']['provider_compatibility_inventory']===null,'old runtime clears stale provider observation');

$externalProvider=['contract'=>'mad4b.external-provider-compatibility-observation.v1','company'=>$b['company'],
 'environment'=>$b['environment'],'site_uuid'=>$b['site_uuid'],'canonical_origin'=>$b['canonical_origin'],
 'transport'=>'pinned_ssh_wpcli','observed_epoch'=>time(),'read_only'=>true,'authorizing'=>false,'inventory'=>$compat];
$providerBatch=['contract'=>'mad4b.external-native-principal-observations.v1','observations'=>[],'provider_observations'=>[$externalProvider]];
$reply=$run($providerBatch);
ck($reply['provider_accepted']===1&&$reply['accepted']===0&&!$reply['authorizing'],'external provider publication independent of native principal');
ck($run($providerBatch)['provider_accepted']===0,'external provider publication idempotent');
$run($b);
ck($GLOBALS['fixture_options'][$store]['second-company:staging']['external_provider_compatibility_observation']===$externalProvider,'local inventory preserves external provider observation');
$before=$GLOBALS['fixture_options'][$store];
foreach([['site_uuid'=>$a['site_uuid']],['observed_epoch'=>time()-3601],['authorizing'=>true]] as $bad){
 try{$run(array_replace($providerBatch,['provider_observations'=>[array_replace($externalProvider,$bad)]]));throw new LogicException('mismatch accepted');}
 catch(RuntimeException $e){ck($e->getMessage()==='EXTERNAL_PROVIDER_OBSERVATION_IDENTITY_MISMATCH'&&$GLOBALS['fixture_options'][$store]===$before,'reject external provider '.array_key_first($bad));}
}
