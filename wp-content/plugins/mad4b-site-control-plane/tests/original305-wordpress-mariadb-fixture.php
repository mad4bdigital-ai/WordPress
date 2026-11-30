<?php
/** Standalone fixture: mount ONLY copied WordPress core, no wp-config or live wp-content. */
if (PHP_SAPI !== 'cli' || __DIR__ !== '/fixture-wp' || file_exists(__DIR__.'/wp-config.php')
    || !file_exists('/fixture-socket/db.sock') || defined('ABSPATH'))
    throw new RuntimeException('ISOLATED_FIXTURE_REQUIRED');
define('ABSPATH',__DIR__.'/');
define('DB_NAME','resource_fixture');
define('DB_USER','root');
define('DB_PASSWORD','');
define('DB_HOST','localhost:/fixture-socket/db.sock');
define('DB_CHARSET','utf8mb4');
define('DB_COLLATE','');
define('WP_INSTALLING',true);
define('WP_DEBUG',false);
define('DISABLE_WP_CRON',true);
define('WP_HOME','http://fixture.invalid');
define('WP_SITEURL','http://fixture.invalid');
$table_prefix='fixture_';
$_SERVER['HTTP_HOST']='fixture.invalid';
$_SERVER['REQUEST_URI']='/';
$_SERVER['REQUEST_METHOD']='GET';
$_SERVER['SERVER_PROTOCOL']='HTTP/1.1';
require ABSPATH.'wp-settings.php';
require_once ABSPATH.'wp-admin/includes/upgrade.php';
global $wpdb;
function check($ok,$name){if(!$ok)throw new RuntimeException($name);echo 'PASS '.$name.PHP_EOL;}
function explain($x){if(is_wp_error($x))throw new RuntimeException($x->get_error_code().':'.$x->get_error_message());}
check($wpdb->get_var('SELECT DATABASE()')==='resource_fixture','isolated database identity');
$count=$wpdb->get_var('SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE()');
if (!in_array($count,[0,'0'],true) || $wpdb->last_error)
    throw new RuntimeException('EMPTY_FIXTURE_DATABASE_REQUIRED');
make_db_current_silent('all');
update_option('siteurl','http://fixture.invalid');
update_option('home','http://fixture.invalid');
$base='/package/includes/';
foreach(['database-topology','database-transaction-guard','resource-constraint-set','schema'] as $n)require_once $base.'class-mad4b-scp-'.$n.'.php';
check((int)get_option(MAD4B_SCP_Schema::OPTION,0)===0,'fresh schema preimage');
$x=MAD4B_SCP_Schema::install_or_upgrade();explain($x);
check($x===true,'native WordPress dbDelta install');
MAD4B_SCP_Schema::reset_request_cache();
$status=MAD4B_SCP_Schema::status(true);
check($status['ready']&&$status['physical_integrity']['ready']&&$status['migration']['receipt_valid']&&count($status['tables'])===30,'30 tables physical receipt');
// Real WordPress Abilities, REST, schema, canonical payload and ticket engine.
// Upstream trust/identity and build facts are synthetic, never live authority.
define('MAD4B_SCP_DIR','/package/');
class MAD4B_SCP_Site_Profile {
 static function configured(){return true;} static function origin_enrolled(){return true;}
 static function write_enabled(){return true;} static function site_uuid(){return '11111111-1111-4111-8111-111111111111';}
 static function revision(){return 1;} static function profile_digest(){return str_repeat('a',64);}
 static function current_environment(){return 'staging';} static function current_origin(){return 'http://fixture.invalid';}
 static function current_host(){return 'fixture.invalid';} static function user_is_enrolled($id){return $id===get_current_user_id()&&$id>0;}
 static function agent_slug(){return 'fixture';}
}
class MAD4B_SCP_Policy {
 static function can_plan_mutations(){return current_user_can('manage_options');}
 static function can_approve_mutations(){return current_user_can('manage_options');}
}
class MAD4B_SCP_Agent_Registry {
 static function get_agent_by_public_id($id){return $id==='fixture-agent'?array('status'=>'enabled','id'=>1,'public_id'=>$id):null;}
 static function get_agent_by_id($id){return self::get_agent_by_public_id('fixture-agent');}
}
class MAD4B_SCP_Live_Acceptance_Observer {
 static $sha='aaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaa';
 static function build_provenance_status(){return ['manifest_present'=>true,'manifest_valid'=>true,'runtime_manifest_match'=>true,'stale'=>false,'source_commit_sha'=>self::$sha,'build_fingerprint'=>str_repeat('b',64)];}
}
class MAD4B_SCP_Audit {static $events=[];static function record($a,$s,$state){self::$events[]=$s;return true;}}
foreach(['identifiers','canonicalization','impact-policy','ability-contract-inspector','capability-descriptor-registry','provider-contracts','dependency-impact-graph','approval-impact-binding','admin-route-registry','approval-tickets','approval-decision-admin','ai-approval','original305-incident-review'] as $n)
 require_once $base.'class-mad4b-scp-'.$n.'.php';
populate_roles();
$id=wp_insert_user(['user_login'=>'fixture-admin','user_pass'=>'isolated-test-password-only','user_email'=>'fixture@fixture.invalid','role'=>'administrator']);explain($id);
wp_set_current_user($id);
check(current_user_can('manage_options'),'actual fixture administrator');
add_action('wp_abilities_api_categories_init',function(){
 wp_register_ability_category('mad4b-read',['label'=>'Read fixture','description'=>'Read']);
 wp_register_ability_category('mad4b-write',['label'=>'Review fixture','description'=>'Review']);
});
$c=MAD4B_SCP_Original305_Incident_Review::class;$c::boot();
function req($path,$method='GET',$body=null){
 $r=new WP_REST_Request($method,'/mad4b-central/v1/original305-incident-review'.$path);
 if($body!==null){$r->set_header('Content-Type','application/json');$r->set_body(wp_json_encode($body));}
 return rest_do_request($r);
}
check(wp_get_ability($c::ABILITY) instanceof WP_Ability,'actual read ability');
check(wp_get_ability($c::REVIEW_ABILITY) instanceof WP_Ability,'actual native internal review ability');
check($c::read_ability_names()===[$c::ABILITY],'only source-owned read discovery');
$desc=MAD4B_SCP_Capability_Descriptor_Registry::describe($c::REVIEW_ABILITY);explain($desc);
check($desc['execution_lane']==='none','internal review descriptor cannot execute');
$plan=['action'=>$c::ACTION,'approval_ability'=>$c::REVIEW_ABILITY,'contract'=>$c::CONTRACT,'host_release_authorized'=>false,'legacy_hold_sha256'=>str_repeat('a',64),'operation_id'=>$c::OPERATION,'registry_sha256'=>str_repeat('b',64),'service_unit_sha256'=>str_repeat('c',64),'state'=>'REQUIRES_FIRSTPARTY_SIGNED_MASTER_REVIEW','supervisor_sha256'=>str_repeat('d',64)];
ksort($plan,SORT_STRING);$plan['request_sha256']=hash('sha256',wp_json_encode($plan,JSON_UNESCAPED_SLASHES|JSON_UNESCAPED_UNICODE));
$input=['incident_request'=>$plan,'agent_public_id'=>'fixture-agent'];
$tbl=MAD4B_SCP_Schema::tables()['approvals'];
check(req('/tickets','POST',$input)->get_status()===403,'missing browser credential denied');
check((int)$wpdb->get_var("SELECT COUNT(*) FROM $tbl")===0,'no ticket without browser');
if(!defined('LOGGED_IN_COOKIE'))define('LOGGED_IN_COOKIE','fixture_logged_in');
$_COOKIE[LOGGED_IN_COOKIE]=wp_generate_auth_cookie($id,time()+600,'logged_in');
$_SERVER['HTTP_X_WP_NONCE']=wp_create_nonce('wp_rest');
check($c::can_create()===true,'actual browser cookie/nonce verified');
$obs=['contract'=>'mad4b.original305-diagnostic-snapshot.v1','observation_epoch'=>time()-5,'expires_epoch'=>time()+100,'legacy_hold_present'=>true,'timer_enabled'=>true,'original_v8_registry_exact'=>false,'signed_readiness_admitted'=>false,'wordpress_readback_available'=>true,'wordpress_readback_state'=>'SIGNED_LEASE_ABSENT','hold_evidence_consistency_verified'=>true,'state'=>'ORIGINAL_REGISTRY_CHANGED_HOLD'];
update_option('mad4b_original305_runtime_observation_v1',$obs,false);
check(req('/tickets','POST',$input)->get_status()===409,'registry mismatch refused');
$obs['original_v8_registry_exact']=true;$obs['state']='LEGACY_AMBIGUOUS_WRITE_HOLD_NEEDS_GOVERNED_RECONCILIATION';
update_option('mad4b_original305_runtime_observation_v1',$obs,false);
$r=req('/preflight','POST',['incident_request'=>$plan]);check($r->get_status()===200 && $r->get_data()['review_prerequisites_observed'] && !$r->get_data()['authorizing'],'real REST preview non-authorizing');
$r=req('/tickets','POST',$input);if($r->get_status()!==200)throw new RuntimeException('create: '.wp_json_encode($r->get_data()));
$t=$r->get_data()['ticket'];check($t['status']==='pending','native pending ticket inserted');
$actual=MAD4B_SCP_Approval_Tickets::get($t['ticket_id']);
check($actual['candidate_sha']===MAD4B_SCP_Live_Acceptance_Observer::$sha && !empty($actual['site_profile_digest']),'native candidate and profile bound in DB');
$payload=['incident_request'=>$plan,'expected_payload_sha256'=>$t['payload_sha256'],'decision'=>'approve'];
$bad=$payload;$bad['expected_payload_sha256']=str_repeat('f',64);
check(req('/tickets/'.$t['ticket_id'].'/decision','POST',$bad)->get_status()===409,'wrong digest refused');
MAD4B_SCP_Live_Acceptance_Observer::$sha=str_repeat('f',40);
$r=req('/tickets/'.$t['ticket_id'].'/decision','POST',$payload);check($r->get_status()>=400 && MAD4B_SCP_Approval_Tickets::get($t['ticket_id'])['status']==='pending','native changed build refused');
MAD4B_SCP_Live_Acceptance_Observer::$sha=str_repeat('a',40);
$r=req('/tickets/'.$t['ticket_id'].'/decision','POST',$payload);if($r->get_status()!==200)throw new RuntimeException('decision: '.wp_json_encode($r->get_data()));
check($r->get_data()['ticket']['status']==='approved'&&!$r->get_data()['signed_master_envelope_issued']&&!$r->get_data()['host_release_authorized'],'native decision persisted without Master authority');
check(req('/tickets/'.$t['ticket_id'].'/decision','POST',$payload)->get_status()===409,'native replay refused');
check(count(MAD4B_SCP_Audit::$events)===1,'one administrative decision audit');
echo 'FIXTURE_ONLY_NO_LIVE_DATA'.PHP_EOL;

// Typed metadata storage acceptance, synthetic values only. This fixture
// compares the native API with physical bytes; it is not a runtime executor.
register_post_type('fixture_transport',['public'=>false]);
$typedPost=wp_insert_post(['post_type'=>'fixture_transport','post_status'=>'draft','post_title'=>'Typed fixture'],true);
explain($typedPost);
$typedKey='_fixture_vehicle_reference';
$typedBefore=['hiace'=>1400,'luxury_7_seats'=>1600,'limousine'=>1300,'coaster'=>2600,'bus'=>4650];
$typedAfter=$typedBefore;
[$typedAfter['hiace'],$typedAfter['luxury_7_seats']]=[$typedAfter['luxury_7_seats'],$typedAfter['hiace']];
$typedMeta=add_post_meta($typedPost,$typedKey,$typedBefore,true);
check(is_int($typedMeta)&&$typedMeta>0,'typed fixture native metadata created');
$typedRead=static fn()=>$wpdb->get_var($wpdb->prepare("SELECT meta_value FROM {$wpdb->postmeta} WHERE meta_id=%d",$typedMeta));
check($typedRead()===serialize($typedBefore)&&get_post_meta($typedPost,$typedKey,true)===$typedBefore,'native serialized bytes and typed preimage agree');
$typedHooks=[];
foreach(['update_post_meta','updated_post_meta','update_postmeta','updated_postmeta'] as $hook){
 add_action($hook,static function($mid,$pid,$key,$value)use(&$typedHooks,$typedPost,$typedKey,$hook){
  if($pid===$typedPost&&$key===$typedKey)$typedHooks[]=[$hook,$value];
 },10,4);
}
check(update_post_meta($typedPost,$typedKey,$typedAfter,$typedBefore)!==false,'native typed update with previous value');
check($typedRead()===serialize($typedAfter)&&get_post_meta($typedPost,$typedKey,true)===$typedAfter,'native API invalidates metadata cache');
check(count($typedHooks)===4&&$typedHooks[0]===['update_post_meta',$typedAfter]&&$typedHooks[1]===['update_postmeta',serialize($typedAfter)]&&$typedHooks[2]===['updated_post_meta',$typedAfter]&&$typedHooks[3]===['updated_postmeta',serialize($typedAfter)],'native hook order and typed versus serialized values');
$typedHooks=[];
check(update_post_meta($typedPost,$typedKey,$typedBefore,['wrong'=>1])===false,'native stale previous value rejected');
check(count($typedHooks)===2&&$typedRead()===serialize($typedAfter),'native pre-hooks occur even when SQL comparison fails');
$typedHooks=[];
check(update_post_meta($typedPost,$typedKey,$typedBefore,$typedAfter)!==false,'native fixture reset');
check(get_post_meta($typedPost,$typedKey,true)===$typedBefore,'cache warmed with preimage');
$typedHooks=[];
check($wpdb->query('START TRANSACTION')!==false,'fixture transaction started');
$typedChanged=$wpdb->query($wpdb->prepare("UPDATE {$wpdb->postmeta} SET meta_value=%s WHERE meta_id=%d AND post_id=%d AND BINARY meta_key=BINARY %s AND BINARY meta_value=BINARY %s",serialize($typedAfter),$typedMeta,$typedPost,$typedKey,serialize($typedBefore)));
check($typedChanged===1&&$typedRead()===serialize($typedAfter),'physical compare and update exact');
check(get_post_meta($typedPost,$typedKey,true)===$typedBefore&&!$typedHooks,'raw SQL neither invalidates cache nor runs hooks');
check($wpdb->query('ROLLBACK')!==false&&$typedRead()===serialize($typedBefore),'transaction rollback restores exact bytes');
check(get_post_meta($typedPost,$typedKey,true)===$typedBefore,'rollback leaves warmed cache consistent');
check($wpdb->query('START TRANSACTION')!==false,'fixture second transaction started');
check($wpdb->query($wpdb->prepare("UPDATE {$wpdb->postmeta} SET meta_value=%s WHERE meta_id=%d AND post_id=%d AND BINARY meta_key=BINARY %s AND BINARY meta_value=BINARY %s",serialize($typedAfter),$typedMeta,$typedPost,$typedKey,serialize($typedBefore)))===1,'fixture exact apply');
check($wpdb->query('COMMIT')!==false&&$typedRead()===serialize($typedAfter),'fixture commit postimage');
check(get_post_meta($typedPost,$typedKey,true)===$typedBefore,'raw committed update still has stale cache');
wp_cache_delete($typedPost,'post_meta');
check(get_post_meta($typedPost,$typedKey,true)===$typedAfter&&!$typedHooks,'postcommit invalidation reloads typed value without claiming hook delivery');
check(update_post_meta($typedPost,$typedKey,$typedBefore,$typedAfter)!==false&&$typedRead()===serialize($typedBefore),'fixture native inverse restores original bytes');
echo 'TYPED_WORDPRESS_FIXTURE_ONLY_NO_PROVIDER_CERTIFICATION'.PHP_EOL;
