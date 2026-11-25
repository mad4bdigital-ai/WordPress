<?php
// Isolated source parity: no WordPress database, booking, checkout or payment.
define('ABSPATH',__DIR__);
require dirname(__DIR__).'/wp-includes/load.php';
class WP_Error { public function __construct(public string $code){} }
function do_action(...$args){}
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
// Exercise the original Booking V2 consumer before and after restoring the
// policy declarations. Stop at the native pricing boundary; no order or quote
// mutation, and no fake successful price or availability.
define('MAD4B_COMMERCE_RUNTIME_ENABLED',true);
function sanitize_key($v){return strtolower(preg_replace('/[^a-zA-Z0-9_-]/','',$v));}
function shared_product_booking_modes_from_taxonomy($id){return ['modes'=>['private','group']];}
function shared_product_taxonomy_season_context(...$args){return [];}
function shared_product_rate_locale_decision(...$args){return ['allowed'=>true];}
function shared_product_price_source_policy(...$args){return new WP_Error('fixture_native_pricing_boundary');}
class Shared_Product_Nationality_Source {static function available(){return false;}}
require dirname(__DIR__).'/wp-content/plugins/mad4b-commerce/legacy-mu-tree/shared-product-core/pricing/booking-configuration-v2.php';
$payload=['schema_version'=>2,'tour_id'=>1,'source'=>'direct','quantities'=>['persons'=>2],'booking_intent'=>'request'];
ck(err(shared_product_booking_v2_preview($payload),'booking_v2_fulfillment_policy_unavailable'),'consumer blocks request when policy absent');
foreach(['inquiry','quote'] as $intent){
 $preview=$payload;$preview['booking_intent']=$intent;
 ck(err(shared_product_booking_v2_preview($preview),'fixture_native_pricing_boundary'),'missing fulfillment does not block '.$intent.' preview');
}
// Preserve the two observed independent top-level MU entrypoints. Use the
// real WordPress enumeration rather than adding them to the modular router.
define('WPMU_PLUGIN_DIR',dirname(__DIR__).'/wp-content/mu-plugins');
$names=['489-mad4b-booking-fulfillment-policy-v1.php','490-mad4b-unified-booking-fulfillment-v2.php'];
$selected=array_values(array_filter(wp_get_mu_plugins(),static fn($path)=>in_array(basename($path),$names,true)));
ck(array_map('basename',$selected)===$names,'original WordPress MU order');
foreach($selected as $path){
 ck(!is_file(dirname(__DIR__).'/wp-content/plugins/mad4b-commerce/modules/commerce/'.basename($path)),'single source owner '.basename($path));
 require_once $path;
}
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

// Same original consumer, now with the recovered policy loaded.
$options[$c::SERVICE_OPTION]=['tours_booking_fulfillment_mode'=>'inherit'];
$meta[1][$m]='request_to_book';
$meta[2][$m]='request_to_book';
$booking=true;$service['tours']='standalone_and_tour';
ck(err(shared_product_booking_v2_preview($payload),'booking_v2_request_date_required'),'consumer advances permitted request only to next native date guard');
$instant=$payload;$instant['booking_intent']='instant';
ck(err(shared_product_booking_v2_preview($instant),'fulfillment_intent_not_permitted'),'consumer rejects instant under request policy');
$booking=false;
ck(err(shared_product_booking_v2_preview($payload),'fulfillment_intent_not_permitted'),'consumer respects global booking disable');
$booking=true;$service['tours']='disabled';
ck(err(shared_product_booking_v2_preview($payload),'unified_fulfillment_service_inactive'),'consumer respects service activation');
$service['tours']='standalone_and_tour';
$foreign=$payload;$foreign['source']='rate';$foreign['rate_id']=5;
ck(err(shared_product_booking_v2_preview($foreign),'booking_v2_rate_mismatch'),'consumer rejects foreign rate before policy');
