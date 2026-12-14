<?php
/** Isolated WordPress boundary fixture. Real providers, in-memory storage, no live credentials or approvals. */
define('ABSPATH',__DIR__);define('WP_PLUGIN_DIR',dirname(__DIR__,2));
class WP_Error{function __construct(public string $code,...$args){}function get_error_code(){return $this->code;}}
class WP_Term{function __construct(public int $term_id,public string $slug){}}
class FixtureDenied extends RuntimeException{}
function is_wp_error($v){return $v instanceof WP_Error;}
function add_action(...$a){}function add_filter(...$a){}
function apply_filters($h,$v,...$a){return $v;}
function did_action($h){return 0;}
function current_user_can($cap,...$a){return $GLOBALS['actor']&&!in_array($cap,$GLOBALS['denied'],true);}
function get_current_user_id(){return $GLOBALS['actor']?7:0;}
function get_current_blog_id(){return 1;}
function get_user_meta(...$a){return '';}
function get_post_type($id){return [11=>'tours-and-activities',21=>'tour-rates',31=>'properties',32=>'units',41=>'attractions',51=>'transportations'][$id]??false;}
function get_post_status($id){return 'publish';}
function get_post_meta($id,$key,$single=true){return $single?($GLOBALS['meta'][$id][$key]??''):(isset($GLOBALS['meta'][$id][$key])?[$GLOBALS['meta'][$id][$key]]:[]);}
function update_post_meta($id,$key,$v,...$a){$GLOBALS['meta'][$id][$key]=$v;$GLOBALS['writes']++;return true;}
function delete_post_meta($id,$key){unset($GLOBALS['meta'][$id][$key]);$GLOBALS['writes']++;return true;}
function update_term_meta(...$a){$GLOBALS['writes']++;return true;}
function get_option($k,$d=false){return $GLOBALS['options'][$k]??$d;}
function update_option($k,$v,...$a){$GLOBALS['options'][$k]=$v;$GLOBALS['writes']++;return true;}
function add_option($k,$v,...$a){if($GLOBALS['busy']||isset($GLOBALS['locks'][$k]))return false;$GLOBALS['locks'][$k]=$v;return true;}
function delete_option($k){unset($GLOBALS['locks'][$k]);return true;}
function wp_json_encode($v,$f=0){return json_encode($v,$f);}
function home_url($p=''){return 'https://fixture.invalid'.$p;}
function wp_die($message,...$a){throw new FixtureDenied((string)$message);}
function check_admin_referer($a){if(!$GLOBALS['nonce'])wp_die('nonce denied');return true;}
function wp_verify_nonce($v,$action){return $v==='valid'&&$GLOBALS['nonce'];}
function wp_unslash($v){return $v;}
function sanitize_text_field($v){return $v;}
function sanitize_textarea_field($v){return $v;}
function sanitize_key($v){return $v;}
function wp_strip_all_tags($v){return strip_tags($v);}
function wp_is_post_revision($id){return false;}
function wp_get_post_terms(...$a){return [];}
function wp_get_object_terms(...$a){return [];}
function term_exists(...$a){return false;}
function get_post_type_object($t){return (object)['cap'=>(object)['create_posts'=>'create_attractions'],'labels'=>(object)['singular_name'=>'Fixture']];}
function get_posts($a){return [];}
function absint($v){return abs((int)$v);}
function mad4b_rate_authoring_enabled(){return false;}
function abk_entity_map(){return ['relation_table_suffix'=>'jet_rel_default','relation_id'=>9001];}
function abk_meta($id,$key){return 0;}
class FixtureDB{public $prefix='fixture_';function prepare($sql,...$a){return $sql;}function get_var($sql){if(str_contains($sql,'GET_LOCK'))return $GLOBALS['busy']?0:1;if(str_contains($sql,'RELEASE_LOCK')){$GLOBALS['releases']++;return 1;}if(str_contains($sql,'SELECT COUNT'))return $GLOBALS['relation'];throw new RuntimeException('unexpected SQL');}}
class MAD4B_Company_Runtime_Capability_Contract_V1{static function runtime_mode(){return 'commerce';}}
class MAD4B_SCP_Content_Readiness_Alerts{const STORE='fixture-alerts';const MAX_ISSUES=100;}
$wpdb=new FixtureDB();$actor=false;$denied=[];$nonce=false;$busy=false;$locks=[];$releases=0;$relation=0;$writes=0;$options=[];$meta=[11=>['itinerary_item'=>['item-1'=>['number'=>'1','title'=>'Day 1','description'=>'Fixture itinerary']]]];$n=0;
function ck($v,$label){if(!$v)throw new RuntimeException($label);$GLOBALS['n']++;echo "PASS $label\n";}
function err($v,$code){return is_wp_error($v)&&$v->get_error_code()===$code;}
function rejects($fn,$message){try{$fn();return false;}catch(FixtureDenied $e){return $e->getMessage()===$message;}}
require dirname(__DIR__).'/modules/commerce/native-package-commercial-loader-v1.php';
MAD4B_Native_Package_Commercial_Loader_V1::boot();
require dirname(__DIR__,2).'/mad4b-platform/modules/presentation/mu-batch/mad4b-guide-daily-base-cost-v1.php';
$registry=MAD4B_Cost_Source_Registry_V1::class;
$daily=MAD4B_Daily_Cost_Components_V1::class;
$entrance=MAD4B_Entrance_Source_Rates_V1::class;
$tariff=MAD4B_Entrance_Tariff_Catalog_V1::class;
$alerts=MAD4B_Dynamic_Cost_Alerts_V1::class;
$generic=MAD4B_Generic_Cost_Composition_V1::class;
$guide=MAD4B_Guide_Service_Composition_V1::class;
$taxonomy=MAD4B_Guide_Taxonomy_Pricing_V1::class;
$transport=MAD4B_Transport_Start_Price_Roles_V1::class;
$ledger=MAD4B_Product_Cost_Review_Ledger_V1::class;
$hash=str_repeat('a',64);
$coverage=fn($digest)=>$generic::packageCoverageIntakeApply(11,90,'2027-01-01',2,'US',21,null,null,null,[],$digest);
ck(rejects(fn()=>$registry::save(),'Registry configuration denied'),'registry denies actor');
ck(err($daily::save(11,0,[],$hash,0),'daily_cost_scope_denied'),'daily writer denies actor');
ck(err($entrance::save(41,[],0),'entrance_write_denied'),'entrance writer denies actor');
ck(rejects(fn()=>$tariff::action(),'Native Attraction creation permission required'),'tariff import denies actor');
ck($alerts::batch()===['status'=>'held']&&err($alerts::reconcile(11),'dynamic_cost_alert_permission_denied'),'alerts deny actor and hold batch');
ck(err($generic::familyRoomReference(31,32,[],1,2,'2027-01-01',[]),'family_room_scope_unverified'),'family cost denies actor');
ck(err($coverage($hash),'package_coverage_intake_forbidden'),'package coverage denies actor');
$_POST=['mad4b_guide_rate_inclusion_nonce'=>'valid','mad4b_guide_rate_status'=>'unknown'];
$guide::rateSave(21);$guide::saveTour(11);
ck(!$writes,'guide handlers deny actor');
ck(err($taxonomy::save([]),'guide_cost_company_pricing_permission_required')&&err($taxonomy::saveGlobal([]),'guide_cost_company_pricing_permission_required'),'term and direct global writer deny actor');
ck(err($transport::save(51,'indicative_only',0),'transport_price_role_write_forbidden'),'transport denies actor');
ck(err($ledger::record(11,[]),'cost_review_write_permission_denied')&&!$writes,'ledger denies actor; no writes from denial cases');
$actor=true;
ck(rejects(fn()=>$registry::save(),'nonce denied'),'registry verifies nonce before mapping');
$_POST=['catalog_key'=>'giza-plateau'];
ck(rejects(fn()=>$tariff::action(),'nonce denied'),'tariff checks nonce before draft creation');
ck(count($tariff::rows('giza-plateau'))===4&&count(array_filter($tariff::rows('giza-plateau'),fn($r)=>$r['review_status']==='draft'&&$r['valid_from']===$r['valid_to']))===4,'tariff observations are date-bounded drafts');
$source=$guide::source(11);ck(is_array($source),'native itinerary source available');
ck(err($daily::save(11,0,[],$hash,0),'daily_cost_itinerary_changed_or_limit'),'daily stale itinerary denied');
$busy=true;
ck(err($daily::save(11,0,[],$source['source_hash'],0),'daily_cost_busy'),'daily lock held');
ck(err($entrance::save(41,[],0),'entrance_write_busy'),'entrance lock held');
ck(err($alerts::reconcile(11),'dynamic_cost_alert_ledger_busy'),'alert ledger lock held');
ck(err($coverage($hash),'package_coverage_intake_busy'),'package coverage lock held');
ck(err($transport::save(51,'indicative_only',0),'transport_price_role_lock_busy'),'transport lock held');
$busy=false;
ck(err($daily::save(11,0,[],$source['source_hash'],8),'daily_cost_stale_revision'),'daily stale revision denied');
ck(err($entrance::save(41,[],8),'entrance_stale_revision'),'entrance stale revision denied');
ck(err($transport::save(51,'indicative_only',8),'transport_price_role_stale_editor_reload'),'transport stale revision denied');
ck(err($generic::familyRoomReference(31,32,[],1,2,'2027-01-01',[]),'family_room_scope_unverified'),'unrelated unit cannot supply private cost');
$relation=2;ck(err($generic::familyRoomReference(31,32,[],1,2,'2027-01-01',[]),'family_room_scope_unverified'),'ambiguous unit relation denied');
ck(err($coverage('bad'),'package_coverage_intake_forbidden'),'malformed coverage digest denied');
$denied=['edit_term'];ck(err($taxonomy::save(['scope'=>'term','term_id'=>99,'revision'=>0]),'guide_cost_term_permission_denied'),'guide term object permission enforced');$denied=[];
$base=MAD4B_Guide_Daily_Base_Cost_V1::template();$options[MAD4B_Guide_Daily_Base_Cost_V1::OPTION]=$base;
ck(err($taxonomy::saveGlobal(['expected_hash'=>$hash]),'guide_global_policy_changed'),'guide global stale hash denied');
$_POST=['mad4b_guide_day_nonce'=>'valid','mad4b_guide_day_source_hash'=>$source['source_hash'],'mad4b_guide_day_status'=>['item-1'=>'full_day']];
$guide::saveTour(11);ck(!$writes,'guide day bad nonce denied');
$_POST=['mad4b_guide_rate_inclusion_nonce'=>'valid','mad4b_guide_rate_status'=>'unknown'];$guide::rateSave(21);ck(!$writes,'guide rate bad nonce denied');
$nonce=true;$_POST=['mad4b_guide_day_nonce'=>'valid','mad4b_guide_day_source_hash'=>$hash,'mad4b_guide_day_status'=>['item-1'=>'full_day']];$guide::saveTour(11);ck(!$writes,'guide day stale source denied');
$_POST['mad4b_guide_day_source_hash']=$source['source_hash'];$guide::saveTour(11);
ck($guide::saved($source)['statuses']===['item-1'=>'full_day']&&$writes===1,'guide explicit native day review stored only');
$_POST=['mad4b_guide_rate_inclusion_nonce'=>'valid','mad4b_guide_rate_status'=>'unknown'];$guide::rateSave(21);ck($writes===2&&!isset($meta[21][$guide::RATE_META]),'explicit guide rate reset only');
$r=$daily::save(11,0,[],$source['source_hash'],0);ck(is_array($r)&&$r['revision']===1&&!$r['commercially_approved']&&$writes===3,'daily component write is reference only');
$r=$entrance::save(41,$tariff::rows('giza-plateau'),0);ck(is_array($r)&&$r['revision']===1&&!$r['commercially_approved']&&$writes===4,'entrance draft rate write remains noncommercial');
$before=$writes;$r=$taxonomy::saveGlobal(['expected_hash'=>hash('sha256',wp_json_encode($base)),'amounts'=>['ar'=>2000,'en'=>2500,'other'=>3100]]);
ck(is_array($r)&&!$r['retail_rate_changed']&&!$r['checkout_ready']&&$writes===$before+2&&!$locks,'global guide cost exact authorized update, no retail change');
ck($releases>=5,'cooperating SQL locks released');
echo "PASS $n assertions\n";
