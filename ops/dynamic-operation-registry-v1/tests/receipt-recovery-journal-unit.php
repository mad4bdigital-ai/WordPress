<?php
define('ABSPATH',__DIR__);
require dirname(__DIR__,3).'/wp-content/plugins/mad4b-platform/modules/authority/dynamic313/class-mad4b-original313-recovery-journal.php';
function ck($ok,$label){if(!$ok)throw new RuntimeException($label);echo "PASS $label\n";}
function deny($fn,$message){try{$fn();}catch(RuntimeException $e){ck($e->getMessage()===$message,$message);return;}throw new RuntimeException('EXPECTED_DENIAL_MISSING');}
$j=MAD4B_Original313_Recovery_Journal_V1::class;
$c=MAD4B_Original313_Recovery_Commit_Review_V1::class;
$proof=['job_id'=>str_repeat('a',32),'original_job_id'=>str_repeat('b',32),'operation_id'=>'company.code.release.receipt.reconcile',
 'company'=>'fixture-company','environment'=>'production','site_uuid'=>'fixture-site','origin'=>'https://fixture.invalid',
 'plan_sha256'=>str_repeat('a',64),'readback_sha256'=>str_repeat('b',64),'signature'=>'fixture-not-a-signature'];
$keys=array_merge(MAD4B_Original313_Receipt_Recovery_Storage_Transition_V1::AUTHORITY_KEYS,array_keys(MAD4B_Original313_Recovery_Governance_Review_V1::names($proof)));
$names=[];$before=[];
foreach($keys as $k){$names[$k]='fixture_'.$k;$before[$k]=in_array($k,['proof','certificate'],true)?null:['value_sha256'=>hash('sha256',$k),'autoload'=>'off'];}
$after=$before;$after['proof']=['value_sha256'=>hash('sha256','fixture proof'),'autoload'=>'off'];
$expect=['contract'=>'mad4b.original313.recovery-commit-expectation.v1','phase'=>'proof_ingest',
 'scope_sha256'=>hash('sha256',json_encode($names,JSON_THROW_ON_ERROR)),'writer_server_sha256'=>str_repeat('c',64),
 'before'=>$before,'after'=>$after,'authorizing'=>false];
$dir=$argv[2];$file=$dir.'/'.$proof['job_id'].'.proof_ingest.json';
if($argv[1]==='create'){
 ck(strlen($j::create($dir,$proof,'proof_ingest',$names,$expect))===64,'durable intent created');
 ck((fileperms($file)&0777)===0600,'private journal mode');
 deny(fn()=>$j::create($dir,$proof,'proof_ingest',$names,$expect),'RECOVERY_JOURNAL_EXISTS_OR_UNAVAILABLE_HOLD');
}elseif($argv[1]==='recover'){
 $loaded=$j::load($dir,$proof,'proof_ingest',$names);
 ck($loaded===$expect,'fresh PHP process loaded exact original digest expectation');
 $read=['scope_sha256'=>$expect['scope_sha256'],'writer_server_sha256'=>$expect['writer_server_sha256'],'rows'=>$after,
 'cache_used'=>false,'writer_topology_verified'=>true,'authorizing'=>false,'mutation_performed'=>false];
 $r=$c::review_persisted($proof,'proof_ingest',$names,$loaded,$read);
 ck($r['state']==='EXACT_POSTIMAGE_OBSERVED'&&!$r['retry_allowed']&&!$r['authorizing'],'recovery without raw write plan');
 $read['rows']=$before;
 ck($c::review_persisted($proof,'proof_ingest',$names,$loaded,$read)['state']==='EXACT_PREIMAGE_OBSERVED_HOLD','preimage holds after restart');
 deny(fn()=>$j::load($dir,array_replace($proof,['signature'=>'different']), 'proof_ingest',$names),'RECOVERY_JOURNAL_INVALID_HOLD');
 ck(!str_contains(file_get_contents($file),$proof['signature']),'no raw signature stored');
 chmod($file,0644);
 deny(fn()=>$j::load($dir,$proof,'proof_ingest',$names),'RECOVERY_JOURNAL_FILE_UNQUALIFIED');
 chmod($file,0600);
 file_put_contents($file,'{"incomplete":');
 deny(fn()=>$j::load($dir,$proof,'proof_ingest',$names),'RECOVERY_JOURNAL_INVALID_HOLD');
 deny(fn()=>$j::create($dir,$proof,'proof_ingest',$names,$expect),'RECOVERY_JOURNAL_EXISTS_OR_UNAVAILABLE_HOLD');
}else throw new RuntimeException('FIXTURE_MODE_INVALID');
