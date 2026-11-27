<?php
define('ABSPATH',__DIR__);
class WP_Error{public function __construct(public string $code){} public function get_error_code(){return $this->code;}}
class WP_Term{public function __construct(public string $name,public int $parent=0,public string $slug=""){}}
function add_shortcode(...$a){} function add_action(...$a){} function absint($v){return abs((int)$v);} function wp_strip_all_tags($v){return strip_tags($v);}
function is_wp_error($v){return $v instanceof WP_Error;}
function get_post_type($id){return $GLOBALS['types'][$id]??false;}
function get_post_status($id){return $GLOBALS['status'][$id]??'publish';}
function get_post_meta($id,$key,$single){return $GLOBALS['meta'][$id][$key]??'';}
function get_term($id,$type){return $type==='destinations'&&$id===100?new WP_Term('Cairo'):($type==='transportation-types'&&$id===200?new WP_Term('Train',0,'train'):($type==='transportation-types'&&$id===201?new WP_Term('Road',0,'street-transport'):null));}
function get_term_meta($id,$field,$single){return '30.1,31.2';}
function get_the_title($id){return 'Point '.$id;}
function apply_filters($tag,$id,...$args){return $GLOBALS['translations'][$id]??$id;}
function wp_get_object_terms($id,$tax,$args){return $tax==='transportation-types'?[200,201]:[100];}
function ck($ok,$name){if(!$ok)throw new RuntimeException($name);echo 'PASS '.$name.PHP_EOL;}
require dirname(__DIR__,3).'/wp-content/mu-plugins/mad4b-geographic-route-registry-v1.php';
$c=MAD4B_Geographic_Route_Registry_V1::class;
$types=[1=>'stations',2=>'stations',3=>'stations',4=>'properties',5=>'tours-and-activities',10=>'train_line',11=>'shared-vehicle-lines',12=>'transportations',13=>'train_line',14=>'stations'];$translations=[13=>10,14=>1];$status=[];
$meta=[1=>['station_map_location'=>'30,31'],4=>['property_map'=>'29,32'],5=>['tour_origin_address_lat'=>'30','tour_origin_address_lng'=>'31','tour_origin_location_term'=>'100'],10=>['train_line_from_station'=>'1','train_line_to_station'=>'3','train_line_stops'=>[['station_id'=>[2],'sort_num'=>2]]],11=>['shared-vehicle-line_from_station'=>'1','shared-vehicle-line_to_station'=>'4'],12=>['trans_train_line_id'=>'10'],13=>['train_line_from_station'=>'14','train_line_to_station'=>'3']];
ck($c::point(['kind'=>'destination','id'=>100])['coordinates']['longitude']===31.2,'native destination');
ck($c::point(['kind'=>'property','id'=>4])['coordinates']['latitude']===29.0,'native property');
ck($c::point(['kind'=>'tour_origin','id'=>5])['destination_term_ids']===[100],'native tour origin');
ck($c::point(['kind'=>'station','id'=>14])['identity']==='station:1','canonical translated station');
ck($c::coordinates('91,31')===null&&$c::coordinates('address only')===null,'invalid or missing coordinates not fabricated');
$r=$c::line(10);ck(array_column($r['points'],'id')===[1,2,3]&&$r['intermediate_stops_known'],'rail line with ordered intermediate stop');
$r=$c::line(11);ck($r['destination']['kind']==='property'&&!$r['intermediate_stops_known'],'shared vehicle line supports property');
$r=$c::line(13);ck($r['canonical_line_id']===10&&count($r['points'])===3,'translated line reuses canonical geometry');
ck($c::segment(10,['kind'=>'station','id'=>2],['kind'=>'station','id'=>3])['points'][0]['id']===2,'forward segment');
ck(is_wp_error($c::segment(10,['kind'=>'station','id'=>3],['kind'=>'station','id'=>2])),'reverse segment not inferred');
ck($c::transportation_lines(12)[0]['line_id']===10,'native transport relation');
$status[11]='draft';ck(is_wp_error($c::line(11)),'draft line not public');
$meta[10]['train_line_stops']=[['station_id'=>[3],'sort_num'=>1],['station_id'=>[1],'sort_num'=>2]];ck(is_wp_error($c::line(10)),'reversed stop order rejected');
$meta[13]['train_line_to_station']='2';ck(is_wp_error($c::line(13)),'conflicting translated endpoint rejected');

$meta[10]['train_line_stops']=[];$meta[12]['trans_from_station_id']='1';$meta[12]['trans_to_station_id']='3';
require dirname(__DIR__,3).'/wp-content/plugins/booking-experience/includes/transport-itinerary.php';
$r=\BookingExperience\transport_itinerary_data(12);
ck($r['geographic_line_status']==='native_lines_resolved'&&$r['geographic_line_refs'][0]['canonical_line_id']===10,'existing itinerary exposes canonical line reference');
ck($r['from']['id']===1&&$r['to']['id']===3&&!$r['checkout_ready']&&!$r['schedule_verified'],'original service endpoints and commercial state preserved');
$status[11]='publish';$meta[11]['shared-vehicle-line_from_station']='';$meta[11]['shared-vehicle-line_to_station']='';
$meta[11]['route_points_v1']=[['kind'=>'destination','ref_id'=>100],['kind'=>'property','ref_id'=>4],['kind'=>'tour_origin','ref_id'=>5]];
$r=$c::line(11);ck(is_array($r)&&$r['origin']['identity']==='destination:100'&&$r['destination']['identity']==='tour_origin:5'&&$r['point_source']==='typed_native_references','mixed geographic route on existing shared line');
ck($c::segment(11,['kind'=>'property','id'=>4],['kind'=>'tour_origin','id'=>5])['points'][0]['id']===4,'mixed geographic segment');
$meta[11]['shared-vehicle-line_from_station']='1';ck(is_wp_error($c::line(11)),'typed and legacy endpoints cannot conflict');$meta[11]['shared-vehicle-line_from_station']='';
$meta[11]['route_points_v1'][]=['kind'=>'property','ref_id'=>4];ck(is_wp_error($c::line(11)),'ambiguous repeated point rejected');array_pop($meta[11]['route_points_v1']);
ck(is_wp_error($c::typed_points($meta[11]['route_points_v1'],'rail')),'rail preserves station-specific constraint');
$meta[10]['route_points_v1']=[['kind'=>'station','ref_id'=>1],['kind'=>'station','ref_id'=>2],['kind'=>'station','ref_id'=>3]];$meta[13]['train_line_to_station']='3';
ck($c::line(13)['canonical_line_id']===10,'translation inherits typed canonical line');
$meta[13]['route_points_v1']=[['kind'=>'station','ref_id'=>3],['kind'=>'station','ref_id'=>1]];ck(is_wp_error($c::line(13)),'translated typed geometry conflicts diagnosed');
require dirname(__DIR__,3).'/wp-content/plugins/mad4b-pricing-registry/tools/geographic-line-schema-preflight.php';
$schema=MAD4B_Geographic_Line_Schema_Preflight_V1::class;
foreach(['train_line'=>'train_line_','shared-vehicle-lines'=>'shared-vehicle-line_'] as $type=>$prefix){
 $fields=[['name'=>$prefix.'from_station','type'=>'posts','id'=>42,'is_required'=>true],['name'=>$prefix.'to_station','type'=>'posts','id'=>43,'is_required'=>true],['name'=>$prefix.'stops','type'=>'repeater','id'=>44,'repeater-fields'=>[['name'=>'station_id','id'=>99]]]];
 $r=$schema::plan($type,$fields);ck($r['old_count']===3&&$r['new_count']===4&&array_slice($r['fields'],0,3)===$fields&&$r['fields'][3]['id']===100,'schema preserves native fields '.$type);
 ck($schema::plan($type,$r['fields'])['state']==='already_present','schema idempotence '.$type);
 $r['fields'][3]['repeater_save_separate']=true;ck(is_wp_error($schema::plan($type,$r['fields'])),'conflicting schema rejected '.$type);
}

$types[15]='train_line';$meta[15]=['train_line_from_station'=>'2','train_line_to_station'=>'3'];$meta[12]['trans_mode']='200';$meta[12]['trans_route_line_ids_v1']=['10','15'];
ck(array_column($c::transportation_lines(12),'line_id')===[10,15],'multiple native railway lines');
ck(count(\BookingExperience\transport_itinerary_data(12)['geographic_line_refs'])===2,'itinerary exposes both lines');
$meta[12]['trans_route_line_ids_v1']=['10','13'];ck(is_wp_error($c::line_references(12)),'duplicate translated line rejected');
$meta[12]['trans_route_line_ids_v1']=['15'];ck(is_wp_error($c::line_references(12)),'legacy line cannot silently disappear');
$meta[12]['trans_route_line_ids_v1']=['10','11'];ck(is_wp_error($c::line_references(12)),'mixed transport modes rejected');
$meta[12]['trans_route_line_ids_v1']='10';ck(is_wp_error($c::line_references(12)),'malformed multiple reference rejected');
$meta[12]['trans_route_line_ids_v1']=['10','15'];$status[15]='draft';ck(is_wp_error($c::transportation_lines(12)),'draft line cannot become public route');
$meta[12]['trans_route_line_ids_v1']=[];ck($c::line_references(12)===[10],'scalar legacy read preserved');
$fields=[['name'=>'trans_train_line_id','type'=>'posts','id'=>20],['name'=>'trans_shared_vehicle_line_id','type'=>'posts','id'=>21]];
$r=$schema::transport_plan($fields,['train_line','shared-vehicle-lines']);ck($r['new_count']===3&&$r['fields'][2]['is_multiple']&&array_slice($r['fields'],0,2)===$fields,'native multiple-post schema preserves legacy fields');
ck($schema::transport_plan($r['fields'],['train_line','shared-vehicle-lines'])['state']==='already_present','multiple relation schema idempotence');
