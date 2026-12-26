<?php
namespace Commerce\Composition {
 class RequestAdvancePayments {
 static $ctx=[]; static $native=0;
 static function isAdvance($o){return $o instanceof \WC_Order&&$o->get_meta('kind')==='advance';}
 static function submissionContext($f,$s){return self::$ctx;}
 static function terms(){self::$native++;}
 }
 class SingleFluentPaymentRouter {static function config(){return ['form_id'=>6,'date_field'=>'datetime'];}}
}
namespace {
 define('ABSPATH',__DIR__);
 class WP_Error {}
 class WC_Order {
 function __construct(public int $id=10,public array $meta=[]){}
 function get_id(){return $this->id;}
 function get_meta($k){return $this->meta[$k]??'';}
 function get_order_key(){return 'fixture-key';}
 function get_currency(){return 'USD';}
 }
 function is_wp_error($x){return $x instanceof WP_Error;}
 function is_wc_endpoint_url($s){return $GLOBALS['endpoint'];}
 function absint($v){return abs((int)$v);}
 function wc_get_order($id){return $id===10?$GLOBALS['o']:false;}
 function get_query_var($k){return 10;}
 function wp_unslash($x){return $x;}
 function wp_timezone(){return new \DateTimeZone('UTC');}
 function __($s,$d=''){return $s;}
 function wc_price($v,$a){return '$'.$v;}
 function add_action(...$a){$GLOBALS['added'][]=$a;}
 function add_filter(...$a){$GLOBALS['added'][]=$a;}
 function has_action(...$a){return $GLOBALS['mounted'];}
 function remove_action(...$a){$GLOBALS['removed'][]=$a;}
 function ck($v,$s){if(!$v)throw new \RuntimeException($s);echo "PASS $s\n";}
 require dirname(__DIR__).'/wp-content/plugins/mad4b-commerce/modules/commerce/mad4b-advance-checkout-ux.php';
 $c='MAD4B_Advance_Checkout_UI';$n='Commerce\Composition\RequestAdvancePayments';
 $GLOBALS['endpoint']=true;$GLOBALS['mounted']=false;$GLOBALS['removed']=[];$GLOBALS['added']=[];
 $o=$GLOBALS['o']=new WC_Order(10,['kind'=>'advance','_request_payment_schedule'=>'full_due_now','_request_form_id'=>6,'_request_submission_id'=>20,'_request_source_id'=>7,'_request_rate_id'=>8,'_mad4b_single_fluent_reference_v1'=>['adapter'=>'server_rate_v1','form_id'=>6,'source'=>7,'rate'=>8,'date'=>'2027-03-05']]);
 $c::boot();ck(!$GLOBALS['removed']&&!$GLOBALS['added'],'missing native consent hook never replaced');
 $GLOBALS['mounted']=10;$c::boot();ck(count($GLOBALS['removed'])===1&&count($GLOBALS['added'])===7,'only mounted native consent hook replaced');
 $_GET=['key'=>'wrong'];ck($c::nativeTermsVisibility(true)===true&&$c::paymentButtonText('Native')==='Native','invalid key cannot activate custom checkout');
 $c::terms();ck($n::$native===1,'native terms fallback preserved');
 $_GET=['key'=>'fixture-key'];ck($c::nativeTermsVisibility(true)===false&&$c::paymentButtonText('Native')==='Pay Full Est. Amount','valid full-due request activates UI');
 $rows=['order_total'=>['label'=>'Old'],'request_balance'=>['value'=>'$10']];
 ck($c::fullOrderTotals($rows,new WC_Order(11,['kind'=>'advance','_request_payment_schedule'=>'full_due_now']))===$rows,'unrelated order totals untouched');
 ck($c::fullOrderTotals($rows,$o)['request_balance']['value']==='$0','full-due display uses saved order schedule');
 $n::$ctx=['source_id'=>7,'rate_id'=>8,'data'=>['datetime'=>'2027-03-05'],'intent'=>['travel_date'=>'2027-03-05','tour_id'=>7,'rate_id'=>8]];
 ck($c::arrivalDateForOrder($o)?->format('Y-m-d')==='2027-03-05','original verified arrival accepted');
 $n::$ctx['rate_id']=9;ck($c::arrivalDateForOrder($o)===null,'mismatched order rate rejected');
 $n::$ctx['rate_id']=8;$n::$ctx['intent']=null;ck($c::arrivalDateForOrder($o)===null,'missing verified intent rejected');
 $n::$ctx['data']['datetime']='2027-02-31';ck($c::arrivalDateForOrder($o)===null,'invalid date rejected');
 $GLOBALS['endpoint']=false;ck($c::nativeTermsVisibility(true)===true&&$c::paymentButtonText('Native')==='Native','unrelated checkout unaffected');
}
