<?php
// Original package supplier identity and stage admission. Synthetic records only.
define('ABSPATH',__DIR__);class WP_Error{function __construct(public string $code,...$a){}function get_error_code(){return $this->code;}}function is_wp_error($v){return $v instanceof WP_Error;}function add_action(...$a){}function add_filter(...$a){}function apply_filters($k,$v,...$a){return $k==='abk_entity_map'?array_replace($v,['relation_id'=>987,'unit_post_type'=>'fixture-units','relation_table_suffix'=>'fixture_rel']):$v;}function sanitize_key($s){return preg_replace('/[^a-z0-9_-]/','',strtolower($s));}function sanitize_text_field($s){return trim($s);}function wp_parse_url($u,$p){return parse_url($u,$p);}function has_filter($k){return false;}function wp_json_encode($v,$f=0){return json_encode($v,$f);}function get_post_type($id){return [11=>'tours-and-activities',61=>'properties',71=>'units',72=>'units',81=>'property-rates'][$id]??false;}function get_post_status($id){return get_post_type($id)?'publish':false;}function get_post($id){return get_post_type($id)?(object)['ID'=>$id,'post_type'=>get_post_type($id),'post_status'=>'publish']:null;}function get_post_meta($id,$k,$s=true){return $GLOBALS['meta'][$id][$k]??'';}function get_option($k,$d=false){return $GLOBALS['opts'][$k]??$d;}function home_url($path=''){return 'https://fixture.invalid'.$path;}function current_user_can(...$a){return ($GLOBALS['actor']??true)&&($a[0]!=='edit_post'||!empty($GLOBALS['edit_allowed']));}function get_current_user_id(){return 7;}function get_current_blog_id(){return 1;}function get_the_title($id){return 'Fixture '.$id;}function wp_strip_all_tags($v){return strip_tags($v);}function admin_url($v){return home_url().'/'.$v;}function get_edit_post_link($id,$c=''){return home_url().'/edit/'.$id;}function sanitize_textarea_field($s){return trim($s);}function maybe_unserialize($v){return $v;}if(!function_exists('mb_strlen')){function mb_strlen($v){return strlen($v);}}function add_post_meta($id,$k,$v,$unique=false){$GLOBALS['history'][]=$v;return count($GLOBALS['history']);}define('ARRAY_A','ARRAY_A');class FixtureDB{public $prefix='test_';public $posts='test_posts';public $postmeta='fixture_postmeta';public function get_results($q,$mode){$GLOBALS['last_query']=$q;return !empty($GLOBALS['fixture_draft'])?[['post_status'=>'publish','count_units'=>2],['post_status'=>'draft','count_units'=>1]]:[['post_status'=>'publish','count_units'=>2]];}function prepare($q,...$a){return [$q,$a];}function get_var($q){return 1;}function get_col($q){if(!empty($GLOBALS['fixture_draft'])){$GLOBALS['draft_query']=$q;return [71];}return array_reverse($GLOBALS['history']??[]);}}$GLOBALS['wpdb']=new FixtureDB;
$p=dirname(__DIR__,3).'/wp-content/mu-plugins/';foreach(['mad4b-hotel-nightly-cost-basis-v1.php','mad4b-company-cost-source-admission-v1.php','mad4b-package-cost-receipt-gate-v1.php','mad4b-product-cost-review-ledger-v1.php','mad4b-package-company-self-supplier-v1.php','mad4b-package-stage-sourcing-v1.php','mad4b-package-supplier-admission-v1.php','mad4b-transport-start-price-roles-v1.php'] as $f){$native=dirname(__DIR__,3).'/wp-content/plugins/mad4b-commerce/modules/commerce/native-package-commercial/'.$f;require (($argv[1]??'')==='native'&&is_file($native))?$native:$p.$f;}
$n=0;function ck($v,$m){global $n;if(!$v)throw new RuntimeException($m);echo 'PASS '.$m.PHP_EOL;$n++;}function err($v,$c){return is_wp_error($v)&&$v->get_error_code()===$c;}

require dirname(__DIR__,3).'/wp-content/plugins/accommodation-booking-core/includes/099-entity-map.php';
$GLOBALS['edit_allowed']=true;$GLOBALS['opts']['blogname']='Fixture company';$id=MAD4B_Package_Company_Supplier_V1::class;$ad=MAD4B_Package_Supplier_Admission_V1::class;
$q=$id::resolve(11);ck($q['supplier_mode']==='self'&&$q['identity_resolved']&&!$q['supplier_cost_verified'],'default company identity is not cost proof');$q=$id::resolve(11,[],['supplier_mode'=>'external']);ck(!$q['identity_resolved'],'explicit external without ID cannot fall back to self');$q=$id::resolve(11,[],['supplier_id'=>'supplier-a','provider_id'=>'supplier-b']);ck(!$q['identity_resolved'],'contradictory IDs rejected');$q=$id::resolve(11,[],['supplier_mode'=>'self','provider_mode'=>'external']);ck(!$q['identity_resolved'],'contradictory modes rejected');$GLOBALS['meta'][61]['external_supplier_id']='supplier-a';$q=$id::resolve(11,[],['selected_property_id'=>61]);ck($q['supplier_id']==='supplier-a'&&$q['supplier_mode']==='external','selected property native supplier identity');ck(!$id::receiptIdentityMatches(['supplier_mode'=>'external','supplier_ref'=>'supplier-b'],$q),'wrong supplier receipt refused');$GLOBALS['meta'][71]['supplier_id']='supplier-a';$GLOBALS['meta'][72]['supplier_id']='supplier-b';$q=$id::resolve(11,[],['bookable_unit_ids'=>[71,72]]);ck(!$q['identity_resolved'],'mixed unit suppliers unresolved');$GLOBALS['meta'][72]['supplier_id']='supplier-a';$q=$id::resolve(11,[],['bookable_unit_ids'=>[71,72]]);ck($q['supplier_id']==='supplier-a'&&$q['identity_resolved'],'consistent multi-unit supplier identity retained');
$stage=['stage_key'=>'cairo','lodging_kind'=>'hotel','source_day_start'=>1,'nights'=>2];
$stage2=['stage_key'=>'luxor','lodging_kind'=>'hotel','source_day_start'=>3,'nights'=>3];
$binding=$stage+['selected_property_id'=>61,'bookable_unit_ids'=>[71]];
$binding2=$stage2+['selected_property_id'=>61,'bookable_unit_ids'=>[72]];
$plan=['schema'=>'mad4b.package-accommodation-source-plan.v1','tour_days'=>6,'tour_nights'=>5,'stages'=>[$stage,$stage2]];
$links=['tour_id'=>11,'schema'=>'mad4b.package-stay-unit-program-bindings.v1','source_plan_sha256'=>hash('sha256',wp_json_encode($plan,JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES)),'bindings'=>[$binding],'checkout_ready'=>false];
$GLOBALS['meta'][11]['_mad4b_package_accommodation_source_plan_v1']=$plan;
$GLOBALS['meta'][11][$ad::LINK_META]=$links;
$q=$ad::inspect(11,'2027-08-15','USD',2,0,0);
ck(in_array('stay_source_stage_coverage_invalid',$q['blockers'],true)&&$q['components']['accommodation']['stages']===[]&&!$q['rate_generation_ready']&&$q['total_cost_minor']===null,'incomplete original plan refuses entire cost coverage');
$links['bindings']=[$binding,$binding2];$GLOBALS['meta'][11][$ad::LINK_META]=$links;
$q=$ad::inspect(11,'2027-08-15','USD',2,0,0);
ck(count($q['components']['accommodation']['stages'])===2&&$q['components']['accommodation']['stages'][0]['service_date']==='2027-08-15'&&$q['components']['accommodation']['stages'][0]['last_service_date']==='2027-08-16'&&$q['components']['accommodation']['stages'][1]['service_date']==='2027-08-17','exact complete contiguous stage windows');
ck(!$q['rate_generation_ready']&&$q['total_cost_minor']===null,'geometry alone cannot qualify commercial cost');
$GLOBALS['meta'][11][$ad::LINK_META]['bindings'][0]['nights']=1;
$q=$ad::inspect(11,'2027-08-15','USD',2,0,0);
ck(in_array('stay_source_stage_binding_mismatch',$q['blockers'],true)&&$q['components']['accommodation']['stages']===[],'altered geometry refuses entire coverage');
$GLOBALS['meta'][11][$ad::LINK_META]['bindings']=[$binding,$binding];
$q=$ad::inspect(11,'2027-08-15','USD',2,0,0);
ck(in_array('stay_source_stage_coverage_invalid',$q['blockers'],true)&&$q['components']['accommodation']['binding_count']===0,'duplicate stage cannot contribute twice');
$GLOBALS['meta'][11][$ad::LINK_META]=$links;
$GLOBALS['edit_allowed']=false;ck(err($ad::inspect(11,'2027-08-15'),'package_admission_forbidden'),'per-product edit scope required');$GLOBALS['edit_allowed']=true;
$GLOBALS['meta'][11]['_mad4b_package_accommodation_source_plan_v1']['editor_revision']=2;
$q=$ad::inspect(11,'2027-08-15','USD',2,0,0);
ck(in_array('stay_source_plan_binding_stale',$q['blockers'],true)&&$q['components']['accommodation']['binding_count']===0,'changed plan digest refuses stale binding');
$m=new ReflectionMethod(MAD4B_Package_Stage_Sourcing_V1::class,'relationStatusCounts');
$v=$m->invoke(null,61,abk_entity_map());ck($v['publish']===2&&str_contains($GLOBALS['last_query'][0],'test_fixture_rel')&&$GLOBALS['last_query'][1]===['fixture-units',987,61],'original discovery uses native mapped table type and relation ID');
// Exercise the actual hotel() caller, including mapped draft lookup and actor-bound editor link.
function absint($v){return abs((int)$v);}
function get_posts($q){return [61];}
function wp_get_object_terms($id,$taxonomy,$args){return ['property-types'=>['hotel'],'destinations'=>['fixture-city'],'stars'=>['five'],'package_levels'=>[12]][$taxonomy]??[];}
class MAD4B_Package_Stage_Rate_Guard_V1 {
 static function stageScope($tour,$stage){return ['status'=>'mapped','accepted_term_ids'=>[3],'destination'=>'fixture-city'];}
 static function propertyEligibility($id,$tier,$scope,$kind){return ['eligible'=>true];}
}
$GLOBALS['fixture_draft']=true;
$GLOBALS['meta'][71]['_mad4b_room_source_receipt_v1']=['property_id'=>61,'source_url'=>'https://fixture.invalid/room'];
$GLOBALS['meta'][71]['unit_max_occupancy']=3;
$hotel=new ReflectionMethod(MAD4B_Package_Stage_Sourcing_V1::class,'hotel');if(PHP_VERSION_ID<80100)$hotel->setAccessible(true);
$GLOBALS['edit_allowed']=false;
$v=$hotel->invoke(null,11,['lodging_kind'=>'hotel'],12);
$draft=$v['properties'][0]['source_unit_draft_editors'][0];
ck(strpos($GLOBALS['draft_query'][0],'test_fixture_rel')!==false&&$GLOBALS['draft_query'][1]===[987,61,'fixture-units'],'hotel draft lookup uses native relation mapping');
ck($draft['id']===71&&$draft['source_verified']&&$draft['edit_url']===''&&!$draft['supplier_cost_verified']&&!$draft['ready']&&!$v['writes']&&!$v['ready'],'draft observation is not authorization or commercial readiness');
$GLOBALS['edit_allowed']=true;
$v=$hotel->invoke(null,11,['lodging_kind'=>'hotel'],13);
ck($v['properties'][0]['source_unit_draft_editors'][0]['edit_url']!=='','editor link limited to permitted actor');
echo 'NATIVE_PACKAGE_SUPPLIER_CONTRACT: PASS '.$n.PHP_EOL;
