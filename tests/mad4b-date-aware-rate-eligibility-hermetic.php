<?php
/** Exercise the real deployed audience and eligibility owners, not mocked intersections. */
define('ABSPATH','/');
define('MAD4B_COMMERCE_RUNTIME_ENABLED',true);
function absint($v){return abs((int)$v);}
function current_time($format,$gmt=false){return $format==='timestamp'?strtotime('2026-12-14 12:00:00 UTC'):'2026-12-14';}
function get_post_type($id){return $id===19?'tours-and-activities':(isset($GLOBALS['rates'][$id])?'tour-rates':'post');}
function get_post_status($id){return 'publish';}
function get_post($id){return isset($GLOBALS['rates'][$id])?(object)['post_type'=>'tour-rates','post_status'=>'publish']:null;}
function get_post_meta($id,$key,$single=true){return $GLOBALS['rates'][$id][$key]??'';}
function get_woocommerce_currency(){return 'USD';}
function get_woocommerce_currencies(){return ['USD'=>'Dollar','EUR'=>'Euro'];}
function pricing_currency_convert($amount,$source,$target){return $source===$target?(float)$amount:null;}
function wp_kses_post($s){return $s;}
function wc_price($amount,$args){return (string)$amount;}
function add_filter(...$args){}
function apply_filters($hook,$value,...$args){return $hook==='wpml_current_language'?'en':$value;}
function get_posts($args){
 if($args['post_type']!=='tour-rates'||$args['post_status']!=='publish'||$args['fields']!=='ids'||$args['meta_query'][0]['key']!=='related_tour_id'||$args['meta_query'][1]['key']!=='avilabile_status')throw new RuntimeException('native parent/status query drift');
 return array_keys(array_filter($GLOBALS['rates'],fn($r)=>$r['related_tour_id']===$args['meta_query'][0]['value']&&$r['avilabile_status']==='1'));
}
function shared_product_rate_locale_decision($id){return ['allowed'=>$id!==101,'reason'=>'language_mismatch'];}
function shared_product_booking_v2_rate_covers_date($id,$date){
 $GLOBALS['dates_seen'][]=$date;
 $start=(int)get_post_meta($id,'tour_rate_start_date',true);$end=(int)get_post_meta($id,'tour_rate_end_date',true);
 return $start>0&&$end>=$start&&gmdate('Y-m-d',$start)<=$date&&gmdate('Y-m-d',$end)>=$date;
}
class MAD4B_Package_Rate_Component_Contract_V1{
 static function ratePropertyScope($id){return ['status'=>$id===102?'destination_mismatch':'valid'];}
}
function shared_product_cruise_rate_program_valid_v1($tour,$id){return $tour===19&&$id!==103;}
$base=['related_tour_id'=>'19','avilabile_status'=>'1','stop_sale'=>'','tour_rate_start_date'=>strtotime('2026-10-01 UTC'),'tour_rate_end_date'=>strtotime('2027-04-30 UTC'),'base_currency'=>'USD','double_price'=>'2310'];
$future=array_replace($base,['tour_rate_start_date'=>strtotime('2027-06-01 UTC'),'tour_rate_end_date'=>strtotime('2027-09-30 UTC'),'double_price'=>'2500']);
$GLOBALS['rates']=[99=>$base,100=>$future,101=>$future,102=>$future,103=>$future,104=>array_replace($future,['stop_sale'=>'1']),105=>array_replace($future,['base_currency'=>'EUR']),106=>array_replace($future,['related_tour_id'=>'20']),107=>array_replace($future,['avilabile_status'=>'0'])];
$root=dirname(__DIR__).'/wp-content/plugins/mad4b-commerce/legacy-mu-tree/shared-product-core';
require $root.'/pricing/audience-resolver.php';
require $root.'/adapters/tour-rate-eligible-query.php';
$n=0;
function check($ok,$label){global $n;if(!$ok)throw new RuntimeException($label);$n++;echo "PASS $label\n";}
check(shared_product_eligible_tour_rate_ids(19)===[99],'existing current-date caller remains compatible');
check(shared_product_eligible_tour_rate_ids_for_day(19,'2026-12-14')===[99],'explicit current date matches native default');
check(shared_product_eligible_tour_rate_ids_for_day(19,'2027-06-01')===[100],'future preserves locale destination cruise sale FX parent and status gates');
check(shared_product_eligible_tour_rate_ids_for_day(19,'2027-04-30')===[99],'inclusive end day');
check(shared_product_eligible_tour_rate_ids_for_day(19,'2027-05-01')===[],'gap between effective periods');
check(shared_product_eligible_tour_rate_ids_for_day(19,'2027-02-30')===[],'invalid calendar date fails closed');
check(shared_product_eligible_tour_rate_ids_for_day(20,'2027-06-01')===[],'invalid parent fails closed');
check(shared_product_eligible_tour_rate_ids(19)===[99],'future lookup cannot contaminate current cache');
check(pricing_audience_quote_for_day(100,'general','double','2027-06-01')['final']===2500.0,'explicit quote uses original price owner');
check(pricing_audience_quote_for_day(100,'general','double','2027-05-31')['reason']==='outside_effective_period','quote rejects before period');
check(pricing_audience_quote_for_day(100,'general','double','2027-02-30')['reason']==='date_invalid','quote rejects impossible dates');
check(in_array('2027-06-01',$GLOBALS['dates_seen'],true),'date reaches native booking coverage provider');
$GLOBALS['rates'][100]['stop_sale']='1';
$GLOBALS['mad4b_pricing_request_revision_v1']=1;
check(shared_product_eligible_tour_rate_ids_for_day(19,'2027-06-01')===[],'revision invalidates date eligibility after stop sale');
echo "DATE_AWARE_NATIVE_ELIGIBILITY_PASS $n\n";
