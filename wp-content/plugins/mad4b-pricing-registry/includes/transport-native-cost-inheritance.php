<?php
/**
 * Resolves original JetEngine Transportation → Transport Rate → Tour Rate
 * inheritance for admin-only simulation. Never copies prices into post meta,
 * approves inventory, or exposes a checkout endpoint.
 */
defined('ABSPATH') || exit;
final class MAD4B_Transport_Native_Cost_Inheritance_V1 {
 const SOURCE_ROWS='trans_vehicle_cost_overrides_v1';
 const RATE_MODE='trans_cost_model_mode';
 const METRICS=['fixed','per_km','per_drive_min','per_wait_min',
  'overnight','min_fare','deadhead_pct'];
 const LIMITS=[
  'fixed'=>200000,'per_km'=>10000,'per_drive_min'=>1000,
  'per_wait_min'=>1000,'overnight'=>100000,'min_fare'=>200000,
  'deadhead_pct'=>200
 ];
 private static function valid_amount($value,string $key){
  if(!is_scalar($value)||is_bool($value)||!is_numeric($value)||
    !is_finite((float)$value)||(float)$value<0||
    (float)$value>self::LIMITS[$key])
   return new WP_Error('transport_cost_override_amount_invalid');
  return round((float)$value,4);
 }
 private static function normalized_ids($raw):array {
  if(is_string($raw)) {
   if($raw===''||$raw==='[]')return [];
   $parsed=json_decode($raw,true);
   if(is_array($parsed))$raw=$parsed;
   elseif(ctype_digit($raw))$raw=[(int)$raw];
   else $raw=preg_split('/[,|]/',$raw);
  }
  if(!is_array($raw))return [];
  $ids=[];foreach($raw as $x){
   if(is_scalar($x)&&ctype_digit((string)$x)&&(int)$x>0)
    $ids[]=(int)$x;
  }
  return array_values(array_unique($ids));
 }
 private static function has_tour_relation(int $tourRate,int $source):bool {
  $simple=self::normalized_ids(get_post_meta($tourRate,
   'related_transportations_id',true));
  if(in_array($source,$simple,true))return true;
  $stages=get_post_meta($tourRate,'_mad4b_transport_stages_v1',true);
  if(is_array($stages)){
   foreach($stages as $row)if(is_array($row)){
    $linked=self::normalized_ids($row['transport_ids']??[]);
    if(in_array($source,$linked,true))return true;
   }
  }
  // Language translated source posts can reference the same immutable
  // PDF operation, but a tour cannot silently link to a different service.
  $key=(string)get_post_meta($source,'_mad4b_transfer_pdf_2026_source_key',true);
  if($key==='')return false;
  foreach(array_merge($simple,
   is_array($stages)?array_merge([],...array_map(static function($r){
    return is_array($r)?self::normalized_ids($r['transport_ids']??[]):[];
   },$stages)):[]) as $id){
   if(get_post_type((int)$id)==='transportations'&&
      get_post_meta((int)$id,'_mad4b_transfer_pdf_2026_source_key',true)===$key)
    return true;
  }
  return false;
 }
 private static function apply_overrides(array &$profile,array $data,
   array &$provenance,string $level) {
  foreach(self::METRICS as $metric){
   if(!array_key_exists($metric,$data))continue;
   $raw=$data[$metric];
   if($raw===''||$raw===null)continue;
   $value=self::valid_amount($raw,$metric);
   if(is_wp_error($value))return $value;
   $profile[$metric]=$value;
   $provenance[$metric]=$level;
  }
  return true;
 }
 private static function source_rows(int $source,array &$profile,
    array &$provenance,string $vehicle,bool &$dispatchEnabled,
    string &$dispatchPolicySource) {
  $rows=get_post_meta($source,self::SOURCE_ROWS,true);
  if($rows===''||$rows===null||$rows===[])return true;
  if(!is_array($rows)||count($rows)>12)
   return new WP_Error('transport_source_override_schema_invalid');
  $seen=[];
  foreach($rows as $row){
   if(!is_array($row))return new WP_Error('transport_source_override_row_invalid');
   $key=(string)($row['vehicle_key']??'');
   if(!in_array($key,MAD4B_Transport_Distance_Time_V1::VEHICLES,true)||
     isset($seen[$key]))return new WP_Error('transport_source_override_vehicle_invalid');
   $seen[$key]=true;
   if($key!==$vehicle)continue;
   $activation=(string)($row['dispatch_mode']??'inherit');
   if(!in_array($activation,['inherit','enabled','disabled'],true))
    return new WP_Error('transport_source_dispatch_mode_invalid');
   if($activation!=='inherit'){
    $dispatchEnabled=$activation==='enabled';
    $dispatchPolicySource='transportation_vehicle_row';
   }
   $mode=(string)($row['mode']??'inherit');
   if(!in_array($mode,['inherit','override'],true))
    return new WP_Error('transport_source_override_mode_invalid');
   if($mode==='override'){
    $result=self::apply_overrides($profile,$row,$provenance,'transportation_post_meta');
    if(is_wp_error($result))return $result;
   }
  }
  return true;
 }
 private static function rate_fields(int $rate,array &$profile,array &$provenance,
    bool &$dispatchEnabled,string &$dispatchPolicySource) {
  $activation=(string)get_post_meta($rate,'trans_dispatch_mode',true);
  if($activation==='')$activation='inherit';
  if(!in_array($activation,['inherit','enabled','disabled'],true))
   return new WP_Error('transport_rate_dispatch_mode_invalid');
  if($activation!=='inherit'){
   $dispatchEnabled=$activation==='enabled';
   $dispatchPolicySource='native_transport_rate';
  }
  $mode=(string)get_post_meta($rate,self::RATE_MODE,true);
  if($mode===''||$mode==='inherit')return true;
  if($mode!=='override')return new WP_Error('transport_rate_override_mode_invalid');
  $data=[];
  foreach(self::METRICS as $metric)
   $data[$metric]=get_post_meta($rate,'trans_cost_'.$metric.'_override',true);
  return self::apply_overrides($profile,$data,$provenance,'native_transport_rate');
 }
 /** Classify native road services without treating partial PDF provenance as native. */
 public static function source_kind(int $id):string {
  if(get_post_type($id)!=='transportations'||!in_array(get_post_status($id),['publish','draft','pending'],true))return '';
  if(get_post_meta($id,'_mad4b_transfer_pdf_2026_provider_id',true)==='self'&&get_post_meta($id,'_mad4b_transfer_pdf_2026_sha256',true)===MAD4B_Transport_Distance_Time_V1::SHA)return 'verified_pdf';
  foreach(['_mad4b_transfer_pdf_2026_provider_id','_mad4b_transfer_pdf_2026_sha256','_mad4b_transfer_pdf_2026_source_key','_mad4b_transfer_pdf_2026_raw_vehicles'] as $key){
   $raw=get_post_meta($id,$key,false);if(is_array($raw)?count($raw)>0:$raw!=='')return '';
  }
  if(get_post_status($id)!=='publish'||get_post_meta($id,'trans_use_in_tour_rate_generation',true)!=='1'||get_post_meta($id,'trans_available_status',true)!=='1')return '';
  if(function_exists('service_channel_allowed')&&!service_channel_allowed('transportations','tour_component'))return '';
  $mode=absint(get_post_meta($id,'trans_mode',true));$type=absint(get_post_meta($id,'trans_type',true));
  $m=get_term($mode,'transportation-types');$t=get_term($type,'transportation-types');
  if(!($m instanceof WP_Term)||!($t instanceof WP_Term)||(int)$m->parent!==0||(int)$t->parent!==$mode)return '';
  $canonical=(int)apply_filters('wpml_object_id',$mode,'transportation-types',false,'en');
  $root=$canonical?get_term($canonical,'transportation-types'):$m;
  if(!($root instanceof WP_Term)||$root->slug!=='street-transport')return '';
  $assigned=wp_get_object_terms($id,'transportation-types',['fields'=>'ids']);
  if(is_wp_error($assigned)||!is_array($assigned)||!in_array($mode,array_map('intval',$assigned),true)||!in_array($type,array_map('intval',$assigned),true))return '';
  return 'native_road';
 }
 /** Exact native selection; a multiple-value JetEngine field is not a scalar ID. */
 public static function exact_reference_id($raw):int {
  if(is_array($raw)){if(!array_is_list($raw)||count($raw)!==1)return 0;$raw=$raw[0];}
  if(!is_int($raw)&&!(is_string($raw)&&preg_match('/^[1-9][0-9]*$/D',$raw)))return 0;
  $id=(int)$raw;return $id>0&&(string)$id===(string)$raw?$id:0;
 }
 public static function native_route(int $source,int $from=0,int $to=0):array|WP_Error {
  return self::route_scope($source,$from,$to,false);
 }
 private static function route_scope(int $source,int $from,int $to,bool $exactSegment):array|WP_Error {
  if(self::source_kind($source)!=='native_road'||get_post_meta($source,'service_mode',true)!=='point_to_point')return new WP_Error('native_road_route_not_configured');
  $canonical=static function(int $id):int {if(!$id||!(get_term($id,'destinations') instanceof WP_Term))return 0;$en=(int)apply_filters('wpml_object_id',$id,'destinations',false,'en');return $en&&get_term($en,'destinations') instanceof WP_Term?$en:$id;};
  $sets=[];foreach(['trans_pickup_destinations_allowed','trans_dropoff_destinations_allowed'] as $key){
   $raw=get_post_meta($source,$key,true);$ids=self::normalized_ids($raw);$ids=array_values(array_unique(array_filter(array_map($canonical,$ids))));
   if(!$ids)return new WP_Error('native_road_route_endpoints_missing');$sets[]=$ids;
  }
  if(!$from&&!$to&&count($sets[0])===1&&count($sets[1])===1){$from=$sets[0][0];$to=$sets[1][0];}
  if(!$from||!$to||(!$exactSegment&&$canonical($from)===$canonical($to))||!in_array($canonical($from),$sets[0],true)||!in_array($canonical($to),$sets[1],true))return new WP_Error('native_road_route_direction_not_matched');
  return ['from_term_id'=>$from,'to_term_id'=>$to];
 }
 public static function route_for_input(int $source,array $input):array|WP_Error {
   $hasSector=array_key_exists('route_line_id',$input)||array_key_exists('route_from_point',$input)||array_key_exists('route_to_point',$input);
   $segment=null;
   if($hasSector){
    if(!class_exists('MAD4B_Transport_Cost_Bridge_V1',false))return new WP_Error('transport_bridge_geographic_segment_invalid');
    $segment=MAD4B_Transport_Cost_Bridge_V1::resolve_geographic_segment($source,$input);if(is_wp_error($segment))return $segment;
    if(!$segment)return new WP_Error('transport_bridge_geographic_segment_invalid');
   }
   $route=self::route_scope($source,absint($input['from_term_id']??0),absint($input['to_term_id']??0),$segment!==null);
  if(is_wp_error($route))return $route;
  return $route+['geographic_segment'=>$segment];
 }
 public static function identity(array $input) {
  $source=absint($input['transportation_id']??0);
  $rate=absint($input['transport_rate_id']??0);
  $tour=absint($input['tour_rate_id']??0);
  if(!$source&&!$rate&&!$tour)return null;
  $vehicle=sanitize_key((string)($input['vehicle']??''));
  $linked=[];
  if($rate){
   if(get_post_type($rate)!=='transport-rates'||
      !in_array(get_post_status($rate),['draft','pending','publish'],true))
    return new WP_Error('transport_rate_identity_invalid');
   $bound=self::exact_reference_id(get_post_meta($rate,'source_post_id',true));
   if($source&&$source!==$bound)
    return new WP_Error('transport_rate_source_mismatch');
   $source=$bound;
   $v=sanitize_key((string)get_post_meta($rate,'trans_vehicle_category_key',true));
   if(!in_array($v,MAD4B_Transport_Distance_Time_V1::VEHICLES,true))
    return new WP_Error('transport_rate_vehicle_unassigned');
   if($vehicle&&$vehicle!==$v)return new WP_Error('transport_vehicle_mismatch');
   $vehicle=$v;
  }
  if(!$source||get_post_type($source)!=='transportations'||
     !in_array(get_post_status($source),['draft','pending','publish'],true))
   return new WP_Error('transportation_source_invalid');
  $kind=self::source_kind($source);
  if($kind==='')return new WP_Error('transportation_self_source_not_verified');
  if(!in_array($vehicle,MAD4B_Transport_Distance_Time_V1::VEHICLES,true))return new WP_Error('transportation_vehicle_selection_required');
  if($kind==='native_road'){
   $sourceRates=[$vehicle=>null];$raw=null;
   $route=self::route_for_input($source,$input);
   if(is_wp_error($route))return $route;
   $segment=$route['geographic_segment']??null;unset($route['geographic_segment']);
  }else{
   if(!is_callable(['MAD4B_Transport_Self_Pricing_Controls_V1','verified_post_rates']))return new WP_Error('transportation_pdf_integrity_provider_unavailable');
   $sourceRates=MAD4B_Transport_Self_Pricing_Controls_V1::verified_post_rates($source);
   if(is_wp_error($sourceRates))return $sourceRates;
   if(!is_array($sourceRates)||!array_key_exists($vehicle,$sourceRates))return new WP_Error('transportation_vehicle_not_in_source');
   $raw=$sourceRates[$vehicle];
   if($raw!==null&&(!is_numeric($raw)||!is_finite((float)$raw)||(float)$raw<=0))return new WP_Error('transportation_vehicle_reference_invalid');
   $route=null;
  }
  if($raw===null){
   $slugs=wp_get_object_terms($source,'transport-vehicle-types',['fields'=>'slugs']);
   $slug=$vehicle==='luxury_7_seats'?'luxury-7-seats':$vehicle;
   if(is_wp_error($slugs)||!is_array($slugs)||!in_array($slug,$slugs,true))return new WP_Error('transportation_unpriced_vehicle_not_assigned');
  }
  if($tour){
   if(get_post_type($tour)!=='tour-rates'||
      !in_array(get_post_status($tour),['draft','pending','publish'],true))
    return new WP_Error('tour_rate_identity_invalid');
   if(!self::has_tour_relation($tour,$source))
    return new WP_Error('tour_rate_transport_not_selected');
  }
  return ['transportation_id'=>$source,'transport_rate_id'=>$rate,'tour_rate_id'=>$tour,'vehicle'=>$vehicle,'source_rates'=>$sourceRates,'source_kind'=>$kind,'native_route'=>$route,'geographic_segment'=>$segment??null];
 }
 public static function resolve(array $input,array $policy) {
  $identity=self::identity($input);
  if(is_wp_error($identity)||$identity===null)return $identity;
  $source=$identity['transportation_id'];$rate=$identity['transport_rate_id'];
  $tour=$identity['tour_rate_id'];$vehicle=$identity['vehicle'];$sourceRates=$identity['source_rates'];
  $profile=$policy['profiles'][$vehicle]??null;
  if(!is_array($profile))return new WP_Error('transportation_cost_profile_not_found');
  $profileOrigin=($policy['vehicle_profile_owner']??'')==='jetengine_taxonomy_term_meta'?
   'vehicle_taxonomy_term_meta':'company_vehicle_profile';
  $provenance=array_fill_keys(self::METRICS,$profileOrigin);
  $dispatchEnabled=(bool)($policy['dispatch_policy']['enabled']??false);
  $dispatchPolicySource='company_global_policy';
  if(($policy['vehicle_profile_owner']??'')==='jetengine_taxonomy_term_meta'){
   $mode=(string)($policy['vehicle_term_profiles'][$vehicle]['dispatch_mode']??'inherit');
   if(!in_array($mode,['inherit','enabled','disabled'],true))
    return new WP_Error('vehicle_type_dispatch_policy_invalid');
   if($mode!=='inherit'){
    $dispatchEnabled=$mode==='enabled';
    $dispatchPolicySource='vehicle_taxonomy_term_meta';
   }
  }
  $resolved=self::source_rows($source,$profile,$provenance,$vehicle,
   $dispatchEnabled,$dispatchPolicySource);
  if(is_wp_error($resolved))return $resolved;
  if($rate){
   $resolved=self::rate_fields($rate,$profile,$provenance,
    $dispatchEnabled,$dispatchPolicySource);
   if(is_wp_error($resolved))return $resolved;
  }
  $terms=$identity['native_route']??[];
  if($rate&&$identity['source_kind']==='verified_pdf'){
   $terms['from_term_id']=self::exact_reference_id(get_post_meta($rate,'trans_from_term_id',true));
   $terms['to_term_id']=self::exact_reference_id(get_post_meta($rate,'trans_to_term_id',true));
  }
  if(empty($terms['from_term_id']))
   $terms['from_term_id']=absint(get_post_meta($source,'_mad4b_pdf_route_origin_term_id_v1',true));
  if(empty($terms['to_term_id']))
   $terms['to_term_id']=absint(get_post_meta($source,'_mad4b_pdf_route_destination_term_id_v1',true));
  $known=$sourceRates[$vehicle]===null?null:(float)$sourceRates[$vehicle];
  $discount=$known===null?null:(get_post_meta($source,'_mad4b_transfer_pdf_2026_city',true)==='Cairo'?0.0:5.0);
  $anchor=$known===null?null:round($known*(1-$discount/100),2);
  $rateCost=$rate?get_post_meta($rate,'trans_cost_amount',true):'';
  $rateCurrency=$rate?(string)get_post_meta($rate,'currency',true):'';
  $rateRole=$rate?(string)get_post_meta($rate,'trans_price_role',true):'';
  if($rate){
   $rawMarkup=get_post_meta($rate,'trans_cost_markup_override_pct',true);
   if($rawMarkup!==''&&$rawMarkup!==null&&
      (!is_scalar($rawMarkup)||!is_numeric($rawMarkup)||
       (float)$rawMarkup<0||(float)$rawMarkup>200))
    return new WP_Error('transport_rate_markup_override_invalid');
  }
  return [
   'transportation_id'=>$source,'transport_rate_id'=>$rate,
   'tour_rate_id'=>$tour,'vehicle'=>$vehicle,
   'profile'=>$profile,'cost_field_sources'=>$provenance,
   'dispatch_enabled'=>$dispatchEnabled,
   'dispatch_policy_source'=>$dispatchPolicySource,
   'source_kind'=>$identity['source_kind'],
   'source_pdf_key'=>get_post_meta($source,'_mad4b_transfer_pdf_2026_source_key',true),
   'source_actual_cost_egp'=>$anchor,
   'fixed_route_reference_status'=>$anchor===null?'not_priced':'reference_available',
   'source_raw_pdf_cost_egp'=>$known,
   'source_supplier_discount_pct'=>$discount,
   'native_rate_cost_reference_egp'=>is_numeric($rateCost)&&$rateCurrency==='EGP'&&
     in_array($rateRole,['self_cost','actual_company_cost'],true)?
     round((float)$rateCost,2):null,
   'geometry_terms'=>$terms,'geographic_segment'=>$identity['geographic_segment']??null,
   'existing_native_operational_fields'=>[
    'included_km_allowance'=>get_post_meta($source,'trans_included_km',true),
    'estimated_route_duration_raw'=>get_post_meta($source,
       'trans_route_estimated_duration',true),
    'extra_km_customer_price'=>$rate?
       get_post_meta($rate,'trans_extra_km_price_base',true):null,
    'overtime_customer_price_hour'=>$rate?
       get_post_meta($rate,'trans_overtime_price_per_hour_base',true):null
   ],
   'price_policy'=>$tour?
     (string)get_post_meta($tour,'transport_price_policy',true):null,
   'not_a_commercial_quote'=>true
  ];
 }
 public static function catalog_options():array {
  if(!MAD4B_Transport_Distance_Time_V1::permitted())return [];
  $sources=get_posts(['post_type'=>'transportations',
   'post_status'=>['publish','draft'],'posts_per_page'=>1000,'no_found_rows'=>true,'fields'=>'ids',
   'suppress_filters'=>true,
   'meta_query'=>[
    ['key'=>'_mad4b_transfer_pdf_2026_sha256',
     'value'=>MAD4B_Transport_Distance_Time_V1::SHA],
    ['key'=>'_mad4b_transfer_pdf_2026_editorial_language','value'=>'en']
   ]]);
  $sourceOptions=[];
  foreach($sources as $id)$sourceOptions[]=[
   'id'=>(int)$id,'title'=>get_the_title($id),
   'source_key'=>(string)get_post_meta($id,
     '_mad4b_transfer_pdf_2026_source_key',true)
  ];
  $nativeIds=get_posts(['post_type'=>'transportations','post_status'=>'publish','posts_per_page'=>1000,'no_found_rows'=>true,'fields'=>'ids','suppress_filters'=>true,'meta_query'=>[['key'=>'_mad4b_transfer_pdf_2026_sha256','compare'=>'NOT EXISTS'],['key'=>'trans_use_in_tour_rate_generation','value'=>'1']]]);
  foreach($nativeIds as $id){$id=(int)$id;if(self::source_kind($id)!=='native_road')continue;
   $sourceOptions[]=['id'=>$id,'title'=>get_the_title($id),'source_key'=>'native:'.$id];
  }
  $rateOptions=[];
  $rates=get_posts(['post_type'=>'transport-rates',
   'post_status'=>['publish','draft','pending'],
   'posts_per_page'=>1000,'no_found_rows'=>true,'fields'=>'ids','suppress_filters'=>true]);
  foreach($rates as $id){
   $bound=(int)get_post_meta($id,'source_post_id',true);
   $vehicle=(string)get_post_meta($id,'trans_vehicle_category_key',true);
   if(!in_array(self::source_kind($bound),['verified_pdf','native_road'],true) ||
      !in_array($vehicle,MAD4B_Transport_Distance_Time_V1::VEHICLES,true))
    continue;
   $rateOptions[]=['id'=>(int)$id,'title'=>get_the_title($id),
    'source_id'=>$bound,'vehicle'=>$vehicle];
  }
  return ['sources'=>$sourceOptions,'native_rates'=>$rateOptions,
    'tour_rate_override_field'=>'transport_markup_override_pct'];
 }
}
