<?php
define('ABSPATH',__DIR__.'/');
require dirname(__DIR__).'/wp-content/plugins/mad4b-cache-lifecycle/includes/query-definition-epochs.php';
function ck($v,$m){if(!$v)throw new RuntimeException($m);}
$c='MAD4B_Query_Definition_Epochs_V1';$h=str_repeat('a',64);$g=str_repeat('b',64);
$p=$c::plan([['page_hash'=>$h,'node_kind'=>'query','epoch'=>'7'],['page_hash'=>$g,'node_kind'=>'fragment','epoch'=>'9']]);
ck($p['nodes'][$h]['target']===8&&$p['nodes'][$g]['target']===10,'epoch target');
$i=$p['nodes'][$h];foreach([[7,'advance'],[8,'readback'],[9,'readback'],[6,'unresolved'],[null,'unresolved']] as [$v,$expected])ck($c::decision($i,$v)===$expected,'transition');
ck(!$c::status($p)['complete_observed_nodes'],'pending');
foreach($p['nodes'] as &$n){$n['state']='epoch_observed';$n['observed_epoch']=$n['target'];}unset($n);
ck($c::status($p)['complete_observed_nodes']&&!$c::status($p)['coverage_complete'],'partial');
ck($c::plan([['page_hash'=>$h,'node_kind'=>'page','epoch'=>1]])===null,'page not internal epoch');
ck($c::plan([['page_hash'=>$h,'node_kind'=>'query','epoch'=>0]])===null,'bad epoch');
echo "QUERY_DEFINITION_EPOCHS: PASS 10 cases\n";

$j=str_repeat('c',64);
$live=[['page_hash'=>$h,'node_kind'=>'query','epoch'=>8],['page_hash'=>$j,'node_kind'=>'fragment','epoch'=>2]];
$r=$c::refresh_plan($p,$live);
ck($r['nodes'][$h]===$p['nodes'][$h],'existing receipt preserved');
ck($r['nodes'][$j]['target']===3&&$r['nodes'][$j]['state']==='pending','new node target');
ck($r['nodes'][$g]['edge_missing']===true&&!$c::status($r)['complete_observed_nodes'],'missing edge not completion');
ck($c::refresh_plan($r,$live)===$r,'stable refresh');
$restored=$c::refresh_plan($r,[...$live,['page_hash'=>$g,'node_kind'=>'fragment','epoch'=>9]]);
ck(!isset($restored['nodes'][$g]['edge_missing'])&&$restored['nodes'][$g]['state']==='pending','returned edge below target');
$reset=$c::refresh_plan($p,[['page_hash'=>$h,'node_kind'=>'query','epoch'=>1]]);
ck($reset['nodes'][$h]['target']===2&&$reset['nodes'][$h]['state']==='pending','recreated node');
echo "QUERY_EPOCH_REFRESH: PASS 6 cases\n";

ck($c::target_digest($p)!==$c::target_digest($r),'new target renews route proof');
$missing=$p;$missing['nodes'][$h]['edge_missing']=true;
ck($c::target_digest($p)===$c::target_digest($missing),'missing observation does not create generation');
ck($c::target_digest($p)!==$c::target_digest($reset),'recreated node renews route proof');
echo "QUERY_EPOCH_ROUTE_GENERATION: PASS 3 cases\n";
