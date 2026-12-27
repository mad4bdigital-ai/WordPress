<?php
/**
 * Plugin Name: MAD4B Package Rate Component Scope v1
 * Description: Read-only itinerary/tier-scoped rate choices; prevents known wrong-destination Properties and false transport-rate associations.
 * Version: 1.0.0
 */
defined('ABSPATH')||exit;
if(!class_exists('MAD4B_Package_Rate_Component_Contract_V1',false)){
final class MAD4B_Package_Rate_Component_Contract_V1{
 const CONTRACT='mad4b.package-rate-components.v1';
 private static array $scopeCache=[];
 private static function ids($raw,string $type):array{
  if(is_string($raw)){ $u=maybe_unserialize($raw);$raw=$u!==$raw?$u:preg_split('/[,|]/',$raw);}
  if(!is_array($raw))$raw=[$raw];
  $ids=[];
  foreach($raw as $v)if(is_scalar($v)&&ctype_digit((string)$v) && (int)$v>0 && get_post_type((int)$v)===$type)$ids[(int)$v]=(int)$v;
  return array_values($ids);
 }
 private static function original(int $tour):int{
   if(class_exists('MAD4B_Package_Stage_Rate_Guard_V1',false))
      return MAD4B_Package_Stage_Rate_Guard_V1::canonicalTour($tour)?:$tour;
   return (int)apply_filters('wpml_object_id',$tour,'tours-and-activities',true,'en')?:$tour;
 }
 // Stage Guard resolves its accepted terms in the English source locale.
 private static function canonicalDestinations(array $terms):array{
   $ids=[];
   foreach($terms as $term){
     $id=(int)$term;
     if($id<=0)continue;
     $source=(int)apply_filters('wpml_object_id',$id,'destinations',false,'en');
     // An unmapped term may match only its own exact ID.
     $ids[]=$source>0?$source:$id;
   }
   return array_values(array_unique($ids));
 }
 public static function ratePropertyScope(int $rate):array{
   $cacheKey=$rate.':'.(string)apply_filters('wpml_current_language',null);
   if(isset(self::$scopeCache[$cacheKey]))return self::$scopeCache[$cacheKey];
   $output=['contract'=>self::CONTRACT,'rate_id'=>$rate,'status'=>'not_package','verified_geo'=>false,'stage_keys'=>[],'property_ids'=>[],'legacy_rate'=>true];
   if(get_post_type($rate)!=='tour-rates')return self::$scopeCache[$cacheKey]=$output+['reason'=>'invalid_rate'];
   $tour=(int)get_post_meta($rate,'related_tour_id',true);
   if(!$tour || !class_exists('MAD4B_Package_Stage_Rate_Guard_V1',false) ||
      !MAD4B_Package_Stage_Rate_Guard_V1::applies($tour))return self::$scopeCache[$cacheKey]=$output;
   $output['legacy_rate']=(string)get_post_meta($rate,'_shared_generated_rate_key',true)==='';
   $source=self::original($tour);
   $plan=get_post_meta($source,'_mad4b_package_accommodation_source_plan_v1',true);
   if(!is_array($plan)||!is_array($plan['stages']??null)){
      $output['status']='source_plan_missing';
      return self::$scopeCache[$cacheKey]=$output;
   }
   $keys=self::ids(get_post_meta($rate,'related_properties_id',true),'properties');
   $output['property_ids']=$keys;
   if(!$keys){
      $output['status']='no_rate_property';
      return self::$scopeCache[$cacheKey]=$output;
   }
   $scope=[];
   foreach($plan['stages'] as $stage){
     if(!is_array($stage)||!in_array($stage['lodging_kind']??'',['hotel','resort','cruise','nile_cruise','dahabiya','boat','vessel'],true))continue;
     $key=(string)($stage['stage_key']??'');
     $where=MAD4B_Package_Stage_Rate_Guard_V1::stageScope($source,$stage);
     if(($where['status']??'')==='mapped'&&!empty($where['accepted_term_ids'])){
       $scope[$key]=array_map('intval',(array)$where['accepted_term_ids']);
     }elseif(in_array($stage['lodging_kind']??'',['cruise','nile_cruise','dahabiya','boat','vessel'],true)){
       $td=wp_get_object_terms($source,'destinations',['fields'=>'ids']);
       if(!is_wp_error($td)&&$td)$scope[$key]=self::canonicalDestinations($td);
     }
   }
   if(!$scope){
     $output['status']='no_mapped_accommodation_stages';
     return self::$scopeCache[$cacheKey]=$output;
   }
   $unverified=false;$mismatched=[];$matched=[];
   foreach($keys as $property){
     $dest=wp_get_object_terms($property,'destinations',['fields'=>'ids']);
     if(is_wp_error($dest)||!$dest){$unverified=true;continue;}
     $dest=self::canonicalDestinations($dest);$valid=false;
     foreach($scope as $key=>$accepted)if(array_intersect($dest,$accepted)){
        $matched[$key]=true;$valid=true;
     }
     if(!$valid)$mismatched[]=$property;
   }
   $output['stage_keys']=array_keys($matched);
   $output['mismatched_property_ids']=$mismatched;
   $output['status']=$mismatched?'destination_mismatch':
       ($unverified?'property_destination_unverified':'matched_to_some_stages_only');
   $output['verified_geo']=!$mismatched && !$unverified;
   // Matching one stage is NOT verification of all stays, their unit price or
   // their inclusions. The original Stage Guard remains rate-generation owner.
   $output['all_stays_verified']=false;
   return self::$scopeCache[$cacheKey]=$output;
 }
 private static function nativeTransport(int $rate):array{
   $raw=get_post_meta($rate,'_mad4b_transport_stages_v1',true);
   if(is_array($raw)&&is_array($raw['stages']??null))$raw=$raw['stages'];
   $optional=[];$included=[];
   foreach((array)$raw as $stage){
     if(!is_array($stage))continue;
     $ids=self::ids($stage['transport_ids']??[],'transportations');
     if(!$ids)continue;
     $required=filter_var($stage['required']??false,FILTER_VALIDATE_BOOLEAN);
     $day=isset($stage['day_offset'])?(int)$stage['day_offset']+1:null;
     foreach($ids as $id){
       $entry=['id'=>$id,'name'=>get_the_title($id),'url'=>get_permalink($id),
         'image'=>get_the_post_thumbnail_url($id,'medium')?:'','day'=>$day,
         'stage_key'=>(string)($stage['key']??''),'rate_id'=>$rate,
         'price_status'=>'native_transport_cost_review_required',
         'scope'=>'rate_itinerary_stage','included'=>$required];
       if($required)$included[$id]=$entry;
       else $optional[$id]=$entry;
     }
   }
   return ['optional'=>array_values($optional),'included'=>array_values($included)];
 }
 /** A scheduled editorial Extra is a customer preference, not a certified
  * additional price. All Package extras require a dated supplier approval
  * before entering numeric Booking/Form 6 previews. Nonpackages retain their
  * existing pricing contracts. */
 public static function optionalPriceStatus(int $tour,int $extra):array {
   $out=['scope'=>'non_package_legacy','status'=>'existing_extra_price_policy'];
   if($tour<1 || $extra<1 || get_post_type($extra)!=='tours-and-activities')
      return ['scope'=>'invalid','status'=>'request_only'];
   if(!class_exists('MAD4B_Package_Stage_Rate_Guard_V1',false) ||
      !MAD4B_Package_Stage_Rate_Guard_V1::applies($tour))return $out;
   $parent=self::original($tour);
   $child=self::original($extra);
   $rules=get_post_meta($parent,'_mad4b_optional_extras_schedule_v1',true);
   $rule=is_array($rules)?($rules[$child]??$rules[(string)$child]??null):null;
   if(!is_array($rule) || (int)($rule['canonical_extra']??0)!==$child ||
      (int)($rule['canonical_package']??0)!==$parent)
      return ['scope'=>'package','status'=>'request_only','reason'=>'day_or_parent_schedule_missing'];
   if(empty($rule['reservation_confirmed']) || empty($rule['supplier_cost_approved']) ||
      ($rule['selection_type']??'')==='request_only_preview')
      return ['scope'=>'package','status'=>'request_only',
        'reason'=>(string)($rule['status']??'schedule_supplier_not_approved'),
        'day'=>(int)($rule['day']??0)];
   return ['scope'=>'package','status'=>'supplier_schedule_approved_not_rate_price_authority',
      'day'=>(int)($rule['day']??0)];
 }
 private static function extrasForRate(int $rate,array $rows):array{
   $tour=(int)get_post_meta($rate,'related_tour_id',true);
   $schedule=get_post_meta(self::original($tour),'_mad4b_optional_extras_schedule_v1',true);
   $schedule=is_array($schedule)?$schedule:[];
   foreach($rows as &$entry){
     $id=(int)($entry['id']??0);
     $s=$schedule[$id]??$schedule[(string)$id]??[];
     $s=is_array($s)?$s:[];
     $entry['scope']='tour_catalog_preview_not_rate_included';
     $entry['included']=false;
     $entry['day']=isset($s['day'])?(int)$s['day']:null;
     $entry['price_status']=(!empty($s['reservation_confirmed'])&&!empty($s['supplier_cost_approved']))
         ?'supplier_review_recorded_rate_price_still_required':'request_quote_until_schedule_and_supplier_verified';
   }unset($entry);
   return $rows;
 }
 public static function search(array $result,$tour=0,$choices=[]):array{
   if(!is_array($result)||!is_array($result['results']??null))return $result;
   // Cruise, day tour, and transfer search contracts remain untouched.
   if(!class_exists('MAD4B_Package_Stage_Rate_Guard_V1',false) ||
      !MAD4B_Package_Stage_Rate_Guard_V1::applies((int)$tour))return $result;
   $chosenRate=absint($choices['rate_id']??0);
   $kept=[];
   foreach($result['results'] as $item){
      $rate=(int)($item['rate_id']??0);
      if(!$rate||($chosenRate&&$chosenRate!==$rate))continue;
      $scope=self::ratePropertyScope($rate);
      // A Property that belongs to Hurghada cannot be advertised as the
      // accommodation for a Package with only Cairo/Sharm hotel stages.
      if($scope['status']==='destination_mismatch')continue;
      $item['component_contract']=self::CONTRACT;
      $item['property_stage_scope']=$scope;
      $rel=is_array($item['related_options']??null)?$item['related_options']:[];
      $transport=self::nativeTransport($rate);
      $rel['included_transportation']=$transport['included'];
      $rel['transportation']=['rate_stage'=>$transport['optional']];
      $rel['transport_scope']='native_rate_stage_only_no_tour_meta_fallback';
      $rel['optional_tours']=self::extrasForRate($rate,(array)($rel['optional_tours']??[]));
      $rel['optional_tour_scope']='tour_level_catalog_day_request_only_not_included_in_rate';
      $rel['status']='scope_matched_not_supplier_cost_confirmation';
      $item['related_options']=$rel;
      $kept[]=$item;
   }
   $result['results']=$kept;
   $result['count']=count($kept);
   $result['component_contract']=self::CONTRACT;
   return $result;
 }
 public static function boot():void {
   add_filter('shared_product_tour_rate_search_results',[self::class,'search'],25,3);
 }
}
MAD4B_Package_Rate_Component_Contract_V1::boot();
}
