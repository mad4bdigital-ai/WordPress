<?php
define('ABSPATH',__DIR__.'/');
define('MAD4B_SCP_DIR',dirname(__DIR__).'/');
define('MAD4B_SCP_FILE',MAD4B_SCP_DIR.'mad4b-site-control-plane.php');
class WP_Error {function __construct(private $code,$msg='',$data=null){}function get_error_code(){return $this->code;}}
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
 static function dynamic_source_status(){return ['authorizing'=>false,'state'=>'CURRENT_SOURCE_REPORT','current_head'=>str_repeat('a',40),'report_source_sha'=>str_repeat('a',40)];}
}
require MAD4B_SCP_DIR.'includes/class-mad4b-scp-self-update.php';
function ck($v,$m){if(!$v)throw new RuntimeException($m);echo "PASS $m\n";}
$r=MAD4B_SCP_Self_Update::cached_status();
$n=$r['native_wordpress_update'];
ck($n['release_channel_entrypoint']==='host_pinned_local_git'&&$n['pointer_url']==='','local source shown without GitHub pointer');
ck($n['source_observation']['source']['local_observation']['report_matches_selection'],'source observation uses original resolver');
ck(!$n['source_observation_authorizing']&&!$r['authorizing']&&!$n['ready'],'observation is not installation admission');
ck($n['manifest_error']==='mad4b_self_update_local_package_manifest_required','missing verified manifest explicit');
ck(empty($GLOBALS['cache_reads'])&&!$r['outbound_network_performed'],'no GitHub cache or network');
$GLOBALS['env']='production';
$r=MAD4B_SCP_Self_Update::cached_status();$n=$r['native_wordpress_update'];
ck($n['release_channel_entrypoint']==='pointer_first'&&$n['pointer_url']!==''&&$n['source_observation']===null,'unchanged production fixed release status');
