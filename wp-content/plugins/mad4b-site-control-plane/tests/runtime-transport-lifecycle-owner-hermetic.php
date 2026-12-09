<?php
/** Hermetic transport owner regression; no actual site, keys, network or DB. */
define('ABSPATH', __DIR__);
function add_action($hook,$callback,$priority=10,$accepted_args=1){return true;}
function is_wp_error($value){return $value instanceof WP_Error;}
class WP_Error{private $code;function __construct($code,$message=''){$this->code=$code;}function get_error_code(){return $this->code;}}
class MAD4B_SCP_Site_Profile{
 static function nonproduction_governed($feature){return $feature==='managed_runtime' && $GLOBALS['managed'] && $GLOBALS['env']!=='production';}
}
class MAD4B_SCP_Local_OAuth_Server{
 static function converge_store_for_lifecycle(){
  ++$GLOBALS['oauth'];
  return $GLOBALS['fault']==='oauth'?new WP_Error('oauth_failed'):['ready'=>true,'changed'=>$GLOBALS['change']];
 }
}
class MAD4B_SCP_MCP_Runtime_Recovery{
 static function run($lease){
  ++$GLOBALS['mcp'];
  if($lease!=='fixture-lease')throw new RuntimeException('Wrong lease');
  if($GLOBALS['fault']==='mcp')return new WP_Error('mcp_failed');
  $store=MAD4B_SCP_Local_OAuth_Server::converge_store_for_lifecycle();
  if(is_wp_error($store))return $store;
  return ['local_oauth_store'=>$store,'state'=>'armed_for_next_request'];
 }
}
require dirname(__DIR__).'/includes/class-mad4b-scp-runtime-convergence.php';
function verify_transport($v,$m){if(!$v)throw new RuntimeException($m);}
$m=new ReflectionMethod(MAD4B_SCP_Runtime_Convergence::class,'converge_transport_phases');
if(PHP_VERSION_ID<80100)$m->setAccessible(true);
$n=0;
foreach(['production','staging','development','local'] as $env){
 foreach([false,true] as $managed){
  foreach(['noop','changed','oauth_error','mcp_error','denied'] as $case){
   $GLOBALS['env']=$env;$GLOBALS['managed']=$managed;
   $GLOBALS['oauth']=$GLOBALS['mcp']=0;
   $GLOBALS['change']=$case==='changed';
   $GLOBALS['fault']=$case==='oauth_error'?'oauth':($case==='mcp_error'?'mcp':'');
   $expect_mcp=$managed&&$env!=='production';
   $result=$m->invoke(null,'fixture-lease',$case==='denied'?[]:null);
   if($case==='denied'){
    verify_transport(is_wp_error($result)&&$GLOBALS['oauth']===0&&$GLOBALS['mcp']===0,'Denied worker cannot start either owner');
   }elseif($case==='mcp_error'&&$expect_mcp){
    verify_transport(is_wp_error($result)&&$result->get_error_code()==='mcp_failed'&&$GLOBALS['oauth']===0&&$GLOBALS['mcp']===1,'MCP failure is not silently retried via OAuth');
   }else{
    verify_transport($GLOBALS['oauth']===1&&$GLOBALS['mcp']===($expect_mcp?1:0),'Exactly one OAuth owner: '.$env.'/'.$case);
    if($case==='oauth_error')verify_transport(is_wp_error($result)&&$result->get_error_code()==='oauth_failed','OAuth error preserved');
    else{
     $expected=$case==='changed'?['local_oauth_store']:[];
     if($expect_mcp)$expected[]='mcp_runtime_bootstrap';
     verify_transport($result===$expected,'Actual change evidence preserved');
    }
   }
   ++$n;
  }
 }
}
echo "Transport lifecycle ownership: PASS ($n cases)\n";
