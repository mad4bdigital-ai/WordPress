<?php
define('ABSPATH',__DIR__);
function absint($v){return abs((int)$v);}
require dirname(__DIR__).'/includes/class-mad4b-scp-unified-agent-connection.php';
$c=MAD4B_SCP_Unified_Agent_Connection::class;
$seen=[];
foreach(['local','development','staging','production'] as $env){
 foreach([7,8] as $uid){
  $slug=$c::new_connection_slug($uid,$env,true,'chatgpt-governed-write');
  if($slug!=="mad4b-connection-user-$uid-$env"||isset($seen[$slug]))throw new RuntimeException('delegated identity collision');
  $seen[$slug]=true;
 }
}
if($c::new_connection_slug(7,'production',false,'canonical')!=='canonical'||$c::new_connection_slug(7,'production',false,'')!=='chatgpt-governed-write-u7')throw new RuntimeException('independent compatibility');
if($c::new_connection_slug(0,'production',true,'canonical')!==''||$c::new_connection_slug(7,'unknown',true,'canonical')!=='')throw new RuntimeException('invalid identity admitted');
echo "PASS 12 connection routing cases".PHP_EOL;
$n=0;
foreach(['local','development','staging','production'] as $env){
 $agent=['wp_user_id'=>7,'environment'=>$env];
 foreach([
 [$agent,7,$env,true,true],
 [$agent,8,$env,true,false],
 [array_replace($agent,['wp_user_id'=>0]),7,$env,true,false],
 [array_replace($agent,['environment'=>'all']),7,$env,true,false],
 [$agent,7,'foreign',true,false],
 [array_replace($agent,['wp_user_id'=>0]),7,$env,false,true],
 [$agent,8,$env,false,false],
 [null,7,$env,true,false],
 [$agent,0,$env,true,false],
 ] as [$row,$uid,$site,$delegated,$expected]){
  if($c::connection_agent_selectable($row,$uid,$site,$delegated)!==$expected)throw new RuntimeException('connection selection mismatch');
  ++$n;
 }
}
echo "PASS $n connection selection parity cases".PHP_EOL;
