<?php
/** Behavior and source-parity tests for the original Platform gallery owner. */
define('ABSPATH',__DIR__);
define('WP_PLUGIN_DIR',__DIR__.'/absent-fixture-plugins');
function add_action($hook,$callback,...$a){$GLOBALS['hooks'][$hook][]=$callback;}
function add_filter($hook,$callback,...$a){$GLOBALS['hooks'][$hook][]=$callback;}
function get_option($key,$default=false){return $GLOBALS['options'][$key]??$default;}
function update_option($key,$value,$autoload=false){$GLOBALS['options'][$key]=$value;return true;}
function get_post_type($id){return $id===42?'tours-and-activities':'page';}
function get_post_status($id){return $GLOBALS['status']??'publish';}
function apply_filters($hook,$value,...$a){return $hook==='wpml_object_id'?42:$value;}
function get_post_field($field,$id){return '2026-12-15 00:00:00';}
function maybe_serialize($value){return serialize($value);}
function get_transient($key){$GLOBALS['cache_key']=$key;return $GLOBALS['cached']??false;}
function wp_strip_all_tags($v){return strip_tags($v);}
function get_post_meta($id,$key,$single){return $GLOBALS['meta'][$key]??'';}
function check($ok,$label){if(!$ok)throw new RuntimeException($label);echo "PASS $label\n";}
$root=dirname(__DIR__).'/wp-content/';
$native=$root.'plugins/mad4b-platform/modules/presentation/tour-sections/';
$legacy=$root.'mu-plugins/';
$story='mad4b-tour-story-gallery.php';$addon='mad4b-uael-tour-gallery-addon.php';
$s=file_get_contents($legacy.$story);
check(str_replace("content_url('/mu-plugins/assets/')","plugins_url('assets/',__FILE__)",$s)===file_get_contents($native.$story),'story owner parity except packaged asset URL');
require $native.$story;
require $native.$addon;
$m=new ReflectionMethod(MAD4B_Tour_Story_Gallery_V1::class,'itinerary');
$meta=['tour_mode'=>'activity','itinerary_item_number'=>1,'itinerary_item'=>[
 ['number'=>1,'title'=>'09:00 — Museum','description'=>'Visit museum'],
 ['number'=>2,'title'=>'11:00 — Temple','description'=>'Explore temple'],
 ['number'=>3,'title'=>'14:00 — Return','description'=>'Transfer to hotel'],
]];
$rows=$m->invoke(null,42,false,0);
check(array_column($rows,'day')===[1,1,1],'timed stops remain one travel day');
check($rows[2]['logistics_only']===true,'return remains logistics');
$meta['tour_mode']='package';$meta['itinerary_item_number']=3;
$rows=$m->invoke(null,42,false,0);
check(array_column($rows,'day')===[1,2,3],'multi-day itinerary remains separate');
$widget=new class{
 public $id='local-id',$source='tour',$type='uael-image-gallery';
 function get_name(){return $this->type;}
 function get_id(){return $this->id;}
 function get_settings($k){return $this->source;}
};
$c=MAD4B_UAEL_Tour_Gallery_Addon_V1::class;
check($c::is_target($widget),'authored tour gallery independent of local widget ID');
$widget->source='native';$widget->id='1e96a81';
check(!$c::is_target($widget),'explicit standard gallery opt-out');
$widget->source='';
check($c::is_target($widget),'legacy saved gallery retained');
$widget->id='other';
check(!$c::is_target($widget),'unbound gallery remains native');
$widget->source='tour';$widget->type='heading';
check(!$c::is_target($widget),'unrelated widget unaffected');

// Existing revision callbacks invalidate only relevant media evidence.
$revision='mad4b_story_gallery_media_revision_v1';
$options=[$revision=>7];
foreach(['added_term_meta','updated_term_meta','deleted_term_meta','added_post_meta','updated_post_meta','deleted_post_meta'] as $hook){
 $callbacks=$GLOBALS['hooks'][$hook]??[];
 check(count($callbacks)===1,'one gallery revision callback '.$hook);
 $callbacks[0](1,42,'unrelated_field');
 check($options[$revision]===7,'unrelated metadata leaves revision unchanged');
}
$GLOBALS['hooks']['updated_term_meta'][0](1,42,'image_gellery');
check($options[$revision]===8,'relevant term gallery invalidates revision');
$GLOBALS['hooks']['delete_attachment'][0]();
check($options[$revision]===9,'attachment deletion invalidates revision');
$status='draft';
check(MAD4B_Tour_Story_Gallery_V1::build(42)['sections']===[],'unpublished tour rejected before provider access');
$status='publish';
check(MAD4B_Tour_Story_Gallery_V1::build(99)['sections']===[],'unrelated post rejected before provider access');
$cached=['contract'=>MAD4B_Tour_Story_Gallery_V1::CONTRACT,'sections'=>[],'fixture'=>true];
check(MAD4B_Tour_Story_Gallery_V1::build(42)===$cached,'existing valid cached presentation retained');
$first=$cache_key;
$options[$revision]++;
check(MAD4B_Tour_Story_Gallery_V1::build(42)===$cached&&$cache_key!==$first,'media revision changes native cache identity');
