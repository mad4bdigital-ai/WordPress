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
