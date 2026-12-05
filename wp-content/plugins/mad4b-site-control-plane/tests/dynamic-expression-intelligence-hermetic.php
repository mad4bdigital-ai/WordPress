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

class Fixture_Visibility_Shortcode {
 public function do_shortcode($attrs=[],$content=null){throw new RuntimeException('condition must not execute');}
}
class_alias('Fixture_Visibility_Shortcode','Jet_Engine\Modules\Dynamic_Visibility\Shortcode');
$GLOBALS['shortcode_tags']['jet_engine_condition']=[new Fixture_Visibility_Shortcode,'do_shortcode'];
$r['shortcodes'][]='jet_engine_condition';
$r['conditions'][]='query-has-not-items';
$yes='[jet_engine_condition jedv_condition="query-has-items" query_id="51"]';
$no='[jet_engine_condition query_id=52 jedv_type=hide jedv_condition=query-has-not-items]';
$v=$c::scan(['content'=>$yes.' '.$no],$r);
check(array_column($v['references'],'local_id')===['51','52'],'native condition shortcodes expose literal query candidates');
check($v['references'][0]['path']!==$v['references'][1]['path']&&$v['opaque_count']===2,'condition references retain occurrence and runtime uncertainty');
foreach(['['.$yes.']','[jet_engine_condition jedv_condition=query-has-items query_id=51 query_id=52]','[jet_engine_condition jedv_condition=query-has-items query_id=51 _parse_attrs=query_id]','[jet_engine_condition jedv_condition=custom-condition query_id=51]','[jet_engine_condition jedv_condition=query-has-items query_id=051]','[jet_engine_condition jedv_condition=query-has-items query_id=999999999999999999999999999]'] as $invalid)
 check(!$c::scan($invalid,$r)['references'],'unsupported condition shortcode remains unqualified');
$GLOBALS['shortcode_tags']['jet_engine_condition']=static function(){throw new RuntimeException('foreign callback');};
check(!$c::scan($yes,$r)['references'],'foreign shortcode owner not interpreted');
unset($GLOBALS['shortcode_tags']['jet_engine_condition']);
check(!$c::scan($yes,$r)['references'],'absent shortcode owner not interpreted');

class Jet_Engine_Shortcodes {
 public function base_shortcode($a=[]){throw new RuntimeException('shortcode execution forbidden');}
 public function data_shortcode($a=[]){throw new RuntimeException('shortcode execution forbidden');}
}
function jet_engine(){return $GLOBALS['fixture_engine'];}
$GLOBALS['fixture_engine']=(object)['options_pages'=>(object)['data'=>new class {
 public function get_raw(){return [
 ['id'=>7,'slug'=>'company-options','meta_fields'=>serialize([
 ['name'=>'phone','type'=>'text','object_type'=>'field','default'=>'not exported'],
 ['name'=>'duplicate','type'=>'text','object_type'=>'field'],
 ['name'=>'duplicate','type'=>'number','object_type'=>'field'],
 ['name'=>'section','type'=>'html','object_type'=>'html'],
 ['name'=>'rows','type'=>'repeater','object_type'=>'field','repeater-fields'=>[['name'=>'child','type'=>'text','object_type'=>'field']]],
])],['id'=>8,'slug'=>'ambiguous'],['id'=>9,'slug'=>'ambiguous'],
 ['id'=>10,'slug'=>'other-options'],['id'=>10,'slug'=>'conflict-options'],
 ];}
}]];
$owner=new Jet_Engine_Shortcodes;
$GLOBALS['shortcode_tags']['jet_engine']=[$owner,'base_shortcode'];
$GLOBALS['shortcode_tags']['jet_engine_data']=[$owner,'data_shortcode'];
$r=$c::registry();
check($r['option_page_ids']===['company-options'=>'7'],'native option page registry excludes duplicate slug or ID');
$base='[jet_engine component=option page=company-options field=phone]';
$data='[jet_engine_data dynamic_field_source=options_page dynamic_field_option="company-options::phone"]';
$v=$c::scan([$base,$data],$r);
check(array_column($v['references'],'family')===['options_page','options_page']&&array_column($v['references'],'local_id')===['7','7'],'both native shortcode contracts bind exact option page definition');
check($v['opaque_count']===2,'field and runtime effect remain unverified');
foreach(['[jet_engine component=meta_field page=company-options field=phone]','[jet_engine component=option page=ambiguous field=phone]','[jet_engine component=option page=missing field=phone]','[jet_engine component=option page=company-options page=ambiguous field=phone]','[jet_engine_data dynamic_field_source=options_page dynamic_field_option=company-options::phone::extra]','[jet_engine_data dynamic_field_source=meta dynamic_field_option=company-options::phone]'] as $invalid)
 check(!$c::scan($invalid,$r)['references'],'unqualified option selector remains unresolved');
$GLOBALS['shortcode_tags']['jet_engine']=[$owner,'data_shortcode'];
check(!$c::scan($base,$r)['references'],'incorrect native method not qualified');

$GLOBALS['shortcode_tags']['jet_engine']=[$owner,'base_shortcode'];
$r=$c::registry();
check(($r['option_page_fields']['7']['phone']??null)==='text'&&($r['option_page_fields']['7']['rows']??null)==='repeater','native field names and types observed');
check(!isset($r['option_page_fields']['7']['duplicate'],$r['option_page_fields']['7']['section'],$r['option_page_fields']['7']['child'])&&!str_contains(serialize($r),'not exported'),'ambiguous and non-top-level fields not certified; no default values exported');
$v=$c::scan([$base,$data],$r);
check(array_column($v['references'],'field_state')===['definition_matched','definition_matched']&&array_column($v['references'],'field_type')===['text','text'],'both shortcodes retain field definition evidence');
$v=$c::scan('[jet_engine component=option page=company-options field=missing]',$r);
check(count($v['references'])===1&&$v['references'][0]['field_state']==='unresolved'&&$v['unresolved_reference_count']===1,'missing field preserves page candidate but remains unresolved');
$r['tags'][]='jet-options-page';
$optionTag='[elementor-tag id="option" name="jet-options-page" settings="x"]';
$optionManager=new class {
 public function tag_text_to_tag_data($s){return ['name'=>'jet-options-page','settings'=>['option_field'=>'company-options::phone']];}
};
$v=$c::scan($optionTag,$r,$optionManager);
check(count($v['references'])===1&&$v['references'][0]['family']==='options_page'&&$v['references'][0]['local_id']==='7'&&$v['references'][0]['field_type']==='text','registered dynamic option tag uses same field definition contract');
$v=$c::scan($optionTag,array_replace($r,['tags'=>[]]),$optionManager);
check(!$v['references'],'unregistered option tag not interpreted');

$GLOBALS['fixture_engine']->options_pages->data=new class {
 public function get_raw(){
  $field=[['name'=>'label','type'=>'text','object_type'=>'field']];
  $rows=[];
  foreach([
    'grouped'=>['storage_type'=>'default'],
    'prefixed'=>['storage_type'=>'separate','option_prefix'=>true],
    'unprefixed'=>['storage_type'=>'separate','option_prefix'=>false],
    'unknown'=>['storage_type'=>'external'],
    'missing-prefix'=>['storage_type'=>'separate'],
    'malformed'=>null
  ] as $slug=>$args){
   $rows[]=['id'=>count($rows)+1,'slug'=>$slug,'args'=>serialize($args),'meta_fields'=>serialize($field)];
  }
  return $rows;
 }
};
$r=$c::registry();
$expected=['grouped'=>'options_default','prefixed'=>'options_separate_prefixed','unprefixed'=>'options_separate_unprefixed','unknown'=>'unresolved','missing-prefix'=>'unresolved','malformed'=>'unresolved'];
foreach($expected as $slug=>$mode){
 $v=$c::scan('[jet_engine component=option page='.$slug.' field=label]',$r);
 check(count($v['references'])===1&&($v['references'][0]['storage_mode_candidate']??null)===$mode&&($v['references'][0]['storage_verified']??true)===false,'saved storage mode candidate '.$slug);
}
$v=$c::scan('[jet_engine component=option page=grouped field=missing]',$r);
check(($v['references'][0]['storage_mode_candidate']??null)==='unresolved','missing field cannot qualify storage candidate');
