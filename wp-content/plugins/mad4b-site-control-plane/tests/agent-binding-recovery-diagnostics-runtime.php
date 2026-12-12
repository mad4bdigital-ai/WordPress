<?php
define('ABSPATH',__DIR__);
require dirname(__DIR__).'/includes/class-mad4b-scp-staging-write-grant-reconciliation-plan.php';
$c=MAD4B_SCP_Staging_Write_Grant_Reconciliation_Plan::class;
foreach(['staging','production'] as $env){
 $base=['id'=>7,'slug'=>'chatgpt-governed-write','status'=>'enabled','environment'=>$env,'wp_user_id'=>19];
 $cases=[
 [null,19,true,null,'canonical_agent_missing'],
 [array_replace($base,['wp_user_id'=>0]),19,true,null,'agent_user_unassigned'],
 [$base,21,true,false,'agent_user_deleted'],
 [$base,21,true,true,'agent_user_mismatch'],
 [$base,19,true,true,'agent_user_matches'],
 [$base,19,false,true,'agent_user_matches']
 ];
 foreach($cases as [$agent,$uid,$enrolled,$exists,$expected]){
  $r=$c::binding_recovery_state($agent,$uid,$enrolled,$exists);
  if($r['state']!==$expected || $r['authenticated_user_enrolled']!==$enrolled || $r['grant_transfer_allowed']!==false || $r['authorizing']!==false || $r['mutation_performed']!==false) throw new RuntimeException('unexpected recovery state');
  if($expected==='agent_user_unassigned' && !in_array('agent_user_mismatch',$c::agent_binding_blockers($agent,$env,$uid,$enrolled),true)) throw new RuntimeException('existing admission changed');
 }
}
echo "PASS 12 recovery diagnostic cases, no grant transfer".PHP_EOL;
