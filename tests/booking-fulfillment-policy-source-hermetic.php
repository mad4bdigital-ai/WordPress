<?php
// Isolated source parity: no WordPress database, booking, checkout or payment.
define('ABSPATH',__DIR__);
class WP_Error { public function __construct(public string $code){} }
function is_wp_error($v){return $v instanceof WP_Error;}
function is_admin(){return false;}
function add_filter(...$args){}
function add_action(...$args){}
function get_option($key,$default=null){return $GLOBALS['options'][$key]??$default;}
function get_post($id){return isset($GLOBALS['types'][$id])?(object)['ID'=>$id]:null;}
function get_post_type($id){return $GLOBALS['types'][$id]??false;}
function get_post_status($id){return $GLOBALS['statuses'][$id]??'publish';}
function get_post_meta($id,$key,$single){return $GLOBALS['meta'][$id][$key]??'';}
function service_channel_mode($family){return $GLOBALS['service'][$family]??'disabled';}
function shared_product_pricing_setting($key){return $GLOBALS['booking'];}
function shared_product_verified_presentation_tour_id(){return $GLOBALS['context']??0;}
$types=[1=>'tours-and-activities',2=>'tour-rates',3=>'properties',4=>'transportations',5=>'tour-rates',6=>'tours-and-activities'];
$statuses=[6=>'draft'];$meta=[2=>['related_tour_id'=>1],5=>['related_tour_id'=>6]];
$options=[];$service=['tours'=>'standalone_and_tour','properties'=>'standalone_and_tour','transportations'=>'tour_only'];$booking=true;
$root=dirname(__DIR__).'/wp-content/plugins/mad4b-commerce/modules/commerce/';
require $root.'489-mad4b-booking-fulfillment-policy-v1.php';
require $root.'490-mad4b-unified-booking-fulfillment-v2.php';
$c='MAD4B_Unified_Booking_Fulfillment_V2';$v='MAD4B_Booking_Fulfillment_Policy_V1';
function ck($condition,$name){if(!$condition)throw new RuntimeException($name);echo "PASS $name\n";}
function err($v,$code){return $v instanceof WP_Error&&$v->code===$code;}
$m=$c::META;
ck($c::resolved(1)['effective_mode']==='inquiry_only','default inquiry');
$options[$v::OPTION]='request_to_book';
ck($c::resolved(1)['effective_mode']==='request_to_book','global mode');
$options[$c::SERVICE_OPTION]=['tours_booking_fulfillment_mode'=>'instant_booking'];
ck($c::resolved(1)['source']==='service_activation','service override');
$meta[1][$m]='inquiry_only';
ck($c::resolved(2)['effective_mode']==='inquiry_only','product inheritance');
$meta[2][$m]='request_to_book';
ck($c::resolved(2)['source']==='rate'&&$c::resolved(2)['effective_mode']==='request_to_book','rate override');
ck(err($c::authorize(2,'instant'),'fulfillment_intent_not_permitted'),'instant denied by request policy');
ck($c::authorize(2,'request')['booking_authority']===false,'intent only no booking authority');
$booking=false;
ck($c::resolved(2)['effective_mode']==='inquiry_only','booking disabled ceiling');
$booking=true;
$service['tours']='disabled';
ck(err($c::authorize(2,'request'),'unified_fulfillment_service_inactive'),'disabled service denied');
$service['tours']='standalone_and_tour';
ck(err($v::resolve(6,2),'fulfillment_rate_invalid'),'foreign rate denied');
ck(err($c::resolved(5),'unified_fulfillment_parent_not_published'),'draft parent denied');
ck($c::resolved(3)['blocker']==='service_booking_executor_not_certified','property executor uncertified');
ck(err($c::authorize(3,'request'),'unified_fulfillment_native_executor_not_ready'),'property booking denied');
ck(err($c::authorize(4,'quote'),'unified_fulfillment_service_inactive'),'standalone transport denied');
ck(err($c::authorize(4,'quote','tour_component'),'unified_fulfillment_tour_context_not_verified'),'component context required');
$context=1;
$d=$c::authorize(4,'quote','tour_component');
ck(is_array($d)&&$d['payment_authority']===false&&$d['price_authority']===false&&$d['checkout_authority']===false,'component quote no payment or price authority');
$meta[2][$m]='invalid';
ck(err($c::resolved(2),'unified_fulfillment_rate_override_invalid'),'invalid override denied');
