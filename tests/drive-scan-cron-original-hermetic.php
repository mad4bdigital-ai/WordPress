<?php
/** Original first-party Drive Scan Cron admission only; no Google requests or live options. */
define('ABSPATH',__DIR__.'/');
define('WP_CLI',true);
class WP_Error {private $code;function __construct($code,$msg='',$data=[]){$this->code=$code;}function get_error_code(){return $this->code;}}
function is_wp_error($v){return $v instanceof WP_Error;}
function sanitize_key($v){return preg_replace('/[^a-z0-9_-]/','',strtolower((string)$v));}
function wp_json_encode($v,$flags=0){return json_encode($v,$flags);}
function get_user_by($field,$id){return (object)['ID'=>$id];}
function wp_set_current_user($id){$GLOBALS['selected_user']=$id;}
function current_user_can($cap){return $GLOBALS['can_manage'];}
function get_option($name,$default=[]){
 if($name==='mad4b_drive_scan_cron_policy_v1'){$GLOBALS['policy_reads']++;return $GLOBALS['options'][$name]??[];}
 return $GLOBALS['options'][$name]??$default;
}
function update_option($name,$value,$autoload=false){
 $GLOBALS['reports'][]=$value;return true;
}
function drive_assert($ok,$why){
 if(!$ok){fwrite(STDERR,'FAIL '.$why.PHP_EOL);exit(1);}
 $GLOBALS['checks']=($GLOBALS['checks']??0)+1;
}
class MAD4B_SCP_Brand_Context_Builder {
 static $calls=0;
 static function source_scan_plan($input){self::$calls++;return new WP_Error('scan_must_not_execute');}
}
class MAD4B_SCP_Site_Profile {
 static $overrides=[];
 static function status(){return array_replace([
  'site_uuid'=>'11111111-1111-4111-8111-111111111111',
  'configured'=>true,'authority_ready'=>true,
  'origin_match'=>true,'environment_match'=>true,
  'deployment_binding_match'=>true,'configured_environment'=>'staging',
  'environment'=>'staging'
 ],self::$overrides);}
}
class MAD4B_SCP_Context_Authority {
 static $source=[];static $assets=[];static $revision=6;
 static function registry_revision(){return self::$revision;}
 static function source($id){return self::$source?:[
  'site_uuid'=>'11111111-1111-4111-8111-111111111111',
  'provider'=>'google_drive','mode'=>'governed'];}
 static function ai_review_policy_status(){return ['mode'=>'human_only','ready'=>false];}
 static function assets(){return self::$assets;}
}
putenv('MAD4B_SCAN_SITE_UUID=11111111-1111-4111-8111-111111111111');
putenv('MAD4B_SCAN_SOURCE_ID='.str_repeat('a',64));
putenv('MAD4B_SCAN_ACTOR_ID=17');
$GLOBALS['can_manage']=true;
$GLOBALS['policy_reads']=0;
$GLOBALS['reports']=[];
ob_start();
require dirname(__DIR__).'/wp-content/plugins/mad4b-site-control-plane/includes/class-mad4b-scp-drive-scan-cron.php';
ob_end_clean();
$c='MAD4B_SCP_Drive_Scan_Cron_V1';
drive_assert(end($GLOBALS['reports'])['state']==='disabled'
 &&$GLOBALS['policy_reads']===1
 &&MAD4B_SCP_Brand_Context_Builder::$calls===0,
 'Verified site with absent scheduler policy remains disabled and cannot scan');
foreach([new WP_Error('cap_unknown'),1,'true',null,false] as $bad){
 $GLOBALS['can_manage']=$bad;
 $GLOBALS['policy_reads']=0;
 ob_start();$c::run();ob_end_clean();
 drive_assert(end($GLOBALS['reports'])['error_code']==='scheduler_operator_denied'
  &&$GLOBALS['policy_reads']===0,
  'Unknown WordPress operator proof cannot read scheduled inventory policy');
}
$GLOBALS['can_manage']=true;
foreach(['configured','authority_ready','origin_match','environment_match','deployment_binding_match'] as $flag){
 foreach([new WP_Error('site_unknown'),1,'true',null,false] as $bad){
  MAD4B_SCP_Site_Profile::$overrides=[$flag=>$bad];
  $GLOBALS['policy_reads']=0;
  ob_start();$c::run();ob_end_clean();
  drive_assert(end($GLOBALS['reports'])['error_code']==='scheduler_site_or_source_drift'
   &&$GLOBALS['policy_reads']===0,
   'Unverified original site enrollment cannot proceed to policy/Google Scan');
 }
}
MAD4B_SCP_Site_Profile::$overrides=[];
$site='11111111-1111-4111-8111-111111111111';$source=str_repeat('a',64);
$progressKey='mad4b_scan_ui_progress_'.hash('sha256',$source);
$statusKey='mad4b_drive_scan_cron_status_v1';
$progress=['contract'=>'mad4b.scan-ui-progress.v1','site_uuid'=>$site,'source_id'=>$source,
 'at'=>gmdate('c',time()-300),'checkpoint_revision'=>8,'verified_files'=>25,'deferred_files'=>2,
 'inventory_complete'=>true,'expires_at'=>time()+600,'readonly_evidence'=>true,'registry_mutation_performed'=>false];
$GLOBALS['options']=['mad4b_drive_scan_cron_policy_v1'=>['enabled'=>true,'site_uuid'=>$site,'source_id'=>$source],
 $progressKey=>$progress,$statusKey=>['site_uuid'=>$site,'source_id'=>$source,'last_success_at'=>'2026-01-01T00:00:00+00:00',
 'next_retry_at'=>time()+999,'consecutive_errors'=>3,'steps_advanced'=>7]];
ob_start();$c::run();ob_end_clean();$result=end($GLOBALS['reports']);
drive_assert($result['state']==='ready_for_review'&&$result['last_success_at']==='2026-01-01T00:00:00+00:00',
 'unchanged complete checkpoint must not refresh last successful scan timestamp');
drive_assert($result['steps_advanced']===0&&$result['next_retry_at']===0&&$result['consecutive_errors']===0,
 'completed checkpoint clears obsolete retry and progress counters');
drive_assert($result['inventory_freshness_verified']===false&&$result['checkpoint_observed_at']===$progress['at'],
 'UI progress is historical observation, not provider freshness proof');
$GLOBALS['options'][$progressKey]['expires_at']=time()-1;
ob_start();$c::run();ob_end_clean();$result=end($GLOBALS['reports']);
drive_assert($result['state']==='needs_attention'&&$result['error_code']==='checkpoint_expired'
 &&$result['inventory_complete']===false,'expired completed checkpoint cannot advertise current readiness');
$GLOBALS['options'][$progressKey]=$progress;$GLOBALS['options'][$progressKey]['site_uuid']='22222222-2222-4222-8222-222222222222';
ob_start();$c::run();ob_end_clean();$result=end($GLOBALS['reports']);
drive_assert($result['error_code']==='checkpoint_progress_scope_mismatch'&&$result['inventory_complete']===false,
 'foreign progress is neither ready nor silently restarted');
$GLOBALS['options'][$progressKey]=$progress;$GLOBALS['options'][$statusKey]['site_uuid']='22222222-2222-4222-8222-222222222222';
ob_start();$c::run();ob_end_clean();$result=end($GLOBALS['reports']);
drive_assert(!isset($result['last_success_at'])&&$result['state']==='ready_for_review',
 'foreign site history is not inherited even for same source ID');
drive_assert(MAD4B_SCP_Brand_Context_Builder::$calls===0,'checkpoint-only observations never trigger provider scans');
define('ARRAY_A','ARRAY_A');
class MAD4B_SCP_Schema {static function tables(){return ['audit_events'=>'wp_audit'];}}
class MAD4B_SCP_Audit {const CHAIN='mad4b';}
class PartialScanDB {
 public $row=[];public $last_error='';
 function esc_like($v){return addcslashes($v,'_%');}
 function prepare($q,...$args){return $q;}
 function get_row($q,$mode){return $this->row;}
}
$wpdb=new PartialScanDB;
$generation=str_repeat('b',64);$when=gmdate('c',time()-200);
MAD4B_SCP_Context_Authority::$source=['source_id'=>$source,'site_uuid'=>$site,'brand_id'=>'brand-a',
 'provider'=>'google_drive','mode'=>'governed','status'=>'partial_scan','last_scan_complete'=>false,
 'last_scan_generation'=>$generation,'last_synced_at'=>$when,'asset_count'=>1];
MAD4B_SCP_Context_Authority::$assets=[['source_id'=>$source,'site_uuid'=>$site,'brand_id'=>'brand-a',
 'content_complete'=>true,'content_hash'=>str_repeat('c',64)]];
$summary=['source_id'=>$source,'provider'=>'google_drive','mode'=>'governed','scan_generation'=>$generation,
 'scan_complete'=>false,'observed_asset_count'=>1,'represented_asset_count'=>1,'truncation_reasons'=>['file_normalization_deferred']];
$wpdb->row=['id'=>19,'status'=>'partial','occurred_at'=>$when,'entry_hash'=>str_repeat('d',64),'summary_json'=>json_encode($summary)];
$GLOBALS['options'][$statusKey]=['site_uuid'=>$site,'source_id'=>$source];
$GLOBALS['options'][$progressKey]=$progress;$GLOBALS['options'][$progressKey]['expires_at']=time()-1;
ob_start();$c::run();ob_end_clean();$result=end($GLOBALS['reports']);
drive_assert(($result['partial_index_observation']['state']??null)==='HISTORICAL_PARTIAL_INDEX_MATCH',
 'expired progress can report existing partial indexing evidence without reopening provider');
drive_assert($result['inventory_complete']===false&&$result['inventory_freshness_verified']===false
 &&$result['publication_authorized']===false&&$result['state']==='needs_attention',
 'partial index observation never certifies current inventory or changes expiry policy');
MAD4B_SCP_Context_Authority::$assets[0]['mime_type']='image/svg+xml';
MAD4B_SCP_Context_Authority::$assets[0]['normalization_reason']='markup_local';
drive_assert(MAD4B_SCP_Drive_Scan_Continuation::partial_index_observation($source,$site)===null,
 'registry MIME field cannot admit historical visual markup as text');
unset(MAD4B_SCP_Context_Authority::$assets[0]['mime_type'],MAD4B_SCP_Context_Authority::$assets[0]['normalization_reason']);
MAD4B_SCP_Context_Authority::$revision=7;
ob_start();$c::run();ob_end_clean();$result=end($GLOBALS['reports']);
drive_assert($result['partial_index_observation']['observed_registry_revision']===7,'unrelated registry revision does not erase historical partial observation');
$wpdb->row['status']='ok';
ob_start();$c::run();ob_end_clean();$result=end($GLOBALS['reports']);
drive_assert($result['partial_index_observation']===null,'latest contradictory receipt never falls back to older partial history');
$wpdb->row['status']='partial';MAD4B_SCP_Context_Authority::$assets[0]['content_complete']='true';
ob_start();$c::run();ob_end_clean();$result=end($GLOBALS['reports']);
drive_assert($result['partial_index_observation']===null,'unknown content completeness cannot support observation');
drive_assert(MAD4B_SCP_Brand_Context_Builder::$calls===0,'historical receipt lookup never scans provider');
// New progress binds its historical source definition; registry revision alone
// is not remote content drift. No scheduler authority is inferred.
$GLOBALS['options'][$progressKey]=$progress;
$GLOBALS['options'][$progressKey]['source_definition_sha256']=hash('sha256',wp_json_encode(MAD4B_SCP_Context_Authority::$source));
$GLOBALS['options'][$progressKey]['observed_registry_revision']=6;
ob_start();$c::run();ob_end_clean();$result=end($GLOBALS['reports']);
drive_assert(($result['source_definition_state']??null)==='MATCH'&&$result['registry_revision_changed']===true,
 'registry revision drift is distinct from source definition drift');
drive_assert($result['inventory_freshness_verified']===false,'source definition match is not provider freshness');
$GLOBALS['options'][$statusKey]=$result;
$count=count($GLOBALS['reports']);
ob_start();$c::run();$output=ob_get_clean();
drive_assert(count($GLOBALS['reports'])===$count&&strpos($output,'"status_write_skipped":true')!==false,
 'unchanged cron observation skips persistent status write');
MAD4B_SCP_Context_Authority::$source['external_root_id']='changed-root';
ob_start();$c::run();ob_end_clean();$result=end($GLOBALS['reports']);
drive_assert($result['state']==='needs_attention'&&$result['error_code']==='checkpoint_source_definition_changed'
 &&$result['inventory_complete']===false,'changed source definition requires independent review');
drive_assert(MAD4B_SCP_Brand_Context_Builder::$calls===0,'definition drift does not silently restart scan');
echo 'PASS: DRIVE_SCAN_CRON_ORIGINAL '.($GLOBALS['checks']??0).
 ' source site/actor read-only cron and Google scan denial cases'.PHP_EOL;
