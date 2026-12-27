<?php
/**
 * MAD4B — Staging-only read-only preview of existing JetEngine Property → Units.
 * Native Elementor listing 46402 embeds Unit template 70099 (original design 37527), Query 225.
 * Displays two isolated QA draft fixtures on the guarded preview URL only; no Rate/booking changes.
 */
defined('ABSPATH') || exit;
if (!function_exists('mad4b_units_preview_is_source')) {
function mad4b_units_preview_is_source():bool {
 return class_exists('MAD4B_Site_Runtime_Context', false) && MAD4B_Site_Runtime_Context::matches_option_host('mad4b_units_preview_hosts', false);
}
function mad4b_units_preview_requested():bool {
 // A Unit Quick View iframe must never emit the enclosing Tour's QA
 // Property sample a second time in wp_footer().
 if((string)($_GET['mad4b_unit_quickview']??'')==='1')return false;
 return mad4b_units_preview_is_source()
  && is_singular('tours-and-activities')
  && (int)get_queried_object_id()===60439
  && isset($_GET['mad4b_units_preview']) && $_GET['mad4b_units_preview']==='1';
}
function mad4b_units_preview_qa_markup():string {
 if (!mad4b_units_preview_requested()||!function_exists('jet_engine'))return '';
 // The dedicated QA property and units remain DRAFT and never enter public commerce queries.
 $propertyId=66998;
 $sample=get_post($propertyId);
 $fixtureIds=[66999,67005];
 if(!$sample||$sample->post_type!=='properties'||$sample->post_status!=='draft'||
  !str_starts_with((string)$sample->post_title,'QA ONLY'))return '';
 foreach($fixtureIds as $id){
  $unit=get_post($id);
  if(!$unit||$unit->post_type!=='units'||$unit->post_status!=='draft'||
    get_post_meta($id,'mad4b_preview_fixture_data',true)!=='illustrative_only_not_saleable_v1')return '';
 }
 // Verify the live Rate owns the displayed Property, even for a read-only
 // sample. Only the separately protected draft Units remain out of commerce.
 $targetProperty=35964;$targetRate=61070;
 if(get_post_status($targetProperty)!=='publish'||get_post_status($targetRate)!=='publish'
  ||(int)get_post_meta($targetRate,'related_tour_id',true)!==60439
  ||!function_exists('BookingExperience\tour_stay_rate_plan'))return '';
 $plan=BookingExperience\tour_stay_rate_plan($targetRate);
 if(is_wp_error($plan)||!is_array($plan)||($plan['mode']??'')!=='simple_or'
   ||!in_array($targetProperty,array_map('intval',(array)($plan['properties']??[])),true))return '';
 $related=$GLOBALS['wpdb']->get_col($GLOBALS['wpdb']->prepare(
  "SELECT child_object_id FROM {$GLOBALS['wpdb']->prefix}jet_rel_default WHERE rel_id=%d AND parent_object_id=%d",
  223,$propertyId));
 if(count(array_intersect($fixtureIds,array_map('intval',$related)))!==count($fixtureIds))return '';
 $frontend=jet_engine()->frontend;
 $previous=$frontend->get_listing_id();
 $old=jet_engine()->listings->data->get_current_object();
 $qaTitle=static function($format,$post){
  return $post instanceof \WP_Post && (int)$post->ID===66998?'%s':$format;
 };
 // Only the synchronous native Query #225 executed while rendering this QA draft.
 // Its regular publish-only behavior remains intact for every other Property.
 $draftQuery=static function($args,$query)use($propertyId,$fixtureIds){
  if((int)($query->id??0)!==225||
    (int)($args['queried_object_id']??0)!==$propertyId ||
    !in_array('units',(array)($args['post_type']??[]),true))return $args;
  $args['post_status']=['draft'];
  $args['post__in']=$fixtureIds;
  $args['posts_per_page']=count($fixtureIds);
  $args['orderby']='post__in';
  return $args;
 };
 try {
  add_filter('jet-engine/query-builder/types/posts-query/args',$draftQuery,999,2);
  add_filter('protected_title_format',$qaTitle,999,2);
  $frontend->set_listing(46402);
  $markup=$frontend->get_listing_item($sample);
 }catch(\Throwable $e){
  return '';
 }finally{
  remove_filter('jet-engine/query-builder/types/posts-query/args',$draftQuery,999);
  remove_filter('protected_title_format',$qaTitle,999);
  if(is_object($old))jet_engine()->listings->data->set_current_object($old);
  $frontend->reset_listing();
  if($previous)$frontend->set_listing($previous);
 }
 if(!is_string($markup)||!str_contains($markup,'jet-listing-grid--70099')||
  !str_contains($markup,'Classic Twin')||!str_contains($markup,'Family Suite'))return '';
 // Hidden source fragment. The JS adapter moves ONLY the native Units
 // widget into the real Blue Shadow Property option's existing Elementor
 // container; no second hotel option, Rate, or catalog relationship is created.
 return '<div id="mad4b-staging-units-sample" hidden aria-hidden="true"'
  .' data-mad4b-qa-property="66998" data-mad4b-target-property="35964"'
  .' data-mad4b-target-rate="61070">'
  .$markup.'</div>';
}
}
add_action('template_redirect',static function():void{
 if(!mad4b_units_preview_requested())return;
 nocache_headers();
 if(!headers_sent())header('X-Robots-Tag: noindex, nofollow',true);
},0);
add_action('wp_enqueue_scripts',static function():void{
 if(!mad4b_units_preview_is_source()||!is_singular('tours-and-activities')||
   (string)($_GET['mad4b_unit_quickview']??'')==='1')return;
 $l=__DIR__.'/mad4b-property-units-preview-assets/';$path=is_dir($l)?$l:((defined('WPMU_PLUGIN_DIR') ? WPMU_PLUGIN_DIR : WP_CONTENT_DIR . '/mu-plugins').'/mad4b-property-units-preview-assets/');$url=is_dir($l)?plugins_url('mad4b-property-units-preview-assets/',__FILE__):content_url('mu-plugins/mad4b-property-units-preview-assets/');
 wp_enqueue_style('mad4b-staging-property-units',$url.'preview.css',[],(string)filemtime($path.'preview.css'));
 wp_enqueue_script('mad4b-staging-property-units',$url.'preview.js',[],(string)filemtime($path.'preview.js'),true);
 if(mad4b_units_preview_requested()){
  try{
   (new \Elementor\Core\Files\CSS\Post(46402))->enqueue();
   (new \Elementor\Core\Files\CSS\Post(70099))->enqueue();
  }catch(\Throwable $ignored){}
 }
},90);
add_action('wp_footer',static function():void{
 if(!mad4b_units_preview_requested())return;
 echo mad4b_units_preview_qa_markup(); // Native JetEngine rendered HTML, no user input.
},45);
