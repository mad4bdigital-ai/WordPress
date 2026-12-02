<?php
require dirname(__DIR__).'/architecture_runtime_stack.php';
require dirname(__DIR__).'/architecture_runtime_effects.php';
foreach(['SELECT * FROM t'=>'READ_VERB','SELECT * FROM t FOR UPDATE'=>'UNRESOLVED',
 'SELECT 1 INTO OUTFILE "x"'=>'UNRESOLVED','SELECT 1; DELETE FROM t'=>'UNRESOLVED',
 'WITH x AS (SELECT 1) SELECT * FROM x'=>'UNRESOLVED','UPDATE t SET a=1'=>'MUTATION_VERB',
 'CREATE TEMPORARY TABLE t (a INT)'=>'SCHEMA_OR_ADMIN_VERB','ROLLBACK'=>'CONTROL_OR_SESSION_VERB'] as $sql=>$expected)
    if(MAD4B_Architecture_Runtime_Effects::classifySQL($sql)!==$expected)throw new RuntimeException('SQL classifier');
$stack=new MAD4B_Architecture_Runtime_Stack(dirname(__DIR__,2),['company-code-release-v1/tests']);
$effect=new MAD4B_Architecture_Runtime_Effects($stack);
$before=['fixture'=>(object)['callbacks'=>[10=>['a'=>['accepted_args'=>1],'b'=>['accepted_args'=>1]]]]];
$after=['fixture'=>(object)['callbacks'=>[10=>['a'=>['accepted_args'=>2],'c'=>['accepted_args'=>1]]]]];
$effect->begin($before);
$effect->observeSQL('UPDATE private_fixture SET secret=1',[],'SUCCESS_FLAG');
$r=$effect->finish($after);
if($r['sql']['total']!==1||$r['sql']['groups'][0]['kind']!=='MUTATION_VERB'||
    $r['hooks']['added']!==1||$r['hooks']['removed']!==1||$r['hooks']['changed']!==1||
    str_contains(json_encode($r),'private_fixture')||$r['read_only_certified']||$r['sql']['certifies_commit'])
    throw new RuntimeException('effect accounting');
echo "RUNTIME_EFFECTS: PASS SQL classification, bounded aggregation, hook delta and privacy\n";
