<?php
define('ABSPATH',__DIR__.'/');
require dirname(__DIR__).'/wp-content/plugins/mad4b-cache-lifecycle/includes/query-definition-delivery.php';
function ck($v,$m){if(!$v)throw new RuntimeException($m);}
$c='MAD4B_Query_Definition_Delivery_V1';
$p=['contract'=>'mad4b.page-dependency.impact-preview.v1','nodes'=>[['node_kind'=>'page','page_path'=>'/en/'],['node_kind'=>'page','page_path'=>'/en/'],['node_kind'=>'query','page_path'=>'/x'],['node_kind'=>'page','page_path'=>'//evil.test'],['node_kind'=>'page','page_path'=>'/a/%2e%2e/b']]];
ck($c::observed_urls($p,'https://example.test',fn($u)=>true)===['https://example.test/en/'],'safe dedup');
$a=['revision'=>str_repeat('a',24),'state'=>'VERIFIED'];$b=['revision'=>str_repeat('b',24),'state'=>'PENDING_INVALIDATION','delivery_state'=>'READY'];$plan=$c::plan(['k'=>$b],['k'=>$a]);
ck($c::stage(['k'=>$a],$plan)===['k'=>$b],'stage');
ck($c::stage(['k'=>$b],$plan)===null,'idempotent');
ck($c::stage(['k'=>['revision'=>str_repeat('c',24),'state'=>'VERIFIED']],$plan)===null,'superseded');
ck($c::stage(['k'=>array_replace($a,['state'=>'VERIFY_FAILED'])],$plan)===null,'existing pending');
ck($c::status(['k'=>$b],$plan)['routes']['k']==='pending_verification','not verified');
$v=$b;$v['state']='VERIFIED';$v['proof']=['revision_match'=>true,'observed_revision'=>$b['revision']];
$r=$c::status(['k'=>$v],$plan);ck($r['all_observed_routes_verified']&&!$r['coverage_complete']&&!$r['invalidation_verified'],'partial only');
$v['proof']['observed_revision']=$a['revision'];ck(!$c::status(['k'=>$v],$plan)['all_observed_routes_verified'],'wrong proof');
ck($c::status(['k'=>$a],$plan)['routes']['k']==='awaiting_stage','await stage');
echo "QUERY_DEFINITION_ROUTE_DELIVERY: PASS 9 cases\n";

$url='https://example.test/en/';
$a['url']=$url;$b['url']=$url;
$plan=$c::plan(['k'=>$b],['k'=>$a]);
$other=['revision'=>str_repeat('c',24),'url'=>$url,'state'=>'VERIFIED','proof'=>['revision_match'=>true,'observed_revision'=>str_repeat('c',24)]];
$replacement=array_replace($b,['revision'=>str_repeat('d',24)]);
$factory=static fn($key,$intent)=>$replacement;
$rebased=$c::recover($plan,['k'=>$other],$factory);
ck($rebased['routes']['k']['prior_revision']===$other['revision'],'bind replacement');
ck($c::stage(['k'=>$other],$rebased)===['k'=>$replacement],'stage rebased revision');
ck($c::recover($rebased,['k'=>$other],$factory)===$rebased,'repeat rebase unchanged');
ck($c::recover($plan,['k'=>array_replace($other,['state'=>'VERIFY_FAILED'])],$factory)===$plan,'unverified successor');
ck($c::recover($plan,['k'=>array_replace($other,['url'=>'https://example.test/other'])],$factory)===$plan,'wrong route');
ck($c::recover($plan,[],$factory)===$plan,'missing route not evidence');
echo "QUERY_DEFINITION_SUPERSESSION: PASS 6 cases\n";

$base=$c::plan(['k'=>$b],['k'=>$a]);
$new=array_replace($b,['revision'=>str_repeat('e',24),'url'=>'https://example.test/es/']);
$expanded=$c::expand_plan($base,['k'=>$replacement,'j'=>$new],['k'=>$other]);
ck($expanded['routes']['k']===$base['routes']['k'],'prior route preserved');
ck($expanded['routes']['j']['intent']===$new,'new route included');
ck($expanded===$c::expand_plan($expanded,['k'=>$replacement,'j'=>$new],['k'=>$other]),'repeat expansion stable');
ck($c::expand_plan($expanded,[],[])===$expanded,'missing observation retains known routes');
echo "QUERY_ROUTE_EXPANSION: PASS 4 cases\n";
