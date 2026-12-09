<?php
define('ABSPATH',__DIR__);
require dirname(__DIR__).'/wp-content/plugins/mad4b-site-control-plane/includes/class-mad4b-scp-content-readiness-alerts.php';
class WP_Post {
 public function __construct(public int $ID,public string $post_type,public string $post_status='publish'){}
}
class FixtureDB {
 public function prepare($sql,...$args){return $sql;}
 public function get_var($sql){return 1;}
}
$GLOBALS['wpdb']=new FixtureDB;
$GLOBALS['fixture_posts']=[1=>new WP_Post(1,'page'),2=>new WP_Post(2,'elementor_library'),3=>new WP_Post(3,'elementor_library'),4=>new WP_Post(4,'page','draft'),5=>new WP_Post(5,'private_type'),6=>new WP_Post(6,'page'),7=>new WP_Post(7,'jet-engine')];
$GLOBALS['fixture_options']=['elementor_active_kit'=>3];
function get_post($id){return $GLOBALS['fixture_posts'][$id]??null;}
function get_post_status($id){$post=get_post($id);return $post?$post->post_status:false;}
function wp_is_post_revision($id){return $id===6;}
function wp_is_post_autosave($id){return false;}
function is_post_type_viewable($type){return $type==='page';}
function get_post_type_object($type){return (object)['publicly_queryable'=>$type==='page'];}
function get_post_meta($id,$key,$single=true){return $id===7&&$key==='_entry_type'?'listing':'';}
class FixtureJetListingType { public function slug(){return 'jet-engine';} }
function jet_engine(){return (object)['listings'=>(object)['post_type'=>new FixtureJetListingType]];}
function sanitize_key($v){return $v;}
function absint($v){return abs((int)$v);}
function get_current_blog_id(){return 1;}
function get_option($key,$default=[]){return $GLOBALS['fixture_options'][$key]??$default;}
function update_option($key,$value,$autoload=false){$GLOBALS['fixture_options'][$key]=$value;return true;}
function wp_generate_uuid4(){static $i=0;return 'generation-'.++$i;}
function check($ok,$name){if(!$ok)throw new RuntimeException($name);}
$c='MAD4B_SCP_Content_Readiness_Alerts';
$q=$c::BROWSER_QUEUE;
$entry=static fn($reason,$id)=>get_option($q)[hash('sha256',$reason.'|'.$id)]??null;
// Browser impact routes must remain a complete SQL-keyset walk under WPML's
// translation-filtered get_term() values; never page from mapped term IDs.
$impact_source=file_get_contents(dirname(__DIR__).'/wp-content/plugins/mad4b-site-control-plane/includes/trait-mad4b-scp-content-readiness-browser-impact.php');
check(is_string($impact_source)&&strpos($impact_source,'if($term_ids)$last_term_id=(int)end($term_ids);')!==false,
 'taxonomy keyset uses original ordered SQL term IDs');
check(strpos($impact_source,'if($terms)$last_term_id=(int)end($terms)->term_id;')===false,
 'WPML translated term objects cannot move the keyset cursor backwards');
check(strpos($impact_source,"if(\$type->name==='elementor_library')continue;")!==false,
 'Elementor definitions excluded from public browser page URLs');
check(strpos($impact_source,'if(empty($taxonomy->rewrite)||!is_array($taxonomy->rewrite))continue;')!==false,
 'query-only taxonomy URLs excluded from canonical no-query browser scope');
$c::browser_template_meta_changed(1,1,'_elementor_data','ignored');
check($entry('public_content_changed',1)!==null,'public ordinary document updated without save_post');
$first=$entry('public_content_changed',1)['generation'];
$c::browser_template_meta_changed(1,1,'_elementor_page_settings','ignored');
check($entry('public_content_changed',1)['generation']!==$first,'new generation on page settings');
check($c::browser_is_definition_post_type('jet-engine'),'native provider identifies internal listing type');
check(!$c::browser_is_definition_post_type('page'),'normal public page is not a listing definition');
check($c::queue_browser_recheck('public_content_changed',7),'internal listing converted to definition event');
check($entry('public_content_changed',7)===null,'no browser page event for internal listing');
$listing=$entry('listing_definition_changed',0);
check(is_array($listing)&&in_array('listing:7',$listing['resource_roots']??[],true),'listing root carried into native definition impact');
$c::browser_template_meta_changed(1,2,'_elementor_conditions',[]);
check($entry('template_changed',2)!==null,'template scoped invalidation');
$c::browser_template_meta_changed(1,3,'_elementor_page_settings',[]);
check($entry('runtime_changed',0)!==null&&$entry('template_changed',3)===null,'active kit sitewide invalidation');
$old=$entry('runtime_changed',0)['generation'];
$c::browser_option_changed('elementor_active_kit');
check($entry('runtime_changed',0)['generation']!==$old,'kit switch invalidates prior generation');
$old=$entry('runtime_changed',0)['generation'];
$c::browser_post_changed(3,get_post(3),true);
check($entry('runtime_changed',0)['generation']!==$old,'kit native save');
$old=$entry('runtime_changed',0)['generation'];
$c::browser_post_status_changed('draft','publish',get_post(3));
check($entry('runtime_changed',0)['generation']!==$old,'kit status transition');
$before=get_option($q);
foreach([4,5,6,7] as $id)$c::browser_template_meta_changed(1,$id,'_elementor_data','ignored');
$c::browser_template_meta_changed(1,1,'_edit_lock','ignored');
$c::browser_option_changed('unrelated_option');
check(get_option($q)===$before,'drafts, revisions, private and unrelated changes do not enqueue');
echo "PRESENTATION_RECHECK_NATIVE_EVENTS: PASS native page metadata, template metadata, active kit and generation invalidation\n";

// Origin generation barrier: keep pending work on a partial receipt,
// reject old generations, require a genuinely later origin request.
function current_user_can($cap){return $cap==='manage_options';}
function wp_parse_url($url,$part=-1){return parse_url($url,$part);}
check($c::queue_browser_recheck('native_index_repaired',0,null,$repair_generation),'index recheck queued');
$repair=$entry('native_index_repaired',0);
check($repair['origin_pending']&&$repair['generation']===$repair_generation,'pending repair carries exact generation');
$ack=['status'=>'ok','generation_acknowledged'=>true,'requested_paths'=>2,'paths'=>2,'versioned'=>2];
check(!$c::record_index_origin_ack($repair_generation,array_replace($ack,['versioned'=>1])),'partial origin cannot release pending barrier');
check(!$c::record_index_origin_ack('old-generation',$ack),'different repair generation refused');
check($c::record_index_origin_ack($repair_generation,$ack),'qualified full origin acknowledgment stored');
$repair=$entry('native_index_repaired',0);
$barrier=$repair['origin_acknowledged_ms'];
$input=['captured_at'=>gmdate('c',intdiv($barrier,1000)+2),'recheck'=>['page'=>'https://fixture.example.test/native-field-fixture/','generation'=>$repair_generation]];
$raw=['available'=>true,'complete'=>true,'response_freshness'=>['receipt_bound'=>true,'path_digest'=>hash('sha256','/native-field-fixture/'),'request_started_ms'=>$barrier+1,'rendered_ms'=>$barrier+2]];
check($c::browser_index_response_fresh($input,$repair,$raw),'fresh request after barrier');
$bad=$raw;$bad['response_freshness']['request_started_ms']=$barrier;
check(!$c::browser_index_response_fresh($input,$repair,$bad),'in-flight old request cannot close repair');
$bad=$raw;$bad['response_freshness']['request_started_ms']=$barrier-1000;$bad['response_freshness']['rendered_ms']=$barrier-500;
check(!$c::browser_index_response_fresh($input,$repair,$bad),'cached old response cannot close repair');
$bad=$raw;$bad['response_freshness']['receipt_bound']=false;
check(!$c::browser_index_response_fresh($input,$repair,$bad),'mutated marker cannot close repair');
$bad=$raw;$bad['response_freshness']['path_digest']=hash('sha256','/unrelated/');
check(!$c::browser_index_response_fresh($input,$repair,$bad),'unrelated path cannot close repair');
check(!$c::browser_index_response_fresh($input,array_replace($repair,['origin_pending'=>true]),$raw),'pending origin never closes');
check(!$c::browser_index_response_fresh($input,$repair,null),'missing validated raw evidence never closes');
check(!$c::record_index_origin_ack($repair_generation,$ack),'duplicate receipt cannot advance barrier');
check($c::queue_browser_recheck('native_index_repaired',0,null,$next_generation)&&$next_generation!==$repair_generation,'new repair replaces old generation');
check(!$c::record_index_origin_ack($repair_generation,$ack),'old acknowledgment cannot release new repair');
echo "PRESENTATION_ORIGIN_BARRIER: PASS exact generation, partial acknowledgment, request start, stale response, wrong route and missing evidence\n";

// A durable recovery holds only qualified dependencies and a generation.
// The worker cannot invoke the native index writer.
$GLOBALS['fixture_cron']=false;$GLOBALS['fixture_events']=[];
function wp_doing_cron(){return $GLOBALS['fixture_cron'];}
function wp_next_scheduled($hook,$args){return $GLOBALS['fixture_events'][json_encode([$hook,$args])]??false;}
function wp_schedule_single_event($at,$hook,$args,$error=false){$GLOBALS['fixture_events'][json_encode([$hook,$args])]=$at;return true;}
class MAD4B_Page_Dependency_Cache {
 public static array $calls=[];
 public static bool $success=false;
 public static function ready(){return true;}
 public static function invalidate($deps,$cause){
  self::$calls[]=[$deps,$cause];
  $n=count($deps);
  return ['contract'=>'mad4b.page-dependency.invalidate.v1','affected'=>1,'origin_purge'=>[
   'status'=>self::$success?'ok':'unavailable','generation_acknowledged'=>self::$success,
   'requested_paths'=>$n,'paths'=>self::$success?$n:0,'versioned'=>self::$success?$n:0]];
 }
}
check($c::queue_browser_recheck('native_index_repaired',0,['post:1','term:category:2'],$retry_gen),'persist verified dependencies');
$r=$c::retry_index_cache($retry_gen);
check($r['state']==='CACHE_RETRY_PENDING'&&$r['retry_scheduled']&&!$r['index_rewritten']&&!$r['closed'],'failure schedules cache-only retry');
$item=$entry('native_index_repaired',0);
check($item['generation']===$retry_gen&&$item['origin_pending']&&$item['cache_recovery']['attempts']===1,'durable retry state');
$r=$c::retry_index_cache($retry_gen);
check($r['state']==='NOT_DUE'&&count(MAD4B_Page_Dependency_Cache::$calls)===1,'backoff prevents duplicate mutation');
check(!$c::queue_browser_recheck('native_index_repaired',0,null,$unused),'unqualified replacement cannot lose pending scope');
check($c::queue_browser_recheck('native_index_repaired',0,['post:2'],$retry_new),'new repair coalesces old dependencies');
check($entry('native_index_repaired',0)['cache_recovery']['dependencies']===['post:1','post:2','term:category:2'],'outstanding union retained');
check($c::retry_index_cache($retry_gen)['state']==='SUPERSEDED_OR_UNAVAILABLE','stale cron no mutation');
MAD4B_Page_Dependency_Cache::$success=true;
$r=$c::retry_index_cache($retry_new);
check($r['state']==='BROWSER_RECHECK_PENDING'&&$r['origin_barrier_recorded']&&!$r['index_rewritten']&&!$r['closed'],'cache success establishes barrier only');
check(!$entry('native_index_repaired',0)['origin_pending'],'pending origin cleared after exact acknowledgment');
check(count(MAD4B_Page_Dependency_Cache::$calls)===2,'two cache operations; no duplicate write');
check($c::retry_index_cache($retry_new)['state']==='SUPERSEDED_OR_UNAVAILABLE','completed cache phase not repeated');
echo "PRESENTATION_INDEX_CACHE_RECOVERY: PASS persisted retry, backoff, generation CAS, scope union, cache-only replay and no false closure\n";

$GLOBALS['fixture_options'][$c::POLICY]=['index_cache_recovery'=>['base_seconds'=>45,'max_seconds'=>180,'watchdog_seconds'=>60]];
check($c::index_cache_retry_policy()===['base_seconds'=>45,'max_seconds'=>180,'watchdog_seconds'=>60],'native configurable retry policy');
$GLOBALS['fixture_options'][$c::POLICY]=['index_cache_recovery'=>['base_seconds'=>0,'max_seconds'=>'invalid','watchdog_seconds'=>-1]];
check($c::index_cache_retry_policy()===['base_seconds'=>30,'max_seconds'=>3600,'watchdog_seconds'=>300],'invalid policy defaults');
check($c::queue_browser_recheck('native_index_repaired',0,['post:3'],$watch_gen),'watchdog pending generation');
$GLOBALS['fixture_events']=[];
check($c::ensure_index_cache_recovery_schedule(),'recover missing retry and watchdog');
check(is_int(wp_next_scheduled('mad4b_native_index_cache_retry',[$watch_gen]))&&
 is_int(wp_next_scheduled('mad4b_native_index_cache_watchdog',[])),'both native events restored');
unset($GLOBALS['fixture_events'][json_encode(['mad4b_native_index_cache_retry',[$watch_gen]])]);
$GLOBALS['fixture_cron']=true;$c::index_cache_watchdog();$GLOBALS['fixture_cron']=false;
check(is_int(wp_next_scheduled('mad4b_native_index_cache_retry',[$watch_gen])),'watchdog restores lost event');
echo "PRESENTATION_INDEX_CACHE_WATCHDOG: PASS configurable policy, invalid defaults and missing schedule recovery\n";

$dispatch=['key'=>hash('sha256','native_index_repaired|0'),'generation'=>'g','scope_digest'=>str_repeat('a',64),'viewport_digest'=>str_repeat('b',64),'page'=>'https://fixture.example.test/a/','viewport'=>['width'=>1280,'height'=>900],'page_index'=>250,'expected_revision'=>0];
$item=['reason'=>'native_index_repaired','origin_pending'=>false,'generation'=>'g'];
$impact=['scope_digest'=>$dispatch['scope_digest'],'cursor'=>250,'total'=>251,'pages'=>[$dispatch['page']],'viewport_plan'=>['complete'=>true,'digest'=>$dispatch['viewport_digest'],'viewports'=>[$dispatch['viewport']]]];
$cursor=$c::repair_dispatch_cursor($dispatch,$item,$impact);
check($cursor['revision']===1&&$cursor['page_index']===250&&$cursor['viewport_index']===0,'exact dispatch cursor');
$item['dispatch_cursor']=$cursor;
check($c::repair_dispatch_cursor($dispatch,$item,$impact)===null,'stale revision refused');
$dispatch['expected_revision']=1;
check($c::repair_dispatch_cursor($dispatch,$item,$impact)['revision']===2,'advance revision');
foreach(['generation'=>'old','page'=>'https://foreign.example/','page_index'=>251,'scope_digest'=>str_repeat('c',64),'viewport'=>['width'=>400,'height'=>900]] as $k=>$v)
 check($c::repair_dispatch_cursor(array_replace($dispatch,[$k=>$v]),$item,$impact)===null,'invalid dispatch '.$k);
check($c::repair_dispatch_cursor($dispatch,array_replace($item,['origin_pending'=>true]),$impact)===null,'pending origin no dispatch');
echo "PRESENTATION_DISPATCH_CURSOR: PASS exact route, scope, generation and revision CAS\n";

$token=str_repeat('a',64);$now=time();
$binding=['generation'=>'g','dispatch_revision'=>2,'dispatch_token'=>$token,'page'=>$dispatch['page'],'viewport'=>$dispatch['viewport'],'scope_digest'=>$dispatch['scope_digest'],'viewport_digest'=>$dispatch['viewport_digest']];
$leased=['reason'=>'native_index_repaired','generation'=>'g','origin_pending'=>false,'dispatch_lease'=>[
 'revision'=>2,'token_sha256'=>hash('sha256',$token),'expires_at'=>$now+60,'page_sha256'=>hash('sha256',$binding['page']),
 'device'=>'viewport-1280x900','scope_digest'=>$binding['scope_digest'],'viewport_digest'=>$binding['viewport_digest']]];
check($c::repair_lease_active($leased,$now),'active lease');
check($c::repair_lease_receipt_matches($binding,$leased,$now),'matching lease receipt');
foreach(['dispatch_token'=>str_repeat('b',64),'dispatch_revision'=>1,'generation'=>'old','page'=>'https://fixture.example.test/b/','viewport'=>['width'=>400,'height'=>900],'scope_digest'=>str_repeat('c',64)] as $k=>$v)
 check(!$c::repair_lease_receipt_matches(array_replace($binding,[$k=>$v]),$leased,$now),'invalid lease '.$k);
check(!$c::repair_lease_receipt_matches($binding,$leased,$now+60),'expired lease cannot acknowledge');
check(!$c::repair_lease_active($leased,$now+60),'expired lease reclaimable');
$key=hash('sha256','native_index_repaired|0');
$qrows=get_option($q);$qrows[$key]=$leased;update_option($q,$qrows,false);
$release=array_intersect_key($binding,array_flip(['generation','dispatch_revision','dispatch_token']));
check(!$c::release_repair_dispatch(array_replace($release,['dispatch_revision'=>1]))['released'],'stale worker cannot release');
check($c::release_repair_dispatch($release)['released'],'exact lease released');
check(!isset(get_option($q)[$key]['dispatch_lease']),'release persisted');
echo "PRESENTATION_DISPATCH_LEASE: PASS active lease, exact receipt fence, expiry and release CAS\n";

$GLOBALS['fixture_options'][$c::POLICY]=['index_cache_recovery'=>['browser_lease_seconds'=>120,'browser_heartbeat_seconds'=>20]];
check($c::repair_lease_policy()===['lease_seconds'=>120,'heartbeat_seconds'=>20],'configured lease policy');
$qrows=get_option($q);$qrows[$key]=$leased;update_option($q,$qrows,false);
$renew=$c::renew_repair_dispatch($release);
check($renew['renewed']&&$renew['revision']===2&&$renew['expires_at']-$renew['server_now']===120,'exact lease renewal');
check($renew['certifies_behavior']===false,'renewal does not certify behavior');
check(!$c::renew_repair_dispatch(array_replace($release,['dispatch_token'=>str_repeat('b',64)]))['renewed'],'wrong token cannot renew');
check(!$c::renew_repair_dispatch(array_replace($release,['generation'=>'other']))['renewed'],'wrong generation cannot renew');
$qrows=get_option($q);$qrows[$key]['dispatch_lease']['expires_at']=time()-1;update_option($q,$qrows,false);
check(!$c::renew_repair_dispatch($release)['renewed'],'expired lease cannot revive');
$GLOBALS['fixture_options'][$c::POLICY]=['index_cache_recovery'=>['browser_lease_seconds'=>-1,'browser_heartbeat_seconds'=>5000]];
check($c::repair_lease_policy()===['lease_seconds'=>900,'heartbeat_seconds'=>30],'invalid policy falls back');
echo "PRESENTATION_DISPATCH_HEARTBEAT: PASS configurable policy, exact renewal, expiry, invalid token and generation\n";
