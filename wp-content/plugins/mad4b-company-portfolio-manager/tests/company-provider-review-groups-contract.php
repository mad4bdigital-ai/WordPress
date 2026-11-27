<?php
define('ABSPATH',__DIR__.'/');
function wp_json_encode($v){return json_encode($v);}
require dirname(__DIR__).'/includes/class-mad4b-company-reconcile-work-plan.php';
function ck($ok,$label){if(!$ok){fwrite(STDERR,"FAIL ".$label."\n");exit(1);}echo "PASS ".$label."\n";}
function row($uuid,$artifact,$env='staging',$contract='c'){
 $identity=['provider_id'=>'jetengine','capability_id'=>'post_meta.bounded-write',
 'artifact_fingerprint'=>str_repeat($artifact,64),'structural_fingerprint'=>str_repeat('b',64),
 'capability_contract_digest'=>str_repeat($contract,64),'ability'=>'jetengine/update-post-meta',
 'action'=>'run_behavioral_and_rollback_probe'];
 $candidate=$identity+['review_key'=>hash('sha256',wp_json_encode($identity)),'technical_review_only'=>true,
 'site_verification_required'=>true,'certification_reuse_authorized'=>false,'authorizing'=>false];
 return ['site_uuid'=>$uuid,'environment'=>$env,'plan'=>['contract'=>'mad4b.provider-recertification-plan.v1',
 'provider_id'=>'jetengine','artifact_fingerprint'=>$identity['artifact_fingerprint'],'structural_fingerprint'=>$identity['structural_fingerprint'],
 'selected_ability'=>$identity['ability'],'selected_capability_ids'=>[$identity['capability_id']],
 'steps'=>[['capability_id'=>$identity['capability_id'],'action'=>$identity['action']]],
 'technical_review_candidates'=>[$identity['capability_id']=>$candidate],'read_only'=>true,'authorizing'=>false]];
}
$a=row('11111111-1111-4111-8111-111111111111','a');
$b=row('22222222-2222-4222-8222-222222222222','a');
$c=row('33333333-3333-4333-8333-333333333333','d');
$f=[MAD4B_Company_Reconcile_Work_Plan_V1::class,'provider_review_groups'];
$r=$f([$a,$b,$c]);
ck($r['review_group_count']===2&&$r['candidate_count']===3&&$r['potential_review_deduplication']===1,'matching observations group, drift separates');
ck($r===$f([$c,$b,$a]),'ordering deterministic');
ck($f([$a,$a])['candidate_count']===1,'duplicate observation cannot inflate count');
ck($f([$a,row($a['site_uuid'],'a','production')])['candidate_count']===2,'site environment identities preserved');
ck($f([$a,row($b['site_uuid'],'a','staging','e')])['review_group_count']===2,'changed capability contract separates');
$bad=$b;$bad['plan']['technical_review_candidates']['post_meta.bounded-write']['review_key']=str_repeat('0',64);
ck(count($f([$a,$bad])['unresolved'])===1&&$f([$a,$bad])['candidate_count']===1,'tampered key rejected');
$old=$b;unset($old['plan']['technical_review_candidates']);
ck(count($f([$old])['unresolved'])===1,'old runtime requires new plan observation');
$bad=$b;$bad['plan']['authorizing']=true;
ck($f([$bad])['candidate_count']===0,'authorizing payload refused');
ck($r['authorizing']===false&&$r['observations_independently_verified']===false&&$r['certification_reuse_authorized']===false,'no authority or independent observation inferred');
echo "PROVIDER_REVIEW_GROUPS 9/9 PASS\n";

function lifecycle_fixture($id,$provider,$delivery,$version,$archive,$observation,$behavior,$decision){
 $digest=str_repeat($archive,64);
 $probe=$behavior===null?null:['contract'=>'mad4b.managed-solution-behavior-probe.v1','solution_id'=>$id,'revision'=>1,
    'provider'=>$provider,'archive_sha256'=>$digest,'state'=>$behavior,'read_only'=>true,'authorizing'=>false,
    'retirement_allowed'=>false,'runtime_acceptance_verified'=>false,'vendor_origin_verified'=>false];
 return ['contract'=>'mad4b.managed-solution-lifecycle-plan.v1','provider'=>$provider,'candidate_version'=>$version,
   'candidate_archive_sha256'=>$digest,'catalog_sha256'=>str_repeat('f',64),'read_only'=>true,'authorizing'=>false,'mutation_performed'=>false,
   'solutions'=>[['solution_id'=>$id,'revision'=>1,'owner'=>'mad4b','preferred_delivery'=>$delivery,'decision'=>$decision,
    'implementation_observation'=>$observation,'probe'=>$probe,'solution_identity_depends_on_vendor_version'=>false,
    'upstream_resolution_verified'=>false,'retirement_allowed'=>false,'runtime_acceptance_verified'=>false,'execution_authorized'=>false]]];
}
if(isset($argv[1])){
 $root=$argv[1];
 $a=json_decode(file_get_contents($root.'/vendor-original-plan.json'),true);
 $b=json_decode(file_get_contents($root.'/managed-repair-plan.json'),true);
 $c=json_decode(file_get_contents($root.'/native-hook-plan.json'),true);
}else{
 $a=lifecycle_fixture('jetengine.block-identity','jet-engine','managed_patch','3.8.15','a','existing_solution_applicable_candidate','problem_observed','retain_existing_solution');
 $b=lifecycle_fixture('jetengine.block-identity','jet-engine','managed_patch','3.9.0','b','managed_implementation_observed','behavior_contract_passed','retain_observed_managed_solution');
 $map=lifecycle_fixture('jetengine.maps-case-syntax','jet-engine','managed_patch','3.8.15','a','existing_solution_applicable_candidate','problem_observed','retain_existing_solution');
 $a['solutions'][]=$map['solutions'][0];
 $map=lifecycle_fixture('jetengine.maps-case-syntax','jet-engine','managed_patch','3.9.0','b','managed_implementation_observed','behavior_contract_passed','retain_observed_managed_solution');
 $b['solutions'][]=$map['solutions'][0];
 $c=lifecycle_fixture('jetsearch.ajax-search-context','jet-search','wordpress_hook','3.6.1.2','c','qualify_central_hook_before_vendor_fallback',null,'qualify_existing_central_hook');
}
 $f=[MAD4B_Company_Reconcile_Work_Plan_V1::class,'managed_solution_groups'];
 $r=$f([$a,$b,$c]);
 ck($r['solution_count']===3&&$r['candidate_evidence_count']===5&&!$r['unresolved'],'archive plans group by stable solution identity');
 ck($r===$f([$c,$b,$a,$a]),'deterministic and deduplicated source evidence');
 $bad=$a;$bad['solutions'][0]['retirement_allowed']=true;
 ck(count($f([$bad])['unresolved'])===1,'retirement request rejected');
 $bad=$a;$bad['solutions'][0]['probe']['archive_sha256']=str_repeat('0',64);
 ck(count($f([$bad])['unresolved'])===1,'mismatched probe archive rejected');
 $bad=$a;$bad['solutions'][0]['decision']='review_possible_upstream_resolution';
 ck(count($f([$bad])['unresolved'])===1,'inconsistent decision rejected');
 ck(!$r['site_runtime_association_verified']&&!$r['retirement_allowed']&&!$r['authorizing'],'no site authority or retirement inferred');
 $conflict=$a;
 $conflict['solutions'][0]['probe']['state']='behavior_contract_passed';
 $conflict['solutions'][0]['decision']='review_possible_upstream_resolution';
 $d=$f([$a,$conflict]);
 ck(count(array_filter($d['groups'],static fn($g)=>$g['conflicting_candidate_evidence']))===1,'conflicting observations are not silently merged');
 echo "MANAGED_SOLUTION_GROUPS 7/7 PASS\n";
