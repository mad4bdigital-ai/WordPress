<?php
/**
 * MAD4B Transport Cost Bridge.
 * Explicit, read-only calculation from native Transportation → optional
 * Transport Rate → linked Tour Rate. No copied prices or checkout authority.
 */
defined('ABSPATH') || exit;
final class MAD4B_Transport_Cost_Bridge_V1 {
 const CONTRACT='mad4b.transport-cost-bridge.v1';
 const CONTEXTS=['planning','package','standalone'];
 const LINE_FIELDS=[
  'transportation_id','transport_rate_id','vehicle','service','road',
  'from_term_id','to_term_id','from_lat_lon','to_lat_lon',
  'from_label','to_label','km','drive_min','wait_min','overnight_units',
  'tolls','parking','extras','night','peak','quantity','stage_key','day_offset','route_line_id','route_from_point','route_to_point'
 ];
 private static function positive_id($value):int {
  if(!is_int($value) && !(is_string($value)&&preg_match('/^[1-9][0-9]*$/D',$value)))return 0;
  $id=(int)$value;return $id>0&&$id<=PHP_INT_MAX?$id:0;
 }
 private static function quantity($raw) {
  if(!is_int($raw)&&!(is_string($raw)&&preg_match('/^[1-9][0-9]*$/D',$raw)))
   return new WP_Error('transport_bridge_quantity_invalid');
  $n=(int)$raw;
  return $n>=1&&$n<=20?$n:new WP_Error('transport_bridge_quantity_out_of_range');
 }
 private static function allowed_source(int $id):bool {
  return class_exists('MAD4B_Transport_Native_Cost_Inheritance_V1',false)&&in_array(MAD4B_Transport_Native_Cost_Inheritance_V1::source_kind($id),['verified_pdf','native_road'],true);
 }
 private static function verified_rate(int $id,int $source):bool {
  return get_post_type($id)==='transport-rates' &&
   in_array(get_post_status($id),['draft','pending','publish'],true) &&
   MAD4B_Transport_Native_Cost_Inheritance_V1::exact_reference_id(get_post_meta($id,'source_post_id',true))===$source;
 }
 /** Fixed route only for the exact selected source and supported route dimensions. */
 private static function fixed_route(array $input,array $identity):array|WP_Error {
  if(!class_exists('MAD4B_Transport_PDF_Route_Fallback_V1',false))return ['status'=>'pdf_fallback_provider_missing'];
  if(($identity['source_rates'][$identity['vehicle']]??null)===null)return ['status'=>'fixed_route_vehicle_not_priced'];
  if(($input['service']??'transfer')!=='transfer')return ['status'=>'fixed_route_service_not_supported'];
  // Additional operational charges cannot be silently swallowed by a fixed reference.
  foreach(['wait_min','overnight_units','tolls','parking','extras'] as $field){
   $v=$input[$field]??0;if(!is_numeric($v)||!is_finite((float)$v)||(float)$v!==0.0)return ['status'=>'distance_time_adjustments_requested'];
  }
  if(!in_array($input['night']??false,[false,0,'0',''],true)||!in_array($input['peak']??false,[false,0,'0',''],true))return ['status'=>'distance_time_adjustments_requested'];
  $id=$identity['transportation_id'];$rate=$identity['transport_rate_id'];
  $from=absint($input['from_term_id']??0);$to=absint($input['to_term_id']??0);
  if($from===0&&$to===0){
   if(!empty($input['from_lat_lon'])||!empty($input['to_lat_lon']))return ['status'=>'explicit_geometry_without_term_identity'];
   if($rate){$from=MAD4B_Transport_Native_Cost_Inheritance_V1::exact_reference_id(get_post_meta($rate,'trans_from_term_id',true));$to=MAD4B_Transport_Native_Cost_Inheritance_V1::exact_reference_id(get_post_meta($rate,'trans_to_term_id',true));}
   if(!$from&&!$to){$from=absint(get_post_meta($id,'_mad4b_pdf_route_origin_term_id_v1',true));$to=absint(get_post_meta($id,'_mad4b_pdf_route_destination_term_id_v1',true));}
  }
  if(!$from||!$to||$from===$to)return ['status'=>'fixed_route_endpoints_unverified'];
  if(!empty($input['from_lat_lon'])||!empty($input['to_lat_lon']))return ['status'=>'explicit_geometry_requires_distance_time'];
  $key=(string)get_post_meta($id,'_mad4b_transfer_pdf_2026_source_key',true);
  if($key==='')return new WP_Error('transport_bridge_source_key_missing');
  $r=MAD4B_Transport_PDF_Route_Fallback_V1::resolve($from,$to,$identity['vehicle'],'transfer',$key,false);
  if(($r['status']??'')==='pdf_route_cost_reference_ready'){
   if(($r['selected_source_key']??null)!==$key||($r['currency']??'')!=='EGP'||($r['price_role']??'')!=='self_cost'||!is_numeric($r['cost_after_discount_egp']??null)||!is_finite((float)$r['cost_after_discount_egp'])||(float)$r['cost_after_discount_egp']<=0)return new WP_Error('transport_bridge_fixed_route_provenance_invalid');
   if(!empty($r['includes_visits']))return ['status'=>'fixed_route_bundle_requires_explicit_review'];
  }
  return $r;
 }
 private static function point_ref($raw):array|WP_Error {
  if(!is_array($raw)||array_diff(array_keys($raw),['kind','ref_id']))return new WP_Error('transport_bridge_geographic_point_invalid');
  $kind=$raw['kind']??null;$id=self::positive_id($raw['ref_id']??0);
  if(!is_string($kind)||!$id)return new WP_Error('transport_bridge_geographic_point_invalid');
  return ['kind'=>$kind,'id'=>$id];
 }
 private static function point_scope(array $point,int $term):bool {
  $p=MAD4B_Geographic_Route_Registry_V1::point(['kind'=>'destination','id'=>$term]);
  return !is_wp_error($p)&&in_array($p['canonical_id'],$point['destination_term_ids'],true);
 }
 private static function rate_segment_matches(int $rate,array $segment):bool {
  $g=MAD4B_Geographic_Route_Registry_V1::class;
  $raw=get_post_meta($rate,$g::RATE_POINTS_FIELD,true);
  $points=[$segment['origin'],$segment['destination']];
  if($raw!==''&&$raw!==null&&$raw!==[]){
   if(!is_array($raw)||count($raw)!==2)return false;
   $resolved=$g::typed_points($raw,$segment['mode']);
   if(is_wp_error($resolved)||array_column($resolved,'identity')!==array_column($points,'identity'))return false;
  }elseif($points[0]['kind']!=='destination'||$points[1]['kind']!=='destination')return false;
  foreach(['from','to'] as $i=>$side){
   $term=MAD4B_Transport_Native_Cost_Inheritance_V1::exact_reference_id(get_post_meta($rate,'trans_'.$side.'_term_id',true));
   if(!self::point_scope($points[$i],$term))return false;
  }
  return true;
 }
 /** Exact sector first; broader scope only by explicit native Rate policy. */
 private static function rate_scope_rank(int $rate,?array $segment):int {
  $bound=get_post_meta($rate,'trans_route_line_id_v1',true);
  $hasBound=!in_array($bound,['',null,0,'0'],true);
  $raw=get_post_meta($rate,'trans_route_sector_points_v1',true);
  $hasPoints=!in_array($raw,['',null,[]],true);
  if(!$segment)return !$hasBound&&!$hasPoints?3:0;
  if($hasBound){
   $id=MAD4B_Transport_Native_Cost_Inheritance_V1::exact_reference_id($bound);
   if(!$id||MAD4B_Geographic_Route_Registry_V1::canonical_line_id($id)!==$segment['canonical_line_id']||is_wp_error(MAD4B_Geographic_Route_Registry_V1::line($id)))return 0;
  }
  if($hasPoints)return $hasBound&&self::rate_segment_matches($rate,$segment)?3:0;
  if($hasBound&&self::rate_segment_matches($rate,$segment))return 3;
  if(get_post_meta($rate,'trans_geographic_price_scope_v1',true)!=='destination_scope')return 0;
  foreach(['from'=>'origin','to'=>'destination'] as $side=>$endpoint){
   $term=MAD4B_Transport_Native_Cost_Inheritance_V1::exact_reference_id(get_post_meta($rate,'trans_'.$side.'_term_id',true));
   if(!self::point_scope($segment[$endpoint],$term))return 0;
  }
  return $hasBound?2:1;
 }
 public static function resolve_geographic_segment(int $source,array $input):array|WP_Error|null {
   $segment=null;
   $typed=array_key_exists('route_from_point',$input)||array_key_exists('route_to_point',$input);
   if($typed&&!array_key_exists('route_line_id',$input))return new WP_Error('transport_bridge_geographic_segment_invalid');
   if(array_key_exists('route_line_id',$input)){
    if(($input['service']??'transfer')!=='transfer')return new WP_Error('transport_bridge_geographic_segment_service_invalid');
    $lineId=self::positive_id($input['route_line_id']);
    $from=self::positive_id($input['from_term_id']??0);$to=self::positive_id($input['to_term_id']??0);
    if(!$lineId||!$from||!$to||!class_exists('MAD4B_Geographic_Route_Registry_V1',false))return new WP_Error('transport_bridge_geographic_segment_invalid');
    if(MAD4B_Transport_Native_Cost_Inheritance_V1::source_kind($source)!=='native_road')return new WP_Error('transport_bridge_geographic_segment_native_road_required');
    if(!empty($input['from_lat_lon'])||!empty($input['to_lat_lon']))return new WP_Error('transport_bridge_geographic_segment_geometry_conflict');
    $a=$typed?self::point_ref($input['route_from_point']??null):['kind'=>'destination','id'=>$from];$b=$typed?self::point_ref($input['route_to_point']??null):['kind'=>'destination','id'=>$to];
    if(is_wp_error($a)||is_wp_error($b))return new WP_Error('transport_bridge_geographic_point_invalid');
    $segment=MAD4B_Geographic_Route_Registry_V1::transportation_segment($source,$lineId,$a,$b);
    if(is_wp_error($segment))return $segment;
    if($segment['mode']!=='road')return new WP_Error('transport_bridge_geographic_segment_mode_invalid');
    if(!self::point_scope($segment['origin'],$from)||!self::point_scope($segment['destination'],$to))return new WP_Error('transport_bridge_geographic_point_scope_mismatch');
   }
   return $segment;
 }
 /** Rail has no road model fallback. Reuse the exact native geographic rate scope. */
 public static function rail_cost_reference(int $source,int $boarding,int $arrival,string $class,string $date,int $adults,?int $cabins=null,array $minors=[]):array|WP_Error {
  if(!current_user_can('commerce_manage_pricing')||!current_user_can('edit_post',$source))return new WP_Error('rail_cost_permission_required');
  $g=MAD4B_Geographic_Route_Registry_V1::class;$n=MAD4B_Transport_Native_Cost_Inheritance_V1::class;
  if(!class_exists($g,false)||!class_exists($n,false))return new WP_Error('rail_geographic_provider_missing');
  if(!in_array($class,['Standard','Elite'],true)||$adults<1||$adults>60||!$boarding||!$arrival||$boarding===$arrival)return new WP_Error('rail_cost_context_invalid');
  if(self::stage_date($date,0)!==$date||$date==='')return new WP_Error('rail_cost_date_invalid');
  if(get_post_type($source)!=='transportations'||get_post_status($source)!=='publish'||!in_array((string)get_post_meta($source,'trans_use_in_tour_rate_generation',true),['1','true','yes','on'],true))return new WP_Error('rail_cost_source_not_eligible');
  $tax=wp_get_object_terms($source,'transportation-types',['fields'=>'slugs']);if(!is_array($tax)||!in_array('train',$tax,true)||!in_array('sleeping',$tax,true))return new WP_Error('rail_sleeper_type_unverified');
  $lines=$g::transportation_lines($source);if(is_wp_error($lines))return $lines;
  $segments=[];foreach($lines as $line){if($line['mode']!=='rail')continue;$seg=$g::transportation_segment($source,$line['line_id'],['kind'=>'station','id'=>$boarding],['kind'=>'station','id'=>$arrival]);if(!is_wp_error($seg))$segments[$seg['canonical_line_id']]=$seg;}
  if(!$segments)return new WP_Error('rail_sector_not_linked');
  $ids=get_posts(['post_type'=>'transport-rates','post_status'=>'publish','fields'=>'ids','posts_per_page'=>1000,'no_found_rows'=>true,'suppress_filters'=>true,'meta_query'=>[['key'=>'source_post_id','value'=>$source]]]);
  if(count($ids)>100)return new WP_Error('rail_rate_scope_requires_review');
  $mixed=!empty($minors);$matches=[];foreach($ids as $id){$id=(int)$id;if(!self::verified_rate($id,$source)||get_post_status($id)!=='publish')continue;
   $m=static fn($k)=>get_post_meta($id,$k,true);$line=$n::exact_reference_id($m($g::RATE_LINE_FIELD));$canonical=$g::canonical_line_id($line);$seg=$segments[$canonical]??null;
   if(!$seg||is_wp_error($g::line($line))||!self::rate_segment_matches($id,$seg)||$m('trans_rail_cabin_class_v1')!==$class)continue;
   $from=$m('valid_from');$to=$m('valid_to');if(!is_string($from)||!is_string($to)||$from===''||$to===''||self::stage_date($from,0)!==$from||self::stage_date($to,0)!==$to||$from>$date||$to<$date)continue;
   if(!in_array($m('stop_sale'),['0',0,false],true))return new WP_Error('rail_rate_stop_sale');
   if($m('trans_review_status')!=='validated'||!in_array($m('trans_price_role'),['cost','self_cost','actual_company_cost'],true)||!in_array($m('trans_route_pattern'),['point_to_point','fixed_route'],true)||!in_array($m('trans_service_kind'),['intercity_transfer','point_to_point'],true))continue;
   if(!class_exists('MAD4B_Generic_Cost_Composition_V1',false))return new WP_Error('rail_cost_composition_missing');
   $c=MAD4B_Generic_Cost_Composition_V1::class;$cur=$m('currency');if(!in_array($cur,$c::CUR,true))continue;
   $basis=null;$allocation=null;$qty=$adults;
   if($mixed&&in_array($m('pricing_type'),['person','per_person'],true)&&in_array($m('trans_inventory_model'),['seat','ticket'],true)&&$cabins!==null&&$m('trans_rail_minor_cost_treatment_v1')==='supplier_age_factors'){
    $cap=$c::number($m('trans_rail_cabin_max_adults_v1'),1,60);$total=$c::number($m('trans_rail_cabin_max_occupancy_v1'),1,60);
    if(!$cap||!$total||$total<$cap)continue;
    $party=['adults'=>$adults,'children'=>$minors['children']??null,'infants'=>$minors['infants']??null];$scenario=(array)($minors['scenario']??[]);
    $allocation=$c::mixedStayAllocation($source,0,$id,$party,$cabins,$total,$date,$scenario,'transportation',$cap);if(is_wp_error($allocation))continue;
    $raw=$m('trans_rail_minor_age_cost_policy_v1');if(!is_string($raw)||strlen($raw)>12000)continue;
    $weighted=$c::supplierAgeCost(['minor_cost_treatment'=>'supplier_age_factors','source_reference'=>$m('trans_source_row_key'),'price_unit'=>'per_person_trip','currency'=>$cur,'amount'=>$m('trans_cost_amount'),'minor_age_cost_policy'=>json_decode($raw,true,16)],$party,$allocation,$scenario,1,$date);
    if(is_wp_error($weighted))continue;
    $matches[]=array_replace($weighted,['status'=>'rail_dated_sector_cost_reference_only','rate_id'=>$id,'line_id'=>$canonical,'segment_identity'=>$seg['segment_identity'],'cabin_class'=>$class,'quantity'=>null,'price_unit'=>'per_person_trip','unit_allocation'=>$allocation,'unit_reference'=>['amount'=>$m('trans_cost_amount'),'currency'=>$cur,'price_unit'=>'per_person_trip'],'valid_from'=>$from,'valid_to'=>$to,'minor_policy_valid_from'=>$weighted['valid_from'],'minor_policy_valid_to'=>$weighted['valid_to']]);continue;
   }
   if(!$mixed&&in_array($m('pricing_type'),['person','per_person'],true)&&in_array($m('trans_inventory_model'),['seat','ticket'],true))$basis='per_person_trip';
   elseif(in_array($m('pricing_type'),['cabin','per_cabin'],true)&&$m('trans_inventory_model')==='cabin'&&$cabins!==null){
    $capacity=$c::number($m('trans_rail_cabin_max_adults_v1'),1,60);if(!$capacity)continue;
    if($mixed){
     $total=$c::number($m('trans_rail_cabin_max_occupancy_v1'),1,60);
     if(!$total||$total<$capacity||$m('trans_rail_minor_cost_treatment_v1')!=='included_in_unit_cost'||!is_string($m('trans_source_row_key'))||trim($m('trans_source_row_key'))==='')continue;
     $allocation=$c::mixedStayAllocation($source,0,$id,['adults'=>$adults,'children'=>$minors['children']??null,'infants'=>$minors['infants']??null],$cabins,$total,$date,(array)($minors['scenario']??[]),'transportation',$capacity);
    }else $allocation=$c::adultUnitAllocation($adults,$cabins,$capacity);
    if(is_wp_error($allocation))continue;
    $qty=$cabins;$basis='per_cabin_trip';
   }
   if(!$basis)continue;
   $amount=$m('trans_cost_amount');$value=$c::line('rail:'.$id,$amount,$cur,$qty,$cur,null);if(!is_int($value['source_total_minor']))continue;
   $matches[]=['status'=>'rail_dated_sector_cost_reference_only','rate_id'=>$id,'line_id'=>$canonical,'segment_identity'=>$seg['segment_identity'],'cabin_class'=>$class,'currency'=>$cur,'reference_cost'=>$value['source_total_minor']/100,'quantity'=>$qty,'price_unit'=>$basis,'unit_allocation'=>$allocation,'unit_reference'=>['amount'=>$amount,'currency'=>$cur,'price_unit'=>$basis],'valid_from'=>$from,'valid_to'=>$to,'commercially_approved'=>false];
  }
  if(count($matches)>1)return new WP_Error('rail_rate_choice_required');return $matches[0]??['status'=>'sleeper_train_dated_segment_cost_required'];
 }
 /** Read the exact native cost rate; no sale-price or currency conversion fallback. */
 public static function native_fixed_rate(array $input,array $identity,string $date,?array $segment=null):array|WP_Error {
  if($date==='')return ['status'=>'native_rate_date_required'];
  $validDate=static function($v):bool {if(!is_string($v))return false;$d=DateTimeImmutable::createFromFormat('!Y-m-d',$v,new DateTimeZone('UTC'));return $d&&$d->format('Y-m-d')===$v;};
  if(!$validDate($date))return new WP_Error('transport_native_rate_date_invalid');
  if(($input['service']??'transfer')!=='transfer')return ['status'=>'native_rate_service_not_supported'];
  foreach(['wait_min','overnight_units','tolls','parking','extras'] as $field){$v=$input[$field]??0;if(!is_numeric($v)||!is_finite((float)$v)||(float)$v!==0.0)return ['status'=>'native_rate_adjustments_require_model'];}
  if(!empty($input['night'])||!empty($input['peak'])||!empty($input['from_lat_lon'])||!empty($input['to_lat_lon']))return ['status'=>'native_rate_adjustments_require_model'];
  $source=(int)$identity['transportation_id'];$vehicle=$identity['vehicle'];$explicit=(int)$identity['transport_rate_id'];
  $from=absint($input['from_term_id']??0);$to=absint($input['to_term_id']??0);
  if(!$from&&!$to){$from=(int)($identity['native_route']['from_term_id']??0);$to=(int)($identity['native_route']['to_term_id']??0);}
  if(!$from&&!$to&&$explicit){$from=MAD4B_Transport_Native_Cost_Inheritance_V1::exact_reference_id(get_post_meta($explicit,'trans_from_term_id',true));$to=MAD4B_Transport_Native_Cost_Inheritance_V1::exact_reference_id(get_post_meta($explicit,'trans_to_term_id',true));}
  if(!$from||!$to||(!$segment&&$from===$to))return ['status'=>'native_rate_endpoints_required'];
  if(!class_exists('MAD4B_Transport_Tour_Rate_Routing_V1',false))return ['status'=>'native_route_identity_provider_missing'];
  $fromSlug=MAD4B_Transport_Tour_Rate_Routing_V1::slug_from_term($from);$toSlug=MAD4B_Transport_Tour_Rate_Routing_V1::slug_from_term($to);
  if(!$fromSlug||!$toSlug||(!$segment&&$fromSlug===$toSlug))return ['status'=>'native_rate_endpoints_required'];
  $ids=$explicit&&!$segment?[$explicit]:get_posts(['post_type'=>'transport-rates','post_status'=>'publish','fields'=>'ids','posts_per_page'=>1000,'no_found_rows'=>true,'suppress_filters'=>true,'meta_query'=>[['key'=>'source_post_id','value'=>$source],['key'=>'trans_vehicle_category_key','value'=>$vehicle]]]);
  if(count($ids)>100)return new WP_Error('transport_native_rate_scope_requires_review');
  if($explicit&&!in_array($explicit,array_map('intval',$ids),true))$ids[]=$explicit;
  $matches=[];
  foreach($ids as $id){
   $id=(int)$id;if(!self::verified_rate($id,$source)||get_post_status($id)!=='publish'||get_post_meta($id,'trans_vehicle_category_key',true)!==$vehicle)continue;
   $m=static fn($k)=>get_post_meta($id,$k,true);
   $rank=self::rate_scope_rank($id,$segment);if(!$rank)continue;
   if(MAD4B_Transport_Tour_Rate_Routing_V1::slug_from_term(MAD4B_Transport_Native_Cost_Inheritance_V1::exact_reference_id($m('trans_from_term_id')))!==$fromSlug||MAD4B_Transport_Tour_Rate_Routing_V1::slug_from_term(MAD4B_Transport_Native_Cost_Inheritance_V1::exact_reference_id($m('trans_to_term_id')))!==$toSlug)continue;
   if(!in_array($m('trans_route_pattern'),['point_to_point','fixed_route'],true)||!in_array($m('trans_service_kind'),['airport_transfer','station_transfer','intercity_transfer','point_to_point'],true)||$m('trans_inventory_model')!=='vehicle'||!in_array($m('trans_service_arrangement'),['private','chauffeured'],true))continue;
   $start=$m('valid_from');$end=$m('valid_to');
   if(!$validDate($start)||!$validDate($end)||$start>$end||$date<$start||$date>$end)continue;
   if(!in_array($m('stop_sale'),['','0',0,false],true))return new WP_Error('transport_native_rate_stop_sale');
   if($m('trans_review_status')!=='validated'||!in_array($m('trans_price_role'),['cost','self_cost','actual_company_cost'],true)||$m('currency')!=='EGP')continue;
   $amount=$m('trans_cost_amount');if(!is_numeric($amount)||!is_finite((float)$amount)||(float)$amount<=0)continue;
   // Confirmed cost field is already the cost; never reapply a supplier discount.
   $matches[]=['status'=>'native_fixed_rate_ready','rate_id'=>$id,'cost_egp'=>round((float)$amount,2),'valid_from'=>$start,'valid_to'=>$end,'source_key'=>'transport-rate:'.$id,'geographic_price_scope'=>$rank===3?'exact':($rank===2?'line_destination_scope':'destination_scope'),'scope_rank'=>$rank];
  }
  if(!$matches)return ['status'=>'native_fixed_rate_not_available'];
  $best=max(array_column($matches,'scope_rank'));
  $matches=array_values(array_filter($matches,static fn($m)=>$m['scope_rank']===$best));
  if($explicit){foreach($matches as $m)if($m['rate_id']===$explicit)return $m;return new WP_Error('transport_native_rate_explicit_scope_not_preferred');}
  if(count($matches)>1)return new WP_Error('transport_native_rate_choice_required');
  return $matches[0];
 }
 /** Start date + zero-based itinerary day; UTC calendar arithmetic, not seconds. */
 public static function stage_date(string $start,$offset):string|WP_Error {
  if((!is_int($offset)&&!(is_string($offset)&&preg_match('/^(0|[1-9][0-9]*)$/D',$offset)))||(int)$offset<0||(int)$offset>365)return new WP_Error('transport_stage_day_offset_invalid');
  if($start==='')return '';
  $date=DateTimeImmutable::createFromFormat('!Y-m-d',$start,new DateTimeZone('UTC'));
  if(!$date||$date->format('Y-m-d')!==$start)return new WP_Error('transport_bridge_date_invalid');
  return $date->modify('+'.(int)$offset.' days')->format('Y-m-d');
 }
 public static function same_segment_terms(array $line,array $stage,string $fromKey,string $toKey):bool {
  if(!class_exists('MAD4B_Transport_Tour_Rate_Routing_V1',false))return false;
  $slug=static fn($id)=>MAD4B_Transport_Tour_Rate_Routing_V1::slug_from_term(absint($id));
  $a=$slug($line['from_term_id']??0);$b=$slug($line['to_term_id']??0);
  return $a&&$b&&$a===$slug($stage[$fromKey]??0)&&$b===$slug($stage[$toKey]??0);
 }
 private static function line_offset(string $context,int $tour,int $source,string $key,array $line):int|WP_Error {
  $offset=$line['day_offset']??0;
  if($context==='package'){
   $stages=get_post_meta($tour,'_mad4b_transport_stages_v1',true);
   if(is_array($stages)&&$stages){
    $matched=[];
    foreach($stages as $stage){if(!is_array($stage))continue;
     $stageKey=(string)($stage['key']??'');$expected=($stage['join']??'OR')==='AND'?$stageKey.'_'.$source:$stageKey;
     if($stageKey!==''&&$key===$expected&&in_array($source,array_map('intval',(array)($stage['transport_ids']??[])),true)){
      if(array_key_exists('route_line_id',$line)&&(!empty($stage['return_to_origin'])||!self::same_segment_terms($line,$stage,'origin_term_id','destination_term_id')))return new WP_Error('transport_bridge_saved_stage_segment_mismatch');
      $matched[]=$stage['day_offset']??null;
     }
    }
    if(count($matched)!==1||$matched[0]===null)return new WP_Error('transport_bridge_saved_stage_unverified');
    if(array_key_exists('day_offset',$line)&&(string)$offset!==(string)$matched[0])return new WP_Error('transport_bridge_saved_stage_day_mismatch');
    $offset=$matched[0];
   }else{
    // Simple OR selections have no persisted stage calendar. Use their saved input only.
    $stored=get_post_meta($tour,'_mad4b_transport_component_cost_inputs_v1',true);$matches=[];
    foreach(is_array($stored)?$stored:[] as $row)if(is_array($row)&&(int)($row['transportation_id']??0)===$source&&($row['stage_key']??'')===$key){
     if(array_key_exists('route_line_id',$line)&&((string)($row['route_line_id']??'')!==(string)$line['route_line_id']||!self::same_segment_terms($line,$row,'from_term_id','to_term_id')))return new WP_Error('transport_bridge_saved_stage_segment_mismatch');
     $matches[]=$row['day_offset']??0;
    }
    if(array_key_exists('route_line_id',$line)&&count($matches)!==1)return new WP_Error('transport_bridge_saved_stage_segment_mismatch');
    if(count($matches)>1)return new WP_Error('transport_bridge_saved_stage_unverified');
    $saved=$matches[0]??0;
    if(array_key_exists('day_offset',$line)&&(string)$offset!==(string)$saved)return new WP_Error('transport_bridge_saved_stage_day_mismatch');
    $offset=$saved;
   }
  }
  $valid=self::stage_date('',$offset);return is_wp_error($valid)?$valid:(int)$offset;
 }
 /** Request-local sizing only. Customer records are resolved by the original ACL-aware provider. */
 private static function party_context(array $request,int $tour,string $context):array|WP_Error|null {
  $scenario=array_key_exists('party_scenario',$request);$reference=array_key_exists('party_reference',$request);
  if(!$scenario&&!$reference)return null;
  if($scenario&&$reference)return new WP_Error('transport_bridge_party_source_ambiguous');
  if(!class_exists('MAD4B_PDF_Vehicle_Capacity_Policy_V1',false)||!class_exists('MAD4B_Transport_Request_Party_Context_V1',false))return new WP_Error('transport_bridge_capacity_provider_missing');
  $raw=$request[$scenario?'party_scenario':'party_reference'];
  if(!is_array($raw)||array_diff(array_keys($raw),$scenario?['adults','children','infants','large_bags']:['kind','id','large_bags']))return new WP_Error('transport_bridge_party_input_invalid');
  $bags=$raw['large_bags']??null;
  if($bags!==null&&(!is_int($bags)||$bags<0||$bags>480))return new WP_Error('transport_bridge_luggage_invalid');
  if($scenario){
   if($context==='standalone')return new WP_Error('transport_bridge_party_context_invalid');
   $fields=[];foreach(['adults','children','infants'] as $k){if(!is_int($raw[$k]??null)||$raw[$k]<0||$raw[$k]>600)return new WP_Error('transport_bridge_party_input_invalid');$fields['no_of_'.$k]=$raw[$k];}
   $counts=MAD4B_Transport_Request_Party_Context_V1::counts($fields);if(is_wp_error($counts))return $counts;
   return ['counts'=>$counts,'bags'=>$bags,'verified'=>false];
  }
  if($context!=='package'||!$tour)return new WP_Error('transport_bridge_party_reference_requires_package');
  $kind=$raw['kind']??null;$id=self::positive_id($raw['id']??0);
  $parent=MAD4B_Transport_Native_Cost_Inheritance_V1::exact_reference_id(get_post_meta($tour,'related_tour_id',true));
  if(!is_string($kind)||!$id||!$parent)return new WP_Error('transport_bridge_party_reference_invalid');
  $party=MAD4B_Transport_Request_Party_Context_V1::resolve($kind,$id,$parent);if(is_wp_error($party))return $party;
  return ['party'=>$party,'bags'=>$bags,'verified'=>true];
 }
 public static function evaluate(array $request) {
  if(!MAD4B_Transport_Distance_Time_V1::permitted())
   return new WP_Error('transport_bridge_forbidden');
  if(array_diff(array_keys($request),['context','tour_rate_id','travel_date','lines','party_scenario','party_reference']))
   return new WP_Error('transport_bridge_fields_unknown');
  $context=(string)($request['context']??'');
  if(!in_array($context,self::CONTEXTS,true))
   return new WP_Error('transport_bridge_context_invalid');
  $tourRaw=$request['tour_rate_id']??0;
  if($tourRaw===null||$tourRaw==='')$tourRaw=0;
  $tour=$tourRaw===0?0:self::positive_id($tourRaw);
  if($tourRaw!==0&&$tour===0)return new WP_Error('transport_bridge_tour_id_invalid');
  if($context==='package'&&!$tour)return new WP_Error('transport_bridge_package_tour_required');
  if($context==='standalone'&&$tour)return new WP_Error('transport_bridge_standalone_not_tour');
  if($tour&&(get_post_type($tour)!=='tour-rates'||
   !in_array(get_post_status($tour),['publish','draft','pending'],true)||
   !current_user_can('edit_post',$tour)))
   return new WP_Error('transport_bridge_tour_not_editable');
  $party=self::party_context($request,$tour,$context);if(is_wp_error($party))return $party;
  $travelDate=(string)($request['travel_date']??'');
  if($travelDate!==''){
   $dt=DateTimeImmutable::createFromFormat('!Y-m-d',$travelDate,new DateTimeZone('UTC'));
   if(!$dt||$dt->format('Y-m-d')!==$travelDate)
    return new WP_Error('transport_bridge_date_invalid');
  }
  $lines=$request['lines']??null;
  if(!is_array($lines)||!array_is_list($lines)||!$lines||count($lines)>30)
   return new WP_Error('transport_bridge_lines_invalid');
  $result=[];$seen=[];$totalCost=0.0;$totalScenario=0.0;$totalReferenceCost=0.0;$totalSelected=0.0;$fixedCount=0;$nativeFixedCount=0;$modeledCount=0;$missingReferenceCount=0;$pending=0;$allRatesPublished=true;
  foreach($lines as $index=>$line){
   if(!is_array($line)||array_diff(array_keys($line),self::LINE_FIELDS))
    return new WP_Error('transport_bridge_line_fields_invalid');
   $source=self::positive_id($line['transportation_id']??0);
   if(!$source||!self::allowed_source($source))
    return new WP_Error('transport_bridge_verified_source_required');
   $vehicle=sanitize_key((string)($line['vehicle']??''));
   if(!in_array($vehicle,MAD4B_Transport_Distance_Time_V1::VEHICLES,true))
    return new WP_Error('transport_bridge_vehicle_required');
   $rateRaw=$line['transport_rate_id']??0;
   if($rateRaw===null||$rateRaw==='')$rateRaw=0;
   $rate=$rateRaw===0?0:self::positive_id($rateRaw);
   if($rateRaw!==0&&$rate===0)return new WP_Error('transport_bridge_rate_id_invalid');
   if($rate&&!self::verified_rate($rate,$source))
    return new WP_Error('transport_bridge_rate_source_invalid');
   if($context==='standalone'&&!$rate)
    return new WP_Error('transport_bridge_standalone_rate_required');
   if(!$rate||get_post_status($rate)!=='publish')$allRatesPublished=false;
   $capacityEvidence=[];
   if($party){
    $policy=MAD4B_PDF_Vehicle_Capacity_Policy_V1::class;
    $sizing=$party['verified']?$policy::plan($vehicle,$party['party'],$party['bags']):$policy::scenario($vehicle,$party['counts'],$party['bags']);
    if(is_wp_error($sizing))return $sizing;
    $capacityEvidence=['capacity_planning'=>array_intersect_key($sizing,array_flip(['party_basis','party_total','verified_party_total','passenger_capacity_planning_limit','large_bags_planning_limit','large_bags_requested','luggage_input_status','minimum_vehicles_by_passengers','minimum_vehicles_by_luggage','vehicles_planning_estimate','requires_child_restraint_review','required_child_and_infant_seats','commercial_quantity_authorized','exact_vehicle_count_authorized']))];
   }
   $qty=self::quantity($party?$sizing['vehicles_planning_estimate']:($line['quantity']??1));
   if(is_wp_error($qty))return $qty;
   $stage=(string)($line['stage_key']??'');
   if($stage!==''&&!preg_match('/^[a-z0-9_-]{2,60}$/D',$stage))
    return new WP_Error('transport_bridge_stage_key_invalid');
   $key=$stage!==''?$stage:'source_'.$source;
   // Explicit selection: never double-count an alternative or repeated line.
   if(isset($seen[$key]))return new WP_Error('transport_bridge_duplicate_selected_stage');
   $seen[$key]=true;
   if($context==='package'&&(array_key_exists('route_from_point',$line)||array_key_exists('route_to_point',$line))){
    $stored=get_post_meta($tour,'_mad4b_transport_component_cost_inputs_v1',true);$matches=0;
    foreach(is_array($stored)?$stored:[] as $row){if(!is_array($row)||(int)($row['transportation_id']??0)!==$source||($row['stage_key']??'')!==$key)continue;
     if((string)($row['route_line_id']??'')!==(string)($line['route_line_id']??'')||($row['route_from_point']??null)!==($line['route_from_point']??null)||($row['route_to_point']??null)!==($line['route_to_point']??null))return new WP_Error('transport_bridge_saved_stage_segment_mismatch');$matches++;
    }
    if($matches!==1)return new WP_Error('transport_bridge_saved_stage_segment_mismatch');
   }
   $offset=self::line_offset($context,$tour,$source,$key,$line);if(is_wp_error($offset))return $offset;
   $serviceDate=self::stage_date($travelDate,$offset);if(is_wp_error($serviceDate))return $serviceDate;
   $segment=self::resolve_geographic_segment($source,$line);if(is_wp_error($segment))return $segment;
   if($rate){
    $bound=get_post_meta($rate,'trans_route_line_id_v1',true);$hasBound=$bound!==''&&$bound!==null&&$bound!=='0'&&$bound!==0;
    $pointScope=get_post_meta($rate,'trans_route_sector_points_v1',true);
    if($segment||$hasBound||($pointScope!==''&&$pointScope!==null&&$pointScope!==[])){
     if(!self::rate_scope_rank($rate,$segment)||!self::same_segment_terms($line,['from'=>MAD4B_Transport_Native_Cost_Inheritance_V1::exact_reference_id(get_post_meta($rate,'trans_from_term_id',true)),'to'=>MAD4B_Transport_Native_Cost_Inheritance_V1::exact_reference_id(get_post_meta($rate,'trans_to_term_id',true))],'from','to'))return new WP_Error('transport_bridge_rate_segment_scope_mismatch');
    }
   }
   $segmentEvidence=$segment?['geographic_segment'=>['line_id'=>$segment['line_id'],'canonical_line_id'=>$segment['canonical_line_id'],'identity'=>$segment['segment_identity'],'ordered_points'=>array_column($segment['points'],'identity'),'intermediate_point_count'=>$segment['intermediate_point_count']]]:[];
   $calc=$line;
   unset($calc['quantity'],$calc['stage_key'],$calc['day_offset']);
   $calc['transportation_id']=$source;
   $calc['transport_rate_id']=$rate;
   // Planning mode does not pretend an unsaved Tour Rate relation exists.
   $calc['tour_rate_id']=$context==='package'?$tour:0;
   $calc['vehicle']=$vehicle;
   $calc['service']=$line['service']??'transfer';
   $calc['road']=$line['road']??'highway';
   $calc['night']=$line['night']??false;
   $calc['peak']=$line['peak']??false;
   $identity=MAD4B_Transport_Native_Cost_Inheritance_V1::identity($calc);
   if(is_wp_error($identity))return $identity;
   if(!is_array($identity))return new WP_Error('transport_bridge_source_provenance_invalid');
   $nativeFixed=self::native_fixed_rate($calc,$identity,$serviceDate,$segment);
   if(is_wp_error($nativeFixed))return $nativeFixed;
   if(($nativeFixed['status']??'')==='native_fixed_rate_ready'){
    $unit=$nativeFixed['cost_egp'];$cost=round($unit*$qty,2);$totalSelected=round($totalSelected+$cost,2);$fixedCount++;$nativeFixedCount++;$missingReferenceCount++;
    $isAssigned=$context==='package';if(!$isAssigned)$pending++;
    $result[]=['stage_key'=>$key,'day_offset'=>$offset,'service_date'=>$serviceDate?:null,'transportation_id'=>$source,'transport_rate_id'=>$nativeFixed['rate_id'],'tour_rate_id'=>$isAssigned?$tour:null,'quantity_vehicles'=>$qty,'vehicle'=>$vehicle,'source_key'=>$nativeFixed['source_key'],'selected_price_source'=>'fixed_route','fixed_route_provider'=>'native_transport_rate','selected_unit_cost_egp'=>$unit,'selected_line_cost_egp'=>$cost,'geographic_price_scope'=>$nativeFixed['geographic_price_scope'],'native_rate_valid_from'=>$nativeFixed['valid_from'],'native_rate_valid_to'=>$nativeFixed['valid_to'],'source_actual_cost_reference_egp'=>null,'pdf_reference_line_cost_egp'=>null,'pdf_reference_less_model_variance_egp'=>null,'pdf_reference_cost_basis'=>'not_used_for_native_fixed_rate','modeled_unit_cost_egp'=>null,'modeled_line_cost_egp'=>null,'indicative_line_scenario_egp'=>null,'markup_pct'=>null,'markup_rule'=>'not_applied_to_component_cost','profile_field_sources'=>[],'distance_evidence'=>null,'base_minimum_nonadditive'=>true,'native_tour_relation_verified'=>$isAssigned,'optional_rate_status'=>'publish','road_distance_verified'=>false,'supplier_capacity_verified'=>false,'commercially_approved'=>false]+$segmentEvidence+$capacityEvidence;
    continue;
   }
   $fixed=$segment?['status'=>'explicit_line_requires_scoped_rate']:self::fixed_route($calc,$identity);
   if(is_wp_error($fixed))return $fixed;
   if(($fixed['status']??'')==='pdf_route_cost_reference_ready'){
    $unit=(float)$fixed['cost_after_discount_egp'];$cost=round($unit*$qty,2);
    $totalSelected=round($totalSelected+$cost,2);$totalReferenceCost=round($totalReferenceCost+$cost,2);$fixedCount++;
    $isAssigned=$context==='package';if(!$isAssigned)$pending++;
    $result[]=['stage_key'=>$key,'day_offset'=>$offset,'service_date'=>$serviceDate?:null,'transportation_id'=>$source,'transport_rate_id'=>$rate?:null,'tour_rate_id'=>$isAssigned?$tour:null,'quantity_vehicles'=>$qty,'vehicle'=>$vehicle,'source_key'=>$fixed['selected_source_key'],'selected_price_source'=>'fixed_route','selected_unit_cost_egp'=>$unit,'selected_line_cost_egp'=>$cost,'source_actual_cost_reference_egp'=>$unit,'pdf_reference_line_cost_egp'=>$cost,'pdf_reference_less_model_variance_egp'=>null,'pdf_reference_cost_basis'=>'verified_fixed_route_after_company_discount','modeled_unit_cost_egp'=>null,'modeled_line_cost_egp'=>null,'indicative_line_scenario_egp'=>null,'markup_pct'=>null,'markup_rule'=>'not_applied_to_component_cost','profile_field_sources'=>[],'distance_evidence'=>null,'base_minimum_nonadditive'=>true,'native_tour_relation_verified'=>$isAssigned,'optional_rate_status'=>$rate?get_post_status($rate):null,'road_distance_verified'=>false,'supplier_capacity_verified'=>false,'commercially_approved'=>false]+$segmentEvidence+$capacityEvidence;
    continue;
   }
   if(($fixed['status']??'')==='fixed_route_bundle_requires_explicit_review')return new WP_Error('transport_bridge_fixed_route_bundle_requires_review');
   if($segment&&!class_exists('MAD4B_Google_Transport_Routes_V1',false)&&(!isset($calc['km'],$calc['drive_min'])||$calc['km']===''||$calc['drive_min']===''))return new WP_Error('transport_bridge_segment_distance_time_required');
   $quote=MAD4B_Transport_Distance_Time_V1::calculate($calc);
   if(is_wp_error($quote))return new WP_Error(
    'transport_bridge_line_'.($index+1).'_'.$quote->get_error_code());
   if(empty($quote['inheritance_verified'])||!is_array($quote['native_inheritance'])||
      (int)($quote['native_inheritance']['transportation_id']??0)!==$source ||
      ($quote['source_price_role']??'')!=='self_cost' ||
      !empty($quote['checkout_authorized']))
    return new WP_Error('transport_bridge_source_provenance_invalid');
   $inheritance=$quote['native_inheritance'];
   $rawReference=$inheritance['source_actual_cost_egp']??null;
   if($rawReference===null){
    if(($inheritance['fixed_route_reference_status']??'')!=='not_priced'||($identity['source_rates'][$vehicle]??null)!==null)
     return new WP_Error('transport_bridge_reference_cost_unverified');
    $referenceUnit=null;$referenceLine=null;$missingReferenceCount++;
   }else{
    if(!is_numeric($rawReference)||!is_finite((float)$rawReference)||(float)$rawReference<=0)
     return new WP_Error('transport_bridge_reference_cost_unverified');
    $referenceUnit=(float)$rawReference;$referenceLine=round($referenceUnit*$qty,2);
    $totalReferenceCost=round($totalReferenceCost+$referenceLine,2);
   }
   $cost=round((float)$quote['estimated_operating_cost_egp']*$qty,2);
   $scenario=round((float)$quote['indicative_selling_scenario_egp']*$qty,2);
   $totalCost=round($totalCost+$cost,2);$totalSelected=round($totalSelected+$cost,2);$modeledCount++;
   $totalScenario=round($totalScenario+$scenario,2);
   $isAssigned=$context==='package';
   if(!$isAssigned)$pending++;
   $result[]=[
    'stage_key'=>$key,'day_offset'=>$offset,'service_date'=>$serviceDate?:null,'transportation_id'=>$source,'transport_rate_id'=>$rate?:null,
    'tour_rate_id'=>$isAssigned?$tour:null,'quantity_vehicles'=>$qty,
    'vehicle'=>$vehicle,'source_key'=>$quote['native_inheritance']['source_pdf_key']?:('native:'.$source),
    'selected_price_source'=>'distance_time','selected_unit_cost_egp'=>$quote['estimated_operating_cost_egp'],'selected_line_cost_egp'=>$cost,'fixed_route_resolution_status'=>$fixed['status']??'unknown',
    'source_actual_cost_reference_egp'=>$referenceUnit,
    'pdf_reference_line_cost_egp'=>$referenceLine,
    'pdf_reference_less_model_variance_egp'=>$referenceLine===null?null:round($referenceLine-$cost,2),
    'pdf_reference_cost_basis'=>$referenceLine===null?'fixed_route_not_priced':'self_source_original_pdf_2026_cost_not_date_confirmed',
    'modeled_unit_cost_egp'=>$quote['estimated_operating_cost_egp'],
    'modeled_line_cost_egp'=>$cost,
    'indicative_line_scenario_egp'=>$scenario,
    'markup_pct'=>$quote['markup']['effective_pct'],
    'markup_rule'=>$quote['markup']['base_rule'],
    'profile_field_sources'=>$quote['native_inheritance']['cost_field_sources'],
    'distance_evidence'=>$quote['distance_provenance'],
    'routing_provider_verified'=>!empty($quote['routing_provider_verified']),
    'base_minimum_nonadditive'=>$quote['dispatch_base']['application']==='included_minimum_not_additive' &&
        (float)$quote['dispatch_base']['billed_additional_surcharge_egp']===0.0,
    'native_tour_relation_verified'=>$isAssigned,
    'optional_rate_status'=>$rate?get_post_status($rate):null,
    'road_distance_verified'=>false,'supplier_capacity_verified'=>false,
    'commercially_approved'=>false
   ]+$segmentEvidence+$capacityEvidence;
  }
  return [
   'contract'=>self::CONTRACT,'context'=>$context,'currency'=>'EGP',
   'travel_date_context_only'=>$travelDate?:null,'trip_start_date'=>$travelDate?:null,'native_rate_date_basis'=>'trip_start_plus_stage_day_offset',
   'source_price_role'=>'self_cost','rate_creation_required'=>false,
   'transport_rate_optional_for_packages'=>true,
   'selected_components_count'=>count($result),'explicit_selection_only'=>true,
   'alternatives_auto_aggregated'=>false,
   'quantity_basis'=>$party?($party['verified']?'verified_request_capacity_planning':'explicit_party_scenario_capacity_planning'):'vehicles_not_people',
   'capacity_sizing_preview_only'=>$party!==null,'commercial_quantity_authorized'=>false,
   'preferred_package_cost_basis'=>'fixed_route_first_distance_time_second',
   'total_selected_company_cost_egp'=>$totalSelected,'fixed_route_line_count'=>$fixedCount,'native_fixed_rate_line_count'=>$nativeFixedCount,'distance_time_line_count'=>$modeledCount,
   'selected_cost_not_supplier_confirmed'=>true,'component_costs_nonadditive'=>true,
   'reference_cost_not_travel_date_confirmed'=>true,
   'total_pdf_reference_company_cost_egp'=>$missingReferenceCount?null:$totalReferenceCost,
   'known_pdf_reference_subtotal_egp'=>$totalReferenceCost,'missing_pdf_reference_line_count'=>$missingReferenceCount,
   'total_pdf_reference_less_modeled_variance_egp'=>($fixedCount||$missingReferenceCount)?null:round($totalReferenceCost-$totalCost,2),
   'total_modeled_operating_cost_egp'=>$modeledCount?$totalCost:null,
   'total_indicative_scenario_egp'=>$fixedCount?null:$totalScenario,
   'lines'=>$result,
   'tour_rate_id'=>$tour?:null,
   'package_relation_verified'=>$context==='package',
   'assignment_pending_count'=>$pending,
   'all_transport_rates_published'=>$allRatesPublished,
   'taxes_verified'=>false,'supplier_availability_verified'=>false,
   'route_and_pickup_verified'=>false,'company_commerce_policy_verified'=>false,
   'checkout_authorized'=>false,'rate_published'=>false,
   'write_performed'=>false,
   'receipt_sha256'=>hash('sha256',wp_json_encode([
     'site'=>home_url(),'context'=>$context,'tour_rate_id'=>$tour,
     'date'=>$travelDate,'lines'=>$result,
     'cost'=>$totalSelected,'scenario'=>$fixedCount?null:$totalScenario
   ])),
  ];
 }
}
