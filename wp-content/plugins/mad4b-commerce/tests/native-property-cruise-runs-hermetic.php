<?php
define('ABSPATH',__DIR__);
class WP_Term {function __construct(public int $term_id,public string $slug){}}
class WP_Error {}
function is_wp_error($v){return $v instanceof WP_Error;}
$GLOBALS['hooks']=[];$GLOBALS['mode']='disabled';$GLOBALS['late']=false;$GLOBALS['queries']=[];
function add_action($h,$cb,$p=10,$a=1){$GLOBALS['hooks'][]=[$h,$cb,$p];}
function add_filter($h,$cb,$p=10,$a=1){add_action($h,$cb,$p,$a);}
function has_filter($h,$cb){foreach($GLOBALS['hooks'] as $x)if($x[0]===$h&&$x[1]===$cb)return $x[2];return false;}
function did_action($h){return (int)$GLOBALS['late'];}
function apply_filters($h,$v,...$a){return $v;}
function sanitize_key($v){return preg_replace('/[^a-z0-9_-]/','',strtolower($v));}
function get_post_type($id){return $id>=10000?'properties':'tours-and-activities';}
function get_post_status($id){return 'publish';}
function wp_get_object_terms($id,$tax,$a){if($tax==='property-types')return $id===10000?['lake-nasser-cruises']:['nile-cruise'];return [];}
function wp_get_post_terms($id,$tax,$a){return wp_get_object_terms($id,$tax,$a);}
function get_posts($args){$GLOBALS['queries'][]=$args;return range(10000,12101);}
function get_term($id,$tax){$slugs=[8001=>'4-nights-5-day-itinerary',8003=>'7-nights-8-day-itinerary',91=>'luxor',92=>'aswan'];return isset($slugs[$id])?new WP_Term($id,$slugs[$id]):false;}
function get_ancestors(...$a){return [];}
function get_term_meta($id,$key,$single){return $id===8001?range(1,5):range(1,8);}
function get_the_title($id){return 'Vessel '.$id;}
function current_user_can(...$a){return false;}
function get_post_meta($id,$key,$single){
 if($id===10&&$key==='plan')return ['stages'=>[['lodging_kind'=>'cruise','stage_key'=>'s','nights'=>4,'source_day_start'=>1]]];
 if($id===10&&$key==='bindings')return ['bindings'=>[['stage_key'=>'s','cruise_program'=>['program_term_id_en'=>8001,'route_from'=>'luxor','route_to'=>'aswan']]]];
 if($id>=10001&&$id<=10030&&$key==='mad4b_property_cruise_runs_v1')return [['run_key'=>'r'.$id,'program_term_id'=>8001,'origin_term_id'=>91,'destination_term_id'=>92,'route_variant'=>'luxor_to_aswan','recurrence'=>'weekly','weekday'=>1,'valid_from'=>'2026-12-01','valid_to'=>'2026-12-31','departure_time'=>'12:00','status'=>'draft','operator_reference'=>'editorial']];
 return [];
}
class MAD4B_Company_Runtime_Capability_Contract_V1{static function operational_provider_fallback_enabled(){return in_array($GLOBALS['mode'],['commerce','presentation'],true);}}
class MAD4B_Package_Stage_Rate_Guard_V1{const SOURCE='plan',BINDINGS='bindings';static function applies($id){return $id===10;}}
$n=0;function ck($v,$label){if(!$v)throw new RuntimeException($label);$GLOBALS['n']++;echo "PASS $label\n";}
require dirname(__DIR__).'/modules/presentation/native-property-cruise-runs-loader-v1.php';
$loader=MAD4B_Native_Property_Cruise_Runs_Loader_V1::class;
if(($argv[1]??'')==='existing'){
 class MAD4B_Property_Cruise_Runs_V1{}
 ck($loader::boot()==='existing_owner'&&!$GLOBALS['hooks'],'legacy owner not duplicated');
 echo "PASS existing\n";exit;
}
ck($loader::boot()==='runtime_not_selected','disabled runtime');
$GLOBALS['mode']='presentation';$GLOBALS['late']=true;
ck($loader::boot()==='registration_already_completed','late registration rejected');
$GLOBALS['late']=false;$GLOBALS['mode']=$argv[1]??'commerce';
ck($loader::boot()==='loaded','native owner loaded');
$count=count($GLOBALS['hooks']);ck($loader::boot()==='existing_owner'&&count($GLOBALS['hooks'])===$count,'one owner only');
$c=MAD4B_Property_Cruise_Runs_V1::class;
ck(count($c::schemaFields())===2,'both native JetEngine repeaters retained');
ck($c::isCruise(10001),'eligible property');
$r=$c::sailings(10001,8001,'2026-12-14',['from'=>'luxor','to'=>'aswan']);
ck(count($r['matches'])===1&&$r['matches'][0]['status']==='draft_schedule_preview','draft sailing remains preview');
ck(!$r['bookable']&&!$r['cost_approved']&&!$r['inventory_checked'],'no inferred commercial authority');
ck($c::package(10,'2026-02-30')['status']==='invalid_date','invalid date status');
ck($c::package(11,'2026-12-14')['status']==='not_package_tour','nonpackage status');
$r=$c::package(10,'2026-12-14',0,101);$s=$r['stages'][0];
ck($GLOBALS['queries'][0]['posts_per_page']===-1&&$GLOBALS['queries'][0]['tax_query'][0]['include_children']===false,'uncapped exact taxonomy query');
ck($r['properties_compared']===2101&&$s['discovery_count']===2101,'2101 candidates using local program identity, lake vessel excluded');
ck($s['schedule_matched_count']===30&&count($s['runs'])===30&&$s['pricing_ready_count']===0,'all 30 matching runs returned, none commercially ready');
ck($s['page']===101&&count($s['candidates'])===20&&$s['has_more'],'page 101 reachable');
$r=$c::package(10,'2026-12-14',0,107);ck($r['stages'][0]['candidates']===[]&&!$r['stages'][0]['has_more'],'past end returns empty');
echo "PASS $n assertions\n";
