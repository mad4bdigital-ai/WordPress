<?php
define('ABSPATH',__DIR__);define('ARRAY_A','ARRAY_A');
class WP_Error{function __construct(public string $code){}function get_error_code(){return $this->code;}}
function is_wp_error($v){return $v instanceof WP_Error;}
function add_action(...$a){}function add_filter(...$a){}
function current_user_can($c,...$a){return $GLOBALS['actor']&&$c==='manage_options';}
function get_option($k,$d=false){return $GLOBALS['options'][$k]??$d;}
function update_option($k,$v,...$a){if($GLOBALS['write_mode']==='fail')return false;if($GLOBALS['write_mode']==='mismatch')return true;$GLOBALS['options'][$k]=$v;$GLOBALS['writes']++;return true;}
function get_post_type($id){return $id===11?'local_properties':false;}
function get_post_meta($id,$key,$single=true){return $GLOBALS['meta'][$id][$key]??'';}
function home_url($p=''){return 'https://fixture.invalid'.$p;}
function apply_filters($h,$v,...$a){return $h==='abk_entity_map'?$GLOBALS['map']:$v;}
function sanitize_key($v){return preg_replace('/[^a-z0-9_-]/','',strtolower($v));}
function sanitize_text_field($v){return trim($v);}
function absint($v){return abs((int)$v);}
function wp_json_encode($v,$f=0){return json_encode($v,$f);}
function get_current_user_id(){return 7;}
function do_action(...$a){$GLOBALS['events'][]=$a;}
class FixtureDB{public $prefix='local_';public $posts='local_posts';public $postmeta='local_postmeta';public $queries=[];function prepare($s,...$args){return [$s,$args];}function get_results($q,$format){$this->queries[]=$q;return [['property_id'=>11,'rate_id'=>101],['property_id'=>11,'rate_id'=>102],['property_id'=>11,'rate_id'=>103]];}function get_var($q){$this->queries[]=$q;if($GLOBALS['dbfail'])return null;return str_contains($q[0],'DISTINCT')?3:9;}}
$wpdb=new FixtureDB();$map=['property_post_type'=>'local_properties','unit_post_type'=>'local_units','rate_post_type'=>'local_rates','relation_id'=>871,'relation_table_suffix'=>'jet_rel_local'];$actor=false;$writes=0;$options=[];$write_mode='normal';$events=[];$dbfail=false;$n=0;
function ck($v,$s){if(!$v)throw new RuntimeException($s);$GLOBALS['n']++;echo "PASS $s\n";}
$p=dirname(__DIR__).'/modules/commerce/';
require $p.'370-mad4b-pricing-workbench.php';
$w=MAD4B_Pricing_Workbench::class;
ck($w::accommodationInventory(11)===['linked_published_units'=>null,'published_site_rates'=>null]&&!$wpdb->queries,'missing map is unknown, not zero inventory');
require dirname(__DIR__,2).'/accommodation-booking-core/includes/099-entity-map.php';
$r=$w::accommodationInventory(11);ck($r===['linked_published_units'=>3,'published_site_rates'=>9],'site-specific mapped counts');
ck(str_contains($wpdb->queries[1][0],'local_jet_rel_local')&&$wpdb->queries[1][1]===[871,11,'local_units']&&$wpdb->queries[0][1]===['local_rates'],'local relation and mapped post types used exactly');
$before=count($wpdb->queries);ck($w::accommodationInventory(99)['linked_published_units']===null&&count($wpdb->queries)===$before,'wrong property type rejected before SQL');
$valid=$map;$map['relation_table_suffix']='bad;table';ck($w::accommodationInventory(11)['published_site_rates']===null&&count($wpdb->queries)===$before,'invalid relation map rejected before SQL');
$map=$valid;$dbfail=true;ck($w::accommodationInventory(11)===['linked_published_units'=>null,'published_site_rates'=>null],'query failure remains unknown');
require $p.'native-package-commercial/mad4b-company-policy-registry-v2.php';
$c=MAD4B_Company_Policy_Registry_V2::class;
ck($c::save([])->get_error_code()==='policy_write_forbidden'&&$c::rollback('fixture',1)->get_error_code()==='policy_write_forbidden'&&!$writes,'direct policy writers deny actor');
$actor=true;ck($c::save([])->get_error_code()==='policy_provider_unknown'&&!$writes,'authorized caller still requires valid native provider');
ck($c::rollback('fixture',1)->get_error_code()==='policy_rule_missing'&&!$writes,'rollback requires existing native rule');
require $p.'native-package-commercial/mad4b-hotel-nightly-cost-basis-v1.php';
ck(!MAD4B_Hotel_Nightly_Cost_Basis_V1::effective(11),'missing original nightly evidence cannot qualify');
$rule=['id'=>'fixture-native','provider_id'=>'native-rate-arbitration','scope'=>'company','state'=>'draft','values'=>['mode'=>'unambiguous_only']];
$r=$c::save($rule);ck(is_array($r)&&$r['registry_revision']===1&&$c::state()['rules']['fixture-native']['state']==='draft'&&$writes===1,'authorized native policy draft stored only');
$saved=$c::state();$event_count=count($events);
$write_mode='fail';$r=$c::save($rule);ck(is_wp_error($r)&&$r->get_error_code()==='policy_write_failed'&&$c::state()===$saved&&count($events)===$event_count,'storage failure emits no success or invalidation');
$write_mode='mismatch';$r=$c::save($rule);ck(is_wp_error($r)&&$r->get_error_code()==='policy_write_readback_mismatch'&&$c::state()===$saved&&count($events)===$event_count,'unconfirmed write emits no success or invalidation');
$write_mode='normal';$r=$c::save($rule);ck(is_array($r)&&$r['registry_revision']===2&&$c::state()['revision']===2&&count($events)===$event_count+2,'verified update emits revision and invalidation once');
$write_mode='fail';$saved=$c::state();$event_count=count($events);$r=$c::rollback('fixture-native',2);ck(is_wp_error($r)&&$r->get_error_code()==='policy_write_failed'&&$c::state()===$saved&&count($events)===$event_count,'failed rollback emits no success or invalidation');
$write_mode='normal';
require $p.'native-package-commercial/mad4b-package-pricing-lab-readiness-v1.php';
$meta=[101=>['base_amount'=>'100','mad4b_rate_price_kind_v1'=>'cost'],102=>['base_amount'=>'110','mad4b_rate_price_kind_v1'=>'sell'],103=>['base_amount'=>'120','mad4b_rate_price_kind_v1'=>'cost','_qa_disallow_public_checkout'=>true]];
$m=new ReflectionMethod(MAD4B_Package_Pricing_Lab_Readiness_V1::class,'publishedRateIndex');
$r=$m->invoke(null,[11=>true],$map);ck($r===[11=>['published'=>2,'cost_entries'=>1]],'lab counts only eligible published non-QA rates and separates cost entries');
$q=end($wpdb->queries);ck($q[1]===[['local_rates',11]]&&str_contains($q[0],'p.post_type=%s'),'lab inventory queries mapped native rate type');
echo "PASS $n assertions\n";
