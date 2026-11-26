<?php
// Pure in-memory acceptance. No database, WordPress runtime, network, or write API.
define('ABSPATH',__DIR__);
require dirname(__DIR__,3).'/wp-content/plugins/mad4b-platform/modules/authority/dynamic313/class-mad4b-original313-receipt-recovery-storage-transition.php';
$c=MAD4B_Original313_Receipt_Recovery_Storage_Transition_V1::class;
$row=static fn($v,$a='off')=>['bytes'=>serialize($v),'autoload'=>$a];
$before=['trust'=>$row(['fixture'=>'trust']),'job'=>$row(['state'=>'claimed'],'on'),
 'claim'=>$row(['nonce'=>'fixture']),'pending'=>$row(['state'=>'pending']),
 'historical_job'=>$row(['state'=>'historical']),'proof'=>null,'certificate'=>null];
$proof=$before;$proof['proof']=$row(['fixture'=>'proof']);
$cert=$proof;$cert['certificate']=$row(['fixture'=>'certificate']);
function check($ok,$label){if(!$ok)throw new RuntimeException($label);echo "PASS $label\n";}
function denied($fn,$reason,$label){
 try{$fn();}catch(RuntimeException $e){check($e->getMessage()===$reason,$label);return;}
 throw new RuntimeException('EXPECTED_DENIAL_MISSING');
}
foreach([['proof_ingest',$before,$proof],['certificate_append',$proof,$cert]] as [$phase,$old,$new]){
 check($c::review($phase,$old,$new,$old)['state']==='EXACT_PREIMAGE',$phase.' preimage');
 check($c::review($phase,$old,$new,$new)['state']==='ALREADY_MATCHED',$phase.' exact replay');
 $drift=$new;$drift['claim']['bytes'].='changed';
 check($c::review($phase,$old,$new,$drift)['state']==='CONFLICT_OR_PARTIAL',$phase.' concurrent claim drift');
}
foreach(['trust','job','claim','pending','historical_job','proof'] as $key){
 $bad=$cert;$bad[$key]['bytes'].='changed';
 denied(fn()=>$c::review('certificate_append',$proof,$bad,$proof),'RECOVERY_STORAGE_IMMUTABLE_ROW_CHANGED','immutable '.$key);
}
$bad=$cert;$bad['certificate']['autoload']='on';
denied(fn()=>$c::review('certificate_append',$proof,$bad,$proof),'RECOVERY_STORAGE_APPEND_INVALID','nonautoload certificate');
$bad=$proof;$bad['proof']=null;$next=$bad;$next['certificate']=$cert['certificate'];
denied(fn()=>$c::review('certificate_append',$bad,$next,$bad),'RECOVERY_STORAGE_APPEND_INVALID','proof required');
$bad=$before;$bad['certificate']=$cert['certificate'];$next=$bad;$next['proof']=$proof['proof'];
denied(fn()=>$c::review('proof_ingest',$bad,$next,$bad),'RECOVERY_STORAGE_APPEND_INVALID','certificate cannot precede proof');
$bad=$cert;$bad['certificate']['bytes'].='conflict';
check($c::review('certificate_append',$proof,$cert,$bad)['state']==='CONFLICT_OR_PARTIAL','conflicting certificate');
$bad=$proof;$bad['trust']=null;$next=$bad;$next['certificate']=$cert['certificate'];
denied(fn()=>$c::review('certificate_append',$bad,$next,$bad),'RECOVERY_STORAGE_REQUIRED_ROW_MISSING','trust required');
$bad=$proof;unset($bad['historical_job']);
denied(fn()=>$c::review('certificate_append',$proof,$cert,$bad),'RECOVERY_STORAGE_SCOPE_INVALID','missing historical scope');
$x=$c::review('certificate_append',$proof,$cert,$cert);
check($x['after']['certificate']['value_sha256']===hash('sha256',$cert['certificate']['bytes']),'exact serialized bytes');
foreach(['atomic_commit_verified','independent_readback_verified','authorizing','original_313_certified','recovery_certificate_issued','mutation_performed'] as $k)
 check($x[$k]===false,'non-authorizing '.$k);
$extra=array_diff($c::AUTHORITY_KEYS,$c::KEYS);
$auth=[];foreach($extra as $key)$auth[$key]=$row(['fixture'=>$key]);
$fullBefore=$before+$auth;$fullProof=$proof+$auth;$fullCert=$cert+$auth;
foreach([['proof_ingest',$fullBefore,$fullProof],['certificate_append',$fullProof,$fullCert]] as [$phase,$old,$new]){
 $r=$c::review_authority($phase,$old,$new,$old);
 check($r['state']==='EXACT_PREIMAGE'&&$r['direct_authority_scope']&&!$r['governance_dependencies_complete'],$phase.' exact 12 row scope');
 check($c::review_authority($phase,$old,$new,$new)['state']==='ALREADY_MATCHED',$phase.' full replay');
 foreach($extra as $key){
  $drift=$new;$drift[$key]['bytes'].='changed';
  check($c::review_authority($phase,$old,$new,$drift)['state']==='CONFLICT_OR_PARTIAL',$phase.' drift '.$key);
  $bad=$old;$bad[$key]=null;$next=$new;$next[$key]=null;
  denied(fn()=>$c::review_authority($phase,$bad,$next,$bad),'RECOVERY_STORAGE_REQUIRED_ROW_MISSING',$phase.' missing '.$key);
  denied(fn()=>$c::review_authority($phase,$old,$drift,$old),'RECOVERY_STORAGE_IMMUTABLE_ROW_CHANGED',$phase.' immutable '.$key);
 }
}
denied(fn()=>$c::review_authority('proof_ingest',$before,$proof,$before),'RECOVERY_STORAGE_SCOPE_INVALID','authority review cannot downgrade to seven rows');
echo "RESULT=PURE_RECEIPT_RECOVERY_STORAGE_TRANSITION_VERIFIED\n";
