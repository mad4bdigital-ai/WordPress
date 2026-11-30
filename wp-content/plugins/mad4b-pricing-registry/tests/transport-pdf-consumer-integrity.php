<?php
define('ABSPATH',__DIR__);
class WP_Error {function __construct(private string $code){}function get_error_code(){return $this->code;}}
function is_wp_error($v){return $v instanceof WP_Error;}
function add_action(...$a){} function absint($v){return abs((int)$v);}
function sanitize_key($v){return strtolower($v);}
function get_post_type($id){return $id===10?'transportations':'post';}
function wp_get_object_terms($id,$tax,$args){return $GLOBALS['vehicle_slugs']??[];}
function get_post_status($id){return 'publish';}
function get_post_meta($id,$key,$single=true){$v=$GLOBALS['meta'][$key]??'';return $single?$v:($GLOBALS['duplicate']?[$v,$v]:[$v]);}
final class MAD4B_Transport_Distance_Time_V1 {
 const SHA='c3bde2be4ac89f1b7b9671720b552d39646c93ea9fa5a786fe2a9bde8f1644cd';
 const VEHICLES=['hiace','luxury_7_seats','limousine','bus','coaster','h1'];
 static function current(){return $GLOBALS['policy']??[];}
}
final class MAD4B_Transport_Tour_Rate_Routing_V1 {
 static function permitted(){return true;}
 static function candidates($stage,$lang){return ['qualified_for_draft_composition'=>[['post_id'=>10,'source_key'=>$GLOBALS['meta']['_mad4b_transfer_pdf_2026_source_key'],'post_status'=>'publish','blocking_reasons'=>[]]],'needs_route_review'=>[],'stage'=>$stage,'excluded_count'=>0];}
}
final class MAD4B_Transport_Cost_Bridge_V1 {}
require dirname(__DIR__).'/includes/transport-self-pricing-controls.php';
require dirname(__DIR__).'/includes/transport-native-cost-inheritance.php';
require dirname(__DIR__).'/includes/transport-package-workflow.php';
$c=MAD4B_Transport_Self_Pricing_Controls_V1::class;$n=MAD4B_Transport_Native_Cost_Inheritance_V1::class;$p=MAD4B_Transport_Package_Workflow_V1::class;
function ck($v,$label){if(!$v)throw new RuntimeException($label);echo "PASS $label\n";}
$rows=array_column($c::source()['rows'],'vehicle_rates_unverified','source_key');
$field='_mad4b_transfer_pdf_2026_raw_vehicles';$key='_mad4b_transfer_pdf_2026_source_key';
$GLOBALS['duplicate']=false;
$GLOBALS['meta']=['_mad4b_transfer_pdf_2026_provider_id'=>'self','_mad4b_transfer_pdf_2026_sha256'=>$c::SHA,$key=>'Cairo:1',$field=>$rows['Cairo:1'],'_mad4b_transfer_pdf_2026_city'=>'Cairo','trans_use_in_tour_rate_generation'=>'1'];
$policy=['profiles'=>['hiace'=>['per_km'=>20,'per_drive_min'=>2]],'dispatch_policy'=>['enabled'=>false]];
ck($c::verified_post_rates(10)===$rows['Cairo:1'],'matching original PDF reference');
$x=$n::resolve(['transportation_id'=>10,'vehicle'=>'hiace'],$policy);
ck(is_array($x)&&$x['source_actual_cost_egp']===1600.0&&$x['not_a_commercial_quote'],'native cost uses verified reference');
$x=$p::candidates([], 'en');ck(count($x['draft_eligible'])===1&&$x['draft_eligible'][0]['available_vehicle_pdf_costs_egp']['hiace']===1600.0&&!$x['checkout_authorized'],'package candidate uses verified reference');
$raw=$rows['Cairo:1'];[$raw['hiace'],$raw['luxury_7_seats']]=[$raw['luxury_7_seats'],$raw['hiace']];$GLOBALS['meta'][$field]=$raw;
ck($c::verified_post_rates(10)->get_error_code()==='transportation_pdf_source_meta_conflict','inverted source rejected');
ck($n::resolve(['transportation_id'=>10,'vehicle'=>'hiace'],$policy)->get_error_code()==='transportation_pdf_source_meta_conflict','native cost blocks inverted row');
$x=$p::candidates([],'en');ck(!$x['draft_eligible']&&!$x['needs_route_review'][0]['available_vehicle_pdf_costs_egp']&&in_array('transportation_pdf_source_meta_conflict',$x['needs_route_review'][0]['blocking_reasons'],true),'package retains diagnostic but suppresses costs');
$GLOBALS['meta'][$field]=$rows['Cairo:1'];$GLOBALS['meta'][$field]['bus']=1;
ck(is_wp_error($c::verified_post_rates(10)),'unrelated column drift rejected');
$GLOBALS['meta'][$field]=$rows['Cairo:1'];$GLOBALS['duplicate']=true;
ck(is_wp_error($c::verified_post_rates(10)),'duplicate metadata rejected');
$GLOBALS['duplicate']=false;$GLOBALS['meta'][$key]='Cairo:11';$GLOBALS['meta'][$field]=$rows['Cairo:11'];$GLOBALS['meta'][$field]['luxury_7_seats']='';
ck($c::verified_post_rates(10)['luxury_7_seats']===null,'missing value remains unavailable');
$GLOBALS['vehicle_slugs']=['luxury-7-seats'];$policy['profiles']['luxury_7_seats']=['per_km'=>20,'per_drive_min'=>2];
$x=$n::resolve(['transportation_id'=>10,'vehicle'=>'luxury_7_seats'],$policy);
ck(is_array($x)&&$x['source_actual_cost_egp']===null&&$x['fixed_route_reference_status']==='not_priced','native vehicle assignment admits genuinely unpriced source');
$GLOBALS['vehicle_slugs']=[];ck($n::identity(['transportation_id'=>10,'vehicle'=>'luxury_7_seats'])->get_error_code()==='transportation_unpriced_vehicle_not_assigned','unpriced unassigned vehicle still denied');
$GLOBALS['meta'][$field]['luxury_7_seats']=0;ck(is_wp_error($c::verified_post_rates(10)),'zero is not missing');
$GLOBALS['meta'][$key]='Aswan:1';$GLOBALS['meta'][$field]=$rows['Aswan:1'];ck($c::verified_post_rates(10)===$rows['Aswan:1'],'unchanged Upper Egypt source verified');
$GLOBALS['meta'][$key]='unknown';ck(is_wp_error($c::verified_post_rates(10)),'unknown operation rejected');

$GLOBALS['meta'][$key]='Cairo:11';$GLOBALS['meta'][$field]=$rows['Cairo:11'];$GLOBALS['vehicle_slugs']=['luxury-7-seats'];$policy=['profiles'=>['luxury_7_seats'=>['per_km'=>20,'per_drive_min'=>2]]];
$x=$p::candidates([], 'en');ck(count($x['draft_eligible'])===1&&$x['draft_eligible'][0]['vehicle_price_sources']['luxury_7_seats']['preferred_source']==='distance_time','unpriced vehicle candidate via calibrated model');
$GLOBALS['vehicle_slugs']=[];$x=$p::candidates([], 'en');ck(!$x['draft_eligible'],'unassigned unpriced candidate excluded');
class MAD4B_Transport_PDF_Route_Fallback_V1{static function resolve($a,$b,$v,$k,$key,$round){return $v==='hiace'&&$a===1&&$b===2?['status'=>'pdf_route_cost_reference_ready','selected_source_key'=>$key,'currency'=>'EGP','price_role'=>'self_cost','cost_after_discount_egp'=>1600]:['status'=>'no_verified_pdf_route_cost'];}}
$GLOBALS['meta'][$key]='Cairo:1';$GLOBALS['meta'][$field]=$rows['Cairo:1'];$policy=['vehicle_profile_owner'=>'invalid_term_meta_no_fallback'];$x=$p::candidates(['origin_term_id'=>1,'destination_term_id'=>2], 'en');ck(count($x['draft_eligible'])===1&&$x['draft_eligible'][0]['vehicle_price_sources']['hiace']['preferred_source']==='fixed_route','fixed candidate survives invalid distance model');
$policy=['profiles'=>['hiace'=>['per_km'=>20,'per_drive_min'=>2]]];$x=$p::candidates(['origin_term_id'=>1,'destination_term_id'=>2], 'en');ck($x['draft_eligible'][0]['vehicle_price_sources']['hiace']['preferred_source']==='fixed_route'&&is_array($x['draft_eligible'][0]['vehicle_price_sources']['hiace']['distance_time']),'both sources discovered with fixed priority');
$x=$p::candidates(['origin_term_id'=>2,'destination_term_id'=>1], 'en');ck($x['draft_eligible'][0]['vehicle_price_sources']['hiace']['preferred_source']==='distance_time','no reverse route fixed price');
