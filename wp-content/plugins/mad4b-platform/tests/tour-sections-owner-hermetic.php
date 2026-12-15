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
 if($mode!=='early-bootstrap'){
 function get_option($key,$default=false){return $key==='mad4b_uael_tour_gallery_mode'&&$GLOBALS['mode']==='existing'?'active':$default;}
 }
 function add_action($hook,$fn,$priority=10){$GLOBALS['hooks'][$hook][]=$fn;}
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
 }else throw new RuntimeException('invalid fixture mode');
 class FixtureExistingOwner {}
}
