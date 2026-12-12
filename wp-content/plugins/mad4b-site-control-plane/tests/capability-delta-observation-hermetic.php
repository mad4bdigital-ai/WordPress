<?php
define('ABSPATH', __DIR__);
require dirname(__DIR__).'/includes/class-mad4b-scp-staging-write-authority-convergence.php';
function check($v,$msg){if(!$v)throw new RuntimeException($msg);}
function row($a,$p,$present=false,$state='missing_exact_grant',$mounted=true){
 return ['ability'=>$a,'provider'=>$p,'exact_grant_present'=>$present,'grant_state'=>$state,'mounted'=>$mounted];
}
function stale($id,$a,$p){return ['id'=>$id,'ability'=>$a,'provider'=>$p,'environment'=>'staging'];}
$c=MAD4B_SCP_Staging_Write_Authority_Convergence::class;
$s=['environment'=>'staging','duplicate_exact_allow_grants'=>[],'broad_environment_grants'=>[],'live_write_inventory_complete'=>true,'write_tool_count'=>4,'rows'=>[
 row('mad4b/retained','core',true,'exact_current_environment'),
 row('mad4b/transition','core'),row('mad4b/new','core'),row('mad4b/denied','core',false,'explicit_deny')
],'stale_allow_grants_count'=>1,'stale_allow_grants'=>[stale(1,'mad4b/transition','legacy')],
'unreviewed_stale_allow_grants_count'=>1,'unreviewed_stale_allow_grants'=>[stale(2,'mad4b/retired','core')],
'candidate_binding'=>['match'=>false]];
$d=$c::capability_delta($s);
check($d['inventory_complete'],'complete fixture');
check($d['counts']===['existing_exact_pairs'=>1,'new_pair_candidates'=>1,'provider_transition_candidates'=>1,'retirement_candidates'=>2,'blocked_pairs'=>1],'all groups');
check($d['provider_transition_candidates'][0]['requires_semantic_review']===true,'migration not proven');
check($d['retirement_candidates'][0]['retirement_reviewed']===false,'unreviewed retirement stays unreviewed');
check($d['blocked_pairs'][0]['reason']==='explicit_deny','deny retained');
foreach(['authorizing','mutation_performed','semantic_equivalence_verified','automatic_grant_allowed','binding_reuse_allowed','candidate_binding_match'] as $k)check($d[$k]===false,$k);
echo "PASS complete drift classification and no authority\n";
$reversed=$s;$reversed['rows']=array_reverse($s['rows']);check($c::capability_delta($reversed)===$d,'deterministic ordering');echo "PASS deterministic\n";
$bad=$s;$bad['rows'][]=$bad['rows'][0];$bad['write_tool_count']++;
check(!$c::capability_delta($bad)['inventory_complete'],'duplicate fails closed');echo "PASS duplicate inventory\n";
$bad=$s;$bad['unreviewed_stale_allow_grants']=[];check(!$c::capability_delta($bad)['inventory_complete'],'truncated stale');echo "PASS incomplete retirement inventory\n";
$bad=$s;$bad['live_write_inventory_complete']=false;check(!$c::capability_delta($bad)['inventory_complete'],'incomplete live');echo "PASS incomplete live inventory\n";
$ambiguous=$s;$ambiguous['stale_allow_grants'][]=stale(3,'mad4b/transition','other');$ambiguous['stale_allow_grants_count']++;
$a=$c::capability_delta($ambiguous);check(!$a['provider_transition_candidates']&&$a['counts']['blocked_pairs']===2,'ambiguous transition blocked');echo "PASS ambiguous transition\n";
$binding=$s;$binding['candidate_binding']['match']=true;$b=$c::capability_delta($binding);check($b['candidate_binding_match']&&!$b['binding_reuse_allowed'],'binding observation does not authorize');echo "PASS binding boundary\n";
$unmounted=$s;$unmounted['rows'][]=row('mad4b/unmounted','',false,'unmounted',false);$unmounted['write_tool_count']++;
$u=$c::capability_delta($unmounted);check($u['inventory_complete']&&$u['counts']['blocked_pairs']===2,'unmounted local evidence');echo "PASS unmounted capability\n";
function wp_json_encode($v,$flags=0){return json_encode($v,$flags);}
class MAD4B_SCP_Post_Update_Continuation{
 static $members;
 static function observe_write_contracts(){return ['state'=>'observed','members'=>self::$members];}
}
class MAD4B_SCP_Capability_Descriptor_Registry{
 const CONSUMER_BINDING_CONTRACT='mad4b.capability-descriptor-consumer-binding.v1';
 const CONTRACT='mad4b.capability-descriptor.v2';
 const GENERATION_CONTRACT='mad4b.capability-generation-roots.v1';
 static $change='';static $invalid='';
 static function binding($n,$consumer){
  $d=hash('sha256',$n);$classification=hash('sha256',$n.(self::$change===$n?'changed':''));
  if(self::$invalid===$n)return null;
  return ['contract'=>self::CONSUMER_BINDING_CONTRACT,'descriptor_contract'=>self::CONTRACT,'generation_contract'=>self::GENERATION_CONTRACT,'ability_name'=>$n,'consumer'=>$consumer,'authorizing'=>false,'authority_snapshot_is_grant'=>false,'authority_revalidation_required'=>true,
    'generation_roots'=>['contract_root'=>$d,'site_root'=>$d],'input_schema_sha256'=>$d,'classification_sha256'=>$classification,'descriptor_sha256'=>$d,'execution_lane'=>'write'];
 }
}
foreach($s['rows'] as $r)MAD4B_SCP_Post_Update_Continuation::$members[$r['ability']]=hash('sha256',$r['ability']);
$o=$c::capability_contract_observation($s);
check($o['state']==='observed'&&count($o['members'])===4&&!$o['semantic_equivalence_verified']&&!$o['authorizing'],'contract observation');
check($c::capability_contract_observation($reversed)===$o,'contract ordering');
echo "PASS canonical contract observation and ordering\n";
MAD4B_SCP_Capability_Descriptor_Registry::$change='mad4b/new';
$n=$c::capability_contract_observation($s);
check($n['inventory_fingerprint']!==$o['inventory_fingerprint'],'classification change');
echo "PASS classification drift\n";
MAD4B_SCP_Capability_Descriptor_Registry::$change='';
$changed=$s;$changed['rows'][0]['provider']='other';
check($c::capability_contract_observation($changed)['inventory_fingerprint']!==$o['inventory_fingerprint'],'provider change');
echo "PASS provider drift\n";
MAD4B_SCP_Capability_Descriptor_Registry::$invalid='mad4b/new';
check($c::capability_contract_observation($s)['state']==='not_observed','invalid descriptor');echo "PASS missing descriptor fails closed\n";
MAD4B_SCP_Capability_Descriptor_Registry::$invalid='';
unset(MAD4B_SCP_Post_Update_Continuation::$members['mad4b/new']);
check($c::capability_contract_observation($s)['state']==='not_observed','incomplete contract census');echo "PASS incomplete contract census\n";

$cross=$s;$cross['stale_allow_grants'][0]['environment']='production';
$x=$c::capability_delta($cross);
check(!$x['provider_transition_candidates']&&$x['counts']['blocked_pairs']===2,'cross environment transition withheld');
echo "PASS cross environment isolation\n";
foreach(['duplicate_exact_allow_grants','broad_environment_grants'] as $key){
 $bad=$s;$bad[$key][]=['ability'=>'mad4b/retained'];
 $x=$c::capability_delta($bad);
 check($x['inventory_complete']&&$x['counts']['existing_exact_pairs']===0&&$x['counts']['blocked_pairs']===2,'conflicting exact pair: '.$key);
}
echo "PASS conflicting exact pairs\n";
$bad=$s;$bad['unreviewed_stale_allow_grants'][0]['id']=1;
check(!$c::capability_delta($bad)['inventory_complete'],'duplicate stale record');
$bad=$s;$bad['rows'][0]['exact_grant_present']=false;
check(!$c::capability_delta($bad)['inventory_complete'],'contradictory mounted row');
echo "PASS contradictory grant evidence\n";
