<?php
/**
 * Plugin Name: MAD4B Nile Cruise — Preferred Program Taxonomy Itinerary
 * Description: Routes linked Property Nile Cruise Tours through native Elementor/JetTabs Program itinerary without duplicating Tour repeater data.
 * Version: 1.0.7
 */
defined('ABSPATH') || exit;
if(!class_exists('MAD4B_Nile_Program_Itinerary_Bridge_V1',false)){
final class MAD4B_Nile_Program_Itinerary_Bridge_V1 {
 const CONTRACT='mad4b.nile-program-itinerary.v1';
 const QUERY_ID='tour_program_terms';
 private static array $cache=[];
 private static array $linkedMemo=[];
 private static bool $meta_fallback_busy=false;
 private static function canonical_composition(int $sourceTerm):?array {
  if(!class_exists('MAD4B_Cruise_Program_Composer_V1',false))return null;
  $canonical=absint(apply_filters('wpml_object_id',$sourceTerm,'programs',false,'en'))?:$sourceTerm;
  $current=(string)apply_filters('wpml_current_language','');
  $default=(string)apply_filters('wpml_default_language','en');
  if($current===''||$current===$default||!has_action('wpml_switch_language'))
    return MAD4B_Cruise_Program_Composer_V1::definition($canonical);
  do_action('wpml_switch_language',$default);
  try {return MAD4B_Cruise_Program_Composer_V1::definition($canonical);}
  finally {do_action('wpml_switch_language',$current);}
 }
 public static function current_tour():int {
  $id=absint(get_queried_object_id());
  if($id&&get_post_type($id)==='tours-and-activities')return $id;
  $id=absint(get_the_ID());
  return $id&&get_post_type($id)==='tours-and-activities'?$id:0;
 }
 /** Read original localized taxonomy storage, bypassing presentation fallback. */
 private static function original_localized_meta(int $termId,string $field) {
  global $wpdb;
  return maybe_unserialize($wpdb->get_var($wpdb->prepare(
    "SELECT meta_value FROM {$wpdb->termmeta} WHERE term_id=%d AND meta_key=%s LIMIT 1",
    $termId,$field)));
 }
 private static function structured_days_count($raw):int {
  if(!is_array($raw))return 0;
  $count=0;
  foreach($raw as $day)if(is_array($day)&&(
    trim(wp_strip_all_tags((string)($day['title']??'')))!==''||
    trim(wp_strip_all_tags((string)($day['description']??'')))!==''))$count++;
  return $count;
 }
 private static function legacy_rows(int $tour):array {
  $rows=get_post_meta($tour,'itinerary_item',true);
  if(!is_array($rows))return [];
  return array_values(array_filter($rows,fn($x)=>is_array($x)
     &&(trim((string)($x['title']??''))!==''||trim((string)($x['description']??''))!=='')));
 }
 public static function linked(int $tour):array {
  $key=$tour.':'.(string)apply_filters('wpml_current_language','en');
  if(isset(self::$linkedMemo[$key]))return self::$linkedMemo[$key];
  if(!$tour||get_post_type($tour)!=='tours-and-activities'
    ||(string)get_post_meta($tour,'tour_mode',true)!=='cruise_tour')return [];
  $has_prop=class_exists('MAD4B_Nile_Board_Property_Inheritance_V1',false)
    &&(bool)MAD4B_Nile_Board_Property_Inheritance_V1::property($tour);
  if(!$has_prop){
    $tt_terms=wp_get_post_terms($tour,'tour-types',['fields'=>'slugs']);
    $is_nile_cat=false;
    if(!is_wp_error($tt_terms)){
      foreach($tt_terms as $slug){
        if(preg_match('/nile.*cruise|dahabiya/i',(string)$slug)){$is_nile_cat=true;break;}
      }
    }
    if(!$is_nile_cat)return [];
  }
  if(!function_exists('shared_product_cruise_assigned_programs_v1'))return [];
  $linked=shared_product_cruise_assigned_programs_v1($tour);
  $valid=[];
  foreach((array)$linked as $id=>$name){
    $term=get_term((int)$id,'programs');
    if(!($term instanceof WP_Term)||is_wp_error($term))continue;
    if(!class_exists('MAD4B_Cruise_Program_Composer_V1',false))continue;
    // Program meta can be untranslated even when the WPML term label is.
    // Validate days against canonical source, project localized meta only
    // when genuine translated days exist.
    $dayRows=MAD4B_Cruise_Program_Composer_V1::day_rows((int)$id);
    $composition=self::canonical_composition((int)$id);
    if(count($dayRows['days'])===0 && !$composition)continue;
    $valid[(int)$term->term_id]=['term'=>$term,'name'=>$name,
      'days'=>count($dayRows['days']),'combined'=>$composition!==null,
      'requires_route_variant'=>$composition!==null];
  }
  return self::$linkedMemo[$key]=$valid;
 }
 public static function audit(int $tour):array {
  $key=$tour.':'.(string)apply_filters('wpml_current_language','en');
  if(isset(self::$cache[$key]))return self::$cache[$key];
  $property=class_exists('MAD4B_Nile_Board_Property_Inheritance_V1',false)
   ?MAD4B_Nile_Board_Property_Inheritance_V1::property($tour):0;
  $linked=self::linked($tour);$legacy=self::legacy_rows($tour);
  $source=$linked?'program_taxonomy':($legacy?'tour_itinerary_repeater':'missing');
  $missingVariants=[];$translationGaps=[];
  $locale=(string)apply_filters('wpml_current_language','en');
  $default=(string)apply_filters('wpml_default_language','en');
  foreach($linked as $id=>$row){
    if(!empty($row['requires_route_variant']))$missingVariants[]=$id;
    if($locale===$default||!($row['term']??null) instanceof WP_Term)continue;
    $localId=(int)$row['term']->term_id;
    $canonicalId=absint(apply_filters('wpml_object_id',$localId,'programs',false,$default))?:$localId;
    $actualCount=self::structured_days_count(self::original_localized_meta($localId,'program_itinerary'));
    $expected=(int)$row['days'];
    if($expected>0 && $actualCount<$expected){
      $translationGaps[]=['code'=>'program_itinerary_locale_content_incomplete',
        'canonical_program_id'=>$canonicalId,'localized_program_id'=>$localId,
        'locale'=>$locale,'available_local_days'=>$actualCount,
        'source_days'=>$expected,'frontend_fallback'=>'source_program',
        'action'=>'translate_program_taxonomy_days'];
    }
    if(!empty($row['combined'])){
      $description=self::original_localized_meta($localId,'program_description');
      if(trim(wp_strip_all_tags((string)$description))===''){
        $translationGaps[]=['code'=>'combined_program_locale_summary_missing',
          'canonical_program_id'=>$canonicalId,'localized_program_id'=>$localId,
          'locale'=>$locale,'frontend_fallback'=>'source_program',
          'action'=>'translate_combined_program_description'];
      }
    }
  }
  return self::$cache[$key]=['contract'=>self::CONTRACT,'tour_id'=>$tour,
    'property_id'=>$property,'mode'=>get_post_meta($tour,'tour_mode',true),
    'source'=>$source,'prefer_program'=>(bool)$linked,'programs'=>array_map(
      fn($id,$row)=>['id'=>$id,'name'=>$row['name'],'day_count'=>$row['days'],
        'combined'=>$row['combined'],'route_choice_required'=>$row['requires_route_variant']],
      array_keys($linked),array_values($linked)),
    'program_term_ids'=>array_keys($linked), 'legacy_day_count'=>count($legacy),
    'available'=>!empty($linked)||!empty($legacy),
    'combined_program_ids_requiring_rate_route'=>$missingVariants,
    'locale'=>$locale,'localized_content_warnings'=>$translationGaps,
    'translation_completeness_approved'=>empty($translationGaps),
    'automatic_post_meta_writes'=>false,'commercial_authority'=>false];
 }
 /** Localized Program day rows may be unpopulated. Read the original
  * canonical meta ONLY for an approved, linked Cruise Tour during rendering.
  * Never populate WordPress term meta or fabricate a translation. */
 public static function term_meta_fallback($value,$term_id,$meta_key,$single) {
  if(self::$meta_fallback_busy||!$single||!in_array((string)$meta_key,['program_itinerary','program_description'],true))return $value;
  $tour=self::current_tour();
  if(!$tour)return $value;
  self::$meta_fallback_busy=true;
  try {
    $termId=absint($term_id);
    $linked=self::linked($tour);
    if(!$linked||!isset($linked[$termId]))return $value;
    $source=absint(apply_filters('wpml_object_id',$termId,'programs',false,'en'));
    if(!$source||$source===$termId)return $value;
    global $wpdb;
    $stored=$wpdb->get_var($wpdb->prepare("SELECT meta_value FROM {$wpdb->termmeta} WHERE term_id=%d AND meta_key=%s LIMIT 1",$termId,(string)$meta_key));
    $local=maybe_unserialize($stored);
    $populated=false;
    if($meta_key==='program_description')$populated=trim(wp_strip_all_tags((string)$local))!=='';
    elseif(is_array($local))foreach($local as $row){
      if(is_array($row) && (trim(wp_strip_all_tags((string)($row['title']??'')))!==''
        ||trim(wp_strip_all_tags((string)($row['description']??'')))!=='')){$populated=true;break;}
    }
    if($populated)return $value;
    $canonical=get_term_meta($source,(string)$meta_key,true);
    if($meta_key==='program_itinerary'&&!is_array($canonical))return $value;
    if($meta_key==='program_description'&&trim(wp_strip_all_tags((string)$canonical))==='')return $value;
    // WordPress get_metadata_raw($single=true) unwraps array checks[0].
    // Wrap a structured repeater as one metadata value so JetEngine gets
    // the full array of day rows instead of the first day/empty string.
    return is_array($canonical)?[$canonical]:$canonical;
  } finally {self::$meta_fallback_busy=false;}
 }
 public static function query_items($items,$query) {
  if(!is_object($query)||($query->query_id??'')!==self::QUERY_ID)return $items;
  $tour=self::current_tour();
  $linked=$tour?self::linked($tour):[];
  // Preserve unrelated Query Builder consumers and ordinary Tour modes.
  if(!$linked)return $items;
  $want=[];$lang=(string)apply_filters('wpml_current_language','');
  foreach(array_keys($linked) as $sourceId){
    $want[$sourceId]=true;
    if($lang){$localized=absint(apply_filters('wpml_object_id',$sourceId,'programs',false,$lang));if($localized)$want[$localized]=true;}
  }
  // Query 311 is an existing, static Elementor query whose `object_ids`
  // is the current Tour. Historic cruises link Programs through JetEngine
  // `related_program_terms`, not necessarily native wp_term_relationships.
  // Its SQL can therefore return zero despite verified linked Programs.
  // Re-query ONLY verified linked term IDs, never unscoped taxonomy results.
  $matches=get_terms(['taxonomy'=>'programs','include'=>array_keys($want),
    'hide_empty'=>false,'number'=>count($want),'orderby'=>'include']);
  if(is_wp_error($matches))$matches=[];
  $out=[];$selected=[];
  foreach((array)$matches as $term){
    if(!($term instanceof WP_Term)||$term->taxonomy!=='programs'||!isset($want[$term->term_id]))continue;
    $canon=absint(apply_filters('wpml_object_id',$term->term_id,'programs',false,'en'))?:$term->term_id;
    if(isset($selected[$canon]))continue;
    $out[]=$term;$selected[$canon]=true;
  }
  return $out;
 }
 public static function register_conditions($manager):void {
  if(!class_exists('Jet_Engine\\Modules\\Dynamic_Visibility\\Conditions\\Base')
    ||!is_object($manager)||!method_exists($manager,'register_condition'))return;
  require_once __DIR__.'/mad4b-nile-program-itinerary/conditions.php';
  foreach(['Source','Program','Legacy'] as $type){
    $class='MAD4B_Nile_Itinerary_Visibility_'.$type;
    $manager->register_condition(new $class());
  }
 }
 public static function cli($args,$flags):void {
  $tour=absint($args[0]??0);
  WP_CLI::line(wp_json_encode(self::audit($tour),JSON_PRETTY_PRINT|JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES));
 }
}}
add_filter('jet-engine/query-builder/query/items',[MAD4B_Nile_Program_Itinerary_Bridge_V1::class,'query_items'],30,2);
add_filter('get_term_metadata',[MAD4B_Nile_Program_Itinerary_Bridge_V1::class,'term_meta_fallback'],40,4);
add_action('jet-engine/modules/dynamic-visibility/conditions/register',[MAD4B_Nile_Program_Itinerary_Bridge_V1::class,'register_conditions'],30);
if(defined('WP_CLI')&&WP_CLI)WP_CLI::add_command('mad4b nile-itinerary',[MAD4B_Nile_Program_Itinerary_Bridge_V1::class,'cli']);
