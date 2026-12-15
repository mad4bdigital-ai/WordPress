<?php
/** Behavior and source-parity tests for the original Platform gallery owner. */
define('ABSPATH',__DIR__);
define('WP_PLUGIN_DIR',__DIR__.'/absent-fixture-plugins');
function add_action(...$a){}
function add_filter(...$a){}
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
