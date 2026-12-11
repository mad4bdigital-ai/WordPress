<?php
define('ABSPATH',__DIR__);
function add_filter(...$args){}
require dirname(__DIR__).'/wp-content/plugins/mad4b-site-control-plane/includes/class-mad4b-scp-native-presentation-adapters.php';
require dirname(__DIR__).'/wp-content/plugins/mad4b-experience/src/presentation/modules/378-mad4b-native-nested-tabs.php';
function shortcode_parse_atts($raw){return json_decode(rawurldecode($raw),true);}
function check($ok,$name){if(!$ok)throw new RuntimeException($name);}
set_error_handler(static function($n,$s,$f,$l){throw new ErrorException($s,0,$n,$f,$l);});
class FixturePage {
 public array $meta_box=[
  ['name'=>'tab','object_type'=>'tab'],
  ['name'=>'caption','type'=>'text'],
  ['name'=>'endpoint','object_type'=>'endpoint'],
  ['name'=>'image','type'=>'media'],
  ['name'=>'duplicate','type'=>'text'],
  ['name'=>'duplicate','type'=>'number'],
  ['name'=>'shadow','type'=>'text'],
  ['name'=>'shadow','object_type'=>'tab'],
  ['object_type'=>'endpoint'],
 ];
 public function get_field_type_by_name($key){throw new LogicException('raw schema should avoid unsafe pluck');}
}
$p=new FixturePage;
$a='MAD4B_SCP_Native_Presentation_Adapters';
foreach(['caption'=>'text','image'=>'media','duplicate'=>'number','tab'=>null,'endpoint'=>null,'shadow'=>null,'absent'=>null,''=>null] as $k=>$v)check($a::option_field_type($p,$k)===$v,$k);
$opaque=new class {function get_field_type_by_name($key){return $key==='caption'?'text':null;}};
check($a::option_field_type($opaque,'caption')==='text','opaque provider compatibility');
check($a::option_field_type($opaque,'missing')===null,'opaque missing');
check($a::option_field_type(null,'caption')===null,'missing page');
$tag=static function($key){return '[elementor-tag '.rawurlencode(json_encode(['name'=>'jet-options-page','settings'=>rawurlencode(json_encode(['option_field'=>'fixture::'.$key]))])).']';};
$doc=[['__dynamic__'=>['title'=>$tag('caption'),'photo'=>$tag('image'),'invalid'=>$tag('tab')]]];
check(MAD4B_Native_Nested_Tabs_Presentation::document_dependency_keys($doc,['fixture'=>$p])===['option_page:fixture'],'valid dependency');
check(MAD4B_Native_Nested_Tabs_Presentation::document_dependency_keys([['__dynamic__'=>['title'=>$tag('tab')]]],['fixture'=>$p])===[],'layout not a field');
// Exercise the actual visibility consumer as well as the shared lookup.
class FixtureElementorPlugin {public static $instance;}
class_alias(FixtureElementorPlugin::class,'Elementor\Plugin');
FixtureElementorPlugin::$instance=(object)['dynamic_tags'=>new class {
 public function get_tags(){return ['jet-options-page'=>true];}
}];
$GLOBALS['fixture_engine']=(object)['options_pages'=>(object)['registered_pages'=>['fixture'=>$p]]];
function jet_engine(){return $GLOBALS['fixture_engine'];}
$predicate=new ReflectionMethod($a,'registered_option_predicate');
foreach(['caption'=>true,'image'=>false,'tab'=>false,'endpoint'=>false,'shadow'=>false,'duplicate'=>false,'absent'=>false] as $key=>$expected){
 check($predicate->invoke(null,$tag($key))===$expected,'visibility '.$key);
}
check($predicate->invoke(null,'invalid')===false,'visibility malformed tag');
$GLOBALS['fixture_engine']->options_pages->registered_pages=[];
check($predicate->invoke(null,$tag('caption'))===false,'unregistered page stays unknown');
echo "PASS 22 typed option field, dependency and visibility cases\n";
