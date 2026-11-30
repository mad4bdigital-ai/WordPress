<?php
define('ABSPATH',__DIR__.'/');
$dir=sys_get_temp_dir().'/mad4b-dep-fixture-'.getmypid();
mkdir($dir.'/config',0700,true);define('MAD4B_SCP_DIR',$dir.'/');
register_shutdown_function(function()use($dir){unlink($dir.'/config/provider-capability-contracts.json');rmdir($dir.'/config');rmdir($dir);});
file_put_contents($dir.'/config/provider-capability-contracts.json',json_encode(['contract'=>'mad4b.provider-capability-contracts.v1','providers'=>['native_provider'=>['artifact_plugin_files'=>['missing-provider/bootstrap.php']]]]));
function wp_normalize_path($v){return $v;}
function sanitize_text_field($v){return trim($v);}
function sanitize_key($v){return preg_replace('/[^a-z0-9_-]/','',strtolower($v));}
function get_plugins(){return $GLOBALS['plugins'];}
function is_plugin_active($f){return true;}
function wp_has_ability($a){return $a==='native/registered';}
class MAD4B_SCP_Provider_Compatibility_Certification {
 static $calls=0;
 static function runtime_candidate_graph(){self::$calls++;return ['contract'=>'mad4b.provider-runtime-candidate-graph.v1','authorizing'=>false,'candidates'=>[
 ['adapter_id'=>'native','provider_key'=>'native_provider','ability'=>'native/registered','authorizing'=>false],
 ['adapter_id'=>'native','provider_key'=>'native_provider','ability'=>'native/unregistered','authorizing'=>false],
 ['adapter_id'=>'other','provider_key'=>'other','ability'=>'native/foreign','authorizing'=>false],
 ['adapter_id'=>'native','provider_key'=>'native_provider','ability'=>'native/forged','authorizing'=>true]
 ]];}
}
class MAD4B_SCP_Dynamic_Provider_Contract {
 static function observe(){return ['state'=>'OBSERVED_DECLARATIONS','authorizing'=>false,'manifests'=>[
 ['provider_id'=>'dynamic','existing_registry_identity'=>'native_provider','implementation_version'=>'1.2.3','supports'=>['read'],'manifest_presence_authorizes'=>false],
 ['provider_id'=>'other','existing_registry_identity'=>'unrelated','manifest_presence_authorizes'=>false]
 ]];}
}
require dirname(__DIR__).'/includes/class-mad4b-scp-dependency-impact-graph.php';
function ck($ok,$why){if(!$ok)throw new RuntimeException($why);echo "PASS $why\n";}
$GLOBALS['plugins']=['consumer/main.php'=>['RequiresPlugins'=>'missing-provider,leaf'],'leaf/start.php'=>['RequiresPlugins'=>'consumer'],'other/main.php'=>['RequiresPlugins'=>'unrelated']];
$c=MAD4B_SCP_Dependency_Impact_Graph::class;
$input=['plugin'=>'missing-provider/bootstrap.php'];
$legacy=$c::inspect($input);
ck(!isset($legacy['runtime_dependency_observation'])&&MAD4B_SCP_Provider_Compatibility_Certification::$calls===0,'existing impact binding unchanged unless explicitly requested');
$r=$c::inspect($input+['include_runtime_declarations'=>true]);$o=$r['runtime_dependency_observation'];
ck(count($o['plugin_header_dependents'])===2&&$o['plugin_header_dependents'][1]['distance']===2,'absent provider reverse traversal with cycle terminates');
ck($o['provider_ids']===['native_provider'],'exact nonstandard artifact file mapping');
ck(count($o['adapter_declarations'])===2&&$o['adapter_state']==='PARTIAL_OR_REJECTED','foreign and authorizing declarations excluded');
ck($o['adapter_declarations'][0]['registered_now']===true&&$o['adapter_declarations'][1]['registered_now']===false,'registration evidence distinct from declaration');
ck(count($o['provider_manifests'])===1&&$o['provider_manifests'][0]['provider_id']==='dynamic','manifest exact existing registry identity matched');
ck(!$o['complete_dependency_graph']&&!$o['authorizing']&&!$o['execution_authorized'],'observations never authorize');
$GLOBALS['plugins']['consumer/extra.php']=['RequiresPlugins'=>''];
$o=$c::inspect($input+['include_runtime_declarations'=>true])['runtime_dependency_observation'];
ck($o['ambiguous_dependency_slugs']===['consumer']&&count($o['plugin_header_dependents'])===1,'ambiguous provider slug stops transitive expansion');
$o=$c::inspect(['plugin'=>'native_provider/main.php','include_runtime_declarations'=>true])['runtime_dependency_observation'];
ck($o['provider_ids']===[]&&$o['adapter_declarations']===[],'plugin basename not guessed as provider identity');
