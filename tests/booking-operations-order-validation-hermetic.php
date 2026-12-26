<?php
define('ABSPATH',__DIR__);
class WP_Error {function __construct(public string $code){}}
function is_wp_error($v){return $v instanceof WP_Error;}
function add_action(...$a){}
function is_user_logged_in(){return false;}
function current_user_can(...$a){return false;}
function sanitize_text_field($s){return strip_tags($s);}
function sanitize_textarea_field($s){return strip_tags($s);}
function get_post_type($id){return $id===1?'transportations':false;}
require dirname(__DIR__).'/wp-content/plugins/mad4b-commerce/modules/commerce/mad4b-booking-operations-order-v1.php';
$c='MAD4B_Booking_Operations_Order_V1';
function ck($v,$m){if(!$v)throw new RuntimeException($m);echo "PASS $m\n";}
function err($v,$code){return $v instanceof WP_Error&&$v->code===$code;}
ck(err($c::source(1),'operations_permission_denied'),'anonymous order access denied');
ck(err($c::search('',1),'operations_access_denied'),'anonymous catalog access denied');
$base=(new ReflectionMethod($c,'base'))->invoke(null,'native-test','Transport','rate_included',1,'transportations',1,'test');
$source=['native_service_rows'=>[$base],'party'=>['adults'=>2,'children'=>1,'infants'=>0,'total'=>3],'order_closed'=>false];
$key=$base['key'];
ck(err($c::validate([],$source),'operations_native_service_row_must_be_preserved'),'native rows cannot disappear');
ck(err($c::validate([['key'=>str_repeat('a',24)]],$source),'operations_source_row_forgery'),'forged native row denied');
ck(err($c::validate([['key'=>$key],['key'=>$key]],$source),'operations_duplicate_or_invalid_line_key'),'duplicate rows denied');
ck(err($c::validate([['key'=>$key,'adults'=>2]],$source),'operations_partial_party_split'),'partial party split denied');
ck(err($c::validate([['key'=>$key,'adults'=>3,'children'=>1,'infants'=>0]],$source),'operations_party_exceeds_request'),'party oversubscription denied');
ck(err($c::validate([['key'=>$key,'operation_state'=>'supplier_confirmed']],$source),'operations_transport_requires_fleet_confirmation'),'transport needs fleet evidence');
ck(err($c::validate([['key'=>$key,'operation_state'=>'fleet_confirmed']],$source),'operations_fleet_evidence_required'),'empty fleet evidence denied');
$line=['key'=>$key,'operation_state'=>'fleet_confirmed','confirmation_reference'=>'fixture','fleet_reference'=>'fixture','vehicles'=>1,'actual_seats'=>2];
ck(err($c::validate([$line],$source),'operations_confirmed_fleet_capacity_inadequate'),'insufficient seats denied');
$line['actual_seats']=3;
ck(err($c::validate([$line],$source),'operations_child_seat_evidence_required'),'child seats required');
$line['child_seats_confirmed']=1;
ck(err($c::validate([$line],$source),'operations_child_restraint_reference_required'),'child restraint reference required');
$line['child_restraint_reference']='fixture';$line['large_bags']=2;$line['actual_large_bags_capacity']=1;
ck(err($c::validate([$line],$source),'operations_actual_luggage_inadequate'),'luggage capacity enforced');
$line['actual_large_bags_capacity']=2;$line['commercial_price_authorized']=true;$line['supplier_stock_verified']=true;
$d=$c::validate([$line],$source);
ck(is_array($d)&&$d[0]['operator_verified']===true&&$d[0]['commercial_price_authorized']===false&&$d[0]['supplier_stock_verified']===false,'verified planning not commercial or stock authority');
$source['order_closed']=true;
ck(err($c::validate([$line],$source),'operations_closed_order_cannot_confirm'),'closed order confirmation denied');
