<?php
namespace Elementor {
 class Plugin {public static $instance;}
}
namespace {
 define('ABSPATH',__DIR__);
 require dirname(__DIR__).'/wp-content/plugins/mad4b-site-control-plane/includes/class-mad4b-scp-presentation-integrity.php';
 function did_action($h){return 1;}
 function is_admin(){return false;}
 function apply_filters($hook,$value,...$args){return MAD4B_SCP_Native_Presentation_Adapters::adapters($value);}
 function check($ok,$name){if(!$ok)throw new RuntimeException($name);}
 class Point {
  function __construct(private int $v,private string $dir){}
  function get_value(){return $this->v;}
  function get_direction(){return $this->dir;}
 }
 class Breakpoints {
  function get_active_breakpoints(){return ['mobile'=>new Point(700,'max'),'custom'=>new Point(1100,'max'),'wide'=>new Point(1800,'min')];}
  function get_active_devices_list(){return ['mobile','custom','desktop','wide'];}
  function get_device_min_breakpoint($name){return ['mobile'=>320,'custom'=>701,'wide'=>1800][$name];}
  function get_desktop_min_point(){return 1101;}
 }
 class Element {
  function __construct(public array $settings,public array $children=[]){}
  function get_children(){return $this->children;}
  function get_controls(){
   $out=[];
   foreach(['mobile','custom','desktop','wide'] as $name)$out['hide_'.$name]=['type'=>'switcher','prefix_class'=>'elementor-','return_value'=>'hidden-'.$name,'default'=>''];
   return $out;
  }
  function get_settings_for_display(){return $this->settings;}
 }
 \Elementor\Plugin::$instance=(object)['breakpoints'=>new Breakpoints];
 $points=['mobile'=>['value'=>700,'direction'=>'max'],'custom'=>['value'=>1100,'direction'=>'max'],'wide'=>['value'=>1800,'direction'=>'min']];
 $element=new Element(['hide_custom'=>'hidden-custom','hide_wide'=>'hidden-wide']);
 $component=['component_key'=>'element','provider'=>'elementor_native_responsive','binding'=>['element_instance'=>$element]];
 $context=['context_digest'=>'ctx','complete'=>true,'breakpoints_complete'=>true,'breakpoints'=>$points,'viewport'=>['width'=>700,'height'=>900]];
 $c='MAD4B_SCP_Presentation_Runtime_Behavior';
 foreach([[320,'mobile','allow'],[700,'mobile','allow'],[701,'custom','deny'],[1100,'custom','deny'],[1101,'desktop','allow'],[1799,'desktop','allow'],[1800,'wide','deny']] as [$w,$device,$gate]){
  $context['viewport']['width']=$w;
  $r=$c::resolve($component,$context);
  check($r['gate_complete']&&$r['device']===$device&&$r['visibility_gate']===$gate,'native range '.$w);
 }
 $context['viewport']['width']=701;
 $layer=['mandatory'=>true,'provider'=>'elementor_native_responsive','binding'=>['element_instance'=>$element]];
 $actual=['component_key'=>'element','context_digest'=>'ctx','complete'=>true,'lifecycle'=>'settled','visible'=>false];
 $r=MAD4B_SCP_Presentation_Integrity_V1::evaluate_runtime_behavior(['component_key'=>'element','visibility_layers'=>[$layer]],$context,$actual);
 check($r['result']['classification']==='RESPONSIVE_HIDDEN','native hidden verified');
 $actual['visible']=true;
 $r=MAD4B_SCP_Presentation_Integrity_V1::evaluate_runtime_behavior(['component_key'=>'element','visibility_layers'=>[$layer]],$context,$actual);
 check($r['result']['classification']==='UNEXPECTED_VISIBLE','unexpected visible');
 $element->settings['hide_custom']='yes';
 check(!$c::resolve($component,$context)['gate_complete'],'unsupported authored setting');
 $element->settings['hide_custom']='hidden-custom';
 $context['breakpoints']['custom']['value']=1200;
 check(!$c::resolve($component,$context)['gate_complete'],'stale context');
 $context['breakpoints']=$points;$context['viewport']['width']=701;
 $leaf=new Element([]);$parent=new Element(['hide_custom'=>'hidden-custom'],[$leaf]);$root=new Element([],[$parent]);
 $component=['component_key'=>'element','binding'=>['element_instance'=>$leaf],'native_element_lineage'=>[$root,$parent,$leaf]];
 $actual['visible']=false;
 $r=MAD4B_SCP_Presentation_Integrity_V1::evaluate_runtime_behavior($component,$context,$actual);
 check($r['result']['classification']==='RESPONSIVE_HIDDEN','hidden parent inherited');
 $actual['visible']=true;
 $r=MAD4B_SCP_Presentation_Integrity_V1::evaluate_runtime_behavior($component,$context,$actual);
 check($r['result']['classification']==='UNEXPECTED_VISIBLE','child visible through hidden parent');
 $unrelated=new Element(['hide_custom'=>'hidden-custom'],[]);
 $component['native_element_lineage']=[$unrelated,$leaf];
 check(MAD4B_SCP_Presentation_Integrity_V1::evaluate_runtime_behavior($component,$context,$actual)['result']['classification']==='UNRESOLVED','unrelated ancestor rejected');
 $component['native_element_lineage']=[$root,$parent,new Element([])];
 check(MAD4B_SCP_Presentation_Integrity_V1::evaluate_runtime_behavior($component,$context,$actual)['result']['classification']==='UNRESOLVED','other instance rejected');
 echo "PRESENTATION_RESPONSIVE_ADAPTER: PASS native ranges, authored switchers, boundary, comparison and stale context\n";
}
