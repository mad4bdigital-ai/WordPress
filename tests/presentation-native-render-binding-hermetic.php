<?php
namespace Elementor {
 class Plugin {public static $instance;}
}
namespace Jet_Engine\Modules\Dynamic_Visibility {
 class Elementor_Integration {
  public function before_element_render($element){
   return \MAD4B_SCP_Native_Render_Binding::observe_condition_input(['value'=>'private-fixture-operand']);
  }
 }
}
namespace {
 define('ABSPATH',__DIR__);
 require dirname(__DIR__).'/wp-content/plugins/mad4b-site-control-plane/includes/class-mad4b-scp-presentation-integrity.php';
 require dirname(__DIR__).'/wp-content/plugins/mad4b-site-control-plane/includes/class-mad4b-scp-native-render-binding.php';
 function wp_json_encode($v){return json_encode($v);}
 function get_post_meta($id,$key,$single){return json_encode($GLOBALS['documents'][$id]??[]);}
 function is_admin(){return false;}
 function is_preview(){return false;}
 function is_feed(){return false;}
 function is_user_logged_in(){return false;}
 function add_action($hook,$callback,$priority){$GLOBALS['hooks'][$hook]=$callback;}
 function add_filter($hook,$callback,$priority,$args){
  $GLOBALS['hooks'][$hook]=$callback;
  if(!isset($GLOBALS['wp_filter'][$hook]))$GLOBALS['wp_filter'][$hook]=(object)['callbacks'=>[]];
  $GLOBALS['wp_filter'][$hook]->callbacks[$priority][]=['function'=>$callback];
  ksort($GLOBALS['wp_filter'][$hook]->callbacks,SORT_NUMERIC);
 }
 function current_filter(){return $GLOBALS['fixture_current_filter']??'elementor/frontend/widget/should_render';}
 function check($ok,$name){if(!$ok)throw new RuntimeException($name);}
 class Doc {
  public function __construct(public int $id){}
  public function get_main_id(){return $this->id;}
  public function get_post(){return (object)['ID'=>$this->id,'post_status'=>'publish'];}
 }
 class Manager {
  public $doc;
  public function get_current(){return $this->doc;}
 }
 class Element {
  public array $attrs=[];
  public function __construct(public array $data){}
  public function get_id(){return $this->data['id'];}
  public function get_data($key){return $this->data[$key]??null;}
  public function add_render_attribute($wrapper,$key,$value,$overwrite){$this->attrs[$key]=$value;}
  public function remove_render_attribute($wrapper,$key){unset($this->attrs[$key]);}
 }
 class Jet_Engine_Render_Dynamic_Field {
  public bool $show_field=true;
  public bool $show_fallback=false;
 }
 class FieldWidget extends Element {
  public function render($renderer){MAD4B_SCP_Native_Render_Binding::observe_field_output($renderer);}
 }
 $leaf=['id'=>'same','elType'=>'widget','widgetType'=>'heading','settings'=>['title'=>'one']];
 $other=array_replace($leaf,['settings'=>['title'=>'two']]);
 $first=['id'=>'parent1','elType'=>'container','settings'=>[],'elements'=>[$leaf]];
 $second=['id'=>'parent2','elType'=>'container','settings'=>[],'elements'=>[$other]];
 $GLOBALS['documents']=[42=>[$first,$second],43=>[$leaf,$leaf]];
 $manager=new Manager;$manager->doc=new Doc(42);\Elementor\Plugin::$instance=(object)['documents'=>$manager];
 $c='MAD4B_SCP_Native_Render_Binding';
 $c::register();
 check(isset($GLOBALS['hooks']['elementor/frontend/before_render'],$GLOBALS['hooks']['elementor/frontend/after_render']),'native hooks registered');
 $a=new Element($first);$b=new Element($second);$one=new Element($leaf);$two=new Element($other);
 $c::before($a);$c::before($one);$c::after($one);$c::after($a);
 $c::before($b);$c::before($two);$c::after($two);$c::after($b);
 $rows=MAD4B_SCP_Presentation_Integrity_V1::document_components(42,[$first,$second])['components'];
 check($one->attrs['data-mad4b-component-key']===$rows[1]['component_key'],'first native parent identity');
 check($two->attrs['data-mad4b-component-key']===$rows[3]['component_key'],'same id other parent identity');
 check($one->attrs['data-mad4b-definition-digest']!==$two->attrs['data-mad4b-definition-digest'],'separate revisions');
 $c::before($a);$one->data['settings']['title']='changed';$c::before($one);$c::after($one);$c::after($a);
 check(!$one->attrs,'changed settings clear old identity');
 $one->data=$leaf;$c::before($one);$c::after($one);
 check(!$one->attrs,'missing native parent cannot bind');
 $manager->doc=new Doc(43);$c::before($one);$c::after($one);
 check(!$one->attrs,'ambiguous duplicate sibling cannot bind');
 check(!str_contains(json_encode($two->attrs),'two'),'only digests in render attributes');
 $manager->doc=new Doc(42);
 $c::before($a);$c::before($one);
 check($c::observe_decision(true,$one)===true,'native allow unmodified');
 $c::after($one);
 $GLOBALS['fixture_current_filter']='elementor/frontend/container/should_render';
 check($c::observe_decision(false,$a)===false,'native deny unmodified');
 $c::after($a);
 $decision=$c::decision_snapshot();
 $last=array_slice($decision['rows'],-2);
 check($last[0]['decision']==='deny'&&$last[1]['decision']==='allow'&&$last[1]['parent_attempt']===$last[0]['attempt'],'actual native gate and parent receipt');
 $c::before($a);
 $GLOBALS['wp_filter']['elementor/frontend/container/should_render']->callbacks[PHP_INT_MAX][]=['function'=>'later_callback'];
 check($c::observe_decision(false,$a)===false,'later callback does not alter result');
 $c::after($a);
 $decision=$c::decision_snapshot();
 check(end($decision['rows'])['decision']==='unknown','later filter means nonfinal evidence');
 $GLOBALS['fixture_current_filter']='elementor/frontend/widget/should_render';
 $c::before($a);$c::before($one);
 $GLOBALS['wp_filter']['elementor/frontend/widget/should_render']->callbacks[100]=[['function'=>'__return_false']];
 ksort($GLOBALS['wp_filter']['elementor/frontend/widget/should_render']->callbacks,SORT_NUMERIC);
 $integration=new \Jet_Engine\Modules\Dynamic_Visibility\Elementor_Integration;
 check($integration->before_element_render($one)===['value'=>'private-fixture-operand'],'actual condition args unchanged');
 $integration->before_element_render($two);
 check($c::observe_input(true,$one)===true,'input allow unchanged');
 check($c::observe_decision(false,$one)===false,'final deny unchanged');
 $c::after($one);$c::after($a);
 $snapshot=$c::decision_snapshot();$last=end($snapshot['rows']);
 check($last['input_gate']==='allow'&&$last['decision']==='deny'&&$last['condition_calls']===1&&
  $last['guard']==='shared_false_guard_present','native gate transition and exact condition owner');
 check(!str_contains(json_encode($snapshot),'private-fixture-operand'),'no private operands serialized');
 $unique=['id'=>'unique','elType'=>'widget','widgetType'=>'heading','settings'=>['title'=>'detached']];
 $GLOBALS['documents'][44]=[['id'=>'p44','elType'=>'container','settings'=>[],'elements'=>[$unique]]];
 $manager->doc=new Doc(44);$detached=new Element($unique);
 $c::before($detached);$c::observe_input(true,$detached);$c::observe_decision(false,$detached);$c::after($detached);
 $snapshot=$c::decision_snapshot();$last=end($snapshot['rows']);
 check($last['element_id']==='unique'&&$last['decision']==='deny'&&!$last['lineage_complete']&&$last['parent_attempt']===null,'detached unique authored decision does not invent parent lineage');
 $field=['id'=>'field','elType'=>'widget','widgetType'=>'jet-listing-dynamic-field','settings'=>[]];
 $GLOBALS['documents'][45]=[$field];
 $manager->doc=new Doc(45);$widget=new FieldWidget($field);$foreign=new FieldWidget($field);
 foreach([[false,false,'empty_suppressed'],[true,true,'fallback_selected'],[true,false,'primary_selected']] as [$show,$fallback,$expected]){
  $renderer=new Jet_Engine_Render_Dynamic_Field;$renderer->show_field=$show;$renderer->show_fallback=$fallback;
  $c::before($widget);
  $foreign->render($renderer);
  $widget->render($renderer);
  $c::observe_input(true,$widget);$c::observe_decision(true,$widget);$c::after($widget);
  $snapshot=$c::decision_snapshot();$last=end($snapshot['rows']);
  check($last['field_output']===$expected&&$last['field_observations']===1,'native dynamic field flags and owner');
 }
 $c::before($widget);$widget->render($renderer);$widget->render($renderer);$c::after($widget);
 $snapshot=$c::decision_snapshot();$last=end($snapshot['rows']);
 check($last['field_output']==='unresolved'&&$last['field_observations']===2,'ambiguous duplicate field execution unresolved');
 $manager->doc=new Doc(42);
 $c::before($a);$c::before($one);$c::after($b);
 $c::before($one);$c::after($one);
 check(!$one->attrs,'unbalanced hook cannot inherit parent identity');
 $manager->doc=new class(42) extends Doc {public function get_post(){return (object)['ID'=>$this->id,'post_status'=>'draft'];}};
 $c::before($a);$c::after($a);
 check(!$a->attrs,'draft document cannot expose public identity');

 echo "PRESENTATION_NATIVE_RENDER_BINDING: PASS native hooks, parent-scoped duplicate IDs, revision and stale marker clearing\n";
 echo "PASS native hermetic assertions complete\n";
}
