<?php
define('ABSPATH',__DIR__);class WP_Error{function __construct(public $code,public $message="",public $data=null){}function get_error_code(){return $this->code;}function get_error_data(){return $this->data;}}class WP_Term{function __construct(public $term_id,public $slug,public $parent=0,public $name=""){}}function is_wp_error($v){return $v instanceof WP_Error;}function absint($v){return abs((int)$v);}function sanitize_key($v){return $v;}function get_post_type($id){if(isset($GLOBALS['fixtureGeneratedPosts'][$id]))return $GLOBALS['fixtureGeneratedPosts'][$id]['post_type'];if(in_array($id,[44,45,46,47],true))return 'property-rates';if($id===65)return 'units';if($id===52||$id===53)return 'train_line';if($id===42||$id===43)return 'transport-rates';if($id===11)return 'transportations';if($id===63)return 'stations';if($id===64)return 'properties';if($id===84||$id===85)return 'operational-services';if($id===80||$id===83)return 'attractions';if($id===70||$id===71)return 'tours-and-activities';return $id===10?'transportations':($id===20?'tour-rates':(in_array($id,[40,41],true)?'transport-rates':(in_array($id,[50,51],true)?'shared-vehicle-lines':(in_array($id,[60,61],true)?'properties':($id===62?'stations':false)))));}function get_post_status($id){return $GLOBALS['statuses'][$id]??'publish';}function get_term_meta($id,$field,$single){return $GLOBALS['termMeta'][$id][$field]??'30,31';}function get_post_meta($id,$key,$single){$m=$GLOBALS['meta'][$id]??[];return $single?($m[$key]??''):(array_key_exists($key,$m)?[$m[$key]]:[]);}function wp_get_object_terms($id,$tax,$a){if(($GLOBALS['fixtureGeneratorPlan']??false)&&$tax==='season')return [];if(($GLOBALS['fixtureScopedGeneration']??false)&&$id===60&&$tax==='property-types')return match($a['fields']??'all'){'slugs'=>['hotel'],'ids'=>[96],default=>[$GLOBALS['terms']['property-types'][96]]};if(($GLOBALS['fixtureScopedGeneration']??false)&&$id===60&&$tax==='stars')return [];if($tax==='tour-types'&&($GLOBALS['intakePackageFixture']??false)&&$id===70)return ['packages'];if($id===11&&$tax==='transportation-types'&&($a['fields']??null)==='slugs')return ['train','sleeping'];if($tax==='property-types'&&$id===64)return ['cruise'];if($tax==='destinations'&&($a['fields']??null)==='slugs'&&in_array($id,[62,63],true))return [$id===62?'cairo-city':'aswan-city'];if($tax==='package_levels')return [90];return $tax==='transportation-types'?[81,82]:($tax==='destinations'?($id===62?[1]:[2]):$GLOBALS['vehicles']);}function get_term($id,$tax){return $GLOBALS['terms'][$tax][$id]??null;}function apply_filters($h,$v,...$a){if(isset($GLOBALS['dailyEvidenceFilters'][$h]))return ($GLOBALS['dailyEvidenceFilters'][$h])($v,...$a);if($h==='mad4b_scp_remote_operation_catalog'&&isset($GLOBALS['fixtureRatePlanCatalogFilter']))return ($GLOBALS['fixtureRatePlanCatalogFilter'])($v);if($h==='mad4b/package-cost-receipt/verify-authority'&&($GLOBALS['captureCommercialContext']??false))$GLOBALS['commercialContext']=$a[1];if($h==='mad4b/package-cost-receipt/verify-authority'&&isset($GLOBALS['commercialVerifier']))return ($GLOBALS['commercialVerifier'])($v,...$a);if($h==='mad4b/package-cost-receipt/verify-authority'&&isset($GLOBALS['fixtureReceiptAuthority'])){[$r,$ctx]=$a;return hash('sha256',wp_json_encode($r))===$GLOBALS['fixtureReceiptAuthority']&&($ctx['tour_id']??null)===70&&($ctx['stage_key']??null)==='hotel-1'&&($ctx['rate_id']??null)===44&&($ctx['service_date']??null)==='2026-12-14'&&($ctx['adults']??null)===2;}if($h==='mad4b/age_occupancy/policy_level')return MAD4B_Age_Aware_Stay::source($v,...$a);if($h==='wpml_active_languages')return ['en'=>[]];if($h==='wpml_post_language_details')return ['language_code'=>'en'];return $v;}function add_action(...$a){}function sanitize_textarea_field($s){return $s;}function get_posts($a){if($GLOBALS['fixtureGeneratorEnabled']??false){if($a['post_type']==='properties')return $GLOBALS['fixtureGeneratorProperties'];if($a['post_type']==='tour-rates'){if(in_array($a['meta_key']??null,['_shared_generated_rate_key','_mad4b_package_scoped_rate_identity_v1'],true))return array_values(array_filter(array_keys($GLOBALS['fixtureGeneratedPosts']??[]),static fn($id)=>get_post_meta($id,$a['meta_key'],true)===$a['meta_value']));return [];}}if($a['post_type']==='tour-rates'&&isset($GLOBALS['fixtureAutoRateIds']))return $GLOBALS['fixtureAutoRateIds'];if($a['post_type']==='property-rates'&&isset($GLOBALS['datedStayRates']))return $GLOBALS['datedStayRates'];if($a['post_type']==='transportations'&&isset($GLOBALS['trainFixture'])&&isset($a['tax_query'])&&!isset($a['meta_query']))return [11];return $a['post_type']==='transport-rates'?($GLOBALS['rate_ids']??[]):(isset($a['meta_query'])?[10]:[]);}function get_edit_post_link($id,$s){return '/edit/'.$id;}function get_the_title($id){return 'Native transfer';}function current_user_can(...$a){return !in_array($a[0],$GLOBALS['fixtureDeniedCaps']??[],true)&&!in_array($a[1]??0,$GLOBALS['fixtureDeniedObjects']??[],true);}function wp_json_encode($v,$flags=0){return json_encode($v,$flags);}function home_url(){return 'https://fixture.invalid';}function ck($v,$s){if(!$v)throw new RuntimeException($s);echo "PASS $s\n";}
require dirname(__DIR__,3).(($argv[1]??'')==='native'?'/wp-content/plugins/mad4b-commerce/modules/commerce/native-package-commercial/':'/wp-content/mu-plugins/').'mad4b-geographic-route-registry-v1.php';
$base=dirname(__DIR__,3).'/wp-content/plugins/mad4b-pricing-registry/includes/';
class MAD4B_Transport_Self_Pricing_Controls_V1{static function current(){return [];}static function source(){return [];}static function permitted(){return $GLOBALS['allowed'];}}
function get_option($key,$default=null){if($key==='mad4b_supplier_document_signing_trust_v1')return $GLOBALS['dailyEvidenceOptions'][$key]??$default;if(array_key_exists($key,$GLOBALS['intakeLocks']??[]))return $GLOBALS['intakeLocks'][$key];if(array_key_exists($key,$GLOBALS['fixtureWooSettings']??[]))return $GLOBALS['fixtureWooSettings'][$key];if($key==='mad4b_age_occupancy_policy_global_v1')return $GLOBALS['agePolicy']??[];return $key===MAD4B_Transport_Distance_Time_V1::OPTION?$GLOBALS['policy']:$default;}
function sanitize_text_field($v){return $v;}
function wp_safe_remote_post($url,$args){$GLOBALS['calls']++;$GLOBALS['payload']=json_decode($args['body'],true);return ['code'=>$GLOBALS['http'],'body'=>json_encode(['routes'=>[['distanceMeters'=>12300,'duration'=>'1800s']]])];}
function wp_remote_retrieve_response_code($r){return $r['code'];}function wp_remote_retrieve_body($r){return $r['body'];}
define('MAD4B_GOOGLE_ROUTES_API_KEY',str_repeat('x',30));
require $base.'transport-distance-time-pricing.php';require $base.'transport-tour-rate-routing.php';require dirname(__DIR__,3).'/wp-content/plugins/mad4b-commerce/modules/commerce/mad4b-google-transport-routes-v1.php';
require $base.'transport-native-cost-inheritance.php';require $base.'transport-cost-bridge.php';
$c=MAD4B_Transport_Cost_Bridge_V1::class;$g=MAD4B_Google_Transport_Routes_V1::class;$d=MAD4B_Transport_Distance_Time_V1::class;
$allowed=true;$http=200;$calls=0;$payload=[];$terms=['transportation-types'=>[81=>new WP_Term(81,'street-transport'),82=>new WP_Term(82,'private-car',81)],'destinations'=>[1=>new WP_Term(1,'cairo'),2=>new WP_Term(2,'luxor')]];$vehicles=['h1'];
$policy=$d::defaults();$policy['profiles']['h1']['per_km']=2.0;$policy['profiles']['h1']['per_drive_min']=1.0;
$meta=[10=>['trans_mode'=>'81','trans_type'=>'82','trans_use_in_tour_rate_generation'=>'1','trans_available_status'=>'1','service_mode'=>'point_to_point','trans_pickup_destinations_allowed'=>['1'],'trans_dropoff_destinations_allowed'=>['2'],'trans_route_line_ids_v1'=>['50']],50=>['route_points_v1'=>[['kind'=>'station','ref_id'=>62],['kind'=>'property','ref_id'=>60],['kind'=>'property','ref_id'=>61]]],62=>['station_map_location'=>'30,31'],60=>['property_map'=>'29,32'],61=>['property_map'=>'28,33']];
$input=['transportation_id'=>10,'vehicle'=>'h1','from_term_id'=>1,'to_term_id'=>2,'route_line_id'=>50,'route_from_point'=>['kind'=>'station','ref_id'=>62],'route_to_point'=>['kind'=>'property','ref_id'=>61],'quantity'=>2];
$run=static fn($override=[],$date='2026-12-12')=>$c::evaluate(['context'=>'planning','travel_date'=>$date,'lines'=>[array_replace($input,$override)]]);
$meta[40]=['source_post_id'=>10,'trans_vehicle_category_key'=>'h1','trans_from_term_id'=>1,'trans_to_term_id'=>2,'trans_route_line_id_v1'=>50,'trans_route_sector_points_v1'=>[$input['route_from_point'],$input['route_to_point']],'trans_route_pattern'=>'point_to_point','trans_service_kind'=>'intercity_transfer','trans_inventory_model'=>'vehicle','trans_service_arrangement'=>'private','valid_from'=>'2026-12-01','valid_to'=>'2026-12-31','stop_sale'=>'0','trans_review_status'=>'validated','trans_price_role'=>'cost','currency'=>'EGP','trans_cost_amount'=>'850'];$rate_ids=[40];
$r=$run();ck($r['total_selected_company_cost_egp']===1700.0&&$calls===0,'fixed rate avoids Google request');
$r=$run([],'2027-01-01');ck(is_array($r)&&$r['total_selected_company_cost_egp']===109.2&&$calls===1&&$r['lines'][0]['routing_provider_verified']&&$r['lines'][0]['distance_evidence']==='google_routes_road_network_traffic_unaware','actual numerical calculator uses Google road metrics once');
ck(count($payload['intermediates'])===1&&$payload['intermediates'][0]['location']['latLng']['latitude']===29&&$payload['origin']['location']['latLng']['latitude']===30&&$payload['destination']['location']['latLng']['latitude']===28,'ordered native waypoints sent to provider');
$r=$run([],'2027-01-01');ck($calls===1&&$r['total_selected_company_cost_egp']===109.2,'same request reuses unchanged geometry');
$r=$run(['km'=>10,'drive_min'=>20],'2027-01-01');ck($calls===1&&$r['total_selected_company_cost_egp']===80.0&&$r['lines'][0]['distance_evidence']==='operator_manual_unverified'&&!$r['lines'][0]['routing_provider_verified'],'manual pair stays unverified and avoids provider');
ck(is_wp_error($run(['km'=>10],'2027-01-01'))&&$calls===1,'partial manual pair fails without request');
$meta[60]['property_map']='29.1,32';$r=$run([],'2027-01-01');ck($calls===2&&$r['total_selected_company_cost_egp']===109.2,'changed intermediate coordinates invalidate request memo');
$meta[60]['property_map']='address only';ck($run([],'2027-01-01')->get_error_code()==='transport_bridge_line_1_google_routes_segment_coordinates_missing'&&$calls===2,'missing intermediate coordinates fail without request');
$meta[60]['property_map']='29.2,32';$http=429;ck($run([],'2027-01-01')->get_error_code()==='transport_bridge_line_1_google_routes_quota_exceeded'&&$calls===3,'quota failure does not fabricate cost');
$http=200;$r=$run([],'2027-01-01');ck($calls===4&&$r['total_selected_company_cost_egp']===109.2,'failed response not memoized');
$allowed=false;ck(is_wp_error($g::segment_route(10,$input))&&$calls===4,'pricing permission required before network');
$allowed=true;
require $base.'transport-package-workflow.php';
$workflow=MAD4B_Transport_Package_Workflow_V1::class;
$routing=MAD4B_Transport_Tour_Rate_Routing_V1::class;
$stage=['key'=>'pickup','label'=>'Station to hotel','day_offset'=>0,'origin_term_id'=>1,'destination_term_id'=>2,'service_kind'=>'transfer','pickup_point_type'=>'rail_station','pickup_point_ref_id'=>62,'dropoff_point_type'=>'hotel','dropoff_point_ref_id'=>61];
$beforeCalls=$calls;
$r=$workflow::candidates($stage,'en','2026-12-12');ck(is_array($r)&&count($r['draft_eligible'])===1&&$r['draft_eligible'][0]['geographic_sector']['input']['route_line_id']===50&&$r['draft_eligible'][0]['vehicle_price_sources']['h1']['preferred_source']==='fixed_route','stage discovers exact sector and dated fixed cost without Google');
$meta[51]['route_points_v1']=$meta[50]['route_points_v1'];$meta[10]['trans_route_line_ids_v1']=['50','51'];
$r=$workflow::candidates($stage,'en','2026-12-12');ck(count($r['draft_eligible'])===2&&$r['draft_eligible'][0]['source_key']!==$r['draft_eligible'][1]['source_key'],'two matching lines remain distinct choices');
ck($r['draft_eligible'][1]['vehicle_price_sources']['h1']['preferred_source']==='distance_time'&&$calls===$beforeCalls,'alternative line has model without inheriting fixed cost or making request');
$reversed=array_replace($stage,['pickup_point_type'=>'hotel','pickup_point_ref_id'=>61,'dropoff_point_type'=>'rail_station','dropoff_point_ref_id'=>62,'origin_term_id'=>2,'destination_term_id'=>1]);ck(!$workflow::candidates($reversed,'en','2026-12-12')['draft_eligible'],'reverse geographic stage excluded');
$partial=$stage;unset($partial['dropoff_point_ref_id']);ck($workflow::candidates($partial,'en')->get_error_code()==='transport_stage_exact_point_pair_required','partial reference does not fall back to city route');
$method=new ReflectionMethod($workflow,'canonical_stages');$selected=$stage+['transport_ids'=>[10]];$validated=$method->invoke(null,[$selected],'stages','en','2026-12-12');ck(is_array($validated)&&$validated['stages'][0]['pickup_point_ref_id']===62&&count($validated['joins']['pickup']['sector_options'][10])===2,'draft stage retains native point fields and both choices');
$check=new ReflectionMethod($workflow,'checked_lines');$selectedLine=$input+['stage_key'=>'pickup'];ck(is_array($check->invoke(null,[$selectedLine],$validated['joins'],[10],'2026-12-12')),'save validation accepts explicitly selected matching sector');
$generic=$selectedLine;unset($generic['route_line_id'],$generic['route_from_point'],$generic['route_to_point']);ck($check->invoke(null,[$generic],$validated['joins'],[10],'2026-12-12')->get_error_code()==='transport_package_cost_exact_sector_required','save rejects generic city cost for exact stage');
ck($check->invoke(null,[],$validated['joins'],[10],'2026-12-12')->get_error_code()==='transport_package_cost_exact_sector_required','save requires exact cost input');
$meta[41]=$meta[40];$meta[41]['trans_route_line_id_v1']='';$meta[41]['trans_route_sector_points_v1']=[];$meta[41]['trans_geographic_price_scope_v1']='destination_scope';$meta[41]['trans_cost_amount']='500';$rate_ids=[40,41];
$r=$workflow::candidates($stage,'en','2026-12-12');ck(count($r['draft_eligible'])===2&&$r['draft_eligible'][0]['vehicle_price_sources']['h1']['native_fixed_rate']['rate_id']===40&&$r['draft_eligible'][1]['vehicle_price_sources']['h1']['native_fixed_rate']['geographic_price_scope']==='destination_scope'&&$calls===$beforeCalls,'package discovery uses same exact-first inheritance policy without network');
$r=$run(['route_line_id'=>51]);ck($r['total_selected_company_cost_egp']===1000.0&&$r['lines'][0]['geographic_price_scope']==='destination_scope'&&$calls===$beforeCalls,'inherited fixed rate avoids actual calculator and provider request');

class MAD4B_Guide_Service_Composition_V1 {static function guide(...$a){return $GLOBALS["guideCostFixture"]??new WP_Error("fixture_guide_not_available");}static function source($tour,$program){return ['source_kind'=>'post','source_id'=>$tour,'days'=>['first'=>['number'=>1],'second'=>['number'=>2]],'source_hash'=>$GLOBALS['fixtureItineraryHash']??'fixture-itinerary'];}static function saved($source){return $GLOBALS['fixtureGuideDayRecord']??new WP_Error('fixture_guide_day_record_missing');}}
function get_ancestors($id,$tax,$type){return $GLOBALS["fixtureDestinationAncestors"][$id]??[];}
function add_filter(...$a){if($a[0]==='mad4b/package-cost-receipt/verify-authority')$GLOBALS['commercialVerifier']=$a[1];if($a[0]==='mad4b_scp_remote_operation_catalog')$GLOBALS['fixtureRatePlanCatalogFilter']=$a[1];}
require dirname(__DIR__,3).'/wp-content/plugins/mad4b-commerce/modules/commerce/native-package-commercial/mad4b-package-transport-needs-v2.php';
$needs=MAD4B_Package_Transport_Needs_V2::class;$terms['package_levels'][90]=new WP_Term(90,'gold-package');
$meta[70]['itinerary_item']=['first'=>['title'=>'Arrival','mad4b_transport_need_v1'=>'none'],'second'=>['title'=>'Transfer','mad4b_transport_need_v1'=>'required','mad4b_transport_from_term_v1'=>1,'mad4b_transport_to_term_v1'=>2,'mad4b_transport_mode_v1'=>'road','mad4b_transport_service_v1'=>'transfer']];
$meta[41]['valid_from']='2026-12-13';$meta[41]['valid_to']='2026-12-13';
$r=$needs::hint([],['kind'=>'tour','parent_id'=>70],['package_term_id'=>90,'valid_from'=>'2026-12-12']);$preview=$r['transport_need_resolution_v2'];$day=$preview['days'][1];
ck($day['service_date']==='2026-12-13'&&$day['eligible'][0]['native_fixed_cost_reference']['rate_id']===41&&$day['eligible'][0]['route_cost_estimate_egp']===500.0,'generator hook discovers native dated rate using itinerary day offset');
ck($preview['date_basis']==='single_start_date_preview_not_full_rate_window'&&!$preview['commercial_cost_approved']&&!$day['eligible'][0]['quantity_verified'],'sample date unit cost remains advisory');
$r=$needs::inspect(70,90,0,'2026-12-13');ck($r['days'][1]['service_date']==='2026-12-14'&&$r['days'][1]['eligible'][0]['native_fixed_cost_reference']===null&&$r['days'][1]['eligible'][0]['selected_price_source']==='distance_time','later trip date reselects model rather than expired fixed rate');
$r=$needs::inspect(70,90);ck($r['days'][1]['eligible'][0]['native_fixed_cost_reference']===null,'undated generator does not claim seasonal fixed price');
$meta[20]['related_tour_id']=70;$meta[20]['related_package_term_id']=90;$meta[20]['tour_rate_start_date']=(string)strtotime('2026-12-12 UTC');$r=$needs::ratePreview(20);ck($r['days'][1]['service_date']==='2026-12-13'&&$r['days'][1]['eligible'][0]['route_cost_estimate_egp']===500.0,'existing rate preview uses native saved start date');
ck($calls===$beforeCalls,'generator discovery does not consume Google quota');

require dirname(__DIR__,3).'/wp-content/plugins/mad4b-platform/modules/infra/mad4b-pdf-vehicle-capacity-policy-v1.php';
require dirname(__DIR__,3).'/wp-content/plugins/mad4b-commerce/modules/commerce/mad4b-transport-request-party-context-v1.php';
$party=['adults'=>5,'children'=>1,'infants'=>1,'large_bags'=>11];
$quoteParty=static fn($party,$date='2026-12-12')=>$c::evaluate(['context'=>'planning','travel_date'=>$date,'lines'=>[$input],'party_scenario'=>$party]);
$r=$quoteParty($party);ck(is_array($r)&&$r['lines'][0]['quantity_vehicles']===3&&$r['total_selected_company_cost_egp']===2550.0,'luggage capacity drives fixed cost quantity');
ck($r['lines'][0]['capacity_planning']['verified_party_total']===null&&$r['lines'][0]['capacity_planning']['required_child_and_infant_seats']===2&&!$r['commercial_quantity_authorized'],'scenario never masquerades as verified booking and infants count');
$r=$quoteParty(array_replace($party,['large_bags'=>null]));ck($r['lines'][0]['quantity_vehicles']===2&&$r['total_selected_company_cost_egp']===1700.0&&$r['lines'][0]['capacity_planning']['luggage_input_status']==='missing_not_assumed_zero','unknown luggage is not zero; passenger minimum remains estimate');
$r=$quoteParty($party,'2027-01-01');ck(is_array($r)&&$r['lines'][0]['quantity_vehicles']===3&&$r['total_selected_company_cost_egp']===163.8,'actual distance time calculator multiplies derived vehicles once');
ck(is_wp_error($quoteParty(['adults'=>5,'children'=>1])),'missing infant count rejected');
ck(is_wp_error($quoteParty(array_replace($party,['adults'=>600]))),'vehicle count beyond existing twenty limit rejected');
ck(is_wp_error($quoteParty(array_replace($party,['large_bags'=>-1]))),'negative luggage rejected');
function is_user_logged_in(){return $GLOBALS['request_logged_in'];}
class CapacityAclFixture {static function hasPermission($permission,$form){return $GLOBALS['request_acl']&&$form===6;}}
class CapacityRequestFixture {static function submissionContext($form,$id){return ['source_id'=>$GLOBALS['request_tour'],'data'=>['no_of_adults'=>5,'no_of_children'=>1,'no_of_infants'=>1]];}}
class_alias(CapacityAclFixture::class,'FluentForm\\App\\Modules\\Acl\\Acl');class_alias(CapacityRequestFixture::class,'Commerce\\Composition\\RequestAdvancePayments');
$request_logged_in=true;$request_acl=true;$request_tour=70;
$meta[20]['related_transportations_id']=[10];$savedLine=$input+['stage_key'=>'pickup'];$meta[20]['_mad4b_transport_component_cost_inputs_v1']=[$savedLine];
$verifiedRequest=['context'=>'package','tour_rate_id'=>20,'travel_date'=>'2026-12-12','lines'=>[$savedLine],'party_reference'=>['kind'=>'fluent_form6','id'=>123,'large_bags'=>11]];
$r=$c::evaluate($verifiedRequest);ck(is_array($r)&&$r['quantity_basis']==='verified_request_capacity_planning'&&$r['lines'][0]['capacity_planning']['verified_party_total']===7&&$r['total_selected_company_cost_egp']===2550.0,'original request resolver supplies scoped verified passenger count');
$request_acl=false;ck($c::evaluate($verifiedRequest)->get_error_code()==='transport_form6_scope_denied','original form ACL enforced');$request_acl=true;
$request_tour=71;ck($c::evaluate($verifiedRequest)->get_error_code()==='transport_request_tour_mismatch','request from another tour rejected');$request_tour=70;
ck($c::evaluate($verifiedRequest+['party_scenario'=>$party])->get_error_code()==='transport_bridge_party_source_ambiguous','two party sources cannot be combined');
function metadata_exists($type,$id,$key){return array_key_exists($key,$GLOBALS['meta'][$id]??[]);}
require dirname(__DIR__,3).(($argv[1]??'')==='native'?'/wp-content/plugins/mad4b-commerce/modules/commerce/native-package-commercial/':'/wp-content/mu-plugins/').'mad4b-package-commercial-cost-preflight-v1.php';
$pre=MAD4B_Package_Commercial_Cost_Preflight_V1::class;
$hotel=['start_date'=>'2026-12-12','adults'=>5,'children'=>1,'infants'=>1];
$r=$pre::transportReference(70,90,20,$hotel,11);ck($r['cost_egp']===2550.0&&$r['lines'][0]['quantity_vehicles']===3&&$r['saved_selection_coverage_verified']&&!$r['whole_itinerary_covered'],'saved transport preview uses same hotel occupancy, not historic retail');
ck($pre::transportReference(71,90,20,$hotel,11)['status']==='transport_rate_scope_mismatch','unrelated tour rejected');
ck($pre::transportReference(70,91,20,$hotel,11)['status']==='transport_rate_scope_mismatch','unrelated tier rejected');
ck($pre::transportReference(70,90,0,$hotel)['cost_egp']===null,'no implicit rate selection');
$x=$pre::referenceSubtotals(['preliminary_hotel_reference_subtotals_by_currency'=>['USD'=>500.0]],$r);ck($x['by_currency']['USD']['partial_cost_reference_subtotal']===500.0&&$x['by_currency']['EGP']['partial_cost_reference_subtotal']===2550.0&&$x['complete_package_cost']===null&&!$x['margin_applied'],'mixed currencies kept separate and no full price');
$x=$pre::referenceSubtotals(['preliminary_hotel_reference_subtotals_by_currency'=>['EGP'=>1000.0]],$r);ck($x['by_currency']['EGP']['partial_cost_reference_subtotal']===3550.0,'same currency raw cost references combined once');
$meta[20]['transport_selection_mode']='stages';$meta[20]['_mad4b_transport_stages_v1']=[$stage+['transport_ids'=>[10]],array_replace($stage,['key'=>'second-pickup','transport_ids'=>[10]])];
ck($pre::transportReference(70,90,20,$hotel,11)['status']==='transport_package_saved_cost_coverage_incomplete','incomplete saved stage selections rejected');
$meta[20]['transport_selection_mode']='simple';unset($meta[20]['_mad4b_transport_stages_v1']);$meta[20]['_mad4b_transport_component_cost_inputs_v1']=[];
ck($pre::transportReference(70,90,20,$hotel,11)['status']==='transport_package_saved_cost_inputs_required','no saved cost inputs remain unknown');
require dirname(__DIR__,3).(($argv[1]??'')==='native'?'/wp-content/plugins/mad4b-commerce/modules/commerce/native-package-commercial/':'/wp-content/mu-plugins/').'mad4b-generic-cost-composition-v1.php';
$generic=MAD4B_Generic_Cost_Composition_V1::class;
$meta[20]['_mad4b_transport_component_cost_inputs_v1']=[$savedLine];
$tr=$pre::transportReference(70,90,20,$hotel,11);
$ledger=['stages'=>[['stage_key'=>'stay','reference_cost'=>100,'currency'=>'USD']],'native_guide_cost_references'=>['priced_language_options'=>[['language_id'=>99,'internal_cost'=>2500,'currency'=>'EGP'],['language_id'=>98,'internal_cost'=>3000,'currency'=>'EGP']]],'selected_transport_cost_reference'=>$tr,'missing_groups'=>['extras_cost_missing']];
$ctx=$generic::context(['date'=>'2026-12-12','currency'=>'EGP','adults'=>5,'children'=>1,'infants'=>1,'guide_language_id'=>99,'guides'=>2]);
$fx=['base'=>'USD','rates'=>['EGP'=>50],'fetched_at'=>gmdate('c')];
$v=$generic::native($ledger,$ctx,$fx,false);
ck($v['converted_reference_subtotal_minor']===1255000&&count($v['lines'])===3&&$v['profit_preview']===null&&$v['commercial_total_minor']===null,'original FX composition combines extended accommodation transport and selected guide once');
ck($v['source_subtotals_minor']===['EGP'=>755000,'USD'=>10000],'source currency subtotals preserved');
$v=$generic::native($ledger,$ctx,null,false);ck($v['unpriced_line_count']===1&&$v['converted_reference_subtotal_minor']===755000&&in_array('native_line_fx_or_amount_missing',$v['blockers'],true),'missing FX cannot invent conversion');
$v=$generic::native($ledger,array_replace($ctx,['adults'=>6]),$fx,false);ck(count($v['lines'])===2&&in_array('selected_transport_scope_or_occupancy_unverified',$v['blockers'],true),'different occupancy rejects saved transport reference');
$v=$generic::native($ledger,array_replace($ctx,['date'=>'2026-12-13']),$fx,false);ck(count($v['lines'])===2,'different trip date rejects transport reference');
$bad=$ledger;$bad['selected_transport_cost_reference']['lines'][]=$bad['selected_transport_cost_reference']['lines'][0];$v=$generic::native($bad,$ctx,$fx,false);ck(count($v['lines'])===2&&in_array('selected_transport_line_total_mismatch',$v['blockers'],true),'duplicate transport component not added');
$v=$generic::native($ledger,array_replace($ctx,['guide_language_id'=>null]),$fx,false);ck(count($v['lines'])===2&&in_array('guide_language_selection_required',$v['blockers'],true),'guide language alternatives not aggregated');

function get_current_user_id(){return 1;}function get_current_blog_id(){return 1;}function get_user_meta(...$a){return '';}function admin_url($v){return '/wp-admin/'.$v;}function term_exists($id,$tax){return $id;}
class MAD4B_Package_Components_Editor_Context_V1{static function canonical($id){return $id;}}
class MAD4B_Cost_Source_Registry_V1{static function types(array $native):array{return $native;}static function mappings(){return $GLOBALS['registryMappings']??[];}static function rows(...$a){return $GLOBALS['registryRows']??[];}}
require dirname(__DIR__,3).(($argv[1]??'')==='native'?'/wp-content/plugins/mad4b-commerce/modules/commerce/native-package-commercial/':'/wp-content/mu-plugins/').'mad4b-entrance-source-rates-v1.php';
require dirname(__DIR__,3).(($argv[1]??'')==='native'?'/wp-content/plugins/mad4b-commerce/modules/commerce/native-package-commercial/':'/wp-content/mu-plugins/').'mad4b-daily-cost-components-v1.php';
$dailyClass=MAD4B_Daily_Cost_Components_V1::class;
$baseFee=['fee_key'=>'adult','amount'=>'10','currency'=>'USD','basis'=>'per_person','visitor_category'=>'adult','market_scope'=>'foreign','valid_from'=>'2026-12-13','valid_to'=>'2026-12-13','review_status'=>'reviewed_reference','evidence_ref'=>'fixture:admission','coverage'=>'admission_only'];
$meta[80]['_mad4b_entrance_source_rates_v1']=['source_id'=>80,'kind'=>'attraction','rows'=>[$baseFee,array_replace($baseFee,['fee_key'=>'child','visitor_category'=>'child','amount'=>'5']),array_replace($baseFee,['fee_key'=>'infant','visitor_category'=>'infant','amount'=>'0'])]];
$dailyRow=['day_key'=>'second','component_key'=>'museum','component_type'=>'tickets','label'=>'Museum entry','requirement'=>'required','inclusion'=>'included','source_type'=>'attraction','source_ref'=>80];
$meta[70]['_mad4b_daily_cost_components_v1']=['program:0'=>['source_hash'=>'fixture-itinerary','revision'=>1,'rows'=>[$dailyRow]]];
$dailyOptions=$ctx+['nationality'=>'US'];$daily=$dailyClass::inspect(70,$dailyOptions,['snapshot'=>$fx]);
ck(is_array($daily)&&$daily['fresh']&&$daily['rows'][0]['entrance_source']['dated_reference']['reference_total_minor']===275000,'actual admission resolver uses shared FX and date and all visitor categories');
$combined=$ledger+['daily_component_cost_review'=>$daily];$v=$generic::native($combined,$ctx,$fx,false);
ck($v['converted_reference_subtotal_minor']===1530000&&$v['included_daily_admission_keys']===['museum']&&count($v['lines'])===6&&$v['profit_preview']===null,'required admission appended once, including reviewed zero infant cost');
$duplicate=$daily;$duplicate['rows'][]=array_replace($duplicate['rows'][0],['component_key'=>'museum_again']);$v=$generic::native($ledger+['daily_component_cost_review'=>$duplicate],$ctx,$fx,false);ck($v['converted_reference_subtotal_minor']===1255000&&in_array('museum:duplicate_admission_scope',$v['blockers'],true),'duplicate attraction and day excluded together');
$optional=$daily;$optional['rows'][0]['inclusion']='extra';$v=$generic::native($ledger+['daily_component_cost_review'=>$optional],$ctx,$fx,false);ck($v['converted_reference_subtotal_minor']===1255000&&!$v['included_daily_admission_keys'],'optional extra not included');
$stale=$daily;$stale['fresh']=false;$v=$generic::native($ledger+['daily_component_cost_review'=>$stale],$ctx,$fx,false);ck($v['converted_reference_subtotal_minor']===1255000&&in_array('daily_itinerary_review_missing_or_stale',$v['blockers'],true),'stale itinerary reference excluded');
$badDate=$daily;$badDate['rows'][0]['entrance_source']['dated_reference']['service_date']='2026-12-12';$v=$generic::native($ledger+['daily_component_cost_review'=>$badDate],$ctx,$fx,false);ck($v['converted_reference_subtotal_minor']===1255000,'wrong service date excluded');
$bundle=$daily;$bundle['rows'][0]['source_type']='activity';$v=$generic::native($ledger+['daily_component_cost_review'=>$bundle],$ctx,$fx,false);ck($v['converted_reference_subtotal_minor']===1255000&&in_array('museum:cross_provider_cost_scope_review_required',$v['blockers'],true),'activity bundle cannot double count native costs');
$nativeRow=$daily;$nativeRow['rows'][0]['component_type']='transportation';$v=$generic::native($ledger+['daily_component_cost_review'=>$nativeRow],$ctx,$fx,false);ck($v['converted_reference_subtotal_minor']===1255000,'native daily transport delegated and not duplicated');
$daily=$dailyClass::inspect(70,$dailyOptions,['snapshot'=>null]);ck($daily['rows'][0]['state']==='entrance_fx_or_amount_missing','explicit absent shared FX does not use another snapshot');
$daily=$dailyClass::inspect(70,$ctx,['snapshot'=>$fx]);ck($daily['rows'][0]['state']==='entrance_context_required','missing nationality remains unknown');
$v=$generic::native($combined,array_replace($ctx,['adults'=>6]),$fx,false);ck(!$v['included_daily_admission_keys']&&in_array('daily_cost_context_mismatch',$v['blockers'],true),'daily reference cannot be reused for another party');
$v=$generic::native($combined,$ctx,array_replace($fx,['rates'=>['EGP'=>51]]),false);ck(!$v['included_daily_admission_keys']&&in_array('daily_cost_fx_snapshot_mismatch',$v['blockers'],true),'different FX snapshot cannot reuse converted admission');

// Dynamic standalone operational references: explicit row scope, same native context.
$mapping=['kind'=>'post_type','slug'=>'operational-services','amount_field'=>'supplier_cost','basis'=>'per_item','quantity_source'=>'fixed','fixed_quantity'=>2,'role'=>'unverified_cost_reference','source_provider'=>'','repeater_field'=>''];
$registryMappings=['service'=>$mapping];$registryRows=[['source'=>'registry:service','status'=>'reverify','value'=>['entity_kind'=>'post_type','entity_type'=>'operational-services','entity_id'=>84,'row_key'=>null,'amount'=>'200','currency'=>'EGP','basis'=>'per_item','mapping'=>$mapping,'issue'=>null]]];
$service=['day_key'=>'first','component_key'=>'meet','component_type'=>'registry:service','label'=>'Independent operational service','source_ref'=>84,'quantity_source'=>'fixed','quantity_override'=>2,'native_overlap_review'=>'standalone_supplier_reference'];
$meta[70]['_mad4b_daily_cost_components_v1']['program:0']['rows']=[$dailyRow,$service];
$daily=$dailyClass::inspect(70,$dailyOptions,['snapshot'=>$fx]);$v=$generic::native($ledger+['daily_component_cost_review'=>$daily],$ctx,$fx,false);
ck($v['converted_reference_subtotal_minor']===1570000&&$v['included_daily_component_keys']===['museum','meet']&&$v['included_daily_admission_keys']===['museum'],'standalone registry service joins admission and native costs once');
$legacy=$service;unset($legacy['native_overlap_review']);$meta[70]['_mad4b_daily_cost_components_v1']['program:0']['rows']=[$dailyRow,$legacy];$daily=$dailyClass::inspect(70,$dailyOptions,['snapshot'=>$fx]);$v=$generic::native($ledger+['daily_component_cost_review'=>$daily],$ctx,$fx,false);ck($v['converted_reference_subtotal_minor']===1530000&&in_array('meet:standalone_cost_scope_review_required',$v['blockers'],true),'old reference not automatically included');
$meta[70]['_mad4b_daily_cost_components_v1']['program:0']['rows']=[$dailyRow,$service,array_replace($service,['component_key'=>'duplicate'])];$daily=$dailyClass::inspect(70,$dailyOptions,['snapshot'=>$fx]);$v=$generic::native($ledger+['daily_component_cost_review'=>$daily],$ctx,$fx,false);ck($v['converted_reference_subtotal_minor']===1530000&&in_array('meet:duplicate_daily_source_scope',$v['blockers'],true),'duplicate underlying source in one day excludes both');
$meta[70]['_mad4b_daily_cost_components_v1']['program:0']['rows']=[$dailyRow,$service,array_replace($service,['component_key'=>'next_meet','day_key'=>'second'])];$daily=$dailyClass::inspect(70,$dailyOptions,['snapshot'=>$fx]);$v=$generic::native($ledger+['daily_component_cost_review'=>$daily],$ctx,$fx,false);ck($v['converted_reference_subtotal_minor']===1610000,'distinct days allow repeated independent service');
$meta[70]['_mad4b_daily_cost_components_v1']['program:0']['rows']=[$dailyRow,$service];$statuses[84]='draft';$daily=$dailyClass::inspect(70,$dailyOptions,['snapshot'=>$fx]);$v=$generic::native($ledger+['daily_component_cost_review'=>$daily],$ctx,$fx,false);ck($v['converted_reference_subtotal_minor']===1530000&&in_array('meet:standalone_source_not_eligible',$v['blockers'],true),'draft registry post excluded');$statuses[84]='publish';
$daily=$dailyClass::inspect(70,$dailyOptions,['snapshot'=>$fx]);$daily['rows'][1]['registry_reference']['amount_field']='start_price';$v=$generic::native($ledger+['daily_component_cost_review'=>$daily],$ctx,$fx,false);ck($v['converted_reference_subtotal_minor']===1530000,'known selling field cannot be admitted');
$daily=$dailyClass::inspect(70,$dailyOptions,['snapshot'=>$fx]);$daily['rows'][1]['registry_reference']['source_type']='transportations';$v=$generic::native($ledger+['daily_component_cost_review'=>$daily],$ctx,$fx,false);ck($v['converted_reference_subtotal_minor']===1530000,'native transport owner cannot be duplicated through registry alias');
$daily=$dailyClass::inspect(70,$dailyOptions,['snapshot'=>$fx]);$daily['rows'][1]['reference_line']['target_total_minor']=1;$v=$generic::native($ledger+['daily_component_cost_review'=>$daily],$ctx,$fx,false);ck($v['converted_reference_subtotal_minor']===1530000&&in_array('meet:daily_reference_total_mismatch',$v['blockers'],true),'reference arithmetic rechecked before merge');
ck(is_wp_error($dailyClass::normalize(array_replace($dailyRow,['native_overlap_review'=>'standalone_supplier_reference']),['days'=>['second'=>true]])),'standalone review not accepted for non-registry row');
// Match the re-priced saved route to the declared itinerary, not merely the saved stage list.
$meta[20]['_mad4b_transport_component_cost_inputs_v1']=[array_replace($savedLine,['day_offset'=>1])];
$tr=$pre::transportReference(70,90,20,$hotel,11);$demand=$needs::inspect(70,90,0,'2026-12-12');
// Fixture lacks country ancestors; explicitly supply the known same-country classification for the pure matching test.
$demand['days'][1]['boundary']['scope']='country';
$v=$needs::coverage($demand,$tr);ck($v['declared_requirements_covered']&&$v['matched_count']===1&&$v['required_count']===1&&!$v['commercially_approved'],'actual saved cost and itinerary candidates match one required transfer');
$wrong=$tr;$wrong['selected_route_inputs'][0]['from_term_id']=2;$v=$needs::coverage($demand,$wrong);ck(!$v['declared_requirements_covered']&&$v['matched_count']===0,'different directional endpoints not covered');
$wrong=$tr;$wrong['lines'][0]['service_date']='2026-12-12';ck(!$needs::coverage($demand,$wrong)['declared_requirements_covered'],'wrong execution day not covered');
$wrong=$tr;$wrong['lines'][0]['vehicle']='bus';ck(!$needs::coverage($demand,$wrong)['declared_requirements_covered'],'vehicle not in tier candidates not covered');
$wrong=$demand;$wrong['days'][]=array_replace($wrong['days'][1],['day_key'=>'second-other']);$v=$needs::coverage($wrong,$tr);ck(!$v['declared_requirements_covered']&&$v['matched_count']===0&&$v['required_count']===2,'one cost cannot satisfy two indistinguishable required legs');
$wrong=$tr;$wrong['selected_route_inputs'][]=array_replace($wrong['selected_route_inputs'][0],['stage_key'=>'alternate']);$wrong['lines'][]=array_replace($wrong['lines'][0],['stage_key'=>'alternate']);$v=$needs::coverage($demand,$wrong);ck(!$v['declared_requirements_covered']&&count($v['unmatched_saved_stages'])===2,'two indistinguishable saved costs require review');
$wrong=$demand;$wrong['days'][0]['need']='review';ck(!$needs::coverage($wrong,$tr)['declared_requirements_covered'],'unreviewed itinerary need prevents complete declared coverage');
$wrong=$demand;$wrong['days'][1]['boundary']['scope']='unknown';ck(!$needs::coverage($wrong,$tr)['declared_requirements_covered'],'unknown geographic boundary not treated as qualified coverage');
$none=$demand;$none['days'][1]['need']='none';$v=$needs::coverage($none,[]);ck($v['declared_requirements_covered']&&$v['required_count']===0,'explicit no transport days require no cost');
ck(!$needs::coverage($none,$tr)['declared_requirements_covered'],'unrequested saved transport cost remains unmapped');

require dirname(__DIR__,3).'/wp-content/plugins/mad4b-platform/modules/infra/mad4b-property-cruise-runs-v1.php';
require dirname(__DIR__,3).'/wp-content/plugins/mad4b-commerce/modules/commerce/mad4b-cruise-price-source-fallback-v1.php';
require dirname(__DIR__,3).(($argv[1]??'')==='native'?'/wp-content/plugins/mad4b-commerce/modules/commerce/native-package-commercial/':'/wp-content/mu-plugins/').'mad4b-package-stage-sourcing-v1.php';
require dirname(__DIR__,3).(($argv[1]??'')==='native'?'/wp-content/plugins/mad4b-commerce/modules/commerce/native-package-commercial/':'/wp-content/mu-plugins/').'mad4b-transport-start-price-roles-v1.php';
function wp_strip_all_tags($s){return strip_tags($s);}function get_page_by_path(...$a){return null;}define('OBJECT','OBJECT');
function shared_product_price_source_policy($kind){return ['direct'=>50,'rate'=>100];}
function shared_product_resolve_price_sources($candidates,$kind){if(!$candidates)return new WP_Error('native_price_source_missing');$key=array_key_first($candidates);return ['source'=>$key,'policy'=>['direct'=>50,'rate'=>100]]+$candidates[$key];}
$cruiseClass=MAD4B_Cruise_Price_Source_Fallback_V1::class;$trainClass=MAD4B_Transport_Start_Price_Roles_V1::class;
$terms['programs'][95]=new WP_Term(95,'aswan-luxor');$termMeta[95]['program_itinerary']=[[],[],[],[]];
$meta[64]['_mad4b_direct_cost_v1']=['contract'=>'mad4b.private-direct-acquisition-cost.v1','amount'=>'50','currency'=>'USD','price_unit'=>'per_person_night'];
$cruiseStage=['stage_key'=>'nile','lodging_kind'=>'cruise','nights'=>3,'source_day_start'=>2];
$cruiseBinding=$cruiseStage+['selected_vessel_id'=>64,'cruise_program'=>['program_term_id_en'=>95,'route_from'=>'aswan','route_to'=>'luxor','source_first_and_last_days_direction_checked'=>true]];
$adultHotel=['start_date'=>'2026-12-12','currency'=>'EGP','adults'=>2,'children'=>0,'infants'=>0,'rooms'=>1];
$cruisePreview=static function($stage,$binding,$party)use($pre,$cruiseClass){$cruiseClass::resetCache();return $pre::nonHotelReference(70,90,$stage,$binding,$party);};
$v=$cruisePreview($cruiseStage,$cruiseBinding,$adultHotel);ck($v['reference_cost']==300&&$v['currency']==='USD'&&$v['quantity']===6&&$v['service_date']==='2026-12-13'&&!$v['schedule_confirmed']&&!$v['commercially_approved'],'cruise original direct acquisition cost extends adult nights without implying sailing inventory');
$cruiseLedger=['stages'=>[['stage_key'=>'stay','reference_cost'=>100,'currency'=>'USD'],['stage_key'=>'nile','reference_cost'=>$v['reference_cost'],'currency'=>$v['currency'],'pricing_property_id'=>64]]];$v=$generic::native($cruiseLedger,$generic::context($adultHotel+['date'=>'2026-12-12']),$fx,false);ck($v['converted_reference_subtotal_minor']===2000000&&count($v['lines'])===2,'cruise extended cost enters existing FX composition once');
ck($cruisePreview($cruiseStage,$cruiseBinding,array_replace($adultHotel,['children'=>1]))['reference_cost']===null,'mixed party cabin policy not assumed');
ck($cruisePreview(array_replace($cruiseStage,['nights'=>4]),$cruiseBinding,$adultHotel)['status']==='cruise_program_duration_mismatch','native program duration must match stage');
$meta[64]['_mad4b_direct_cost_v1']['price_unit']='per_cabin_night';ck($cruisePreview($cruiseStage,$cruiseBinding,$adultHotel)['status']==='cruise_explicit_cabin_or_trip_basis_required','hotel room count never substituted for cabin count');
unset($meta[64]['_mad4b_direct_cost_v1']);$meta[64]+=['prop_start_price'=>'50','prop_base_currency'=>'USD','prop_direct_price_unit'=>'per_person_night'];ck($cruisePreview($cruiseStage,$cruiseBinding,$adultHotel)['status']==='cruise_explicit_acquisition_cost_missing','public selling amount never becomes cruise cost');
$trainFixture=true;$meta[70]['itinerary_item']['second']['title']='Sleeper train to Aswan from Cairo';
$meta[52]['route_points_v1']=[['kind'=>'station','ref_id'=>62],['kind'=>'station','ref_id'=>63]];
$meta[11]=['trans_train_line_id'=>52,'trans_use_in_tour_rate_generation'=>'1','trans_train_number'=>'86','trans_train_stops'=>[['station_id'=>62,'sort_num'=>1,'time'=>'20:00'],['station_id'=>63,'sort_num'=>2,'time'=>'08:00']],'trans_start_price'=>'100','trans_base_currency'=>'USD','trans_unit_type'=>'per_person',$trainClass::KEY=>'cost_reference_only'];
$trainStage=['stage_key'=>'rail','lodging_kind'=>'sleeper_train','nights'=>1,'source_day_start'=>2];$trainBinding=$trainStage+['selected_train_id'=>11,'selected_train_cabin_class'=>'Standard'];
$v=$pre::nonHotelReference(70,90,$trainStage,$trainBinding,$adultHotel);ck($v['status']==='sleeper_train_dated_segment_cost_required'&&$v['segment']['boarding_station_id']===62&&$v['segment']['arrival_station_id']===63&&$v['planning_unit_reference']['amount']===100.0&&$v['reference_cost']===null,'train original route and planning cost shown without extending generic fare');
$meta[11][$trainClass::KEY]='indicative_only';$v=$pre::nonHotelReference(70,90,$trainStage,$trainBinding,$adultHotel);ck($v['planning_unit_reference']['amount']===null&&$v['reference_cost']===null,'train selling reference excluded from cost');
$meta[11]['trans_train_stops'][0]['sort_num']=3;ck($pre::nonHotelReference(70,90,$trainStage,$trainBinding,$adultHotel)['status']==='sleeper_train_segment_review_required','reverse train segment rejected');

$meta[11]['trans_train_stops'][0]['sort_num']=1;
$railRate=['source_post_id'=>11,'trans_route_line_id_v1'=>52,'trans_route_sector_points_v1'=>[['kind'=>'station','ref_id'=>62],['kind'=>'station','ref_id'=>63]],'trans_from_term_id'=>1,'trans_to_term_id'=>2,'trans_rail_cabin_class_v1'=>'Standard','valid_from'=>'2026-12-13','valid_to'=>'2026-12-13','stop_sale'=>'0','trans_review_status'=>'validated','trans_price_role'=>'cost','pricing_type'=>'person','trans_inventory_model'=>'ticket','trans_route_pattern'=>'point_to_point','trans_service_kind'=>'intercity_transfer','currency'=>'USD','trans_cost_amount'=>'90'];
$meta[42]=$railRate;$rate_ids=[42];
$v=$pre::nonHotelReference(70,90,$trainStage,$trainBinding,$adultHotel);ck($v['status']==='rail_dated_sector_cost_reference_only'&&$v['reference_cost']===180&&$v['rate_id']===42&&$v['quantity']===2&&!$v['commercially_approved'],'exact linked rail station sector and cabin class dated cost extends once');
$railLedger=['stages'=>[['stage_key'=>'rail','reference_cost'=>$v['reference_cost'],'currency'=>$v['currency']]]];$v=$generic::native($railLedger,$generic::context($adultHotel+['date'=>'2026-12-12']),$fx,false);ck($v['converted_reference_subtotal_minor']===900000,'rail source total converted once in original composition');
$meta[42]['trans_rail_cabin_class_v1']='Elite';ck($pre::nonHotelReference(70,90,$trainStage,$trainBinding,$adultHotel)['reference_cost']===null,'different cabin class cannot inherit fare');$meta[42]=$railRate;
$meta[42]['valid_to']='2026-12-12';ck($pre::nonHotelReference(70,90,$trainStage,$trainBinding,$adultHotel)['reference_cost']===null,'expired rail rate not selected');$meta[42]=$railRate;
$meta[42]['trans_route_sector_points_v1']=array_reverse($railRate['trans_route_sector_points_v1']);ck($pre::nonHotelReference(70,90,$trainStage,$trainBinding,$adultHotel)['reference_cost']===null,'reversed rate sector not selected');$meta[42]=$railRate;
$meta[42]['trans_route_sector_points_v1']=[];$meta[42]['trans_geographic_price_scope_v1']='destination_scope';ck($pre::nonHotelReference(70,90,$trainStage,$trainBinding,$adultHotel)['reference_cost']===null,'general destination price not inherited into rail sector');$meta[42]=$railRate;
$meta[42]['trans_price_role']='selling';ck($pre::nonHotelReference(70,90,$trainStage,$trainBinding,$adultHotel)['reference_cost']===null,'rail retail not treated as cost');$meta[42]=$railRate;
$meta[42]['stop_sale']='1';ck($pre::nonHotelReference(70,90,$trainStage,$trainBinding,$adultHotel)['status']==='rail_rate_stop_sale','rail stop sale respected');$meta[42]=$railRate;
$meta[43]=$railRate;$rate_ids=[42,43];ck($pre::nonHotelReference(70,90,$trainStage,$trainBinding,$adultHotel)['status']==='rail_rate_choice_required','ambiguous matching rail rates require review');$rate_ids=[42];
ck($pre::nonHotelReference(70,90,$trainStage,$trainBinding,array_replace($adultHotel,['children'=>1]))['status']==='rail_party_cabin_policy_required','mixed party requires fare and occupancy policy');
$meta[42]['pricing_type']='cabin';$meta[42]['trans_inventory_model']='cabin';ck($pre::nonHotelReference(70,90,$trainStage,$trainBinding,$adultHotel)['reference_cost']===null,'cabin fare not multiplied by hotel room count');$meta[42]=$railRate;
$meta[11]['trans_train_line_id']=53;$meta[53]['route_points_v1']=array_reverse($meta[52]['route_points_v1']);ck($pre::nonHotelReference(70,90,$trainStage,$trainBinding,$adultHotel)['status']==='rail_sector_not_linked','unlinked or reverse line cannot supply sector');

require dirname(__DIR__,3).'/wp-content/plugins/accommodation-booking-core/includes/099-entity-map.php';
require dirname(__DIR__,3).'/wp-content/plugins/accommodation-booking-core/includes/104-accommodation-shadow-quote.php';
class CabinFixtureDb {public $prefix='wp_';function prepare($query,...$args){return $query;}function get_var($query){if(str_contains($query,'GET_LOCK'))return $GLOBALS['fixtureDailyLockBusy']??false?0:1;if(str_contains($query,'RELEASE_LOCK'))return 1;return $GLOBALS['cabinRelation']??1;}}
$wpdb=new CabinFixtureDb();
$a=$generic::adultUnitAllocation(5,2,3);ck($a['assignments']===[['adults'=>3,'children'=>0],['adults'=>2,'children'=>0]]&&!$a['uniform_occupancy']&&!$a['inventory_verified'],'native occupancy validator balances five adults over two units');
ck(is_wp_error($generic::adultUnitAllocation(5,2,2)),'native per-unit capacity enforced');
ck(is_wp_error($generic::adultUnitAllocation(2,3,2)),'empty cabins not inferred');
$a=$generic::adultUnitAllocation(4,2,2);ck($a['uniform_occupancy']&&$a['unit_count']===2,'uniform hotel double cohort uses same placement');
$meta[65]=['_mad4b_direct_cost_v1'=>['contract'=>'mad4b.private-direct-acquisition-cost.v1','amount'=>'70','currency'=>'USD','price_unit'=>'per_cabin_night'],'unit_max_occupancy'=>'3'];
$cb=$cruiseBinding+['selected_cabin_unit_id'=>65];$party=array_replace($adultHotel,['adults'=>5,'rooms'=>3,'cruise_cabins'=>2]);
$v=$cruisePreview($cruiseStage,$cb,$party);ck($v['reference_cost']==420&&$v['quantity']===6&&$v['price_unit']==='per_cabin_night'&&$v['unit_allocation']['unit_count']===2,'cruise cabin nights use explicit cabin count independent of hotel rooms');
$meta[65]['unit_max_occupancy']='2';ck($cruisePreview($cruiseStage,$cb,$party)['reference_cost']===null,'cruise overcapacity denied');$meta[65]['unit_max_occupancy']='3';
$cabinRelation=0;ck($cruisePreview($cruiseStage,$cb,$party)['reference_cost']===null,'unrelated cruise cabin rejected');$cabinRelation=1;
$noCabins=$party;unset($noCabins['cruise_cabins']);ck($cruisePreview($cruiseStage,$cb,$noCabins)['reference_cost']===null,'no hotel room fallback for cruise cabins');
$meta[11]['trans_train_line_id']=52;$meta[42]=array_replace($railRate,['pricing_type'=>'cabin','trans_inventory_model'=>'cabin','trans_rail_cabin_max_adults_v1'=>'2','trans_cost_amount'=>'140']);$rate_ids=[42];
$railParty=array_replace($adultHotel,['adults'=>3,'rooms'=>1,'rail_cabins'=>2]);$v=$pre::nonHotelReference(70,90,$trainStage,$trainBinding,$railParty);ck($v['reference_cost']==280&&$v['quantity']===2&&$v['price_unit']==='per_cabin_trip'&&$v['unit_allocation']['assignments'][1]['adults']===1,'rail cabin fare uses explicit cabins with native allocation');
ck($pre::nonHotelReference(70,90,$trainStage,$trainBinding,array_replace($railParty,['rail_cabins'=>1]))['reference_cost']===null,'rail overcapacity denied');
unset($meta[42]['trans_rail_cabin_max_adults_v1']);ck($pre::nonHotelReference(70,90,$trainStage,$trainBinding,$railParty)['reference_cost']===null,'rail capacity must originate in rate');
$meta[42]['trans_rail_cabin_max_adults_v1']='2';$meta[43]=$railRate;$rate_ids=[42,43];ck($pre::nonHotelReference(70,90,$trainStage,$trainBinding,$railParty)['status']==='rail_rate_choice_required','person and cabin rates not blended');

function is_admin(){return false;}
require dirname(__DIR__,3).'/wp-content/plugins/mad4b-age-occupancy-registry/mad4b-age-occupancy-registry.php';
$agePolicy=['bands'=>[['id'=>'infant','min_age'=>0,'max_age'=>1.99,'price_factor'=>0,'count_in_capacity'=>false],['id'=>'child','min_age'=>2,'max_age'=>11.99,'price_factor'=>0.5,'count_in_capacity'=>true]],'age_pricing_enabled'=>true];
$ageScenario=['service_date'=>'2026-12-13','assignments'=>[['adults'=>2,'child_ages'=>[7],'infant_ages'=>[1]]]];
$mixed=array_replace($adultHotel,['children'=>1,'infants'=>1,'cruise_cabins'=>1,'cruise_age_allocation'=>$ageScenario]);
$meta[65]['unit_max_occupancy']='3';$meta[65]['_mad4b_direct_cost_v1']['source_reference']='fixture documented cabin acquisition';
$v=$cruisePreview($cruiseStage,$cb,$mixed);ck($v['status']==='cruise_minor_acquisition_cost_policy_required'&&$v['unit_allocation']['capacity_children']===[1]&&$v['reference_cost']===null,'native age capacity does not import selling price factors into acquisition cost');
$meta[65]['_mad4b_direct_cost_v1']['minor_cost_treatment']='included_in_unit_cost';
$v=$cruisePreview($cruiseStage,$cb,$mixed);ck($v['reference_cost']==210&&$v['quantity']===3&&$v['unit_allocation']['capacity_children']===[1]&&!$v['commercially_approved'],'explicit unit acquisition inclusion enables mixed cabin cost once');
$meta[65]['_mad4b_direct_cost_v1']['source_reference']='';ck($cruisePreview($cruiseStage,$cb,$mixed)['reference_cost']===null,'minor inclusion requires documented source reference');$meta[65]['_mad4b_direct_cost_v1']['source_reference']='fixture documented cabin acquisition';
$wrong=$mixed;$wrong['cruise_age_allocation']['service_date']='2026-12-12';ck($cruisePreview($cruiseStage,$cb,$wrong)['status']==='stay_age_service_context_required','age evidence cannot be reused for a different sailing date');
$wrong=$mixed;$wrong['cruise_age_allocation']['assignments'][0]['infant_ages']=[];ck($cruisePreview($cruiseStage,$cb,$wrong)['status']==='stay_age_count_mismatch','missing infant age rejected');
$meta[65]['unit_max_occupancy']='2';ck($cruisePreview($cruiseStage,$cb,$mixed)['status']==='stay_room_capacity_exceeded','effective age occupancy still enforces unit capacity');$meta[65]['unit_max_occupancy']='3';
$meta[65]['_mad4b_age_occupancy_policy_v1']=['bands'=>array_replace($agePolicy['bands'],[0=>array_replace($agePolicy['bands'][0],['count_in_capacity'=>true])])];ck($cruisePreview($cruiseStage,$cb,$mixed)['status']==='stay_room_capacity_exceeded','unit policy override takes precedence');unset($meta[65]['_mad4b_age_occupancy_policy_v1']);
$agePolicy=[];ck($cruisePreview($cruiseStage,$cb,$mixed)['status']==='stay_age_policy_unconfigured','missing age policy remains unpriced');

$agePolicy=['bands'=>[['id'=>'infant','min_age'=>0,'max_age'=>1.99,'price_factor'=>0,'count_in_capacity'=>false],['id'=>'child','min_age'=>2,'max_age'=>11.99,'price_factor'=>0.5,'count_in_capacity'=>true]],'age_pricing_enabled'=>true];
$wrong=$mixed;$wrong['cruise_age_allocation']['assignments'][0]['infant_ages']=[7];ck($cruisePreview($cruiseStage,$cb,$wrong)['status']==='stay_age_category_scope_review_required','older child cannot be labelled infant to obtain capacity exemption');
$wrong=$mixed;$wrong['cruise_age_allocation']['assignments'][0]['adults']=1;ck($cruisePreview($cruiseStage,$cb,$wrong)['reference_cost']===null,'all adult assignments must reconcile');
// Shared mixed-age validator for independent hotel/rail stage allocations.
$meta[65]['_mad4b_direct_cost_v1']['price_unit']='per_room_night';
$h=$generic::familyRoomReference(64,65,$mixed,1,3,'2026-12-13',$ageScenario);ck(is_array($h)&&$h['reference_cost']==210&&!$h['date_coverage_verified']&&!$h['meal_plan_verified'],'family hotel room direct cost remains undated acquisition reference');
$hotelStage=['stage_key'=>'family-hotel','lodging_kind'=>'hotel','nights'=>3];$hotelBinding=['stage_key'=>'family-hotel','selected_property_id'=>64,'bookable_unit_ids'=>[65]];
$hp=['currency'=>'USD','start_date'=>'2026-12-12','stages'=>[['stage_key'=>'family-hotel','kind'=>'hotel','nights'=>3,'pricing_property_id'=>64,'selected_unit_id'=>65,'family_room_reference'=>$h]]];
$j=$pre::join([$hotelStage],$hp,[$hotelBinding]);ck($j['stages'][0]['reference_cost']==210&&$j['hotel_costed_stage_count']===0&&$j['preliminary_hotel_reference_subtotal']===null,'family direct reference joins without claiming dated hotel coverage');
$familyCtx=$generic::context($mixed+['date'=>'2026-12-12']);$v=$generic::native($j,$familyCtx,$fx,false);ck($v['converted_reference_subtotal_minor']===1050000,'family room direct reference converted once');
$bad=$hotelBinding;$bad['bookable_unit_ids']=[60];ck($pre::join([$hotelStage],$hp,[$bad])['stages'][0]['reference_cost']===null,'family cost must match saved unit');
$meta[65]['_mad4b_direct_cost_v1']['minor_cost_treatment']='unconfigured';ck(is_wp_error($generic::familyRoomReference(64,65,$mixed,1,3,'2026-12-13',$ageScenario)),'hotel minor inclusion never inferred');$meta[65]['_mad4b_direct_cost_v1']['minor_cost_treatment']='included_in_unit_cost';
$cabinRelation=0;ck(is_wp_error($generic::familyRoomReference(64,65,$mixed,1,3,'2026-12-13',$ageScenario)),'family hotel unit relationship required');$cabinRelation=1;
$rate_ids=[42];$meta[42]=array_replace($railRate,['pricing_type'=>'cabin','trans_inventory_model'=>'cabin','trans_rail_cabin_max_adults_v1'=>'2','trans_rail_cabin_max_occupancy_v1'=>'3','trans_rail_minor_cost_treatment_v1'=>'included_in_unit_cost','trans_source_row_key'=>'fixture:family-rail','trans_cost_amount'=>'140']);
$railMixed=array_replace($adultHotel,['children'=>1,'infants'=>1,'rail_cabins'=>1,'rail_age_allocation'=>$ageScenario]);
$v=$pre::nonHotelReference(70,90,$trainStage,$trainBinding,$railMixed);ck($v['reference_cost']==140&&$v['quantity']===1&&$v['unit_allocation']['capacity_children']===[1],'mixed rail cabin price once using explicit total capacity and included minors');
$meta[42]['trans_rail_cabin_max_occupancy_v1']='2';ck($pre::nonHotelReference(70,90,$trainStage,$trainBinding,$railMixed)['reference_cost']===null,'rail total capacity enforced');$meta[42]['trans_rail_cabin_max_occupancy_v1']='3';
$meta[42]['trans_source_row_key']='';ck($pre::nonHotelReference(70,90,$trainStage,$trainBinding,$railMixed)['reference_cost']===null,'rail minor fare inclusion requires source reference');$meta[42]['trans_source_row_key']='fixture:family-rail';
$meta[42]['trans_rail_minor_cost_treatment_v1']='unconfigured';ck($pre::nonHotelReference(70,90,$trainStage,$trainBinding,$railMixed)['reference_cost']===null,'rail inclusion policy required');$meta[42]['trans_rail_minor_cost_treatment_v1']='included_in_unit_cost';
$meta[42]=$railRate;ck($pre::nonHotelReference(70,90,$trainStage,$trainBinding,$railMixed)['reference_cost']===null,'adult seat fare not used for mixed party');

$v=$generic::native($j,array_replace($familyCtx,['adults'=>3]),$fx,false);ck(!$v['lines']&&in_array('family-hotel:family_room_context_mismatch',$v['blockers'],true),'family room references cannot be reused for another party');

// Supplier acquisition factors are deliberately different from retail factors.
$supplierPolicy=['valid_from'=>'2026-12-13','valid_to'=>'2026-12-15','bands'=>[['category'=>'child','min_age'=>2,'max_age'=>11.99,'factor_bps'=>7500],['category'=>'infant','min_age'=>0,'max_age'=>1.99,'factor_bps'=>0]]];
$meta[65]['_mad4b_direct_cost_v1']=array_replace($meta[65]['_mad4b_direct_cost_v1'],['amount'=>'70','price_unit'=>'per_person_night','minor_cost_treatment'=>'supplier_age_factors','minor_age_cost_policy'=>$supplierPolicy]);
$v=$cruisePreview($cruiseStage,$cb,$mixed);ck($v['reference_cost']==577.5&&$v['adult_equivalent_bps']===27500&&$v['minor_cost_factors'][0]['factor_bps']===7500,'cruise supplier cost factors independent of retail 50 percent');
$h=$generic::familyRoomReference(64,65,$mixed,1,3,'2026-12-13',$ageScenario);ck($h['reference_cost']==577.5&&$h['source_total_minor']===57750,'hotel uses same weighted source cost and exact rounding');
$meta[65]['_mad4b_direct_cost_v1']['minor_age_cost_policy']['valid_to']='2026-12-14';ck($cruisePreview($cruiseStage,$cb,$mixed)['status']==='supplier_age_cost_date_uncovered','supplier window covers every night');
$meta[65]['_mad4b_direct_cost_v1']['minor_age_cost_policy']=$supplierPolicy;
$meta[65]['_mad4b_direct_cost_v1']['minor_age_cost_policy']['bands'][0]['min_age']=8;ck($cruisePreview($cruiseStage,$cb,$mixed)['status']==='supplier_age_cost_band_missing','age gap is not silently free');
$meta[65]['_mad4b_direct_cost_v1']['minor_age_cost_policy']=$supplierPolicy;
$bad=$supplierPolicy;$bad['bands'][]=['category'=>'child','min_age'=>7,'max_age'=>9,'factor_bps'=>10000];ck(is_wp_error($generic::supplierAgePolicy($bad)),'overlapping supplier bands rejected');
$bad=$supplierPolicy;$bad['bands'][0]['factor_bps']=-1;ck(is_wp_error($generic::supplierAgePolicy($bad)),'negative factor rejected');
$bad=$supplierPolicy;$bad['bands'][0]['factor_bps']='7500';ck(is_wp_error($generic::supplierAgePolicy($bad)),'factor type must be explicit integer');
$bad=$supplierPolicy;$bad['valid_from']='2026-02-30';ck(is_wp_error($generic::supplierAgePolicy($bad)),'invalid calendar date rejected');
$meta[65]['_mad4b_direct_cost_v1']['minor_age_cost_policy']['bands'][0]['factor_bps']=10000;$v=$cruisePreview($cruiseStage,$cb,$mixed);ck($v['reference_cost']==630,'full adult child cost permitted when supplier states it');
$meta[65]['_mad4b_direct_cost_v1']['minor_age_cost_policy']['bands'][0]['factor_bps']=0;$v=$cruisePreview($cruiseStage,$cb,$mixed);ck($v['reference_cost']==420,'explicit free child cost permitted');

$meta[42]=array_replace($railRate,['trans_rail_cabin_max_adults_v1'=>'2','trans_rail_cabin_max_occupancy_v1'=>'3','trans_rail_minor_cost_treatment_v1'=>'supplier_age_factors','trans_rail_minor_age_cost_policy_v1'=>json_encode($supplierPolicy),'trans_source_row_key'=>'fixture:rail-age','trans_cost_amount'=>'90']);$rate_ids=[42];
$v=$pre::nonHotelReference(70,90,$trainStage,$trainBinding,$railMixed);ck($v['reference_cost']==247.5&&$v['adult_equivalent_bps']===27500&&$v['rate_id']===42,'rail exact dated adult-based fare uses original supplier factor math');
$meta[42]['trans_rail_minor_age_cost_policy_v1']=json_encode(array_replace($supplierPolicy,['valid_to'=>'2026-12-12']));ck($pre::nonHotelReference(70,90,$trainStage,$trainBinding,$railMixed)['reference_cost']===null,'expired rail minor fare policy not substituted');
$meta[42]['trans_rail_minor_age_cost_policy_v1']=json_encode($supplierPolicy);$meta[42]['trans_rail_cabin_max_occupancy_v1']='2';ck($pre::nonHotelReference(70,90,$trainStage,$trainBinding,$railMixed)['reference_cost']===null,'rail age fare cannot bypass cabin capacity');

$allocation=$generic::mixedStayAllocation(64,65,0,$mixed,1,3,'2026-12-13',$ageScenario);$wrongScenario=$ageScenario;$wrongScenario['assignments'][0]['child_ages']=[8];
ck(is_wp_error($generic::supplierAgeCost($meta[65]['_mad4b_direct_cost_v1'],$mixed,$allocation,$wrongScenario,3,'2026-12-13')),'weighted cost bound to exact validated age allocation');

// Original global profit arithmetic and Woo tax API boundary, no pricing approval.
class MAD4B_Company_Policy_Registry_V2 {private static array $providers=[];static function register_provider($id,$definition){self::$providers[$id]=$definition;return true;}static function providers(){return self::$providers;}static function state(){return ['revision'=>1,'rules'=>$GLOBALS['profitRules']];}static function pricing(...$a){return [];}static function resolve(...$a){return ['values'=>['mode'=>'unambiguous_only'],'receipt'=>null];}}
require dirname(__DIR__,3).(($argv[1]??'')==='native'?'/wp-content/plugins/mad4b-commerce/modules/commerce/native-package-commercial/':'/wp-content/mu-plugins/').'mad4b-company-global-profit-v1.php';
$profitRules=[['policy_id'=>'pricing.company.profit','scope'=>'company','scope_id'=>0,'state'=>'active','id'=>'fixture','revision'=>1,'values'=>['method'=>'target_margin_percent','percent'=>25]]];
function wc_tax_enabled(){return $GLOBALS['taxEnabled'];}function wc_get_price_decimals(){return 2;}
class WC_Tax {static function get_base_tax_rates($class){return $GLOBALS['taxRates'];}static function calc_tax($net,$rates,$inclusive){if($inclusive)throw new RuntimeException('tax basis wrong');$out=[];foreach($rates as $id=>$rate)$out[$id]=$net*(float)$rate['rate']/100;return $out;}}
$taxEnabled=true;$taxRates=[1=>['rate'=>'14.0000','compound'=>'no']];
$preview=['converted_reference_subtotal_minor'=>1200000,'unpriced_line_count'=>2];
$v=$generic::financialIllustration($preview,$ctx,true);ck($v['net_minor']===1600000&&$v['profit_minor']===400000&&$v['tax_minor']===224000&&$v['gross_minor']===1824000&&!$v['rate_generation_ready'],'company target margin applied once then explicit Woo base tax preview');
$v=$generic::financialIllustration($preview,$ctx);ck($v['tax_minor']===null&&$v['gross_minor']===null&&$v['tax_status']==='not_requested','tax scenario not silently assumed');
$profitRules[0]['values']['method']='markup_percent';$v=$generic::financialIllustration($preview,$ctx,true);ck($v['net_minor']===1500000&&$v['profit_minor']===300000&&$v['tax_minor']===210000,'original markup method distinct from target margin');
$taxRates=[];$v=$generic::financialIllustration($preview,$ctx,true);ck($v['tax_minor']===null&&$v['tax_status']==='woocommerce_base_standard_rates_missing','missing Woo rates not assumed 14 or zero');
$taxEnabled=false;$v=$generic::financialIllustration($preview,$ctx,true);ck($v['tax_status']==='woocommerce_tax_disabled'&&$v['gross_minor']===null,'disabled Woo tax not treated as exemption');$taxEnabled=true;
$profitRules[]=$profitRules[0];$v=$generic::financialIllustration($preview,$ctx,true);ck($v['net_minor']===null&&$v['status']==='company_profit_policy_unavailable','ambiguous company policies fail closed');array_pop($profitRules);
$noServices=['stages'=>[['stage_key'=>'stay','reference_cost'=>100,'currency'=>'USD']],'selected_transport_cost_reference'=>['status'=>'transport_rate_selection_required'],'transport_itinerary_coverage'=>['declared_requirements_covered'=>true,'required_count'=>0,'matched_count'=>0],'native_guide_cost_references'=>['zero_cost_reference'=>['tier'=>'not_required','cost'=>0,'cost_fingerprint'=>'fixture']]];
$v=$generic::native($noServices,$ctx,$fx,false);ck($v['guide_reference_state']==='not_required'&&!in_array('selected_transport_scope_or_occupancy_unverified',$v['blockers'],true)&&count($v['lines'])===1,'explicit no guide or transfers removes artificial cost gaps');
$coverage=$generic::coverageSummary($noServices,$v);ck($coverage['groups']['guide']['state']==='explicitly_not_required'&&$coverage['groups']['stay_stages']['costed']===1&&$coverage['groups']['daily_services']['state']==='coverage_unverified'&&$coverage['complete_package_cost_minor']===null,'reference coverage separated from commercial completeness');
$noServices['transport_itinerary_coverage']['declared_requirements_covered']=false;unset($noServices['native_guide_cost_references']['zero_cost_reference']);$v=$generic::native($noServices,$ctx,$fx,false);ck($v['guide_reference_state']==='unpriced'&&in_array('selected_transport_scope_or_occupancy_unverified',$v['blockers'],true),'missing evidence remains unresolved, not zero');
// Existing approved-price consumer, never an issuer. Fixture represents independent provider result.
require dirname(__DIR__,3).'/wp-content/plugins/mad4b-commerce/legacy-mu-tree/shared-product-core/pricing/rate-planner.php';
$rp=MAD4B_Rate_Planner::class;$profitRules[0]['values']['method']='target_margin_percent';
$w=['from'=>'2026-12-12','to'=>'2026-12-12','season_id'=>0];$sr=['ready'=>true,'applies'=>true,'blockers'=>[],'source_digest'=>str_repeat('a',64)];$cp=['status'=>'resolved','digest'=>str_repeat('b',64)];
$receipt=['contract'=>'mad4b.package-approved-price-composition.v1','origin'=>home_url('/'),'tour_id'=>70,'package_id'=>90,'valid_from'=>$w['from'],'valid_to'=>$w['to'],'season_id'=>0,'source_digest'=>$sr['source_digest'],'commerce_policy_digest'=>$cp['digest'],'profit_policy_sha256'=>hash('sha256',wp_json_encode(MAD4B_Company_Global_Profit_V1::current())),'cost_receipts_verified'=>true,'profit_policy_verified'=>true,'complete_component_coverage'=>true,'commercial_fx_verified'=>true,'tax_policy_verified'=>true,'price_basis'=>'net_exclusive_tax','approval_ref'=>'fixture:independent-provider','currency'=>'USD','amount'=>'400.00','factors'=>['single'=>'1.5000','double'=>'1.0000','triple'=>'0.9000'],'occupancy_costs'=>['single'=>['adults'=>1,'children'=>0,'infants'=>0,'total_cost_minor'=>45000,'composition_sha256'=>str_repeat('c',64)],'double'=>['adults'=>2,'children'=>0,'infants'=>0,'total_cost_minor'=>60000,'composition_sha256'=>str_repeat('d',64)],'triple'=>['adults'=>3,'children'=>0,'infants'=>0,'total_cost_minor'=>81000,'composition_sha256'=>str_repeat('e',64)]]];
$v=$rp::approvedPackagePrice($receipt,70,90,$w,$sr,$cp);ck(is_array($v)&&$v['net_person_minor']===['single'=>60000,'double'=>40000,'triple'=>36000],'native approved contract validates independent occupancy totals and exact factors');
ck(is_wp_error($rp::approvedPackagePrice(null,70,90,$w,$sr,$cp)),'missing original approval provider remains proposal');
$bad=$receipt;$bad['origin']='https://another.invalid/';ck(is_wp_error($rp::approvedPackagePrice($bad,70,90,$w,$sr,$cp)),'cross company receipt rejected');
$bad=$receipt;$bad['valid_to']='2026-12-13';ck(is_wp_error($rp::approvedPackagePrice($bad,70,90,$w,$sr,$cp)),'wrong season window rejected');
$bad=$receipt;$bad['complete_component_coverage']=false;ck(is_wp_error($rp::approvedPackagePrice($bad,70,90,$w,$sr,$cp)),'partial coverage never approved');
$bad=$receipt;$bad['commercial_fx_verified']=false;ck(is_wp_error($rp::approvedPackagePrice($bad,70,90,$w,$sr,$cp)),'public FX not commercial authority');
$bad=$receipt;$bad['tax_policy_verified']=false;ck(is_wp_error($rp::approvedPackagePrice($bad,70,90,$w,$sr,$cp)),'unverified tax policy rejected');
$bad=$receipt;$bad['factors']['single']='1.0000';ck(is_wp_error($rp::approvedPackagePrice($bad,70,90,$w,$sr,$cp)),'retail factors cannot override calculated net');
$bad=$receipt;$bad['occupancy_costs']['single']['composition_sha256']=$receipt['occupancy_costs']['double']['composition_sha256'];ck(is_wp_error($rp::approvedPackagePrice($bad,70,90,$w,$sr,$cp)),'one occupancy proof cannot stand in for two scenarios');
$profitRules[0]['values']['percent']=20;ck(is_wp_error($rp::approvedPackagePrice($receipt,70,90,$w,$sr,$cp)),'changed global profit invalidates receipt');$profitRules[0]['values']['percent']=25;
$bad=$receipt;$bad['occupancy_costs']['single']['total_cost_minor']=45001;ck(is_wp_error($rp::approvedPackagePrice($bad,70,90,$w,$sr,$cp)),'native factor precision loss explicitly rejected');
$bad=$sr;$bad['ready']=false;ck(is_wp_error($rp::approvedPackagePrice($receipt,70,90,$w,$bad,$cp)),'original stage guard remains required');

$bad=$receipt;$bad['source_digest']=str_repeat('f',64);ck(is_wp_error($rp::approvedPackagePrice($bad,70,90,$w,$sr,$cp)),'changed native stage digest rejects old receipt');
$bad=$receipt;$bad['commerce_policy_digest']=str_repeat('f',64);ck(is_wp_error($rp::approvedPackagePrice($bad,70,90,$w,$sr,$cp)),'changed commerce policy rejects old receipt');
$bad=$receipt;$bad['cost_receipts_verified']='true';ck(is_wp_error($rp::approvedPackagePrice($bad,70,90,$w,$sr,$cp)),'truthy string cannot satisfy verified boolean');

// Readback of native stage receipts, exact source geometry and occupancy.
function has_filter($tag){return false;}function wp_parse_url($url,$part){return parse_url($url,$part);}
require dirname(__DIR__,3).(($argv[1]??'')==='native'?'/wp-content/plugins/mad4b-commerce/modules/commerce/native-package-commercial/':'/wp-content/mu-plugins/').'mad4b-package-cost-receipt-gate-v1.php';
require dirname(__DIR__,3).(($argv[1]??'')==='native'?'/wp-content/plugins/mad4b-commerce/modules/commerce/native-package-commercial/':'/wp-content/mu-plugins/').'mad4b-package-company-self-supplier-v1.php';
require dirname(__DIR__,3).(($argv[1]??'')==='native'?'/wp-content/plugins/mad4b-commerce/modules/commerce/native-package-commercial/':'/wp-content/mu-plugins/').'mad4b-package-supplier-admission-v1.php';
$admission=MAD4B_Package_Supplier_Admission_V1::class;
$plan=['tour_days'=>3,'tour_nights'=>2,'stages'=>[['stage_key'=>'hotel-1','lodging_kind'=>'hotel','source_day_start'=>1,'nights'=>2]]];
$binding=$plan['stages'][0]+['selected_property_id'=>64,'bookable_unit_ids'=>[65],'supplier_cost_receipt'=>['occupancy'=>['adults'=>2,'children'=>0,'infants'=>0]]];
$links=['schema'=>'mad4b.package-stay-unit-program-bindings.v1','tour_id'=>70,'source_plan_sha256'=>hash('sha256',wp_json_encode($plan,JSON_UNESCAPED_SLASHES|JSON_UNESCAPED_UNICODE)),'bindings'=>[$binding]];
ck($admission::sourceStages(70,$plan,$links)===[ $binding ],'original exact stage binding matches source geometry');
$bad=$links;$bad['source_plan_sha256']=str_repeat('0',64);ck(is_wp_error($admission::sourceStages(70,$plan,$bad)),'stale binding rejected');
$bad=$links;$bad['bindings'][0]['nights']=1;ck(is_wp_error($admission::sourceStages(70,$plan,$bad)),'binding duration drift rejected');
$bad=$links;$bad['bindings'][]=$binding;ck(is_wp_error($admission::sourceStages(70,$plan,$bad)),'duplicate binding rejected');
$bad=$plan;$bad['tour_days']=4;$wrong=$links;$wrong['source_plan_sha256']=hash('sha256',wp_json_encode($bad,JSON_UNESCAPED_SLASHES|JSON_UNESCAPED_UNICODE));ck(is_wp_error($admission::sourceStages(70,$bad,$wrong)),'uncovered itinerary night rejected');
ck(!is_wp_error($admission::occupancyReceipt($binding,2,0,0))&&is_wp_error($admission::occupancyReceipt($binding,1,0,0)),'legacy receipt only for exact occupancy');
$binding['supplier_cost_receipts_by_occupancy']=['1:0:0'=>['occupancy'=>['adults'=>1,'children'=>0,'infants'=>0]],'3:0:0'=>['occupancy'=>['adults'=>3,'children'=>0,'infants'=>0]]];
ck(!is_wp_error($admission::occupancyReceipt($binding,3,0,0))&&is_wp_error($admission::occupancyReceipt($binding,3,1,0)),'distinct occupancy receipt selected without extrapolation');
$bad=$binding;$bad['supplier_cost_receipts_by_occupancy']['3:0:0']['occupancy']['adults']=2;ck(is_wp_error($admission::occupancyReceipt($bad,2,0,0)),'malformed collection cannot fall back to legacy');
$links['bindings']=[$binding];$meta[70]['_mad4b_package_accommodation_source_plan_v1']=$plan;$meta[70][$admission::LINK_META]=$links;
$v=$admission::inspect(70,'2026-12-12','EGP',2);ck(is_array($v)&&$v['components']['accommodation']['occupancy_receipt_presence']['recorded_by_cohort']===['single'=>1,'double'=>1,'triple'=>1]&&!$v['rate_generation_ready']&&in_array('supplier_receipt_authority_provider_missing',$v['blockers'],true)&&in_array('approved_price_composition_provider_missing',$v['blockers'],true),'presence all cohorts not authority or rate readiness');
ck(!$v['components']['accommodation']['stages'][0]['supplier_cost_receipt_qualified'],'recorded receipt without native authority remains unqualified');
require dirname(__DIR__,3).'/wp-content/plugins/mad4b-commerce/legacy-mu-tree/shared-product-core/pricing/package-stage-rate-guard-v1.php';
$guard=MAD4B_Package_Stage_Rate_Guard_V1::class;
$meta[11]['trans_train_line_id']=52;$meta[42]=$railRate;$rate_ids=[42];
$v=$guard::nonHotelStageReview(70,90,$trainStage,$trainBinding,'2026-12-12','2026-12-12');
ck($v['provider_available']&&count($v['cohorts'])===3&&$v['cohorts']['double']['reference_cost_available']&&!$v['cohorts']['double']['receipt_qualified']&&!$v['native_assignment_verified'],'rail provider detected; cost and receipt admission separate');
ck(in_array('double:stay_occupancy_receipt_missing',$v['blockers'],true),'actual missing receipt identified by cohort');
$v=$guard::nonHotelStageReview(70,90,$trainStage,$trainBinding,'2026-12-12','2026-12-14');ck($v['provider_available']&&!$v['cohorts']&&in_array('sleeper_train_departure_window_receipts_required',$v['blockers'],true),'single departure receipt cannot cover arbitrary season');
$wrong=$trainBinding;$wrong['selected_train_cabin_class']='Unknown';$v=$guard::nonHotelStageReview(70,90,$trainStage,$wrong,'2026-12-12','2026-12-12');ck(in_array('single:rail_cabin_class_required',$v['blockers'],true),'actual rail cost error projected');
$wrong=$trainBinding;$wrong['supplier_cost_receipts_by_occupancy']=['2:0:0'=>['occupancy'=>['adults'=>2,'children'=>0,'infants'=>0]]];$v=$guard::nonHotelStageReview(70,90,$trainStage,$wrong,'2026-12-12','2026-12-12');ck(in_array('double:receipt_signed_authority_unverified',$v['blockers'],true)&&!$v['commercially_approved'],'native receipt authority remains mandatory');
$cruiseClass::resetCache();$meta[64]['_mad4b_direct_cost_v1']=['contract'=>'mad4b.private-direct-acquisition-cost.v1','amount'=>'50','currency'=>'USD','price_unit'=>'per_person_night'];
$v=$guard::nonHotelStageReview(70,90,$cruiseStage,$cruiseBinding,'2026-12-12','2026-12-12');ck($v['provider_available']&&$v['cohorts']['single']['reference_cost_available']&&in_array('single:cruise_operator_schedule_unverified',$v['blockers'],true),'cruise cost reference distinguished from schedule and receipt');
$v=$guard::nonHotelAssignmentReview(70,90,$trainStage,$trainBinding,'2026-12-12','2026-12-12');ck(!$v['verified']&&$v['blocker']==='typed_assignment_native_provider_missing','actual guard fails closed without native typed provider');
require dirname(__DIR__,3).'/wp-content/plugins/booking-experience/includes/tour-stay-fields.php';require dirname(__DIR__,3).'/wp-content/plugins/booking-experience/includes/policy.php';
$v=$guard::nonHotelAssignmentReview(70,90,$trainStage,$trainBinding,'2026-12-12','2026-12-12');ck($v['verified']&&strlen($v['evidence_sha256'])===64,'actual guard and actual rail preflight share native assignment');
$cost=$guard::nonHotelStageReview(70,90,$trainStage,$trainBinding,'2026-12-12','2026-12-12');ck(!$cost['cohorts']['double']['receipt_qualified']&&in_array('double:stay_occupancy_receipt_missing',$cost['blockers'],true),'verified assignment does not clear receipt blocker');
$v=$guard::nonHotelAssignmentReview(70,90,$trainStage,$trainBinding,'2026-12-12','2026-12-13');ck(!$v['verified']&&$v['blocker']==='typed_assignment_exact_departure_required','assignment remains date scoped');
$terms['destinations'][3]=new WP_Term(3,'aswan');$cruiseBinding['selected_cabin_unit_id']=65;$cruiseBinding['cruise_program']['nights']=3;$cabinRelation=1;
$rc=MAD4B_Property_Cruise_Runs_V1::class;$run=['run_key'=>'asw-lux-3n','program_term_id'=>95,'origin_term_id'=>3,'destination_term_id'=>2,'status'=>'operator_confirmed','operator_reference'=>'fixture:operator','recurrence'=>'specific_date','fixed_date'=>'2026-12-13','departure_time'=>'12:00'];$meta[64][$rc::RUNS]=[$run];
$v=$guard::nonHotelAssignmentReview(70,90,$cruiseStage,$cruiseBinding,'2026-12-12','2026-12-12');ck($v['verified'],'actual guard uses confirmed original sailing and cabin relationship');$digest=$v['evidence_sha256'];
$meta[64][$rc::EXCEPTIONS]=[['run_key'=>'asw-lux-3n','date'=>'2026-12-13','action'=>'time_change','new_time'=>'15:00','source_ref'=>'fixture:change']];$v=$guard::nonHotelAssignmentReview(70,90,$cruiseStage,$cruiseBinding,'2026-12-12','2026-12-12');ck($v['verified']&&$v['evidence_sha256']!==$digest,'documented time change invalidates native assignment evidence');
$meta[64][$rc::EXCEPTIONS]=[['run_key'=>'asw-lux-3n','date'=>'2026-12-13','action'=>'cancel','source_ref'=>'fixture:cancel']];$v=$guard::nonHotelAssignmentReview(70,90,$cruiseStage,$cruiseBinding,'2026-12-12','2026-12-12');ck(!$v['verified'],'cancelled sailing rejected by actual guard');unset($meta[64][$rc::EXCEPTIONS]);
$cabinRelation=0;$v=$guard::nonHotelAssignmentReview(70,90,$cruiseStage,$cruiseBinding,'2026-12-12','2026-12-12');ck(!$v['verified']&&$v['blocker']==='typed_assignment_cruise_cabin_unverified','actual guard rejects unrelated cabin');

function get_post($id){return get_post_type($id)?(object)['ID'=>$id,'post_type'=>get_post_type($id),'post_status'=>get_post_status($id),'post_password'=>'']:null;}
function _prime_post_caches($ids,$terms,$meta){}
require dirname(__DIR__,3).(($argv[1]??'')==='native'?'/wp-content/plugins/mad4b-commerce/modules/commerce/native-package-commercial/':'/wp-content/mu-plugins/').'006-mad4b-accommodation-layered-pricing.php';
$hotelWindow=['valid'=>true,'start'=>'2026-12-01','end'=>'2026-12-31'];$terms['board-type'][96]=new WP_Term(96,'bb');
$meta[44]=['valid_from'=>'2026-12-01','valid_to'=>'2026-12-31','prop_related_property_id'=>60,'mad4b_rate_scope_v1'=>'property','currency'=>'USD','prop_price_unit'=>'per_person_night','prop_board_type'=>96,'stop_sale'=>'0','mad4b_rate_price_kind_v1'=>'cost','base_amount'=>'50.00'];
$hotelStage=['stage_key'=>'hotel-1','lodging_kind'=>'hotel','source_day_start'=>1,'nights'=>2];$hotelBinding=$hotelStage+['selected_property_id'=>60];
$receipt=['contract'=>'mad4b.supplier-cost-receipt.v1','status'=>'approved','kind'=>'hotel','basis'=>'per_person_night','tour_id'=>70,'stage_key'=>'hotel-1','currency'=>'USD','cost_minor'=>5000,'amount_role'=>'supplier_cost_not_retail','supplier_mode'=>'self','supplier_ref'=>'self','cost_method'=>'documented_actual','source_is_estimate'=>false,'source_document_sha256'=>str_repeat('a',64),'source_document_ref'=>'fixture:contract','source_document_kind'=>'contract','valid_from'=>'2026-12-01','valid_to'=>'2026-12-31','occupancy'=>['adults'=>2,'children'=>0,'infants'=>0],'property_id'=>60,'rate_id'=>44,'meal_plan'=>'BB','approval_ref'=>'fixture:review','availability'=>['status'=>'confirmed','service_date'=>'2026-12-12','available_quantity'=>2,'source_ref'=>'fixture:stock','checked_at'=>gmdate('c'),'expires_at'=>gmdate('c',time()+3600)]];
$hotelBinding['supplier_cost_receipt']=$receipt;
$v=$guard::hotelReceiptReview(70,$hotelStage,$hotelBinding,60,[],'2026-12-12','2026-12-12');ck(!$v['qualified']&&in_array('single:stay_occupancy_receipt_missing',$v['blockers'],true)&&in_array('triple:stay_occupancy_receipt_missing',$v['blockers'],true),'legacy double receipt never authorizes other occupancies');
ck($v['cohorts']['double']['blockers']===['receipt_signed_authority_unverified'],'otherwise consistent property rate still requires original receipt authority');
foreach([1,2,3] as $n)$hotelBinding['supplier_cost_receipts_by_occupancy'][$n.':0:0']=array_replace($receipt,['occupancy'=>['adults'=>$n,'children'=>0,'infants'=>0]]);
$v=$guard::hotelReceiptReview(70,$hotelStage,$hotelBinding,60,[],'2026-12-12','2026-12-12');ck(!$v['qualified']&&count($v['blockers'])===3&&count($v['cohorts'])===3,'all three approved-looking receipts remain unqualified without authority');
$hash=$v['cohorts']['double']['evidence_sha256'];$meta[44]['base_amount']='55.00';$v=$guard::hotelReceiptReview(70,$hotelStage,$hotelBinding,60,[],'2026-12-12','2026-12-12');ck($hash!==$v['cohorts']['double']['evidence_sha256'],'changed original cost rate invalidates cohort evidence');
$meta[44]['stop_sale']='1';$v=$guard::hotelReceiptReview(70,$hotelStage,$hotelBinding,60,[],'2026-12-12','2026-12-12');ck(in_array('double:stage_supplier_rate_not_verified',$v['blockers'],true),'stopped cost source still rejected');$meta[44]['stop_sale']='0';
$meta[44]['valid_to']='2026-12-12';$v=$guard::hotelReceiptReview(70,$hotelStage,$hotelBinding,60,[],'2026-12-12','2026-12-12');ck(in_array('double:stage_supplier_rate_period_uncovered',$v['blockers'],true),'source rate must cover all stage nights');$meta[44]['valid_to']='2026-12-31';
$v=$guard::hotelReceiptReview(70,$hotelStage,$hotelBinding,60,[],'2026-12-12','2026-12-13');ck(!$v['qualified']&&$v['blockers']===['stage_departure_window_receipts_required'],'exact stock receipt not extrapolated to season');
$hotelBinding['supplier_cost_receipts_by_occupancy']['1:0:0']['basis']='per_room_night';$v=$guard::hotelReceiptReview(70,$hotelStage,$hotelBinding,60,[],'2026-12-12','2026-12-12');ck(in_array('single:stage_receipt_rate_basis_mismatch',$v['blockers'],true),'receipt basis matches native source rate');
$dated=$hotelBinding;$d1=$receipt;$d2=$receipt;$d2['availability']['service_date']='2026-12-14';$d2['cost_minor']=6500;
$dated['supplier_cost_receipts_by_service_date']=['2026-12-12'=>['2:0:0'=>$d1],'2026-12-14'=>['2:0:0'=>$d2]];
ck($admission::occupancyReceipt($dated,2,0,0,'2026-12-12')['cost_minor']===5000&&$admission::occupancyReceipt($dated,2,0,0,'2026-12-14')['cost_minor']===6500,'exact dates retain separate cohort costs');
ck(is_wp_error($admission::occupancyReceipt($dated,2,0,0))&&is_wp_error($admission::occupancyReceipt($dated,2,0,0,'2026-12-13')),'dated collection never falls back to legacy or neighboring departure');
ck(is_wp_error($admission::occupancyReceipt($dated,1,0,0,'2026-12-12')),'dated collection never extrapolates another occupancy');
$bad=$dated;$bad['supplier_cost_receipts_by_service_date']['2026-12-14']['2:0:0']=$d1;ck($admission::occupancyReceipt($bad,2,0,0,'2026-12-12')->get_error_code()==='stay_dated_receipt_collection_invalid','mismatched stock service date invalidates malformed collection');
$bad=$dated;$bad['supplier_cost_receipts_by_service_date']['2026-02-30']=[];ck(is_wp_error($admission::occupancyReceipt($bad,2,0,0,'2026-12-12')),'invalid calendar date rejected');
$v=$guard::hotelReceiptReview(70,$hotelStage,$dated,60,[],'2026-12-14','2026-12-14');ck(in_array('stage_supplier_receipt_rate_value_mismatch',$v['cohorts']['double']['blockers'],true),'dated receipt with different amount remains unqualified');$meta[44]['base_amount']='65.00';$v=$guard::hotelReceiptReview(70,$hotelStage,$dated,60,[],'2026-12-14','2026-12-14');ck($v['cohorts']['double']['blockers']===['receipt_signed_authority_unverified']&&in_array('single:stay_dated_occupancy_receipt_missing',$v['blockers'],true),'hotel guard selects exact dated receipt and retains authority gate');
$railDated=$trainBinding;$railDated['supplier_cost_receipts_by_service_date']=['2026-12-13'=>['2:0:0'=>['occupancy'=>['adults'=>2,'children'=>0,'infants'=>0],'availability'=>['service_date'=>'2026-12-13']]]];
$v=$guard::nonHotelStageReview(70,90,$trainStage,$railDated,'2026-12-12','2026-12-12');ck(in_array('double:receipt_signed_authority_unverified',$v['blockers'],true)&&in_array('single:stay_dated_occupancy_receipt_missing',$v['blockers'],true),'rail guard selects by stage service date rather than tour start');
ck(is_wp_error($admission::occupancyReceipt(['supplier_cost_receipt'=>$d1],2,0,0,'2026-12-14')),'legacy receipt with explicit other date not counted for selected departure');

$legacyIntake=$hotelStage+['selected_property_id'=>60,'supplier_cost_receipt'=>$d1];
$candidate=$admission::receiptCollectionCandidate($legacyIntake,$d2,'2026-12-14');
ck(is_array($candidate)&&$candidate['supplier_cost_receipt']===$d1&&$admission::occupancyReceipt($candidate,2,0,0,'2026-12-12')===$d1&&$admission::occupancyReceipt($candidate,2,0,0,'2026-12-14')===$d2,'candidate preserves legacy evidence and both exact dates');
ck($admission::receiptCollectionCandidate($candidate,$d2,'2026-12-14')===$candidate,'identical receipt intake is idempotent');
$changed=$d2;$changed['cost_minor']=6700;ck($admission::receiptCollectionCandidate($candidate,$changed,'2026-12-14')->get_error_code()==='stay_receipt_slot_conflict_requires_review','existing dated receipt never overwritten silently');
$bad=$legacyIntake;unset($bad['supplier_cost_receipt']['availability']);ck($admission::receiptCollectionCandidate($bad,$d2,'2026-12-14')->get_error_code()==='stay_legacy_receipt_reconciliation_required','undated legacy record requires review before transition');
$bad=$legacyIntake;$bad['supplier_cost_receipts_by_occupancy']=['2:0:0'=>$d2];ck(is_wp_error($admission::receiptCollectionCandidate($bad,$d2,'2026-12-14')),'conflicting legacy representations never hidden');
ck(is_wp_error($admission::receiptCollectionCandidate($candidate,$d2,'2026-12-13')),'candidate receipt stock date must match exact service date');
$intakePackageFixture=true;$intakePlan=['schema'=>'mad4b.package-accommodation-source-plan.v1','tour_days'=>3,'tour_nights'=>2,'stages'=>[$hotelStage]];
$intakeLinks=['schema'=>'mad4b.package-stay-unit-program-bindings.v1','tour_id'=>70,'source_plan_sha256'=>hash('sha256',wp_json_encode($intakePlan,JSON_UNESCAPED_SLASHES|JSON_UNESCAPED_UNICODE)),'bindings'=>[$legacyIntake],'checkout_ready'=>false];
$meta[70][$guard::SOURCE]=$intakePlan;$meta[70][$guard::BINDINGS]=$intakeLinks;$before=$meta;
$v=$admission::receiptIntakePreview(70,90,'2026-12-14','hotel-1',$d2);ck(is_wp_error($v)&&$v->get_error_code()==='stay_intake_receipt_unqualified'&&$meta===$before,'actual intake requires native signed verification and never writes');
$wrong=$d2;$wrong['tour_id']=71;ck($admission::receiptIntakePreview(70,90,'2026-12-14','hotel-1',$wrong)->get_error_code()==='stay_intake_source_scope_invalid','cross tour receipt rejected');
$meta[70][$guard::BINDINGS]['source_plan_sha256']=str_repeat('0',64);ck($admission::receiptIntakePreview(70,90,'2026-12-14','hotel-1',$d2)->get_error_code()==='stay_source_plan_binding_stale','stale binding rejected before preparing intake');

// Isolated authority fixture only. No production authority registration or issued receipt.
function add_option($key,$value,...$args){if(isset($GLOBALS['intakeLocks'][$key]))return false;$GLOBALS['intakeLocks'][$key]=$value;return true;}
function delete_option($key){unset($GLOBALS['intakeLocks'][$key]);return true;}
function wp_slash($v){return is_array($v)?array_map('wp_slash',$v):(is_string($v)?addslashes($v):$v);}
function fixture_unslash($v){return is_array($v)?array_map('fixture_unslash',$v):(is_string($v)?stripslashes($v):$v);}
function update_post_meta($id,$key,$value,$previous=null){if(func_num_args()===4&&($GLOBALS['meta'][$id][$key]??null)!==$previous)return false;$GLOBALS['meta'][$id][$key]=fixture_unslash($value);$GLOBALS['intakeWrites']++;return true;}
$meta[70][$guard::BINDINGS]=$intakeLinks;$intakeLocks=[];$intakeWrites=0;
$meta[44]['base_amount']='55.00';$d2['cost_minor']=5500;$d2['source_document_ref']='fixture: supplier\\contract';$before=$meta;
$v=$admission::receiptIntakeApply(70,90,'2026-12-14','hotel-1',$d2,str_repeat('a',64));ck(is_wp_error($v)&&$v->get_error_code()==='stay_intake_receipt_unqualified'&&$intakeWrites===0&&!$intakeLocks,'apply refuses unsigned receipt even with syntactically valid preview hash');
$fixtureReceiptAuthority=hash('sha256',wp_json_encode($d2));
$v=$admission::receiptIntakePreview(70,90,'2026-12-14','hotel-1',$d2);ck(is_array($v)&&$v['receipt_verified']&&!$v['commercially_approved']&&!$v['checkout_ready']&&$intakeWrites===0&&$meta===$before,'verified fixture preview remains read-only');
$preview=$v['preview_sha256'];$meta[44]['base_amount']='56.00';$r=$admission::receiptIntakeApply(70,90,'2026-12-14','hotel-1',$d2,$preview);ck(is_wp_error($r)&&$r->get_error_code()==='stay_intake_receipt_unqualified'&&$intakeWrites===0,'changed native cost makes receipt unqualified before preview comparison');$meta[44]['base_amount']='55.00';
$intakeLocks['mad4b_package_receipt_intake_70']='locked';ck($admission::receiptIntakeApply(70,90,'2026-12-14','hotel-1',$d2,$preview)->get_error_code()==='stay_intake_busy'&&$intakeWrites===0,'existing cooperating lock respected');unset($intakeLocks['mad4b_package_receipt_intake_70']);
$fixtureDeniedCaps=['commerce_manage_pricing'];ck(is_wp_error($admission::receiptIntakeApply(70,90,'2026-12-14','hotel-1',$d2,$preview))&&$intakeWrites===0,'pricing permission required at apply');$fixtureDeniedCaps=[];
$r=$admission::receiptIntakeApply(70,90,'2026-12-14','hotel-1',$d2,$preview);ck(is_array($r)&&$r['status']==='receipt_recorded'&&$intakeWrites===1&&!$intakeLocks&&!$r['commercially_approved'],'native apply records exact verified fixture receipt');
$stored=$meta[70][$guard::BINDINGS]['bindings'][0];ck($admission::occupancyReceipt($stored,2,0,0,'2026-12-12')===$d1&&$admission::occupancyReceipt($stored,2,0,0,'2026-12-14')===$d2,'old date and exact new document reference preserved');
$expected=$before;$expected[70][$guard::BINDINGS]['bindings'][0]['supplier_cost_receipts_by_service_date']=['2026-12-12'=>['2:0:0'=>$d1],'2026-12-14'=>['2:0:0'=>$d2]];ck($meta===$expected,'only original binding receipt collection changed');
ck(is_wp_error($admission::receiptIntakeApply(70,90,'2026-12-14','hotel-1',$d2,$preview))&&$intakeWrites===1,'old preview cannot replay after source update');
$v=$admission::receiptIntakePreview(70,90,'2026-12-14','hotel-1',$d2);$r=$admission::receiptIntakeApply(70,90,'2026-12-14','hotel-1',$d2,$v['preview_sha256']);ck($r['status']==='unchanged'&&$intakeWrites===1,'fresh identical receipt is idempotent');
unset($fixtureReceiptAuthority);ck(is_wp_error($admission::receiptIntakeApply(70,90,'2026-12-14','hotel-1',$d2,$v['preview_sha256']))&&$intakeWrites===1,'authority disappearance prevents even no-op apply');

// Genuine Ed25519 verification using an ephemeral isolated fixture key only.
$gate=MAD4B_Package_Cost_Receipt_Gate_V1::class;
$gate::registerCommercialVerifier();ck(!$gate::commercialTrustStatus()['configured']&&!isset($commercialVerifier),'no commercial trust configuration means no registered authority');
$captureCommercialContext=true;$meta[70][$guard::BINDINGS]=$intakeLinks;
$guard::hotelReceiptReview(70,$hotelStage,$dated,60,[],'2026-12-14','2026-12-14');$ctx=$commercialContext;$captureCommercialContext=false;
$kp=sodium_crypto_sign_keypair();$pk=sodium_crypto_sign_publickey($kp);$sk=sodium_crypto_sign_secretkey($kp);
define('MAD4B_COMMERCIAL_RECEIPT_TRUST_V1',['contract'=>'mad4b.commercial-receipt-trust.v1','tenant'=>home_url('/'),'key_id'=>'isolated-fixture','public_key_b64'=>base64_encode($pk)]);
$gate::registerCommercialVerifier();ck($gate::commercialTrustStatus()['configured']&&isset($commercialVerifier),'explicit site-bound commercial public key registers original verifier');
function fixtureCanonical($v){if(is_array($v)){if(!array_is_list($v))ksort($v,SORT_STRING);foreach($v as &$x)$x=fixtureCanonical($x);unset($x);}return $v;}
function fixtureDigest($v){return hash('sha256',json_encode(fixtureCanonical($v),JSON_UNESCAPED_SLASHES|JSON_UNESCAPED_UNICODE));}
function fixtureSignedReceipt($r,$ctx,$sk,$proofOverrides=[]){$gate=MAD4B_Package_Cost_Receipt_Gate_V1::class;$proof=array_replace(['contract'=>$gate::APPROVAL_CONTRACT,'tenant'=>home_url('/'),'key_id'=>'isolated-fixture','issued_epoch'=>time()-10,'expires_epoch'=>time()+600,'receipt_sha256'=>fixtureDigest($r),'context_sha256'=>fixtureDigest($ctx)],$proofOverrides);$msg=$gate::approvalMessage($r,$ctx,$proof);if(!is_string($msg))throw new RuntimeException('fixture message invalid');$proof['signature_b64']=base64_encode(sodium_crypto_sign_detached($msg,$sk));$r['commercial_approval']=$proof;return $r;}
$signed=fixtureSignedReceipt($d2,$ctx,$sk);ck($gate::verifyCommercialApproval(false,$signed,$ctx),'real signature authenticates exact receipt and current native context');
ck($gate::validate($signed,$ctx)['qualified'],'original receipt gate admits valid cryptographic proof with valid receipt evidence');
$tampered=$signed;$tampered['cost_minor']++;ck(!$gate::verifyCommercialApproval(false,$tampered,$ctx),'changed cost invalidates signature');
$tampered=$signed;$tampered['availability']['available_quantity']++;ck(!$gate::verifyCommercialApproval(false,$tampered,$ctx),'changed stock invalidates signature');
$changedCtx=$ctx;$changedCtx['source_evidence_sha256']=str_repeat('f',64);ck(!$gate::verifyCommercialApproval(false,$signed,$changedCtx),'source evidence changes invalidate approval');
$wrong=fixtureSignedReceipt($d2,$ctx,$sk,['tenant'=>'https://other.invalid']);ck(!$gate::verifyCommercialApproval(false,$wrong,$ctx),'other tenant approval rejected');
$wrong=fixtureSignedReceipt($d2,$ctx,$sk,['key_id'=>'untrusted-key']);ck(!$gate::verifyCommercialApproval(false,$wrong,$ctx),'other key identity rejected');
$expired=fixtureSignedReceipt($d2,$ctx,$sk,['issued_epoch'=>time()-120,'expires_epoch'=>time()-1]);ck(!$gate::verifyCommercialApproval(false,$expired,$ctx),'expired approval rejected');
$otherPair=sodium_crypto_sign_keypair();$wrong=fixtureSignedReceipt($d2,$ctx,sodium_crypto_sign_secretkey($otherPair));ck(!$gate::verifyCommercialApproval(false,$wrong,$ctx),'untrusted signature rejected');
$before=$meta;$v=$admission::receiptIntakePreview(70,90,'2026-12-14','hotel-1',$signed);ck(is_array($v)&&$v['receipt_verified']&&$meta===$before,'actual signed receipt passes native hotel intake preview');
$meta[44]['base_amount']='57.00';ck(is_wp_error($admission::receiptIntakePreview(70,90,'2026-12-14','hotel-1',$signed)),'changed rate rejects signed receipt through actual intake');$meta[44]['base_amount']='55.00';
$v=$admission::receiptIntakePreview(70,90,'2026-12-14','hotel-1',$signed);$count=$intakeWrites;$r=$admission::receiptIntakeApply(70,90,'2026-12-14','hotel-1',$signed,$v['preview_sha256']);ck(is_array($r)&&$r['status']==='receipt_recorded'&&$intakeWrites===$count+1&&!$r['checkout_ready'],'actual signed fixture receipt persisted through native writer without retail approval');
$hread=$admission::verifiedReceiptReadback(70,90,'2026-12-14','hotel-1',$signed);ck(is_array($hread)&&$hread['receipt_verified']&&$hread['unit_cost_minor']===$signed['cost_minor'],'persisted hotel receipt uses exact native readback');
$hcost=$generic::verifiedStayComposition(70,90,'2026-12-14',2);ck(is_array($hcost)&&$hcost['lines'][0]['quantity']===4&&$hcost['lines'][0]['source_total_minor']===$signed['cost_minor']*4&&$hcost['stay_cost_coverage_complete']&&$hcost['commercial_total_minor']===null,'verified hotel nightly cost extended once, not full package approval');


// The actual unsigned request is assembled by the native admission owner, not fixture context capture.
$meta[70][$guard::BINDINGS]=$intakeLinks;$before=$meta;$count=$intakeWrites;
$request=$admission::receiptApprovalRequest(70,90,'2026-12-14','hotel-1',$d2);
ck(is_array($request)&&$request['requires_signer_review']&&!$request['saved']&&!$request['receipt_verified']&&!$request['commercially_approved']&&$meta===$before,'native signing request is read-only and never a receipt approval');
$env=$request['envelope'];ck($env['receipt']===$d2&&$env['context']===$ctx&&$env['proof']['tenant']===home_url('/')&&$env['message_sha256']===hash('sha256',$env['message'])&&$env['proof']['expires_epoch']<=strtotime($d2['availability']['expires_at']),'signing envelope binds exact native evidence and stock expiry');
$bad=$d2;$bad['cost_minor']++;ck($admission::receiptApprovalRequest(70,90,'2026-12-14','hotel-1',$bad)->get_error_code()==='commercial_receipt_request_source_unqualified','signing request rejects different unit amount');
$bad=$d2;$bad['meal_plan']='HB';ck($admission::receiptApprovalRequest(70,90,'2026-12-14','hotel-1',$bad)->get_error_code()==='commercial_receipt_request_source_unqualified','signing request rejects board mismatch');
$bad=$d2;$bad['availability']['expires_at']=gmdate('c',time()-1);ck($admission::receiptApprovalRequest(70,90,'2026-12-14','hotel-1',$bad)->get_error_code()==='commercial_receipt_request_source_unqualified','expired availability cannot become a signing request');
$fixtureDeniedObjects=[44];ck($admission::receiptApprovalRequest(70,90,'2026-12-14','hotel-1',$d2)->get_error_code()==='commercial_receipt_request_rate_forbidden','source cost rate permission required');$fixtureDeniedObjects=[];
ck(is_wp_error($admission::receiptIntakePreview(70,90,'2026-12-14','hotel-1',$env['receipt']))&&$intakeWrites===$count,'unsigned request cannot enter native persistence');
$signedRequest=$env['receipt'];$signedRequest['commercial_approval']=$env['proof']+['signature_b64'=>base64_encode(sodium_crypto_sign_detached($env['message'],$sk))];
$v=$admission::receiptIntakePreview(70,90,'2026-12-14','hotel-1',$signedRequest);ck(is_array($v)&&$v['receipt_verified'],'native unsigned request can be signed by separate ephemeral fixture signer and verified');
$r=$admission::receiptIntakeApply(70,90,'2026-12-14','hotel-1',$signedRequest,$v['preview_sha256']);ck(is_array($r)&&$r['status']==='receipt_recorded'&&$intakeWrites===$count+1&&!$r['checkout_ready'],'request to real fixture signature to native persistence succeeds without approving sale');
ck($admission::receiptApprovalRequest(70,90,'2026-12-14','hotel-1',$signedRequest)->get_error_code()==='commercial_receipt_already_has_approval','signed receipt cannot be repackaged as an unsigned request');
// Actual original Cost Review Ledger request and rendered form with isolated WP boundaries.
function esc_html($s){return htmlspecialchars((string)$s,ENT_QUOTES);}function esc_attr($s){return esc_html($s);}function esc_textarea($s){return esc_html($s);}function esc_url($s){return esc_html($s);}function selected($a,$b,$echo=true){$v=(string)$a===(string)$b?' selected="selected"':'';if($echo)echo $v;return $v;}
function wp_verify_nonce($n,$a){return $n==='fixture:'.$a;}function wp_nonce_field($a,$name){echo '<input type="hidden" name="'.esc_attr($name).'" value="'.esc_attr('fixture:'.$a).'">';}
require dirname(__DIR__,3).(($argv[1]??'')==='native'?'/wp-content/plugins/mad4b-commerce/modules/commerce/native-package-commercial/':'/wp-content/mu-plugins/').'mad4b-product-cost-review-ledger-v1.php';$ledger=MAD4B_Product_Cost_Review_Ledger_V1::class;
$meta[70][$guard::BINDINGS]=$intakeLinks;$count=$intakeWrites;$form=['receipt_operation'=>'prepare_request','receipt_review_nonce'=>'fixture:mad4b_receipt_review_70','receipt_tier_id'=>'90','receipt_departure'=>'2026-12-14','receipt_stage_key'=>'hotel-1','receipt_json'=>wp_json_encode($d2)];
$v=$ledger::receiptReviewRequest(70,$form);ck(is_array($v)&&$v['requires_signer_review']&&!$v['saved']&&$intakeWrites===$count,'original ledger delegates unsigned request without writing');
$bad=$form;$bad['receipt_review_nonce']='wrong';ck($ledger::receiptReviewRequest(70,$bad)->get_error_code()==='cost_receipt_review_nonce_invalid','ledger receipt action requires tour-bound nonce');
$bad=$form;$bad['receipt_json']='{"bad":';ck(is_wp_error($ledger::receiptReviewRequest(70,$bad)),'malformed receipt JSON rejected');
$bad=$form;$bad['receipt_stage_key']='other';ck(is_wp_error($ledger::receiptReviewRequest(70,$bad)),'cross stage form rejected');
$fixtureDeniedCaps=['manage_woocommerce'];ck(is_wp_error($ledger::receiptReviewRequest(70,$form)),'ledger requires original commerce role');$fixtureDeniedCaps=[];
ob_start();$ledger::renderReceiptReview(70,['tier_id'=>90,'date'=>'2026-12-14'],$form);$html=ob_get_clean();ck(str_contains($html,'hotel-1')&&str_contains($html,'Prepare unsigned signing request')&&!str_contains($html,'value="apply_signed"'),'unsigned request UI never exposes record action');
$signedForm=$form;$signedForm['receipt_operation']='preview_signed';$signedForm['receipt_json']=wp_json_encode($signedRequest);$v=$ledger::receiptReviewRequest(70,$signedForm);ck(is_array($v)&&$v['receipt_verified']&&$intakeWrites===$count,'ledger delegates signed preview without writing');
ob_start();$ledger::renderReceiptReview(70,['tier_id'=>90,'date'=>'2026-12-14'],$signedForm);$html=ob_get_clean();ck(str_contains($html,'value="apply_signed"')&&str_contains($html,$v['preview_sha256'])&&str_contains($html,'receipt_review_nonce'),'signed preview renders explicit reviewed apply control');
$applyForm=$signedForm;$applyForm['receipt_operation']='apply_signed';ck($ledger::receiptReviewRequest(70,$applyForm)->get_error_code()==='cost_receipt_review_preview_required','ledger apply requires reviewed digest');$applyForm['receipt_preview_sha256']=$v['preview_sha256'];
$bad=$applyForm;$bad['receipt_preview_sha256']=str_repeat('a',64);ck(is_wp_error($ledger::receiptReviewRequest(70,$bad))&&$intakeWrites===$count,'ledger rejects stale preview');
$r=$ledger::receiptReviewRequest(70,$applyForm);ck(is_array($r)&&$r['status']==='receipt_recorded'&&$intakeWrites===$count+1&&!$r['checkout_ready'],'ledger records valid signed fixture receipt via native writer');
// Dated rail source approval through the same Ledger and native admission owner.
$meta[42]=$railRate;$rate_ids=[42];$meta[11]['trans_train_line_id']=52;$meta[11]['trans_train_stops'][0]['sort_num']=1;
$railBinding=$trainBinding+['selected_train_number'=>'86'];$firstHotel=array_replace($hotelStage,['nights'=>1]);$railPlan=['schema'=>'mad4b.package-accommodation-source-plan.v1','tour_days'=>3,'tour_nights'=>2,'stages'=>[$firstHotel,$trainStage]];
$railLinks=['schema'=>'mad4b.package-stay-unit-program-bindings.v1','tour_id'=>70,'source_plan_sha256'=>hash('sha256',wp_json_encode($railPlan,JSON_UNESCAPED_SLASHES|JSON_UNESCAPED_UNICODE)),'bindings'=>[$firstHotel+['selected_property_id'=>60],$railBinding],'checkout_ready'=>false];
$meta[70][$guard::SOURCE]=$railPlan;$meta[70][$guard::BINDINGS]=$railLinks;
$rr=array_replace($d2,['kind'=>'sleeper_train','stage_key'=>'rail','basis'=>'per_person_trip','rate_id'=>42,'route_line_id'=>52,'train_id'=>11,'cabin_class'=>'Standard','service_date'=>'2026-12-13','boarding_station_id'=>62,'arrival_station_id'=>63,'departure_time'=>'20:00','arrival_time'=>'08:00','cost_minor'=>9000,'valid_from'=>'2026-12-13','valid_to'=>'2026-12-13','availability'=>array_replace($d2['availability'],['service_date'=>'2026-12-13','available_quantity'=>2])]);unset($rr['property_id'],$rr['meal_plan']);
$count=$intakeWrites;$before=$meta;$request=$admission::receiptApprovalRequest(70,90,'2026-12-12','rail',$rr);ck(is_array($request)&&$request['envelope']['context']['service_date']==='2026-12-13'&&!$request['saved']&&$meta===$before,'native rail signing request uses exact dated sector and service date');
$bad=$rr;$bad['cost_minor']=18000;ck(is_wp_error($admission::receiptApprovalRequest(70,90,'2026-12-12','rail',$bad)),'rail party subtotal is not unit receipt amount');
$bad=$rr;$bad['availability']['available_quantity']=1;ck(is_wp_error($admission::receiptApprovalRequest(70,90,'2026-12-12','rail',$bad)),'rail stock must cover requested ticket quantity');
$bad=$rr;$bad['route_line_id']=53;ck(is_wp_error($admission::receiptApprovalRequest(70,90,'2026-12-12','rail',$bad)),'rail receipt cannot bind another route line');
$bad=$rr;$bad['rate_id']=43;ck(is_wp_error($admission::receiptApprovalRequest(70,90,'2026-12-12','rail',$bad)),'rail receipt must name native exact source rate');
$meta[42]['supplier_id']='external-fixture';ck(is_wp_error($admission::receiptApprovalRequest(70,90,'2026-12-12','rail',$rr)),'rail supplier identity inherits actual selected transport rate');unset($meta[42]['supplier_id']);
$env=$request['envelope'];$signedRail=$rr;$signedRail['commercial_approval']=$env['proof']+['signature_b64'=>base64_encode(sodium_crypto_sign_detached($env['message'],$sk))];
$v=$admission::receiptIntakePreview(70,90,'2026-12-12','rail',$signedRail);ck(is_array($v)&&$v['receipt_verified']&&$intakeWrites===$count,'real signed rail fixture passes native intake');
$meta[42]['trans_cost_amount']='91';ck(is_wp_error($admission::receiptIntakeApply(70,90,'2026-12-12','rail',$signedRail,$v['preview_sha256']))&&$intakeWrites===$count,'rail cost change invalidates signed intake');$meta[42]['trans_cost_amount']='90';
$r=$admission::receiptIntakeApply(70,90,'2026-12-12','rail',$signedRail,$v['preview_sha256']);ck(is_array($r)&&$r['status']==='receipt_recorded'&&$intakeWrites===$count+1&&!$r['checkout_ready'],'rail signed receipt persists without retail activation');
ck($meta[70][$guard::BINDINGS]['bindings'][0]===$railLinks['bindings'][0]&&$admission::occupancyReceipt($meta[70][$guard::BINDINGS]['bindings'][1],2,0,0,'2026-12-13')===$signedRail,'rail intake preserves other stage and exact signed receipt');
$rread=$admission::verifiedReceiptReadback(70,90,'2026-12-12','rail',$signedRail);ck(is_array($rread)&&$rread['receipt_verified']&&$rread['unit_cost_minor']===9000,'persisted rail receipt uses exact native readback');
$rcost=$generic::verifiedStayComposition(70,90,'2026-12-12',2);ck(is_array($rcost)&&$rcost['lines'][0]['quantity']===2&&$rcost['lines'][0]['source_total_minor']===18000&&!$rcost['stay_cost_coverage_complete'],'verified rail fare extended once and missing hotel stays visible');



// Canonical native board slugs are not the same strings as receipt codes.
foreach(['room-only'=>'RO','bed-breakfast'=>'BB','half-board'=>'HB','full-board'=>'FB','all-inclusive'=>'AI','bb'=>'BB'] as $slug=>$code)ck($gate::boardCode($slug)===$code,'exact native board mapping '.$slug);
ck($gate::boardCode('unknown-board')===null,'unmapped board must not infer meal coverage');
$meta[70][$guard::SOURCE]=$intakePlan;$meta[70][$guard::BINDINGS]=$intakeLinks;$terms['board-type'][96]=new WP_Term(96,'bed-breakfast');
$req=$admission::receiptApprovalRequest(70,90,'2026-12-14','hotel-1',$d2);ck(is_array($req)&&!$req['saved'],'native bed-breakfast taxonomy supports unsigned BB request');
$env=$req['envelope'];$boardSigned=$env['receipt'];$boardSigned['commercial_approval']=$env['proof']+['signature_b64'=>base64_encode(sodium_crypto_sign_detached($env['message'],$sk))];
ck($gate::validate($boardSigned,$env['context'])['qualified'],'original gate accepts signed native board match');
$terms['board-type'][96]=new WP_Term(96,'half-board');$result=$gate::validate($boardSigned,$env['context']);ck(!$result['qualified']&&in_array('receipt_native_board_mismatch',$result['blockers'],true),'changing taxonomy meaning at same ID invalidates signed receipt eligibility');
$terms['board-type'][96]=new WP_Term(96,'bed-breakfast');$wrong=$d2;$wrong['meal_plan']='FB';$wrong=fixtureSignedReceipt($wrong,$env['context'],$sk);$result=$gate::validate($wrong,$env['context']);ck(!$result['qualified']&&in_array('receipt_native_board_mismatch',$result['blockers'],true),'even valid signature cannot approve different meal coverage');

// Real original layered rate provider and meal policy, with fixture WP term and rate storage.
function get_term_by($field,$value,$taxonomy){foreach($GLOBALS['terms'][$taxonomy]??[] as $t)if($t->slug===$value)return $t;return false;}
function wp_get_post_terms($id,$tax,$args){return $tax==='property-types'&&$id===64?[97]:[];}
require dirname(__DIR__,3).(($argv[1]??'')==='native'?'/wp-content/plugins/mad4b-commerce/modules/commerce/native-package-commercial/':'/wp-content/mu-plugins/').'005-mad4b-hotel-meal-base-policy.php';
$terms['property-types'][97]=new WP_Term(97,'cruise');$terms['board-type'][98]=new WP_Term(98,'full-board');$terms['board-type'][99]=new WP_Term(99,'half-board');
$meta[64][$rc::RUNS]=[$run];unset($meta[64][$rc::EXCEPTIONS]);$cabinRelation=1;$meta[65]['unit_max_occupancy']='3';
$cruiseRate=['prop_related_property_id'=>64,'prop_related_unit_id'=>65,'mad4b_rate_scope_v1'=>'unit','mad4b_rate_price_kind_v1'=>'cost','currency'=>'USD','prop_price_unit'=>'per_person_night','base_amount'=>'80.00','prop_board_type'=>98,'valid_from'=>'2026-12-01','valid_to'=>'2026-12-31','stop_sale'=>'0'];
$meta[45]=$cruiseRate;$meta[46]=array_replace($cruiseRate,['prop_related_unit_id'=>'','mad4b_rate_scope_v1'=>'property','base_amount'=>'90.00']);$datedStayRates=[45,46];$party=array_replace($adultHotel,['cruise_cabins'=>1]);
$v=$cruisePreview($cruiseStage,$cruiseBinding,$party);ck($v['status']==='cruise_dated_acquisition_reference_only'&&$v['dated_rate_evidence']['rate_id']===45&&$v['reference_cost']===480&&$v['date_coverage_verified']&&$v['dated_rate_evidence']['board_type']==='full-board'&&$v['schedule_confirmed']&&!$v['commercially_approved'],'cruise original unit rate preferred, full-board/date matched, no sale');
$meta[45]['stop_sale']='1';$v=$cruisePreview($cruiseStage,$cruiseBinding,$party);ck($v['dated_rate_evidence']['rate_id']===46&&$v['reference_cost']===540,'native property rate fallback');
$meta[45]=$cruiseRate;$meta[45]['prop_board_type']=99;$v=$cruisePreview($cruiseStage,$cruiseBinding,$party);ck($v['dated_rate_evidence']['rate_id']===46,'wrong board rate excluded');
$meta[45]=$cruiseRate;$meta[45]['mad4b_rate_price_kind_v1']='sell';$v=$cruisePreview($cruiseStage,$cruiseBinding,$party);ck($v['dated_rate_evidence']['rate_id']===46,'retail rate never acquisition cost');
$meta[45]=$cruiseRate;$meta[45]['valid_to']='2026-12-15';$v=$cruisePreview($cruiseStage,$cruiseBinding,$party);ck($v['dated_rate_evidence']['rate_id']===46,'native checkout boundary requires full window coverage');
$meta[45]=$cruiseRate;$meta[47]=$cruiseRate;$datedStayRates=[45,46,47];$v=$cruisePreview($cruiseStage,$cruiseBinding,$party);ck($v['status']==='stay_layer_overlapping_rates'&&$v['reference_cost']===null,'ambiguous cost rates fail closed rather than direct fallback');
$datedStayRates=[45];$meta[45]=array_replace($cruiseRate,['prop_price_unit'=>'per_cabin_night','base_amount'=>'100.00']);$v=$cruisePreview($cruiseStage,$cruiseBinding,$party);ck($v['reference_cost']===300&&$v['quantity']===3&&$v['unit_allocation']['unit_count']===1,'cabin-night rate multiplies cabin nights not passengers');
$datedStayRates=[];$v=$cruisePreview($cruiseStage,$cruiseBinding,$party);ck($v['status']==='cruise_undated_acquisition_reference_only'&&!$v['date_coverage_verified'],'no dated cost leaves direct reference explicitly undated');

// Cruise uses original native signing envelope and existing stage receipt persistence.
$meta[45]=$cruiseRate;$datedStayRates=[45];$cabinRelation=1;
$cruisePlan=['schema'=>'mad4b.package-accommodation-source-plan.v1','tour_days'=>5,'tour_nights'=>4,'stages'=>[$firstHotel,$cruiseStage]];
$cruiseLinks=['schema'=>'mad4b.package-stay-unit-program-bindings.v1','tour_id'=>70,'source_plan_sha256'=>hash('sha256',wp_json_encode($cruisePlan,JSON_UNESCAPED_SLASHES|JSON_UNESCAPED_UNICODE)),'bindings'=>[$firstHotel+['selected_property_id'=>60],$cruiseBinding],'checkout_ready'=>false];
$meta[70][$guard::SOURCE]=$cruisePlan;$meta[70][$guard::BINDINGS]=$cruiseLinks;
$cr=array_replace($d2,['kind'=>'cruise','stage_key'=>'nile','basis'=>'per_person_night','rate_id'=>45,'vessel_id'=>64,'cabin_unit_id'=>65,'cabin_count'=>1,'cruise_program'=>$cruiseBinding['cruise_program'],'sailing_date'=>'2026-12-13','meal_plan'=>'FB','cost_minor'=>8000,'valid_from'=>'2026-12-01','valid_to'=>'2026-12-31','availability'=>array_replace($d2['availability'],['service_date'=>'2026-12-13','available_quantity'=>1,'quantity_unit'=>'cabin'])]);unset($cr['property_id']);
$count=$intakeWrites;
$request=$admission::receiptApprovalRequest(70,90,'2026-12-12','nile',$cr);
ck(is_array($request)&&!$request['saved']&&$intakeWrites===$count,'cruise dated native cost can prepare unsigned signing request');
foreach(['cost_minor'=>48000,'meal_plan'=>'HB','rate_id'=>46,'cabin_unit_id'=>0,'cabin_count'=>2,'basis'=>'per_cabin_night'] as $field=>$value)ck(is_wp_error($admission::receiptApprovalRequest(70,90,'2026-12-12','nile',array_replace($cr,[$field=>$value]))),'cruise rejects wrong '.$field);
$bad=$cr;$bad['availability']['quantity_unit']='person';ck(is_wp_error($admission::receiptApprovalRequest(70,90,'2026-12-12','nile',$bad)),'cruise cabin inventory cannot be confused with person-nights');
$bad=$cr;$bad['availability']['available_quantity']=0;ck(is_wp_error($admission::receiptApprovalRequest(70,90,'2026-12-12','nile',$bad)),'cruise zero available cabins rejected');
$meta[45]['supplier_id']='external-fixture';ck(is_wp_error($admission::receiptApprovalRequest(70,90,'2026-12-12','nile',$cr)),'cruise supplier identity binds selected cost rate');unset($meta[45]['supplier_id']);
$meta[64][$rc::EXCEPTIONS]=[['run_key'=>'asw-lux-3n','date'=>'2026-12-13','action'=>'cancel','source_ref'=>'fixture:cancel']];ck(is_wp_error($admission::receiptApprovalRequest(70,90,'2026-12-12','nile',$cr)),'cancelled sailing cannot prepare cruise receipt');unset($meta[64][$rc::EXCEPTIONS]);
$datedStayRates=[];ck(is_wp_error($admission::receiptApprovalRequest(70,90,'2026-12-12','nile',$cr)),'undated direct cost cannot prepare cruise receipt');
$datedStayRates=[46];$propertyCr=array_replace($cr,['rate_id'=>46,'cost_minor'=>9000]);ck(is_array($admission::receiptApprovalRequest(70,90,'2026-12-12','nile',$propertyCr)),'native property cost rate fallback supports cruise receipt');
$datedStayRates=[45];$meta[45]=array_replace($cruiseRate,['prop_price_unit'=>'per_cabin_night','base_amount'=>'100.00']);$cabinCr=array_replace($cr,['basis'=>'per_cabin_night','cost_minor'=>10000]);ck(is_array($admission::receiptApprovalRequest(70,90,'2026-12-12','nile',$cabinCr)),'cabin-night unit amount and one cabin stock support receipt');$meta[45]=$cruiseRate;
$env=$request['envelope'];$signedCruise=$cr;$signedCruise['commercial_approval']=$env['proof']+['signature_b64'=>base64_encode(sodium_crypto_sign_detached($env['message'],$sk))];
$v=$admission::receiptIntakePreview(70,90,'2026-12-12','nile',$signedCruise);ck(is_array($v)&&$v['receipt_verified']&&$intakeWrites===$count,'signed cruise preview uses native dated rate and does not write');
$meta[45]['base_amount']='81.00';ck(is_wp_error($admission::receiptIntakeApply(70,90,'2026-12-12','nile',$signedCruise,$v['preview_sha256']))&&$intakeWrites===$count,'changed dated cruise rate invalidates signed receipt');$meta[45]=$cruiseRate;
$meta[64][$rc::EXCEPTIONS]=[['run_key'=>'asw-lux-3n','date'=>'2026-12-13','action'=>'time_change','new_time'=>'15:00','source_ref'=>'fixture:change']];ck(is_wp_error($admission::receiptIntakePreview(70,90,'2026-12-12','nile',$signedCruise)),'changed sailing time invalidates signed cruise receipt');unset($meta[64][$rc::EXCEPTIONS]);
$r=$admission::receiptIntakeApply(70,90,'2026-12-12','nile',$signedCruise,$v['preview_sha256']);ck(is_array($r)&&$r['status']==='receipt_recorded'&&$intakeWrites===$count+1&&!$r['checkout_ready'],'signed cruise receipt persists via original writer without sale activation');
ck($meta[70][$guard::BINDINGS]['bindings'][0]===$cruiseLinks['bindings'][0]&&$admission::occupancyReceipt($meta[70][$guard::BINDINGS]['bindings'][1],2,0,0,'2026-12-13')===$signedCruise,'cruise preserves other stage and signed receipt exact date');

// Native readback must use exact signed source context and must not mutate receipts.
$count=$intakeWrites;$before=$meta;
$r=$admission::verifiedReceiptReadback(70,90,'2026-12-12','nile',$signedCruise);
ck(is_array($r)&&$r['receipt_verified']&&$r['unit_cost_minor']===8000&&$r['currency']==='USD'&&$r['basis']==='per_person_night'&&!$r['commercially_approved']&&$meta===$before&&$intakeWrites===$count,'persisted cruise receipt revalidated in original signing context without writes');
$v=$admission::inspect(70,'2026-12-12','EGP',2,0,0,90);$row=array_column($v['components']['accommodation']['stages'],null,'stage_key')['nile'];
ck($row['supplier_cost_receipt_qualified']&&$row['native_receipt_readback']['currency']==='USD'&&!$v['rate_generation_ready'],'admission ledger reads exact native receipt with original currency distinct from display currency');
$v=$admission::inspect(70,'2026-12-12','USD',2,0,0);$row=array_column($v['components']['accommodation']['stages'],null,'stage_key')['nile'];
ck(!$row['supplier_cost_receipt_qualified']&&in_array('stay_receipt_tier_required',$row['receipt_blockers'],true),'signed readback requires explicit tier');
$meta[45]['base_amount']='81.00';$v=$admission::inspect(70,'2026-12-12','USD',2,0,0,90);$row=array_column($v['components']['accommodation']['stages'],null,'stage_key')['nile'];
ck(!$row['supplier_cost_receipt_qualified']&&$row['native_receipt_readback']===null,'signed readback rejects changed dated source');$meta[45]=$cruiseRate;
$meta[70][$guard::BINDINGS]=$cruiseLinks;
ck($admission::verifiedReceiptReadback(70,90,'2026-12-12','nile',$signedCruise)->get_error_code()==='stay_receipt_not_persisted','valid signed but not yet stored receipt is not readback evidence');
$meta=$before;
ck($intakeWrites===$count,'all readback paths preserve storage');

$v=$generic::verifiedStayComposition(70,90,'2026-12-12',2);ck(is_array($v)&&$v['lines'][0]['quantity']===6&&$v['source_subtotals_minor']===['USD'=>48000]&&!$v['stay_cost_coverage_complete']&&$v['commercial_total_minor']===null&&!$v['rate_generation_ready'],'verified cruise person-night arithmetic preserves source currency and partial coverage');
ck($v===$generic::verifiedStayComposition(70,90,'2026-12-12',2),'verified stay composition deterministic for unchanged evidence');
$v=$generic::verifiedStayComposition(70,90,'2026-12-12',1);ck(!$v['lines']&&!$v['stay_cost_coverage_complete'],'one occupancy never inherits another signed cost');
$meta[45]['base_amount']='81.00';$v=$generic::verifiedStayComposition(70,90,'2026-12-12',2);ck(!$v['lines']&&!$v['source_subtotals_minor'],'changed cruise rate removes verified subtotal');$meta[45]=$cruiseRate;
ck($intakeWrites===$count,'verified cost composition performs no writes');

// Fixture-only independent review of a second source currency and cabin basis.
$meta[44]['currency']='EGP';$meta[44]['base_amount']='1000.00';
$egpHotel=array_replace($receipt,['currency'=>'EGP','cost_minor'=>100000]);
$req=$admission::receiptApprovalRequest(70,90,'2026-12-12','hotel-1',$egpHotel);ck(is_array($req),'second source currency has independent native signing context');
$env=$req['envelope'];$egpHotel['commercial_approval']=$env['proof']+['signature_b64'=>base64_encode(sodium_crypto_sign_detached($env['message'],$sk))];
$v=$admission::receiptIntakePreview(70,90,'2026-12-12','hotel-1',$egpHotel);
ck(is_array($v)&&is_array($admission::receiptIntakeApply(70,90,'2026-12-12','hotel-1',$egpHotel,$v['preview_sha256'])),'second signed stage stored via native writer');
$v=$generic::verifiedStayComposition(70,90,'2026-12-12',2);ck($v['stay_cost_coverage_complete']&&$v['source_subtotals_minor']===['EGP'=>200000,'USD'=>48000]&&$v['commercial_total_minor']===null,'complete stay coverage keeps USD and EGP separate without FX approval');
$meta[70][$guard::BINDINGS]=$cruiseLinks;
$meta[45]=array_replace($cruiseRate,['prop_price_unit'=>'per_cabin_night','base_amount'=>'100.00']);$cabinCr=array_replace($cr,['basis'=>'per_cabin_night','cost_minor'=>10000]);
$req=$admission::receiptApprovalRequest(70,90,'2026-12-12','nile',$cabinCr);$env=$req['envelope'];$cabinCr['commercial_approval']=$env['proof']+['signature_b64'=>base64_encode(sodium_crypto_sign_detached($env['message'],$sk))];
$v=$admission::receiptIntakePreview(70,90,'2026-12-12','nile',$cabinCr);ck(is_array($v)&&is_array($admission::receiptIntakeApply(70,90,'2026-12-12','nile',$cabinCr,$v['preview_sha256'])),'signed cabin-night receipt stored through native writer');
$v=$generic::verifiedStayComposition(70,90,'2026-12-12',2);ck($v['lines'][0]['quantity']===3&&$v['source_subtotals_minor']===['USD'=>30000],'verified cabin-night cost extends cabins rather than passengers');

// Source-owned guide fingerprint fixture; service admission never treats it as a commercial signature.
$guideCostFixture=['contract'=>'mad4b.guide-cost-component.v1','supplier'=>'self','currency'=>'EGP','amount_type'=>'internal_cost_not_sell','tour_id'=>70,'tier'=>'en','language_code'=>'en','unit_cost'=>2500,'source_currency'=>'EGP','source_unit_cost'=>2500,'fx_source'=>'same_currency','fx_rate'=>1.0,'effective_guide_days'=>2.5,'guide_count'=>2,'cost'=>12500,'source_record_revision'=>3,'source_hash'=>str_repeat('a',64),'not_price_authority'=>true,'apply_to_retail_total'=>false,'checkout_ready'=>false];
function fixtureGuideFingerprint(array $r){unset($r['cost_fingerprint']);$r['cost_fingerprint']=hash('sha256',wp_json_encode($r));return $r;}
$guideCostFixture=fixtureGuideFingerprint($guideCostFixture);$guideOriginal=$guideCostFixture;
$r=$generic::nativeGuideEvidence(70,10,2);ck(is_array($r)&&$r['source_total_minor']===1250000&&$r['status']==='native_internal_cost_verified'&&!$r['supplier_receipt_signed']&&!$r['commercially_approved'],'guide source fingerprint and exact days/count admitted as native internal cost only');
ck(is_wp_error($generic::nativeGuideEvidence(70,null,2))&&is_wp_error($generic::nativeGuideEvidence(70,10,1)),'guide language and count must be explicitly selected');
$guideCostFixture['cost']=12000;ck(is_wp_error($generic::nativeGuideEvidence(70,10,2)),'guide changed cost without source fingerprint rejected');
$guideCostFixture=fixtureGuideFingerprint(array_replace($guideOriginal,['source_currency'=>'USD','source_unit_cost'=>50,'fx_source'=>'public_reference','fx_rate'=>50.0]));ck($generic::nativeGuideEvidence(70,10,2)->get_error_code()==='guide_source_fx_requires_commercial_review','public guide currency conversion not commercial cost evidence');
$guideCostFixture=fixtureGuideFingerprint(array_replace($guideOriginal,['tier'=>'not_required','cost'=>0,'unit_cost'=>0,'effective_guide_days'=>0,'guide_count'=>0,'language_code'=>null]));
$r=$generic::nativeGuideEvidence(70,null,null);ck(is_array($r)&&$r['source_total_minor']===0&&$r['status']==='explicitly_not_required','native no-guide review yields exact zero without language');
$guideCostFixture=fixtureGuideFingerprint(array_replace($guideOriginal,['tour_id'=>71]));ck(is_wp_error($generic::nativeGuideEvidence(70,10,2)),'cross tour guide evidence rejected');
$guideCostFixture=$guideOriginal;
$serviceCtx=$generic::context(['tier_id'=>90,'date'=>'2026-12-12','adults'=>2,'children'=>0,'infants'=>0,'guide_language_id'=>10,'guides'=>2,'currency'=>'USD']);
$servicePre=['tier_id'=>90,'transport_itinerary_coverage'=>['declared_requirements_covered'=>true,'required_count'=>1,'matched_count'=>1],'selected_transport_cost_reference'=>['cost_egp'=>850,'selected_tour_rate_id'=>20],'daily_component_cost_review'=>['fresh'=>true,'rows'=>[['component_key'=>'ticket','component_type'=>'tickets','inclusion'=>'included']],'unmapped_days'=>[]]];
$r=$generic::serviceCostEvidence(70,$servicePre,$serviceCtx,['included_daily_component_keys'=>['ticket']]);ck($r['transport']['status']==='reference_coverage_matched'&&!$r['transport']['commercial_cost_approved']&&!$r['daily_services']['commercial_cost_approved']&&$r['commercial_total_minor']===null,'matched transport and admission reference never promoted into commercial total');
$servicePre['transport_itinerary_coverage']['required_count']=0;$servicePre['selected_transport_cost_reference']=[];$r=$generic::serviceCostEvidence(70,$servicePre,$serviceCtx,[]);ck($r['transport']['status']==='declared_not_required'&&$r['daily_services']['unmatched_required_keys']===['ticket']&&!$r['rate_generation_ready'],'explicit no transfer distinguished from unresolved required daily cost');
unset($guideCostFixture);

// Road approval uses the original saved exact geographic sector and dated native rate.
$terms['destinations'][100]=new WP_Term(100,'world');$terms['destinations'][101]=new WP_Term(101,'egypt',100);
$terms['destinations'][1]->parent=101;$terms['destinations'][2]->parent=101;
$fixtureDestinationAncestors=[1=>[101,100],2=>[101,100]];
$reflection=new ReflectionProperty($needs,'cachedTerms');if(PHP_VERSION_ID<80100)$reflection->setAccessible(true);$reflection->setValue(null,[]);
$meta[70]['itinerary_item']=['first'=>['title'=>'Arrival','mad4b_transport_need_v1'=>'none'],'second'=>['title'=>'Transfer','mad4b_transport_need_v1'=>'required','mad4b_transport_from_term_v1'=>1,'mad4b_transport_to_term_v1'=>2,'mad4b_transport_mode_v1'=>'road','mad4b_transport_service_v1'=>'transfer']];
$meta[20]['related_tour_id']=70;$meta[20]['related_package_term_id']=90;unset($meta[20]['related_program_term_id']);$meta[20]['transport_selection_mode']='simple';$meta[20]['related_transportations_id']=[10];$meta[20]['_mad4b_transport_component_cost_inputs_v1']=[array_replace($savedLine,['day_offset'=>1])];
$meta[40]['valid_from']='2026-12-01';$meta[40]['valid_to']='2026-12-31';$meta[40]['stop_sale']='0';$rate_ids=[40];$meta[10]['trans_route_line_ids_v1']=['50'];
$roadReference=$pre::transportReference(70,90,20,['start_date'=>'2026-12-12','adults'=>2,'children'=>0,'infants'=>0],6);
$roadLine=$roadReference['lines'][0];$roadInput=$roadReference['selected_route_inputs'][0];
$road=array_replace($receipt,['kind'=>'road_transport','stage_key'=>'pickup','currency'=>'EGP','basis'=>'per_vehicle','cost_minor'=>85000,'rate_id'=>40,'transportation_id'=>10,'tour_rate_id'=>20,'vehicle'=>'h1','vehicle_count'=>$roadLine['quantity_vehicles'],'large_bags'=>6,'service_date'=>'2026-12-13','availability'=>array_replace($receipt['availability'],['service_date'=>'2026-12-13','quantity_unit'=>'vehicle','available_quantity'=>$roadLine['quantity_vehicles']])]);
unset($road['property_id'],$road['meal_plan']);foreach(['route_line_id','route_from_point','route_to_point','from_term_id','to_term_id'] as $f)$road[$f]=$roadInput[$f];
$count=$intakeWrites;$before=$meta;
$req=$admission::roadReceiptReview(70,90,20,'2026-12-12',2,6,$road,true);
if(is_wp_error($req))echo 'ROAD ERROR '.$req->get_error_code().' '.json_encode($req->get_error_data()).PHP_EOL;
ck(is_array($req)&&!$req['saved']&&$intakeWrites===$count&&$meta===$before,'exact native road transfer can prepare independent signing request');
$env=$req['envelope'];$signedRoad=$road;$signedRoad['commercial_approval']=$env['proof']+['signature_b64'=>base64_encode(sodium_crypto_sign_detached($env['message'],$sk))];
$r=$admission::roadReceiptReview(70,90,20,'2026-12-12',2,6,$signedRoad);ck(is_array($r)&&$r['receipt_verified']&&$r['source_total_minor']===85000*$roadLine['quantity_vehicles']&&!$r['saved']&&!$r['checkout_ready'],'signed road receipt verified and exact vehicle quantity extended once');
foreach(['cost_minor'=>1,'route_line_id'=>51,'vehicle_count'=>99,'large_bags'=>0,'service_date'=>'2026-12-12','supplier_mode'=>'external'] as $f=>$v)ck(is_wp_error($admission::roadReceiptReview(70,90,20,'2026-12-12',2,6,array_replace($road,[$f=>$v]),true)),'road receipt rejects mismatched '.$f);
$bad=$road;$bad['availability']['available_quantity']=0;ck(is_wp_error($admission::roadReceiptReview(70,90,20,'2026-12-12',2,6,$bad,true)),'road receipt rejects insufficient vehicle inventory');
$meta[40]['trans_cost_amount']='860';ck(is_wp_error($admission::roadReceiptReview(70,90,20,'2026-12-12',2,6,$signedRoad)),'changed native route cost invalidates road signature');$meta[40]['trans_cost_amount']='850';
ck(is_wp_error($admission::roadReceiptReview(70,91,20,'2026-12-12',2,6,$road,true)),'unrelated package tier rejected');
ck($meta===$before&&$intakeWrites===$count,'road review is read-only');

// Store exact signed road evidence without modifying original assignment input or retail metadata.
function add_post_meta($id,$key,$value,$unique=false){if($unique&&array_key_exists($key,$GLOBALS['meta'][$id]??[]))return false;$GLOBALS['meta'][$id][$key]=fixture_unslash($value);$GLOBALS['intakeWrites']++;return 1;}
$before=$meta;$count=$intakeWrites;
$vp=$admission::roadReceiptIntakePreview(70,90,20,'2026-12-12',2,6,$signedRoad);
ck(is_array($vp)&&!$vp['saved']&&!$vp['unchanged']&&$meta===$before,'road signed intake preview does not mutate original source');
ck(is_wp_error($admission::roadReceiptIntakePreview(70,90,20,'2026-12-12',2,6,$road)),'road unsigned receipt cannot enter storage');
ck(is_wp_error($admission::verifiedRoadReceiptReadback(70,90,20,'2026-12-12',2,6,'pickup')),'signed but unsaved road receipt cannot be composed');
$rcost=$generic::verifiedRoadComposition(70,90,20,'2026-12-12',2,6);
ck(!$rcost['road_cost_coverage_complete']&&!$rcost['lines']&&$rcost['commercial_total_minor']===null,'matched route without stored receipt is not verified cost');
ck(is_wp_error($admission::roadReceiptIntakeApply(70,90,20,'2026-12-12',2,6,$signedRoad,str_repeat('a',64)))&&$intakeWrites===$count,'road stale preview rejected');
$intakeLocks['mad4b_transport_package_lock_20']='fixture';ck($admission::roadReceiptIntakeApply(70,90,20,'2026-12-12',2,6,$signedRoad,$vp['preview_sha256'])->get_error_code()==='road_receipt_intake_busy','road intake respects original transport assignment lock');unset($intakeLocks['mad4b_transport_package_lock_20']);
$meta[40]['trans_cost_amount']='860';ck(is_wp_error($admission::roadReceiptIntakeApply(70,90,20,'2026-12-12',2,6,$signedRoad,$vp['preview_sha256']))&&$intakeWrites===$count,'source cost drift blocks road persistence');$meta[40]['trans_cost_amount']='850';
$fixtureDeniedCaps=['manage_woocommerce'];ck(is_wp_error($admission::roadReceiptIntakeApply(70,90,20,'2026-12-12',2,6,$signedRoad,$vp['preview_sha256']))&&$intakeWrites===$count,'road intake enforces commerce permission');$fixtureDeniedCaps=[];
$ap=$admission::roadReceiptIntakeApply(70,90,20,'2026-12-12',2,6,$signedRoad,$vp['preview_sha256']);
ck(is_array($ap)&&$ap['status']==='receipt_recorded'&&$ap['saved']&&$intakeWrites===$count+1&&!$ap['checkout_ready'],'native road receipt persisted once');
$slot=array_key_first(array_diff_key($meta[20],$before[20]));$copy=$meta;unset($copy[20][$slot]);ck($copy===$before&&$meta[20][$slot]===$signedRoad,'road evidence stored separately from original rate assignment and price fields');
$read=$admission::verifiedRoadReceiptReadback(70,90,20,'2026-12-12',2,6,'pickup');
ck(is_array($read)&&$read['saved']&&$read['receipt_verified']&&$read['unchanged'],'native readback revalidates exact persisted road receipt');
ck(is_wp_error($admission::roadReceiptIntakeApply(70,90,20,'2026-12-12',2,6,$signedRoad,$vp['preview_sha256'])),'road original preview cannot replay after persistence');
$again=$admission::roadReceiptIntakeApply(70,90,20,'2026-12-12',2,6,$signedRoad,$read['preview_sha256']);ck($again['status']==='unchanged'&&$intakeWrites===$count+1,'fresh road receipt replay idempotent');
$rcost=$generic::verifiedRoadComposition(70,90,20,'2026-12-12',2,6);
ck($rcost['road_cost_coverage_complete']&&$rcost['source_subtotals_minor']===['EGP'=>85000*$roadLine['quantity_vehicles']]&&count($rcost['lines'])===1&&!$rcost['rate_generation_ready'],'verified road composition multiplies vehicle quantity only once');
ck(!$generic::verifiedRoadComposition(70,90,20,'2026-12-12',2,5)['road_cost_coverage_complete'],'different luggage scenario cannot inherit signed road slot');
$meta[40]['trans_cost_amount']='860';ck(!$generic::verifiedRoadComposition(70,90,20,'2026-12-12',2,6)['lines'],'changed road rate removes verified road cost');$meta[40]['trans_cost_amount']='850';
ck($intakeWrites===$count+1&&!$intakeLocks,'road readback and composition are read-only');

$roadForm=['receipt_operation'=>'prepare_request','receipt_review_nonce'=>'fixture:mad4b_receipt_review_70','receipt_tier_id'=>'90','receipt_departure'=>'2026-12-12','receipt_stage_key'=>'pickup','receipt_json'=>wp_json_encode($road)];
$r=$ledger::receiptReviewRequest(70,$roadForm);ck(is_array($r)&&!$r['saved'],'original ledger prepares road approval request');
$roadForm['receipt_operation']='preview_signed';$roadForm['receipt_json']=wp_json_encode($signedRoad);$r=$ledger::receiptReviewRequest(70,$roadForm);ck(is_array($r)&&$r['receipt_verified']&&$r['unchanged'],'original ledger previews signed road receipt');
$roadForm['receipt_operation']='apply_signed';$roadForm['receipt_preview_sha256']=$r['preview_sha256'];$r=$ledger::receiptReviewRequest(70,$roadForm);ck(is_array($r)&&$r['status']==='unchanged'&&$intakeWrites===$count+1,'original ledger applies exact road receipt idempotently');

// Admission-only receipt: exact required daily component, market, fee, service date and native currency.
$meta[70]['_mad4b_daily_cost_components_v1']=['program:0'=>['source_hash'=>'fixture-itinerary','revision'=>2,'rows'=>[$dailyRow]]];
$meta[80]['_mad4b_entrance_source_rates_v1']=['source_id'=>80,'kind'=>'attraction','revision'=>1,'rows'=>[$baseFee]];
$entry=array_replace($receipt,['kind'=>'entrance_admission','stage_key'=>'museum','currency'=>'USD','basis'=>'per_person','cost_minor'=>1000,'source_id'=>80,'source_kind'=>'attraction','day_key'=>'second','fee_key'=>'adult','nationality'=>'US','visitor_category'=>'adult','market_scope'=>'foreign','quantity'=>2,'service_date'=>'2026-12-13','availability'=>array_replace($receipt['availability'],['service_date'=>'2026-12-13','quantity_unit'=>'person','available_quantity'=>2])]);
unset($entry['property_id'],$entry['rate_id'],$entry['meal_plan']);
$count=$intakeWrites;$before=$meta;
$req=$admission::entranceReceiptReview(70,90,'2026-12-12',2,'US',$entry,true);
if(is_wp_error($req))echo 'ENTRANCE ERROR '.$req->get_error_code().' '.json_encode($req->get_error_data()).PHP_EOL;
ck(is_array($req)&&!$req['saved']&&$meta===$before,'dated admission prepares original commercial signing request without write');
$env=$req['envelope'];$signedEntry=$entry;$signedEntry['commercial_approval']=$env['proof']+['signature_b64'=>base64_encode(sodium_crypto_sign_detached($env['message'],$sk))];
$r=$admission::entranceReceiptReview(70,90,'2026-12-12',2,'US',$signedEntry);ck(is_array($r)&&$r['receipt_verified']&&$r['source_total_minor']===2000&&$r['currency']==='USD'&&!$r['saved']&&!$r['checkout_ready'],'signed admission verifies native cost per person and extends once');
foreach(['cost_minor'=>2000,'source_id'=>83,'fee_key'=>'child','nationality'=>'EG','visitor_category'=>'student','quantity'=>3,'service_date'=>'2026-12-12','currency'=>'EGP'] as $f=>$v)ck(is_wp_error($admission::entranceReceiptReview(70,90,'2026-12-12',2,'US',array_replace($entry,[$f=>$v]),true)),'entrance rejects mismatched '.$f);
$bad=$entry;$bad['availability']['available_quantity']=1;ck(is_wp_error($admission::entranceReceiptReview(70,90,'2026-12-12',2,'US',$bad,true)),'insufficient ticket availability rejected');
$meta[80]['supplier_id']='external-fixture';ck(is_wp_error($admission::entranceReceiptReview(70,90,'2026-12-12',2,'US',$entry,true)),'entrance supplier identity comes from native entity');unset($meta[80]['supplier_id']);
$meta[80]['_mad4b_entrance_source_rates_v1']['rows'][0]['amount']='11';ck(is_wp_error($admission::entranceReceiptReview(70,90,'2026-12-12',2,'US',$signedEntry)),'changed native fee invalidates signature');$meta[80]['_mad4b_entrance_source_rates_v1']['rows'][0]=$baseFee;
$meta[70]['_mad4b_daily_cost_components_v1']['program:0']['rows'][]=array_replace($dailyRow,['component_key'=>'duplicate_museum']);
ck($admission::entranceReceiptReview(70,90,'2026-12-12',2,'US',$entry,true)->get_error_code()==='entrance_receipt_duplicate_daily_scope','duplicate admission same day blocked before signing');
$meta[70]['_mad4b_daily_cost_components_v1']['program:0']['rows']=[array_replace($dailyRow,['inclusion'=>'extra'])];
ck(is_wp_error($admission::entranceReceiptReview(70,90,'2026-12-12',2,'US',$entry,true)),'optional extra cannot be counted in included admissions');
$meta=$before;
ck(is_wp_error($admission::entranceReceiptReview(70,90,'2026-12-12',1,'US',$signedEntry)),'another occupancy cannot use signed admission');
ck($meta===$before&&$intakeWrites===$count,'entrance review remains read-only');

// Group fee is charged once; activity bundles cannot be silently counted as admission.
$groupFee=array_replace($baseFee,['fee_key'=>'group','basis'=>'per_group','visitor_category'=>'all','amount'=>'25']);
$meta[80]['_mad4b_entrance_source_rates_v1']['rows']=[$groupFee];
$groupEntry=array_replace($entry,['basis'=>'per_group','fee_key'=>'group','visitor_category'=>'group','quantity'=>1,'cost_minor'=>2500,'availability'=>array_replace($entry['availability'],['quantity_unit'=>'group','available_quantity'=>1])]);
$r=$admission::entranceReceiptReview(70,90,'2026-12-12',2,'US',$groupEntry,true);ck(is_array($r),'group admission supports one exact group charge');
$env=$r['envelope'];$signedGroup=$groupEntry;$signedGroup['commercial_approval']=$env['proof']+['signature_b64'=>base64_encode(sodium_crypto_sign_detached($env['message'],$sk))];
$r=$admission::entranceReceiptReview(70,90,'2026-12-12',2,'US',$signedGroup);ck(is_array($r)&&$r['quantity']===1&&$r['source_total_minor']===2500,'group admission never multiplied by travelers');
$meta[71]['tour_mode']='activity';$meta[71]['_mad4b_entrance_source_rates_v1']=['source_id'=>71,'kind'=>'activity','revision'=>1,'rows'=>[$baseFee]];
$meta[70]['_mad4b_daily_cost_components_v1']['program:0']['rows']=[array_replace($dailyRow,['source_type'=>'activity','source_ref'=>71])];
$activityEntry=array_replace($entry,['source_kind'=>'activity','source_id'=>71]);
ck(is_array($admission::entranceReceiptReview(70,90,'2026-12-12',2,'US',$activityEntry,true)),'standalone activity admission can use the same native receipt gate');
$meta[71]['_mad4b_entrance_source_rates_v1']['rows'][0]['coverage']='activity_bundle';
ck(is_wp_error($admission::entranceReceiptReview(70,90,'2026-12-12',2,'US',$activityEntry,true)),'activity bundle is held against cross-provider duplication');
$meta=$before;

// Persist signed entrance evidence independently of the daily source hash.
$count=$intakeWrites;$before=$meta;
$v=$admission::entranceReceiptIntakePreview(70,90,'2026-12-12',2,'US',$signedEntry);
ck(is_array($v)&&!$v['saved']&&!$v['unchanged']&&$meta===$before,'entrance intake preview is read-only');
ck(is_wp_error($admission::entranceReceiptIntakePreview(70,90,'2026-12-12',2,'US',$entry)),'unsigned entrance cannot enter storage');
ck(!$generic::verifiedEntranceComposition(70,90,'2026-12-12',2,'US')['lines'],'no stored entrance receipt means no verified cost');
$fixtureDailyLockBusy=true;ck($admission::entranceReceiptIntakeApply(70,90,'2026-12-12',2,'US',$signedEntry,$v['preview_sha256'])->get_error_code()==='entrance_receipt_intake_busy','entrance intake respects daily writer lock');$fixtureDailyLockBusy=false;
ck(is_wp_error($admission::entranceReceiptIntakeApply(70,90,'2026-12-12',2,'US',$signedEntry,str_repeat('a',64)))&&$intakeWrites===$count,'stale entrance preview rejected');
$r=$admission::entranceReceiptIntakeApply(70,90,'2026-12-12',2,'US',$signedEntry,$v['preview_sha256']);
ck(is_array($r)&&$r['status']==='receipt_recorded'&&$intakeWrites===$count+1&&!$r['checkout_ready'],'signed entrance receipt persisted');
$slot=array_key_first(array_diff_key($meta[70],$before[70]));$copy=$meta;unset($copy[70][$slot]);ck($copy===$before&&$meta[70][$slot]===$signedEntry,'entrance evidence separate from daily itinerary and prices');
$r=$admission::verifiedEntranceReceiptReadback(70,90,'2026-12-12',2,'US','museum');ck(is_array($r)&&$r['saved']&&$r['receipt_verified'],'entrance readback verifies original signed native source');
$again=$admission::entranceReceiptIntakeApply(70,90,'2026-12-12',2,'US',$signedEntry,$r['preview_sha256']);ck($again['status']==='unchanged'&&$intakeWrites===$count+1,'fresh entrance receipt apply is idempotent');
$r=$generic::verifiedEntranceComposition(70,90,'2026-12-12',2,'US');ck($r['source_subtotals_minor']===['USD'=>2000]&&$r['unmapped_days']===['first']&&!$r['declared_admission_cost_coverage_complete']&&!$r['rate_generation_ready'],'verified entrance subtotal preserves source currency and missing itinerary day');
ck(!$generic::verifiedEntranceComposition(70,90,'2026-12-12',2,'EG')['lines'],'nationality scope cannot inherit another receipt');
$other=array_replace($entry,['approval_ref'=>'fixture:another-review']);$req=$admission::entranceReceiptReview(70,90,'2026-12-12',2,'US',$other,true);$env=$req['envelope'];$other['commercial_approval']=$env['proof']+['signature_b64'=>base64_encode(sodium_crypto_sign_detached($env['message'],$sk))];
ck($admission::entranceReceiptIntakePreview(70,90,'2026-12-12',2,'US',$other)->get_error_code()==='entrance_receipt_active_conflict','different valid receipt cannot replace active proof');
$meta[80]['_mad4b_entrance_source_rates_v1']['rows'][0]['amount']='12';
ck(!$generic::verifiedEntranceComposition(70,90,'2026-12-12',2,'US')['lines'],'changed entrance source removes verified subtotal');
$renew=array_replace($entry,['cost_minor'=>1200]);$req=$admission::entranceReceiptReview(70,90,'2026-12-12',2,'US',$renew,true);$env=$req['envelope'];$renew['commercial_approval']=$env['proof']+['signature_b64'=>base64_encode(sodium_crypto_sign_detached($env['message'],$sk))];
$v=$admission::entranceReceiptIntakePreview(70,90,'2026-12-12',2,'US',$renew);ck(is_array($v)&&$v['replacement_required'],'invalid prior receipt can be explicitly reconciled to new source');
$r=$admission::entranceReceiptIntakeApply(70,90,'2026-12-12',2,'US',$renew,$v['preview_sha256']);ck(is_array($r)&&$r['status']==='receipt_replaced'&&$intakeWrites===$count+2,'replacement uses exact previous receipt CAS');
ck($generic::verifiedEntranceComposition(70,90,'2026-12-12',2,'US')['source_subtotals_minor']===['USD'=>2400],'renewed entrance cost reflected once');
$form=['receipt_operation'=>'prepare_request','receipt_review_nonce'=>'fixture:mad4b_receipt_review_70','receipt_tier_id'=>'90','receipt_departure'=>'2026-12-12','receipt_stage_key'=>'museum','receipt_json'=>wp_json_encode(array_replace($entry,['cost_minor'=>1200]))];
$r=$ledger::receiptReviewRequest(70,$form);ck(is_array($r)&&!$r['saved'],'existing ledger supports unsigned admission request');
$form['receipt_operation']='preview_signed';$form['receipt_json']=wp_json_encode($renew);$r=$ledger::receiptReviewRequest(70,$form);ck(is_array($r)&&$r['unchanged'],'existing ledger previews saved signed admission');
$form['receipt_operation']='apply_signed';$form['receipt_preview_sha256']=$r['preview_sha256'];$r=$ledger::receiptReviewRequest(70,$form);ck(is_array($r)&&$r['status']==='unchanged'&&$intakeWrites===$count+2,'existing ledger applies admission idempotently');

// Dynamic standalone service uses existing registry mapping and common daily intake.
$meta[70]['_mad4b_daily_cost_components_v1']['program:0']['rows']=[$dailyRow,$service];
$registryMappings=['service'=>$mapping];$registryRows=[['source'=>'registry:service','status'=>'reverify','value'=>['entity_kind'=>'post_type','entity_type'=>'operational-services','entity_id'=>84,'row_key'=>null,'amount'=>'200','currency'=>'EGP','basis'=>'per_item','mapping'=>$mapping,'issue'=>null]]];
$daily=$dailyClass::inspect(70,['date'=>'2026-12-12','tier_id'=>90,'currency'=>'EGP','adults'=>2,'children'=>0,'infants'=>0,'nationality'=>'US'],['snapshot'=>null]);$ref=$daily['rows'][1]['registry_reference'];
$svc=array_replace($entry,['kind'=>'daily_service','stage_key'=>'meet','currency'=>'EGP','basis'=>'per_item','cost_minor'=>20000,'source_id'=>84,'source_kind'=>'post_type','source_type'=>'operational-services','source_identity'=>$ref['identity'],'mapping_key'=>'service','day_key'=>'first','quantity'=>2,'service_date'=>'2026-12-12','availability'=>array_replace($entry['availability'],['service_date'=>'2026-12-12','quantity_unit'=>'item','available_quantity'=>2])]);
unset($svc['fee_key'],$svc['visitor_category'],$svc['market_scope']);
$before=$meta;$count=$intakeWrites;
$missingEvidence=$admission::dailyServiceReceiptReview(70,90,'2026-12-12',2,'US',$svc,true);
ck(is_wp_error($missingEvidence)&&$missingEvidence->get_error_code()==='daily_service_cost_supplier_evidence_missing'&&$meta===$before,'missing supplier document blocks signing request without writes');
require __DIR__.'/daily-service-signed-evidence-fixture.php';
$fixture=fixtureDailySignedEvidence($mapping);
$mapping=$fixture['mapping'];$registryMappings=['service'=>$mapping];
$registryRows[0]['value']['mapping']=$mapping;
$registryRows[0]['value']['evidence']=$fixture['evidence'];
$registryRows[0]['value']['cost_role_raw']='supplier_actual';
$svc['source_document_ref']=$fixture['document_ref'];
$svc['source_document_sha256']=$fixture['document_sha256'];
$daily=$dailyClass::inspect(70,['date'=>'2026-12-12','tier_id'=>90,'currency'=>'EGP','adults'=>2,'children'=>0,'infants'=>0,'nationality'=>'US'],['snapshot'=>null]);
$svc['source_identity']=$daily['rows'][1]['registry_reference']['identity'];
$before=$meta;$count=$intakeWrites;
$req=$admission::dailyServiceReceiptReview(70,90,'2026-12-12',2,'US',$svc,true);
if(is_wp_error($req))echo 'SERVICE ERROR '.$req->get_error_code().' '.json_encode($req->get_error_data()).PHP_EOL;
ck(is_array($req)&&!$req['saved']&&$meta===$before,'dynamic service original registry supplies signing request');
$env=$req['envelope'];$signedSvc=$svc;$signedSvc['commercial_approval']=$env['proof']+['signature_b64'=>base64_encode(sodium_crypto_sign_detached($env['message'],$sk))];
$r=$admission::dailyServiceReceiptReview(70,90,'2026-12-12',2,'US',$signedSvc);ck(is_array($r)&&$r['source_total_minor']===40000&&$r['receipt_verified'],'signed standalone service extends original quantity once');
foreach(['cost_minor'=>1,'source_id'=>85,'mapping_key'=>'other','source_identity'=>str_repeat('0',64),'quantity'=>3,'day_key'=>'second','service_date'=>'2026-12-13','currency'=>'USD'] as $f=>$bad)ck(is_wp_error($admission::dailyServiceReceiptReview(70,90,'2026-12-12',2,'US',array_replace($svc,[$f=>$bad]),true)),'daily service rejects mismatched '.$f);
$bad=$svc;$bad['availability']['available_quantity']=1;ck(is_wp_error($admission::dailyServiceReceiptReview(70,90,'2026-12-12',2,'US',$bad,true)),'daily service availability must cover exact quantity');
$meta[70]['_mad4b_daily_cost_components_v1']['program:0']['rows'][]=array_replace($service,['component_key'=>'duplicate_meet']);ck(is_wp_error($admission::dailyServiceReceiptReview(70,90,'2026-12-12',2,'US',$svc,true)),'same underlying service cannot appear twice on a day');$meta=$before;
$meta[70]['_mad4b_daily_cost_components_v1']['program:0']['rows'][1]['inclusion']='extra';ck(is_wp_error($admission::dailyServiceReceiptReview(70,90,'2026-12-12',2,'US',$svc,true)),'optional extras excluded from base service receipt');$meta=$before;
$registryMappings['service']['amount_field']='start_price';ck(is_wp_error($admission::dailyServiceReceiptReview(70,90,'2026-12-12',2,'US',$svc,true)),'retail registry mapping excluded');$registryMappings['service']=$mapping;
$meta[84]['supplier_id']='external-test';ck(is_wp_error($admission::dailyServiceReceiptReview(70,90,'2026-12-12',2,'US',$svc,true)),'original service supplier assignment enforced');$meta=$before;
ck(!$generic::verifiedDailyServiceComposition(70,90,'2026-12-12',2,'US')['lines'],'unsaved service cannot enter verified composition');
$v=$admission::entranceReceiptIntakePreview(70,90,'2026-12-12',2,'US',$signedSvc);
ck(is_array($v)&&!$v['saved']&&!$v['unchanged']&&$intakeWrites===$count,'daily service reuses native daily preview');
$r=$admission::entranceReceiptIntakeApply(70,90,'2026-12-12',2,'US',$signedSvc,$v['preview_sha256']);
ck(is_array($r)&&$r['status']==='receipt_recorded'&&$intakeWrites===$count+1,'daily service persisted via existing writer');
$r=$admission::verifiedEntranceReceiptReadback(70,90,'2026-12-12',2,'US','meet','daily_service');
ck(is_array($r)&&$r['saved']&&$r['receipt_verified'],'daily service stored proof revalidated');
$r=$generic::verifiedDailyServiceComposition(70,90,'2026-12-12',2,'US');ck($r['declared_service_cost_coverage_complete']&&$r['source_subtotals_minor']===['EGP'=>40000]&&!$r['whole_daily_itinerary_covered']&&!$r['checkout_ready'],'daily service cost composed separately in original EGP');
$registryRows[0]['value']['amount']='220';ck(!$generic::verifiedDailyServiceComposition(70,90,'2026-12-12',2,'US')['lines'],'registry cost changes invalidate stored service proof');$registryRows[0]['value']['amount']='200';
$form=['receipt_operation'=>'prepare_request','receipt_review_nonce'=>'fixture:mad4b_receipt_review_70','receipt_tier_id'=>'90','receipt_departure'=>'2026-12-12','receipt_stage_key'=>'meet','receipt_json'=>wp_json_encode($svc)];
$r=$ledger::receiptReviewRequest(70,$form);ck(is_array($r)&&!$r['saved'],'existing ledger prepares dynamic daily service request');
$form['receipt_operation']='preview_signed';$form['receipt_json']=wp_json_encode($signedSvc);$r=$ledger::receiptReviewRequest(70,$form);ck(is_array($r)&&$r['unchanged'],'existing ledger previews dynamic service receipt');
$form['receipt_operation']='apply_signed';$form['receipt_preview_sha256']=$r['preview_sha256'];$r=$ledger::receiptReviewRequest(70,$form);ck(is_array($r)&&$r['status']==='unchanged'&&$intakeWrites===$count+1,'existing ledger applies dynamic service idempotently');

// Unified projection reads the original component owners, not supplied totals.
$before=$meta;$count=$intakeWrites;
$u=$generic::verifiedPackageComposition(70,90,'2026-12-12',2,'US',20,6);
ck(is_array($u)&&$u['contract']==='mad4b.verified-package-cost-composition.v1'&&isset($u['groups']['stay'],$u['groups']['road'],$u['groups']['entrance'],$u['groups']['daily_service'],$u['groups']['guide']),'unified package projection reads all five native groups');
ck(in_array('entrance:declared_cost_coverage_incomplete',$u['blockers'],true)&&!$u['declared_component_cost_coverage_complete']&&$u['commercial_total_minor']===null&&!$u['rate_generation_ready'],'stale admission cannot yield complete package');
ck($u['groups']['daily_service']['source_subtotals_minor']===['EGP'=>40000]&&$u['signed_source_subtotals_minor']['EGP']>=40000,'verified standalone service included in signed source subtotal');
$sum=[];$keys=[];foreach($u['lines'] as $line){$sum[$line['currency']]=($sum[$line['currency']]??0)+$line['source_total_minor'];$keys[]=$line['component_identity'];}ksort($sum);
ck($sum===$u['signed_source_subtotals_minor']&&count($keys)===count(array_unique($keys)),'unified signed totals recomputed exactly once in source currencies');
ck($u['composition_sha256']===$generic::verifiedPackageComposition(70,90,'2026-12-12',2,'US',20,6)['composition_sha256']&&$intakeWrites===$count&&$meta===$before,'unified snapshot deterministic and read-only');
$noBags=$generic::verifiedPackageComposition(70,90,'2026-12-12',2,'US',20);
ck(in_array('road:explicit_luggage_required',$noBags['blockers'],true),'missing baggage does not infer a verified road quantity');
$noRate=$generic::verifiedPackageComposition(70,90,'2026-12-12',2,'US');
ck(in_array('road:explicit_transport_selection_required',$noRate['blockers'],true),'missing required transport selection does not mean zero cost');
ck(is_wp_error($generic::verifiedPackageComposition(70,90,'2026-12-12',4,'US'))&&is_wp_error($generic::verifiedPackageComposition(70,90,'2026-12-12',2,'ZZZ')),'unified scope refuses unqualified occupancy and nationality');
$fixtureDeniedCaps=['manage_woocommerce'];ck(is_wp_error($generic::verifiedPackageComposition(70,90,'2026-12-12',2,'US')),'unified package permission enforced');$fixtureDeniedCaps=[];
$req=$admission::entranceReceiptReview(70,90,'2026-12-12',2,'US',array_replace($entry,['cost_minor'=>1200]),true);$env=$req['envelope'];$newEntry=$env['receipt'];$newEntry['commercial_approval']=$env['proof']+['signature_b64'=>base64_encode(sodium_crypto_sign_detached($env['message'],$sk))];
$v=$admission::entranceReceiptIntakePreview(70,90,'2026-12-12',2,'US',$newEntry);ck(is_array($v)&&$v['replacement_required'],'renew entrance after declared itinerary change');
$r=$admission::entranceReceiptIntakeApply(70,90,'2026-12-12',2,'US',$newEntry,$v['preview_sha256']);ck(is_array($r)&&$r['status']==='receipt_replaced','new signed admission recorded');
$u=$generic::verifiedPackageComposition(70,90,'2026-12-12',2,'US',20,6);
ck($u['groups']['entrance']['source_subtotals_minor']===['USD'=>2400]&&$u['groups']['daily_service']['source_subtotals_minor']===['EGP'=>40000]&&isset($u['signed_source_subtotals_minor']['USD'],$u['signed_source_subtotals_minor']['EGP']),'unified projection retains mixed source currencies without FX');
$meta[70]['_mad4b_daily_cost_components_v1']['program:0']['rows'][]=['day_key'=>'first','component_key'=>'flight-extra','component_type'=>'flight','label'=>'Required flight','requirement'=>'required','inclusion'=>'included'];
$u=$generic::verifiedPackageComposition(70,90,'2026-12-12',2,'US',20,6);ck(in_array('daily:flight-extra:native_cost_provider_unqualified',$u['blockers'],true)&&!$u['whole_itinerary_cost_coverage_certified'],'unpriced included flight prevents whole itinerary authority');
$meta[70]['_mad4b_daily_cost_components_v1']['program:0']['rows']=[$dailyRow,$service];
$guideCostFixture=$guideOriginal;
$u=$generic::verifiedPackageComposition(70,90,'2026-12-12',2,'US',20,6,10,2);
ck(in_array('guide:itinerary_scope_mismatch',$u['blockers'],true)&&!$u['internal_source_subtotals_minor'],'guide from different itinerary cannot enter package subtotal');
unset($guideCostFixture);

$u=$generic::verifiedPackageComposition(70,91,'2026-12-12',2,'US',20,6);
ck(is_wp_error($u)||in_array('road:transport_rate_scope_mismatch',$u['blockers'],true),'unrelated tier road source cannot enter unified composition');
$fixtureItineraryHash=str_repeat('a',64);$guideCostFixture=$guideOriginal;
$u=$generic::verifiedPackageComposition(70,90,'2026-12-12',2,'US',20,6,10,2);
ck($u['internal_source_subtotals_minor']===['EGP'=>1250000]&&in_array('guide:commercial_admission_required',$u['blockers'],true)&&!$u['declared_component_cost_coverage_complete'],'native internal guide subtotal kept separate from signed costs');
$guideCostFixture=fixtureGuideFingerprint(array_replace($guideOriginal,['tier'=>'not_required','cost'=>0,'unit_cost'=>0,'effective_guide_days'=>0,'guide_count'=>0,'language_code'=>null]));
$u=$generic::verifiedPackageComposition(70,90,'2026-12-12',2,'US');
ck(!$u['internal_source_subtotals_minor']&&!in_array('guide:commercial_admission_required',$u['blockers'],true)&&$u['groups']['guide']['status']==='explicitly_not_required','reviewed no-guide is explicit zero not missing cost');
unset($guideCostFixture,$fixtureItineraryHash);

// Original full and half-day guide schedule, whole-trip signed cost, shared receipt intake.
$fixtureItineraryHash=str_repeat('a',64);
$fixtureGuideDayRecord=['revision'=>3,'statuses'=>['first'=>'full_day','second'=>'half_day'],'half_day_factor'=>0.5];
$guideCostFixture=fixtureGuideFingerprint(array_replace($guideOriginal,['effective_guide_days'=>1.5,'cost'=>7500]));
$guideReceipt=array_replace($entry,['kind'=>'guide_service','stage_key'=>'guide-10-2','basis'=>'per_trip','currency'=>'EGP','cost_minor'=>750000,'guide_language_id'=>10,'guide_count'=>2,'native_cost_fingerprint'=>$guideCostFixture['cost_fingerprint'],'service_dates'=>['2026-12-12','2026-12-13'],'availability'=>array_replace($entry['availability'],['service_date'=>'2026-12-12','service_dates'=>['2026-12-12','2026-12-13'],'quantity_unit'=>'guide','available_quantity'=>2])]);
unset($guideReceipt['source_id'],$guideReceipt['source_kind'],$guideReceipt['day_key'],$guideReceipt['fee_key'],$guideReceipt['visitor_category'],$guideReceipt['market_scope'],$guideReceipt['quantity'],$guideReceipt['service_date']);
$before=$meta;$count=$intakeWrites;
$req=$admission::guideReceiptReview(70,90,'2026-12-12',2,'US',$guideReceipt,true);
if(is_wp_error($req))echo 'GUIDE ERROR '.$req->get_error_code().' '.json_encode($req->get_error_data()).PHP_EOL;
ck(is_array($req)&&!$req['saved']&&$meta===$before,'guide signing request covers every mandatory day and native trip cost');
$env=$req['envelope'];$signedGuide=$guideReceipt;$signedGuide['commercial_approval']=$env['proof']+['signature_b64'=>base64_encode(sodium_crypto_sign_detached($env['message'],$sk))];
$r=$admission::guideReceiptReview(70,90,'2026-12-12',2,'US',$signedGuide);
ck(is_array($r)&&$r['quantity']===1&&$r['source_total_minor']===750000&&$r['receipt_verified'],'whole-trip guide cost includes half-day factor and guide count once');
foreach(['cost_minor'=>750001,'guide_count'=>1,'native_cost_fingerprint'=>str_repeat('0',64),'service_dates'=>['2026-12-12'],'nationality'=>'EG'] as $f=>$bad)ck(is_wp_error($admission::guideReceiptReview(70,90,'2026-12-12',2,'US',array_replace($guideReceipt,[$f=>$bad]),true)),'guide receipt rejects mismatched '.$f);
$bad=$guideReceipt;$bad['availability']['service_dates']=['2026-12-12'];ck(is_wp_error($admission::guideReceiptReview(70,90,'2026-12-12',2,'US',$bad,true)),'guide availability must cover all required dates');
$bad=$guideReceipt;$bad['availability']['available_quantity']=1;ck(is_wp_error($admission::guideReceiptReview(70,90,'2026-12-12',2,'US',$bad,true)),'guide availability must cover simultaneous guide count');
$v=$admission::entranceReceiptIntakePreview(70,90,'2026-12-12',2,'US',$signedGuide);
ck(is_array($v)&&!$v['saved']&&$intakeWrites===$count,'guide reuses shared daily intake preview');
$r=$admission::entranceReceiptIntakeApply(70,90,'2026-12-12',2,'US',$signedGuide,$v['preview_sha256']);
ck(is_array($r)&&$r['status']==='receipt_recorded'&&$intakeWrites===$count+1,'guide signed evidence persisted without rewriting guide policy');
$r=$admission::verifiedEntranceReceiptReadback(70,90,'2026-12-12',2,'US','guide-10-2','guide_service');
ck(is_array($r)&&$r['saved']&&$r['receipt_verified'],'guide native signed receipt readback');
$u=$generic::verifiedPackageComposition(70,90,'2026-12-12',2,'US',20,6,10,2);
ck($u['groups']['guide']['supplier_receipt_signed']&&$u['signed_source_subtotals_minor']['EGP']>=750000&&!$u['internal_source_subtotals_minor']&&!in_array('guide:commercial_admission_required',$u['blockers'],true)&&$u['commercial_total_minor']===null,'unified package counts signed guide once and not internal duplicate');
$fixtureGuideDayRecord['half_day_factor']=0.75;
ck(is_wp_error($admission::verifiedEntranceReceiptReadback(70,90,'2026-12-12',2,'US','guide-10-2','guide_service')),'changed half-day policy invalidates signed guide');
$fixtureGuideDayRecord['half_day_factor']=0.5;
$guideCostFixture=fixtureGuideFingerprint(array_replace($guideCostFixture,['unit_cost'=>3000,'source_unit_cost'=>3000,'cost'=>9000]));
$u=$generic::verifiedPackageComposition(70,90,'2026-12-12',2,'US',20,6,10,2);
ck(!$u['groups']['guide']['supplier_receipt_signed']&&$u['internal_source_subtotals_minor']===['EGP'=>900000]&&in_array('guide:commercial_admission_required',$u['blockers'],true),'changed native guide cost removed from signed subtotal');
unset($fixtureGuideDayRecord,$fixtureItineraryHash,$guideCostFixture);

// Complete exact-departure fixture for independent itinerary coverage review.
$fixtureItineraryHash=str_repeat('a',64);
$guideCostFixture=fixtureGuideFingerprint(array_replace($guideOriginal,['tier'=>'not_required','cost'=>0,'unit_cost'=>0,'effective_guide_days'=>0,'guide_count'=>0,'language_code'=>null,'source_hash'=>$fixtureItineraryHash]));
$meta[70]['itinerary_item']=['first'=>['title'=>'Arrival','mad4b_transport_need_v1'=>'none'],'second'=>['title'=>'Departure','mad4b_transport_need_v1'=>'none']];
$firstHotel=array_replace($firstHotel,['destination_key'=>'luxor','hotel_alternatives_or_by_tier'=>['90'=>[60]]]);
$meta[70]['itinerary_item']['first']['description']='Overnight in Luxor';
$completePlan=['schema'=>'mad4b.package-accommodation-source-plan.v1','tour_days'=>2,'tour_nights'=>1,'stages'=>[$firstHotel]];
$completeBindings=['schema'=>'mad4b.package-stay-unit-program-bindings.v1','tour_id'=>70,'source_plan_sha256'=>hash('sha256',wp_json_encode($completePlan,JSON_UNESCAPED_SLASHES|JSON_UNESCAPED_UNICODE)),'bindings'=>[$firstHotel+['selected_property_id'=>60]],'checkout_ready'=>false];
$meta[70][$guard::SOURCE]=$completePlan;$meta[70][$guard::BINDINGS]=$completeBindings;
$h=array_replace($receipt,['currency'=>'EGP','cost_minor'=>100000]);
$req=$admission::receiptApprovalRequest(70,90,'2026-12-12','hotel-1',$h);ck(is_array($req),'complete coverage fixture native hotel request');
$env=$req['envelope'];$h['commercial_approval']=$env['proof']+['signature_b64'=>base64_encode(sodium_crypto_sign_detached($env['message'],$sk))];$v=$admission::receiptIntakePreview(70,90,'2026-12-12','hotel-1',$h);ck(is_array($v)&&is_array($admission::receiptIntakeApply(70,90,'2026-12-12','hotel-1',$h,$v['preview_sha256'])),'complete coverage fixture signed hotel persisted');
$extra= array_replace($service,['component_key'=>'optional-meet','day_key'=>'second','requirement'=>'optional','inclusion'=>'extra']);
$meta[70]['_mad4b_daily_cost_components_v1']['program:0']=['source_hash'=>$fixtureItineraryHash,'revision'=>4,'rows'=>[$dailyRow,$service,$extra]];
$req=$admission::entranceReceiptReview(70,90,'2026-12-12',2,'US',array_replace($entry,['cost_minor'=>1200]),true);ck(is_array($req),'complete coverage fixture admission request');$env=$req['envelope'];$e=$env['receipt'];$e['commercial_approval']=$env['proof']+['signature_b64'=>base64_encode(sodium_crypto_sign_detached($env['message'],$sk))];$v=$admission::entranceReceiptIntakePreview(70,90,'2026-12-12',2,'US',$e);ck(is_array($v)&&is_array($admission::entranceReceiptIntakeApply(70,90,'2026-12-12',2,'US',$e,$v['preview_sha256'])),'complete coverage fixture admission persisted');
$req=$admission::dailyServiceReceiptReview(70,90,'2026-12-12',2,'US',$svc,true);ck(is_array($req),'complete coverage fixture daily service request');$env=$req['envelope'];$s=$env['receipt'];$s['commercial_approval']=$env['proof']+['signature_b64'=>base64_encode(sodium_crypto_sign_detached($env['message'],$sk))];$v=$admission::entranceReceiptIntakePreview(70,90,'2026-12-12',2,'US',$s);ck(is_array($v)&&is_array($admission::entranceReceiptIntakeApply(70,90,'2026-12-12',2,'US',$s,$v['preview_sha256'])),'complete coverage fixture daily service persisted');
$u=$generic::verifiedPackageComposition(70,90,'2026-12-12',2,'US');
if(!$u['declared_component_cost_coverage_complete'])echo 'COVERAGE BLOCKERS '.json_encode($u['blockers']).PHP_EOL;
ck($u['declared_component_cost_coverage_complete']&&!$u['whole_itinerary_cost_coverage_certified']&&$u['signed_source_subtotals_minor']===['EGP'=>240000,'USD'=>2400],'complete declared costs still require independent itinerary coverage review');
$statement=['contract'=>'mad4b.package-coverage-review.v1']+array_intersect_key($u,array_flip(['tour_id','tier_id','departure','adults','nationality','tour_rate_id','large_bags','guide_language_id','guides','composition_sha256']));
$statement['day_reviews']=['first'=>['included_keys'=>['meet'],'excluded_keys'=>[],'all_required_services_reviewed'=>true,'native_provider_overlap_reviewed'=>true,'review_note'=>'Fixture: overnight and arrival reviewed'],'second'=>['included_keys'=>['museum'],'excluded_keys'=>['optional-meet'],'all_required_services_reviewed'=>true,'native_provider_overlap_reviewed'=>true,'review_note'=>'Fixture: admission and optional extra reviewed']];$statement['approval_ref']='fixture:coverage-review';
$count=$intakeWrites;$before=$meta;
$req=$generic::packageCoverageReview(70,90,'2026-12-12',2,'US',0,null,null,null,$statement,true);
ck(is_array($req)&&!$req['whole_itinerary_cost_coverage_certified']&&$meta===$before,'exact all-day coverage signing request is read-only and unsigned');
ck(is_wp_error($generic::packageCoverageReview(70,90,'2026-12-12',2,'US',0,null,null,null,$statement)),'unsigned coverage never certifies package');
$env=$req['envelope'];$signedCoverage=$statement;$signedCoverage['commercial_approval']=$env['proof']+['signature_b64'=>base64_encode(sodium_crypto_sign_detached($env['message'],$sk))];
$r=$generic::packageCoverageReview(70,90,'2026-12-12',2,'US',0,null,null,null,$signedCoverage);
ck(is_array($r)&&$r['whole_itinerary_cost_coverage_certified']&&$r['signed_source_subtotals_minor']===['EGP'=>240000,'USD'=>2400]&&$r['commercial_total_minor']===null&&!$r['rate_generation_ready'],'signed all-day coverage verifies exact cost snapshot without approving retail');
$bad=$statement;unset($bad['day_reviews']['second']);ck(is_wp_error($generic::packageCoverageReview(70,90,'2026-12-12',2,'US',0,null,null,null,$bad,true)),'omitted itinerary day blocked');
$bad=$statement;$bad['day_reviews']['second']['excluded_keys']=[];ck(is_wp_error($generic::packageCoverageReview(70,90,'2026-12-12',2,'US',0,null,null,null,$bad,true)),'omitted optional exclusion blocked');
$bad=$statement;$bad['day_reviews']['first']['native_provider_overlap_reviewed']=false;ck(is_wp_error($generic::packageCoverageReview(70,90,'2026-12-12',2,'US',0,null,null,null,$bad,true)),'explicit native overlap review required');
$bad=$signedCoverage;$bad['day_reviews']['first']['review_note']='changed';ck(is_wp_error($generic::packageCoverageReview(70,90,'2026-12-12',2,'US',0,null,null,null,$bad)),'changed coverage review invalidates signature');
$meta[44]['base_amount']='1001';ck(is_wp_error($generic::packageCoverageReview(70,90,'2026-12-12',2,'US',0,null,null,null,$signedCoverage)),'changed hotel cost invalidates whole coverage');$meta[44]['base_amount']='1000.00';
ck(is_wp_error($generic::packageCoverageReview(70,90,'2026-12-13',2,'US',0,null,null,null,$signedCoverage)),'coverage cannot be extrapolated to adjacent departure');
ck($intakeWrites===$count&&$meta===$before,'coverage request and verification never modify itinerary or retail');

ck(is_wp_error($generic::verifiedPackageCoverageReadback(70,90,'2026-12-12',2,'US')),'signed but unpersisted coverage is not stored evidence');
$v=$generic::packageCoverageIntakePreview(70,90,'2026-12-12',2,'US',0,null,null,null,$signedCoverage);
ck(is_array($v)&&!$v['saved']&&!$v['unchanged']&&$meta===$before,'coverage preview read-only');
ck(is_wp_error($generic::packageCoverageIntakeApply(70,90,'2026-12-12',2,'US',0,null,null,null,$signedCoverage,str_repeat('a',64)))&&$intakeWrites===$count,'stale coverage preview rejected');
$r=$generic::packageCoverageIntakeApply(70,90,'2026-12-12',2,'US',0,null,null,null,$signedCoverage,$v['preview_sha256']);
ck(is_array($r)&&$r['status']==='coverage_recorded'&&$intakeWrites===$count+1,'signed coverage saved with existing daily writer lock');
$r=$generic::verifiedPackageCoverageReadback(70,90,'2026-12-12',2,'US');
ck(is_array($r)&&$r['saved']&&$r['whole_itinerary_cost_coverage_certified']&&!$r['checkout_ready'],'persisted coverage revalidated against original source');
$v=$generic::packageCoverageIntakePreview(70,90,'2026-12-12',2,'US',0,null,null,null,$signedCoverage);
$r=$generic::packageCoverageIntakeApply(70,90,'2026-12-12',2,'US',0,null,null,null,$signedCoverage,$v['preview_sha256']);ck(is_array($r)&&$r['status']==='unchanged'&&$intakeWrites===$count+1,'coverage save idempotent');
$meta[44]['base_amount']='1001';ck(is_wp_error($generic::verifiedPackageCoverageReadback(70,90,'2026-12-12',2,'US')),'persisted coverage invalidated by changed rate');$meta[44]['base_amount']='1000.00';

// Commercial conversion uses the persisted coverage and a separately signed documented FX quote.
$coverage=$generic::verifiedPackageCoverageReadback(70,90,'2026-12-12',2,'US');
$fxStatement=['contract'=>'mad4b.package-fx-review.v1']+array_intersect_key($statement,array_flip(['tour_id','tier_id','departure','adults','nationality','tour_rate_id','large_bags','guide_language_id','guides','composition_sha256']));
$fxStatement+=['coverage_sha256'=>$coverage['coverage_sha256'],'target_currency'=>'USD','rates_micros'=>['EGP'=>20000],'source_kind'=>'documented_commercial_quote','source_document_ref'=>'fixture:bank-quote','source_document_sha256'=>str_repeat('b',64),'quoted_epoch'=>time()-1,'valid_until_epoch'=>time()+3600,'approval_ref'=>'fixture:fx-review'];
$before=$meta;$count=$intakeWrites;
$req=$generic::packageFxReview(70,90,'2026-12-12',2,'US',0,null,null,null,$fxStatement,true);
if(is_wp_error($req))echo 'FX ERROR '.$req->get_error_code().PHP_EOL;
ck(is_array($req)&&$req['converted_cost_preview_minor']===7200&&!$req['commercial_fx_verified']&&$req['commercial_total_minor']===null,'documented FX signing request previews EGP and USD once without authority');
ck(is_wp_error($generic::packageFxReview(70,90,'2026-12-12',2,'US',0,null,null,null,$fxStatement)),'unsigned exchange quote is not commercial authority');
$env=$req['envelope'];$signedFx=$fxStatement;$signedFx['commercial_approval']=$env['proof']+['signature_b64'=>base64_encode(sodium_crypto_sign_detached($env['message'],$sk))];
$r=$generic::packageFxReview(70,90,'2026-12-12',2,'US',0,null,null,null,$signedFx);
ck(is_array($r)&&$r['commercial_fx_verified']&&$r['converted_cost_minor']===7200&&$r['lines'][1]['rate_micros']===1000000&&!$r['rate_generation_ready']&&$r['approved_price']===null,'signed FX converts cost once and leaves USD unchanged');
foreach(['rates_micros'=>[],'target_currency'=>'EUR','source_kind'=>'public_reference','source_document_sha256'=>'invalid','coverage_sha256'=>str_repeat('0',64),'valid_until_epoch'=>time()-1] as $f=>$bad)ck(is_wp_error($generic::packageFxReview(70,90,'2026-12-12',2,'US',0,null,null,null,array_replace($fxStatement,[$f=>$bad]),true)),'FX rejects invalid '.$f);
$bad=$fxStatement;$bad['rates_micros']['USD']=1000000;ck(is_wp_error($generic::packageFxReview(70,90,'2026-12-12',2,'US',0,null,null,null,$bad,true)),'same-currency entry cannot be converted twice');
$bad=$fxStatement;$bad['rates_micros']['EGP']=100000000000;ck(is_wp_error($generic::packageFxReview(70,90,'2026-12-12',2,'US',0,null,null,null,$bad,true)),'commercial FX overflow rejected before multiplication');
$bad=$signedFx;$bad['rates_micros']['EGP']=21000;ck(is_wp_error($generic::packageFxReview(70,90,'2026-12-12',2,'US',0,null,null,null,$bad)),'changed rate invalidates commercial signature');
$bad=$fxStatement;$bad['rates_micros']['EGP']=20001;$req=$generic::packageFxReview(70,90,'2026-12-12',2,'US',0,null,null,null,$bad,true);ck(is_array($req)&&$req['converted_cost_preview_minor']===7201,'fractional minor unit rounded up once per currency subtotal');
$meta[44]['base_amount']='1001';ck(is_wp_error($generic::packageFxReview(70,90,'2026-12-12',2,'US',0,null,null,null,$signedFx)),'changed acquisition cost invalidates approved FX result');$meta[44]['base_amount']='1000.00';
ck($meta===$before&&$intakeWrites===$count,'FX review does not modify rates or sources');

ck(is_wp_error($generic::verifiedPackageFxReadback(70,90,'2026-12-12',2,'US','USD')),'unpersisted signed FX cannot enter stored cost readback');
$form=['receipt_operation'=>'prepare_request','receipt_review_nonce'=>'fixture:mad4b_receipt_review_70','receipt_tier_id'=>'90','receipt_departure'=>'2026-12-12','receipt_stage_key'=>'package-fx','receipt_json'=>wp_json_encode($fxStatement)];
$r=$ledger::receiptReviewRequest(70,$form);ck(is_array($r)&&!$r['commercial_fx_verified'],'existing ledger prepares commercial FX request');
$form['receipt_operation']='preview_signed';$form['receipt_json']=wp_json_encode($signedFx);$v=$ledger::receiptReviewRequest(70,$form);ck(is_array($v)&&$v['contract']==='mad4b.package-fx-intake-preview.v1'&&!$v['saved']&&$intakeWrites===$count,'existing ledger previews exact signed FX using shared storage workflow');
$form['receipt_operation']='apply_signed';$form['receipt_preview_sha256']=$v['preview_sha256'];$r=$ledger::receiptReviewRequest(70,$form);ck(is_array($r)&&$r['status']==='fx_recorded'&&$intakeWrites===$count+1,'FX persisted through shared evidence writer');
$r=$generic::verifiedPackageFxReadback(70,90,'2026-12-12',2,'US','USD');ck(is_array($r)&&$r['saved']&&$r['converted_cost_minor']===7200,'stored FX readback revalidates coverage and exact cost');
ck(is_wp_error($generic::verifiedPackageFxReadback(70,90,'2026-12-12',2,'US','EUR')),'target currency scope cannot inherit another FX quote');
$form['receipt_operation']='preview_signed';$v=$ledger::receiptReviewRequest(70,$form);$form['receipt_operation']='apply_signed';$form['receipt_preview_sha256']=$v['preview_sha256'];$r=$ledger::receiptReviewRequest(70,$form);ck(is_array($r)&&$r['status']==='unchanged'&&$intakeWrites===$count+1,'FX replay idempotent');
$meta[44]['base_amount']='1001';ck(is_wp_error($generic::verifiedPackageFxReadback(70,90,'2026-12-12',2,'US','USD')),'stored FX invalidated by changed underlying cost');$meta[44]['base_amount']='1000.00';
$form=['receipt_operation'=>'preview_signed','receipt_review_nonce'=>'fixture:mad4b_receipt_review_70','receipt_tier_id'=>'90','receipt_departure'=>'2026-12-12','receipt_stage_key'=>'package-coverage','receipt_json'=>wp_json_encode($signedCoverage)];
$r=$ledger::receiptReviewRequest(70,$form);ck(is_array($r)&&$r['unchanged']&&$r['whole_itinerary_cost_coverage_certified'],'existing ledger also exposes saved coverage review');

// Original commercial profit and actual Woo settings applied after saved FX.
$fixtureWooSettings=['woocommerce_prices_include_tax'=>'no','woocommerce_tax_based_on'=>'base','woocommerce_tax_round_at_subtotal'=>'yes','woocommerce_default_country'=>'EG'];
$taxEnabled=true;$taxRates=[1=>['rate'=>'14.0000','compound'=>'no']];
$profitRules[0]['values']=['method'=>'target_margin_percent','percent'=>25];
$before=$meta;$count=$intakeWrites;
$f=$generic::packageFinancialComposition(70,90,'2026-12-12',2,'US','USD');
if(is_wp_error($f))echo 'FINANCIAL ERROR '.$f->get_error_code().PHP_EOL;
ck(is_array($f)&&$f['total_cost_minor']===7200&&$f['policy_profit_minor']===2400&&$f['policy_net_minor']===9600&&$f['net_person_minor']===4800&&$f['cohort_net_minor']===9600,'native global margin applied once to verified FX total then split per person');
ck($f['cohort_tax_preview_minor']===1344&&$f['cohort_gross_preview_minor']===10944&&$f['price_basis']==='net_exclusive_tax'&&$f['tax_configuration_verified']&&!$f['tax_policy_verified']&&!$f['rate_generation_ready']&&!$f['checkout_ready'],'Woo tax calculated separately without upgrading base scenario to checkout approval');
ck($f===$generic::packageFinancialComposition(70,90,'2026-12-12',2,'US','USD')&&$meta===$before&&$intakeWrites===$count,'financial composition stable and read-only');
$profitRules[0]['values']['method']='markup_percent';$m=$generic::packageFinancialComposition(70,90,'2026-12-12',2,'US','USD');
ck($m['policy_net_minor']===9000&&$m['policy_profit_minor']===1800&&$m['cohort_tax_preview_minor']===1260&&$m['financial_sha256']!==$f['financial_sha256'],'markup remains distinct from margin and changes evidence');
$profitRules[0]['values']=['method'=>'target_margin_percent','percent'=>23];$m=$generic::packageFinancialComposition(70,90,'2026-12-12',2,'US','USD');
ck($m['policy_net_minor']===9351&&$m['net_person_minor']===4676&&$m['cohort_net_minor']===9352&&$m['per_person_rounding_delta_minor']===1,'native person-price rounding applied only after company profit');
$profitRules[0]['values']=['method'=>'target_margin_percent','percent'=>25];
$taxRates=[1=>['rate'=>'10.0000','compound'=>'no']];$m=$generic::packageFinancialComposition(70,90,'2026-12-12',2,'US','USD');
ck($m['cohort_tax_preview_minor']===960&&$m['net_person_minor']===$f['net_person_minor']&&$m['tax_configuration_sha256']!==$f['tax_configuration_sha256'],'native tax change changes gross and evidence not net');
$taxRates=[];ck(is_wp_error($generic::packageFinancialComposition(70,90,'2026-12-12',2,'US','USD')),'missing native tax rates not silently treated as zero');$taxRates=[1=>['rate'=>'14.0000','compound'=>'no']];
$taxEnabled=false;ck(is_wp_error($generic::packageFinancialComposition(70,90,'2026-12-12',2,'US','USD')),'disabled Woo tax requires distinct policy');$taxEnabled=true;
$fixtureWooSettings['woocommerce_prices_include_tax']='yes';ck(is_wp_error($generic::packageFinancialComposition(70,90,'2026-12-12',2,'US','USD')),'inclusive tax configuration cannot enter exclusive-tax Rate basis');$fixtureWooSettings['woocommerce_prices_include_tax']='no';
$fixtureWooSettings['woocommerce_tax_based_on']='shipping';ck(is_wp_error($generic::packageFinancialComposition(70,90,'2026-12-12',2,'US','USD')),'customer-location tax cannot be silently replaced by shop-base tax');$fixtureWooSettings['woocommerce_tax_based_on']='base';
ck(is_wp_error($generic::packageFinancialComposition(70,90,'2026-12-12',2,'US','USD',0,null,null,null,'unknown')),'unqualified tax scenario rejected');
$profitRules[]=$profitRules[0];ck(is_wp_error($generic::packageFinancialComposition(70,90,'2026-12-12',2,'US','USD')),'ambiguous native profit policy blocks financial composition');array_pop($profitRules);
ck(is_wp_error($generic::packageFinancialComposition(70,90,'2026-12-12',2,'US','EUR')),'missing exact target FX cannot become commercial financial composition');
$meta[44]['base_amount']='1001';ck(is_wp_error($generic::packageFinancialComposition(70,90,'2026-12-12',2,'US','USD')),'acquisition cost drift invalidates downstream financial composition');$meta[44]['base_amount']='1000.00';
ck($meta===$before&&$intakeWrites===$count,'financial preview never writes or publishes rates');

// A single verified double is not a full occupancy price.
$scenario=['tour_rate_id'=>0,'large_bags'=>null,'guide_language_id'=>null,'guides'=>null];$scenarios=['single'=>$scenario,'double'=>$scenario,'triple'=>$scenario];
$before=$meta;$count=$intakeWrites;
$candidate=$generic::packageOccupancyComposition(70,90,'2026-12-12','US','USD',$scenarios);
ck(is_array($candidate)&&array_keys($candidate['occupancy_costs'])===['double']&&$candidate['amount']===null&&!$candidate['rate_generation_ready'],'double-only FX cannot extrapolate single and triple prices');
ck(is_wp_error($generic::packageOccupancyComposition(70,90,'2026-12-12','US','USD',['double'=>$scenario])),'all three occupancy scenarios required');
$bad=$scenarios;$bad['single']['large_bags']='1';ck(is_wp_error($generic::packageOccupancyComposition(70,90,'2026-12-12','US','USD',$bad)),'cohort scenario must use exact typed dimensions');
ck($meta===$before&&$intakeWrites===$count,'incomplete occupancy price candidate is read-only');
$repr=$rp::packageNetRepresentation(['single'=>60000,'double'=>40000,'triple'=>36000]);ck(is_array($repr)&&$repr['amount']==='400.00'&&$repr['factors']===['single'=>'1.5000','double'=>'1.0000','triple'=>'0.9000'],'shared original representation roundtrips exact native factors');
ck(is_wp_error($rp::packageNetRepresentation(['single'=>100001,'double'=>100000,'triple'=>80000])),'native factors reject nonrepresentable cents rather than changing price');
ck(is_wp_error($rp::packageNetRepresentation(['single'=>1,'double'=>0,'triple'=>1])),'zero double price cannot be a base');
foreach([1,3] as $n){
 $party=['adults'=>$n,'children'=>0,'infants'=>0];
 $hN=array_replace($h,['occupancy'=>$party,'availability'=>array_replace($h['availability'],['available_quantity'=>$n])]);unset($hN['commercial_approval']);
 $req=$admission::receiptApprovalRequest(70,90,'2026-12-12','hotel-1',$hN);ck(is_array($req),'native hotel exact cohort request '.$n);
 $env=$req['envelope'];$hN['commercial_approval']=$env['proof']+['signature_b64'=>base64_encode(sodium_crypto_sign_detached($env['message'],$sk))];$v=$admission::receiptIntakePreview(70,90,'2026-12-12','hotel-1',$hN);ck(is_array($v)&&is_array($admission::receiptIntakeApply(70,90,'2026-12-12','hotel-1',$hN,$v['preview_sha256'])),'native hotel exact cohort persisted '.$n);
 $eN=array_replace($entry,['cost_minor'=>1200,'occupancy'=>$party,'quantity'=>$n,'availability'=>array_replace($entry['availability'],['available_quantity'=>$n])]);
 $req=$admission::entranceReceiptReview(70,90,'2026-12-12',$n,'US',$eN,true);ck(is_array($req),'native admission cohort request '.$n);$env=$req['envelope'];$eN['commercial_approval']=$env['proof']+['signature_b64'=>base64_encode(sodium_crypto_sign_detached($env['message'],$sk))];$v=$admission::entranceReceiptIntakePreview(70,90,'2026-12-12',$n,'US',$eN);ck(is_array($v)&&is_array($admission::entranceReceiptIntakeApply(70,90,'2026-12-12',$n,'US',$eN,$v['preview_sha256'])),'native admission cohort persisted '.$n);
 $sN=array_replace($svc,['occupancy'=>$party]);
 $req=$admission::dailyServiceReceiptReview(70,90,'2026-12-12',$n,'US',$sN,true);ck(is_array($req),'native service cohort request '.$n);$env=$req['envelope'];$sN['commercial_approval']=$env['proof']+['signature_b64'=>base64_encode(sodium_crypto_sign_detached($env['message'],$sk))];$v=$admission::entranceReceiptIntakePreview(70,90,'2026-12-12',$n,'US',$sN);ck(is_array($v)&&is_array($admission::entranceReceiptIntakeApply(70,90,'2026-12-12',$n,'US',$sN,$v['preview_sha256'])),'native service cohort persisted '.$n);
}
foreach([1,2,3] as $n){
 $uN=$generic::verifiedPackageComposition(70,90,'2026-12-12',$n,'US');
 ck($uN['declared_component_cost_coverage_complete'],'independent full component coverage '.$n);
 $covN=$generic::verifiedPackageCoverageReadback(70,90,'2026-12-12',$n,'US');
 if(is_wp_error($covN)){
  $stN=array_replace($statement,['adults'=>$n,'composition_sha256'=>$uN['composition_sha256']]);
  $req=$generic::packageCoverageReview(70,90,'2026-12-12',$n,'US',0,null,null,null,$stN,true);
  $env=$req['envelope'];$stN['commercial_approval']=$env['proof']+['signature_b64'=>base64_encode(sodium_crypto_sign_detached($env['message'],$sk))];$v=$generic::packageCoverageIntakePreview(70,90,'2026-12-12',$n,'US',0,null,null,null,$stN);$r=$generic::packageCoverageIntakeApply(70,90,'2026-12-12',$n,'US',0,null,null,null,$stN,$v['preview_sha256']);ck(is_array($r),'signed cohort coverage persisted '.$n);$covN=$generic::verifiedPackageCoverageReadback(70,90,'2026-12-12',$n,'US');
 }
 $fxN=$generic::verifiedPackageFxReadback(70,90,'2026-12-12',$n,'US','USD');
 if(is_wp_error($fxN)){
  $stN=array_replace($fxStatement,['adults'=>$n,'composition_sha256'=>$covN['composition_sha256'],'coverage_sha256'=>$covN['coverage_sha256']]);
  $req=$generic::packageFxReview(70,90,'2026-12-12',$n,'US',0,null,null,null,$stN,true);
  $env=$req['envelope'];$stN['commercial_approval']=$env['proof']+['signature_b64'=>base64_encode(sodium_crypto_sign_detached($env['message'],$sk))];$v=$generic::packageCoverageIntakePreview(70,90,'2026-12-12',$n,'US',0,null,null,null,$stN);$r=$generic::packageCoverageIntakeApply(70,90,'2026-12-12',$n,'US',0,null,null,null,$stN,$v['preview_sha256']);ck(is_array($r),'signed cohort FX persisted '.$n);
 }
}
$before=$meta;$count=$intakeWrites;
$candidate=$generic::packageOccupancyComposition(70,90,'2026-12-12','US','USD',$scenarios);
if(is_wp_error($candidate))echo 'OCCUPANCY ERROR '.$candidate->get_error_code().PHP_EOL;
ck(is_array($candidate)&&count($candidate['occupancy_costs'])===3&&$candidate['cost_receipts_verified']&&$candidate['complete_component_coverage']&&$candidate['commercial_fx_verified']&&$candidate['profit_policy_verified'],'all three independent actual cohort evidence paths combined');
ck(array_column($candidate['occupancy_costs'],'total_cost_minor')===[4000,7200,10400],'single double triple actual total costs retained separately');
ck(!$candidate['rate_generation_ready']&&!$candidate['tax_policy_verified']&&!$candidate['nationality_scope_verified']&&in_array('native_market_rate_scope_required',$candidate['blockers'],true),'nationality-scoped cohort costs cannot become universal price');
ck($candidate['candidate_sha256']===$generic::packageOccupancyComposition(70,90,'2026-12-12','US','USD',$scenarios)['candidate_sha256']&&$meta===$before&&$intakeWrites===$count,'complete occupancy candidate stable and read-only');
$foreign=$generic::packageOccupancyComposition(70,90,'2026-12-12','EG','USD',$scenarios);ck(!$foreign['occupancy_costs']&&!$foreign['rate_generation_ready'],'different nationality cannot inherit cohort prices');

ck($candidate['amount']==='48.00'&&$candidate['net_person_minor']===['single'=>5334,'double'=>4800,'triple'=>4623]&&$candidate['factors']===['single'=>'1.1113','double'=>'1.0000','triple'=>'0.9631'],'complete native candidate exact representable prices and factors');
$form=['receipt_operation'=>'prepare_request','receipt_review_nonce'=>'fixture:mad4b_receipt_review_70','receipt_tier_id'=>'90','receipt_departure'=>'2026-12-12','receipt_stage_key'=>'package-occupancy','receipt_json'=>wp_json_encode(['contract'=>'mad4b.package-occupancy-preview-request.v1','tour_id'=>70,'nationality'=>'US','target_currency'=>'USD','scenarios'=>$scenarios])];
$r=$ledger::receiptReviewRequest(70,$form);ck(is_array($r)&&$r['candidate_sha256']===$candidate['candidate_sha256'],'existing Cost Review Ledger exposes three-cohort native preview');
$form['receipt_operation']='apply_signed';ck(is_wp_error($ledger::receiptReviewRequest(70,$form))&&$intakeWrites===$count,'occupancy preview cannot be applied as signed evidence');

require dirname(__DIR__,3).'/wp-content/plugins/mad4b-commerce/legacy-mu-tree/shared-product-core/pricing/market-price-policy.php';
class MAD4B_SCP_Market_Profiles {static function approved($id){return $GLOBALS['fixtureMarkets'][$id]??[];}}
class ETG_Traveller_Nationality_Switcher {static function valid($v){return in_array($v,['US','EG'],true)?$v:'';}static function selected(){return $GLOBALS['fixtureSelectedNationality']??'';}}
$fixtureMarkets=['us-en'=>['profile_id'=>'us-en','authority_status'=>'site_approved','site_uuid'=>'fixture-site','revision'=>1,'country'=>'US','language'=>'en']];
$rule=['target_id'=>70,'profile_id'=>'us-en','nationality'=>'US','percent'=>100,'currency'=>'','enabled'=>true,'note'=>'Fixture exact composed net'];
$fixtureWooSettings['booking_experience_market_price_rules_v1']=[$rule];
$before=$meta;$count=$intakeWrites;
$r=shared_product_market_composed_net_review(70,null,'us-en','US',2,9600,'USD');
ck(is_array($r)&&$r['market_policy_matches']&&$r['cohort_net_minor']===9600&&!$r['actual_passports_verified'],'native market rule preserves composed cohort net in scenario');
$m=$generic::packageMarketComposition(70,90,'2026-12-12','US','USD',$scenarios,'us-en');
if(is_wp_error($m))echo 'MARKET ERROR '.$m->get_error_code().PHP_EOL;
ck(is_array($m)&&count($m['market_cohorts'])===3&&$m['nationality_scenario_verified']&&!$m['nationality_scope_verified']&&!$m['rate_generation_ready'],'three independently priced cohorts match original market rule without authorizing general rate');
ck($m['market_candidate_sha256']===$generic::packageMarketComposition(70,90,'2026-12-12','US','USD',$scenarios,'us-en')['market_candidate_sha256']&&$meta===$before&&$intakeWrites===$count,'market candidate stable and read-only');
$fixtureWooSettings['booking_experience_market_price_rules_v1']=[array_replace($rule,['nationality'=>''])];
ck(is_wp_error(shared_product_market_composed_net_review(70,null,'us-en','US',2,9600,'USD')),'any-nationality rule cannot authorize exact cost scope');
$fixtureWooSettings['booking_experience_market_price_rules_v1']=[array_replace($rule,['percent'=>90])];
ck(shared_product_market_composed_net_review(70,null,'us-en','US',2,9600,'USD')->get_error_code()==='market_composed_net_adjustment_requires_recomposition','extra market discount cannot silently erode certified margin');
$fixtureWooSettings['booking_experience_market_price_rules_v1']=[array_replace($rule,['percent'=>110])];
ck(is_wp_error(shared_product_market_composed_net_review(70,null,'us-en','US',2,9600,'USD')),'market markup needs recomposition too');
$fixtureWooSettings['booking_experience_market_price_rules_v1']=[$rule,$rule];
ck(is_wp_error(shared_product_market_composed_net_review(70,null,'us-en','US',2,9600,'USD')),'ambiguous native market rules fail closed');
$fixtureWooSettings['booking_experience_market_price_rules_v1']=[$rule];
ck(is_wp_error(shared_product_market_composed_net_review(70,null,'us-en','EG',2,9600,'USD')),'other nationality cannot inherit scope');
ck(is_wp_error(shared_product_market_composed_net_review(70,null,'missing','US',2,9600,'USD')),'unapproved profile blocked');
$fixtureWooSettings['booking_experience_market_price_rules_v1']=[array_replace($rule,['profile_revision'=>0])];
ck(is_wp_error(shared_product_market_composed_net_review(70,null,'us-en','US',2,9600,'USD')),'stale approved profile revision rejected');
$fixtureWooSettings['booking_experience_market_price_rules_v1']=[$rule,array_replace($rule,['target_id'=>20,'nationality'=>'','percent'=>100])];
ck(is_wp_error(shared_product_market_composed_net_review(70,20,'us-en','US',2,9600,'USD')),'native rate precedence cannot fall back through broad rule');
$fixtureWooSettings['booking_experience_market_price_rules_v1']=[$rule,array_replace($rule,['target_id'=>20])];
$r=shared_product_market_composed_net_review(70,20,'us-en','US',2,9600,'USD');
ck(is_array($r)&&$r['market_rule_target_id']===20,'native exact rate rule supersedes parent tour');
$fixtureWooSettings['booking_experience_market_price_rules_v1']=[$rule];
$form=['receipt_operation'=>'prepare_request','receipt_review_nonce'=>'fixture:mad4b_receipt_review_70','receipt_tier_id'=>'90','receipt_departure'=>'2026-12-12','receipt_stage_key'=>'package-market','receipt_json'=>wp_json_encode(['contract'=>'mad4b.package-market-preview-request.v1','tour_id'=>70,'nationality'=>'US','target_currency'=>'USD','scenarios'=>$scenarios,'market_profile_id'=>'us-en','market_rate_id'=>null])];
$r=$ledger::receiptReviewRequest(70,$form);ck(is_array($r)&&$r['market_candidate_sha256']===$m['market_candidate_sha256'],'existing ledger routes market review');
$form['receipt_operation']='apply_signed';ck(is_wp_error($ledger::receiptReviewRequest(70,$form))&&$intakeWrites===$count,'market review cannot be written as signed price');

// Scoped price approval signs original market, financial and tax evidence together.
$priceStatement=['contract'=>'mad4b.package-scoped-price-review.v1','tour_id'=>70,'package_id'=>90,'departure'=>'2026-12-12','nationality'=>'US','target_currency'=>'USD','scenarios'=>$scenarios,'market_profile_id'=>'us-en','market_rate_id'=>null,'market_candidate_sha256'=>$m['market_candidate_sha256'],'tax_configuration_sha256'=>$m['occupancy_candidate']['tax_configuration_sha256'],'tax_treatment'=>'standard_taxable_net_exclusive_shop_base','tax_document_ref'=>'fixture:tax-treatment','tax_document_sha256'=>str_repeat('d',64),'approval_ref'=>'fixture:scoped-commercial-price'];
$before=$meta;$count=$intakeWrites;
$req=$generic::packageScopedPriceReview(70,90,'2026-12-12',$priceStatement,true);
if(is_wp_error($req))echo 'SCOPED PRICE ERROR '.$req->get_error_code().PHP_EOL;
ck(is_array($req)&&$req['amount']==='48.00'&&!$req['scoped_price_approved']&&$meta===$before,'scoped price request binds exact three-cohort candidate and tax review without write');
ck(is_wp_error($generic::packageScopedPriceReview(70,90,'2026-12-12',$priceStatement)),'unsigned candidate cannot become commercial scoped price');
$env=$req['envelope'];$signedPrice=$priceStatement;$signedPrice['commercial_approval']=$env['proof']+['signature_b64'=>base64_encode(sodium_crypto_sign_detached($env['message'],$sk))];
$r=$generic::packageScopedPriceReview(70,90,'2026-12-12',$signedPrice);
ck(is_array($r)&&$r['scoped_price_approved']&&$r['tax_policy_verified']&&$r['tax_scope']==='reviewed_shop_base_standard_only'&&!$r['rate_generation_ready']&&!$r['checkout_ready'],'signed exact nationality price and tax scenario approved, not generation or checkout');
ck($r['net_person_minor']===['single'=>5334,'double'=>4800,'triple'=>4623]&&count($r['cohort_evidence'])===3,'signed scoped price retains independent cohort evidence and native net values');
ck(is_wp_error($rp::approvedPackagePrice($r,70,90,$w,$sr,$cp)),'scope-specific approval cannot enter unscoped Rate Planner contract');
foreach(['tax_treatment'=>'tax_exempt','tax_document_sha256'=>'bad','market_candidate_sha256'=>str_repeat('0',64),'tax_configuration_sha256'=>str_repeat('0',64),'nationality'=>'EG','target_currency'=>'EUR','departure'=>'2026-12-13'] as $k=>$v)ck(is_wp_error($generic::packageScopedPriceReview(70,90,'2026-12-12',array_replace($priceStatement,[$k=>$v]),true)),'scoped price rejects invalid '.$k);
$bad=$signedPrice;$bad['approval_ref']='changed';ck(is_wp_error($generic::packageScopedPriceReview(70,90,'2026-12-12',$bad)),'altered commercial review signature rejected');
ck(is_wp_error($generic::verifiedPackageScopedPriceReadback(70,90,'2026-12-12','US','USD','us-en')),'unpersisted scoped approval not accepted as stored evidence');
$form=['receipt_operation'=>'prepare_request','receipt_review_nonce'=>'fixture:mad4b_receipt_review_70','receipt_tier_id'=>'90','receipt_departure'=>'2026-12-12','receipt_stage_key'=>'package-scoped-price','receipt_json'=>wp_json_encode($priceStatement)];
$r=$ledger::receiptReviewRequest(70,$form);ck(is_array($r)&&!$r['scoped_price_approved'],'original ledger routes scoped commercial signing request');
$form['receipt_operation']='preview_signed';$form['receipt_json']=wp_json_encode($signedPrice);$v=$ledger::receiptReviewRequest(70,$form);ck(is_array($v)&&$v['contract']==='mad4b.package-scoped-price-intake-preview.v1'&&!$v['saved']&&$intakeWrites===$count,'shared intake preview read-only');
$form['receipt_operation']='apply_signed';$form['receipt_preview_sha256']=str_repeat('0',64);ck(is_wp_error($ledger::receiptReviewRequest(70,$form))&&$intakeWrites===$count,'stale scoped price preview blocked');
$form['receipt_preview_sha256']=$v['preview_sha256'];$r=$ledger::receiptReviewRequest(70,$form);ck(is_array($r)&&$r['status']==='scoped_price_recorded'&&$intakeWrites===$count+1,'scoped commercial price persisted through original writer');
$r=$generic::verifiedPackageScopedPriceReadback(70,90,'2026-12-12','US','USD','us-en');ck(is_array($r)&&$r['saved']&&$r['scoped_price_approved']&&!$r['rate_generation_ready'],'stored scoped price revalidated');
$form['receipt_operation']='preview_signed';$v=$ledger::receiptReviewRequest(70,$form);$form['receipt_operation']='apply_signed';$form['receipt_preview_sha256']=$v['preview_sha256'];$r=$ledger::receiptReviewRequest(70,$form);ck(is_array($r)&&$r['status']==='unchanged'&&$intakeWrites===$count+1,'scoped price replay idempotent');
$taxRates=[1=>['rate'=>'10.0000','compound'=>'no']];ck(is_wp_error($generic::verifiedPackageScopedPriceReadback(70,90,'2026-12-12','US','USD','us-en')),'native tax drift invalidates persisted price');$taxRates=[1=>['rate'=>'14.0000','compound'=>'no']];
$profitRules[0]['values']['percent']=26;ck(is_wp_error($generic::verifiedPackageScopedPriceReadback(70,90,'2026-12-12','US','USD','us-en')),'native profit drift invalidates persisted price');$profitRules[0]['values']['percent']=25;
$fixtureWooSettings['booking_experience_market_price_rules_v1']=[array_replace($rule,['percent'=>90])];ck(is_wp_error($generic::verifiedPackageScopedPriceReadback(70,90,'2026-12-12','US','USD','us-en')),'market adjustment invalidates persisted price');$fixtureWooSettings['booking_experience_market_price_rules_v1']=[$rule];
ck(is_wp_error($generic::verifiedPackageScopedPriceReadback(70,90,'2026-12-12','EG','USD','us-en')),'stored approval never inherited by different nationality');

$fixtureScopedGeneration=true;
$terms['property-types'][96]=new WP_Term(96,'hotel');$termMeta[96]['mad4b_is_accommodation_v1']='1';
$termMeta[90]['stars_tier']='';$termMeta[2]['destination_type']='city';$termMeta[101]['destination_type']='country';
$meta[60]['prop_use_in_tour_rate_generation']='1';
require dirname(__DIR__,3).(($argv[1]??'')==='native'?'/wp-content/plugins/mad4b-commerce/modules/commerce/native-package-commercial/':'/wp-content/mu-plugins/').'mad4b-company-package-levels-v1.php';

$guardReview=$guard::review(70,90,'2026-12-12','2026-12-12');ck($guardReview['ready'],'real stage guard admits exact itinerary destination and hotel source: '.wp_json_encode([$guardReview['blockers'],$guardReview['stages']]));
class MAD4B_Lifecycle_Access {static function can($cap){return current_user_can($cap);}}
class FixtureScopedCommercePolicy {static function resolve($tour,$rate=null,$market='',$channel='web'){return ['policy_revision'=>1,'provenance'=>[],'status'=>'active','site_uuid'=>'fixture-site','effective'=>['pricing_source'=>'rate_engine','tax_mode'=>$GLOBALS['fixtureGeneratorTaxMode']??'woocommerce'],'policy_digest'=>str_repeat('a',64)];}}
class_alias(FixtureScopedCommercePolicy::class,'Commerce\Composition\CompanyCommercePolicy');
$fixtureWooSettings['mad4b_rate_authoring_enabled']=true;
require dirname(__DIR__,3).'/wp-content/plugins/mad4b-commerce/legacy-mu-tree/shared-product-core/pricing/rate-generation.php';
$native=Shared_Product_Rate_Generation::class;
$r=$generic::verifiedPackageScopedPriceReadback(70,90,'2026-12-12','US','USD','us-en');
$generationRequest=['kind'=>'tour','parent_id'=>70,'package_term_id'=>90,'valid_from'=>'2026-12-12','valid_to'=>'2026-12-12','package_scoped_price'=>['nationality'=>'US','currency'=>'USD','market_profile_id'=>'us-en','approval_sha256'=>$r['approval_sha256']]];
$fixtureGeneratorProperties=[60];$fixtureGeneratorEnabled=true;
$before=$meta;$writes=$intakeWrites;
$admitted=$native::scopedPriceInput($generationRequest);
if(is_wp_error($admitted))echo 'GEN ADMISSION '.$admitted->get_error_code().PHP_EOL;
ck(is_array($admitted)&&$admitted['native_input']['amount']==='48.00'&&$admitted['scope']['net_person_minor']===['single'=>5334,'double'=>4800,'triple'=>4623],'native generator derives input from persisted approved scope only');
ck(is_wp_error($native::scopedPriceInput($generationRequest+['amount'=>'1'])),'caller cannot override approved scoped amount');
$bad=$generationRequest;$bad['package_scoped_price']['approval_sha256']=str_repeat('0',64);
ck(is_wp_error($native::scopedPriceInput($bad)),'incorrect approval hash rejected');
$bad=$generationRequest;$bad['valid_to']='2026-12-13';ck(is_wp_error($native::scopedPriceInput($bad)),'exact departure cannot be extrapolated');
$fixtureGeneratorTaxMode='manual_review';ck(is_wp_error($native::scopedPriceInput($generationRequest)),'incompatible native commerce policy blocks generation');unset($fixtureGeneratorTaxMode);
$plan=$native::prepare($generationRequest);
if(is_wp_error($plan))echo 'GEN PREPARE '.$plan->get_error_code().PHP_EOL;
ck(is_array($plan)&&$plan['meta']['single_price']==='53.34'&&$plan['meta']['double_price']==='48.00'&&$plan['meta']['triple_price']==='46.23'&&$plan['meta']['_mad4b_package_market_scope_v1']['nationality']==='US'&&$plan['post_status']==='draft','native generator plan preserves exact prices and scope');
ck($meta===$before&&$intakeWrites===$writes,'scoped price admission and generation preview are read-only');
$fixtureGeneratorProperties=[60,61];$v=$native::prepare($generationRequest);ck(is_wp_error($v),'extra accommodation alternative cannot enter scoped price');$fixtureGeneratorProperties=[60];
$created=$native::create($generationRequest);if(is_wp_error($created))echo 'GEN CREATE '.$created->get_error_code().PHP_EOL;
ck(is_array($created)&&$created['status']==='created'&&get_post_status($created['post_id'])==='draft','original generator creates stopped scoped draft');
$newRate=$created['post_id'];$scope=get_post_meta($newRate,'_mad4b_package_market_scope_v1',true);
ck($scope['rate_id']===$newRate&&$scope['nationality']==='US'&&get_post_meta($newRate,'stop_sale',true)==='1'&&get_post_meta($newRate,'avilabile_status',true)==='0','actual generated ID and restrictive marker readback');
ck(get_post_meta($newRate,'_mad4b_package_scoped_price_scenarios_v1',true)===$scenarios&&get_post_meta($newRate,'_mad4b_package_scoped_stage_source_sha256',true)===$admitted['stage_source_digest'],'draft retains original per-cohort transport and guide dimensions and stage provenance');
$again=$native::create($generationRequest);ck(is_array($again)&&$again['status']==='reused'&&$again['post_id']===$newRate,'unchanged approved scope reuses native draft');
$meta[$newRate]['_mad4b_package_market_scope_v1']['nationality']='EG';ck(is_wp_error($native::create($generationRequest)),'modified draft market scope rejected on retry');$meta[$newRate]['_mad4b_package_market_scope_v1']=$scope;
$taxRates=[1=>['rate'=>'10.0000','compound'=>'no']];ck(is_wp_error($native::create($generationRequest)),'drift in underlying tax blocks reuse');$taxRates=[1=>['rate'=>'14.0000','compound'=>'no']];
ck(count($fixtureGeneratedPosts)===1&&!$intakeLocks,'no duplicate draft or leaked native lock');
$oldFingerprint=$meta[$newRate][$native::META];$meta[$newRate][$native::META]=str_repeat('b',64);
$v=$native::create($generationRequest);ck(is_wp_error($v)&&$v->get_error_code()==='rate_generator_scoped_draft_reconciliation_required'&&count($fixtureGeneratedPosts)===1,'same scoped identity with different evidence fingerprint requires reconciliation not second draft');$meta[$newRate][$native::META]=$oldFingerprint;


$opts=['tour_ids'=>[70],'from'=>'2026-12-01','to'=>'2026-12-31','locale_mode'=>'inherit','auto_recheck'=>false,'accommodation'=>'auto'];
$before=$meta;$writes=$intakeWrites;
$d=$generic::discoverPackageScopedPrices(70,$opts['from'],$opts['to']);
ck(is_array($d)&&count($d['prices'])===1&&!$d['issues']&&$d['prices'][0]['approval_sha256']===$r['approval_sha256'],'discover persisted scoped price from original meta key');
$d=$generic::discoverPackageScopedPrices(70,'2026-12-13','2026-12-31');ck(!$d['prices']&&$d['outside_period_count']===1,'discovery respects exact departure not season extrapolation');
$sc=$rp::scopedCandidates(70,70,$opts);
ck(count($sc['candidates'])===1&&$sc['candidates'][0]['input']==$generationRequest&&$sc['candidates'][0]['existing_ids']===[$newRate],'native planner discovers existing scoped draft without client price');
$scopedCandidate=$sc['candidates'][0];ck($scopedCandidate['window']['from']==='2026-12-12'&&$scopedCandidate['window']['to']==='2026-12-12'&&$scopedCandidate['identity']['nationality']==='US'&&$scopedCandidate['identity']['market_profile_id']==='us-en','scoped candidate key binds exact market and date');
ck($sc===$rp::scopedCandidates(70,70,$opts)&&$meta===$before&&$intakeWrites===$writes,'discovery and native scoped planning stable and read-only');
$slotKeys=array_values(array_filter(get_post_custom_keys(70),static fn($k)=>str_starts_with($k,'_mad4b_package_scoped_price_v1_')));$priceSlot=$slotKeys[0];
$meta[70]['_mad4b_package_scoped_price_v1_'.str_repeat('0',64)]=$meta[70][$priceSlot];
$d=$generic::discoverPackageScopedPrices(70,$opts['from'],$opts['to']);ck(count($d['prices'])===1&&count($d['issues'])===1&&$d['issues'][0]['error']==='package_scoped_discovery_invalid_slot','misaddressed stored approval is reported not reused');
unset($meta[70]['_mad4b_package_scoped_price_v1_'.str_repeat('0',64)]);
$oldPrice=$meta[70][$priceSlot];$meta[70][$priceSlot]['commercial_approval']['expires_epoch']=time()-1;
$d=$generic::discoverPackageScopedPrices(70,$opts['from'],$opts['to']);ck(!$d['prices']&&count($d['issues'])===1,'expired stored approval is excluded from planner');$meta[70][$priceSlot]=$oldPrice;
$sc=$rp::scopedCandidates(70,70,array_replace($opts,['accommodation'=>'exclude']));ck($sc['candidates'][0]['input']===null&&in_array('rate_plan_scoped_stay_exclusion_invalid',$sc['candidates'][0]['reasons'],true),'planner cannot omit verified accommodation');
$fixtureDeniedCaps=['manage_woocommerce'];ck(is_wp_error($generic::discoverPackageScopedPrices(70,$opts['from'],$opts['to'])),'discovery respects pricing permission');$fixtureDeniedCaps=[];
$emit=new ReflectionMethod($rp,'emit');$result=$emit->invoke(null,$scopedCandidate);
ck($result['state']==='reused'&&$result['post_id']===$newRate&&count($fixtureGeneratedPosts)===1,'planner emit delegates to original scoped generator without generic refresh');
$meta[$newRate]['double_price']='1.00';$result=$emit->invoke(null,$scopedCandidate);ck(isset($result['error'])&&$meta[$newRate]['double_price']==='1.00','planner does not overwrite manually changed scoped draft');$meta[$newRate]['double_price']='48.00';
$taxRates=[1=>['rate'=>'10.0000','compound'=>'no']];$result=$emit->invoke(null,$scopedCandidate);ck(isset($result['error'])&&count($fixtureGeneratedPosts)===1,'stale candidate cannot write after tax drift');$taxRates=[1=>['rate'=>'14.0000','compound'=>'no']];
$fixtureGeneratorPlan=true;$meta[70]['start_price']='';
$full=$rp::plan($opts);if(is_wp_error($full))echo 'FULL PLAN ERROR '.$full->get_error_code().PHP_EOL;
ck(is_array($full)&&count(array_filter($full['candidates'],static fn($c)=>$c['source']['kind']==='approved_scoped_composition'))===1,'original automatic plan discovers independent scoped candidate across requested month');
ck(count(array_filter($full['candidates'],static fn($c)=>$c['source']['kind']!=='approved_scoped_composition'&&$c['input']!==null))===0,'general seasonal candidate never borrows scoped price');
unset($fixtureGeneratorPlan);
$snapshotKey='_mad4b_scoped_rate_owned_snapshot_v1';$journalKey='_mad4b_scoped_rate_reconciliation_pending_v1';
ck(is_array($meta[$newRate][$snapshotKey])&&$meta[$newRate][$snapshotKey]['double_price']==='48.00','native draft records generator-owned storage snapshot');
$meta[70][$priceSlot]['commercial_approval']['expires_epoch']=time()-1;
$renewed=array_replace($priceStatement,['approval_ref'=>'fixture:renewed-scoped-price']);
$req=$generic::packageScopedPriceReview(70,90,'2026-12-12',$renewed,true);ck(is_array($req),'new signed approval request for same scope');
$env=$req['envelope'];$renewed['commercial_approval']=$env['proof']+['signature_b64'=>base64_encode(sodium_crypto_sign_detached($env['message'],$sk))];
$args=[70,90,'2026-12-12',0,'US',0,null,null,null,$renewed];
$v=$generic::packageCoverageIntakePreview(...$args);
$r2=$generic::packageCoverageIntakeApply(...array_merge($args,[$v['preview_sha256']]));
ck(is_array($r2)&&$r2['status']==='scoped_price_replaced','renewed scoped price persisted through original intake');
$renewedRequest=$generationRequest;$renewedRequest['package_scoped_price']['approval_sha256']=$r2['approval_sha256'];
$before=$meta;$meta[$newRate]['double_price']='1.00';
$r2=$native::create($renewedRequest);ck(is_wp_error($r2)&&$meta[$newRate]['double_price']==='1.00'&&!isset($meta[$newRate][$journalKey]),'renewal refuses manual price changes before journaling');$meta[$newRate]['double_price']='48.00';
$statuses[$newRate]='publish';ck(is_wp_error($native::create($renewedRequest))&&!isset($meta[$newRate][$journalKey]),'renewal never edits published rate');$statuses[$newRate]='draft';
$oldSnapshot=$meta[$newRate][$snapshotKey];unset($meta[$newRate][$snapshotKey]);ck(is_wp_error($native::create($renewedRequest))&&count($fixtureGeneratedPosts)===1,'legacy draft without ownership snapshot requires review');$meta[$newRate][$snapshotKey]=$oldSnapshot;
$meta[$newRate]['fixture_editor_note']='preserved';
$sc=$rp::scopedCandidates(70,70,$opts);$candidate=$sc['candidates'][0];
$r2=$emit->invoke(null,$candidate);if(isset($r2['error']))echo 'RENEW ERROR '.$r2['error'].PHP_EOL;
ck($r2['state']==='reconciled_scoped_draft'&&$r2['post_id']===$newRate&&count($fixtureGeneratedPosts)===1,'planner reconciles renewed approval into same native draft ID');
ck($meta[$newRate]['fixture_editor_note']==='preserved'&&$meta[$newRate]['_mad4b_package_scoped_price_approval_sha256']===$renewedRequest['package_scoped_price']['approval_sha256']&&!isset($meta[$newRate][$journalKey])&&$meta[$newRate]['stop_sale']==='1','reconciliation preserves unowned metadata and stopped status');
$r2=$native::create($renewedRequest);ck(is_array($r2)&&$r2['status']==='reused'&&$r2['post_id']===$newRate,'renewed draft replay idempotent');
$meta[$newRate][$journalKey]=['contract'=>'fixture:interrupted'];
ck(is_wp_error($native::create($renewedRequest))&&is_wp_error(shared_product_package_market_scope_review($newRate,[],[])),'pending reconciliation is held by generator and booking guard');
unset($meta[$newRate][$journalKey]);

class FixtureRatePlanAbility {
 function __construct(public array $args){}
 function get_meta(){return $this->args['meta'];}
 function get_input_schema(){return $this->args['input_schema'];}
 function execute($i){return ($this->args['permission_callback'])()?($this->args['execute_callback'])($i):new WP_Error('permission_denied');}
}

// The existing Rate Planner abilities are projected only from owned live registrations.
$fixtureGeneratorPlan=true;
$rp::registerAbilities();
ck(wp_has_ability('mad4b/rate-plan-preview')&&!wp_has_ability('mad4b/rate-plan-generate'),'preview registered but absent native persistence provider not advertised');
$rows=$rp::projectAbilities([]);
ck(array_keys($rows)===['rate-plan-preview']&&$rows['rate-plan-preview']['trust_class']==='informational'&&$rows['rate-plan-preview']['production_policy']==='deny','original preview projected as discovery without invented grant');
$ability=wp_get_ability('mad4b/rate-plan-preview');$before=$meta;$writes=$intakeWrites;
$v=$ability->execute(['options'=>$opts]);
ck(is_array($v)&&count(array_filter($v['candidates'],static fn($c)=>$c['source']['kind']==='approved_scoped_composition'))===1&&$meta===$before&&$intakeWrites===$writes,'registered native preview executes real scoped planner read-only');
ck(is_wp_error($ability->execute(['options'=>$opts,'generate'=>true]))&&is_wp_error($ability->execute(['options'=>'invalid'])),'native preview rejects write-shaped and malformed input');
$fixtureDeniedCaps=['commerce_manage_pricing'];ck(is_wp_error(($ability->args['execute_callback'])(['options'=>$opts])),'direct callback cannot bypass original permission');$fixtureDeniedCaps=[];
$fixtureAbilityRegistry['mad4b/rate-plan-preview']=new FixtureRatePlanAbility($ability->args);
ck(!$rp::projectAbilities([]),'same-name foreign ability object excluded');$fixtureAbilityRegistry['mad4b/rate-plan-preview']=$ability;
$ability->args['meta']['annotations']['readonly']=false;ck(!$rp::projectAbilities([]),'metadata drift excludes preview');$ability->args['meta']['annotations']['readonly']=true;
$ability->args['input_schema']['additionalProperties']=true;ck(!$rp::projectAbilities([]),'schema drift excludes preview');$ability->args['input_schema']['additionalProperties']=false;
$fixtureRegistering=true;ck(!$rp::projectAbilities([]),'discovery avoids recursive registration');$fixtureRegistering=false;
$rp::registerAbilities();ck(wp_get_ability('mad4b/rate-plan-preview')===$ability,'registration idempotent');
class FixtureRatePlanAlertOwner {static function reconcile_rate_plan(...$a){return ['status'=>'fixture'];}}
class_alias(FixtureRatePlanAlertOwner::class,'MAD4B_SCP_Content_Readiness_Alerts');
$rp::registerAbilities();$rows=$rp::projectAbilities([]);
ck(array_keys($rows)===['rate-plan-preview','rate-plan-generate']&&$rows['rate-plan-generate']['remote_ability']==='mad4b/rate-plan-generate'&&$rows['rate-plan-generate']['authority_surface']==='mad4b-write'&&$rows['rate-plan-generate']['human_decision_required']&&$rows['rate-plan-generate']['trust_class']==='informational','write descriptor appears only with callable native persistence owner');
$write=wp_get_ability('mad4b/rate-plan-generate');
ck($write->get_meta()['annotations']===['readonly'=>false,'destructive'=>true,'idempotent'=>false]&&is_wp_error($write->execute(['options'=>['from'=>'invalid']])),'write metadata reflects draft reconciliation and invalid input never writes');
$before=$meta;$writes=$intakeWrites;
ck(in_array('expected_plan_sha256',$write->get_input_schema()['required'],true),'write descriptor requires reviewed plan digest');
ck(is_wp_error($write->execute(['options'=>$opts])),'write requires exact preview digest');
ck($write->execute(['options'=>$opts,'expected_plan_sha256'=>str_repeat('0',64)])->get_error_code()==='rate_plan_changed_replan_required'&&$meta===$before&&$intakeWrites===$writes,'stale reviewed plan rejected before persistence');
ck(is_wp_error($write->execute(['options'=>$opts,'expected_plan_sha256'=>'bad']))&&$meta===$before,'invalid digest rejected before persistence');
class MAD4B_SCP_Addon_Registry {static function execution_binding($id){return $GLOBALS['fixtureRatePlannerBinding']??new WP_Error('mad4b_addon_pair_not_certified');}}
$rows=$rp::projectAbilities([]);ck($rows['rate-plan-preview']['trust_class']==='informational','uncertified read remains informational');
$fixtureRatePlannerBinding=['provider_id'=>'commerce','pair_fingerprint'=>str_repeat('a',64),'certification_fingerprint'=>str_repeat('b',64)];
$rows=$rp::projectAbilities([]);ck($rows['rate-plan-preview']['trust_class']==='certified_addon'&&$rows['rate-plan-preview']['provider']==='commerce'&&$rows['rate-plan-generate']['trust_class']==='informational','read uses exact existing certification while write remains governed separately');
$fixtureRatePlannerBinding['certification_fingerprint']='bad';ck($rp::projectAbilities([])['rate-plan-preview']['trust_class']==='informational','malformed binding cannot upgrade discovery trust');
unset($fixtureRatePlannerBinding);
$fixtureWooSettings['mad4b_rate_authoring_enabled']=false;ck(!$rp::projectAbilities([])&&is_wp_error($ability->execute(['options'=>$opts])),'disabled native authoring withdraws descriptors and execution');$fixtureWooSettings['mad4b_rate_authoring_enabled']=true;
ck($rp::projectAbilities(['rate-plan-preview'=>['sentinel'=>true]])['rate-plan-preview']===['sentinel'=>true],'existing catalog row preserved');
unset($fixtureGeneratorPlan);
unset($fixtureGeneratorEnabled,$fixtureScopedGeneration);



unset($fixtureItineraryHash,$guideCostFixture,$fixtureWooSettings,$fixtureMarkets);


// Booking v2 actual validation and preview path with isolated native quote/schedule boundaries.
define('MAD4B_BOOKING_V2_READONLY_ENABLED',true);
define('MAD4B_COMMERCE_RUNTIME_ENABLED',true);
function shared_product_mode_policies(){return ['tour'=>['strategy'=>'rate_occupancy','enabled'=>true,'minimum_travelers'=>1,'maximum_travelers'=>3]];}
$meta[70]['tour_mode']='tour';
require dirname(__DIR__,3).'/wp-content/plugins/mad4b-commerce/legacy-mu-tree/shared-product-core/pricing/strategy-registry.php';
require dirname(__DIR__,3).'/wp-content/plugins/mad4b-commerce/legacy-mu-tree/shared-product-core/pricing/booking-configuration-v2.php';
class MAD4B_SCP_Market_Context {static function current(){return $GLOBALS['fixtureMarketContext']??[];}}
class Shared_Product_Nationality_Source {
 static function available(){return true;}
 static function selected(){return ETG_Traveller_Nationality_Switcher::selected();}
 static function valid($v){return ETG_Traveller_Nationality_Switcher::valid($v);}
 static function validate_list($v){if(!is_array($v)||!array_is_list($v))return new WP_Error('fixture_passport_list');foreach($v as $x)if(!self::valid($x))return new WP_Error('fixture_passport_value');return $v;}
}
function shared_product_rate_locale_decision($rate,$tour){return ['allowed'=>true];}
function shared_product_booking_modes_from_taxonomy($id){return ['modes'=>['private','group']];}
function shared_product_taxonomy_season_context($id,$rate,$date,$term){return ['term_id'=>null];}
class Shared_Product_Scheduling_Eligibility {static function decide(...$a){return ['booking_eligibility'=>['status'=>'eligible','reason_code'=>'fixture']];}}
function shared_product_booking_configuration_quote($rate,$aud,$occupancy,$selection){$v=$GLOBALS['fixtureScopedNet'][$occupancy]*$selection['quantities']['persons']/100;return ['currency'=>$GLOBALS['fixtureScopedCurrency']??'USD','total'=>$v,'base_extended_amount'=>$v,'unit'=>'person','unit_quantity'=>$selection['quantities']['persons']];}
function shared_product_last_minute_quote_adjust_v1($q,$c){$delta=$GLOBALS['fixtureLateDelta']??0;$q['total']+=$delta;$q['lines'][0]['amount']+=$delta;return $q;}
$fixtureMarkets=['us-en'=>['profile_id'=>'us-en','authority_status'=>'site_approved','site_uuid'=>'fixture-site','revision'=>1,'country'=>'US','language'=>'en']];
$fixtureMarketContext=['selected_source'=>'explicit_woocommerce_session','selected_market'=>$fixtureMarkets['us-en'],'language'=>'en'];
$fixtureWooSettings=['booking_experience_market_price_rules_v1'=>[$rule]];
$meta[20]['related_tour_id']=70;$meta[20]['related_package_term_id']=90;$meta[20]['tour_rate_start_date']='2026-12-12';$meta[20]['tour_rate_end_date']='2026-12-12';
$fixtureScopedNet=['single'=>5334,'double'=>4800,'triple'=>4623];
$marker=['contract'=>'mad4b.package-market-rate-scope.v1','rate_id'=>20,'tour_id'=>70,'package_id'=>90,'departure'=>'2026-12-12','market_profile_id'=>'us-en','profile_revision'=>1,'site_uuid'=>'fixture-site','nationality'=>'US','currency'=>'USD','net_person_minor'=>$fixtureScopedNet,'candidate_sha256'=>str_repeat('e',64),'expires_epoch'=>time()+3600];
$payload=['schema_version'=>2,'tour_id'=>70,'source'=>'rate','rate_id'=>20,'travel_date'=>'2026-12-12','audience'=>'general','occupancy'=>'double','quantities'=>['persons'=>2],'selections'=>['package_term_id'=>90],'traveller_nationalities'=>['US','US'],'age_context'=>['children'=>0,'infants'=>0,'child_ages'=>[],'infant_ages'=>[]],'booking_intent'=>'quote'];
$v=shared_product_booking_v2_validate($payload);if(is_wp_error($v))echo 'BOOKING VALIDATE '.$v->get_error_code().PHP_EOL;
ck(is_array($v)&&!isset($v['package_market_scope_review']),'legacy rate validation unchanged before scope marker');
$meta[20]['_mad4b_package_market_scope_v1']=$marker;
$v=shared_product_booking_v2_validate($payload);if(is_wp_error($v))echo 'SCOPE VALIDATE '.$v->get_error_code().PHP_EOL;
ck(is_array($v)&&$v['package_market_scope_review']['net_minor']===9600,'native Booking v2 validates exact explicit nationality adult cohort and scope');
$q=shared_product_booking_v2_preview($payload);if(is_wp_error($q))echo 'SCOPE PREVIEW '.$q->get_error_code().PHP_EOL;
ck(is_array($q)&&$q['total']===96.0&&!$q['checkout_ready']&&$q['package_market_scope_review']['restricted'],'native final quote preserves composed market net');
foreach(['traveller_nationalities'=>['US','EG'],'travel_date'=>'2026-12-13','occupancy'=>'single','booking_intent'=>'request'] as $f=>$bad)ck(is_wp_error(shared_product_booking_v2_validate(array_replace($payload,[$f=>$bad]))),'native scope blocks mismatched '.$f);
$bad=$payload;unset($bad['age_context']);ck(is_wp_error(shared_product_booking_v2_validate($bad)),'explicit adult-only declaration required');
$bad=$payload;unset($bad['traveller_nationalities']);ck(is_wp_error(shared_product_booking_v2_validate($bad)),'passenger nationality preference alone not enough');
$bad=array_replace($payload,['occupancy'=>'single','quantities'=>['persons'=>1],'traveller_nationalities'=>['US']]);$q=shared_product_booking_v2_preview($bad);ck(is_array($q)&&$q['package_market_scope_review']['net_minor']===5334,'single uses independent native price');unset($bad['traveller_nationalities']);$fixtureSelectedNationality='US';ck(is_wp_error(shared_product_booking_v2_validate($bad)),'single saved nationality switcher cannot substitute explicit list');
$bad=array_replace($payload,['occupancy'=>'triple','quantities'=>['persons'=>3],'traveller_nationalities'=>['US','US','US']]);$q=shared_product_booking_v2_preview($bad);ck(is_array($q)&&$q['package_market_scope_review']['net_minor']===13869,'triple uses independent native price');
$fixtureMarketContext['selected_market']['revision']=2;ck(is_wp_error(shared_product_booking_v2_validate($payload)),'stale session market profile rejected');$fixtureMarketContext['selected_market']['revision']=1;
$fixtureWooSettings['booking_experience_market_price_rules_v1']=[array_replace($rule,['percent'=>90])];ck(is_wp_error(shared_product_booking_v2_preview($payload)),'changed market adjustment rejected before preview');$fixtureWooSettings['booking_experience_market_price_rules_v1']=[$rule];
$fixtureLateDelta=-1;ck(shared_product_booking_v2_preview($payload)->get_error_code()==='booking_v2_package_market_composed_price_changed','last minute strategy cannot erode scoped price');unset($fixtureLateDelta);
$fixtureScopedCurrency='EUR';ck(is_wp_error(shared_product_booking_v2_preview($payload)),'unapproved display currency conversion rejected');unset($fixtureScopedCurrency);
$meta[20]['_mad4b_package_market_scope_v1']['expires_epoch']=time()-1;ck(is_wp_error(shared_product_booking_v2_validate($payload)),'expired restriction evidence rejected');
$meta[20]['_mad4b_package_market_scope_v1']='malformed';ck(is_wp_error(shared_product_booking_v2_validate($payload)),'malformed scope cannot fall back to unscoped rate');
unset($meta[20]['_mad4b_package_market_scope_v1']);
ck(is_array(shared_product_booking_v2_preview($payload)),'unmarked legacy rate still uses native preview');

function do_action(...$a){}
require dirname(__DIR__,3).'/wp-content/plugins/mad4b-commerce/modules/commerce/native-package-commercial/mad4b-company-pricing-native-selection-v2.php';
$meta[20]['_mad4b_package_market_scope_v1']=$marker;
$fixtureAutoRateIds=[20];
$auto=$payload;unset($auto['rate_id']);
$v=shared_product_booking_v2_validate($auto);if(is_wp_error($v))echo 'AUTO VALIDATE '.$v->get_error_code().PHP_EOL;
ck(is_array($v)&&$v['rate_id']===20&&$v['policy_rate_selection_receipt']['candidate_count']===1,'native automatic rate selector reuses exact scoped preview');
$auto['traveller_nationalities']=['EG','EG'];
$v=shared_product_booking_v2_validate($auto);
ck(is_wp_error($v)&&$v->get_error_code()==='mad4b_rate_no_eligible_candidate','automatic selection excludes mismatched nationality rather than quoting scoped rate');
unset($fixtureAutoRateIds,$meta[20]['_mad4b_package_market_scope_v1']);

function get_woocommerce_currencies(){return ['USD'=>'Dollar','EGP'=>'Pound','EUR'=>'Euro','GBP'=>'Pound'];}
function shared_product_unit_glossary($type,$field){return ['values'=>['per_person'=>'Per person']];}
function __($s,$domain=''){return $s;}
function get_post_field($name,$id){return '';}
function get_post_type_object($type){return (object)['cap'=>(object)['create_posts'=>'edit_posts'],'show_ui'=>true,'labels'=>(object)['singular_name'=>$type]];}
function wp_generate_uuid4(){return 'fixture-generator-lock';}
function wp_insert_post($p,$err=false){$id=1000+count($GLOBALS['fixtureGeneratedPosts']??[]);$GLOBALS['fixtureGeneratedPosts'][$id]=$p;$GLOBALS['statuses'][$id]=$p['post_status'];$GLOBALS['meta'][$id]=$p['meta_input'];return $id;}
function wp_delete_post($id,$force=false){unset($GLOBALS['fixtureGeneratedPosts'][$id],$GLOBALS['statuses'][$id],$GLOBALS['meta'][$id]);return true;}

function get_post_custom_keys($id){return array_keys($GLOBALS['meta'][$id]??[]);}

function delete_post_meta($id,$key,$value=''){if(!array_key_exists($key,$GLOBALS['meta'][$id]??[])||($value!==''&&$GLOBALS['meta'][$id][$key]!==$value))return false;unset($GLOBALS['meta'][$id][$key]);return true;}

function wp_register_ability($name,$args){return $GLOBALS['fixtureAbilityRegistry'][$name]=new FixtureRatePlanAbility($args);}
function wp_has_ability($name){return isset($GLOBALS['fixtureAbilityRegistry'][$name]);}
function wp_get_ability($name){return $GLOBALS['fixtureAbilityRegistry'][$name]??null;}
function doing_action($name){return $GLOBALS['fixtureRegistering']??false;}
