<?php
namespace Commerce\Composition {
 class RequestAdvancePayments {
 static function submissionContext($fid,$sid){return ['source_id'=>7,'data'=>['no_of_adults'=>'2','no_of_children'=>'1','no_of_infants'=>'0'],'intent'=>null];}
 static function isAdvance($o){return $o->get_meta('_request_collection_kind')==='advance';}
 }
}
namespace {
define('ABSPATH',__DIR__);
class WP_Error {function __construct(public string $code){} function get_error_code(){return $this->code;}}
class WC_Order {
 public array $meta=[]; public int $notes=0,$writes=0; public bool $fail=false; public $duringSave=null;
 function get_id(){return 10;}
 function get_meta($k,$s=true){return $this->meta[$k]??'';}
 function get_status(){return $GLOBALS['order_status'];}
 function read_meta_data($force=false){}
 function update_meta_data($k,$v){$this->meta[$k]=$v;}
 function save_meta_data(){ $this->writes++; if($this->duringSave)($this->duringSave)(); if($this->fail)unset($this->meta['_mad4b_booking_ops_history_v1']);}
 function add_order_note(...$a){$this->notes++;}
 function save(){throw new \RuntimeException('Financial/order save must never be invoked');}
}
class DB {
 public string $prefix='site_';public bool $held=false;public int $releases=0;
 function prepare($q,$name){return [$q,$name];}
 function get_var($q){if(str_contains($q[0],'GET_LOCK')){if($this->held)return '0';$this->held=true;return '1';} $this->held=false;$this->releases++;return '1';}
}
function is_wp_error($v){return $v instanceof WP_Error;}
function add_action(...$a){}
function is_user_logged_in(){return true;}
function current_user_can($c,...$a){return $c==='edit_shop_orders'||($c==='edit_post'&&$GLOBALS['permit']&&($a[0]??0)===10);}
function get_current_user_id(){return 8;}
function wc_get_order($id){return $id===10?$GLOBALS['order']:false;}
function get_post_type($id){return $id===7?'tours-and-activities':false;}
function apply_filters($n,$v,...$a){return $v;}
function get_post_meta(...$a){return [];}
function get_the_title($id){return 'Tour fixture';}
function sanitize_text_field($v){return $v;}
function sanitize_textarea_field($v){return $v;}
function wp_json_encode($v){return json_encode($v);}
function ck($ok,$msg){if(!$ok)throw new \RuntimeException($msg);echo "PASS $msg\n";}
function err($v,$code){return $v instanceof WP_Error && $v->code===$code;}
require dirname(__DIR__).'/wp-content/plugins/mad4b-commerce/modules/commerce/mad4b-transport-request-party-context-v1.php';
require dirname(__DIR__).'/wp-content/plugins/mad4b-commerce/modules/commerce/mad4b-booking-operations-order-v1.php';
$c='MAD4B_Booking_Operations_Order_V1';
$GLOBALS['wpdb']=new DB();$GLOBALS['order']=new WC_Order();$GLOBALS['permit']=true;$GLOBALS['order_status']='pending';
$o=$GLOBALS['order'];$db=$GLOBALS['wpdb'];
$o->meta=['_request_form_id'=>6,'_request_submission_id'=>20,'_request_source_id'=>7,'_request_advance_source'=>'6:20','_request_collection_kind'=>'advance'];
$src=$c::source(10);ck(is_array($src),'native Form 6 order source resolves');
$fp=$src['source_fingerprint'];$GLOBALS['permit']=false;
ck(err($c::save(10,0,$fp,[]),'operations_order_scope_denied')&&$o->writes===0&&!$db->held,'unauthorized order denied before persistence');
$GLOBALS['permit']=true;
$db->held=true;
ck(err($c::save(10,0,$fp,[]),'operations_save_busy_reload_order')&&$o->writes===0&&$db->held,'competing lock refused without releasing owner lock');
$db->held=false;
$o->duringSave=function()use($c,$fp){ck(err($c::save(10,0,$fp,[]),'operations_save_busy_reload_order'),'concurrent save while persistence active refused');};
$r=$c::save(10,0,$fp,[]);
ck(is_array($r)&&$r['revision']===1&&$o->writes===1&&$o->notes===1&&!$db->held,'one revision and note saved and lock released');
$o->duringSave=null;
ck(err($c::save(10,0,$fp,[]),'operations_revision_conflict_reload_order')&&$o->writes===1&&$o->notes===1&&!$db->held,'stale revision cannot duplicate writes or note');
$GLOBALS['order_status']='completed';
ck(err($c::save(10,1,$fp,[]),'operations_original_data_changed_reload_order')&&$o->writes===1&&!$db->held,'order status drift invalidates source fingerprint');
$GLOBALS['order_status']='pending';
$o->meta['_mad4b_trip_parent_order_id']=9;
ck(err($c::save(10,1,$fp,[]),'operations_root_order_required')&&!$db->held,'child workspace rejected');
unset($o->meta['_mad4b_trip_parent_order_id']);
$o->fail=true;
ck(err($c::save(10,1,$fp,[]),'operations_save_readback_mismatch')&&$o->notes===1&&!$db->held,'partial write cannot claim success or duplicate note');
}
