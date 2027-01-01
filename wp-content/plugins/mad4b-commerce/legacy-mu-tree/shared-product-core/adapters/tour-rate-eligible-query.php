<?php
/**
 * Local Tour Rate listing: hide Rate records unless they can produce a
 * currently eligible general-audience price through the original pricing
 * engine. No price, policy or order mutation.
 */
if (!defined('ABSPATH') || !((defined('MAD4B_COMMERCE_RUNTIME_ENABLED') && MAD4B_COMMERCE_RUNTIME_ENABLED===true) || (defined('MAD4B_PRESENTATION_RUNTIME_ENABLED') && MAD4B_PRESENTATION_RUNTIME_ENABLED===true))) return;

/**
 * Source of truth for the native Tour Rates query and its filter facets.
 * Fail closed for missing price, date period, status, currency, or FX.
 * A Rate with at least one valid occupancy option remains selectable.
 */
function shared_product_eligible_tour_rate_ids($tour_id): array {
 return shared_product_eligible_tour_rate_ids_internal_v1($tour_id,null);
}
/** Exact date-aware native eligibility contract; older providers cannot silently admit future rates. */
function shared_product_eligible_tour_rate_ids_for_day($tour_id,string $day): array {
 if(!preg_match('/^\d{4}-\d{2}-\d{2}$/D',$day)||!checkdate((int)substr($day,5,2),(int)substr($day,8,2),(int)substr($day,0,4)))return [];
 if(!function_exists('pricing_audience_quote_for_day'))return [];
 return shared_product_eligible_tour_rate_ids_internal_v1($tour_id,$day);
}
function shared_product_eligible_tour_rate_ids_internal_v1($tour_id,?string $day): array {
 static $cache=[];
 $tour_id=absint($tour_id);
 if(!$tour_id || get_post_type($tour_id)!=='tours-and-activities' || get_post_status($tour_id)!=='publish')
  return [];
 $currency=function_exists('pricing_display_currency')?pricing_display_currency():get_woocommerce_currency();
 $cache_key=$tour_id.'|'.$currency.'|'.(string)apply_filters('wpml_current_language',null).'|'.($day??'current').'|'.(int)($GLOBALS['mad4b_pricing_request_revision_v1']??0);
 if(isset($cache[$cache_key]))return $cache[$cache_key];
 if(!function_exists('pricing_audience_quote') || !function_exists('pricing_audience_display'))
  return $cache[$cache_key]=[];
 // Filter by the original parent Tour, never by an unverified request payload.
 // WPML can retain the default-language SQL constraint during native
 // JetEngine AJAX even after it correctly resolves the translated Tour.
 // For a verified, signed native Rate widget only, query exact parent-bound
 // published rates without that stale language clause. Then independently
 // verify every candidate's WPML language before quoting the audience price.
 $ajax_language=class_exists('MAD4B_Tour_Rates_Native_Lazy_V1',false)
  ? MAD4B_Tour_Rates_Native_Lazy_V1::trusted_ajax_language($tour_id):'';
 $tour_lang='';
 if($ajax_language==='' && function_exists('has_filter') && has_filter('wpml_post_language_details')){
  $td=apply_filters('wpml_post_language_details',null,$tour_id);
  if(is_array($td) && !empty($td['language_code']))$tour_lang=(string)$td['language_code'];
 }
 $lang_filter=$ajax_language!==''?$ajax_language:$tour_lang;
 $candidate_ids=get_posts([
  'post_type'=>'tour-rates','post_status'=>'publish','fields'=>'ids',
  'posts_per_page'=>-1,'nopaging'=>true,'suppress_filters'=>$lang_filter!=='',
  'meta_query'=>[
    ['key'=>'related_tour_id','value'=>(string)$tour_id,'compare'=>'='],
    ['key'=>'avilabile_status','value'=>'1','compare'=>'=']
  ]
 ]);
 $eligible=[];
 foreach($candidate_ids as $rate_id){
  $rate_id=absint($rate_id);
  if(!$rate_id || (string)get_post_meta($rate_id,'stop_sale',true)==='1')continue;
  // Legacy Rates referencing Properties outside every Package stay stage
  // must be excluded from native Query #310/#313 and all dependent facets.
  // Other Tour types and unverified stage evidence retain existing policy.
  if(class_exists('MAD4B_Package_Rate_Component_Contract_V1',false)){
     $geo=MAD4B_Package_Rate_Component_Contract_V1::ratePropertyScope($rate_id);
     if(($geo['status']??'')==='destination_mismatch')continue;
  }
  if($lang_filter!==''){
   if((int)get_post_meta($rate_id,'related_tour_id',true)!==$tour_id
      || get_post_status($rate_id)!=='publish'
      || get_post_type($rate_id)!=='tour-rates')continue;
   $wpml_details=apply_filters('wpml_post_language_details',null,$rate_id);
   if(!is_array($wpml_details)
      || (string)($wpml_details['language_code']??'')!==$lang_filter)continue;
  }
  if(function_exists('shared_product_cruise_rate_program_valid_v1')
    && !shared_product_cruise_rate_program_valid_v1($tour_id,$rate_id))continue;
  foreach(['single','double','triple'] as $occupancy){
   $quote=$day===null?pricing_audience_quote($rate_id,'general',$occupancy):pricing_audience_quote_for_day($rate_id,'general',$occupancy,$day);
   if(($quote['status']??null)!=='available')continue;
   if(pricing_audience_display($quote,'final',$currency)==='')continue;
   $eligible[]=$rate_id;
   break;
  }
 }
 return $cache[$cache_key]=array_values(array_unique($eligible));
}

add_filter('jet-engine/query-builder/types/posts-query/args',static function($args,$query){
 if(!in_array($query->query_id??'',['tour_rates','tour_rate_single_tour'],true))return $args;
 if(is_admin() && !wp_doing_ajax())return $args;
 $tour=absint($args['queried_object_id']??0);
 if(get_post_type($tour)!=='tours-and-activities')$tour=absint(get_queried_object_id());
 if(get_post_type($tour)!=='tours-and-activities' || get_post_status($tour)!=='publish'){
  // An unbound public/AJAX query may not list rates from other Tours.
  $args['post__in']=[0];
  return $args;
 }
 $eligible=shared_product_eligible_tour_rate_ids($tour);
 $prior=$args['post__in']??null;
 if(is_array($prior) && count($prior)>0){
  $prior=array_values(array_filter(array_map('absint',$prior)));
  $eligible=array_values(array_intersect($eligible,$prior));
 }
 $args['post__in']=$eligible?:[0];
 return $args;
},40,2);
