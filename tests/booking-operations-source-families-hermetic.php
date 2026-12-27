<?php
// Hermetic source observation: no real users, orders, writes, or prices.
define('ABSPATH',__DIR__);
class WP_Error {function __construct(public string $code){}}
class WC_Order {function get_id(){return 44;}function get_meta($k,$s){return $GLOBALS['order_meta'][$k]??[];}}
function get_post_meta($id,$key,$single){return $GLOBALS['meta'][$id][$key]??'';}
function get_post_type($id){return $GLOBALS['types'][$id]??false;}
function get_post_status($id){return $GLOBALS['statuses'][$id]??'publish';}
function get_the_title($id){return 'Fixture '.$id;}
function get_post_types($args,$format){return array_unique(array_values($GLOBALS['types']));}
function post_type_exists($type){return in_array($type,$GLOBALS['types'],true);}
function get_post_type_object($type){return (object)['show_ui'=>true,'labels'=>(object)['singular_name'=>$type]];}
function sanitize_key($v){return preg_replace('/[^a-z0-9_-]/','',strtolower($v));}
function sanitize_text_field($v){return strip_tags($v);}
function wp_strip_all_tags($v){return strip_tags($v);}
function apply_filters($name,$v){return $v;}
function maybe_unserialize($v){return $v;}
function is_user_logged_in(){return false;}
function current_user_can($cap){return false;}
function service_channel_owner($type){return $type==='operational-services'?'operations':null;}
function shared_product_cruise_assigned_programs_v1($tour){return [20=>'Cruise programme'];}
class FixtureRelation {
 function get_args($key){return $key==='parent_object'?'posts::tours-and-activities':'posts::operational-services';}
 function get_children($id,$format){return [7,8,9];}
 function get_id(){return 42;}
}
function jet_engine(){return (object)['relations'=>new class{function get_active_relations(){return [new FixtureRelation];}}];}
$types=[1=>'tours-and-activities',2=>'tour-rates',3=>'properties',4=>'units',5=>'tours-and-activities',6=>'transportations',7=>'operational-services',8=>'operational-services',9=>'post',10=>'page'];
$statuses=[8=>'draft'];
$meta=[
1=>['_mad4b_package_accommodation_source_plan_v1'=>['stages'=>[['stage_key'=>'cairo','lodging_kind'=>'hotel','destination_key'=>'cairo','source_day_start'=>1,'nights'=>2]]],
'_mad4b_package_stay_verified_room_program_links_v1'=>['bindings'=>[['stage_key'=>'cairo','selected_property_id'=>3,'bookable_unit_ids'=>[4,6]]]],
'_mad4b_guide_day_coverage_v1'=>['statuses'=>['d1'=>'required','d2'=>'optional','d3'=>'none']],
'tour_optional_extras'=>[5],'tour_vehicles_transport_status'=>'1','vehicles_transport_services'=>[6,3],
'includes'=>[['included_item'=>'<b>Airport pickup</b>']]],
2=>['_booking_experience_stay_stages_v1'=>[['key'=>'cairo','required'=>true,'label'=>'Stay']],
'related_properties_id'=>[3], '_mad4b_guide_rate_inclusion_v1'=>['state'=>'review']]
];
$order_meta=['_mad4b_trip_amendments_v1'=>[['id'=>'existing','kind'=>'transport','source_id'=>6,'label'=>'Existing line']]];
require dirname(__DIR__).'/wp-content/plugins/mad4b-commerce/modules/commerce/mad4b-booking-operations-source-families-v1.php';
$c='MAD4B_Booking_Operations_Source_Families_V1';
function ck($v,$m){if(!$v)throw new RuntimeException($m);echo "PASS $m\n";}
ck($c::search('',1) instanceof WP_Error,'unauthenticated catalog denied');
ck($c::allowed('operational-services'),'native service type discovered');
ck(!$c::allowed('post')&&!$c::allowed('page'),'editorial types excluded');
ck($c::ids([3,3,4,6],'properties')===[3],'typed reference deduplication');
$d=$c::compose(new WC_Order,1,2,20);
$rows=array_column($d['rows'],null,'identity');
ck($rows['stay|1|cairo']['proof']['unit_ids']===[4],'stay units typed');
ck($rows['stay|1|cairo']['proof']['inventory_verified']===false&&$rows['stay|1|cairo']['proof']['rate_inclusion_verified']===false,'editorial stay not certified inventory or inclusion');
ck($rows['rate-stay|2|cairo|0']['proof']['cost_approved']===false,'configured stay not approved cost');
ck($rows['property-option|2|3']['proof']['property_stage_assignment_verified']===false,'property option not stage assignment');
ck(isset($rows['guide|1|d1'],$rows['guide|1|d2'])&&!isset($rows['guide|1|d3']),'guide coverage preserved');
ck($rows['guide|1|d1']['proof']['price_authorized']===false,'guide no price authority');
ck($rows['extra-option|1|5']['proof']['customer_selected']===false,'optional extra not selected');
ck($rows['transport-option|1|vehicle|6']['proof']['included_in_rate_unverified']===true,'transport relation not included');
ck($rows['commercial|44|existing']['proof']['not_new_billable_item']===true,'amendment is reference not new charge');
ck($rows['tour-inclusion|1|0']['title']==='Airport pickup'&&$rows['tour-inclusion|1|0']['proof']['supplier_cost_not_verified']===true,'textual inclusion not supplier cost');
ck(isset($rows['jet-eligible-service|1|7'])&&!isset($rows['jet-eligible-service|1|8'],$rows['jet-eligible-service|1|9']),'native relation published correct type only');
ck($rows['jet-eligible-service|1|7']['proof']['commercial_price_authorized']===false,'relation not price authority');
ck($d['source']['commercial_rates_untouched']===true&&$d['source']['financial_billing_owner']==='278_279','financial ownership preserved');
ck($d['source']['program_choices'][0]['rate_assigned']===true,'cruise program reference');
