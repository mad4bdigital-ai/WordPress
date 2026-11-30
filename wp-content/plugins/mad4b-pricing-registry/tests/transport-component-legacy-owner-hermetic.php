<?php
/** Hermetic compatibility with the native owner API deployed before mode_identity/query_binding. */
define('ABSPATH','/fixture/');
function add_action(...$a){} function add_filter(...$a){}
function get_post_type($id){return isset($GLOBALS['posts'][$id])?'transportations':'post';}
function get_post_status($id){return $GLOBALS['posts'][$id]['status']??'draft';}
function get_post_meta($id,$key,$single=true){return $GLOBALS['posts'][$id][$key]??'';}
function service_channel_allowed($type,$channel){return $GLOBALS['channel']??true;}
final class Shared_Product_Presentation_Transport_Context_v1 {
 public static function categories():array {return ['vehicles'=>['mode_term'=>900,'query_id'=>400],
  'train'=>['mode_term'=>910,'query_id'=>401],'air'=>['mode_term'=>920,'query_id'=>402]];}
 public static function binding(string $c):array {
  $d=self::categories()[$c];
  return ['ok'=>!($GLOBALS['invalid_binding']??false),'category'=>$c,'query_id'=>$d['query_id']];
 }
 public static function candidate(int $id,string $c):array {
  $d=self::categories()[$c];$p=$GLOBALS['posts'][$id]??[];
  return ['ok'=>($p['status']??'')==='publish'&&($p['trans_available_status']??'')==='1'
   &&(int)($p['trans_mode']??0)===$d['mode_term']&&!empty($p['native_verified']),
   'code'=>'LEGACY_NATIVE_REJECTED'];
 }
}
require dirname(__DIR__).'/includes/transport-tour-component-eligibility.php';
$e=MAD4B_Transport_Tour_Component_Eligibility_V1::class;
function ck($v,$label){if(!$v)throw new RuntimeException('FAIL '.$label);echo 'PASS '.$label.PHP_EOL;}
$base=['status'=>'publish','trans_available_status'=>'1','trans_use_in_tour_rate_generation'=>'1','native_verified'=>true];
$posts=[1=>$base+['trans_mode'=>'900'],2=>$base+['trans_mode'=>'910'],3=>array_replace($base,['trans_mode'=>'900','native_verified'=>false]),4=>array_replace($base,['trans_mode'=>'900','trans_use_in_tour_rate_generation'=>'0']),5=>array_replace($base,['trans_mode'=>'900','trans_available_status'=>'0'])];
ck($e::eligible(1)&&$e::eligible(2),'legacy owner API preserves eligible components');
ck(!$e::eligible(3)&&in_array('LEGACY_NATIVE_REJECTED',$e::inspection(3)['reason_codes'],true),'legacy native rejection still decisive');
ck(!$e::eligible(4)&&!$e::eligible(5),'opt-in and availability unchanged');
$items=array_map(static fn($id)=>['ID'=>$id],array_keys($posts));
$q=(object)['id'=>400,'query_type'=>'posts'];
ck($e::filter_tour_query_items($items,$q)===[['ID'=>1]],'legacy query identified by native registry and category verified');
ck($e::filter_tour_query_items($items,(object)['id'=>258,'query_type'=>'posts'])===$items,'unrelated historical ID is not filtered');
$invalid_binding=true;ck($e::filter_tour_query_items($items,$q)===[],'recognized but invalid legacy binding fails closed');$invalid_binding=false;
$channel=false;ck(!$e::eligible(1)&&$e::filter_tour_query_items($items,$q)===[],'service channel remains authoritative');
$r=$e::inspection(1);ck(!$r['rate_approved']&&!$r['stock_verified']&&!$r['checkout_authorized'],'no financial or booking authority');
