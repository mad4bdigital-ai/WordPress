<?php
define('ABSPATH',__DIR__.'/');
$GLOBALS['settings']=['properties_channel_mode'=>'tour_only'];
$GLOBALS['authorized']=false;
$GLOBALS['writes']=0;
function current_user_can($cap){return $cap==='manage_options'&&$GLOBALS['authorized'];}
function get_option($key,$default=[]){return $key==='service-activation'?$GLOBALS['settings']:$default;}
function update_option($key,$value){if($key!=='service-activation')throw new RuntimeException('wrong option');$GLOBALS['settings']=$value;$GLOBALS['writes']++;return true;}
require dirname(__DIR__).'/wp-content/plugins/mad4b-platform/modules/services/097-service-channel-policy.php';
function check($condition,$label){if(!$condition)throw new RuntimeException($label);}
check(service_policy_apply('properties','disabled','tour_only')['reason']==='forbidden','unauthorized write');
check($GLOBALS['writes']===0,'unauthorized mutation');
$GLOBALS['authorized']=true;
check(service_policy_apply('unknown','disabled','tour_only')['reason']==='unknown_service','unknown service');
check(service_policy_apply('properties','invalid','tour_only')['reason']==='invalid_mode','invalid mode');
check(service_policy_apply('properties','disabled','standalone_and_tour')['reason']==='stale_plan','stale plan');
check($GLOBALS['writes']===0,'precondition mutated');
$result=service_policy_apply('properties','disabled','tour_only');
check($result['applied']&&$result['verified']&&$result['changed'],'apply readback');
check($GLOBALS['writes']===1&&service_channel_mode('properties')==='disabled','persisted value');
$result=service_policy_apply('properties','disabled','disabled');
check($result['applied']&&!$result['changed']&&$GLOBALS['writes']===1,'idempotency');
echo "PASS guarded service apply, authorization, stale-plan rejection and readback\n";
