<?php
namespace BookingExperience;
use WP_Error;
use WP_REST_Request;
use WP_REST_Response;

/** Portable booking experience policy resolver and read-only deposit calculations. */
if (!defined('ABSPATH')) return;

function booking_experience_policy_fields(){
 return [
  'display_mode'=>['inquiry_only','booking_only','dual_tabs','dual_select'],
  'inquiry_form_id'=>'form',
  'booking_form_id'=>'form',
  'payment_plan'=>['request_only','deposit_25','deposit_50','full_100'],
 ];
}
function booking_experience_global_defaults(){
 return ['display_mode'=>'inquiry_only','inquiry_form_id'=>0,'booking_form_id'=>0,'payment_plan'=>'request_only'];
}
/** All overrides are strictly typed. Sparse form IDs preserve inherited defaults. */
function booking_experience_policy_validate($raw,$partial=false,$allow_disabled_form=false){
 if(!is_array($raw))return new WP_Error('booking_policy_not_array');
 $schema=booking_experience_policy_fields();
 if(array_diff(array_keys($raw),array_keys($schema)))return new WP_Error('booking_policy_unknown_field');
 $result=[];
 foreach($raw as $key=>$value){
  if($partial && ($value===''||$value===null||$value==='inherit'))continue;
  if($schema[$key]==='form'){
   if(!is_int($value)&&!is_string($value))return new WP_Error('booking_form_id_invalid');
   $id=filter_var($value,FILTER_VALIDATE_INT,['options'=>['min_range'=>1,'max_range'=>1000000]]);
   if($id===false){
    if((!$partial||$allow_disabled_form) && (string)$value==='0')$id=0;
    else return new WP_Error('booking_form_id_invalid');
   }
   $result[$key]=$id;
  }elseif(!is_string($value)||!in_array($value,$schema[$key],true))return new WP_Error('booking_policy_value_invalid');
  else $result[$key]=$value;
 }
 if(!$partial&&array_diff(array_keys($schema),array_keys($result)))return new WP_Error('booking_policy_incomplete');
 return $result;
}
function booking_experience_form_available($id){
 global $wpdb;
 if(!is_int($id)&&!is_string($id))return false;
 $id=filter_var($id,FILTER_VALIDATE_INT,['options'=>['min_range'=>1,'max_range'=>1000000]]);
 if(!$id||!shortcode_exists('fluentform'))return false;
 $table=$wpdb->prefix.'fluentform_forms';
 // Form is a published existing Fluent Forms definition; empty or invalid IDs do not render.
 return $wpdb->get_var($wpdb->prepare("SELECT status FROM $table WHERE id=%d LIMIT 1",$id))==='published';
}
/** Restrict legacy shortcode strings to the Fluent Forms ID grammar; never execute arbitrary admin text. */
function booking_experience_legacy_form_id($shortcode){
 if(!is_string($shortcode)||$shortcode==='')return null;
 $s=trim($shortcode);
 return preg_match('/^\[fluentform\s+id\s*=\s*["\x27]?([1-9][0-9]{0,6})["\x27]?\s*\/?\]$/iD',$s,$m)?(int)$m[1]:null;
}
function booking_experience_policy_on($post_id){
 $raw=get_post_meta($post_id,'_booking_experience_policy',true);
 if ($raw==='') $raw=get_post_meta($post_id,'_shared_lab_booking_policy',true);
 return $raw===''?[]:booking_experience_policy_validate($raw,true);
}
function booking_experience_tour_context($tour_id,$rate_id=0){
 if(get_post_type($tour_id)!=='tours-and-activities'||get_post_status($tour_id)!=='publish')
  return new WP_Error('booking_tour_not_published');
 if($rate_id && (get_post_type($rate_id)!=='tour-rates'||get_post_status($rate_id)!=='publish'
  ||(int)get_post_meta($rate_id,'related_tour_id',true)!==(int)$tour_id))
  return new WP_Error('booking_tour_rate_not_linked');
 return ['domain'=>'tour','product_id'=>(int)$tour_id,'unit_id'=>0,'rate_id'=>(int)$rate_id];
}
function booking_experience_stay_context($property_id,$unit_id=0,$rate_id=0){
 if(get_post_type($property_id)!=='properties'||get_post_status($property_id)!=='publish')
  return new WP_Error('booking_property_not_published');
 $unit_id=absint($unit_id);$rate_id=absint($rate_id);
 if($rate_id){
  if(get_post_type($rate_id)!=='property-rates'||get_post_status($rate_id)!=='publish')return new WP_Error('booking_stay_rate_not_published');
  $pid=absint(get_post_meta($rate_id,'prop_related_property_id',true));
  $rid=absint(get_post_meta($rate_id,'prop_related_unit_id',true));
  if($pid!==(int)$property_id ||($unit_id&&$unit_id!==$rid))return new WP_Error('booking_stay_rate_context_mismatch');
  $unit_id=$rid;
 }
 if($unit_id){
  if(get_post_type($unit_id)!=='units'||get_post_status($unit_id)!=='publish')return new WP_Error('booking_stay_unit_not_published');
  // A rate needs the real relation, as does a standalone unit context.
  $map=function_exists('abk_entity_map')?abk_entity_map():new WP_Error('stay_entity_map_missing');
  if(is_wp_error($map))return $map;
  global $wpdb;
  $rel=(int)$wpdb->get_var($wpdb->prepare(
   "SELECT COUNT(*) FROM {$wpdb->prefix}{$map['relation_table_suffix']} WHERE rel_id=%d AND parent_object_id=%d AND child_object_id=%d",
   (int)$map['relation_id'],$property_id,$unit_id));
  if($rel!==1)return new WP_Error('booking_stay_relation_missing');
 }
 return ['domain'=>'accommodation','product_id'=>(int)$property_id,'unit_id'=>$unit_id,'rate_id'=>$rate_id];
}
function booking_experience_context($product_id,$unit_id=0,$rate_id=0){
 $type=get_post_type(absint($product_id));
 if($type==='tour-rates' && !$unit_id && !$rate_id) {
  $tour=absint(get_post_meta($product_id,'related_tour_id',true));
  return $tour?booking_experience_tour_context($tour,absint($product_id)):new WP_Error('booking_tour_rate_not_linked');
 }
 if($type==='tours-and-activities')return booking_experience_tour_context(absint($product_id),absint($rate_id));
 if($type==='properties')return booking_experience_stay_context(absint($product_id),absint($unit_id),absint($rate_id));
 if($type==='property-rates' && !$unit_id && !$rate_id) {
  $parent=absint(get_post_meta($product_id,'prop_related_property_id',true));
  $unit=absint(get_post_meta($product_id,'prop_related_unit_id',true));
  return $parent?booking_experience_stay_context($parent,$unit,absint($product_id)):new WP_Error('booking_property_rate_parent_missing');
 }
 if($type==='units' && !$unit_id && !$rate_id) {
  if(get_post_status($product_id)!=='publish')return new WP_Error('booking_unit_not_published');
  $map=function_exists('abk_entity_map')?abk_entity_map():new WP_Error('booking_unit_mapping_missing');
  if(is_wp_error($map))return $map;
  global $wpdb;
  $table=$wpdb->prefix.$map['relation_table_suffix'];
  if(!preg_match('/^[a-zA-Z0-9_]+$/D',$table))return new WP_Error('booking_unit_mapping_table_invalid');
  $parents=$wpdb->get_col($wpdb->prepare("SELECT parent_object_id FROM `$table` WHERE rel_id=%d AND child_object_id=%d LIMIT 2",(int)$map['relation_id'],(int)$product_id));
  if(count($parents)!==1)return new WP_Error('booking_unit_parent_ambiguous');
  return booking_experience_stay_context((int)$parents[0],(int)$product_id);
 }
 // Rate-to-parent provenance for transport rates is not certified yet.
 if($type==='transport-rates')return new WP_Error('booking_transport_rate_parent_unverified');
 if($type==='product'&&!$unit_id&&!$rate_id&&get_post_status($product_id)==='publish')
  return ['domain'=>'woocommerce','product_id'=>(int)$product_id,'unit_id'=>0,'rate_id'=>0];
 if(booking_experience_type_is_managed($type)&&!$unit_id&&!$rate_id&&get_post_status($product_id)==='publish')
  return ['domain'=>$type==='transportations'?'transportation':'custom','product_id'=>(int)$product_id,'unit_id'=>0,'rate_id'=>0];
 return new WP_Error('booking_context_type_unsupported');
}
/**
 * Company is strictly an explicitly linked DMC post. No guessed supplier ownership.
 * A filter lets an enrolled company registry provide that ID later.
 */
function booking_experience_company_id($context){
 $product_id=$context['product_id'];
 $raw=get_post_meta($product_id,'_booking_experience_company_id',true);
 if ($raw==='') $raw=get_post_meta($product_id,'_shared_lab_booking_company_id',true);
 $id=absint(apply_filters('booking_experience_company_id',$raw,$context));
 if(!$id)return 0;
 return get_post_type($id)==='dmcs'&&get_post_status($id)==='publish'?$id:0;
}
function booking_experience_policy_resolve($product_id,$unit_id=0,$rate_id=0){
 $c=booking_experience_context($product_id,$unit_id,$rate_id);
 if(is_wp_error($c))return $c;
 $global=get_option('booking_experience_global_policy',null);
 if($global===null)$global=get_option('_shared_lab_booking_global_policy',[]);
 $global=$global?booking_experience_policy_validate($global,true,true):[];
 if(is_wp_error($global))return $global;
 $result=booking_experience_global_defaults();$trace=array_fill_keys(array_keys($result),'global_default');
 $apply=function($raw,$label)use(&$result,&$trace){
  if(is_wp_error($raw))return $raw;
  foreach($raw as $k=>$v){$result[$k]=$v;$trace[$k]=$label;}
  return true;
 };
 $a=$apply($global,'global_policy');if(is_wp_error($a))return $a;
 $company=booking_experience_company_id($c);
 if($company){$a=$apply(booking_experience_policy_on($company),'company:'.$company);if(is_wp_error($a))return $a;}
 $parent=$c['product_id'];
 // Preserve existing per-product shortcode as fallback; explicit modern override wins.
 $legacy_key=$c['domain']==='tour'?'tours_inquery_form_shortcode':($c['domain']==='accommodation'?'prop_inquery_form_shortcode':($c['domain']==='transportation'?'trans_inquery_form_shortcode':null));
 $legacy_key=apply_filters('booking_experience_legacy_form_meta_key',$legacy_key,$c);
 $legacy=$legacy_key?get_post_meta($parent,$legacy_key,true):'';
 $legacy_id=booking_experience_legacy_form_id($legacy);
 if($legacy_id){$result['inquiry_form_id']=$legacy_id;$trace['inquiry_form_id']='legacy_meta:'.$parent;}
 elseif($legacy!=='' && $legacy!==null)return new WP_Error('booking_legacy_form_shortcode_unsupported');
 $a=$apply(booking_experience_policy_on($parent),'product:'.$parent);if(is_wp_error($a))return $a;
 if($c['unit_id']){
  $a=$apply(booking_experience_policy_on($c['unit_id']),'unit:'.$c['unit_id']);if(is_wp_error($a))return $a;
 }
 if($c['rate_id']){
  $a=$apply(booking_experience_policy_on($c['rate_id']),'rate:'.$c['rate_id']);if(is_wp_error($a))return $a;
 }
 $valid=booking_experience_policy_validate($result);
 if(is_wp_error($valid))return $valid;
 $form_availability=[
  'inquiry'=>booking_experience_form_available($valid['inquiry_form_id']),
  'booking'=>booking_experience_form_available($valid['booking_form_id'])
 ];
 return ['schema'=>1,'context'=>$c,'company_id'=>$company,'effective'=>$valid,
  'sources'=>$trace,'forms'=>$form_availability,
  'checkout_ready'=>false,'payment_collection_enabled'=>false,'status'=>'form_presentation_and_deposit_preview_only'];
}
/**
 * Deterministic minor-unit calculation on the FINAL authoritative customer quote.
 * Does not charge, reserve, create a booking, or infer a tax/payment gateway policy.
 */
function booking_experience_deposit_preview($quote,$policy){
 if(!is_array($quote)||!is_array($policy))return new WP_Error('booking_deposit_bad_input');
 $valid=booking_experience_policy_validate($policy);
 if(is_wp_error($valid))return $valid;
 $value=$quote['total']??null;$currency=$quote['currency']??null;
 if(!is_numeric($value)||!is_finite((float)$value)||(float)$value<0||(float)$value>1000000000
  ||!is_string($currency)||!preg_match('/^[A-Z]{3}$/D',$currency))return new WP_Error('booking_deposit_money_invalid');
 if(!empty($quote['mixed_currency']))return new WP_Error('booking_deposit_mixed_currency');
 if(array_key_exists('checkout_ready',$quote)&&$quote['checkout_ready']!==false)return new WP_Error('booking_deposit_preview_boundary_invalid');
 $status=$quote['status']??null;
 if(!is_string($status)||!in_array($status,[
  'lab_preview_only_no_cart_or_payment','traceable_preview_only_no_cart_or_checkout_authority',
  'shadow_preview_only','preview_only_no_cart_mutation','lab_preview_only'
 ],true))return new WP_Error('booking_deposit_quote_not_certified_source');
 $scale=in_array($currency,['JPY','KRW'],true)?0:(in_array($currency,['KWD','BHD','OMR','TND'],true)?3:2);
 $factor=10**$scale;
 $minor=(int)round((float)$value*$factor,0,PHP_ROUND_HALF_UP);
 $percent=match($valid['payment_plan']){'request_only'=>0,'deposit_25'=>25,'deposit_50'=>50,'full_100'=>100};
 $due=$percent?(int)round($minor*$percent/100,0,PHP_ROUND_HALF_UP):0;
 return [
  'schema'=>1,'currency'=>$currency,'scale'=>$scale,
  'total'=>$minor/$factor,'payment_plan'=>$valid['payment_plan'],
  'preview_initial_amount'=>$percent?$due/$factor:null,
  'preview_balance_amount'=>$percent?($minor-$due)/$factor:null,
  'percentage'=>$percent?:null,
  'payment_due_now'=>false,'payment_collection_enabled'=>false,'checkout_ready'=>false,
  'status'=>$percent?'illustrative_deposit_only_not_payable':'request_only_no_deposit'];
}


function booking_experience_migrate_settings() {
 $old=get_option('_shared_lab_booking_global_policy',false);
 if(get_option('booking_experience_global_policy',false)===false && is_array($old)) {
  $checked=booking_experience_policy_validate($old,false);
  if(!is_wp_error($checked)) add_option('booking_experience_global_policy',$checked,'',false);
 }
}
