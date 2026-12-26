<?php
/**
 * Plugin Name: MAD4B Extra Cards Carousel — Native JetEngine No-Clone Support
 * Description: The Extras Carousel reuses its native Cards listing and never creates synthetic repeated slides to fill desktop columns.
 * Version: 1.0.0
 */
defined('ABSPATH') || exit;
if (!class_exists('MAD4B_Extra_Cards_Carousel_Support_V1',false)){
final class MAD4B_Extra_Cards_Carousel_Support_V1 {
 const MARKER='mad4b-extra-cards-carousel';
 public static function options($options,$settings){
  if(!is_array($options)||!is_array($settings))return $options;
  $classes=preg_split('/\s+/',trim((string)($settings['_css_classes']??'')));
  if(!in_array(self::MARKER,$classes,true)||($settings['carousel_enabled']??'')!=='yes')return $options;
  // No global override: this is a dedicated presentation contract for native
  // JetEngine Extra Cards; the connected query controls actual card records.
  $options['infinite']=false;
  $options['centerMode']=false;
  $options['autoplay']=false;
  $options['slidesToScroll']=1;
  $count=max(0,(int)($options['itemsCount']??0));
  if($count<2){$options['arrows']=false;$options['dots']=false;}
  $options['mad4bSourceCardsCount']=$count; // diagnostic; not a slide.
  $options['mad4bNoSyntheticClones']=true;
  return $options;
 }
 public static function css():void {
  if(is_admin()||wp_doing_ajax())return;
  global $wp_the_query;
  if(!($wp_the_query instanceof WP_Query) || !$wp_the_query->is_singular('tours-and-activities'))return;
  $file=is_readable(dirname(__DIR__,3).'/assets/bundled-mu/mad4b-extra-cards-carousel/style.css')?dirname(__DIR__,3).'/assets/bundled-mu/mad4b-extra-cards-carousel/style.css':(defined('WPMU_PLUGIN_DIR')?WPMU_PLUGIN_DIR.'/mad4b-extra-cards-carousel/style.css':'');
  if(!is_readable($file))return;
  // Keep styling scoped to the feature intro and native JetEngine slider,
  // never override the shared Cards listing's image/text/card components.
  echo '<style id="mad4b-extra-cards-carousel-v1">'.file_get_contents($file).'</style>';
 }
}}
add_filter('jet-engine/listing/grid/slider-options',[MAD4B_Extra_Cards_Carousel_Support_V1::class,'options'],90,2);
add_action('wp_head',[MAD4B_Extra_Cards_Carousel_Support_V1::class,'css'],68);
add_action('wp_enqueue_scripts',static function(){
 global $wp_the_query;
 if(!($wp_the_query instanceof WP_Query)||!$wp_the_query->is_singular('tours-and-activities'))return;
 $file=is_readable(dirname(__DIR__,3).'/assets/bundled-mu/mad4b-extra-cards-carousel/no-clones.js')?dirname(__DIR__,3).'/assets/bundled-mu/mad4b-extra-cards-carousel/no-clones.js':(defined('WPMU_PLUGIN_DIR')?WPMU_PLUGIN_DIR.'/mad4b-extra-cards-carousel/no-clones.js':'');
 if(!is_readable($file)||!wp_script_is('jet-plugins','registered'))return;
 // Register once after JetPlugins' hooks API, before JetEngine initializes
 // its Slider. Works for lazy-loaded listing cards as well.
 wp_add_inline_script('jet-plugins',file_get_contents($file),'after');
},95);
