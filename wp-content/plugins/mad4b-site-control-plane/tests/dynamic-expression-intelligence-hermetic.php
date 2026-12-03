<?php
/** Source-only expression inspection; no WordPress, renderer or shortcode invocation. */
define('ABSPATH',__DIR__);
require __DIR__.'/../includes/class-mad4b-scp-dynamic-expression-intelligence.php';
function check($ok,$label){if(!$ok)throw new RuntimeException($label);echo "PASS ".$label.PHP_EOL;}
$c='MAD4B_SCP_Dynamic_Expression_Intelligence';
$GLOBALS['shortcode_tags']=['native_example'=>static function(){throw new RuntimeException('callback executed');}];
$r=$c::registry();
check($r['shortcodes']===['native_example'],'registered shortcode identity only');
$r['conditions']=['query-has-items','custom-condition'];
$r['tags']=['jet-query-count','jet-macros'];
$r['macros']=['query_results'];
$r['macro_args']=['query_results'=>['query_id']];
$v=$c::scan('[native_example id="42"] [unknown id="42"]',$r);
check($v['shortcodes']===['registered:native_example'=>1,'unregistered:unknown'=>1]&&$v['opaque_count']===2&&!$v['references'],'shortcode parameters remain opaque');
$v=$c::scan(['jedv_condition'=>'custom-condition','query_id'=>'42'],$r);
check($v['opaque_count']===1&&!$v['references'],'custom condition not guessed');
$v=$c::scan(['jedv_condition'=>'query-has-items','query_id'=>'42'],$r);
check(count($v['references'])===1&&$v['references'][0]['local_id']==='42','typed native condition');
$v=$c::scan('%unknown|42% %placeholder%',$r);
check($v['opaque_count']===1&&$v['percent_placeholders']===2&&!$v['references'],'unknown parameterized macro remains opaque');
$tag='[elementor-tag id="test" name="jet-query-count" settings="x"]';
$manager=new class{function tag_text_to_tag_data($s){return ['name'=>'jet-query-count','settings'=>['query_id'=>'42']];}};
$v=$c::scan($tag,$r,$manager);
check(count($v['references'])===1&&$v['references'][0]['local_id']==='42','native parser returns literal reference');
$bad=new class{function tag_text_to_tag_data($s){throw new RuntimeException('provider failure');}};
$v=$c::scan($tag,$r,$bad);
check($v['opaque_count']===1&&!$v['references'],'throwing parser remains unresolved');
$v=$c::scan($tag,$r,new stdClass);
check($v['opaque_count']===1&&!$v['references'],'missing parser remains unresolved');

$tag2='[elementor-tag id="other" name="jet-query-count" settings="y"]';
$compositeManager=new class {
 public $calls=0;
 public function tag_text_to_tag_data($s){++$this->calls;return ['name'=>'jet-query-count','settings'=>['query_id'=>str_contains($s,'settings="x"')?'42':'43']];}
};
$v=$c::scan(['nested'=>['html'=>'Before '.$tag.' / '.$tag2.' %query_results|44|ids% [native_example id="45"]']],$r,$compositeManager);
check(array_column($v['references'],'local_id')===['42','43','44']&&$compositeManager->calls===2,'composite dynamic tags and macro independently observed');
check($v['references'][0]['path']!==$v['references'][1]['path'],'composite occurrences retain distinct paths');
check($v['shortcodes']===['registered:native_example'=>1]&&$v['opaque_count']===1,'adjacent shortcode remains opaque and unevaluated');
$v=$c::scan($tag,$r,$compositeManager);
check($v['references'][0]['path']===['tag_settings','query_id'],'standalone native tag path remains compatible');
$v=$c::scan('['.$tag.']',$r,$compositeManager);
check(!$v['references']&&$v['opaque_count']===1,'escaped dynamic tag not interpreted as a reference');
$v=$c::scan('Before '.$tag.' after [elementor-tag invalid]',$r,$compositeManager);
check(array_column($v['references'],'local_id')===['42']&&$v['opaque_count']===1,'malformed sibling stays opaque without hiding valid tag');
$v=$c::scan('Before '.$tag.' %query_results|44|ids%',$r);
check(array_column($v['references'],'local_id')===['44']&&$v['opaque_count']===1,'missing tag parser does not hide adjacent macro');
