<?php
define('ABSPATH',__DIR__);
require dirname(__DIR__).'/includes/class-mad4b-scp-delegation-mode.php';
$c=MAD4B_SCP_Delegation_Mode::class;
$n=0;
function ck($ok,$label){if(!$ok)throw new RuntimeException($label);}
foreach(['local','development','staging','production'] as $env){
 $g=['effective'=>true,'environment'=>$env,'site_profile_configured'=>true,'site_profile_governed_write_ready'=>true,'explicit_kill_switch'=>false,'production_mutation_enabled'=>true,'production_auto_enable'=>true];
 ck($c::content_actor_provisioning_allowed($env,$g)===true,$env);$n++;
 foreach(['effective'=>false,'environment'=>'unknown','site_profile_configured'=>false,'site_profile_governed_write_ready'=>false,'explicit_kill_switch'=>true] as $k=>$v){
  ck($c::content_actor_provisioning_allowed($env,array_replace($g,[$k=>$v]))===false,$env.':'.$k);$n++;
 }
 ck($c::content_actor_provisioning_allowed($env,[])===false,'missing policy');$n++;
 if($env==='production'){
  foreach(['production_mutation_enabled','production_auto_enable'] as $k){
   ck($c::content_actor_provisioning_allowed($env,array_replace($g,[$k=>false]))===false,$k);$n++;
  }
 }
}
foreach(['unknown','all','custom',''] as $env){
 ck($c::content_actor_provisioning_allowed($env,array_replace($g,['environment'=>$env]))===false,'invalid environment');$n++;
}
echo "PASS $n provisioning environment policy cases".PHP_EOL;
