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
     if(!is_array($stage)||!in_array($stage['lodging_kind']??'',['hotel','resort'],true))continue;
     $key=(string)($stage['stage_key']??'');
     $where=MAD4B_Package_Stage_Rate_Guard_V1::stageScope($source,$stage);
     if(($where['status']??'')==='mapped'&&!empty($where['accepted_term_ids']))
       $scope[$key]=array_map('intval',(array)$where['accepted_term_ids']);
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
 public static function hasPublishedPrice(int $extra):bool {
   if($extra<1 || get_post_status($extra)!=='publish')return false;
   if(in_array(strtolower((string)get_post_meta($extra,'stop_sale',true)),['1','yes','true'],true))return false;
   $synced_cost=(float)get_post_meta($extra,'tour_start_cost',true);
   $synced_at=(string)get_post_meta($extra,'tour_cost_last_synced_at',true);
   $sync_status=(string)get_post_meta($extra,'tour_cost_sync_status',true);
   if($synced_cost>0 && ($synced_at!=='' || $sync_status!==''))return true;
   $start_price=(float)get_post_meta($extra,'start_price',true);
   if($start_price>0)return true;
   $min_price=(float)get_post_meta($extra,'min_price',true);
   return $min_price>0;
 }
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
   $has_rule=is_array($rule) && (int)($rule['canonical_extra']??0)===$child &&
      (int)($rule['canonical_package']??0)===$parent;
   $day=$has_rule?(int)($rule['day']??0):0;
   $manual=$has_rule?(string)($rule['manual_override']??''):'';
   if($manual==='request_only')
      return ['scope'=>'package','status'=>'request_only','reason'=>'manual_override_request_only','day'=>$day];
   if($has_rule && !empty($rule['reservation_confirmed']) && !empty($rule['supplier_cost_approved']) &&
      ($rule['selection_type']??'')!=='request_only_preview')
      return ['scope'=>'package','status'=>'supplier_schedule_approved_not_rate_price_authority','day'=>$day];
   if(self::hasPublishedPrice($child))
      return ['scope'=>'package','status'=>'published_priced_extra_eligible','day'=>$day];
   if(!$has_rule)
      return ['scope'=>'package','status'=>'request_only','reason'=>'day_or_parent_schedule_missing'];
   return ['scope'=>'package','status'=>'request_only',
     'reason'=>(string)($rule['status']??'schedule_supplier_not_approved'),'day'=>$day];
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
 private static function linkedExtras(int $post_id):array {
   $raw=get_post_meta($post_id,'tour_optional_extras',true);
   if(is_string($raw))$raw=maybe_unserialize($raw);
   if(is_string($raw))$raw=explode(',',$raw);
   if(!is_array($raw))return [];
   $ids=[];
   foreach($raw as $v){
     if(is_scalar($v)&&ctype_digit(trim((string)$v))){
       $id=absint($v);
       if($id>0&&$id!==$post_id)$ids[$id]=$id;
     }
   }
   return array_values($ids);
 }
 public static function registerMetabox():void {
   global $post;
   if(!$post||$post->post_type!=='tours-and-activities')return;
   if(!self::linkedExtras((int)$post->ID))return;
   add_meta_box(
     'mad4b_optional_extras_schedule_box',
     'MAD4B Optional Extras Schedule & Approval',
     [self::class,'renderMetabox'],
     'tours-and-activities',
     'normal',
     'default'
   );
 }
 public static function renderMetabox($post):void {
   $parent=self::original((int)$post->ID);
   $extras=self::linkedExtras((int)$post->ID);
   $rules=get_post_meta($parent,'_mad4b_optional_extras_schedule_v1',true);
   $rules=is_array($rules)?$rules:[];
   wp_nonce_field('mad4b_optional_extras_schedule_save','mad4b_optional_extras_schedule_nonce');
   echo '<p class="description">Control each linked optional extra mode: <strong>Auto</strong> includes any extra with a published/synced price in Calculation &amp; Pay in Advance; <strong>Force Approved</strong> marks supplier/reservation confirmed; <strong>Force Request Only</strong> excludes it from checkout and asks for a quote.</p>';
   echo '<table class="widefat striped" style="margin-top:8px"><thead><tr>';
   echo '<th>Extra</th><th>Prices / Sync</th><th>Mode</th><th>Day</th><th>Hours</th><th>Flags</th><th>Policy Note</th>';
   echo '</tr></thead><tbody>';
   foreach($extras as $eid){
     $child=self::original($eid);
     $r=is_array($rules[$child]??$rules[(string)$child]??null)?($rules[$child]??$rules[(string)$child]):[];
     $manual=(string)($r['manual_override']??'auto');
     if(!in_array($manual,['auto','approved','request_only'],true))$manual='auto';
     $day=(int)($r['day']??0);
     $hours=(string)($r['hours']??'');
     $policy=(string)($r['policy']??'');
     $sup=!empty($r['supplier_cost_approved']);
     $res=!empty($r['reservation_confirmed']);
     $sp=(string)get_post_meta($child,'start_price',true);
     $sc=(string)get_post_meta($child,'tour_start_cost',true);
     $curr=(string)(get_post_meta($child,'tour_base_currency',true)?:'USD');
     $sa=(string)get_post_meta($child,'tour_cost_last_synced_at',true);
     $eff=self::optionalPriceStatus((int)$post->ID,$eid);
     $name='mad4b_opt_sched['.(int)$child.']';
     echo '<tr>';
     echo '<td><strong>#'.(int)$child.'</strong> '.esc_html(get_the_title($child)).'<br><code>'.esc_html($eff['status']??'').'</code></td>';
     echo '<td>start_price: <strong>'.esc_html($sp!==''?$sp:'—').'</strong> '.esc_html($curr).'<br>sheet_cost: <strong>'.esc_html($sc!==''?$sc:'—').'</strong>'.($sa?'<br><small>'.esc_html(substr($sa,0,10)).'</small>':'').'</td>';
     echo '<td><select name="'.esc_attr($name).'[manual_override]">';
     foreach(['auto'=>'Auto (eligible if priced)','approved'=>'Force Approved','request_only'=>'Force Request Only'] as $k=>$lbl){
       echo '<option value="'.esc_attr($k).'"'.selected($manual,$k,false).'>'.esc_html($lbl).'</option>';
     }
     echo '</select></td>';
     echo '<td><input type="number" min="0" max="90" name="'.esc_attr($name).'[day]" value="'.esc_attr((string)$day).'" style="width:60px"></td>';
     echo '<td><input type="text" name="'.esc_attr($name).'[hours]" value="'.esc_attr($hours).'" style="width:120px"></td>';
     echo '<td><label><input type="checkbox" name="'.esc_attr($name).'[supplier_cost_approved]" value="1"'.checked($sup,true,false).'> Supplier</label><br>';
     echo '<label><input type="checkbox" name="'.esc_attr($name).'[reservation_confirmed]" value="1"'.checked($res,true,false).'> Confirmed</label></td>';
     echo '<td><textarea name="'.esc_attr($name).'[policy]" rows="2" style="width:100%;min-width:160px">'.esc_textarea($policy).'</textarea></td>';
     echo '</tr>';
   }
   echo '</tbody></table>';
 }
 public static function saveMetabox(int $post_id,$post):void {
   if(defined('DOING_AUTOSAVE')&&DOING_AUTOSAVE)return;
   if(wp_is_post_revision($post_id)||!$post||$post->post_type!=='tours-and-activities')return;
   if(!isset($_POST['mad4b_optional_extras_schedule_nonce'])||
      !wp_verify_nonce(sanitize_text_field(wp_unslash($_POST['mad4b_optional_extras_schedule_nonce'])),'mad4b_optional_extras_schedule_save'))return;
   if(!current_user_can('edit_post',$post_id))return;
   $posted=$_POST['mad4b_opt_sched']??null;
   if(!is_array($posted))return;
   $parent=self::original($post_id);
   $allowed=array_map([self::class,'original'],self::linkedExtras($post_id));
   $existing=get_post_meta($parent,'_mad4b_optional_extras_schedule_v1',true);
   $existing=is_array($existing)?$existing:[];
   foreach($posted as $raw_id=>$row){
     if(!is_array($row)||!ctype_digit((string)$raw_id))continue;
     $child=(int)$raw_id;
     if(!in_array($child,$allowed,true))continue;
     $prev=is_array($existing[$child]??$existing[(string)$child]??null)?($existing[$child]??$existing[(string)$child]):[];
     $manual=sanitize_key((string)($row['manual_override']??'auto'));
     if(!in_array($manual,['auto','approved','request_only'],true))$manual='auto';
     $sup=!empty($row['supplier_cost_approved'])||$manual==='approved';
     $res=!empty($row['reservation_confirmed'])||$manual==='approved';
     $prev['canonical_package']=$parent;
     $prev['canonical_extra']=$child;
     $prev['child_id']=$child;
     $prev['manual_override']=$manual;
     $prev['day']=max(0,min(90,(int)($row['day']??0)));
     $prev['hours']=sanitize_text_field(wp_unslash((string)($row['hours']??'')));
     $prev['policy']=sanitize_textarea_field(wp_unslash((string)($row['policy']??'')));
     $prev['supplier_cost_approved']=$manual==='request_only'?false:$sup;
     $prev['reservation_confirmed']=$manual==='request_only'?false:$res;
     if($manual==='approved'){
       $prev['selection_type']='approved_selectable';
     }elseif($manual==='request_only'){
       $prev['selection_type']='request_only_preview';
     }else{
       $prev['selection_type']='auto_priced_eligible';
     }
     $existing[(string)$child]=$prev;
   }
   update_post_meta($parent,'_mad4b_optional_extras_schedule_v1',$existing);
 }
 public static function boot():void {
   add_filter('shared_product_tour_rate_search_results',[self::class,'search'],25,3);
   add_action('add_meta_boxes_tours-and-activities',[self::class,'registerMetabox']);
   add_action('save_post_tours-and-activities',[self::class,'saveMetabox'],20,2);
 }
}
MAD4B_Package_Rate_Component_Contract_V1::boot();
}
