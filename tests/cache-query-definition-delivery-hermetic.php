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
