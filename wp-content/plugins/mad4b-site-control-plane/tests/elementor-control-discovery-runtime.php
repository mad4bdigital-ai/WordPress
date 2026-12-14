<?php
define('ABSPATH',__DIR__);
require dirname(__DIR__).'/includes/class-mad4b-scp-elementor-control-discovery.php';
function ck($ok,$label){if(!$ok)throw new RuntimeException($label);echo "PASS ".$label.PHP_EOL;}
$c=MAD4B_SCP_Elementor_Control_Discovery::class;
$legacy=new class {function get_controls(){return ['title'=>['type'=>'text'],'gap_mobile'=>['responsive'=>['max'=>'mobile']]];}};
ck(count($c::definitions($legacy))===2,'legacy combined controls unchanged');
$provider=new class {
 function get_controls(){return ['title'=>['type'=>'text'],'duplicate'=>['type'=>'number'],'invalid'=>false];}
 function get_stack(){return ['controls'=>['title'=>['type'=>'text']], 'style_controls'=>['align'=>['type'=>'choose','is_responsive'=>true],'restricted'=>['type'=>'choose','is_responsive'=>true,'responsive'=>['devices'=>['tablet']]],'duplicate'=>['type'=>'color'],'color'=>['type'=>'color']]];}
};
$d=$c::definitions($provider);
ck(isset($d['title'],$d['align'],$d['color'])&&!isset($d['invalid']),'native split registry including inactive style definitions');
ck($d['duplicate']['type']==='number','canonical provider control precedence');
ck($c::responsive($d['align'])&&$c::responsive(['responsive'=>['max'=>'tablet']])&&!$c::responsive($d['title']),'modern and legacy responsive metadata');
$e=$c::observed_storage($d,['align_mobile','align_mobile_extra','align_bad','title_mobile','restricted_mobile','restricted_tablet','align_mobile_mobile'],['mobile','tablet']);
ck(($e['align_mobile']['mad4b_observed_storage_base']??null)==='align'&&$e['align_mobile']['mad4b_observed_storage_device']==='mobile','observed modern storage key');
ck(!isset($e['align_mobile_extra'])&&!isset($e['align_bad'])&&!isset($e['title_mobile'])&&!isset($e['align_mobile_mobile']),'unknown and recursive aliases refused');
ck(!isset($e['restricted_mobile'])&&isset($e['restricted_tablet']),'native device restriction retained');
ck($c::observed_storage($d,['align_mobile'],[])===$d,'missing breakpoint evidence does not invent alias');
ck($c::observed_storage($d+['align_mobile'=>['type'=>'exact']],['align_mobile'],['mobile'])['align_mobile']['type']==='exact','explicit native definition wins');
ck($c::definitions(null)===[],'missing provider stays unknown');

class Fixture_Elementor_Plugin {public static $instance;}
class_alias('Fixture_Elementor_Plugin','Elementor\\Plugin');
Fixture_Elementor_Plugin::$instance=(object)['widgets_manager'=>new class($provider){
 private $provider;function __construct($p){$this->provider=$p;}
 function get_widget_types(){return ['fixture'=>$this->provider];}
},'elements_manager'=>new class {function get_element_types(){return [];} }];
function current_user_can($cap){return $cap==='manage_options';}
function jet_engine(){return (object)['listings'=>(object)['post_type'=>new stdClass()]];}
require dirname(__DIR__).'/includes/adapters/class-mad4b-scp-listing-intelligence.php';
$schema=MAD4B_SCP_Listing_Intelligence::widget_schema(['widget_type'=>'fixture']);
ck(isset($schema['controls']['color'],$schema['controls']['align'])&&$schema['controls']['align']['responsive']&&!$schema['write_qualified'],'listing schema discovers split style and modern responsive controls without authority');

class WP_Error {
 public $code;
 public function __construct($code,$message){$this->code=$code;}
}
$listing=MAD4B_SCP_Listing_Intelligence::class;
$original=Fixture_Elementor_Plugin::$instance;
Fixture_Elementor_Plugin::$instance=null;
ck($listing::widget_schema(['widget_type'=>'fixture']) instanceof WP_Error,'uninitialized Elementor instance returns explicit error');
Fixture_Elementor_Plugin::$instance=(object)['widgets_manager'=>new class {function get_widget_types(){return false;}}];
ck($listing::widget_schema(['widget_type'=>'fixture']) instanceof WP_Error,'invalid widget registry returns explicit error');
Fixture_Elementor_Plugin::$instance=(object)['widgets_manager'=>new class {function get_widget_types(){throw new RuntimeException('fixture unavailable');}}];
ck($listing::widget_schema(['widget_type'=>'fixture']) instanceof WP_Error,'provider exception returns explicit error');
Fixture_Elementor_Plugin::$instance=(object)['widgets_manager'=>$original->widgets_manager];
ck($listing::widget_schema(['widget_type'=>'unknown']) instanceof WP_Error,'missing element manager returns explicit error');
ck($listing::widget_schema(['widget_type'=>'fixture'])===$schema,'known widget remains available without element manager');
Fixture_Elementor_Plugin::$instance=(object)['widgets_manager'=>new class {function get_widget_types(){return [];}},'elements_manager'=>new class($provider){
 private $provider;function __construct($p){$this->provider=$p;}
 function get_element_types(){return ['container'=>$this->provider];}
}];
$structural=$listing::widget_schema(['widget_type'=>'container']);
ck($structural['kind']==='structural_element'&&isset($structural['controls']['align'])&&!$structural['write_qualified'],'structural element still uses native controls');
Fixture_Elementor_Plugin::$instance=(object)['widgets_manager'=>new class {function get_widget_types(){return ['broken'=>new class {function get_controls(){throw new RuntimeException('fixture unavailable');}}];}}];
ck($listing::widget_schema(['widget_type'=>'broken']) instanceof WP_Error,'control definition exception returns explicit error');
Fixture_Elementor_Plugin::$instance=$original;

// Exercise real adapter planner, including structural native controls. No write stub exists.
class MAD4B_SCP_Adapter_Base {}
// Existing fixture capability callback accepts only manage_options. Its edit_post
// denial is retained; validate native identity/definition extraction directly.
require dirname(__DIR__).'/includes/adapters/class-mad4b-scp-elementor-adapter.php';
$adapter=new MAD4B_SCP_Elementor_Adapter();
$target=new ReflectionMethod($adapter,'widget_target');
$nodes=[['id'=>'outer','elType'=>'container','settings'=>['padding'=>['unit'=>'px','top'=>'16']],'elements'=>[['id'=>'faq','elType'=>'widget','widgetType'=>'nested-accordion','settings'=>['__dynamic__'=>['title'=>'source']],'elements'=>[]]]]];
ck($target->invoke($adapter,$nodes,'outer') instanceof WP_Error,'structural target remains denied on existing write path');
$struct=$target->invoke($adapter,$nodes,'outer',true);
ck($struct['widget_type']===''&&$struct['el_type']==='container','native container is discoverable for read plan');
ck($target->invoke($adapter,array_merge($nodes,$nodes),'outer',true) instanceof WP_Error,'duplicate structural target denied');
$nested=$target->invoke($adapter,$nodes,'faq',true);
ck($nested['widget_type']==='nested-accordion'&&isset($nested['settings']['__dynamic__']['title']),'FAQ native dynamic binding remains intact');
$native=new ReflectionMethod($adapter,'native_control_definitions');
Fixture_Elementor_Plugin::$instance=(object)['widgets_manager'=>new class($provider){private $p;function __construct($p){$this->p=$p;}function get_widget_types($name){return $name==='nested-accordion'?$this->p:null;}},'elements_manager'=>new class($provider){private $p;function __construct($p){$this->p=$p;}function get_element_types($name){return $name==='container'?$this->p:null;}}];
ck(isset($native->invoke($adapter,'','container')['align']),'container native style controls discovered');
ck(isset($native->invoke($adapter,'nested-accordion','widget')['color']),'FAQ native accordion style controls discovered');
ck($native->invoke($adapter,'','unknown')===[],'unknown element controls denied');
Fixture_Elementor_Plugin::$instance=$original;
