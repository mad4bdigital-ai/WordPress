<?php
/**
 * Plugin Name: MAD4B Nile Cruise — Property Board Type Inheritance
 * Description: Property-authoritative board-type, native JetEngine Dynamic Terms and Dynamic Visibility; never writes or fabricates a Tour term.
 * Version: 1.0.1
 */
defined('ABSPATH') || exit;
if (!class_exists('MAD4B_Nile_Board_Property_Inheritance_V1', false)) {
final class MAD4B_Nile_Board_Property_Inheritance_V1 {
 const CONTRACT='mad4b.nile-property-boards.v1';
 const CONDITION='mad4b-nile-property-has-boards';
 private static array $memo=[];
 /** Validates the source vessel classification in its canonical WPML locale. */
 public static function eligible_source_property(int $property):bool {
  if(!$property||get_post_type($property)!=='properties'||get_post_status($property)!=='publish')return false;
  if(!class_exists('MAD4B_Tour_Cruise_Property_Field_V1',false))return false;
  if(MAD4B_Tour_Cruise_Property_Field_V1::is_cruise_property($property))return true;
  $current=(string)apply_filters('wpml_current_language','');
  $primary=(string)apply_filters('wpml_default_language','');
  if(!$primary||!$current||$current===$primary||!has_action('wpml_switch_language'))return false;
  do_action('wpml_switch_language',$primary);
  try {return MAD4B_Tour_Cruise_Property_Field_V1::is_cruise_property($property);}
  finally {do_action('wpml_switch_language',$current);}
 }
 public static function property(int $tour):int {
  if(!$tour||get_post_type($tour)!=='tours-and-activities'
      ||(string)get_post_meta($tour,'tour_mode',true)!=='cruise_tour')return 0;
  $property=0;
  if(class_exists('MAD4B_Nile_Intelligent_Inheritance_V1',false)){
    $ctx=MAD4B_Nile_Intelligent_Inheritance_V1::resolve($tour);
    $property=absint($ctx['property_id']??0);
  }
  if(!$property)$property=absint(get_post_meta($tour,'tour_cruise_property_id',true));
  if(!$property||get_post_type($property)!=='properties'||get_post_status($property)!=='publish')return 0;
  if(!self::eligible_source_property($property))return 0;
  return $property;
 }
 private static function read_terms(int $property):array {
  if(!$property||!taxonomy_exists('board-type'))return [];
  $terms=wp_get_object_terms($property,'board-type',['fields'=>'all']);
  return is_wp_error($terms)?[]:array_values(array_filter((array)$terms,fn($x)=>$x instanceof WP_Term && $x->taxonomy==='board-type'));
 }
 public static function resolve(int $tour):array {
  if(isset(self::$memo[$tour]))return self::$memo[$tour];
  $property=self::property($tour);
  $terms=$property?self::read_terms($property):[];
  $source=$property;
  // WPML source-language fallback only within the same Property translation
  // family, never to an unrelated vessel or a Tour term.
  if($property&&!$terms&&has_filter('wpml_default_language')){
    $default=(string)apply_filters('wpml_default_language','');
    if($default){
      $origin=absint(apply_filters('wpml_object_id',$property,'properties',false,$default));
      if($origin&&$origin!==$property&&get_post_type($origin)==='properties'
        &&get_post_status($origin)==='publish'){
        $fallback=self::read_terms($origin);
        if($fallback){$terms=$fallback;$source=$origin;}
      }
    }
  }
  return self::$memo[$tour]=[
    'contract'=>self::CONTRACT,'tour_id'=>$tour,'property_id'=>$property,
    'source_property_id'=>$source,'terms'=>$terms,
    'state'=>!$property?'property_missing':($terms?'inherited_property':'missing_property_board_type'),
    'inherited'=>true,'tour_taxonomy_writes'=>false,
    'commercial_rate_approval'=>false
  ];
 }
 public static function terms_for_widget($terms,$post_id,$settings,$renderer) {
  if((string)($settings['from_tax']??'')!=='board-type')return $terms;
  $tour=absint($post_id);
  if(get_post_type($tour)!=='tours-and-activities'
    ||(string)get_post_meta($tour,'tour_mode',true)!=='cruise_tour')return $terms;
  // JetEngine retains its existing native markup, links and WPML labels.
  return self::resolve($tour)['terms'];
 }
 public static function register_condition($manager):void {
  if(!class_exists('Jet_Engine\Modules\Dynamic_Visibility\Conditions\Base')
     ||!is_object($manager)||!method_exists($manager,'register_condition'))return;
  require_once __DIR__.'/mad4b-nile-board-bridge/condition.php';
  $manager->register_condition(new MAD4B_Nile_Property_Board_Visibility_Condition());
 }
 public static function invalidate($object_id,$terms,$tt_ids,$taxonomy,$append,$old_tt_ids):void {
  if($taxonomy!=='board-type'||get_post_type((int)$object_id)!=='properties')return;
  self::$memo=[];
  // Selectively invalidate shared Tour Terms cache and the affected Tours.
  // No Purge All, no option/license/booking mutations.
  foreach([45262,48345,56062] as $template){
   if(get_post_type($template)==='elementor_library')delete_post_meta($template,'_elementor_element_cache');
  }
  $tours=get_posts(['post_type'=>'tours-and-activities','post_status'=>'any',
    'posts_per_page'=>1000,'no_found_rows'=>true,'fields'=>'ids','no_found_rows'=>true,'suppress_filters'=>true,
    'meta_query'=>[['key'=>'tour_cruise_property_id','value'=>(string)(int)$object_id,'compare'=>'=']]]);
  foreach($tours as $tour){
   if((string)get_post_meta($tour,'tour_mode',true)!=='cruise_tour')continue;
   if(get_post_status($tour)==='publish')do_action('litespeed_purge_post',(int)$tour);
   do_action('mad4b/nile/tour_facts_source_changed',(int)$tour,'property_board_type');
  }
  do_action('mad4b/nile/property_board_terms_changed',(int)$object_id);
 }
}}
add_filter('jet-engine/listings/dynamic-terms/items',[MAD4B_Nile_Board_Property_Inheritance_V1::class,'terms_for_widget'],20,4);
add_action('jet-engine/modules/dynamic-visibility/conditions/register',[MAD4B_Nile_Board_Property_Inheritance_V1::class,'register_condition'],20,1);
add_action('set_object_terms',[MAD4B_Nile_Board_Property_Inheritance_V1::class,'invalidate'],20,6);
add_action('add_meta_boxes_properties',static function(){
 add_meta_box('mad4b-nile-property-board-inheritance','MAD4B · Cruise Board Types → Tours',
 static function($post){
  if(!current_user_can('edit_post',$post->ID))return;
  if(!class_exists('MAD4B_Tour_Cruise_Property_Field_V1',false)
      ||!MAD4B_Tour_Cruise_Property_Field_V1::is_cruise_property($post->ID))return;
  $items=wp_get_object_terms($post->ID,'board-type',['fields'=>'names']);
  if(is_wp_error($items))$items=[];
  echo '<p>Set the vessel Board Type taxonomy here. Related Nile Cruise Tours inherit the same Board labels in the original Tour Facts widget without duplicated Tour terms.</p>';
  echo '<p><strong>Current boards:</strong> '.esc_html($items?implode(', ',$items):'Not configured — linked Tours remain Not Ready to Publish').'</p>';
  echo '<p>Board labels do not approve rate-specific meal inclusions or checkout until the Rate policy is ready.</p>';
 },'properties','side','default');
},43);
