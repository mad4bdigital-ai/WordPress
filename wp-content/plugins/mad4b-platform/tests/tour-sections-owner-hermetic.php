<?php
namespace Elementor {
 class Controls_Manager { const TAB_STYLE='style';const COLOR='color'; }
 class Widget_Base {
  public array $controls=[];
  public function __construct(public string $name){}
  public function get_name(){return $this->name;}
  public function start_controls_section($id,$args){}
  public function end_controls_section(){foreach($GLOBALS['hooks']['elementor/element/after_section_end']??[] as $fn)$fn($this);}
  public function add_control($id,$args){if(isset($this->controls[$id]))throw new \RuntimeException('duplicate');$this->controls[$id]=$args;}
 }
}
namespace {
 define('ABSPATH','/fixture/');
 $mode=$argv[1]??'disabled';
 $GLOBALS['hooks']=[];
 $GLOBALS['mode']=$mode;
 define('WP_PLUGIN_DIR',__DIR__.'/fixture-no-other-plugins');
 if($mode!=='early-bootstrap'){
 function get_option($key,$default=false){return $key==='mad4b_uael_tour_gallery_mode'&&in_array($GLOBALS['mode'],['existing','native'],true)?'active':$default;}
 }
 function add_action($hook,$fn,$priority=10){$GLOBALS['hooks'][$hook][]=$fn;}
 function add_filter($hook,$fn,$priority=10,$accepted=1){add_action($hook,$fn,$priority);}
 function __($s,$d){return $s;}
 function check($ok,$name){if(!$ok)throw new RuntimeException($name);echo "PASS $name\n";}
 $base=dirname(__DIR__).'/modules/presentation/tour-sections/';
 $manifest=json_decode(file_get_contents($base.'source-restoration.json'),true,512,JSON_THROW_ON_ERROR);
 check(count($manifest['files'])===16,'complete_package');
 foreach($manifest['files'] as $rel=>$sha){
  $s=file_get_contents($base.$rel);
  check(sha1('blob '.strlen($s).chr(0).$s)===$sha,'source_'.$rel);
 }
 if($mode==='existing'){
  foreach(['MAD4B_Gallery_Itinerary_Policy_V1','MAD4B_Nile_Program_Itinerary_Bridge_V1','MAD4B_Tour_Watermark_Guard_V1','MAD4B_Tour_Photo_Quality_V1','MAD4B_Cruise_Gallery_Coverage_V1','MAD4B_Tour_Story_Gallery_V1','MAD4B_UAEL_Tour_Gallery_Addon_V1'] as $name)class_alias(FixtureExistingOwner::class,$name);
 }
 require $base.'loader.php';
 if(in_array($mode,['disabled','early-bootstrap'],true)){
  check($GLOBALS['hooks']===[],'disabled_no_hooks');
  check(!class_exists('MAD4B_Tour_Story_Gallery_V1',false),'disabled_no_owner');
 }elseif($mode==='existing'){
  check(count($GLOBALS['hooks']['elementor/element/after_section_end'])===1,'one_control_hook');
  check(count($GLOBALS['hooks']['wp_enqueue_scripts'])===1,'one_css_hook');
  $hook=$GLOBALS['hooks']['elementor/element/after_section_end'][0];
  foreach(['uael-image-gallery','jet-listing-dynamic-field'] as $name){
   $w=new \Elementor\Widget_Base($name);$hook($w);$hook($w);
   check(array_keys($w->controls)===['mad4b_journey_ink','mad4b_journey_accent','mad4b_journey_contrast'],'palette_'.$name);
  }
  $w=new \Elementor\Widget_Base('heading');$hook($w);
  check($w->controls===[],'unrelated_widget');
  check((new ReflectionClass('MAD4B_Tour_Story_Gallery_V1'))->getFileName()===__FILE__,'legacy_owner_preserved');
 }elseif($mode==='native'){
  $owners=['MAD4B_Gallery_Itinerary_Policy_V1'=>'mad4b-gallery-itinerary-policy-v1.php','MAD4B_Nile_Program_Itinerary_Bridge_V1'=>'mad4b-nile-program-itinerary-bridge-v1.php','MAD4B_Tour_Watermark_Guard_V1'=>'mad4b-tour-watermark-guard.php','MAD4B_Tour_Photo_Quality_V1'=>'mad4b-tour-photo-quality.php','MAD4B_Cruise_Gallery_Coverage_V1'=>'mad4b-gallery-cruise-content-coverage-v1.php','MAD4B_Tour_Story_Gallery_V1'=>'mad4b-tour-story-gallery.php','MAD4B_UAEL_Tour_Gallery_Addon_V1'=>'mad4b-uael-tour-gallery-addon.php'];
  foreach($owners as $class=>$file){
   check(class_exists($class,false),'native_class_'.$class);
   check(realpath((new ReflectionClass($class))->getFileName())===realpath($base.$file),'native_owner_'.$class);
  }
  foreach(['mad4b_tour_photo_quality_scan','mad4b_tour_photo_quality_scan_one','cron_schedules','get_term_metadata','jet-engine/query-builder/query/items','uael_image_gallery_tabs','elementor/element/uael-image-gallery/section_content_images/after_section_end','elementor/element/after_section_end'] as $h)
   check(count($GLOBALS['hooks'][$h]??[])===1,'single_hook_'.$h);
  check(count($GLOBALS['hooks']['elementor/widget/render_content']??[])===2,'distinct_gallery_render_hooks');
  check(count($GLOBALS['hooks']['wp_enqueue_scripts']??[])===3,'distinct_gallery_asset_hooks');
  foreach($GLOBALS['hooks'] as $h=>$callbacks)foreach($callbacks as $cb)check(is_callable($cb),'callable_'.$h);
  $before=$GLOBALS['hooks'];require_once $base.'loader.php';
  check($before===$GLOBALS['hooks'],'require_once_preserves_hook_ownership');
  $widget=new \Elementor\Widget_Base('uael-image-gallery');
  $GLOBALS['hooks']['elementor/element/after_section_end'][0]($widget);
  check(array_keys($widget->controls)===['mad4b_journey_ink','mad4b_journey_accent','mad4b_journey_contrast'],'native_palette_controls');
 }else throw new RuntimeException('invalid fixture mode');
 class FixtureExistingOwner {}
}
