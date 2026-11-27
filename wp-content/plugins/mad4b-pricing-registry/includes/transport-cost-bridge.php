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
  'tolls','parking','extras','night','peak','quantity','stage_key'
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
  return get_post_type($id)==='transportations' &&
   in_array(get_post_status($id),['publish','draft'],true) &&
   get_post_meta($id,'_mad4b_transfer_pdf_2026_provider_id',true)==='self' &&
   get_post_meta($id,'_mad4b_transfer_pdf_2026_sha256',true)===
    MAD4B_Transport_Distance_Time_V1::SHA;
 }
 private static function verified_rate(int $id,int $source):bool {
  return get_post_type($id)==='transport-rates' &&
   in_array(get_post_status($id),['draft','pending','publish'],true) &&
   (int)get_post_meta($id,'source_post_id',true)===$source;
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
   if($rate){$from=absint(get_post_meta($rate,'trans_from_term_id',true));$to=absint(get_post_meta($rate,'trans_to_term_id',true));}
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
 public static function evaluate(array $request) {
  if(!MAD4B_Transport_Distance_Time_V1::permitted())
   return new WP_Error('transport_bridge_forbidden');
  if(array_diff(array_keys($request),['context','tour_rate_id','travel_date','lines']))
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
  $travelDate=(string)($request['travel_date']??'');
  if($travelDate!==''){
   $dt=DateTimeImmutable::createFromFormat('!Y-m-d',$travelDate,new DateTimeZone('UTC'));
   if(!$dt||$dt->format('Y-m-d')!==$travelDate)
    return new WP_Error('transport_bridge_date_invalid');
  }
  $lines=$request['lines']??null;
  if(!is_array($lines)||!array_is_list($lines)||!$lines||count($lines)>30)
   return new WP_Error('transport_bridge_lines_invalid');
  $result=[];$seen=[];$totalCost=0.0;$totalScenario=0.0;$totalReferenceCost=0.0;$totalSelected=0.0;$fixedCount=0;$modeledCount=0;$missingReferenceCount=0;$pending=0;$allRatesPublished=true;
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
   $qty=self::quantity($line['quantity']??1);
   if(is_wp_error($qty))return $qty;
   $stage=(string)($line['stage_key']??'');
   if($stage!==''&&!preg_match('/^[a-z0-9_-]{2,60}$/D',$stage))
    return new WP_Error('transport_bridge_stage_key_invalid');
   $key=$stage!==''?$stage:'source_'.$source;
   // Explicit selection: never double-count an alternative or repeated line.
   if(isset($seen[$key]))return new WP_Error('transport_bridge_duplicate_selected_stage');
   $seen[$key]=true;
   $calc=$line;
   unset($calc['quantity'],$calc['stage_key']);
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
   $fixed=self::fixed_route($calc,$identity);
   if(is_wp_error($fixed))return $fixed;
   if(($fixed['status']??'')==='pdf_route_cost_reference_ready'){
    $unit=(float)$fixed['cost_after_discount_egp'];$cost=round($unit*$qty,2);
    $totalSelected=round($totalSelected+$cost,2);$totalReferenceCost=round($totalReferenceCost+$cost,2);$fixedCount++;
    $isAssigned=$context==='package';if(!$isAssigned)$pending++;
    $result[]=['stage_key'=>$key,'transportation_id'=>$source,'transport_rate_id'=>$rate?:null,'tour_rate_id'=>$isAssigned?$tour:null,'quantity_vehicles'=>$qty,'vehicle'=>$vehicle,'source_key'=>$fixed['selected_source_key'],'selected_price_source'=>'fixed_route','selected_unit_cost_egp'=>$unit,'selected_line_cost_egp'=>$cost,'source_actual_cost_reference_egp'=>$unit,'pdf_reference_line_cost_egp'=>$cost,'pdf_reference_less_model_variance_egp'=>null,'pdf_reference_cost_basis'=>'verified_fixed_route_after_company_discount','modeled_unit_cost_egp'=>null,'modeled_line_cost_egp'=>null,'indicative_line_scenario_egp'=>null,'markup_pct'=>null,'markup_rule'=>'not_applied_to_component_cost','profile_field_sources'=>[],'distance_evidence'=>null,'base_minimum_nonadditive'=>true,'native_tour_relation_verified'=>$isAssigned,'optional_rate_status'=>$rate?get_post_status($rate):null,'road_distance_verified'=>false,'supplier_capacity_verified'=>false,'commercially_approved'=>false];
    continue;
   }
   if(($fixed['status']??'')==='fixed_route_bundle_requires_explicit_review')return new WP_Error('transport_bridge_fixed_route_bundle_requires_review');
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
    'stage_key'=>$key,'transportation_id'=>$source,'transport_rate_id'=>$rate?:null,
    'tour_rate_id'=>$isAssigned?$tour:null,'quantity_vehicles'=>$qty,
    'vehicle'=>$vehicle,'source_key'=>$quote['native_inheritance']['source_pdf_key'],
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
    'base_minimum_nonadditive'=>$quote['dispatch_base']['application']==='included_minimum_not_additive' &&
        (float)$quote['dispatch_base']['billed_additional_surcharge_egp']===0.0,
    'native_tour_relation_verified'=>$isAssigned,
    'optional_rate_status'=>$rate?get_post_status($rate):null,
    'road_distance_verified'=>false,'supplier_capacity_verified'=>false,
    'commercially_approved'=>false
   ];
  }
  return [
   'contract'=>self::CONTRACT,'context'=>$context,'currency'=>'EGP',
   'travel_date_context_only'=>$travelDate?:null,
   'source_price_role'=>'self_cost','rate_creation_required'=>false,
   'transport_rate_optional_for_packages'=>true,
   'selected_components_count'=>count($result),'explicit_selection_only'=>true,
   'alternatives_auto_aggregated'=>false,
   'quantity_basis'=>'vehicles_not_people',
   'preferred_package_cost_basis'=>'fixed_route_first_distance_time_second',
   'total_selected_company_cost_egp'=>$totalSelected,'fixed_route_line_count'=>$fixedCount,'distance_time_line_count'=>$modeledCount,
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
