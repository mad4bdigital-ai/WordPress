<?php
define('ABSPATH',__DIR__.'/');
require dirname(__DIR__).'/wp-content/plugins/mad4b-cache-lifecycle/includes/query-definition-observer.php';
function is_serialized($s){return is_string($s)&&str_starts_with($s,'a:');}
function check($ok,$msg){if(!$ok)throw new RuntimeException($msg);}
$c='MAD4B_Query_Definition_Observer_V1';
$row=static fn($id,$args)=>['id'=>(string)$id,'slug'=>null,'status'=>'query','labels'=>serialize([]),'args'=>serialize($args),'meta_fields'=>serialize([])];
$a=$row(5,['order'=>['title'=>'ASC','date'=>'DESC']]);$b=$row(7,['limit'=>1]);$s=$c::snapshot([$a,$b]);
check(count($s)===2&&$s===$c::snapshot([$b,$a]),'registry order independent');
$changed=$row(5,['order'=>['date'=>'DESC','title'=>'ASC']]);$t=$c::snapshot([$changed,$row(9,['limit'=>2])]);
check($c::diff($s,$t)===[5=>'changed',7=>'removed',9=>'added'],'diff');
$base=$c::next_state(null,$s);check($base['pending']===[],'baseline');
$next=$c::next_state($base,$t);check(count($next['pending'])===3,'pending');
check($c::next_state($next,$t)===$next,'pending survives');
check($c::next_state($next,[])===null,'empty registry ambiguous');
check($c::next_state($next,[],true)['hashes']===[],'verified empty registry accepted');
check($c::snapshot([$a,$a])===null,'duplicate ID');
check($c::snapshot([array_replace($a,['args'=>'bad'])])===null,'invalid serialized args');
check($c::snapshot([$row(1,['limit'=>'1'])])!==$c::snapshot([$row(1,['limit'=>1])]),'typed value');
$v=[];$v['loop']=&$v;check($c::snapshot([$row(1,$v)])===null,'recursive definition');
echo "QUERY_DEFINITION_OBSERVER: PASS 11 cases\n";
