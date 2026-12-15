<?php
define('ABSPATH',__DIR__.'/');
define('MAD4B_SCP_DIR',dirname(__DIR__).'/');
define('MAD4B_SCP_FILE',MAD4B_SCP_DIR.'mad4b-site-control-plane.php');
class WP_Error {private $code;function __construct($code,$msg='',$data=null){$this->code=$code;}function get_error_code(){return $this->code;}}
function is_wp_error($x){return $x instanceof WP_Error;}
function wp_get_environment_type(){return $GLOBALS['env']??'staging';}
function sanitize_key($v){return preg_replace('/[^a-z0-9_-]/','',strtolower($v));}
function sanitize_text_field($v){return trim($v);}
function current_user_can($cap){return false;}
function plugin_basename($v){return basename(dirname($v)).'/'.basename($v);}
function get_option($k,$d=false){return $d;}
function get_site_option($k,$d=false){return $d;}
function get_site_transient($k){return false;}
function get_transient($k){$GLOBALS['cache_reads']=($GLOBALS['cache_reads']??0)+1;return false;}
function wp_is_auto_update_enabled_for_type($t){return false;}
function apply_filters($n,$v,...$a){return $v;}
function wp_safe_remote_get(...$a){throw new RuntimeException('unexpected network');}
class MAD4B_Release_Source_Admission {
 static function request(){return ['contract'=>'mad4b.release-source-request.v1','authorizing'=>false,'type'=>'local_integration','reference'=>'integration'];}
 static function validate_selection($t,$r){return ['type'=>$t,'reference'=>$r];}
 static function can_read(){return true;}
 static function selected_package_observation($head){return [
   'contract'=>'mad4b.local-package-identity-observation.v1','source_commit_sha'=>$GLOBALS['package_head']??$head,
   'version'=>'0.4.130','archive_sha256'=>str_repeat('b',64),'build_fingerprint'=>str_repeat('c',64),
   'package_manifest_digest'=>str_repeat('d',64),'size_bytes'=>100,'source_blob_matches'=>2,
   'observation_only'=>true,'authorizing'=>$GLOBALS['package_authorizing']??false,'release_certified'=>false];}
 static function dynamic_source_status(){return ['authorizing'=>false,'state'=>'CURRENT_SOURCE_REPORT','current_head'=>str_repeat('a',40),'report_source_sha'=>str_repeat('a',40)];}
}
require MAD4B_SCP_DIR.'includes/class-mad4b-scp-self-update.php';
function ck($v,$m){if(!$v)throw new RuntimeException($m);echo "PASS $m\n";}
$r=MAD4B_SCP_Self_Update::cached_status();
$n=$r['native_wordpress_update'];
ck($n['release_channel_entrypoint']==='host_pinned_local_git'&&$n['pointer_url']==='','local source shown without GitHub pointer');
ck($n['source_observation']['source']['local_observation']['report_matches_selection'],'source observation uses original resolver');
ck(!$n['source_observation_authorizing']&&!$r['authorizing']&&!$n['ready'],'observation is not installation admission');
$m=new ReflectionMethod(MAD4B_SCP_Self_Update::class,'source_route_observation');
if(PHP_VERSION_ID<80100)$m->setAccessible(true);
$local=$m->invoke(null,true);
ck($local['release_channel_entrypoint']===$n['release_channel_entrypoint'] && $local['manifest_url']==='' && $local['pointer_url']===$n['pointer_url'],'shared live/cache local route');
ck($local['source_observation']===$n['source_observation'] && !$local['source_verification_is_deployment_admission'],'shared verification projection nonauthorizing');
ck(count($local['source_observation']['source_verification_providers'])===3,'independent verification catalog visible to update diagnostic');
$fixed=$m->invoke(null,false);
ck($fixed['release_channel_entrypoint']==='pointer_first' && $fixed['manifest_url']!=='' && $fixed['pointer_url']!=='' && $fixed['source_observation']===null,'fixed channel unchanged');

ck($n['manifest_error']==='mad4b_self_update_local_package_manifest_required','missing verified manifest explicit');
ck(empty($GLOBALS['cache_reads'])&&!$r['outbound_network_performed'],'no GitHub cache or network');
ck($n['lineage_observation']['state']==='not_evaluated' && !$n['lineage_observation']['outbound_network_performed'] && !$n['lineage_observation']['authorizing'],'missing manifest lineage not evaluated');
$cached=MAD4B_SCP_Self_Update::cached_status(['include_lineage_check'=>true]);
ck(!$cached['native_wordpress_update']['lineage_observation']['outbound_network_performed'],'cached status ignores network opt-in');
ck($n['source_observation']['source']['local_observation']['package_identity']['source_commit_sha']===str_repeat('a',40),'exact local package identity displayed');
$GLOBALS['package_head']=str_repeat('f',40);
$n=MAD4B_SCP_Self_Update::cached_status()['native_wordpress_update'];
ck(!isset($n['source_observation']['source']['local_observation']['package_identity']),'stale package identity excluded');
unset($GLOBALS['package_head']);$GLOBALS['package_authorizing']=true;
$n=MAD4B_SCP_Self_Update::cached_status()['native_wordpress_update'];
ck(!isset($n['source_observation']['source']['local_observation']['package_identity']),'authorizing package claim excluded');
unset($GLOBALS['package_authorizing']);
$GLOBALS['env']='production';
$r=MAD4B_SCP_Self_Update::cached_status();$n=$r['native_wordpress_update'];
ck($n['release_channel_entrypoint']==='pointer_first'&&$n['pointer_url']!==''&&$n['source_observation']===null,'unchanged production fixed release status');
