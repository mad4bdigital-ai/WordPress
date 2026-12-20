<?php
/**
 * Plugin Name: MAD4B Fluent to Woo Age Context Bridge
 * Description: Attach verified traveller age-collection context to new WooCommerce request advances; never calculates fares, changes payment eligibility, or confirms bookings.
 * Version: 1.0.0
 */
defined('ABSPATH') || exit;
if (!class_exists('MAD4B_Fluent_Woo_Age_Context_V1',false)) {
final class MAD4B_Fluent_Woo_Age_Context_V1 {
 const KEY='_request_traveller_ages_v1';
 private static function number($v):?int {
  return is_scalar($v)&&!is_bool($v)&&preg_match('/^(?:0|[1-9][0-9]{0,2})$/D',(string)$v)?(int)$v:null;
 }
 /** Read-only, fails open to review status rather than ever affecting commerce. */
 public static function snapshot(int $formId,array $data):?array {
  if(!class_exists('MAD4B_Age_Fluent_Forms'))return null;
  $cfg=MAD4B_Age_Fluent_Forms::config($formId);
  if(!is_array($cfg)||($cfg['context_mode']??'')==='disabled')return null;
  $children=self::number($data[$cfg['children']]??null);
  $infants=self::number($data[$cfg['infants']]??null);
  if($children===null||$infants===null||$children+$infants>50)
   return ['contract'=>'mad4b.request-ages.v1','status'=>'review_required','reason'=>'occupancy_missing_or_invalid','pricing_authorized'=>false];
  $base=['contract'=>'mad4b.request-ages.v1','children'=>$children,'infants'=>$infants,'pricing_authorized'=>false,'booking_confirmed'=>false];
  if($children+$infants===0)return $base+['status'=>'no_minors'];
  $receipt=$data['mad4b_age_context']??null;
  if(!is_array($receipt)||($receipt['version']??'')!==MAD4B_Age_Fluent_Forms::VERSION||
    ($receipt['source']??'')!=='fluent_forms_age_inputs'||
    ($receipt['classification_status']??'')!=='tour_policy_verified'||
    ($receipt['context_mode']??'')!=='tour'||
    ($receipt['pricing_authorized']??null)!==false||
    ($receipt['children']??null)!==$children||($receipt['infants']??null)!==$infants||
    ($receipt['stay_children']??null)!==$children+$infants||
    !in_array($receipt['age_reference']??null,['service_start','checkin'],true))
    return $base+['status'=>'review_required','reason'=>'age_receipt_missing_or_inconsistent'];
  $ages=$receipt['child_ages']??null;$infantAges=$receipt['infant_ages']??null;
  if(!is_array($ages)||!array_is_list($ages)||count($ages)!==$children+$infants||
    !is_array($infantAges)||!array_is_list($infantAges)||count($infantAges)!==$infants||
    array_slice($ages,$children)!==$infantAges)
    return $base+['status'=>'review_required','reason'=>'age_list_count_mismatch'];
  foreach($ages as $age)if(!is_numeric($age)||is_bool($age)||!is_finite((float)$age)||
    (float)$age<0||(float)$age>120)
    return $base+['status'=>'review_required','reason'=>'age_list_invalid'];
  $ages=array_map('floatval',$ages);
  return $base+['status'=>'policy_verified_collection','child_ages'=>$ages,
   'infant_ages'=>array_map('floatval',$infantAges),
   'age_reference'=>$receipt['age_reference'],'rate_pricing_authorized'=>false];
 }
 public static function created($orderId,$formId,$submissionId):void {
  $orderId=absint($orderId);$formId=absint($formId);$submissionId=absint($submissionId);
  if(!$orderId||!$formId||!$submissionId||!class_exists('Commerce\\Composition\\RequestAdvancePayments'))return;
  try {
   $order=wc_get_order($orderId);
   if(!$order||!\Commerce\Composition\RequestAdvancePayments::isAdvance($order)||
      (int)$order->get_meta('_request_form_id')!==$formId||
      (int)$order->get_meta('_request_submission_id')!==$submissionId||
      $order->meta_exists(self::KEY))return;
   global $wpdb;
   $table=$wpdb->prefix.'fluentform_submissions';
   $raw=$wpdb->get_var($wpdb->prepare("SELECT response FROM `$table` WHERE id=%d AND form_id=%d AND status NOT IN ('spam','trashed','deleted')",$submissionId,$formId));
   if(!is_string($raw)||strlen($raw)>300000)return;
   $values=json_decode($raw,true);if(!is_array($values))return;
   $snapshot=self::snapshot($formId,$values);if($snapshot===null)return;
   $order->update_meta_data(self::KEY,$snapshot);
   // Metadata only. Totals, status, availability, and gateway/payment policies are untouched.
   $order->save();
  }catch(\Throwable $e){
   if(function_exists('wc_get_logger'))wc_get_logger()->warning('Age context bridge could not annotate a new request advance',['source'=>'mad4b-age-order-context']);
  }
 }
 public static function boot():void {
  // Before async lifecycle handlers consume the newly created Woo order.
  add_action('commerce_composition_request_advance_created',[__CLASS__,'created'],12,3);
 }
}
MAD4B_Fluent_Woo_Age_Context_V1::boot();
}
