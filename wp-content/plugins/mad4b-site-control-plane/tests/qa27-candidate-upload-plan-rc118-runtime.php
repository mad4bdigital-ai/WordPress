<?php
error_reporting(E_ALL);
$root=sys_get_temp_dir().'/qa27-plan-'.bin2hex(random_bytes(4));mkdir($root);
define('ABSPATH',$root.'/');
define('WP_ENVIRONMENT_TYPE','staging');
define('MAD4B_SCP_STAGING_CANDIDATE_UPDATES_ENABLED',true);
define('MAD4B_SCP_DIR',realpath(dirname(__DIR__)).'/');
define('MAD4B_SCP_FILE',MAD4B_SCP_DIR.'mad4b-site-control-plane.php');
class WP_Error {
 private $code; public function __construct($code,$msg=''){ $this->code=$code; }
 public function get_error_code(){return $this->code;}
}
function is_wp_error($x){return $x instanceof WP_Error;}
function absint($x){return abs((int)$x);}
function sanitize_key($x){return strtolower(preg_replace('/[^a-z0-9_-]/','',(string)$x));}
function sanitize_text_field($x){return trim((string)$x);}
function wp_json_encode($x,$flags=0){return json_encode($x,$flags);}
function plugin_basename($x){return basename(dirname($x)).'/'.basename($x);}
function current_user_can($cap){return in_array($cap,['update_plugins','manage_options'],true);}
function wp_get_environment_type(){return 'staging';}
function get_current_user_id(){return 1;}
class MAD4B_SCP_Site_Profile {
 public static $authority_ready=true;
 public static $managed_runtime=true;
 public static $write_enabled=true;
 public static function configured(){return true;}
 public static function origin_enrolled(){return true;}
 public static function site_urls_match_enrollment(){return true;}
 public static function managed_runtime_enabled(){return self::$managed_runtime;}
 public static function write_enabled(){return self::$write_enabled;}
 public static function environment_allowed($env,$op){return in_array('staging',$env,true) && $op==='write';}
 public static function wordpress_environment_explicit(){return true;}
 public static function user_is_enrolled($id){return $id===1;}
 public static function status(){return ['site_uuid'=>'d745d81f-6fc4-5c6a-99dd-d953c92137bf','deployment_binding_configured'=>true,'same_origin_clone_protection'=>true,'authority_ready'=>self::$authority_ready];}
}
// PHP 7.4 fixture compatibility, never alter production plugin behavior.
if (!function_exists('str_starts_with')) {
 function str_starts_with($value,$prefix) {
    return substr((string)$value,0,strlen((string)$prefix))===(string)$prefix;
 }
}
function wp_safe_remote_get($url,$args){
 if(!str_starts_with($url,'https://api.github.com/repos/mad4bdigital-ai/WordPress/git/commits/'))return new WP_Error('foreign_source');
 $ref=substr($url,strrpos($url,'/')+1);
 if($ref===str_repeat('f',40))return new WP_Error('disconnected');
 return ['code'=>200,'body'=>json_encode(['sha'=>$ref])];
}
function wp_remote_retrieve_response_code($response){return $response['code'];}
function wp_remote_retrieve_body($response){return $response['body'];}
require_once MAD4B_SCP_DIR.'includes/class-mad4b-scp-self-update.php';
$sha='a'.str_repeat('1',39);
// Read the exact active plugin version instead of a stale rc.120 fixture.
// This tests immutable source matching, not approval to downgrade.
$main_php = file_get_contents(MAD4B_SCP_FILE);
if(!is_string($main_php) || !preg_match('/^[ \t\/*#@]*Version:\s*(.+)$/mi',$main_php,$version_match))throw new Exception('runtime_plugin_version_unavailable');
$fixture_version = trim($version_match[1]);
$input=[
 'version'=>$fixture_version,'source_commit_sha'=>$sha,
 'archive_sha256'=>str_repeat('b',64),'build_fingerprint'=>str_repeat('c',64),
 'package_manifest_digest'=>str_repeat('d',64),'size_bytes'=>4096,
 'reason'=>'test host allowlisted repository staging plan','channel'=>'staging_candidate_upload',
 'candidate_source'=>['repository'=>'mad4bdigital-ai/WordPress','type'=>'commit','reference'=>$sha]
];
$check=function($name,$input,$expected) {
 $p=MAD4B_SCP_Self_Update::upload_plan($input);
 if(is_wp_error($p))throw new Exception($name.':wp_error:'.$p->get_error_code());
 if($p['eligible']!==$expected)throw new Exception($name.':eligible='.json_encode($p['eligible']).' blockers='.json_encode($p['blockers']));
 if($expected && (empty($p['candidate_source']['remote_verified'])||$p['release_channel_bound']||$p['production_allowed']))throw new Exception($name.':unsafe_flags');
 return $p;
};
try{
 // Both managed runtime and explicit Write readiness are required, never
 // inferred from a staging environment label or successful GitHub lookup.
 foreach (array('authority_ready','managed_runtime','write_enabled') as $flag) {
  MAD4B_SCP_Site_Profile::$$flag=false;
  $denied=$check('missing_'. $flag . '_denied',$input,false);
  if(!in_array('enrolled_managed_write_profile_required',$denied['blockers'],true))
   throw new Exception('missing_managed_profile_denial_'.$flag);
  MAD4B_SCP_Site_Profile::$$flag=true;
 }
 // GitHub source identity does not substitute for the installed admission provider.
 $p=$check('remote_verified_without_preflight_denied',$input,false);
 if(!in_array('signed_source_reconciliation_preflight_required',$p['blockers'],true))
  throw new Exception('missing_source_preflight_blocker');
 // Test double for the admission boundary only, never a real signed proof.
 // The provider is absent above; here model an exact-source eligible response.
 class MAD4B_Release_Source_Admission {
  public static $admitted_source='';
  public static function check($source){
   return ['preflight_ready'=>self::$admitted_source!==''&&hash_equals(self::$admitted_source,$source)];
  }
 }
 MAD4B_Release_Source_Admission::$admitted_source=str_repeat('9',40);
 $p=$check('preflight_for_other_commit_denied',$input,false);
 if(!in_array('signed_source_reconciliation_preflight_required',$p['blockers'],true))
  throw new Exception('other_commit_admission_accepted');
 MAD4B_Release_Source_Admission::$admitted_source=$sha;
 $plan=$check('remote_verified_staging_exact_match',$input,true);
 $unauthorized=MAD4B_SCP_Self_Update::upload_apply(array_merge($input,[
  'expected_plan_sha256'=>$plan['plan_sha256'],
  'candidate_confirmation'=>'INSTALL EXACT STAGING CANDIDATE',
  'package_base64'=>'AAECAwQFBgcICQoLDA0ODw=='
 ]));
 if(!is_wp_error($unauthorized)||$unauthorized->get_error_code()!=='mad4b_self_update_staging_owner_step_up_required')
  throw new Exception('direct_apply_skipped_oauth_step_up');
 $bad=$input;$bad['source_commit_sha']='f'.str_repeat('1',39);
 $p=$check('source_mismatch',$bad,false);
 if(!in_array('staging_candidate_source_sha_mismatch',$p['blockers'],true))throw new Exception('missing_source_mismatch');
 $bad=$input;$bad['candidate_source']['repository']='mad4b-local/staging';
 $p=$check('legacy_signed_local_namespace_denied_even_with_optin',$bad,false);
 if(!in_array('mad4b_staging_source_repository_denied',$p['blockers'],true))throw new Exception('legacy_namespace_inadvertently_reenabled');
 $bad=$input;$bad['candidate_source']['repository']='untrusted/repository';
 $p=$check('untrusted_repository_denied',$bad,false);
 if(!in_array('mad4b_staging_source_repository_denied',$p['blockers'],true))throw new Exception('missing_repository_denied');
 $bad=$input;$bad['candidate_source']['reference']=str_repeat('f',40);
 $p=$check('remote_lookup_fails_closed',$bad,false);
 if(!in_array('mad4b_staging_source_lookup_failed',$p['blockers'],true))throw new Exception('missing_remote_lookup_blocker');
 echo "QA27_RC118_GITHUB_SOURCE_UPLOAD_PLAN_PASS\n";
}finally{@rmdir($root);}
