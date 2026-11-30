<?php
// Offline fixture; no WordPress bootstrap, no signed approval, no persisted data.
define('ABSPATH', __DIR__);
function add_action(...$args){}
function wp_json_encode($v){return json_encode($v);}
function get_post_type($id){return [10=>'properties',11=>'properties',20=>'units',30=>'transportations',40=>'stations',41=>'stations'][$id]??false;}
function get_post_status($id){return 'publish';}
function get_post_meta($id,$key,$single){if($id===30&&$key==='trans_train_number')return '87';if($id===30&&$key==='trans_train_stops')return [['station_id'=>40,'sort_num'=>1,'time'=>'20:00'],['station_id'=>41,'sort_num'=>2,'time'=>'06:00']];return '';}
function apply_filters($name,$default,...$rest){return $default;}
require __DIR__.'/mad4b-package-cost-receipt-gate-v1.php';
require __DIR__.'/mad4b-package-supplier-admission-v1.php';
function result($r,$c){return MAD4B_Package_Cost_Receipt_Gate_V1::validate($r,$c);}
function expect($label,$r,$c,$present,$absent=[]){
 $v=result($r,$c);if($v['qualified']!==false)throw new Exception($label.':unexpected approval');
 foreach($present as $p)if(!in_array($p,$v['blockers'],true))throw new Exception($label.':missing '.$p);
 foreach($absent as $p)if(in_array($p,$v['blockers'],true))throw new Exception($label.':unexpected '.$p);
 echo "PASS ".$label.PHP_EOL;
}
$date='2027-02-01';
$c=['kind'=>'hotel','tour_id'=>100,'stage_key'=>'test','currency'=>'EGP','service_date'=>$date,'last_service_date'=>$date,'adults'=>2,'children'=>0,'infants'=>0,'property_id'=>10,'unit_ids'=>[]];
$r=['contract'=>'mad4b.supplier-cost-receipt.v1','status'=>'approved','kind'=>'hotel','basis'=>'per_room_night','tour_id'=>100,'stage_key'=>'test','currency'=>'EGP','cost_minor'=>10000,'amount_role'=>'supplier_cost_not_retail','supplier_mode'=>'self','supplier_ref'=>'fixture','cost_method'=>'documented_actual','source_is_estimate'=>false,'source_document_sha256'=>str_repeat('a',64),'source_document_ref'=>'fixture','source_document_kind'=>'actual_cost_record','valid_from'=>$date,'valid_to'=>$date,'occupancy'=>['adults'=>2,'children'=>0,'infants'=>0],'property_id'=>10,'meal_plan'=>'BB','availability'=>['status'=>'confirmed','service_date'=>$date,'available_quantity'=>1,'source_ref'=>'fixture','checked_at'=>gmdate('c',time()-60),'expires_at'=>gmdate('c',time()+600)],'approval_ref'=>'fixture_not_a_real_approval'];
$deny='receipt_signed_authority_unverified';$unit='receipt_room_property_unit_mismatch';
expect('hotel base no unit still requires authority',$r,$c,[$deny],[$unit]);
expect('explicit unmatched unit denied',array_replace($r,['unit_id'=>20]),$c,[$deny,$unit]);
expect('wrong property denied',array_replace($r,['property_id'=>11]),$c,[$deny,$unit]);
expect('currency mismatch denied',array_replace($r,['currency'=>'USD']),$c,[$deny,'receipt_currency_mismatch_or_unverified_fx']);
expect('occupancy mismatch denied',array_replace($r,['occupancy'=>['adults'=>1,'children'=>0,'infants'=>0]]),$c,[$deny,'receipt_occupancy_mismatch']);
expect('estimated self cost denied',array_replace($r,['cost_method'=>'estimate','source_is_estimate'=>true]),$c,[$deny,'self_supplier_actual_cost_document_missing','receipt_estimate_not_admissible']);
expect('expired availability denied',array_replace($r,['availability'=>array_replace($r['availability'],['expires_at'=>gmdate('c',time()-1)])]),$c,[$deny,'receipt_availability_not_verified_or_expired']);
expect('wrong dates denied',array_replace($r,['valid_to'=>'2027-01-31']),$c,[$deny,'receipt_service_date_not_covered']);
$cc=array_replace($c,['kind'=>'cruise','vessel_id'=>11,'cruise_program'=>'fixture_program','cabin_unit_id'=>0]);
$cr=array_replace($r,['kind'=>'cruise','basis'=>'per_cabin_night','vessel_id'=>11,'cruise_program'=>'fixture_program','sailing_date'=>$date]);
$ship='receipt_cruise_program_cabin_or_departure_missing';
expect('cruise base no cabin still requires authority',$cr,$cc,[$deny],[$ship]);
expect('wrong cruise program denied',array_replace($cr,['cruise_program'=>'wrong']),$cc,[$deny,$ship]);
$tc=array_replace($c,['kind'=>'sleeper_train','train_id'=>30,'train_number'=>'87','cabin_class'=>'Standard','boarding_station_id'=>40,'arrival_station_id'=>41]);
$tr=array_replace($r,['kind'=>'sleeper_train','basis'=>'per_person_trip','train_id'=>30,'cabin_class'=>'Standard','service_date'=>$date,'boarding_station_id'=>40,'arrival_station_id'=>41,'departure_time'=>'20:00','arrival_time'=>'06:00']);
expect('standard train no cabin CPT still requires authority',$tr,$tc,[$deny],['receipt_train_or_cabin_mismatch','receipt_train_stage_segment_unverified','receipt_train_stop_order_invalid','receipt_train_timetable_invalid']);
expect('wrong train leg denied',array_replace($tr,['boarding_station_id'=>41]),$tc,[$deny,'receipt_train_stage_segment_unverified']);
expect('wrong train timetable denied',array_replace($tr,['departure_time'=>'22:00']),$tc,[$deny,'receipt_train_timetable_invalid']);
echo '13/13 isolated negative and identity checks; no approval granted'.PHP_EOL;
