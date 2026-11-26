<?php
/** Pure diagnostic contract only; no signed admission, runtime modification or execution. */
define('ABSPATH',__DIR__.'/');
require dirname(__DIR__,3).'/wp-content/plugins/mad4b-platform/modules/authority/dynamic313/class-mad4b-original313-dependency-summary.php';
function ck($v,$label){if(!$v)throw new RuntimeException($label);echo "PASS $label\n";}
$c=MAD4B_Original313_Dependency_Summary_V1::class;
$r=$c::summarize([],[],[],null,null);
ck($r['state']==='DEPENDENCY_OBSERVATIONS_INCOMPLETE','empty diagnostics incomplete');
ck($r['families']['user_storage']==='UNAVAILABLE'&&$r['families']['provider_descriptor']==='UNAVAILABLE','missing reviews explicit');
ck(in_array('WRITER_OBSERVATION_MISMATCH',$r['observation_issues'],true),'missing writer explicit');
ck(!$r['same_transaction_verified']&&!$r['execution_ready']&&!$r['authorizing']&&!$r['mutation_performed'],'diagnostic contract never authorizes');
ck(count($r['remaining_requirements'])===7,'remaining verification requirements explicit');
$writer=str_repeat('a',64);
$r=$c::summarize(['writer_server_sha256'=>$writer],[],['writer_server_sha256'=>str_repeat('b',64)],null,null);
ck(in_array('WRITER_OBSERVATION_MISMATCH',$r['observation_issues'],true),'different writers reported');
$r=$c::summarize(['writer_server_sha256'=>$writer],[],['writer_server_sha256'=>$writer],null,null);
ck(!in_array('WRITER_OBSERVATION_MISMATCH',$r['observation_issues'],true)&&!$r['same_transaction_verified'],'matching writer is not same transaction');
