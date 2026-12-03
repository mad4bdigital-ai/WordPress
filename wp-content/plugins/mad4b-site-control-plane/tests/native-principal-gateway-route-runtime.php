<?php
define('ABSPATH',__DIR__);
function add_action(...$args){}
class MAD4B_SCP_Servers {
 static $mounted=true;
 static $blocked=[];
 static function blocked_write_tools(){return self::$blocked;}
 static function ability_is_mounted($server,$name){return self::$mounted;}
}
class MAD4B_SCP_Site_Profile {
 static $enrolled=true;
 static function origin_enrolled(){return self::$enrolled;}
}
class MAD4B_SCP_Ability_Contract_Inspector{
 static function site_binding(){return ['site_uuid'=>'11111111-1111-4111-8111-111111111111','origin'=>'https://fixture.test','environment'=>'staging','profile_revision'=>1];}
}
function get_option($key,$default=null){return $GLOBALS['principal_mode']??$default;}
function wp_get_ability($name){return $name==='missing/ability'?null:(object)['name'=>$name];}
require dirname(__DIR__).'/includes/class-mad4b-scp-delegation-mode.php';
require dirname(__DIR__).'/includes/class-mad4b-scp-capability-descriptor-registry.php';
require dirname(__DIR__).'/includes/class-mad4b-scp-unified-capability-gateway.php';
function ck($v,$m){if(!$v)throw new RuntimeException($m);echo "PASS $m\n";}
$gateway=MAD4B_SCP_Unified_Capability_Gateway::class;
$row=['ability_name'=>'seo/update-meta','classification'=>'write','readonly'=>false,'readonly_declared'=>true,'execution_lane'=>'write',
 'execution_eligible'=>true,'execution_boundary_verified'=>true,'breakglass'=>false,'execution_provider'=>'rankmath','execution_blocker'=>'','input_schema_sha256'=>str_repeat('a',64),'classification_sha256'=>str_repeat('b',64)];
$x=$gateway::describe_execution($row);
ck($x['native_principal_route']['state']==='TARGET_NATIVE_PROVIDER_CANDIDATE'&&$x['dispatch_tool']==='mad4b/write-execute','reviewed native route uses canonical dispatcher');
ck($x['native_principal_route']['site_binding']===MAD4B_SCP_Ability_Contract_Inspector::site_binding()&&!$x['native_principal_route']['execution_authorized'],'exact site binding; no grant');
ck($x['expected_input_schema_sha256']===$row['input_schema_sha256']&&$x['expected_classification_sha256']===$row['classification_sha256'],'schema pins unchanged');
$GLOBALS['principal_mode']='independent_nhi';
$x=$gateway::describe_execution($row);
ck($x['native_principal_route']['state']==='TARGET_NATIVE_PROVIDER_NOT_ELIGIBLE'&&$x['native_principal_route']['dispatch_tool']===null,'independent mode not native route');
$GLOBALS['principal_mode']='delegated_user';
MAD4B_SCP_Servers::$mounted=false;
$x=$gateway::describe_execution($row);
ck($x['state']==='blocked'&&$x['native_principal_route']['dispatch_tool']===null,'unmounted dispatcher remains blocked');
MAD4B_SCP_Servers::$mounted=true;
foreach([['ability_name'=>'mad4b/plugin-activate'],['readonly_declared'=>false],['execution_lane'=>'developer'],['readonly'=>true]] as $change)
 ck(!isset($gateway::describe_execution(array_replace($row,$change))['native_principal_route']),'reject unrelated or unverified lane '.array_key_first($change));
MAD4B_SCP_Site_Profile::$enrolled=false;
ck(!isset($gateway::describe_execution($row)['native_principal_route']),'unenrolled site not a candidate');

MAD4B_SCP_Site_Profile::$enrolled=true;
$unmounted=array_replace($row,['execution_lane'=>'none','execution_eligible'=>false,'execution_blocker'=>'original_lane_not_mounted']);
$x=$gateway::describe_execution($unmounted);
ck($x['state']==='blocked'&&$x['native_principal_route']['blocker']==='original_lane_not_mounted'&&$x['native_principal_route']['dispatch_tool']===null,'registered native ability without mounted lane remains visible and blocked');
MAD4B_SCP_Servers::$mounted=false;
MAD4B_SCP_Servers::$blocked=[['ability'=>'seo/update-meta','reason'=>'provider_capability_not_write_eligible']];
$x=$gateway::describe_execution($row);
ck($x['native_principal_route']['blocker']==='provider_capability_not_write_eligible'&&!$x['native_principal_route']['execution_authorized'],'original provider certification denial is preserved');

MAD4B_SCP_Servers::$mounted=true; MAD4B_SCP_Servers::$blocked=[];
foreach ([['execution_boundary_verified'=>false],['execution_provider'=>''],['breakglass'=>true],['execution_eligible'=>false]] as $change) {
 $x=$gateway::describe_execution(array_replace($row,$change));
 ck(($x['native_principal_route']['dispatch_tool']??null)===null,'live contract evidence blocks native candidate '.array_key_first($change));
}
$x=$gateway::describe_execution(array_replace($row,['execution_boundary_verified'=>false]));
ck($x['native_principal_route']['blocker']==='native_live_contract_ineligible','native contract denial has precise blocker');
MAD4B_SCP_Servers::$blocked=[['ability'=>'seo/update-meta','reason'=>'']];
$x=$gateway::describe_execution(array_replace($row,['execution_boundary_verified'=>false]));
ck($x['native_principal_route']['blocker']==='native_live_contract_ineligible','empty provider reason cannot erase blocker');
MAD4B_SCP_Servers::$blocked=[];
$GLOBALS['principal_mode']='independent_nhi';
$x=$gateway::describe_execution($row);
ck($x['native_principal_route']['blocker']==='native_principal_mode_not_active','independent mode has precise blocker');
$GLOBALS['principal_mode']='delegated_user';
$metadata=MAD4B_SCP_Capability_Descriptor_Registry::native_principal_observation('seo/update-meta');
ck($metadata['live_contract_state']==='not_observed'&&!$metadata['authorizing'],'reviewed name alone is not live evidence');
$metadata=MAD4B_SCP_Capability_Descriptor_Registry::native_principal_observation('seo/update-meta',$row);
ck($metadata['live_contract_state']==='observed'&&$metadata['execution_provider']==='rankmath'&&!$metadata['authorizing'],'original inspector evidence reused without authorization');
