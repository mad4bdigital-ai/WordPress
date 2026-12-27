<?php
/** Governed, nonfinancial price preview for original Fluent Form #6. */
defined('ABSPATH')||exit;
require_once __DIR__.'/presentation-form6-date-normalization-v1.php';
/**
 * Presentation is a governed runtime capability, not an environment type.
 * Explicit runtime enablement works for Staging (and for authorized deployments).
 * governed runtime keeps its isolated opt-in for standalone development only.
 */
function shared_product_form6_price_runtime_enabled(): bool {
 $commerce=defined('MAD4B_COMMERCE_RUNTIME_ENABLED') && MAD4B_COMMERCE_RUNTIME_ENABLED===true;
 $tenant=defined('MAD4B_BOOKING_V2_READONLY_ENABLED') && MAD4B_BOOKING_V2_READONLY_ENABLED===true;
 return ($commerce||$tenant) && function_exists('shared_product_booking_v2_preview');
}
if(!shared_product_form6_price_runtime_enabled())return;
/** Tax remains an informational projection until the original Woo receipt exists. */
function shared_form6_apply_woo_tax_preview(array $preview):array {
 if(!class_exists('\Commerce\Composition\RequestAdvancePayments',false)
   ||!is_numeric($preview['display_amount']??$preview['total']??null)
   ||!is_string($preview['currency']??null))return $preview;
 $tax=\Commerce\Composition\RequestAdvancePayments::wooTaxSnapshot(
   (float)($preview['display_amount']??$preview['total']),(string)$preview['currency']);
 if(is_wp_error($tax)) {
    $preview['tax_state']='requires_review';
    $preview['tax_reason']=$tax->get_error_code();
 }elseif($tax['applied']) {
    // Only server-calculated VAT; no second client-side percentage.
    $preview['tax']=$tax;
    $preview['tax_state']='woocommerce_native';
 }
 return $preview;
}
function shared_presentation_form6_price_quote($raw) {
 if(!is_array($raw)||array_diff(array_keys($raw),
 ['tour_id','source','rate_id','travel_date','adults','children','infants','occupancy','extras','child_ages','infant_ages']))
  return new WP_Error('form6_quote_invalid_fields');
 $tour=absint($raw['tour_id']??0);$source=$raw['source']??'';
 $rate=absint($raw['rate_id']??0);
 if(get_post_type($tour)!=='tours-and-activities'||get_post_status($tour)!=='publish')
  return new WP_Error('form6_quote_invalid_tour');
 $p=get_post($tour);
 $pricingTour=$tour;
 if($source==='rate'){
  $pricingTour=absint(get_post_meta($rate,'related_tour_id',true));
  $siblings=(class_exists('Travel_Tour_Rate_Display')||class_exists('ETG_Tour_Rate_Display'))
   ?(class_exists('Travel_Tour_Rate_Display',false)?Travel_Tour_Rate_Display::class:ETG_Tour_Rate_Display::class)::language_ids($tour):[$tour];
  if(!in_array($pricingTour,$siblings,true))return new WP_Error('form6_quote_wpml_rate_not_sibling');
  // Shared/default-language Rate fallback is source-specific, not a blanket
  // permission to quote any WPML sibling currency or market record.
  if(class_exists('MAD4B_Tour_Rate_Language_Policy_V1',false)){
   $locale=MAD4B_Tour_Rate_Language_Policy_V1::resolve_context($tour);
   if(($locale['resolved_source']??'')==='default_language' &&
      !MAD4B_Tour_Rate_Language_Policy_V1::eligible_rate($tour,$rate))
    return new WP_Error('form6_quote_rate_source_policy_mismatch');
  }
 }
 if(!$p||$p->post_password!==''||get_post_meta($tour,'_booking_experience_qa_pricing_fixture',true)!==''||in_array(strtolower((string)get_post_meta($tour,'stop_sale',true)),['1','yes','true'],true)||(string)get_post_meta($tour,'tour_public_status',true)==='0')
  return new WP_Error('form6_quote_protected_tour');
 if(!in_array($source,['direct','rate'],true))return new WP_Error('form6_quote_source_invalid');
 if($source==='rate'){
  $rp=get_post($rate);
  if(!$rp||$rp->post_type!=='tour-rates'||$rp->post_status!=='publish'||
      $rp->post_password!==''||(int)get_post_meta($rate,'related_tour_id',true)!==$pricingTour||
      in_array(strtolower((string)get_post_meta($rate,'stop_sale',true)),['1','yes','true'],true)||
      get_post_meta($rate,'_booking_experience_qa_pricing_fixture',true)!=='')
   return new WP_Error('form6_quote_rate_unavailable');
 }elseif($rate!==0)return new WP_Error('form6_quote_direct_rate_forbidden');
 foreach(['adults','children','infants'] as $key){
  $v=$raw[$key]??null;
  if((!is_int($v)&&!is_string($v))||!preg_match('/^(?:0|[1-9][0-9]{0,2})$/D',(string)$v))
   return new WP_Error('form6_quote_traveler_invalid');
 }
 $adults=(int)$raw['adults'];$children=(int)$raw['children'];$infants=(int)$raw['infants'];
 if($adults<1||$adults+$children+$infants>100)return new WP_Error('form6_quote_traveler_invalid');
 // Missing child/infant policy never hides an otherwise valid adult-source price.
 // Quote the adults only; unknown minor charges must not be treated as zero.
 $hasMinors=$children>0||$infants>0;
 $date=$raw['travel_date']??null;
 if(!is_string($date)||!preg_match('/^\d{4}-\d{2}-\d{2}$/D',$date)||!($parsed=DateTimeImmutable::createFromFormat('!Y-m-d',$date))||$parsed->format('Y-m-d')!==$date)
  return new WP_Error('form6_quote_date_invalid');
 $occupancy=$raw['occupancy']??'double';
 if(!in_array($occupancy,['single','double','triple'],true))return new WP_Error('form6_quote_occupancy_invalid');
 $extras=$raw['extras']??[];
 if(!is_array($extras)||!array_is_list($extras)||count($extras)>15)return new WP_Error('form6_quote_extras_invalid');
 $prepared=[];$unpricedRequests=[];
 foreach($extras as $extra){
  if(!is_array($extra)||array_diff(array_keys($extra),['tour_id','persons']))return new WP_Error('form6_quote_extra_fields');
  $id=absint($extra['tour_id']??0);$count=absint($extra['persons']??$adults);
  $maxExtra=$hasMinors?($adults+$children):$adults;
  if(!$id||$count<1||$count>$maxExtra)return new WP_Error('form6_quote_extra_invalid');
  if($hasMinors&&$count>$adults)$count=$adults;
  $status=class_exists('MAD4B_Package_Rate_Component_Contract_V1',false)
    ? MAD4B_Package_Rate_Component_Contract_V1::optionalPriceStatus($pricingTour,$id)
    : ['status'=>'existing_extra_price_policy'];
  if(($status['status']??'')==='request_only'){
    $unpricedRequests[]=['tour_id'=>$id,'persons'=>$count,
      'reason'=>$status['reason']??'supplier_or_schedule_review'];
    continue;
  }
  $prepared[]=['tour_id'=>$id,'rate_id'=>null,'quantities'=>['persons'=>$count]];
 }
 $payload=['schema_version'=>2,'tour_id'=>$pricingTour,'source'=>$source,
  'rate_id'=>$source==='rate'?$rate:null,'travel_date'=>$date,
  'audience'=>'general','occupancy'=>$occupancy,'booking_intent'=>'quote',
  'quantities'=>['persons'=>$adults],'selections'=>[],'extras'=>$prepared];
 $result=shared_product_booking_v2_preview($payload);
 if(is_wp_error($result))return new WP_Error($result->get_error_code(),'No eligible price preview');
 $total=$result['total']??null;$currency=$result['currency']??'';
 if(!is_numeric($total)||!is_finite((float)$total)||(float)$total<=0||
   !preg_match('/^[A-Z]{3}$/D',(string)$currency))return new WP_Error('form6_quote_amount_invalid');
 $lines=[];$extraPrices=[];
 foreach($result['lines']??[] as $line){
  $amount=$line['amount']??null;
  if(!is_numeric($amount)||!is_finite((float)$amount))return new WP_Error('form6_quote_line_invalid');
  $lines[]=['kind'=>$line['kind']??'additional','amount'=>round((float)$amount,2)];
  // Verified server quote only; no CPT price or currency copied into UI as a quote.
  if(($line['kind']??'')==='extra'){
   $extraId=absint($line['tour_id']??0);
   $unit=(string)($line['unit']??'');
   $quantity=$line['quantity']??null;
   if($extraId&&is_numeric($quantity)&&(float)$quantity>0&&
      in_array($unit,['per_person','per_trip','per_day','per_room','per_vehicle','per_cabin'],true)){
    $unitAmount=$unit==='per_person'?round((float)$amount/(float)$quantity,2):round((float)$amount,2);
    $extraPrices[(string)$extraId]=[
     'amount'=>$unitAmount,'currency'=>$currency,'unit'=>$unit,
     'status'=>'server_price_preview_only'];
   }
  }
 }
 $adultReference=round((float)$total,2);
 $preview=['status'=>$hasMinors?'partial_price_preview_only':'price_preview_only','tour_id'=>$tour,
  'pricing_tour_id'=>$pricingTour,'source'=>$source,
  'rate_id'=>$rate?:null,'currency'=>$currency,
  'subtotal'=>$hasMinors?null:round(array_sum(array_column($lines,'amount')),2),
  // Never assign an adult-only reference to the all-traveller total field.
  'total'=>$hasMinors?null:$adultReference,
  'base_preview_amount'=>$hasMinors?$adultReference:null,
  'base_preview_scope'=>$hasMinors?'adults_only_excludes_children_infants':null,
  'base_preview_adults'=>$hasMinors?$adults:null,
  // Presentation consumers must label this nonbinding amount by its scope.
  'display_amount'=>$adultReference,
  'display_kind'=>$hasMinors?'adults_only_reference':'nonbinding_price_preview',
  'display_notice'=>$hasMinors?'Child/infant charges are not included; final booking total requires review.':null,
  'child_price_state'=>$hasMinors?'requires_separate_pricing': 'not_applicable',
  'children_count'=>$children,'infants_count'=>$infants,
  'lines'=>$lines,'extra_prices'=>$extraPrices,
  'pricing_scope'=>$hasMinors?'adults_only_reference_without_minor_charges':'tour_base_and_eligible_optional_activities_only',
  'component_adjustments_certified'=>false,'availability'=>'not_checked',
  'checkout_ready'=>false,'order_created'=>false];
 if($unpricedRequests){
   $preview['status']='partial_price_preview_only';
   $preview['total']=null;
   $preview['subtotal']=null;
   $preview['base_preview_amount']=$adultReference;
   $preview['base_preview_scope']='priced_components_only_excludes_pending_optional_requests';
   $preview['display_kind']='partial_price_excludes_request_only_extras';
   $preview['display_notice']='Selected optional services require a separate quote; they are excluded from this amount.';
   $preview['extra_requests_unpriced']=$unpricedRequests;
   $preview['extras_pending_count']=count($unpricedRequests);
   $preview['pricing_scope']='base_and_verified_options_only_excludes_pending_requests';
 }
 if($hasMinors && !$unpricedRequests) {
   // Native age registry and separately configured unit-specific rules are
   // the only authority for an age-adjusted NONFINANCIAL retail preview.
   // A missing rule returns the exact preexisting adults-only response.
   $candidate=apply_filters('mad4b/form6_minor_price_preview',$preview,$raw,
     $result,$pricingTour,$rate,$source,$adults,$children,$infants);
   if(is_array($candidate) &&
      in_array($candidate['status']??'',
        ['partial_price_preview_only','age_adjusted_price_preview_only'],true) &&
      ($candidate['checkout_ready']??null)===false &&
      ($candidate['order_created']??null)===false)
     return shared_form6_apply_woo_tax_preview($candidate);
 }
 return shared_form6_apply_woo_tax_preview($preview);
}
/**
 * Informational, original-source price on the *marked QA fixture only*.
 * A protected QA fixture MUST NOT be transformed into a sale certificate.
 * This endpoint never adds accommodation, payments, supplier confirmations,
 * child pricing, or arbitrary cross-currency amounts.
 */
function shared_presentation_form6_indicative_qa_rate($raw) {
 if(!is_array($raw)||array_diff(array_keys($raw),
 ['tour_id','source','rate_id','travel_date','adults','children','infants','occupancy','extras','stay_stages']))
  return new WP_Error('indicative_fields_invalid');
 $tour=absint($raw['tour_id']??0);$rate=absint($raw['rate_id']??0);
 $post=get_post($tour);$rp=get_post($rate);
 if(($raw['source']??'')!=='rate'||!$post||!$rp||
   $post->post_type!=='tours-and-activities'||$post->post_status!=='publish'||
   $rp->post_type!=='tour-rates'||$rp->post_status!=='publish'||
   $post->post_password!==''||$rp->post_password!==''||
   (int)get_post_meta($rate,'related_tour_id',true)!==$tour||
   !str_starts_with((string)get_post_meta($tour,'_booking_experience_qa_pricing_fixture',true),'cart-lab-')||
   !str_starts_with((string)get_post_meta($rate,'_booking_experience_qa_pricing_fixture',true),'cart-lab-'))
  return new WP_Error('indicative_fixture_unavailable');
 foreach(['adults','children','infants'] as $key)
  if(!is_scalar($raw[$key]??null)||!preg_match('/^(0|[1-9][0-9]{0,2})$/D',(string)$raw[$key]))
   return new WP_Error('indicative_guest_invalid');
 $adults=(int)$raw['adults'];
 if($adults<1||$adults>50||(int)$raw['children']!==0||(int)$raw['infants']!==0)
  return new WP_Error('indicative_guest_pricing_pending');
 $occ=$raw['occupancy']??'';
 $slots=['single'=>1,'double'=>2,'triple'=>3];
 if(!isset($slots[$occ])||$adults%$slots[$occ]!==0)
  return new WP_Error('indicative_room_split_pending');
 $date=$raw['travel_date']??null;
 if(!is_string($date)||!preg_match('/^[0-9]{4}-[0-9]{2}-[0-9]{2}$/D',$date))
  return new WP_Error('indicative_date_invalid');
 $dt=DateTimeImmutable::createFromFormat('!Y-m-d',$date,new DateTimeZone('UTC'));
 if(!$dt||$dt->format('Y-m-d')!==$date)return new WP_Error('indicative_date_invalid');
 $start=(int)get_post_meta($rate,'tour_rate_start_date',true);
 $end=(int)get_post_meta($rate,'tour_rate_end_date',true);
 if($start<1||$end<$start||$dt->getTimestamp()<$start||$dt->getTimestamp()>$end||
   in_array(strtolower((string)get_post_meta($rate,'stop_sale',true)),['1','yes','true'],true)||
   (string)get_post_meta($rate,'avilabile_status',true)==='0')
  return new WP_Error('indicative_date_unavailable');
 if(!function_exists('pricing_rate_presentation')||!function_exists('pricing_currency_convert')||
   !function_exists('pricing_display_currency'))return new WP_Error('indicative_pricing_unavailable');
 $presented=pricing_rate_presentation($rate);
 if(($presented['status']??'')!=='available')return new WP_Error('indicative_pricing_unavailable');
 $choice=null;
 foreach($presented['options']??[] as $option)
  if(($option['occupancy']??'')===$occ){$choice=$option;break;}
 if(!$choice||!is_numeric($choice['final']??null)||$choice['final']<=0)
  return new WP_Error('indicative_occupancy_unpriced');
 $source=(string)$presented['currency'];$display=pricing_display_currency();
 $base=round((float)$choice['final']*$adults,2);
 $selected=$raw['extras']??[];
 if(!is_array($selected)||!array_is_list($selected)||count($selected)>15)
  return new WP_Error('indicative_extras_invalid');
 $associated=get_post_meta($tour,'tour_optional_extras',true);
 $ids=array_map('intval',is_array($associated)?$associated:[]);
 $seen=[];$pricedExtras=0.0;$extraPending=0;
 foreach($selected as $extra){
  if(!is_array($extra)||array_diff(array_keys($extra),['tour_id','persons']))
   return new WP_Error('indicative_extra_fields_invalid');
  $extraId=absint($extra['tour_id']??0);$count=$extra['persons']??null;
  if(!$extraId||!in_array($extraId,$ids,true)||isset($seen[$extraId])||
     !is_scalar($count)||!preg_match('/^[1-9][0-9]{0,2}$/D',(string)$count)||
     (int)$count>$adults)
   return new WP_Error('indicative_extra_selection_invalid');
  $seen[$extraId]=true;
  $ep=get_post($extraId);
  if(!$ep||$ep->post_type!=='tours-and-activities'||$ep->post_status!=='publish'||
     $ep->post_password!==''||get_post_meta($extraId,'tour_mode',true)!=='extra_trip'||
     in_array(strtolower((string)get_post_meta($extraId,'stop_sale',true)),['1','yes','true'],true))
   return new WP_Error('indicative_extra_unavailable');
  $rawAmount=null;$extraCurrency='';
  if(function_exists('mad4b_tour_cost_mapped_selling_price_v1')){
   $mappedExtra=mad4b_tour_cost_mapped_selling_price_v1((int)$extraId,0);
   if(is_array($mappedExtra)&&($mappedExtra['status']??'')==='available'&&is_numeric($mappedExtra['selling_amount']??null)&&(float)$mappedExtra['selling_amount']>0&&is_string($mappedExtra['selling_currency']??null)&&preg_match('/^[A-Z]{3}$/D',$mappedExtra['selling_currency'])){
    $rawAmount=(float)$mappedExtra['selling_amount'];
    $extraCurrency=$mappedExtra['selling_currency'];
   }
  }
  if($rawAmount===null){
   $rawAmount=get_post_meta($extraId,'start_price',true);
   $extraCurrency=class_exists('MAD4B_Component_Selling_Basis_V1',false)
    ?MAD4B_Component_Selling_Basis_V1::currency($extraId)
    :(string)get_post_meta($extraId,'tour_base_currency',true);
  }
  $extraUnit=class_exists('MAD4B_Component_Selling_Basis_V1',false)
   ?MAD4B_Component_Selling_Basis_V1::unit($extraId)
   :(string)get_post_meta($extraId,'tour_price_unit',true);
  if(!str_starts_with((string)get_post_meta($extraId,'_booking_experience_qa_pricing_fixture',true),'cart-lab-')||
     $extraUnit!=='per_person'||
     $extraCurrency!==$source||!is_scalar($rawAmount)||!is_numeric($rawAmount)||
     !is_finite((float)$rawAmount)||(float)$rawAmount<=0){
    $extraPending++;continue;
  }
  $pricedExtras+=round((float)$rawAmount*(int)$count,2);
 }
 $stays=shared_form6_review_stays($tour,$rate,$date,$adults,$raw['stay_stages']??[]);
 if(is_wp_error($stays))return $stays;
 $additional=0.0;$stayCurrencyPending=0;
 foreach($stays['source_totals'] as $c=>$amount){
  if($c===$source)$additional+=(float)$amount;
  elseif(function_exists('pricing_currency_convert')){
   $fx=pricing_currency_convert((float)$amount,$c,$source);
   if($fx===null||!is_numeric($fx))$stayCurrencyPending++;
   else $additional+=(float)$fx;
  }else $stayCurrencyPending++;
 }
 $totalSource=round($base+$pricedExtras+$additional,2);
 $converted=pricing_currency_convert($totalSource,$source,$display);
 if($converted===null||$converted<=0)return new WP_Error('indicative_currency_unavailable');
 return shared_form6_apply_woo_tax_preview(['status'=>'indicative_preview_only','currency'=>$display,
   'total'=>$converted,'adult_count'=>$adults,'occupancy'=>$occ,
   'extras_included'=>count($selected)>0&&$extraPending===0,
   'extras_pending_count'=>$extraPending,
   'stay_lines'=>$stays['rows'],'stay_pending_count'=>$stays['pending_count']+$stayCurrencyPending,
   'stay_additional_included'=>$additional>0,'accommodation_included'=>false,
   'source_currency'=>$source,'checkout_ready'=>false,
   'availability'=>'not_checked','order_created'=>false]);
}

require_once __DIR__.'/presentation-form6-source-context-v1.php';
add_action('rest_api_init',static function(){
 register_rest_route('shared-product/v1','/tour-form-indicative-qa-preview',[
  'methods'=>WP_REST_Server::READABLE,'permission_callback'=>'__return_true',
  'callback'=>static function(WP_REST_Request $request){
   $input=$request->get_query_params();
   $input=array_intersect_key($input,array_flip([
     'tour_id','source','rate_id','travel_date','adults',
     'children','infants','occupancy']));
   $extras=$request->get_param('extras');
   $input['extras']=is_string($extras)&&strlen($extras)<=2048?json_decode($extras,true):[];
   $stays=$request->get_param('stay_stages');
   $input['stay_stages']=is_string($stays)&&strlen($stays)<=4096?json_decode($stays,true):[];
   // A price depends on party size, occupancy, current FX and selected
   // extras: NEVER cache one visitor's estimate as another's.
   do_action('litespeed_control_set_nocache','Local QA quote estimate');
   $result=shared_presentation_form6_indicative_qa_rate($input);
   $response=is_wp_error($result)
    ?new WP_Error($result->get_error_code(),'Estimated price unavailable',['status'=>422])
    :rest_ensure_response($result);
   if($response instanceof WP_REST_Response){
    $response->header('Cache-Control','private, no-store, max-age=0');
    $response->header('X-Robots-Tag','noindex, nofollow');
   }
   return $response;
  }
 ]);
 register_rest_route('shared-product/v1','/tour-form-price-preview',[
  'methods'=>WP_REST_Server::CREATABLE,'permission_callback'=>'__return_true',
  'callback'=>static function(WP_REST_Request $request){
   $result=shared_presentation_form6_price_quote($request->get_json_params());
   if(is_wp_error($result))return new WP_Error($result->get_error_code(),
     'Price preview unavailable',['status'=>422]);
   $response=rest_ensure_response($result);
   if($response instanceof WP_REST_Response){
    $response->header('Cache-Control','private, no-store, max-age=0');
    $response->header('X-Robots-Tag','noindex, nofollow');
   }
   return $response;
  }
 ]);
});

// The canonical Presentation Fluent controller owns the single Form #6 price UI.
// Do not append a second widget: Tour Rate is selected by its broker, not a form field.

/**
 * Retain source-verified stage/property preferences for staff review only.
 * This intentionally does NOT turn a selected hotel into a priced stay.
 */
function shared_presentation_form6_validate_stay_choices($tour,$rate,$rows){
 if(!is_array($rows)||!array_is_list($rows)||count($rows)>20)
  return new WP_Error('form6_stay_selection_invalid');
 if(!$rows)return [];
 require_once __DIR__.'/presentation-form6-occupancy-policy-v1.php';
 if(get_post_type($tour)!=='tours-and-activities'||
    get_post_type($rate)!=='tour-rates'||get_post_status($rate)!=='publish'||
    !shared_form6_verified_rate_parent_v1(absint($tour),absint($rate)))
  return new WP_Error('form6_stay_rate_unverified');
 $context=shared_form6_accommodation_policy_v1((int)$tour);
 $defined=$context['plans_by_rate'][(string)(int)$rate]['stages']??null;
 if(!is_array($defined)||count($defined)>20)return new WP_Error('form6_stay_stage_source_missing');
 $allowed=[];
 foreach($defined as $stage){
  $key=$stage['key']??null;
  if(!is_string($key)||!preg_match('/^[a-z0-9_-]{2,45}$/D',$key)||
     !is_array($stage['properties']??null))return new WP_Error('form6_stay_stage_source_invalid');
  $allowed[$key]=array_map('intval',$stage['properties']);
 }
 $out=[];$seen=[];
 foreach($rows as $row){
  if(!is_array($row)||array_diff(array_keys($row),['stage_key','property_id'])||
     !isset($row['stage_key'],$row['property_id'])||
     !is_string($row['stage_key'])||
     !preg_match('/^[a-z0-9_-]{2,45}$/D',$row['stage_key'])||
     !is_int($row['property_id'])||
     isset($seen[$row['stage_key']])||
     !in_array($row['property_id'],$allowed[$row['stage_key']]??[],true)||
     get_post_type($row['property_id'])!=='properties'||
     get_post_status($row['property_id'])!=='publish')
   return new WP_Error('form6_stay_choice_not_linked');
  $seen[$row['stage_key']]=true;
  $out[]=['stage_key'=>$row['stage_key'],'property_id'=>$row['property_id']];
 }
 return $out;
}

/** Verify source and mapped fields before invoking the existing price preview. */
function shared_form6_submission_projection_context_v1(int $fid,array $input,array $response,array $fields): ?array {
 $owner='Commerce\\Composition\\RequestAdvancePayments';$router='Commerce\\Composition\\FormRouter';$mappingProvider='Commerce_Operations_Intake_Source_Bridge';
 if($fid<1||!is_callable([$owner,'verifyNativeMount'])||!is_callable([$router,'templateIdentity'])||!is_callable([$mappingProvider,'verified_mapping']))return null;
 $params=['tour_id','source','rate_id','travel_date','adults','children','infants','occupancy','extras','stay_stages'];
 if(array_diff(array_keys($input),$params))return null;
 $positive=static fn($v)=>(is_int($v)||is_string($v))?(int)filter_var($v,FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]):0;
 $tour=$positive($input['tour_id']??null);$source=$input['source']??null;$rate=$positive($input['rate_id']??null);
 if(!$tour||!in_array($source,['direct','rate'],true)||($source==='rate'&&!$rate)||($source==='direct'&&!in_array($input['rate_id']??null,[null,0,'0'],true)))return null;
 if($positive($fields['__fluent_form_embded_post_id']??null)!==$tour||$owner::verifyNativeMount($fields['commerce_request_mount']??null,$fid,$rate)!==$tour)return null;
 $post=get_post($tour);if(!$post||$post->post_type!=='tours-and-activities'||$post->post_status!=='publish'||$post->post_password!=='')return null;
 $route=$router::templateIdentity($tour,$rate?:null);
 if(is_wp_error($route)||($route['booking_form_id']??null)!==$fid||($route['inquiry_form_id']??null)===$fid||($route['checkout_authority']??null)!==false)return null;
 // Do not intercept an original payment-owned form, including configured but not yet ready routes.
 $payment='Commerce\\Composition\\SingleFluentPaymentRouter';
 if(is_callable([$payment,'config'])){$cfg=$payment::config();if(($cfg['enabled']??'no')==='yes'&&(int)($cfg['form_id']??0)===$fid)return null;}
 $policy=$owner::policy($tour,$rate);
 if(($policy['enabled']??null)!=='no'&&($policy['mode']??null)!=='request_only')return null;
 $m=$mappingProvider::verified_mapping($fid);if(is_wp_error($m)||($m['date_meaning']??null)!=='requested_arrival')return null;
 $counts=[];foreach(['adults','children','infants'] as $key){
  $field=$m[$key]??null;$v=is_string($field)?($response[$field]??null):null;$wanted=$input[$key]??null;
  if((!is_int($v)&&!is_string($v))||(!is_int($wanted)&&!is_string($wanted)))return null;
  $n=filter_var($v,FILTER_VALIDATE_INT,['options'=>['min_range'=>$key==='adults'?1:0,'max_range'=>100]]);
  if($n===false||(string)$v!==(string)$wanted)return null;$counts[$key]=$n;
 }
 if(array_sum($counts)>100||!empty($response[$m['flex_to']??'']??null)||($response['tour_date_flexibility']??'false')==='true'||!empty($response['checkbox_Services']))return null;
 if(!shared_form6_dates_equal_v1($response[$m['date']]??null,$input['travel_date']??null,$fid,$m['date']))return null;
 return ['tour'=>$tour,'rate'=>$rate,'form_id'=>$fid,'date_field'=>$m['date'],'mapping'=>$m,'counts'=>$counts];
}
// Existing native quote owner, nonfinancial submissions only.
add_filter('fluentform/filter_insert_data',static function($insert){
 if(!shared_product_form6_price_runtime_enabled()||!is_array($insert))return $insert;
 $id=$insert['form_id']??null;if((!is_int($id)&&!is_string($id))||!($fid=filter_var($id,FILTER_VALIDATE_INT,['options'=>['min_range'=>1]])))return $insert;
 $submissionFields=[];if(is_string($_POST['data']??null)&&strlen($_POST['data'])<=90000)parse_str(wp_unslash($_POST['data']),$submissionFields);
 foreach(['shared_tour_selection_v2','__fluent_form_embded_post_id','commerce_request_mount'] as $key){if(!isset($submissionFields[$key])&&is_scalar($_POST[$key]??null))$submissionFields[$key]=wp_unslash($_POST[$key]);}
 $raw=$submissionFields['shared_tour_selection_v2']??null;
 if(!is_string($raw)||strlen($raw)>4096||$raw==='')return $insert;
 $input=json_decode($raw,true);$response=json_decode((string)($insert['response']??''),true);
 if(!is_array($input)||!is_array($response))return $insert;
 $context=shared_form6_submission_projection_context_v1($fid,$input,$response,$submissionFields);if(!$context)return $insert;
 $formDate=$input['travel_date'];
 $record=['version'=>2,'state'=>'requires_review','checkout_ready'=>false,'availability'=>'not_checked','order_created'=>false,
  'source_adapter'=>'mad4b_dynamic_nonfinancial_projection_v1','source_form_id'=>$fid,'source_date_field'=>$context['date_field']];
 // Never persist a browser-supplied total. Always re-quote on the server.
 $priceInput=$input;
 unset($priceInput['stay_stages']);
 // Recompute the native Fluent age receipt against the verified mount, mapped
 // counts and actual form fields. Hidden selection never supplies age evidence.
 $ageContext=['domain'=>'tour','product_id'=>$context['tour'],'rate_id'=>$context['rate']];
 if($context['counts']['children']+$context['counts']['infants']>0){
  $record['age_evidence_state']='requires_review';
  if(is_callable(['MAD4B_Age_Fluent_Forms','validated_receipt'])&&is_callable(['MAD4B_Age_Occupancy_Registry','booking_evidence'])){
   $cfg=MAD4B_Age_Fluent_Forms::config($fid);
   if(is_array($cfg)&&($cfg['children']??null)===$context['mapping']['children']&&($cfg['infants']??null)===$context['mapping']['infants']&&in_array($cfg['context_mode']??null,['adaptive','tour_only'],true)){
    $age=MAD4B_Age_Fluent_Forms::validated_receipt($fid,$response,$ageContext,$submissionFields);
    if(is_array($age)&&($age['context_mode']??null)==='tour'&&$age['children']===$context['counts']['children']&&$age['infants']===$context['counts']['infants']){
     $evidence=MAD4B_Age_Occupancy_Registry::booking_evidence($age,$ageContext,array_sum($context['counts']));
     if(is_array($evidence)){
      $record['age_evidence']=$evidence;$record['age_evidence_state']='native_policy_verified';
      $priceInput['child_ages']=array_slice($evidence['child_ages'],0,$evidence['children']);$priceInput['infant_ages']=$evidence['infant_ages'];
     }
    }
   }
  }
 }
 $quote=shared_presentation_form6_price_quote($priceInput);
 $record['tour_id']=$context['tour'];
 $record['source']=in_array($input['source']??'', ['direct','rate'],true)?$input['source']:'unknown';
 $record['rate_id']=$context['rate'];
 $record['travel_date']=$formDate;
 // Pricing basis (single/double/triple Rate tier) is not proof that a
 // hotel or room is part of the booking. Ingest room occupancy only when
 // MU Presentation confirms accommodation linked to the selected Rate.
 require_once __DIR__.'/presentation-form6-occupancy-policy-v1.php';
 $stayPolicy=shared_form6_accommodation_policy_v1($record['tour_id']);
 $hasStay=$record['rate_id']>0&&
   !empty($stayPolicy['rates_with_stay'][(string)$record['rate_id']]);
 $basis=in_array($input['occupancy']??'', ['single','double','triple'],true)
  ?$input['occupancy']:null;
 $record['pricing_occupancy_basis']=$basis;
 $record['occupancy']=$hasStay?$basis:null;
 $record['accommodation_applicable']=$hasStay;
 $stayChoices=$hasStay
  ?shared_form6_review_stays(
     $record['tour_id'],$record['rate_id'],$formDate,
     (int)($input['adults']??0),$input['stay_stages']??[])
  :(!empty($input['stay_stages'])
     ?new WP_Error('stay_unavailable_for_tour')
     :['rows'=>[],'pending_count'=>0]);
 $record['stay_stages']=is_wp_error($stayChoices)?[]:$stayChoices['rows'];
 $record['stay_review_required']=$hasStay;
 $record['stay_pricing_scope']=$hasStay
  ?'priced_components_or_supplier_review':'no_accommodation';
 if(is_wp_error($stayChoices))$record['stay_validation']='source_choice_unverified';
 else $record['stay_pending_count']=$stayChoices['pending_count'];
 $record['extras']=[];
 $record['extras_review_required']=false;
 $record['extras_validation']='not_selected';
 if(is_array($input['extras']??null)){
  // Server-side consent to an optional activity is based on the original
  // linked CPT relationship, not on a presentation-only QA/JSF view token.
  // A protected fixture never becomes a sale authority by this validation.
  $ids=[];
  if((string)get_post_meta($record['tour_id'],'tour_extras_status',true)==='1'){
   $rawLinks=get_post_meta($record['tour_id'],'tour_optional_extras',true);
   if(is_string($rawLinks))$rawLinks=maybe_unserialize($rawLinks);
   if(is_string($rawLinks))$rawLinks=explode(',',$rawLinks);
   if(is_array($rawLinks)&&count($rawLinks)<=100){
    foreach($rawLinks as $linked){
     if(!is_scalar($linked)||!ctype_digit(trim((string)$linked)))continue;
     $id=absint($linked);$p=get_post($id);
     if($id===$record['tour_id']||!$p||
        $p->post_type!=='tours-and-activities'||$p->post_status!=='publish'||
        $p->post_password!==''||!in_array((string)get_post_meta($id,'tour_mode',true),
          ['activity','extra_trip'],true)||
        (string)get_post_meta($id,'tour_public_status',true)==='0'||
        in_array(strtolower((string)get_post_meta($id,'stop_sale',true)),
          ['1','yes','true'],true))continue;
     $ids[$id]=true;
    }
   }
  }
  $seen=[];$invalid=false;
  foreach($input['extras'] as $extra){
   if(!is_array($extra)||array_diff(array_keys($extra),['tour_id','persons'])){
    $invalid=true;continue;
   }
   $id=absint($extra['tour_id']??0);$persons=$extra['persons']??null;
   if(!$id||!isset($ids[$id])||isset($seen[$id])||
      !is_scalar($persons)||!preg_match('/^[1-9][0-9]{0,2}$/D',(string)$persons)||
      (int)$persons>(int)($input['adults']??0)+(int)($input['children']??0)){
    $invalid=true;continue;
   }
   $seen[$id]=true;
   $record['extras'][]=['tour_id'=>$id,'persons'=>(int)$persons];
  }
  $record['extras_review_required']=!empty($record['extras']);
  $record['extras_validation']=$invalid?'source_choice_unverified':
    ($record['extras']?'linked_preferences':'not_selected');
 }

 if(is_wp_error($quote)){
  $record['reason']=$quote->get_error_code();
 }else{
  // Persist a server-priced adult reference, never a fabricated child-inclusive total.
  $ageEstimate=($quote['status']??'')==='age_adjusted_price_preview_only';
  $partial=($quote['status']??'')==='partial_price_preview_only'||$ageEstimate;
  $record['state']=$partial?'partial_price_preview':'server_price_preview';
  $record['currency']=$quote['currency'];
  if($partial){
   $record['base_preview_amount']=$ageEstimate?($quote['adult_reference']??null):$quote['base_preview_amount'];
   $record['base_preview_adults']=$ageEstimate?$context['counts']['adults']:$quote['base_preview_adults'];
   if($ageEstimate){$record['age_adjusted_preview_amount']=$quote['total'];$record['age_pricing_receipt']=$quote['age_pricing_receipt'];}
   if((int)($input['children']??0)+(int)($input['infants']??0)>0)$record['minor_price_state']=$ageEstimate?'configured_preview_requires_review':'requires_separate_pricing';
   if(!empty($quote['extra_requests_unpriced'])){
    $record['extras_review_required']=true;
    $record['extra_requests_unpriced']=$quote['extra_requests_unpriced'];
   }
   $record['checkout_ready']=false;
  }else $record['total']=$quote['total'];
  $record['price_scope']=$quote['pricing_scope'];
  // Keep the verified context identity; direct preview's null is a quote representation, not a new identity.
  $record['rate_id']=$context['rate'];
 }
 // Separate, bounded preference-only input: never a price or booking authority.
 // Verify links against the parent CPT and the selected Tour Rate before
 // persisting a request-for-review transport choice.
 $transportRaw=$_POST['shared_transport_preferences_v1']??null;
 if($transportRaw===null&&is_array($submissionFields??null))
  $transportRaw=$submissionFields['shared_transport_preferences_v1']??null;
 $record['transport_options']=[];
 $record['transport_review_required']=false;
 $record['transport_validation']='not_selected';
 // Direct pricing quotes canonically store rate_id=null, while the hidden
 // transport preference contract uses 0. Normalize only for validation;
 // do not change either original record's documented representation.
 $transportRateContext=absint($record['rate_id']??0);
 // Tour-based pricing can accept transport preferences without an invented
 // Rate. Server authority comes from the original price-entry source, never
 // from the browser's rate_id=0, a JetEngine condition or QA preview state.
 $rateLessTransportAllowed=false;
 if($transportRateContext===0&&$record['source']==='direct'
   &&class_exists('Shared_Tour_Pricing_Entry_v1')
   &&get_post_status($record['tour_id'])==='publish'){
  $priceEntry=Shared_Tour_Pricing_Entry_v1::inspect((int)$record['tour_id']);
  $rateLessTransportAllowed=!empty($priceEntry['ok'])
   &&in_array($priceEntry['effective_mode']??'',
     ['direct_per_person','seed_rate_simulation','inquiry'],true);
 }
 if(is_string($transportRaw)&&strlen($transportRaw)<=4096){
  $transport=json_decode(wp_unslash($transportRaw),true);
  if(is_array($transport)&&
     !array_diff(array_keys($transport),['tour_id','rate_id','options'])&&
     (int)($transport['tour_id']??0)===$record['tour_id']&&
     (int)($transport['rate_id']??0)===$transportRateContext&&
     ($rateLessTransportAllowed||
      ($transportRateContext>0&&get_post_type($transportRateContext)==='tour-rates'
       &&get_post_status($record['rate_id'])==='publish'&&
       ( (int)get_post_meta($record['rate_id'],'related_tour_id',true)===$record['tour_id'] ||
        (class_exists('MAD4B_Tour_Rate_Language_Policy_V1',false) &&
         MAD4B_Tour_Rate_Language_Policy_V1::resolve_context((int)$record['tour_id'])['resolved_source']==='default_language' &&
         MAD4B_Tour_Rate_Language_Policy_V1::eligible_rate((int)$record['tour_id'],(int)$record['rate_id'])))))&&
     is_array($transport['options']??null)&&
     array_is_list($transport['options'])&&count($transport['options'])<=30&&
     class_exists('Shared_Product_Presentation_Transport_Context_v1')){
    $sources=Shared_Product_Presentation_Transport_Context_v1::categories();
    $seenTransport=[];
    foreach($transport['options'] as $choice){
     if(!is_array($choice)||array_diff(array_keys($choice),
       ['transport_id','group','rate_id','extras']))continue;
     $group=(string)($choice['group']??'');
     $category=str_starts_with($group,'transport-')?substr($group,10):'';
     if(!isset($sources[$category])||$group!=='transport-'.$category)continue;
     $source=(string)$sources[$category]['source'];
     if((string)get_post_meta($record['tour_id'],(string)$sources[$category]['enabled'],true)!=='1')continue;
     $rawLinks=get_post_meta($record['tour_id'],$source,true);
     if(is_string($rawLinks))$rawLinks=maybe_unserialize($rawLinks);
     if(is_scalar($rawLinks))$rawLinks=array_filter(array_map('trim',explode(',',(string)$rawLinks)));
     $allowed=array_map('absint',is_array($rawLinks)?$rawLinks:[]);
     $id=absint($choice['transport_id']??0);
     if(!$id||isset($seenTransport[$id])||!in_array($id,$allowed,true)||
       get_post_type($id)!=='transportations'||get_post_status($id)!=='publish'||
       empty(Shared_Product_Presentation_Transport_Context_v1::candidate($id,$category)['ok'])||
       (function_exists('service_channel_allowed')&&
        !service_channel_allowed('transportations','tour_component')))continue;
     $seenTransport[$id]=true;
     $candidate=['transport_id'=>$id,'group'=>$group,'review_required'=>true];
     $extras=$choice['extras']??[];
     if($extras){
      $rid=absint($choice['rate_id']??0);
      if(!$rid||get_post_type($rid)!=='transport-rates'||
         get_post_status($rid)!=='publish'||
         !class_exists('BookingExperience\\Transport_Extras_V1'))continue;
      $rates=BookingExperience\transport_rate_candidates($id);
      if(!in_array($rid,array_map(static fn($post)=>(int)$post->ID,$rates),true))continue;
      $verified=BookingExperience\Transport_Extras_V1::review_selection($rid,$extras);
      if(is_wp_error($verified))continue;
      $candidate['rate_id']=$rid;
      $candidate['extras_review']=$verified['selections'];
      $candidate['extras_financially_verified']=false;
     }elseif(!is_array($extras)||!array_is_list($extras))continue;
     $record['transport_options'][]=$candidate;
    }
    $record['transport_review_required']=!empty($record['transport_options']);
    $record['transport_validation']=count($record['transport_options'])!==count($transport['options'])
      ?'source_choice_unverified'
      :($record['transport_options']?'linked_preferences_requires_supplier_review':'not_selected');
   }else{
    // Rejected intent must never become a payable transportation line.
    $record['transport_validation']='source_or_rate_mismatch';
   }
 }
 $record=\Commerce\Composition\RequestAdvancePayments::sealIntent($record,$fid);
 $response['_shared_tour_booking_intent_v2']=$record;
 $insert['response']=wp_json_encode($response,JSON_UNESCAPED_UNICODE);
 return $insert;
},25,1);

/** Original saved row plus native seal, not a browser-supplied intent. */
function shared_form6_verified_submission_projection_v1($fid,$sid): ?array {
 if((!is_int($fid)&&!is_string($fid))||(!is_int($sid)&&!is_string($sid)))return null;
 $fid=filter_var($fid,FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]);$sid=filter_var($sid,FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]);
 $owner='Commerce\\Composition\\RequestAdvancePayments';$router='Commerce\\Composition\\FormRouter';
 if(!$fid||!$sid||!is_callable([$owner,'verifySavedIntent'])||!is_callable([$router,'templateIdentity']))return null;
 global $wpdb;$saved=$wpdb->get_row($wpdb->prepare("SELECT form_id,status,response FROM {$wpdb->prefix}fluentform_submissions WHERE id=%d AND form_id=%d LIMIT 1",$sid,$fid),ARRAY_A);
 if(!is_array($saved)||(int)($saved['form_id']??0)!==$fid||in_array($saved['status']??'', ['spam','trashed','deleted'],true))return null;
 $data=json_decode((string)($saved['response']??''),true);if(!is_array($data))return null;
 $intent=$owner::verifySavedIntent($data,$fid);
 if(!is_array($intent)||($intent['version']??null)!==2||($intent['checkout_ready']??null)!==false||($intent['order_created']??null)!==false||($intent['availability']??null)!=='not_checked')return null;
 if(!in_array($intent['source_adapter']??'', ['', 'mad4b_single_fluent_router_v1','mad4b_dynamic_nonfinancial_projection_v1'],true))return null;
 if(isset($intent['source_form_id'])&&$intent['source_form_id']!==$fid)return null;
 $tour=$intent['tour_id']??null;$rate=$intent['rate_id']??0;
 if(!is_int($tour)||$tour<1||!is_int($rate)||$rate<0||get_post_type($tour)!=='tours-and-activities'||get_post_status($tour)!=='publish')return null;
 if(!in_array($intent['source']??null,['direct','rate'],true)||(($intent['source']==='direct')!==($rate===0)))return null;
 $route=$router::templateIdentity($tour,$rate?:null);
 if(is_wp_error($route)||($route['booking_form_id']??null)!==$fid||($route['inquiry_form_id']??null)===$fid||($route['checkout_authority']??null)!==false)return null;
 return $intent;
}
/** Both native Pro scheduling modes share the same saved-receipt guard. */
function shared_form6_guard_legacy_post_feed_v1(string $hookName,$submissionId,$formData,$form):void {
    if(!shared_product_form6_price_runtime_enabled()||!is_object($form))return;
    $intent=shared_form6_verified_submission_projection_v1($form->id??null,$submissionId);if(!$intent)return;
    global $wp_filter;
    $hook=$wp_filter[$hookName]??null;
    if(!is_object($hook)||!isset($hook->callbacks))return;
    foreach((array)$hook->callbacks as $priority=>$callbacks) {
        foreach($callbacks as $candidate) {
            $fn=$candidate['function']??null;
            if(!is_array($fn)||!($fn[0]??null) instanceof \FluentFormPro\Components\Post\PostFormHandler||
                ($fn[1]??null)!=='onFormSubmissionInserted'||!is_callable([$fn[0],'getFormFeeds'])||!is_callable([$fn[0],'getPostType']))continue;
            // Pro registers a global handler even for ordinary forms without Post Feeds.
            // Do not invoke getPostType() for those: its post_settings row may not exist.
            $feeds=$fn[0]->getFormFeeds($form);
            if(!is_countable($feeds)||count($feeds)===0||$fn[0]->getPostType($form)!=='tour_orders')continue;
            remove_action($hookName,$fn,$priority);
            $restore=null;$restore=static function()use($hookName,$fn,$priority,$candidate,&$restore){
                add_action($hookName,$fn,$priority,(int)($candidate['accepted_args']??3));
                remove_action($hookName,$restore,PHP_INT_MAX);
            };
            add_action($hookName,$restore,PHP_INT_MAX,0);
        }
    }
    // Keep the original early persistence notification, not a duplicate event
    // if Pro elects to execute its Post Feed on the later typed hook.
    if($hookName==='fluentform/before_form_actions_processing')
        do_action('commerce_nonfinancial_source_submission_persisted',(int)$submissionId,$intent);
}
foreach(['fluentform/before_form_actions_processing','fluentform/submission_inserted_post_form'] as $sharedFeedHook){
    add_action($sharedFeedHook,static function($sid,$data,$form)use($sharedFeedHook){
        shared_form6_guard_legacy_post_feed_v1($sharedFeedHook,$sid,$data,$form);
    },0,3);
}
unset($sharedFeedHook);

/**
 * A saved nonfinancial inquiry must not be described as a confirmed booking
 * or send the guest through checkout. Use the existing Fluent confirmation UI.
 */
add_filter('fluentform/submission_confirmation',
    static function($response,$form,$confirmation=null,$submissionId=null,$formData=null){
        if(!shared_product_form6_price_runtime_enabled()||!is_array($response)||
           !is_object($form)||!is_numeric($form->id??null)||
           !is_numeric($submissionId))return $response;
        $request=shared_form6_verified_submission_projection_v1($form->id??null,$submissionId);
        if(!$request||($request['source_adapter']??'')!=='mad4b_dynamic_nonfinancial_projection_v1')return $response;
        $response['message']=__(
            'Request received. We will confirm your final price and availability.',
            'woocommerce');
        unset($response['redirectUrl']);
        return $response;
    },9999,5);
