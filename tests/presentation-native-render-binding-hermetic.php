<?php
namespace Elementor {
 class Plugin {public static $instance;}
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
 $c::before($a);$c::before($one);$c::after($b);
 $c::before($one);$c::after($one);
 check(!$one->attrs,'unbalanced hook cannot inherit parent identity');
 $manager->doc=new class(42) extends Doc {public function get_post(){return (object)['ID'=>$this->id,'post_status'=>'draft'];}};
 $c::before($a);$c::after($a);
 check(!$a->attrs,'draft document cannot expose public identity');

 echo "PRESENTATION_NATIVE_RENDER_BINDING: PASS native hooks, parent-scoped duplicate IDs, revision and stale marker clearing\n";
 echo "PASS native hermetic assertions complete\n";
}
