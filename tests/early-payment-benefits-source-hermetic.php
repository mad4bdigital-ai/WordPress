<?php
namespace Commerce\Composition {
 class RequestAdvancePayments {
 static $blocker=null;
 static function isAdvance($o){return $o instanceof \WC_Order && $o->get_meta('kind')==='advance';}
 static function paymentLinkBlocker($o){return self::$blocker;}
 }
 class FluentBoardsTaskBridge {}
}
namespace {
 define('ABSPATH',__DIR__);
 define('WP_PLUGIN_DIR',dirname(__DIR__).'/wp-content/plugins');
 class WP_Error {function __construct(public string $code){}}
 class WC_Order {
 public array $meta=[];public int $writes=0,$notes=0;
 function get_id(){return 10;}
 function get_meta($k,$single=true){return $this->meta[$k]??'';}
 function get_date_created($c=''){return new \DateTimeImmutable('@'.(time()-100));}
 function get_date_paid($c=''){return new \DateTimeImmutable('@'.time());}
 function get_total(){return 100;}
 function get_total_refunded(){return 0;}
 function get_status(){return 'advance-paid';}
 function needs_payment(){return true;}
 function read_meta_data($force=false){}
 function update_meta_data($k,$v){$this->meta[$k]=$v;}
 function save_meta_data(){$this->writes++;}
 function add_order_note(...$a){$this->notes++;}
 }
 class MAD4B_Tour_Form6_Submission_Mode_V1 {static function inspect($t){return ['mode'=>'advance_checkout'];}}
 class DB {public string $prefix='fixture_';public bool $held=false; function prepare($q,$k){return $q;} function get_var($q){if(str_contains($q,'GET_LOCK')){if($this->held)return '0';$this->held=true;return '1';}$this->held=false;return '1';}}
 function is_wp_error($v){return $v instanceof WP_Error;}
 function add_action(...$a){} function add_filter(...$a){} function do_action(...$a){}
 function sanitize_text_field($v){return strip_tags($v);} function sanitize_textarea_field($v){return strip_tags($v);}
 function get_option($k,$d=false){return $GLOBALS['options'][$k]??$d;}
 function trailingslashit($s){return rtrim($s,'/').'/';}
 function get_post_type($id){return $id===7?'tours-and-activities':'tour-rates';}
 function get_post_meta($id,$k,$s=true){return $GLOBALS['rules'][$id]??[];}
 function apply_filters($k,$v,...$a){return $v;}
 function wp_json_encode($v){return json_encode($v);}
 function current_user_can($c,...$a){return in_array($c,$GLOBALS['caps'],true);}
 function get_current_user_id(){return 5;}
 function wc_get_order($id){return $id===10?$GLOBALS['order']:false;}
 function ck($v,$m){if(!$v)throw new \RuntimeException($m);echo "PASS $m\n";}
 function err($v,$code){return $v instanceof WP_Error&&$v->code===$code;}
 $GLOBALS['options']=['siteurl'=>'https://fixture.invalid'];$GLOBALS['rules']=[];$GLOBALS['caps']=[];$GLOBALS['wpdb']=new DB();
 require dirname(__DIR__).'/wp-content/mu-plugins/003-mad4b-lifecycle-access.php';
 require dirname(__DIR__).'/wp-content/plugins/mad4b-commerce/modules/commerce/mad4b-early-payment-benefits-v1.php';
 $c='MAD4B_Early_Payment_Benefits_V1';$n='Commerce\Composition\RequestAdvancePayments';
 ck(!MAD4B_Lifecycle_Access::can('commerce_manage_request_tasks'),'native lifecycle denies absent capability');
 ck(MAD4B_Lifecycle_Access::roleSchemaStatus()['wordpress_role_grants_modified']===false,'role schema does not grant capabilities');
 ck(!$c::policy()['active'],'company defaults OFF');
 $p=$c::defaults();$p['enabled']='yes';$p['short_en']='Priority';$p['details_en']='Priority service review';
 $GLOBALS['options'][$c::OPTION]=$p;
 ck($c::policy(7,8)['active'],'company policy enabled');
 $GLOBALS['rules'][7]=['mode'=>'off'];$GLOBALS['rules'][8]=['mode'=>'on','window_hours'=>24];
 ck($c::policy(7,8)['active']&&$c::policy(7,8)['window_hours']===24,'rate override inherits company policy');
 $GLOBALS['options'][$c::OPTION]['enabled']='no';ck(!$c::policy(7,8)['active'],'rate cannot bypass company kill switch');
 $GLOBALS['options'][$c::OPTION]=$p;$o=$GLOBALS['order']=new WC_Order();
 $o->meta=['kind'=>'advance','_request_source_id'=>7,'_request_rate_id'=>8];
 $snap=$c::snapshot($o);ck(is_array($snap)&&!$snap['monetary_discount']&&!$snap['booking_confirmed'],'immutable service-only offer');
 $o->meta[$c::ORDER_META]=$snap;
 ck($c::offer($o)!==null,'verified offer works with corrected class lookup');
 $n::$blocker='stale';ck($c::offer($o)===null,'native payment blocker suppresses offer');$n::$blocker=null;
 $bad=$snap;$bad['expires_at']++;$o->meta[$c::ORDER_META]=$bad;ck($c::offer($o)===null,'tampered snapshot rejected');$o->meta[$c::ORDER_META]=$snap;
 ck($c::decidePayment($snap,$snap['issued_at']-1,true)==='payment_unverified','payment predating offer rejected');
 ck($c::decidePayment($snap,$snap['expires_at'],true)==='qualified_for_service','deadline boundary accepted');
 ck($c::decidePayment($snap,$snap['expires_at']+1,true)==='expired','late payment rejected');
 ck($c::refundState(['state'=>'fulfilled'],true)==='reversed_after_refund','full refund reversal');
 $o->meta[$c::STATE_META]=['state'=>'qualified_for_service','offer_fingerprint'=>$snap['fingerprint']];
 $GLOBALS['caps']=['commerce_manage_request_tasks'];
 ck(err($c::fulfill(10,5),'early_benefit_fulfilment_permission_denied'),'order scope required for fulfilment');
 $GLOBALS['caps'][]='edit_post';
 $r=$c::fulfill(10,5);ck($r['status']==='fulfilled'&&$o->writes===1&&$o->notes===1&&!$GLOBALS['wpdb']->held,'service fulfilment saved and verified');
 ck($c::fulfill(10,5)['status']==='already_fulfilled'&&$o->writes===1,'duplicate fulfilment does not write again');
 $o->meta[$c::STATE_META]['offer_fingerprint']='wrong';
 ck(err($c::fulfill(10,5),'early_benefit_claim_source_conflict'),'claim bound to immutable offer');
}
