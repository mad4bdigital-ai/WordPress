<?php
namespace FluentForm\App\Modules\Acl {
 class Acl { public static $allow=true; static function hasPermission($cap,$id){return $cap==='fluentform_entries_viewer' && $id===6 && self::$allow;} }
}
namespace Commerce\Composition {
 class RequestAdvancePayments {
 public static $reads=0;
 static function submissionContext($fid,$sid){self::$reads++;return $fid===6&&$sid===20?['source_id'=>7,'data'=>['no_of_adults'=>'2','no_of_children'=>'1','no_of_infants'=>'0']]:new \WP_Error('invalid');}
 static function isAdvance($o){return $o->get_meta('_request_collection_kind')==='advance';}
 }
}
namespace {
 define('ABSPATH',__DIR__);
 class WP_Error {function __construct(public string $code){}}
 class WC_Order {function __construct(public int $id,public array $meta){} function get_id(){return $this->id;} function get_meta($k,$s=true){return $this->meta[$k]??'';} function get_status(){return 'pending';}}
 function is_wp_error($v){return $v instanceof WP_Error;}
 function is_user_logged_in(){return true;}
 function current_user_can($c,...$args){return $c==='edit_post'?in_array($args[0]??0,$GLOBALS['allow'],true):$c==='edit_shop_orders';}
 function wc_get_order($id){return $GLOBALS['orders'][$id]??false;}
 function get_post_type($id){return in_array($id,[7,8],true)?'tours-and-activities':false;}
 function apply_filters($n,$v,...$args){return $v;}
 require dirname(__DIR__).'/wp-content/plugins/mad4b-commerce/modules/commerce/mad4b-transport-request-party-context-v1.php';
 $c='MAD4B_Transport_Request_Party_Context_V1';
 $a='FluentForm\App\Modules\Acl\Acl';$n='Commerce\Composition\RequestAdvancePayments';
 $GLOBALS['orders']=[10=>new WC_Order(10,['_request_form_id'=>6,'_request_submission_id'=>20,'_request_source_id'=>7,'_request_advance_source'=>'6:20','_request_collection_kind'=>'advance']),11=>new WC_Order(11,['_mad4b_trip_parent_order_id'=>10]),12=>new WC_Order(12,['_mad4b_trip_parent_order_id'=>11])];
 function ck($ok,$msg){if(!$ok)throw new \RuntimeException($msg);echo "PASS $msg\n";}
 function err($r,$code){return $r instanceof WP_Error && $r->code===$code;}
 $GLOBALS['allow']=[]; $a::$allow=false;
 ck(err($c::fromSubmission(20),'transport_form6_scope_denied')&&$n::$reads===0,'direct Form 6 denial before source read');
 ck(err($c::fromOrder(10),'transport_order_scope_denied')&&$n::$reads===0,'general Woo access cannot read denied order');
 $GLOBALS['allow']=[11];
 ck(err($c::fromOrder(11),'transport_order_scope_denied')&&$n::$reads===0,'child access cannot bypass parent denial');
 $GLOBALS['allow']=[10];
 ck(err($c::fromOrder(11),'transport_order_scope_denied')&&$n::$reads===0,'parent access cannot bypass child denial');
 $GLOBALS['allow']=[10,11,12];
 ck(err($c::fromOrder(12),'transport_order_parent_unverified')&&$n::$reads===0,'nested parent rejected');
 $r=$c::fromOrder(10);ck(is_array($r)&&$r['counts']['total']===3&&$r['source_sensitive_fields_excluded']&&$n::$reads===1,'authorized linked order reads only party context');
 $r=$c::fromOrder(11);ck(is_array($r)&&$r['order_id']===10&&$r['requested_order_id']===11,'authorized child and parent link');
 ck(err($c::fromOrder(10,8),'transport_request_tour_mismatch'),'wrong tour rejected');
 $a::$allow=true;
 ck($c::fromSubmission(20)['counts']['total']===3,'direct native Form 6 ACL permits original submission');
 $GLOBALS['orders'][10]->meta['_request_advance_source']='6:21';
 ck(err($c::fromOrder(10),'transport_order_form6_link_incomplete'),'incorrect original linkage rejected');
}
