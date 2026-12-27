<?php
namespace Automattic\WooCommerce\Utilities {
 class OrderUtil { public static $hpos=false;static function custom_orders_table_usage_is_enabled(){return self::$hpos;} }
}
namespace {
define('ABSPATH',__DIR__);
class WP_Error {function __construct(public string $code, public string $message=''){} function get_error_code(){return $this->code;}}
class WC_Order {
 public array $meta=[];public int $notes=0,$writes=0;public $duringSave=null; public bool $fail=false;
 function __construct(public int $id=10,public string $currency='USD',public string $status='processing',public float $total=100,public bool $paid=true,public string $via='mad4b_trip_balance_v1'){}
 function get_id(){return $this->id;} function get_type(){return 'shop_order';}
 function get_meta($k,$s=true){return $this->meta[$k]??'';}
 function get_currency(){return $this->currency;} function get_status(){return $this->status;}
 function get_total(){return $this->total;} function get_total_refunded(){return 0;}
 function get_date_paid(){return $this->paid?'paid':null;}
 function has_status($s){return in_array($this->status,(array)$s,true);}
 function get_created_via(){return $this->via;}
 function needs_payment(){return !$this->paid;}
 function get_checkout_payment_url(){return 'fixture-pay-link';}
 function read_meta_data($force=false){}
 function update_meta_data($k,$v){$this->meta[$k]=$v;}
 function save_meta_data(){$this->writes++;if($this->duringSave)($this->duringSave)();if($this->fail)unset($this->meta['_mad4b_trip_final_base_gross_v1']);}
 function add_order_note(...$a){$this->notes++;}
 function save(){throw new \RuntimeException('full order save should not be called');}
}
class DB {
 public string $prefix='fixture_';public bool $held=false;
 function prepare($q,$key){return [$q,$key];}
 function get_var($q){if(str_contains($q[0],'GET_LOCK')){if($this->held)return '0';$this->held=true;return '1';}$this->held=false;return '1';}
}
class Denial extends \RuntimeException {}
function add_action(...$a){} function is_wp_error($v){return $v instanceof WP_Error;}
function is_user_logged_in(){return true;}
function current_user_can($c,...$args){return $c==='edit_post'?in_array($args[0]??0,$GLOBALS['allowed'],true):in_array($c,['manage_woocommerce','commerce_manage_pricing'],true);}
function wc_get_order($id){return $GLOBALS['orders'][$id]??false;}
function wc_get_orders($args){$GLOBALS['query']=$args;return $GLOBALS['children'];}
function wc_get_is_paid_statuses(){return ['processing','completed'];}
function wc_tax_enabled(){return false;}
function absint($x){return abs((int)$x);} function sanitize_text_field($x){return trim($x);} function wp_unslash($x){return $x;}
function check_admin_referer($x){$GLOBALS['nonce']=$x;}
function wp_die($m,...$args){throw new Denial($m);}
function admin_url($x){return $x;} function add_query_arg($a,$b){return $b;}
function wp_safe_redirect($x){throw new Denial('redirected');}
function ck($ok,$m){if(!$ok)throw new \RuntimeException($m);echo "PASS $m\n";}
function err($r,$code){return $r instanceof WP_Error&&$r->code===$code;}
function denied($cb,$message){try{$cb();}catch(Denial $e){return $e->getMessage()===$message;}return false;}
require dirname(__DIR__).'/wp-content/plugins/mad4b-commerce/modules/commerce/278-mad4b-trip-order-amendments-v1.php';
require dirname(__DIR__).'/wp-content/plugins/mad4b-commerce/modules/commerce/279-mad4b-trip-order-ui-v1.php';
$c='MAD4B_Trip_Order_Amendments_V1';
$p=new WC_Order(10);$p->meta=['_request_advance_money'=>['reference_amount'=>200,'mode'=>'percent'],'_mad4b_trip_final_agreed_v1'=>'yes'];
$x=new WC_Order(11,'USD','pending',100,false);$x->meta=['_mad4b_trip_parent_order_id'=>'10','_mad4b_trip_revision_v1'=>0,'_mad4b_trip_statement_gross_v1'=>'200','_mad4b_trip_advance_credited_v1'=>'100'];
$GLOBALS['orders']=[10=>$p,11=>$x];$GLOBALS['children']=[];$GLOBALS['allowed']=[10,11];$GLOBALS['wpdb']=new DB();
$db=$GLOBALS['wpdb'];
$s=$c::statement($p);ck($s['due']===100.0&&$s['collected']===100.0,'original paid advance is credited exactly once');
ck(isset($GLOBALS['query']['meta_key']),'legacy native order query');
\Automattic\WooCommerce\Utilities\OrderUtil::$hpos=true;
$c::statement($p);ck(isset($GLOBALS['query']['meta_query'])&&!isset($GLOBALS['query']['meta_key']),'HPOS native metadata query');
$GLOBALS['children']=[$x];ck($c::balancePayable($x)===true,'exact pending balance is payable');
$GLOBALS['allowed']=[10];ck(!$c::canAccessStatement($c::statement($p)),'linked order scope required for financial admin statement');
$GLOBALS['allowed']=[10,11];$x->currency='EUR';
ck(err($c::statement($p),'trip_balance_child_identity_or_currency_conflict'),'cross-currency child refused');
$x->currency='USD';$x->via='manual';
ck(err($c::statement($p),'trip_balance_child_identity_or_currency_conflict'),'unrelated child refused');
$x->via='mad4b_trip_balance_v1';$GLOBALS['children']=[$x,$x];
ck(err($c::statement($p),'trip_balance_child_identity_or_currency_conflict'),'duplicate child query result refused');
$GLOBALS['children']=null;ck(err($c::statement($p),'trip_balance_child_query_failed'),'unknown child inventory fails closed');
$GLOBALS['children']=[$x];$x->meta['_mad4b_trip_revision_v1']=1;
ck(err($c::balancePayable($x),'balance_invoice_revision_changed'),'stale payment link refused');
$x->meta['_mad4b_trip_revision_v1']=0;$p->meta['_commerce_composition_execution_gate']='required';
ck(err($c::balancePayable($x),'native_commercial_execution_gate_required'),'supplement cannot bypass original charge gate');
ck(err($c::planInvoice($p,$c::statement($p)),'native_commercial_execution_gate_required'),'invoice creation cannot bypass original charge gate');
unset($p->meta['_commerce_composition_execution_gate']);$GLOBALS['children']=[];
$_POST=['order_id'=>'10','revision'=>'0','operation'=>'set_base','base'=>'210','final_agreed'=>'yes'];
$GLOBALS['allowed']=[];ck(denied(fn()=>$c::handle(),'Order scope denied')&&$p->writes===0,'unauthorized financial mutation refused');
$GLOBALS['allowed']=[10,11];$db->held=true;
ck(denied(fn()=>$c::handle(),'Commercial statement is being updated; reload before retrying')&&$db->held&&$p->writes===0,'concurrent financial edit refused');
$db->held=false;$p->duringSave=function()use($c){ck(denied(fn()=>$c::handle(),'Commercial statement is being updated; reload before retrying'),'overlapping request denied during save');};
ck(denied(fn()=>$c::handle(),'redirected')&&$p->notes===1&&$p->writes===1&&!$db->held&&$p->meta['_mad4b_trip_revision_v1']===1,'revision saved once and advisory lock released');
$p->duringSave=null;ck(denied(fn()=>$c::handle(),'Commercial statement changed; reload the order')&&$p->writes===1&&!$db->held,'stale revision rejected after successful mutation');
$_POST['revision']='1';$p->fail=true;
ck(denied(fn()=>$c::handle(),'Commercial statement persistence could not be verified')&&$p->notes===1&&!$db->held,'partial metadata failure not reported as success');
}
