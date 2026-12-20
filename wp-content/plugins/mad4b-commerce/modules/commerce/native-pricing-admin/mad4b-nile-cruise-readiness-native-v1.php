<?php
/**
 * Plugin Name: MAD4B Nile Cruise — Native Publish Readiness
 * Description: JetEngine fields remain draft-friendly. A narrow core WP status transition check validates persisted cruise Tour/Property/Rate dependencies; published Tours are not changed.
 * Version: 1.0.0
 */
defined('ABSPATH')||exit;
if(!class_exists('MAD4B_Nile_Cruise_Readiness_Native_V1',false)){
final class MAD4B_Nile_Cruise_Readiness_Native_V1 {
 const CONTRACT='mad4b.nile-cruise-readiness-native.v1';
 private static array $blocked=[];
 private static function ids($v):array {
  if(is_string($v))$v=maybe_unserialize($v);
  if(is_string($v))$v=$v!==''?explode(',',$v):[];
  if(!is_array($v))return [];
  $out=[];foreach($v as $x){if(!is_scalar($x))continue;$id=absint($x);if($id)$out[$id]=$id;}
  return array_values($out);
 }
 private static function issue(array &$errors,string $code,string $scope,int $id=0):void {
  $key=$scope.'|'.$id.'|'.$code;$errors[$key]=['code'=>$code,'scope'=>$scope,'id'=>$id];
 }
 private static function valid_rate(int $tour,int $rate,int $vessel,array $programs,array &$errors):void {
  $start=(string)get_post_meta($rate,'tour_rate_start_date',true);
  $end=(string)get_post_meta($rate,'tour_rate_end_date',true);
  $startDate=$start?strtotime($start):false;$endDate=$end?strtotime($end):false;
  if(!$startDate||!$endDate||$startDate>$endDate)
   self::issue($errors,'rate_season_dates_missing_or_invalid','rate',$rate);
  $season=get_post_meta($rate,'_mad4b_rate_auto_season_term_v1',true);
  $seasonId=is_array($season)?absint($season['term_id']??0):0;
  $seasonTerms=taxonomy_exists('season')?wp_get_object_terms($rate,'season',['fields'=>'ids']):[];
  if(!$seasonId && (!is_array($seasonTerms)||!$seasonTerms))
   self::issue($errors,'season_source_not_verified','rate',$rate);
  $term=absint(get_post_meta($rate,'related_program_term_id',true));
  if(!$term && count($programs)===1)$term=$programs[0];
  if(!$term||!in_array($term,$programs,true))
   self::issue($errors,'rate_program_unlinked_or_ambiguous','rate',$rate);
  if($term&&class_exists('MAD4B_Cruise_Program_Composer_V1',false)){
   $definition=MAD4B_Cruise_Program_Composer_V1::definition($term);
   if($definition){
    $variant=sanitize_key((string)get_post_meta($rate,'mad4b_cruise_route_variant_v1',true));
    $plan=MAD4B_Cruise_Program_Composer_V1::compose($term,$variant);
    if(($plan['status']??'')!=='preview_requires_supplier_confirmation')
      self::issue($errors,'cruise_route_variant_missing_or_invalid','rate',$rate);
    if((string)get_post_meta($rate,'mad4b_cruise_supplier_confirmed_v1',true)!=='1')
      self::issue($errors,'cruise_supplier_confirmation_required','rate',$rate);
   }
  }
  if(function_exists('shared_product_cruise_rate_program_valid_v1')
    && !shared_product_cruise_rate_program_valid_v1($tour,$rate))
    self::issue($errors,'existing_rate_program_contract_failed','rate',$rate);
  $properties=self::ids(get_post_meta($rate,'related_properties_id',true));
  $stages=get_post_meta($rate,'_booking_experience_stay_stages_v1',true);
  if(is_array($stages))foreach($stages as $stage){
    if(is_array($stage))$properties=array_merge($properties,self::ids($stage['properties']??[]));
  }
  if($vessel&&!in_array($vessel,$properties,true))
    self::issue($errors,'rate_does_not_include_selected_vessel','rate',$rate);
  if(!trim((string)get_post_meta($rate,'unit_type',true)))
    self::issue($errors,'occupancy_price_unit_missing','rate',$rate);
  $adultPrice=false;
  foreach(['single_price','double_price','triple_price'] as $field){
    $value=get_post_meta($rate,$field,true);
    if(is_scalar($value)&&is_numeric($value)&&(float)$value>0)$adultPrice=true;
  }
  if(!$adultPrice)self::issue($errors,'rate_adult_occupancy_prices_missing','rate',$rate);
  // Default ages/child bands are NOT evidence of approved child pricing.
  $policy=null;
  if(class_exists('MAD4B_Age_Occupancy_Registry',false))
    $policy=MAD4B_Age_Occupancy_Registry::policy(['domain'=>'tour','product_id'=>$tour,'rate_id'=>$rate]);
  if(is_wp_error($policy)||!is_array($policy)||($policy['policy']['age_pricing_enabled']??false)!==true)
    self::issue($errors,'age_and_minor_pricing_not_verified','rate',$rate);
 }
 public static function inspect(int $tour):array {
  $errors=[];$checks=[];
  $mode=(string)get_post_meta($tour,'tour_mode',true);
  $out=['contract'=>self::CONTRACT,'tour_id'=>$tour,'mode'=>$mode,
    'applicable'=>$mode==='cruise_tour','ready'=>true,'errors'=>[],'checks'=>[],
    'read_only'=>true,'available_for_booking'=>false];
  if(get_post_type($tour)!=='tours-and-activities'||$mode!=='cruise_tour')return $out;
  $vessel=absint(get_post_meta($tour,'tour_cruise_property_id',true));
  if(!class_exists('MAD4B_Tour_Cruise_Property_Field_V1',false)
     ||!MAD4B_Tour_Cruise_Property_Field_V1::is_cruise_property($vessel))
    self::issue($errors,'cruise_property_missing_or_invalid','tour',$tour);
  $checks['vessel_id']=$vessel;
  if(class_exists('MAD4B_Nile_Intelligent_Inheritance_V1',false)){
    $inherited=MAD4B_Nile_Intelligent_Inheritance_V1::resolve($tour);
    $checks['nile_tour_type_ids']=array_column($inherited['explicit'],'term_id');
    $checks['suggested_inherited_tour_type_ids']=array_column($inherited['inherited'],'term_id');
    $checks['vessel_rating_source']='property_stars';
    foreach($inherited['issues'] as $inIssue){
      $code=(string)($inIssue['code']??'');
      $high=(string)($inIssue['severity']??'')==='high';
      if($high)self::issue($errors,'inheritance_'.$code,'tour',$tour);
    }
    if($inherited['needs_materialization_review'])
      self::issue($errors,'tour_type_not_linked_for_archive_filters','tour',$tour);
    if(!array_filter($inherited['explicit'],fn($t)=>($t['axis']??'')!=='cruise_root'))
      self::issue($errors,'specific_nile_tour_type_required','tour',$tour);
  }else self::issue($errors,'intelligent_inheritance_resolver_unavailable','tour',$tour);
  if(class_exists('MAD4B_Nile_Tour_Facts_Minimum_V1',false)){
    $facts=MAD4B_Nile_Tour_Facts_Minimum_V1::audit($tour);
    $checks['minimum_tour_facts']=$facts['facts_summary']??[];
    foreach((array)($facts['missing_required']??[]) as $missing){
      // A diagnostic code, never a fabricated default. The native term
      // relationship must exist before this Tour can be published.
      $scope=(string)$missing==='boards'?'property':'tour';
      $source=$scope==='property'?absint($facts['fields']['boards']['selected_property_id']??0):$tour;
      self::issue($errors,'minimum_tour_fact_'.sanitize_key((string)$missing).'_unverified',$scope,$source?:$tour);
    }
  }else self::issue($errors,'minimum_tour_facts_auditor_unavailable','tour',$tour);
  $raw=self::ids(get_post_meta($tour,'related_program_terms',true));
  $programs=[];$root=get_terms(['taxonomy'=>'programs','slug'=>'egypt-nile-cruises','hide_empty'=>false]);
  $rootId=(!is_wp_error($root)&&count($root)===1)?(int)$root[0]->term_id:0;
  foreach($raw as $id){
   $term=get_term($id,'programs');
   if(!$rootId||!$term instanceof WP_Term||(int)$term->parent!==$rootId){
    self::issue($errors,'program_not_nile_cruise_taxonomy_child','program',$id);continue;
   }
   $programs[]=$id;
   if(class_exists('MAD4B_Cruise_Program_Context_V1',false)){
    $p=MAD4B_Cruise_Program_Context_V1::program($id);
    if(!$p||!in_array((string)($p['itinerary_status']??''),['day_by_day','combined_route_variant_required'],true))
      self::issue($errors,'program_itinerary_incomplete','program',$id);
   }
  }
  if(!$programs)self::issue($errors,'cruise_program_required','tour',$tour);
  $checks['program_ids']=$programs;
  if(class_exists('MAD4B_Nile_Program_Itinerary_Bridge_V1',false)){
   $source=MAD4B_Nile_Program_Itinerary_Bridge_V1::audit($tour);
   // Read-only editorial signals. Incomplete translated text is not an
   // invented excursion, and cannot independently issue checkout clearance.
   $checks['itinerary_source']=$source['source']??'unknown';
   $checks['itinerary_property_id']=absint($source['property_id']??0);
   $checks['itinerary_programs']=(array)($source['programs']??[]);
   $checks['itinerary_combined_route_choice_required']=(array)($source['combined_program_ids_requiring_rate_route']??[]);
   $checks['itinerary_locale_warnings']=(array)($source['localized_content_warnings']??[]);
  }
  $gallery=get_post_meta($tour,'gallery',true);
  $photos=is_array($gallery)?array_filter($gallery):array_filter(explode(',',(string)$gallery));
  if(count($photos)<5)self::issue($errors,'gallery_fewer_than_5','tour',$tour);
  $checks['gallery_count']=count($photos);
  if($vessel&&get_post_type($vessel)==='properties'){
    $terms=wp_get_object_terms($vessel,'amenities',['fields'=>'ids']);
    if(is_wp_error($terms)||!$terms)
      self::issue($errors,'vessel_amenities_need_content_job_review','property',$vessel);
    $checks['vessel_amenities_count']=is_array($terms)?count($terms):0;
  }
  $rates=get_posts(['post_type'=>'tour-rates','post_status'=>'publish',
    'posts_per_page'=>1000,'no_found_rows'=>true,'fields'=>'ids','no_found_rows'=>true,'suppress_filters'=>true,
    'meta_query'=>[['key'=>'related_tour_id','value'=>(string)$tour,'compare'=>'=']]]);
  $checks['published_rate_ids']=array_values(array_map('intval',$rates));
  if(!$rates)self::issue($errors,'published_tour_rate_required','tour',$tour);
  foreach($rates as $rate)self::valid_rate($tour,(int)$rate,$vessel,$programs,$errors);
  $groups=[
   'extras'=>['tour_extras_status','tour_optional_extras','tours-and-activities'],
   'vehicles'=>['tour_vehicles_transport_status','vehicles_transport_services','transportations'],
   'train'=>['tour_train_transport_status','train_transport_services','transportations'],
   'air'=>['tour_air_transport_status','air_transport_services','transportations']];
  foreach($groups as $group=>$cfg){[$flag,$field,$posttype]=$cfg;
    if((string)get_post_meta($tour,$flag,true)!=='1')continue;
    $ids=self::ids(get_post_meta($tour,$field,true));
    $eligible=0;
    foreach($ids as $id){
      if(get_post_type($id)!==$posttype || get_post_status($id)!=='publish'){
        self::issue($errors,'enabled_optional_service_unpublished_or_missing',$group,$id);continue;
      }
      if($group==='extras'){
        if(!in_array((string)get_post_meta($id,'tour_mode',true),['activity','extra_trip'],true)
         ||(string)get_post_meta($id,'tour_public_status',true)==='0'){
          self::issue($errors,'optional_extra_not_publicly_eligible',$group,$id);continue;
        }
      }elseif(class_exists('Shared_Product_Presentation_Transport_Context_v1',false)){
        $candidate=Shared_Product_Presentation_Transport_Context_v1::candidate($id,$group);
        if(empty($candidate['ok'])){self::issue($errors,'optional_transport_invalid_or_wrong_mode',$group,$id);continue;}
      }
      $eligible++;
    }
    if($group==='extras'){
      $customEnabled=in_array((string)get_post_meta($tour,'custom_optional_extras',true),['true','1','on'],true);
      $custom=get_post_meta($tour,'custom_extra_items',true);
      $customRows=$customEnabled && is_array($custom)?count(array_filter($custom,fn($x)=>is_array($x)&&trim((string)($x['title']??''))!=='')):0;
      if(!$eligible&&$customRows)
        self::issue($errors,'custom_only_extras_frontend_renderer_not_verified','extras',$tour);
      elseif(!$eligible)self::issue($errors,'enabled_optional_extras_have_no_eligible_items','extras',$tour);
    }elseif(!$eligible)self::issue($errors,'enabled_transport_has_no_eligible_choices',$group,$tour);
    $checks[$group.'_eligible']=$eligible;
  }
  $out['checks']=$checks;
  $out['errors']=array_values($errors);
  $out['ready']=!$errors;
  return $out;
 }
 public static function gate(array $data,array $postarr,array $raw,bool $update):array {
  if(($data['post_type']??'')!=='tours-and-activities'
   ||($data['post_status']??'')!=='publish')return $data;
  $id=absint($postarr['ID']??0);
  // First publish must read persisted JetEngine meta. If Tour Mode changes
  // to Cruise in the SAME request, save it as Draft first, then re-audit.
  $submitted=sanitize_key((string)($raw['meta_input']['tour_mode']??$postarr['meta_input']['tour_mode']??$_POST['tour_mode']??''));
  if($id && get_post_status($id)==='publish')return $data;
  if(!$id){
    // Without a Tour Mode, no Tour can be considered publication-ready.
    if($submitted==='' || $submitted==='cruise_tour')$data['post_status']='draft';
    return $data;
  }
  $stored=(string)get_post_meta($id,'tour_mode',true);
  if($submitted==='cruise_tour'&&$stored!=='cruise_tour'){
    $data['post_status']='draft';
    self::$blocked[$id]=['ready'=>false,'errors'=>[['code'=>'save_cruise_mode_as_draft_then_recheck']]];
    return $data;
  }
  $mode=$stored;
  if($mode===''){
    $data['post_status']='draft';
    self::$blocked[$id]=['ready'=>false,'errors'=>[['code'=>'tour_mode_required_for_publication']]];
    return $data;
  }
  if($mode!=='cruise_tour')return $data;
  $audit=self::inspect($id);
  if(!$audit['ready']){
    $data['post_status']='draft';
    self::$blocked[$id]=$audit;
  }
  return $data;
 }
 public static function redirect(string $url):string {
  if(!self::$blocked)return $url;
  return add_query_arg('mad4b_nile_publish_blocked','1',$url);
 }
 public static function metabox(WP_Post $post):void {
  if(!current_user_can('edit_post',$post->ID))return;
  $result=self::inspect($post->ID);
  echo '<div style="padding:8px 0;line-height:1.6">';
  if(!$result['applicable'])echo '<p>Applies when Tour Mode = Cruise Tour.</p>';
  else{
    echo '<p><strong>'.($result['ready']?'Ready to Publish':'Not Ready to Publish').'</strong> — '.count($result['errors']).' unresolved requirements. Draft saves stay available.</p>';
    if(!$result['ready']){
      echo '<ol>';foreach($result['errors'] as $x){
        echo '<li>'.esc_html(str_replace('_',' ',(string)$x['code'])).' <code>'.esc_html($x['scope']).' #'.esc_html((string)$x['id']).'</code></li>';
      }echo '</ol>';
    }
    $translation=(array)($result['checks']['itinerary_locale_warnings']??[]);
    if($translation){
      echo '<p><strong>Itinerary translation review:</strong> '.count($translation).' source-backed content gaps. Original Program text is displayed read-only until translated; commercial readiness remains independent.</p>';
      echo '<ul>';foreach(array_slice($translation,0,12) as $warning){
       echo '<li>'.esc_html((string)($warning['code']??'unverified')).' — '.esc_html((string)($warning['locale']??''))
        .' Program #'.esc_html((string)absint($warning['canonical_program_id']??0)).'</li>';
      }echo '</ul>';
    }
  }
  echo '<p>Read-only preflight. Existing published Tours are not modified. Payment, stock and live booking availability remain separate.</p></div>';
 }
 public static function add_box():void {
  add_meta_box('mad4b-nile-native-publish-readiness','MAD4B · Nile Cruise Ready to Publish',
   [self::class,'metabox'],'tours-and-activities','normal','high');
 }
 public static function notice():void {
  if(empty($_GET['mad4b_nile_publish_blocked']))return;
  echo '<div class="notice notice-error"><p>Nile Cruise was saved as Draft because required Property, Program, Rate or optional-service checks are incomplete. Review the MAD4B Ready to Publish panel.</p></div>';
 }
 public static function cli($args,$flags):void {
  $tour=absint($args[0]??0);
  if(!$tour||get_post_type($tour)!=='tours-and-activities')WP_CLI::error('Tour ID required');
  WP_CLI::line(wp_json_encode(self::inspect($tour),JSON_PRETTY_PRINT|JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES));
 }
}
add_filter('wp_insert_post_data',[MAD4B_Nile_Cruise_Readiness_Native_V1::class,'gate'],30,4);
add_filter('redirect_post_location',[MAD4B_Nile_Cruise_Readiness_Native_V1::class,'redirect'],30,1);
add_action('add_meta_boxes_tours-and-activities',[MAD4B_Nile_Cruise_Readiness_Native_V1::class,'add_box'],30);
add_action('admin_notices',[MAD4B_Nile_Cruise_Readiness_Native_V1::class,'notice']);
if(defined('WP_CLI')&&WP_CLI)WP_CLI::add_command('mad4b nile-ready',[MAD4B_Nile_Cruise_Readiness_Native_V1::class,'cli']);
}
