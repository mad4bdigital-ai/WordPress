<?php
define('ABSPATH',__DIR__);
function add_action(...$a){}
function add_filter(...$a){$GLOBALS['hooks'][]=$a;}
class WP_Error {function __construct(public string $code){}}
function is_wp_error($v){return $v instanceof WP_Error;}
function current_user_can(...$a){return false;}
function ck($ok,$label){if(!$ok)throw new RuntimeException($label);echo "PASS $label\n";}
$p=dirname(__DIR__).'/wp-content/mu-plugins/';
require (($argv[1]??'')==='native'?dirname(__DIR__).'/wp-content/plugins/mad4b-commerce/modules/commerce/native-package-commercial/':$p).'mad4b-package-commercial-cost-preflight-v1.php';
require $p.'mad4b-package-hotel-stage-cost-preview-v1.php';
require $p.'mad4b-accommodation-weight-policies-v1.php';
$c='MAD4B_Package_Commercial_Cost_Preflight_V1';$h='MAD4B_Package_Hotel_Stage_Cost_Preview_V1';$w='MAD4B_Accommodation_Weight_Policies_V1';
ck(in_array(['mad4b/package_lab/inspected_report',[$h,'extendReport'],30,3],$GLOBALS['hooks'],true),'hotel preview registered before cost preflight');
ck(in_array(['mad4b/package_lab/inspected_report',[$c,'extendReport'],50,3],$GLOBALS['hooks'],true),'native preflight registered');
$plan=[['stage_key'=>'a','lodging_kind'=>'hotel','nights'=>2],['stage_key'=>'b','lodging_kind'=>'resort','nights'=>3],['stage_key'=>'c','lodging_kind'=>'cruise','nights'=>3]];
$a=['stage_key'=>'a','kind'=>'hotel','nights'=>2,'preliminary_cost'=>100,'pricing_property_id'=>1,'rate_id'=>2,'currency'=>'USD','commercially_approved'=>false];
$b=['stage_key'=>'b','kind'=>'resort','nights'=>3,'preliminary_cost'=>200,'pricing_property_id'=>3,'rate_id'=>4,'currency'=>'USD','commercially_approved'=>false];
$v=$c::join($plan,['currency'=>'USD','stages'=>[$a,$b]]);
ck($v['preliminary_hotel_reference_subtotal']===300.0&&$v['hotel_costed_stage_count']===2,'same currency references summed once');
ck($v['complete_qualified_stage_cost_minor']===null&&!$v['all_supplier_receipts_qualified'],'hotel references never qualify entire package');
ck(in_array('cruise_vessel_sailing_program_and_cost_receipt_required',$v['stages'][2]['missing'],true),'cruise requires native source');
$v=$c::join($plan,['stages'=>[$a,array_replace($b,['currency'=>'EGP'])]]);
ck($v['preliminary_hotel_reference_subtotal']===null&&$v['preliminary_hotel_reference_subtotals_by_currency']===['USD'=>100.0,'EGP'=>200.0],'mixed currencies kept separate');
$v=$c::join($plan,['currency'=>'USD','stages'=>[$a,array_replace($b,['currency'=>'EGP'])]]);
ck(in_array('hotel_preview_currency_mismatch_or_missing',$v['source_errors'],true)&&$v['preliminary_hotel_reference_subtotal']===null,'wrong declared currency blocks subtotal');
$v=$c::join($plan,['stages'=>[$a,$a,$b]]);
ck(!$v['all_stage_keys_covered']&&$v['preliminary_hotel_reference_subtotal']===null,'duplicate hotel reference rejected');
$v=$c::join([],['stages'=>[]]);ck(!$v['all_stage_keys_covered'],'empty itinerary never reports full coverage');
$v=$c::join($plan,['stages'=>[$a,$b]],[['stage_key'=>'c','supplier_cost_receipt'=>['status'=>'approved']]]);
ck($v['stages'][2]['supplier_receipt_recorded']&&!$v['stages'][2]['supplier_receipt_qualified'],'approved label not signature');
ck($h::math('per_room_night',100,3,2,4)['amount']===600.0,'room night cost');
ck($h::math('per_person_night',100,3,2,4)['amount']===1200.0,'person night cost');
ck($h::math('per_room_night',100,3,2,4,1)['amount']===null,'children require cost policy');
ck($h::math('unknown',100,3,2,4)['amount']===null,'unknown unit refused');
ck(is_wp_error($w::validate(['schema'=>1,'mode'=>'shadow_only','reference'=>'double','weights'=>['double_pct'=>10]])),'base occupancy cannot carry weight');
ck(is_wp_error($w::validate(['schema'=>1,'mode'=>'active','weights'=>[]])),'weight policy cannot activate live pricing');
ck(is_wp_error($w::save('global',0,[],str_repeat('a',64))),'direct weight save denied without rights');
