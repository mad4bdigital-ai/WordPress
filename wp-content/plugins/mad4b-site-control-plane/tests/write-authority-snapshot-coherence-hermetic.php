<?php
define('ABSPATH',__DIR__);
define('ARRAY_A','ARRAY_A');
function get_option($k,$default=false){
 if($k===MAD4B_SCP_Staging_Write_Authority::OPTION){++$GLOBALS['reads'];return $GLOBALS['stored'];}
 return $default;
}
function sanitize_key($v){return strtolower(preg_replace('/[^a-z0-9_-]/i','',(string)$v));}
function absint($v){return abs((int)$v);}
function wp_json_encode($v,$flags=0){return json_encode($v,$flags);}
function is_wp_error($v){return false;}
class MAD4B_SCP_Site_Profile {
 static function current_environment(){return $GLOBALS['env'];}
 static function current_origin(){return 'https://fixture.test';}
 static function current_host(){return 'fixture.test';}
 static function status(){return ['configured'=>true];}
 static function origin_enrolled(){return true;}
 static function site_urls_match_enrollment(){return true;}
 static function write_enabled(){return true;}
 static function site_uuid(){return 'fixture-site';}
 static function revision(){return 1;}
 static function profile_digest(){return str_repeat('f',64);}
 static function agent_slug(){return 'chatgpt-governed-write';}
 static function oauth_user_ids(){return [7];}
}
class MAD4B_SCP_Local_OAuth_Server{static function issuer(){return 'https://fixture.test';}}
class MAD4B_SCP_Policy{static function can_connect_user($id){return $id===7;}}
class MAD4B_SCP_Schema{static function tables(){return ['agents'=>'fixture_agents'];}}
class FixtureDB{function prepare($q,...$args){return $q;}function get_row($q,$mode){return ['id'=>1,'public_id'=>'agent'];}}
$GLOBALS['wpdb']=new FixtureDB();
class MAD4B_SCP_Servers{
 static function write_tools(){return ['fixture/write'];}
 static function live_write_provider_snapshot(){
  if($GLOBALS['case']==='revoked_during_scan')$GLOBALS['stored']['ready']=false;
  if($GLOBALS['case']==='binding_changed_during_scan')$GLOBALS['stored']['build_fingerprint']=str_repeat('d',64);
  if($GLOBALS['case']==='binding_restored_during_scan')$GLOBALS['stored']['build_fingerprint']=str_repeat('b',64);
  return $GLOBALS['case']==='unmounted' ? [] : ['fixture/write'=>'core'];
 }
}
class MAD4B_SCP_Agent_Registry{
 static function grants_for_agent($id,$server){
  ++$GLOBALS['scans'];
  if($GLOBALS['case']==='missing_grant')return [];
  $row=['id'=>1,'ability_name'=>'fixture/write','provider'=>'core','environment'=>$GLOBALS['env'],'effect'=>'allow'];
  if($GLOBALS['case']==='deny')return [$row,array_replace($row,['id'=>2,'effect'=>'deny'])];
  if($GLOBALS['case']==='broad')return [$row,array_replace($row,['id'=>2,'environment'=>'all'])];
  return [$row];
 }
 static function subject_binding($kind,$fingerprint){return ['agent_id'=>1,'status'=>'enabled'];}
 static function counts(){return ['wildcard_grants'=>0];}
}
require dirname(__DIR__).'/includes/class-mad4b-scp-truth-projection.php';
require dirname(__DIR__).'/includes/class-mad4b-scp-staging-write-authority.php';
function check($v,$m){if(!$v)throw new RuntimeException($m);}
$c=MAD4B_SCP_Staging_Write_Authority::class;
$identity=new ReflectionProperty($c,'candidate_identity');
if(PHP_VERSION_ID<80100)$identity->setAccessible(true);
$sha=str_repeat('a',40);
$exact=['source_commit_sha'=>$sha,'build_fingerprint'=>str_repeat('b',64),'package_manifest_digest'=>str_repeat('c',64),'artifact_identity'=>'mad4b-site-control-plane-fixture-'.$sha];
$identity->setValue(null,['available'=>true]+$exact);
foreach(['production','staging','development','local'] as $env){
 $GLOBALS['env']=$env;
 foreach(['ready','revoked_during_scan','binding_changed_during_scan','binding_restored_during_scan','missing_grant','deny','broad'] as $case){
  $GLOBALS['case']=$case;$GLOBALS['reads']=$GLOBALS['scans']=0;
  $GLOBALS['stored']=['contract'=>$c::CONTRACT,'ready'=>true]+$exact;
  if($case==='binding_restored_during_scan')$GLOBALS['stored']['build_fingerprint']=str_repeat('d',64);
  $result=$c::current_execution_readiness('fixture/write',[],'core');
  check($result['ready']===($case==='ready'),'Readiness: '.$env.'/'.$case);
  check($GLOBALS['reads']===2&&$GLOBALS['scans']===1,'Exactly two authority observations surrounding one bulk scan');
  check($result['mutation_performed']===false,'Observation only');
 }
}
echo "Coherent authority snapshot: PASS (28 cases)\n";

// Live discovery does not depend on an approved historical checkpoint.
foreach (['production','staging','development','local'] as $env) {
 $GLOBALS['env']=$env;
 $GLOBALS['case']='ready';
 $GLOBALS['stored']=['contract'=>$c::CONTRACT,'ready'=>true]+$exact;
 $fingerprint=hash('sha256',wp_json_encode([['ability'=>'fixture/write','provider'=>'core']],JSON_UNESCAPED_SLASHES|JSON_UNESCAPED_UNICODE));
 foreach (['historical_inventory_unbound','match','drift','incomplete_live_inventory'] as $state) {
  $GLOBALS['case']=$state==='incomplete_live_inventory'?'unmounted':'ready';
  unset($GLOBALS['stored']['write_inventory_fingerprint']);
  if($state==='match')$GLOBALS['stored']['write_inventory_fingerprint']=$fingerprint;
  if($state==='drift')$GLOBALS['stored']['write_inventory_fingerprint']=str_repeat('d',64);
  $before=$GLOBALS['stored'];
  $plan=$c::reconciliation_plan();
  check($plan['write_inventory_comparison']===$state,'Inventory comparison '.$env.'/'.$state);
  check($plan['live_write_inventory_complete']===($state!=='incomplete_live_inventory'),'Live completeness');
  check($plan['live_write_inventory_fingerprint']===($state==='incomplete_live_inventory'?'':$fingerprint),'Live fingerprint');
  check($plan['write_inventory_fingerprint']===($before['write_inventory_fingerprint']??''),'Historical fingerprint not replaced');
  check($GLOBALS['stored']===$before&&$plan['mutation_performed']===false,'Read-only comparison');
 }
}
echo "Live vs historical write inventory: PASS (16 cases)\n";
