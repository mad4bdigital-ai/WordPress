<?php
namespace BookingExperience;
if(!defined('ABSPATH'))return;
/** The amount and all receipts must reconcile without rewriting source evidence. */
function unified_pricing_ledger($source,$market,$strategy,$addons,$currency){
 foreach([$source,$market,$strategy,$addons] as $amount)
  if(!is_numeric($amount)||!is_finite((float)$amount))return new \WP_Error('unified_ledger_non_numeric');
 if((float)$source<=0||(float)$market<=0||(float)$strategy<=0||(float)$addons<0||
    !is_string($currency)||!preg_match('/^[A-Z]{3}$/D',$currency))return new \WP_Error('unified_ledger_invalid');
 $lines=[['kind'=>'source_base','amount'=>round((float)$source,2)],
  ['kind'=>'approved_market_delta','amount'=>round((float)$market-(float)$source,2)],
  ['kind'=>'optional_preset_delta','amount'=>round((float)$strategy-(float)$market,2)],
  ['kind'=>'existing_addons','amount'=>round((float)$addons,2)]];
 $total=round((float)$strategy+(float)$addons,2);
 $sum=round(array_sum(array_column($lines,'amount')),2);
 if(abs($total-$sum)>0.009||$total<=0)return new \WP_Error('unified_ledger_not_balanced');
 return ['currency'=>$currency,'lines'=>$lines,'sum_verified'=>true,'total'=>$total,
  'checkout_ready'=>false,'status'=>'traceable_preview_only'];
}
/** Native Accommodation Booking Core: price_only never touches stock ledgers. */
function unified_accommodation_preview($input,$context='standalone'){
 if(!in_array($context,['standalone','tour_component'],true))return new \WP_Error('stay_context_invalid');
 if(function_exists('service_channel_allowed')&&!service_channel_allowed('properties',$context))
  return new \WP_Error('stay_service_channel_disabled');
 if(!is_array($input)||array_diff(array_keys($input),[
  'rate_id','checkin','checkout','rooms','adults','children','child_ages','room_occupancy','addons']))
  return new \WP_Error('stay_unknown_or_untrusted_input');
 if(!function_exists('abk_accommodation_shadow_quote'))return new \WP_Error('stay_engine_unavailable');
 $q=\abk_accommodation_shadow_quote($input+['availability_mode'=>'price_only']);
 if(is_wp_error($q))return $q;
 if(!is_array($q)||($q['source']??'')!=='property-rates'||
    ($q['status']??'')!=='shadow_preview_only'||($q['checkout_ready']??null)!==false)
  return new \WP_Error('stay_price_provider_unverified');
 $property=(int)($q['property_id']??0);$rate=(int)($q['rate_id']??0);
 $currency=$q['currency']??'';$base=$q['base_total']??$q['total']??null;
 $addons=$q['add_on_receipt']['addon_total']??0;
 if(!$property||!$rate||get_post_type($property)!=='properties'||get_post_type($rate)!=='property-rates'||
  !is_numeric($base)||!is_numeric($addons)||!is_finite((float)$base)||
  !is_finite((float)$addons)||(float)$base<=0||(float)$addons<0||
  !is_string($currency)||!preg_match('/^[A-Z]{3}$/D',$currency))
   return new \WP_Error('stay_price_components_invalid');
 if(abs(round((float)$base+(float)$addons,2)-(float)$q['total'])>0.009)
  return new \WP_Error('stay_price_components_unbalanced');
 $context=['domain'=>'accommodation','property_id'=>$property,'rate_id'=>$rate,
  'unit_id'=>(int)$q['unit_id'],'price_basis'=>$q['price_basis']??'',
  'nights'=>(int)$q['nights'],'rooms'=>(int)$q['rooms']];
 // An explicit QA market may be passed only by a WP-CLI test process on
 // this exact Staging site. All web/production requests use native context.
 $qa_market=null;
 if(defined('WP_CLI')&&WP_CLI&&wp_get_environment_type()==='staging'&&
    home_url()==='https://tours.dev.mad4b.com')
   $qa_market=apply_filters('abk/qa/market_context',null,$property,$rate);
 if($qa_market!==null&&!is_array($qa_market))
   return new \WP_Error('stay_qa_market_context_invalid');
 $market=function_exists('shared_product_market_price_apply')
  ?\shared_product_market_price_apply($property,$rate,$base,$currency,$qa_market,
   (int)($q['adults']??0)+(int)($q['children']??0),[
    'unit_rate_amount'=>$q['base_amount']??null,
    'price_unit'=>$q['price_basis']??null,
    'units'=>$q['rooms']??null,'nights'=>$q['nights']??null,
    'checkin'=>$input['checkin']??null,'checkout'=>$input['checkout']??null,
   ])
  :['amount'=>(float)$base,'applied'=>false,'status'=>'unavailable'];
 if(is_wp_error($market))return $market;
 if(!empty($market['receipt']))$context['legacy_receipts']=['market_pricing'=>$market['receipt']];
 $preset=pricing_preset_apply($property,$rate,$market['amount'],$currency,$context);
 if(is_wp_error($preset))return $preset;
 $ledger=unified_pricing_ledger($base,$market['amount'],$preset['amount'],$addons,$currency);
 if(is_wp_error($ledger))return $ledger;
 $shadow=$q;$shadow['base_total']=(float)$preset['amount'];$shadow['total']=$ledger['total'];
 $shadow['provider_source_rule_receipts']=$q['rule_receipts']??null;
 $shadow['rule_receipts']['amount']=['status'=>'unified_adjusted_preview','currency'=>$currency,'total'=>$ledger['total']];
 $shadow['strategy_presets']=$preset['receipts'];$shadow['market_pricing']=$market['receipt']??null;
 $shadow['unified_financial_ledger']=$ledger;
 $result=['domain'=>'accommodation','provider'=>'accommodation-booking-core',
  'property_id'=>$property,'unit_id'=>(int)$q['unit_id'],'rate_id'=>$rate,
  'original_total'=>(float)$q['total'],'preview_total'=>$ledger['total'],'currency'=>$currency,
  'preset_receipts'=>$preset['receipts'],'market_receipt'=>$market['receipt']??null,
  'provider_source_quote'=>$q,'provider_quote'=>$shadow,'financial_ledger'=>$ledger,
  'availability_status'=>$q['inventory_status']??'not_checked_price_only',
  'inventory_required_for_price'=>false,'status'=>'shadow_preview_only','checkout_ready'=>false];
 $age=apply_filters('booking_experience/accommodation/age_pricing_preview',
   $result,$input,$q,$market);
 if(!is_array($age)||($age['checkout_ready']??null)!==false||
    ($age['provider']??null)!=='accommodation-booking-core'||
    ($age['financial_ledger']??null)!==$result['financial_ledger'])
  return new \WP_Error('stay_age_quote_annotation_contract_failed');
 return $age;
}
/** Immutable transport approval evidence tied to exact price, currency and unit. */
function transport_price_approval_snapshot($id){
 $id=absint($id);
 if(get_post_type($id)!=='transportations'||get_post_status($id)!=='publish')
  return new \WP_Error('transport_not_published');
 if(!function_exists('shared_product_resolve_price_unit'))
  return new \WP_Error('transport_unit_provider_unavailable');
 $unit=\shared_product_resolve_price_unit($id);
 if(is_wp_error($unit))return $unit;
 $price=get_post_meta($id,'trans_start_price',true);
 $currency=strtoupper((string)get_post_meta($id,'trans_base_currency',true));
 if(!is_numeric($price)||!is_finite((float)$price)||(float)$price<=0||
  !preg_match('/^[A-Z]{3}$/D',$currency))return new \WP_Error('transport_authoritative_unit_price_invalid');
 $data=['schema'=>2,'product_id'=>$id,'unit'=>$unit['unit'],
  'glossary_id'=>(int)$unit['glossary_id'],'price'=>number_format((float)$price,4,'.',''),
  'currency'=>$currency];
 return ['data'=>$data,'sha256'=>hash('sha256',wp_json_encode($data))];
}
function transport_price_approval_verified($id){
 if(get_post_meta($id,'_booking_experience_verified_unit_price',true)!=='approved')return false;
 $record=get_post_meta($id,'_booking_experience_verified_unit_price_v2',true);
 if(!is_array($record)||($record['schema']??null)!==2||!is_string($record['sha256']??null))return false;
 $source=transport_price_approval_snapshot($id);
 return !is_wp_error($source)&&hash_equals($record['sha256'],$source['sha256']);
}
function transport_price_approval_save($id){
 if(!current_user_can('manage_woocommerce'))return new \WP_Error('transport_approval_forbidden');
 $source=transport_price_approval_snapshot($id);if(is_wp_error($source))return $source;
 $old=get_post_meta($id,'_booking_experience_verified_unit_price_v2',true);
 $revision=is_array($old)?max(0,(int)($old['revision']??0))+1:1;
 $record=['schema'=>2,'sha256'=>$source['sha256'],'revision'=>$revision,
  'approved_by'=>get_current_user_id(),'approved_at'=>current_time('mysql',true)];
 update_post_meta($id,'_booking_experience_verified_unit_price_v2',$record);
 update_post_meta($id,'_booking_experience_verified_unit_price','approved');
 return $record;
}
/** No inventory check and no implicit use of a marketing from-price. */
function unified_transport_preview($id,$quantities=[],$rate_id=0,$travel_date=null,$context='standalone',$addons=[],$passengers=null){
 if(!in_array($context,['standalone','tour_component'],true))return new \WP_Error('transport_context_invalid');
 if(function_exists('service_channel_allowed')&&!service_channel_allowed('transportations',$context))
  return new \WP_Error('transport_service_channel_disabled');
 $id=absint($id);
 if(get_post_type($id)!=='transportations'||get_post_status($id)!=='publish')
  return new \WP_Error('transport_not_published');
 if(!is_array($addons)||!array_is_list($addons)||count($addons)>30)return new \WP_Error('transport_extras_payload_invalid');
 if(!is_array($quantities)||array_diff(array_keys($quantities),[
  'persons','rooms','cabins','vehicles','days','trips','tables']))
  return new \WP_Error('transport_quantities_invalid');
 if(function_exists(__NAMESPACE__ . '\\transport_rate_candidates') && transport_rate_candidates($id))
  return transport_rate_preview($id,$quantities,$travel_date,$rate_id,$context,$addons,$passengers);
 return new \WP_Error('transport_rate_cpt_not_configured','A verified CPT Rate is required');
}
