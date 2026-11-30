<?php
// Isolated test of the real reconciler; no WordPress connection or actual writes.
define('ABSPATH','/isolated/');
define('MAD4B_READINESS_SCHEDULED_RUN',true);
class WP_Error {public $code; public function __construct($code,...$unused){$this->code=$code;} public function get_error_code(){return $this->code;}}
function is_wp_error($x){return $x instanceof WP_Error;}
function get_option($k,$d=[]){return $GLOBALS['opts'][$k]??$d;}
function update_option($k,$v,$a=false){$GLOBALS['opts'][$k]=$v;return true;}
function get_current_user_id(){return 0;}
function current_user_can($x){return false;}
function get_post_types($a,$b){return [];}
function sanitize_key($v){return preg_replace('/[^a-z0-9_-]/','',strtolower((string)$v));}
function absint($v){return abs((int)$v);}
function get_current_blog_id(){return 6;}
function has_filter($x,$cb=null){return $cb===null?true:(!empty($GLOBALS['enrolled_callbacks'][$cb[0]])?45:false);}
function sanitize_text_field($s){return trim(strip_tags((string)$s));}
function wp_strip_all_tags($s){return strip_tags((string)$s);}
function wp_json_encode($s,$flags=0){return json_encode($s,$flags);}
function post_type_exists($s){return false;}
function apply_filters($name,$value,...$args){
    if($name!=='mad4b/content_readiness/external_issues')return $value;
    if(!empty($GLOBALS['throw_external']))throw new TypeError('fixture callback failed');
    return $GLOBALS['external_feed']??$value;
}
// Mirror WordPress compat.php string polyfills in this WordPress-free fixture.
if (!function_exists('str_starts_with')) {function str_starts_with($haystack,$needle){return $needle==='' || strpos($haystack,$needle)===0;}}
if (!function_exists('str_contains')) {function str_contains($haystack,$needle){return $needle==='' || strpos($haystack,$needle)!==false;}}
if(!function_exists('mb_substr')){function mb_substr($s,$start,$len=null){return substr($s,$start,$len);}}

class FakeDB {public $posts='wp_posts',$postmeta='wp_postmeta',$last_error='fixture inventory unavailable';function prepare($s,...$a){return $s;}function get_var($s){return 1;}function get_results($s,$mode){return null;}}
define('ARRAY_A','ARRAY_A');
$wpdb=new FakeDB();
require dirname(__DIR__,2).'/includes/class-mad4b-scp-content-readiness-alerts.php';
$c=MAD4B_SCP_Content_Readiness_Alerts::class;
$m=new ReflectionMethod($c,'reconcile_discovered');
// Reflection invocation needs explicit accessibility before PHP 8.1.
if (PHP_VERSION_ID < 80100) $m->setAccessible(true);
function ok($v,$s){if(!$v){fwrite(STDERR,"FAIL $s\n");exit(1);}echo "PASS $s\n";}
function row($code,$source='',$status='open') {
    $r=['id'=>hash('sha256','6|site|0|'.$code),'post_type'=>'site','object_id'=>0,'code'=>$code,'severity'=>'medium','label'=>'fixture','status'=>$status,'last_seen'=>'prior'];
    if($source!=='')$r['source']=$source;
    return $r;
}
$core=row('cron_overdue');$fresh=row('form_submissions_unread');
$ext=row('dfsb_archive_meta_missing','dynamic-filter-seo-bridge');
$unknown=row('unknown_code');
$GLOBALS['opts']=[$c::POLICY=>['scheduled_scan_enabled'=>true,'check_cron'=>true,'form_id'=>6],$c::STORE=>array_column([$core,$ext,$unknown],null,'id')];
$scan=['complete'=>false,'capacity_ok'=>true,'scope_status'=>['native'=>['complete'=>true],'external'=>['complete'=>false]],'issue_scopes'=>[$fresh['id']=>'native',$ext['id']=>'external'],'issues'=>[$fresh,array_merge($ext,['label'=>'untrusted changed'])],'scanned'=>1];
$before=get_option($c::STORE);
ok(is_wp_error($c::reconcile($scan,true))&&get_option($c::STORE)===$before,'public caller cannot supply partial admission');
$result=$m->invoke(null,$scan,true,true);
$after=get_option($c::STORE);
ok(($result['status']??'')==='partial'&&$result['complete']===false,'partial result not full certification');
ok($after[$core['id']]['status']==='resolved','complete native scope closes confirmed absent finding');
ok($after[$fresh['id']]['status']==='open','complete native scope records fresh finding');
ok($after[$ext['id']]===$ext,'failed shared provider preserves exact prior row');
ok($after[$unknown['id']]===$unknown,'unknown historic ownership remains untouched');
ok(end($GLOBALS['opts'][$c::AUDIT])['event']==='scan_partial','partial audit does not claim complete scan');
$before=$after;
$bad=$scan;$bad['capacity_ok']=false;
ok(is_wp_error($m->invoke(null,$bad,true,true))&&get_option($c::STORE)===$before,'capacity gate preserved');
$bad=$scan;$bad['scope_status']['external']['identity_conflict']=true;
ok(is_wp_error($m->invoke(null,$bad,true,true))&&get_option($c::STORE)===$before,'identity conflicts fail closed');
$bad=$scan;$bad['issue_scopes'][$fresh['id']]='external';$bad['scope_status']['external']['complete']=true;
ok(is_wp_error($m->invoke(null,$bad,true,true))&&get_option($c::STORE)===$before,'cross-scope issue rejected');
$scan['scope_status']['external']['complete']=true;$scan['issues']=[$fresh];
$result=$m->invoke(null,$scan,true,true);
ok(!is_wp_error($result)&&get_option($c::STORE)[$ext['id']]===$ext,'absent external row never closes from shared partial feed');
$GLOBALS['opts'][$c::POLICY]['scheduled_scan_enabled']=false;
ok(is_wp_error($m->invoke(null,$scan,true,true)),'site opt-out remains mandatory');

$GLOBALS['opts']=[$c::POLICY=>['scheduled_scan_enabled'=>true,'check_cron'=>true],
    $c::STORE=>[$core['id']=>$core,$ext['id']=>$ext],
    'cron'=>[time()-172800=>['fixture_hook'=>['entry']]]];
$GLOBALS['external_feed']=new WP_Error('fixture_feed_unavailable');
$discovery=$c::discover();
ok(!$discovery['complete'] && $discovery['scope_status']['external']['reason']==='fixture_feed_unavailable','real discovery exposes external failure reason');
ok($discovery['scope_status']['presentation_integrity']['reason']==='template_inventory_unavailable','real discovery exposes presentation failure reason');
ok($discovery['scope_status']['native']['complete']===true && $discovery['scope_status']['native']['issue_count']===1,'native discovery survives independent failures');
ok($discovery['scope_status']['locale_experience']['closure_covered']===false,'stale locale evidence is not absence proof');
$result=$c::run_scheduled();
ok(($result['status']??'')==='partial'&&get_option($c::STORE)[$ext['id']]===$ext,'real scheduled discovery to reconcile preserves failed provider');
ok(($c::run_scheduled()['status']??'')==='not_due','partial scan honors existing schedule interval');

$GLOBALS['opts'][$c::STORE]=[$core['id']=>$core,$ext['id']=>$ext];
$before=get_option($c::STORE);
$scan=['complete'=>false,'capacity_ok'=>true,'scope_status'=>[
    'native'=>['complete'=>true,'closure_covered'=>false],
    'external'=>['complete'=>false]],'issue_scopes'=>[],'issues'=>[],'scanned'=>1];
$result=$m->invoke(null,$scan,true,true);
ok(!is_wp_error($result)&&get_option($c::STORE)===$before,'insufficient absence coverage preserves completed-group prior finding');
$scan['scope_status']['native']['complete']=false;
ok(is_wp_error($m->invoke(null,$scan,true,true))&&get_option($c::STORE)===$before,'all failed scopes cannot mutate ledger');

function get_post_type($id){return $id===51?'transportations':'tours-and-activities';}
function get_post_status($id){return 'publish';}
if(true){
    class MAD4B_CP4_Cost_Alerts_V1 {
        public static $calls=0,$result=[],$close=false;
        public static function discover(){self::$calls++;return self::$result;}
        public static function admissible($row){return in_array($row,self::$result['issues']??[],true);}
        public static function can_resolve($row){return self::$close;}
    }
    class MAD4B_Transport_PDF_Central_Alerts_V1 {
        public static $calls=0,$result=[];
        public static function discover(){self::$calls++;return self::$result;}
        public static function admissible($row){return in_array($row,self::$result['issues']??[],true);}
        public static function can_resolve($row){return false;}
    }
}
$cost=MAD4B_CP4_Cost_Alerts_V1::class;
$transport=MAD4B_Transport_PDF_Central_Alerts_V1::class;
$GLOBALS['enrolled_callbacks']=[$cost=>true,$transport=>true];
$code='cp4_cost_123456789abc';
$costrow=['id'=>hash('sha256','6|tours-and-activities|111|'.$code),'post_type'=>'tours-and-activities','object_id'=>111,
'code'=>$code,'severity'=>'high','label'=>'fixture cost','source'=>'mad4b-package-cost-readiness','source_evidence'=>[]];
$tr=row('transport_route_review','mad4b-transport-pdf-alerts');
$cost::$result=['complete'=>true,'source'=>'mad4b-package-cost-readiness','issues'=>[$costrow]];
$transport::$result=['complete'=>false,'reason'=>'fixture_transport_unavailable','issues'=>[]];
$GLOBALS['opts']=[$c::POLICY=>['scheduled_scan_enabled'=>true],$c::STORE=>[$tr['id']=>$tr]];
$GLOBALS['external_feed']=new WP_Error('aggregate_failed');
$d=$c::discover();
ok(!$d['complete'] && $d['scope_status']['external_cp4_cost']['complete']===true,'independent native cost provider recovered');
ok($d['scope_status']['external_transport_pdf']['reason']==='fixture_transport_unavailable','independent transport failure exposed');
ok($d['issue_scopes'][$costrow['id']]==='external_cp4_cost','exact provider ownership assigned');
$result=$c::run_scheduled();
ok(($result['status']??'')==='partial'&&isset(get_option($c::STORE)[$costrow['id']])&&get_option($c::STORE)[$tr['id']]===$tr,'recovered provider updates while failed transport unchanged');
$cost::$result['issues']=[];
$cost::$close=false;
$GLOBALS['opts'][$c::AUDIT]=[];
$c::run_scheduled();
ok(get_option($c::STORE)[$costrow['id']]['status']==='open','original can_resolve denial remains authoritative');
$cost::$close=true;
$GLOBALS['opts'][$c::AUDIT]=[];
$c::run_scheduled();
ok(get_option($c::STORE)[$costrow['id']]['status']==='resolved','original exact closure proof permits resolved cost');
$cost::$result['issues']=[array_merge($costrow,['source'=>'wrong_source'])];
$d=$c::discover();
ok($d['scope_status']['external_cp4_cost']['reason']==='native_provider_identity_mismatch','cross-provider payload rejected');
unset($GLOBALS['enrolled_callbacks'][$cost]);
$n=$cost::$calls;
$d=$c::discover();
ok($d['scope_status']['external_cp4_cost']['reason']==='native_provider_unavailable'&&$cost::$calls===$n,'unregistered provider not invoked');
$GLOBALS['external_feed']=[];
$n=$transport::$calls;
$d=$c::discover();
ok(!isset($d['scope_status']['external_transport_pdf'])&&$transport::$calls===$n,'healthy legacy aggregate not repeated');

if(true){
    class MAD4B_SCP_Site_Profile {public static function site_uuid(){return 'fixture-site';}}
    class MAD4B_Destination_Term_Alerts_V1 {
        public const CONTRACT='mad4b.destination-term-integrity.v1';
        public static $result=[],$close=false;
        public static function scan(){return self::$result;}
        public static function can_resolve($row){return self::$close;}
    }
    class MAD4B_Media_Origin_Integrity_V1 {
        public static $result=[],$policy=[];
        public static function scan($policy){self::$policy=$policy;return self::$result;}
    }
}
$term=MAD4B_Destination_Term_Alerts_V1::class;
$media=MAD4B_Media_Origin_Integrity_V1::class;
$GLOBALS['enrolled_callbacks']=[$term=>true,$media=>true];
$term::$result=['complete'=>true,'issues'=>[],'coverage'=>['contract'=>$term::CONTRACT,'complete'=>true,'site_uuid'=>'fixture-site','taxonomy'=>'destinations','issues'=>0]];
$media::$result=['complete'=>true,'issues'=>[],'contract'=>'mad4b.media-origin-integrity.v1','site_uuid'=>'fixture-site','read_only'=>true,'mutations_performed'=>false,'automatic_origin_rewrite'=>false,'issue_count'=>0];
$termrow=row('term_local_missing','mad4b-destination-term-integrity');
$mediarow=row('media_foreign_upload_origin','mad4b-media-origin-integrity');
$GLOBALS['opts']=[$c::POLICY=>['scheduled_scan_enabled'=>true],$c::STORE=>array_column([$termrow,$mediarow],null,'id')];
$GLOBALS['throw_external']=true;
$d=$c::discover();
ok($d['scope_status']['external']['reason']==='external_feed_exception','legacy callback exception isolated');
ok($d['scope_status']['external_destination_terms']['complete']===true,'term census independently recovered');
ok($d['scope_status']['external_media_origin']['complete']===true&&$d['scope_status']['external_media_origin']['closure_covered']===false,'media scan qualified without absence closure');
ok($media::$policy===$c::rules(),'media receives exact current policy');
$result=$c::run_scheduled();
ok(($result['status']??'')==='partial'&&get_option($c::STORE)[$termrow['id']]===$termrow&&get_option($c::STORE)[$mediarow['id']]===$mediarow,'failed shared feed cannot close media or unconfirmed terms');
$term::$close=true;
$GLOBALS['opts'][$c::AUDIT]=[];
$c::run_scheduled();
ok(get_option($c::STORE)[$termrow['id']]['status']==='resolved'&&get_option($c::STORE)[$mediarow['id']]===$mediarow,'term native readback permits closure while media remains open');
$term::$result['coverage']['site_uuid']='foreign-site';
$media::$result['mutations_performed']=true;
$d=$c::discover();
ok(!$d['scope_status']['external_destination_terms']['complete'],'foreign term coverage denied');
ok(!$d['scope_status']['external_media_origin']['complete'],'media mutation claim denied');
$media::$result['mutations_performed']=false;
$media::$result['complete']=false;
$media::$result['error']='visual_lineage_unverified';
$d=$c::discover();
ok($d['scope_status']['external_media_origin']['reason']==='visual_lineage_unverified','exact media error preserved');
unset($GLOBALS['throw_external']);

// Real scheduled retry: bind exact tenant, policy and prior full-scan receipt.
$GLOBALS['opts']=[$c::POLICY=>['scheduled_scan_enabled'=>true,'scheduled_scan_interval_minutes'=>60],
    $c::STORE=>[$mediarow['id']=>$mediarow]];
$GLOBALS['enrolled_callbacks']=[$cost=>true,$transport=>true,$term=>true,$media=>true];
$GLOBALS['external_feed']=new WP_Error('aggregate_failed');
$cost::$result=['complete'=>true,'source'=>'mad4b-package-cost-readiness','issues'=>[]];
$transport::$result=['complete'=>false,'reason'=>'fixture_transport_unavailable','issues'=>[]];
$term::$result['coverage']['site_uuid']='fixture-site';
$media::$result['complete']=true;
unset($media::$result['error']);
$result=$c::run_scheduled();
ok(($result['status']??'')==='partial','full partial scan seeds retry basis');
$history=&$GLOBALS['opts'][$c::AUDIT];
$idx=count($history)-1;
$history[$idx]['at']=gmdate('c',time()-1805);
$window=$c::scheduled_window();
ok($window['mode']==='retry'&&$window['due']&&$window['scopes']===['external_transport_pdf'],'retry selects only failed independent source');
$full_due=$window['full_due_timestamp'];
$bad=$window;$bad['basis_sha256']='stale';
ok(is_wp_error($c::run_scheduled($bad)),'stale planned retry window rejected');
$n=$cost::$calls;$t=$transport::$calls;
$transport::$result=['complete'=>true,'source'=>'mad4b-transport-pdf-alerts','issues'=>[]];
$result=$c::run_scheduled($window);
ok(($result['status']??'')==='partial'&&$cost::$calls===$n&&$transport::$calls===$t+1,'selective retry does not repeat successful cost scan');
ok(get_option($c::STORE)[$mediarow['id']]===$mediarow,'unscanned media row preserved on retry');
ok(end($history)['event']==='scan_retry','retry audit distinct from full partial');
$next=$c::scheduled_window();
ok($next['mode']==='full'&&!$next['due']&&$next['full_due_timestamp']===$full_due,'retry does not postpone full cadence');
ok($c::scheduled_window(null,$full_due)['due']===true,'full scan wins at original deadline');
array_pop($history);
$transport::$result=['complete'=>false,'reason'=>'still_unavailable','issues'=>[]];
$result=$c::run_scheduled();
ok(is_wp_error($result)&&end($history)['event']==='scan_retry_failed','failed retry recorded without claiming success');
ok($c::scheduled_window()['mode']==='full','failed retry consumes one retry slot');
array_pop($history);
$GLOBALS['opts'][$c::POLICY]['check_wpml']=false;
ok($c::scheduled_window()['mode']==='full','changed policy invalidates retry basis');
$GLOBALS['opts'][$c::POLICY]['scheduled_scan_interval_minutes']=15;
ok($c::scheduled_window()['mode']==='full','15 minute cadence reserves no extra retry');

// Restore the capacity actually deployed on both sites without truncating active issues.
$GLOBALS['opts']=[$c::POLICY=>['scheduled_scan_enabled'=>true,'check_cron'=>true],$c::STORE=>[]];
for($i=0;$i<3001;$i++){
    $r=row('fixture_prior_'.$i);
    $GLOBALS['opts'][$c::STORE][$r['id']]=$r;
}
$before=get_option($c::STORE);
$scan=['complete'=>false,'capacity_ok'=>true,'scope_status'=>['native'=>['complete'=>true,'closure_covered'=>false]],'issue_scopes'=>[],'issues'=>[],'scanned'=>1];
$result=$m->invoke(null,$scan,true,true);
ok(!is_wp_error($result)&&get_option($c::STORE)===$before,'deployed 3001 active alerts survive reconciliation');
for($i=3001;$i<6001;$i++){
    $r=row('fixture_prior_'.$i);
    $GLOBALS['opts'][$c::STORE][$r['id']]=$r;
}
$before=get_option($c::STORE);
$result=$m->invoke(null,$scan,true,true);
ok(is_wp_error($result)&&$result->get_error_code()==='mad4b_readiness_active_capacity_exceeded'&&get_option($c::STORE)===$before,'6001 active alerts retain fail-closed capacity and exact ledger');
