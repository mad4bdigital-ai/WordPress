<?php
/** Original grant apply owner, exercised in a local-only web SAPI with in-memory WordPress doubles. */
if(!in_array(PHP_SAPI,['cli','cli-server'],true))exit(1);
define('ABSPATH',__DIR__.'/');
class WP_Error {
 private $code;
 function __construct($code,$message='',$data=[]){$this->code=$code;}
 function get_error_code(){return $this->code;}
}
function is_wp_error($v){return $v instanceof WP_Error;}
function add_action($h,$c,$p=10){}
function current_user_can($cap){return $cap==='manage_options'&&$GLOBALS['current_admin'];}
function get_current_user_id(){return 17;}
function user_can($id,$cap){return $id===23&&$cap==='manage_options'&&$GLOBALS['approver_admin'];}
function wp_verify_nonce($nonce,$action){return $nonce==='fixture-only'&&$action==='wp_rest'?1:false;}
function wp_json_encode($v,$flags=0){return json_encode($v,$flags);}
function sanitize_key($v){return preg_replace('/[^a-z0-9_-]/','',strtolower($v));}
function wp_has_ability($a){return $a==='mad4b/ollama-inference';}
function wp_get_ability($a){return new class {function get_input_schema(){return ['type'=>'object'];}};}
function add_option($k,$v,$d='',$a=null){
 if(isset($GLOBALS['options'][$k]))return false;$GLOBALS['options'][$k]=$v;return true;
}
function delete_option($k){unset($GLOBALS['options'][$k]);return true;}
class MAD4B_SCP_Environment {static function effective(){return 'staging';}}
class MAD4B_SCP_Site_Profile {
 static function configured(){return true;}
 static function origin_enrolled(){return true;}
 static function site_urls_match_enrollment(){return true;}
 static function managed_runtime_enabled(){return true;}
 static function site_uuid(){return '11111111-1111-4111-8111-111111111111';}
 static function revision(){return 9;}
 static function profile_digest(){return str_repeat('a',64);}
 static function agent_slug(){return 'fixture-agent';}
 // Intentionally no per-user enrollment function: WordPress owns actor capability.
}
class MAD4B_SCP_Servers {static function provider_for_ability($s,$a){return 'core';}}
class MAD4B_SCP_Audit {
 static function storage_status(){return ['ready'=>true];}
 static function record($e,$d,$s){$GLOBALS['audit'][]=$e;return ['recorded'=>true];}
}
class MAD4B_SCP_Agent_Registry {
 static function get_agent_by_public_id($id){return ['id'=>21,'public_id'=>$id,'status'=>'enabled','slug'=>'fixture-agent','revision'=>7];}
 static function subjects_for_agent($id){return [['id'=>30,'status'=>'enabled','subject_fingerprint'=>str_repeat('d',64)]];}
 static function grants_for_agent($id,$server){return $GLOBALS['grants'];}
 static function exact_grant($id,$s,$a,$p){return $GLOBALS['grants'][0]??new WP_Error('mad4b_nhi_grant_missing');}
 static function grant_ability($id,$s,$a,$p,$input,$effect,$env){
  $GLOBALS['wpdb']->insert_id=41;
  $GLOBALS['grants'][]=['id'=>41,'ability_name'=>$a,'provider'=>$p,'effect'=>$effect,'environment'=>$env];
  return ['id'=>41];
 }
 static function revoke_allow_grant_by_id($id,$grant,$s){$GLOBALS['grants']=[];return true;}
}
class MAD4B_SCP_Approval_Tickets {
 static function get($id){return $GLOBALS['ticket'];}
 static function validate_exact($id,$agent,$server,$ability,$provider,$sha,$input,$operation){
  if($GLOBALS['ticket_mismatch']||$id!=='fixture-ticket'||$sha!==$GLOBALS['plan_sha']
   ||$input['plan_sha256']!==$sha||$agent['id']!==21||$server!=='mad4b-read'
   ||$ability!=='mad4b/ollama-inference'||$provider!=='core'||$operation!=='mutation')
    return new WP_Error('fixture_ticket_mismatch');
  return ['verified'=>true];
 }
 static function claim_exact(...$args){$GLOBALS['claims']++;return self::validate_exact(...$args);}
 static function finalize_claim($id,$state,$error=''){$GLOBALS['finalized'][]=$state;return ['status'=>$state];}
}
function grant_check($ok,$message){if(!$ok)throw new RuntimeException($message);}
require dirname(__DIR__).'/wp-content/plugins/mad4b-site-control-plane/includes/class-mad4b-scp-agent-grant-lifecycle.php';
function reset_grant_fixture(){
 $GLOBALS['current_admin']=true;$GLOBALS['approver_admin']=true;
 $GLOBALS['ticket']=['status'=>'approved','approved_by'=>23];
 $GLOBALS['ticket_mismatch']=false;$GLOBALS['grants']=[];$GLOBALS['claims']=0;$GLOBALS['audit']=[];
 $GLOBALS['options']=[];$GLOBALS['finalized']=[];$GLOBALS['wpdb']=(object)['insert_id'=>0,'last_error'=>''];
 $_SERVER['HTTP_X_WP_NONCE']='fixture-only';
 $input=['agent_public_id'=>'11111111-1111-4111-8111-111111111111','scope'=>'staging','reason'=>'Isolated exact capability regression'];
 $plan=MAD4B_SCP_Agent_Grant_Lifecycle::plan($input);
 grant_check(is_array($plan)&&isset($plan['plan_sha256']),'original browser owner and plan');
 $GLOBALS['plan_sha']=$plan['plan_sha256'];
 return $input+['plan_sha256'=>$plan['plan_sha256'],'ticket_id'=>'fixture-ticket',
  'confirmation'=>MAD4B_SCP_Agent_Grant_Lifecycle::APPLY_CONFIRM];
}
function web_grant_cases(){
 $c=MAD4B_SCP_Agent_Grant_Lifecycle::class;
 foreach(['revoked_approver','wrong_approver','pending_ticket','unbound_ticket','caller_not_admin'] as $case){
  $input=reset_grant_fixture();
  if($case==='revoked_approver')$GLOBALS['approver_admin']=false;
  if($case==='wrong_approver')$GLOBALS['ticket']['approved_by']=24;
  if($case==='pending_ticket')$GLOBALS['ticket']['status']='pending';
  if($case==='unbound_ticket')$GLOBALS['ticket_mismatch']=true;
  if($case==='caller_not_admin')$GLOBALS['current_admin']=false;
  $result=$c::apply($input);
  $expected=$case==='unbound_ticket'?'fixture_ticket_mismatch':($case==='caller_not_admin'?'mad4b_agent_grant_owner_required':'mad4b_agent_grant_owner_ticket_required');
  grant_check(is_wp_error($result)&&$result->get_error_code()===$expected,'deny '.$case);
  grant_check(!$GLOBALS['claims']&&!$GLOBALS['grants']&&!$GLOBALS['audit']&&!$GLOBALS['options'],'no side effects '.$case);
 }
 $input=reset_grant_fixture();$result=$c::apply($input);
 grant_check(is_array($result)&&$result['verified']===true&&$result['grant_id']===41&&$result['mutation_performed']===true,'capable linked approver applies exact fixture grant');
 grant_check(count($GLOBALS['grants'])===1&&$GLOBALS['claims']===1&&$GLOBALS['finalized']===['used']&&!$GLOBALS['options'],'exact ticket and grant readback');
 return 6;
}
if(PHP_SAPI==='cli-server'){
 header('Content-Type: application/json');
 try{echo json_encode(['probe'=>$_GET['probe']??'','cases'=>web_grant_cases(),'pass'=>true]);}
 catch(Throwable $e){http_response_code(500);echo json_encode(['error'=>$e->getMessage()]);}
 return;
}
$result=MAD4B_SCP_Agent_Grant_Lifecycle::apply([]);
grant_check(is_wp_error($result)&&$result->get_error_code()==='mad4b_agent_grant_owner_required','CLI cannot acquire browser grant authority');
$socket=stream_socket_server('tcp://127.0.0.1:0',$errno,$errstr);
grant_check(is_resource($socket),'loopback fixture port available');
$address=stream_socket_get_name($socket,false);fclose($socket);
$log=tempnam(sys_get_temp_dir(),'mad4b-grant-fixture-');
grant_check(is_string($log),'fixture log available');
$proc=proc_open([PHP_BINARY,'-S',$address,__FILE__],[0=>['pipe','r'],1=>['file',$log,'a'],2=>['file',$log,'a']],$pipes,__DIR__);
try{
 grant_check(is_resource($proc),'local fixture web SAPI started');fclose($pipes[0]);
 $probe=bin2hex(random_bytes(16));$response=false;
 $context=stream_context_create(['http'=>['timeout'=>1,'ignore_errors'=>true]]);
 for($i=0;$i<30;$i++){
  $response=@file_get_contents('http://'.$address.'/?probe='.$probe,false,$context);
  if($response!==false)break;
  if(!proc_get_status($proc)['running'])break;
  usleep(100000);
 }
 $decoded=is_string($response)?json_decode($response,true):null;
 grant_check(is_array($decoded)&&($decoded['probe']??'')===$probe&&($decoded['pass']??false)===true
  &&($decoded['cases']??0)===6,'isolated web apply assertions: '.(is_string($response)?$response:'no response'));
 echo "PASS: AGENT_GRANT_APPLY_CAPABILITY_HERMETIC CLI denied, six isolated browser cases\n";
}finally{
 if(is_resource($proc)){proc_terminate($proc);proc_close($proc);}
 @unlink($log);
}
