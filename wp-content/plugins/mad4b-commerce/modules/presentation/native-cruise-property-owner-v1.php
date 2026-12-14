<?php
/**
 * Plugin Name: MAD4B Cruise Property Selection for Tour Editor
 * Description: Adds one conditional native JetEngine Tour field and read-only Property/Amenities context. No new taxonomy, cloned meta, automatic scraping or rate mutations.
 * Version: 1.0.0
 */
defined('ABSPATH') || exit;
if(!class_exists('MAD4B_Tour_Cruise_Property_Field_V1',false)){
final class MAD4B_Tour_Cruise_Property_Field_V1 {
 const CONTRACT='mad4b.tour-cruise-property.v1';
 const KEY='tour_cruise_property_id';
 const TOUR='tours-and-activities';
 const PROPERTY='properties';
 const TYPES=['nile-cruise','dahabiya-nile-cruise'];
 private static $options_cache=null;
 public static function is_cruise_property(int $id):bool {
  if($id<=0||get_post_type($id)!==self::PROPERTY||get_post_status($id)!=='publish')return false;
  $slugs=wp_get_object_terms($id,'property-types',['fields'=>'slugs']);
  return !is_wp_error($slugs)&&count(array_intersect(self::TYPES,(array)$slugs))>0;
 }
 public static function sanitize($value):int {
  if(is_array($value))$value=$value[0]??0;
  $id=absint($value);
  return self::is_cruise_property($id)?$id:0;
 }
 public static function allowed_ids():array {
  $ids=get_posts(['post_type'=>self::PROPERTY,'post_status'=>'publish',
   'posts_per_page'=>-1,'fields'=>'ids','orderby'=>'title','order'=>'ASC',
   'suppress_filters'=>true,'no_found_rows'=>true,'update_post_meta_cache'=>false,
   'update_post_term_cache'=>false,'tax_query'=>[['taxonomy'=>'property-types',
     'field'=>'slug','terms'=>self::TYPES,'operator'=>'IN','include_children'=>false]]]);
  // Exact published Property/type predicates already run in the native query.
  return array_values(array_map('absint',(array)$ids));
 }
 private static function should_build_options():bool {
  if(!is_admin())return false;
  $file=basename((string)($_SERVER['PHP_SELF']??''));
  if($file==='post-new.php')return sanitize_key((string)($_GET['post_type']??''))===self::TOUR;
  if($file==='post.php')return get_post_type(absint($_GET['post']??0))===self::TOUR;
  return false;
 }
 public static function options(bool $force=false):array {
  if(!$force&&!self::should_build_options())return [];
  if(self::$options_cache!==null)return self::$options_cache;
  $options=[['key'=>'','value'=>__('Select a Nile cruise vessel…','mad4b')]];
  foreach(self::allowed_ids() as $id)$options[]=['key'=>(string)$id,
   'value'=>get_the_title($id).' · #'.$id];
  self::$options_cache=$options;
  return $options;
 }
 public static function field_schema(bool $force=false):array {
  return ['title'=>'Cruise Property / Nile Vessel','name'=>self::KEY,
   'object_type'=>'field','type'=>'select','options_source'=>'manual',
   'options'=>self::options($force),'is_multiple'=>false,'is_array'=>false,
   'is_required'=>false,'width'=>'50%','quick_editable'=>false,
   'revision_support'=>true,'show_in_rest'=>true,'default_val'=>'',
   'description'=>'Select the actual floating hotel. Amenities and Content Job use this Property as the source; Tour Rate may separately select lodging tiers. No automatic prices or booking permissions.',
   'conditional_logic'=>true,'conditional_relation'=>'and',
   'conditions'=>[['field'=>'tour_mode','operator'=>'equal','value'=>'cruise_tour','values'=>[],'id'=>20261111]]];
 }
 public static function inject_fields($fields,$owner):array {
  if(!is_array($fields))return $fields;
  $names=array_column($fields,'name');
  if(!in_array('tour_mode',$names,true)||!in_array('related_program_terms',$names,true))return $fields;
  if(in_array(self::KEY,$names,true)){
   // The native JetEngine CPT schema owns the field and all validation rules.
   // This adapter supplies fresh tenant-specific vessel options only.
   foreach($fields as &$field){
    if(($field['name']??'')===self::KEY){
     $field['options_source']='manual';
     $field['options']=self::options();
     break;
    }
   }
   unset($field);
   return $fields;
  }
  $added=[];
  foreach($fields as $field){
   $added[]=$field;
   if(($field['name']??'')==='tour_mode')$added[]=self::field_schema();
  }
  return $added;
 }
 public static function register_meta():void {
  register_post_meta(self::TOUR,self::KEY,['single'=>true,'type'=>'integer',
   'default'=>0,'show_in_rest'=>true,
   'sanitize_callback'=>[self::class,'sanitize'],
   'auth_callback'=>static function($allowed,$meta_key,$post_id,$user_id) {
    return user_can($user_id,'edit_posts') && user_can($user_id,'edit_post',$post_id);
   }]);
 }
 private static function wpml_family(int $tour):array {
  $result=[$tour];
  $trid=apply_filters('wpml_element_trid',null,$tour,'post_'.self::TOUR);
  if($trid){
   $translations=apply_filters('wpml_get_element_translations',[], $trid,'post_'.self::TOUR);
   foreach((array)$translations as $t){
    $id=absint($t->element_id??0);
    if($id&&get_post_type($id)===self::TOUR&&get_post_status($id)==='publish')$result[]=$id;
   }
  }
  $result=array_unique($result);sort($result,SORT_NUMERIC);return $result;
 }
 /**
  * Native Content Job preflight: target the Property, not copied Tour amenities.
  * This intentionally creates NO job, schedules NO scraping, and authorizes NO writes.
  */
 public static function content_job_handoff(int $property):array {
  $base=['target_post_type'=>self::PROPERTY,'target_post_id'=>$property,
   'fields'=>['amenities'],'source_url'=>'','source_profile_id'=>'',
   'source_profile_digest'=>'','source_trust_tier'=>'',
   'state'=>'property_selection_required','review_required'=>true,
   'job_created'=>false,'scraping_started'=>false,'publish_authorized'=>false];
  if(!self::is_cruise_property($property))return $base;
  $url=trim((string)get_post_meta($property,'_mad4b_property_amenity_source_url_v1',true));
  if(!$url)return array_merge($base,['state'=>'source_url_missing']);
  $valid=wp_http_validate_url($url);
  if(!$valid || wp_parse_url($url,PHP_URL_SCHEME)!=='https')
   return array_merge($base,['state'=>'source_url_invalid']);
  $base['source_url']=$url;
  if(!class_exists('MAD4B_Scraping_Source_Profiles_V1',false))
   return array_merge($base,['state'=>'scraping_profiles_unavailable']);
  $profile=MAD4B_Scraping_Source_Profiles_V1::resolve($url);
  if(is_wp_error($profile)||!is_array($profile))
   return array_merge($base,['state'=>'source_profile_error']);
  $base['source_profile_id']=(string)($profile['source_profile_id']??'');
  $base['source_profile_digest']=(string)($profile['profile_digest']??'');
  $base['source_trust_tier']=(string)($profile['source_trust_tier']??'');
  $allowed=MAD4B_Scraping_Source_Profiles_V1::field_allowed($profile,'amenities');
  $base['state']=$allowed?'ready_for_content_job_review':'amenities_field_not_authorized';
  return $base;
 }
 public static function context(int $tour,int $rate=0):array {
  $base=['contract'=>self::CONTRACT,'tour_id'=>$tour,'property_id'=>0,
    'source'=>'none','state'=>'not_cruise_tour','property_title'=>'',
    'property_amenity_ids'=>[],'tour_amenity_ids'=>[],
    'effective_amenity_ids'=>[],'effective_amenities'=>[],
    'content_job'=>['state'=>'not_applicable'],
    'rate_id'=>$rate,'rate_property_ids'=>[],'rate_relation_state'=>'not_checked'];
  if(get_post_type($tour)!==self::TOUR)return $base;
  $mode=(string)get_post_meta($tour,'tour_mode',true);
  if($mode!=='cruise_tour')return $base;
  $source='none';$selected=0;
  // The Tour editor has priority; historical archetype binding is only fallback.
  $direct=absint(get_post_meta($tour,self::KEY,true));
  if(self::is_cruise_property($direct)){$selected=$direct;$source='tour_explicit';}
  if(!$selected){
   foreach(self::wpml_family($tour) as $sibling){
    if($sibling===$tour)continue;
    $v=absint(get_post_meta($sibling,self::KEY,true));
    if(self::is_cruise_property($v)){$selected=$v;$source='wpml_family_explicit';break;}
   }
  }
  if(!$selected){
   foreach(self::wpml_family($tour) as $sibling){
    $v=absint(get_post_meta($sibling,'_mad4b_tour_archetype_property_id_v1',true));
    if(self::is_cruise_property($v)){$selected=$v;$source='existing_archetype_binding';break;}
   }
  }
  $terms=$selected?wp_get_object_terms($selected,'amenities',['fields'=>'ids']):[];
  if(is_wp_error($terms))$terms=[];
  $propertyAmenities=array_values(array_unique(array_map('absint',(array)$terms)));
  $raw=get_post_meta($tour,'tour_cruise_amenities',true);
  if(is_string($raw))$raw=maybe_unserialize($raw);
  if(!is_array($raw))$raw=$raw!==''?[$raw]:[];
  $tourAmenities=[];
  foreach($raw as $item){
    $term=absint(is_array($item)?($item['value']??$item['term_id']??0):$item);
    if($term&&get_term($term,'amenities') instanceof WP_Term)$tourAmenities[]=$term;
  }
  $tourAmenities=array_values(array_unique($tourAmenities));
  $ids=array_values(array_unique(array_merge($propertyAmenities,$tourAmenities)));
  $labels=[];
  foreach($ids as $id){$term=get_term($id,'amenities');if($term instanceof WP_Term)$labels[]=['term_id'=>$id,'name'=>$term->name,'source'=>in_array($id,$propertyAmenities,true)?'property': 'tour_explicit'];}
  $rate_ids=[];$relation='not_applicable';
  if($rate>0&&get_post_type($rate)==='tour-rates'){
    $linked=absint(get_post_meta($rate,'related_tour_id',true));
    if(in_array($linked,self::wpml_family($tour),true)){
      $raw=get_post_meta($rate,'related_properties_id',true);
      $rows=is_array($raw)?$raw:($raw!==''?[$raw]:[]);
      foreach($rows as $p){$p=absint($p);if(get_post_type($p)==='properties'&&get_post_status($p)==='publish')$rate_ids[$p]=$p;}
      $rate_ids=array_values($rate_ids);
      $relation=$selected?(in_array($selected,$rate_ids,true)?'vessel_in_rate':'vessel_not_in_rate'):'unselected_vessel';
    }else $relation='rate_tour_mismatch';
  }
  return array_merge($base,['property_id'=>$selected,'source'=>$source,
   'state'=>$selected?'selected':'cruise_property_unselected',
   'property_title'=>$selected?get_the_title($selected):'',
   'property_amenity_ids'=>$propertyAmenities,'tour_amenity_ids'=>$tourAmenities,
   'effective_amenity_ids'=>$ids,'effective_amenities'=>$labels,
   'content_job'=>array_merge(self::content_job_handoff($selected),[
      'property_amenities_count'=>count($propertyAmenities),
      'amenities_missing'=>empty($propertyAmenities)]),
   'rate_property_ids'=>$rate_ids,'rate_relation_state'=>$relation]);
 }
 public static function audit_save(int $post_id):void {
  if(wp_is_post_revision($post_id)||get_post_type($post_id)!==self::TOUR)return;
  $selected=absint(get_post_meta($post_id,self::KEY,true));
  // Invalid historical selections remain intact for explicit reconciliation.
  if($selected&&!self::is_cruise_property($selected))
   do_action('mad4b_tour_cruise_property_invalid_selection_v1',$post_id,$selected);
 }
 public static function cli($args,$assoc):void {
  $cmd=$args[0]??'context';
  if($cmd==='options')$result=['site'=>home_url(),'count'=>count(self::allowed_ids()),
     'preview'=>array_slice(self::options(true),0,5)];
  elseif($cmd==='schema')$result=self::field_schema(true);
  elseif($cmd==='context')$result=self::context(absint($args[1]??0),absint($assoc['rate']??0));
  elseif($cmd==='job-preflight')$result=self::content_job_handoff(absint($args[1]??0));
  else WP_CLI::error('Use: options | schema | context TOUR_ID [--rate=RATE_ID]');
  WP_CLI::line(wp_json_encode($result,JSON_PRETTY_PRINT|JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES));
 }
 public static function init():void {
  add_filter('jet-engine/meta-boxes/raw-fields',[self::class,'inject_fields'],25,2);
  add_action('init',[self::class,'register_meta'],99);
  add_action('save_post_'.self::TOUR,[self::class,'audit_save'],999,1);
  add_filter('mad4b_tour_cruise_property_context_v1',static function($context,$tour,$rate=0){
    return self::context(absint($tour),absint($rate));},10,3);
  if(defined('WP_CLI')&&WP_CLI)WP_CLI::add_command('mad4b cruise-property',[self::class,'cli']);
 }
}
MAD4B_Tour_Cruise_Property_Field_V1::init();
}
