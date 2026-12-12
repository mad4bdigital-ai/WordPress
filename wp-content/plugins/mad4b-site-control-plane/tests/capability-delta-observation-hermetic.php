<?php
define('ABSPATH', __DIR__);
require dirname(__DIR__).'/includes/class-mad4b-scp-staging-write-authority-convergence.php';
function check($v,$msg){if(!$v)throw new RuntimeException($msg);}
function row($a,$p,$present=false,$state='missing_exact_grant',$mounted=true){
 return ['ability'=>$a,'provider'=>$p,'exact_grant_present'=>$present,'grant_state'=>$state,'mounted'=>$mounted];
}
function stale($id,$a,$p){return ['id'=>$id,'ability'=>$a,'provider'=>$p,'environment'=>'staging'];}
$c=MAD4B_SCP_Staging_Write_Authority_Convergence::class;
$s=['live_write_inventory_complete'=>true,'write_tool_count'=>4,'rows'=>[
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
