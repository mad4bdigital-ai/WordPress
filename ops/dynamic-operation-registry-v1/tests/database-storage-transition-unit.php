<?php
// Pure, in-memory test: no database, WordPress boot, network or write API.
define('ABSPATH',__DIR__);
require dirname(__DIR__,3).'/wp-content/plugins/mad4b-platform/modules/authority/dynamic313/class-mad4b-original313-database-storage-transition.php';
$c=MAD4B_Original313_Database_Storage_Transition_V1::class;
$row=static fn($v,$a='off')=>['bytes'=>serialize($v),'autoload'=>$a];
$old=['job'=>$row(['state'=>'claimed'],'on'),'claim'=>$row(['nonce'=>'fixture']),
      'pending'=>$row(['state'=>'pending']),'finish'=>null];
$new=['job'=>$row(['state'=>'finished'],'on'),'claim'=>$old['claim'],
      'pending'=>$row(['state'=>'verified']),'finish'=>$row(['receipt'=>'fixture'])];
function check($ok,$label){if(!$ok)throw new RuntimeException($label);echo "PASS $label\n";}
function denied($fn,$code,$label){
    try{$fn();}catch(RuntimeException $e){check($e->getMessage()===$code,$label);return;}
    throw new RuntimeException('EXPECTED_DENIAL_MISSING:'.$label);
}
$x=$c::review($old,$new,$old);
check($x['state']==='EXACT_PREIMAGE','exact preimage');
check($c::review($old,$new,$new)['state']==='ALREADY_MATCHED','exact replay');
$partial=$old;$partial['finish']=$new['finish'];
check($c::review($old,$new,$partial)['state']==='CONFLICT_OR_PARTIAL','partial receipt');
$conflict=$new;$conflict['finish']['bytes'].='different';
check($c::review($old,$new,$conflict)['state']==='CONFLICT_OR_PARTIAL','different receipt');
$bad=$new;$bad['claim']['bytes'].='different';
denied(fn()=>$c::review($old,$bad,$old),'DATABASE_STORAGE_TRANSITION_INVALID','immutable claim');
$bad=$new;$bad['job']['autoload']='off';
denied(fn()=>$c::review($old,$bad,$old),'DATABASE_STORAGE_EXISTING_ROW_REQUIRED','autoload preservation');
$bad=$old;unset($bad['pending']);
denied(fn()=>$c::review($bad,$new,$old),'DATABASE_STORAGE_SCOPE_INVALID','missing row key');
$bad=$new;$bad['finish']['autoload']='on';
denied(fn()=>$c::review($old,$bad,$old),'DATABASE_STORAGE_TRANSITION_INVALID','nonautoload finish required');
$bad=$old;$bad['claim']['autoload']='unknown';
denied(fn()=>$c::review($bad,$new,$old),'DATABASE_STORAGE_ROW_INVALID','unknown autoload');
check($x['before']['job']['value_sha256']===hash('sha256',$old['job']['bytes']),'exact byte digest');
foreach(['authorizing','central_receipt_created','original_313_certified','mutation_performed'] as $k)
    check($x[$k]===false,'non-authorizing '.$k);
echo "RESULT=PURE_STORAGE_TRANSITION_VERIFIED\n";
