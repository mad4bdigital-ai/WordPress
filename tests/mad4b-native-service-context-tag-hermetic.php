<?php
namespace Elementor\Core\DynamicTags {
 class Tag { public array $settings=[]; public function get_settings($key){return $this->settings[$key]??'';} }
 class Data_Tag extends Tag {}
}
namespace Elementor\Modules\DynamicTags {
 class Module { const TEXT_CATEGORY='text', URL_CATEGORY='url', NUMBER_CATEGORY='number', POST_META_CATEGORY='post-meta'; }
}
namespace {
 define('ABSPATH',__DIR__);
 $hooks=[];$listing=null;$singular=null;
 $options=['tours_channel_mode'=>'standalone_and_tour','properties_channel_mode'=>'tour_only','transportations_channel_mode'=>'disabled','visas_channel_mode'=>'standalone_and_tour','activities_channel_mode'=>'tour_only'];
 class WP_Post { public function __construct(public string $post_type){} }
 function add_action($hook,$callback,...$args){$GLOBALS['hooks'][$hook][]=$callback;}
 function add_filter(...$args){}
 function apply_filters($hook,$value,...$args){
  if($hook==='product_navigation_registry')return array_merge($value,$GLOBALS['extra_registry']??[]);
  return $value;
 }
 function get_option($name,$default=[]){return $name==='service-activation'?$GLOBALS['options']:$default;}
 function is_singular(){return $GLOBALS['singular'] instanceof WP_Post;}
 function get_queried_object(){return $GLOBALS['singular'];}
 if(($argv[1]??'')!=='no-jetengine'){
  function jet_engine(){return (object)['listings'=>(object)['data'=>new class{function get_current_object(){return $GLOBALS['listing'];}}]];}
 }
 function check($ok,$label){if(!$ok)throw new RuntimeException($label);echo "PASS $label\n";}
 $base=dirname(__DIR__).'/wp-content/plugins/mad4b-platform/modules/';
 require $base.'services/097-service-channel-policy.php';
 require $base.'compat/product-navigation.php';
 require $base.'presentation/product-navigation-tags.php';
 $manager=new class{
  public array $tags=[];
  function register_group($key,$args){}
  function register($tag){$this->tags[$tag->get_name()]=$tag;}
 };
 foreach($hooks['elementor/dynamic_tags/register']??[] as $fn)$fn($manager);
 $tag=$manager->tags['product-service-policy'];
 $render=static function($settings)use($tag){$tag->settings=$settings;ob_start();$tag->render();return ob_get_clean();};
 check(count($manager->tags)===3,'existing native tag identities preserved');
 check($render(['service'=>'tours','channel'=>'standalone'])==='1','saved explicit service unchanged');
 check($render(['service'=>'properties','channel'=>'standalone'])==='0','saved disabled standalone unchanged');
 $singular=new WP_Post('tours-and-activities');
 $args=['object_context'=>'listing','service'=>'tours','channel'=>'standalone'];
 if(!function_exists('jet_engine')){
  check($render($args)==='0','missing JetEngine does not fall back to singular');
  exit;
 }
 $listing=new WP_Post('properties');
 check($render($args)==='0','listing hotel uses actual service not selected or page service');
 check($render(array_replace($args,['channel'=>'tour_component']))==='1','hotel tour component allowed by native channel policy');
 $listing=new WP_Post('tour-rates');
 check($render($args)==='1','tour rate inherits registered owner');
 $listing=new WP_Post('property-rates');
 check($render($args)==='0','property rate inherits restricted owner');
 $listing=new WP_Post('transportations');
 check($render($args)==='0','disabled transport denied');
 $listing=new WP_Post('travel-visa');
 check($render($args)==='1','visa owner resolved');
 $extra_registry=['activities'=>['post_type'=>'activity-items','label'=>'Activities']];
 $listing=new WP_Post('activity-items');
 check($render(array_replace($args,['channel'=>'tour_component']))==='1','dynamic registered service uses original owner policy');
 $extra_registry['conflict']=['post_type'=>'activity-items','label'=>'Conflict'];
 check($render(array_replace($args,['channel'=>'tour_component']))==='0','ambiguous owner denied');
 $listing=(object)['post_type'=>'tours-and-activities'];
 check($render($args)==='0','non-post listing object cannot claim service owner');
 $listing=null;
 check($render($args)==='0','missing listing never falls back to outer tour');
 check($render(array_replace($args,['object_context'=>'singular']))==='1','explicit singular context works');
 $singular=null;
 check($render(array_replace($args,['object_context'=>'singular']))==='0','missing singular context denied');
 check($render(array_replace($args,['object_context'=>'unknown']))==='0','unknown context denied');
 check($options['properties_channel_mode']==='tour_only','read-only context does not change activation');
}
