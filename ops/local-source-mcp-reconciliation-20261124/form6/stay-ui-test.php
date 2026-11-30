<?php
define('ABSPATH','/test/'); function absint($x){return abs((int)$x);} require $argv[1];
function ck($v,$s){if(!$v)throw new RuntimeException($s);echo "PASS $s\n";}
$f='shared_form6_stay_ui_contract_v1';$s=['properties'=>[9,9],'price_policy'=>'inquiry','nights'=>0];
$r=$f('simple_or',$s);ck($r['property_selector']==='rate_owned'&&$r['detail_controls']==='none','sole inquiry property review only');
$r=$f('simple_or',array_replace($s,['properties'=>[9,10]]));ck($r['property_selector']==='traveler'&&$r['detail_controls']==='verified_catalog_only','multiple properties require verified options');
$r=$f('simple_or',array_replace($s,['nights'=>3]));ck($r['detail_controls']==='verified_catalog_only','paid nights require catalog');
$r=$f('fixed',$s);ck($r['detail_controls']==='verified_catalog_only','other modes require catalog');
$r=$f('simple_or',['properties'=>[]]);ck($r['property_selector']==='none','missing property not fabricated');
