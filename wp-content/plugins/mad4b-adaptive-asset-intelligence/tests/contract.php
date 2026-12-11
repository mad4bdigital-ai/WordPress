<?php
/** Native contract: no WordPress bootstrap, safe and repeatable. */
error_reporting(E_ALL);
// Exact isolated queue fixture, never a live WordPress DB.
define('ABSPATH','/mock/');
define('WP_CONTENT_DIR',sys_get_temp_dir().'/mad4b-worker-fixture-'.bin2hex(random_bytes(8)));
define('WP_CLI',true);
$GLOBALS['opts']=['mad4b_scp_brand_context_profile_v1'=>['site_uuid'=>'e5e64bca-ed62-48d2-b2b3-dff693cd702a','brand_id'=>'4f422f41f1564dc2a687326ac7c21634']];
$GLOBALS['events']=[];$GLOBALS['env']='staging';$GLOBALS['site']='https://tours.dev.mad4b.com';
function wp_get_environment_type(){return $GLOBALS['env'];}
function home_url(){return $GLOBALS['site'];}
function site_url(){return $GLOBALS['siteurl']??$GLOBALS['site'];}
function wp_parse_url($url,$kind=null){return parse_url($url,$kind);}
function get_option($key,$default=false){return $GLOBALS['opts'][$key]??$default;}
function update_option($key,$value,$autoload=null){$GLOBALS['opts'][$key]=$value;return true;}
function sanitize_key($s){return preg_replace('/[^a-z0-9_\-]/','',strtolower((string)$s));}
function sanitize_text_field($s){return strip_tags((string)$s);}
function do_action($event,$data=null){$GLOBALS['events'][]=[$event,$data];}
require_once dirname(__DIR__).'/includes/class-mad4b-scp-adaptive-asset-intelligence.php';
function check($ok,$label){if(!$ok){fwrite(STDERR,'FAIL '.$label."\n");exit(3);}echo 'PASS '.$label."\n";}
$c='MAD4B_SCP_Adaptive_Asset_Intelligence';
check($c::scope(),'exact staging scope');
$a=$c::mark_dirty('elementor_document_saved','/tours-and-activities/');
check(!empty($a['queued'])&&count($c::queue())===1,'enqueue a changed published route');
check(get_option($c::EPOCH,1)===2,'invalidation epoch increments once');
$b=$c::mark_dirty('elementor_document_saved','/tours-and-activities/');
check(!empty($b['deduplicated'])&&get_option($c::EPOCH,1)===2,'dedup repeated authoring event');
check(count($c::notification_feed())===1,'first notification stored');
$source_token=$c::queue()[0]['source_token'];
$ack=$c::acknowledge_worker('/tours-and-activities/','hold','high CLS',$source_token);
check(!empty($ack['ok']) && !empty($ack['retry_scheduled'])
 && count($c::queue())===1 && $c::queue()[0]['state']==='hold',
 'HOLD retains the same revision for a bounded retry');
check(count($GLOBALS['events'])===2,'both operational notifications dispatched to the shared event hook');
check(($GLOBALS['events'][1][0]??'')==='mad4b/notifications/recorded'
 && ($GLOBALS['events'][1][1]['external_delivery']??null)===false,'shared notification contract, no unsolicited external sends');
check(count($c::notification_feed())===2,'notification inbox persists hold');
$c::acknowledge_worker('/tours-and-activities/','hold','high CLS');
check(count($c::notification_feed())===2,'duplicate state deduped');
check(count($c::queue())===1 && ($c::queue()[0]['attempts']??0)===2,
 'Repeated HOLD never silently certifies or drops work');
$bad=$c::acknowledge_worker('/wp-admin/','certified','unsafe');
check(empty($bad['ok']),'unsafe route rejected');
$refreshed=$c::mark_dirty('elementor_document_saved','/tours-and-activities/');
$new_token=$c::queue()[0]['source_token'];
check(!empty($refreshed['deduplicated']) && $new_token!==$source_token
 && $c::queue()[0]['state']==='pending' && $c::queue()[0]['attempts']===0,
 'A new revision rotates source token and resets retry state');
$stale=$c::acknowledge_worker('/tours-and-activities/','certified','stale browser proof',$source_token);
check(($stale['error']??'')==='source_revision_changed' && count($c::queue())===1,
 'A stale result cannot certify or retire the new revision');
$resolved=$c::acknowledge_worker('/tours-and-activities/','native','current approved fallback',$new_token);
check(!empty($resolved['ok']) && count($c::queue())===0,
 'Only current original native resolution retires the queued revision');
// The batch limit limits dispatch, not durable pending revisions.
$priorOpts=$GLOBALS['opts'];$priorEvents=$GLOBALS['events'];
for($i=0;$i<65;$i++){
 $queued=$c::mark_dirty('coverage_test','/coverage-'.$i.'/',false);
 check(!empty($queued['queued']),'queue_coverage_'.$i);
}
check(count($c::queue())===65,'all pending revisions retained beyond fifty');
check(count($c::due_worker_jobs(25))===25,'bounded dispatch remains intact');
$oldest=$c::queue()[64];
check($oldest['path']==='/coverage-0/','oldest pending job retained');
$result=$c::acknowledge_worker($oldest['path'],'native','fixture exact proof',$oldest['source_token']);
check(!empty($result['ok'])&&count($c::queue())===64,'oldest retained revision acknowledged by exact token');
$GLOBALS['opts']=$priorOpts;$GLOBALS['events']=$priorEvents;
$source_uuid=$c::uuid();
$GLOBALS['env']='production';
check($c::scope(),'production works for the exact registered installed company');
check($c::environment()==='production','runtime environment readback is dynamic');
$source_db=$GLOBALS['opts'];
$GLOBALS['opts']=['mad4b_scp_brand_context_profile_v1'=>[
 'site_uuid'=>'a3a7cc36-db7e-4a14-8456-b41857def05c',
 'brand_id'=>'6568e330070a40e685ff36ccb7a726e1']];
$GLOBALS['site']='https://wayfatours.com';
$GLOBALS['siteurl']='https://wayfatours.com';
check($c::scope() && $c::host()==='wayfatours.com','independent Wayfa production scope');
check($c::uuid()!==$source_uuid,'different tenants retain distinct UUIDs');
check($c::worker_state()==='not_configured','company without native worker does not pretend a worker is active');
$manifestDir=dirname($c::MANIFEST);
check(mkdir($manifestDir,0700,true),'isolated manifest fixture directory');
try {
 $manifest=['site_uuid'=>$c::uuid(),'site_host'=>$c::host(),'routes'=>[['path'=>'/','locale'=>'en','devices'=>['mobile'=>['status'=>'certified','expires'=>time()+300,'assets'=>[]]]]]];
 check(file_put_contents($c::MANIFEST,json_encode($manifest))!==false,'manifest fixture written');
 check(count($c::manifest())===1,'historical manifest remains visible');
 check($c::worker_state()==='not_configured','manifest without heartbeat cannot claim active worker');
} finally {
 unlink($c::MANIFEST);rmdir($manifestDir);rmdir(WP_CONTENT_DIR);
}

$GLOBALS['opts']['mad4b_adaptive_asset_worker_heartbeat_v1']=[
 'site_uuid'=>$c::uuid(),'site_host'=>$c::host(),'status'=>'active','last_run'=>time()];
check($c::worker_state()==='vps_local_chromium','correct fresh company worker heartbeat is accepted');
$GLOBALS['opts']['mad4b_adaptive_asset_worker_heartbeat_v1']['site_uuid']=$source_uuid;
check($c::worker_state()==='not_configured','cross-tenant heartbeat cannot activate worker');
$GLOBALS['opts']['mad4b_adaptive_asset_worker_heartbeat_v1']['site_uuid']=$c::uuid();
$GLOBALS['opts']['mad4b_adaptive_asset_worker_heartbeat_v1']['last_run']=time()-4000;
check($c::worker_state()==='not_configured','expired heartbeat cannot activate worker');
unset($GLOBALS['opts']['mad4b_adaptive_asset_worker_heartbeat_v1']);
check(count($c::queue())===0&&count($c::notification_feed())===0,'new company starts with its own clean queue and inbox');
$wayfa=$c::mark_dirty('initial_scan','/tours-and-activities/');
check(!empty($wayfa['queued'])&&count($c::queue())===1,'Wayfa can queue independently in production');
check(($c::notification_feed()[0]['site_uuid']??'')===$c::uuid(),'Wayfa notification belongs to Wayfa identity');
check(($GLOBALS['events'][count($GLOBALS['events'])-1][1]['environment']??'')==='production','production event environment is accurate');
$GLOBALS['site']='https://other.example';
check(!$c::scope(),'mismatched home/site origins fail closed');
$GLOBALS['site']='https://wayfatours.com';
$GLOBALS['env']='local';check(!$c::scope(),'unrecognized environment cannot enroll');
$GLOBALS['env']='production';
$GLOBALS['opts']['mad4b_scp_brand_context_profile_v1']['site_uuid']=$source_uuid;
check($c::scope(),'identity is resolved from registered site rather than a global constant');
$GLOBALS['opts']=$source_db;
$GLOBALS['env']='staging';
$GLOBALS['site']='https://tours.dev.mad4b.com';
$GLOBALS['siteurl']='https://tours.dev.mad4b.com';
check($c::scope(),'source scope remains operational after independent company test');
echo "mad4b.adaptive.asset.notification.contract.v2 PASS\n";

// Read-only Theme Builder inventory: canonical WPML origins and typed references.
define('ARRAY_A','ARRAY_A');
function absint($v){return abs((int)$v);}
function maybe_unserialize($v){if(!is_string($v))return $v;$decoded=@unserialize($v);return $decoded!==false||$v==='b:0;'?$decoded:$v;}
class AdaptivePriorityFixtureDB {
 public $posts='fixture_posts',$postmeta='fixture_postmeta',$prefix='fixture_';
 public $rows=[],$translations=[];
 function prepare($sql,...$args){return $sql;}
 function get_var($sql){return 'fixture_icl_translations';}
 function get_results($sql,$mode){return strpos($sql,'source_language_code')!==false?$this->translations:$this->rows;}
}
$wpdb=new AdaptivePriorityFixtureDB;
$widget=static fn($id,$kind,$settings)=>['id'=>$id,'elType'=>'widget','widgetType'=>$kind,'settings'=>$settings];
$nodes=[
 $widget('a','template',['template_id'=>'45']),
 $widget('b','jet-listing-grid',['lisitng_id'=>'45','custom_query'=>'yes','custom_query_id'=>17]),
 $widget('c','shortcode',['shortcode'=>'[elementor-template id="78"]']),
 $widget('d','jet-smart-filters-select',['filter_id'=>[45,46],'query_id'=>'17','content_provider'=>'jet-engine']),
 $widget('e','template',['template_id'=>123,'__dynamic__'=>['template_id'=>'dynamic']]),
 $widget('f','heading',['jedv_enabled'=>true,'jedv_conditions'=>[['query_id'=>18]]])
];
$rules=['include/singular/properties','exclude/singular/properties/99'];
$rows=[
 [101,'single-page','en',null,1,$rules,$nodes],
 [102,'single-page','es','en',1,['include/singular/transport'],[]],
 [103,'single-page','fr','en',1,[],[]],
 [104,'archive','ar','en',1,[],[]],
 [201,'single-page','en',null,2,['include/singular/properties',123],[]],
 [202,'single-page','es','en',2,[],[]],
 [301,'archive','en',null,3,['include/archive/destinations'],[]],
 [401,'header','en',null,4,['include/general'],[]],
 [402,'header','es',null,4,['include/general'],[]],
 [403,'header','fr','en',4,[],[]],
];
foreach($rows as [$id,$type,$lang,$source,$trid,$conditions,$tree]){
 $wpdb->rows[]=['ID'=>$id,'post_title'=>'Synthetic '.$id,'template_type'=>$type,'conditions_data'=>serialize($conditions),'elementor_data'=>json_encode($tree)];
 $wpdb->translations[]=['element_id'=>$id,'trid'=>$trid,'language_code'=>$lang,'source_language_code'=>$source];
}
require_once dirname(__DIR__).'/includes/class-mad4b-scp-theme-builder-priority-plan.php';
$r=MAD4B_SCP_Theme_Builder_Priority_Plan::compile();$d=array_column($r['templates'],null,'document_id');
$keys=array_map(fn($x)=>$x['kind'].':'.$x['id'],$d[101]['typed_dependencies']);sort($keys);
$expected=['elementor_template:45','elementor_template:78','jetengine_listing:45','jetengine_query:17','jetengine_query:18','jetsmartfilters_filter:45','jetsmartfilters_filter:46'];sort($expected);
check($keys===$expected,'priority typed dependency identities');
check($d[101]['dependency_inventory_partial']&&!in_array('elementor_template:123',$keys,true),'dynamic references remain unresolved');
check($d[101]['condition_evidence']['rules'][1]['effect']==='exclude','exclude condition retained');
check($d[102]['assignment_source_id']===102,'explicit translated condition remains authoritative evidence');
check($d[103]['assignment_source_id']===101&&$d[103]['inherited_condition_evidence']['rules'][0]['path']===['singular','properties'],'unique original rather than latest translation anchors inheritance');
check($d[104]['assignment']==='unassigned','different template types never inherit');
check($d[201]['condition_evidence']['unknown_count']===1&&$d[202]['assignment']==='unassigned','malformed source rules never inherited');
check($d[301]['condition_evidence']['rules'][0]['path']===['archive','destinations'],'archive route path retained');
check($d[403]['assignment']==='unassigned','ambiguous translation origins never inherited');
check(!$r['render_changes_enabled']&&!$r['preload_automatic_enabled']&&!$d[101]['route_eligibility_verified'],'priority inventory does not certify render or preload');
echo "ADAPTIVE_PRIORITY_INVENTORY_PASS 10\n";

$nodes=[
 $widget('inactive','jet-listing-grid',['lisitng_id'=>45,'custom_query'=>'false','custom_query_id'=>91]),
 $widget('active','jet-listing-grid',['lisitng_id'=>45,'custom_query'=>'yes','custom_query_id'=>92]),
 $widget('dynamic','jet-listing-grid',['lisitng_id'=>45,'custom_query'=>'yes','custom_query_id'=>93,'__dynamic__'=>['custom_query'=>'dynamic']]),
 $widget('unknown','heading',['custom_query'=>'yes','custom_query_id'=>94,'jedv_enabled'=>'false','jedv_conditions'=>[['query_id'=>95]]]),
 $widget('missing','jet-listing-grid',['lisitng_id'=>45,'custom_query'=>'yes']),
 $widget('dynamicid','jet-listing-grid',['lisitng_id'=>45,'custom_query'=>'yes','custom_query_id'=>96,'__dynamic__'=>['custom_query_id'=>'dynamic']])
];
$wpdb->rows[0]['elementor_data']=json_encode($nodes);
$r=MAD4B_SCP_Theme_Builder_Priority_Plan::compile();$d=array_column($r['templates'],null,'document_id');
$items=array_column($d[101]['top_to_bottom'],null,'id');
check($items['inactive']['query_dependency']===0&&in_array('jetengine_query_saved_inactive',$items['inactive']['provider_signals'],true),'inactive saved query not an active dependency');
check($items['active']['query_dependency']===92&&in_array(['kind'=>'jetengine_query','id'=>92,'setting'=>'custom_query_id'],$items['active']['typed_dependencies'],true),'enabled native query retained');
check($items['dynamic']['dependency_unresolved']&&$items['dynamic']['query_dependency']===0,'dynamic query switch unresolved');
check(!$items['unknown']['conditional']&&!$items['unknown']['typed_dependencies'],'unregistered control and inactive visibility not active references');
check($items['missing']['dependency_unresolved'],'enabled query with missing ID is unresolved');
check($items['dynamicid']['dependency_unresolved']&&$items['dynamicid']['query_dependency']===0,'dynamic query ID not coerced to literal');
$wpdb->rows[0]['conditions_data']=serialize(['invalid/native/path']);
$r=MAD4B_SCP_Theme_Builder_Priority_Plan::compile();$d=array_column($r['templates'],null,'document_id');
check($d[103]['assignment']==='unassigned','invalid string condition cannot be inherited');
$wpdb->rows[0]['conditions_data']=serialize($rules);
$wpdb->rows[2]['conditions_data']=serialize([123]);
$r=MAD4B_SCP_Theme_Builder_Priority_Plan::compile();$d=array_column($r['templates'],null,'document_id');
check($d[103]['assignment']==='unassigned'&&$d[103]['condition_evidence']['unknown_count']===1,'malformed explicit rules not replaced by inheritance');
echo "ADAPTIVE_QUERY_ACTIVATION_PASS 8\n";
