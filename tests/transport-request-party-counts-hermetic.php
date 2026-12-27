<?php
define('ABSPATH',__DIR__);
class WP_Error {function __construct(public string $code){}}
function is_wp_error($v){return $v instanceof WP_Error;}
function is_user_logged_in(){return false;}
function current_user_can(...$a){return false;}
require dirname(__DIR__).'/wp-content/plugins/mad4b-commerce/modules/commerce/mad4b-transport-request-party-context-v1.php';
$c='MAD4B_Transport_Request_Party_Context_V1';
function ck($v,$m){if(!$v)throw new RuntimeException($m);echo "PASS $m\n";}
function err($v,$code){return $v instanceof WP_Error&&$v->code===$code;}
$d=['no_of_adults'=>'2','no_of_children'=>'1','no_of_infants'=>'0'];
ck($c::counts($d)===['adults'=>2,'children'=>1,'infants'=>0,'total'=>3],'explicit original counts');
foreach(['adults','children','infants'] as $field){
 $x=$d;unset($x['no_of_'.$field]);
 ck(err($c::counts($x),'transport_request_count_field_missing_'.$field),'missing '.$field.' rejected');
}
foreach([true,false,-1,'-1','1.5','01','',null,[]] as $v){
 $x=$d;$x['no_of_children']=$v;
 ck(err($c::counts($x),'transport_request_count_invalid_children'),'malformed child count '.json_encode($v).' rejected');
}
$x=$d;$x['no_of_adults']='0';
ck(err($c::counts($x),'transport_request_count_invalid_adults'),'zero adult count rejected');
$x=$d;$x['no_of_adults']=(string)PHP_INT_MAX;
ck(err($c::counts($x),'transport_request_group_integer_overflow'),'overflow rejected');
$x=['no_of_adults'=>'2000','no_of_children'=>'2','no_of_infants'=>'1'];
ck($c::counts($x)['total']===2003,'no artificial capacity ceiling');
ck(err($c::fromSubmission(1),'transport_request_read_permission_denied'),'anonymous submission denied');
ck(err($c::fromOrder(1),'transport_request_read_permission_denied'),'anonymous order denied');
ck(err($c::resolve('woocommerce_order',1,1),'transport_request_read_permission_denied'),'anonymous resolver denied');
