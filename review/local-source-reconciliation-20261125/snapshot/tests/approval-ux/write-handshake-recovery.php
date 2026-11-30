<?php
// Isolated transport fixture. Real handshake and provenance validation; no DB or authority changes.
define('ABSPATH',__DIR__);
class WP_Error {function __construct(public $code,$msg='',public $data=[]){ }function get_error_code(){return $this->code;}function get_error_data(){return $this->data;}}
function is_wp_error($x){return $x instanceof WP_Error;}function current_user_can($c){return $GLOBALS['admin'];}function get_current_user_id(){return 1;}function sanitize_key($s){return preg_replace('/[^a-z0-9_-]/','',strtolower($s));}
class MAD4B_SCP_OAuth_Resource_Bridge {static function verified_bearer_active(){return true;}}
class MAD4B_SCP_Site_Profile {static function configured(){return true;}static function current_environment(){return 'staging';}static function origin_enrolled(){return true;}static function site_urls_match_enrollment(){return true;}static function user_is_enrolled($u){return true;}}
class MAD4B_SCP_Identity_Context {static function current(){return ['authenticated'=>true,'subject_type'=>'oauth','auth_method'=>'oauth2_bearer'];}}
class MAD4B_SCP_Live_Acceptance_Observer {static function build_provenance_status(){return ['manifest_present'=>true,'manifest_valid'=>true,'runtime_manifest_match'=>false,'stale'=>true];}}
class MAD4B_SCP_Connector_Resilience {static $mode='actual';static $calls=0;static function generation_fenced_compact_read($n,$callback,$projector,$max){self::$calls++;if(self::$mode==='actual'){$r=$callback();return new WP_Error('mad4b_generation_fenced_read_failed','',['source_error_code'=>$r->get_error_code(),'category'=>'policy']);}if(self::$mode==='other')return new WP_Error('mad4b_generation_fenced_read_failed','',['source_error_code'=>'other_error']);if(self::$mode==='drift')return new WP_Error('generation_changed');return ['ready_to_apply'=>true,'fixture'=>true];}}
require dirname(__DIR__,2).'/wp-content/plugins/mad4b-site-control-plane/includes/class-mad4b-scp-staging-write-authority-convergence.php';
function check($v){if(!$v)throw new Exception('assertion failed');}
$c='MAD4B_SCP_Staging_Write_Authority_Convergence';$GLOBALS['admin']=true;$p=$c::plan();check(is_wp_error($p)&&$p->get_error_code()==='mad4b_staging_write_authority_provenance_not_ready');$r=$c::handshake();check($r['source_error_code']===$p->get_error_code()&&$r['client_action']==='reconcile_certified_source_before_grants'&&!$r['ready_to_apply']&&!$r['authorizing']&&!isset($r['exact_apply'])&&$r['owner_gate']['state']==='BLOCKED_REPAIR_PREREQUISITES');
MAD4B_SCP_Connector_Resilience::$mode='other';$r=$c::handshake();check($r['client_action']==='inspect_source_error_then_request_fresh_handshake'&&!$r['automatic_retry_allowed']&&!isset($r['exact_apply']));
MAD4B_SCP_Connector_Resilience::$mode='drift';check($c::handshake()->get_error_code()==='generation_changed');
MAD4B_SCP_Connector_Resilience::$mode='ok';check($c::handshake()===['ready_to_apply'=>true,'fixture'=>true]);
$GLOBALS['admin']=false;check(is_wp_error($c::handshake())&&MAD4B_SCP_Connector_Resilience::$calls===4);
echo "6/6 handshake checks PASS; authorization and generation fencing unchanged\n";
