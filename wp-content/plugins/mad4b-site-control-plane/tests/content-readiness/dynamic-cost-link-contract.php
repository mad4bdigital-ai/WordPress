<?php
// Standalone behavioral contract; no WordPress bootstrap or database writes.
if(PHP_SAPI!=='cli'||$argc!==3)exit(2);
define('ABSPATH','/isolated/');
function add_action(...$args){}
// WordPress normally supplies these compatibility helpers; the fixture is standalone.
if (!function_exists('str_contains')) {function str_contains($haystack,$needle){return $needle==='' || strpos($haystack,$needle)!==false;}}
if (!function_exists('str_starts_with')) {function str_starts_with($haystack,$needle){return $needle==='' || strpos($haystack,$needle)===0;}}
function admin_url($path){return 'https://example.invalid/wp-admin/'.$path;}
function add_query_arg($k,$v,$url){return $url.(str_contains($url,'?')?'&':'?').rawurlencode($k).'='.rawurlencode($v);}
require $argv[1].'/includes/class-mad4b-scp-content-readiness-alerts.php';
require $argv[2].'/mad4b-generic-cost-composition-v1.php';
require $argv[2].'/mad4b-dynamic-cost-alerts-v1.php';
function check($ok,$label){if(!$ok){fwrite(STDERR,"FAIL $label\n");exit(3);}echo "PASS $label\n";}
$m=new ReflectionMethod('MAD4B_SCP_Content_Readiness_Alerts','rule_enabled_for');
if (PHP_VERSION_ID < 80100) $m->setAccessible(true);
$type='tours-and-activities';
foreach([[],['complete'=>true],['coverage_complete'=>true]] as $i=>$scope)
 check($m->invoke(null,['source'=>'mad4b-dynamic-cost-readiness'],$scope)===false,'cost preservation scope '.$i);
check($m->invoke(null,['source'=>'native','post_type'=>$type,'code'=>'origin_missing'],['post_types'=>[$type],'origin_fields'=>[$type=>'origin']])===true,'ordinary origin rule remains enabled');
check($m->invoke(null,['source'=>'mad4b-rate-planner'],[])===false,'planner remains source-scoped');
$c='MAD4B_Dynamic_Cost_Alerts_V1';
check($c::costLink(['source'=>'mad4b-dynamic-cost-readiness'])===true,'dynamic cost link');
check($c::costLink(['source'=>'mad4b-package-cost-readiness'])===true,'package cost link');
check($c::costLink(['source'=>'mad4b-rate-planner','code'=>'rate_plan_price_missing_abc'])===true,'pricing finding link');
check($c::costLink(['source'=>'unknown','code'=>'rate_plan_price_missing_abc'])===false,'unrelated source excluded');
check($c::costLink(['source'=>'mad4b-rate-planner','code'=>'rate_plan_unrelated_abc'])===false,'unrelated rate finding excluded');
$url=$c::url(57562,['currency'=>'EUR','adults'=>2,'date'=>'2027-01-03','untrusted'=>'x']);
parse_str(parse_url($url,PHP_URL_QUERY),$q);
check(($q['page']??'')==='mad4b-product-cost-review'&&($q['product_id']??'')==='57562','exact product review route');
check(($q['currency']??'')==='EUR'&&($q['adults']??'')==='2'&&($q['date']??'')==='2027-01-03','context retained');
check(!isset($q['untrusted']),'unrecognized context excluded');

function get_edit_post_link($id,$context='display'){return 'post:'.$id;}
function get_edit_term_link($id,$taxonomy){return 'term:'.$taxonomy.':'.$id;}
$link=new ReflectionMethod('MAD4B_SCP_Content_Readiness_Alerts','issue_review_url');
$mail=new ReflectionMethod('MAD4B_SCP_Content_Readiness_Alerts','suppress_board_modify_mail');
if (PHP_VERSION_ID < 80100) { $link->setAccessible(true); $mail->setAccessible(true); }
$row=['source'=>'mad4b-dynamic-cost-readiness','object_id'=>57562,'source_evidence'=>['context'=>['currency'=>'EUR','adults'=>2]]];
check(str_contains($link->invoke(null,$row,true),'product_id=57562'),'board task routes to exact cost review');
check($link->invoke(null,$row)===$link->invoke(null,$row,true),'admin and board share cost route');
check($link->invoke(null,['source'=>'mad4b-destination-term-integrity','object_id'=>7])==='term:destinations:7','destination edit route retained');
check($link->invoke(null,['source'=>'native','object_id'=>7])==='post:7','ordinary post edit route retained');
check($mail->invoke(null,$row)===true,'dynamic cost board modification mail suppressed');
check($mail->invoke(null,['source'=>'native'])===false,'ordinary board mail unchanged');
