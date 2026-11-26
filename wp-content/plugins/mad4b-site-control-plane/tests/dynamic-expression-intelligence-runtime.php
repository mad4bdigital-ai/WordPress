<?php
if(!defined('ABSPATH'))exit(1);
require_once dirname(__DIR__).'/includes/class-mad4b-scp-dynamic-expression-intelligence.php';
function dx_check($v,$n){if(!$v)throw new RuntimeException($n);echo 'PASS '.$n.PHP_EOL;}
$c='MAD4B_SCP_Dynamic_Expression_Intelligence';$reg=$c::registry();$m=\Elementor\Plugin::$instance->dynamic_tags;
dx_check(in_array('jet-query-count',$reg['tags'],true)&&in_array('query_results',$reg['macros'],true)&&in_array('query-has-items',$reg['conditions'],true),'native registries present');
$tag=static fn($name,$settings)=>'[elementor-tag id="fixture" name="'.$name.'" settings="'.urlencode(wp_json_encode($settings,JSON_FORCE_OBJECT)).'"]';
$r=$c::scan($tag('jet-query-count',array('query_id'=>'16')),$reg,$m);
dx_check(count($r['references'])===1&&$r['references'][0]['local_id']==='16','native tag parse reference');
$r=$c::scan($tag('jet-macros',array('macros'=>'query_results','query_id'=>'16')),$reg,$m);
dx_check(count($r['references'])===1&&isset($r['macros']['registered:query_results']),'structured macro tag reference');
$r=$c::scan('%query_results|16|ids%',$reg,$m);
dx_check(count($r['references'])===1&&$r['references'][0]['local_id']==='16','native positional query macro');
$r=$c::scan('%rel_get_items|46|child_object%',$reg,$m);
dx_check(count($r['references'])===1&&$r['references'][0]['family']==='relation','native positional relation macro');
$r=$c::scan(array('jedv_condition'=>'query-has-items','query_id'=>'16'),$reg,$m);
dx_check(count($r['references'])===1,'visibility query reference');
$r=$c::scan('%s% %unknown_placeholder%',$reg,$m);
dx_check(!$r['macros']&&$r['percent_placeholders']===2&&!$r['references'],'unknown placeholders not dependencies');
$r=$c::scan($tag('jet-query-count',array('query_id'=>'%current_id%')),$reg,$m);
dx_check(!$r['references']&&$r['unresolved_reference_count']===1,'computed reference unresolved');
$r=$c::scan('[elementor-tag invalid]',$reg,$m);
dx_check($r['opaque_count']===1&&!$r['references'],'malformed tag opaque');
$x=$c::census();if(is_wp_error($x))throw new RuntimeException($x->get_error_code());
dx_check(!$x['evaluation_performed']&&!$x['authorizing'],'census non-evaluating');
dx_check(isset($x['families']['query'],$x['families']['listing'],$x['families']['elementor_template']),'query and design coverage');
$uid=get_current_user_id();wp_set_current_user(0);try{dx_check(is_wp_error($c::census()),'anonymous denied');}finally{wp_set_current_user($uid);}
foreach($x['families'] as &$f)foreach(array('tags','macros','conditions') as $k)$f[$k]=array_sum($f[$k]);unset($f);
echo 'SUMMARY='.wp_json_encode($x).PHP_EOL;
