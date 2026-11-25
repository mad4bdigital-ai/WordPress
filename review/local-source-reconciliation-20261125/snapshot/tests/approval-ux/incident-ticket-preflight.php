<?php
// Isolated fixture: no WordPress, database, signing or live tickets.
define('ABSPATH',__DIR__);
class WP_Error { public $code; function __construct($c,$m,$d=[]){$this->code=$c;} }
function is_wp_error($x){return $x instanceof WP_Error;} function wp_has_ability($x){return true;} function wp_json_encode($x,$f=0){return json_encode($x,$f);}
class MAD4B_SCP_Approval_Impact_Binding {}
class MAD4B_SCP_Agent_Registry {static function get_agent_by_public_id($id){return ['status'=>'enabled'];}}
class MAD4B_SCP_Approval_Decision_Admin {static $state=[];static function current_candidate(){return self::$state;}}
class MAD4B_SCP_Approval_Tickets {static $calls=0; static $binds=0; static function create_pending(...$a){self::$calls++;return ['ticket_id'=>'fixture'];}static function bind_ticket_to_current_candidate($id){self::$binds++;return new WP_Error('fixture_binding_recheck','Still rechecks binding');}}
class Request {function __construct(public $data){} function get_json_params(){return $this->data;}}
require dirname(__DIR__,2).'/wp-content/plugins/mad4b-site-control-plane/includes/class-mad4b-scp-original305-incident-review.php';
$p=['action'=>'review_legacy_ambiguous_signed_write','approval_ability'=>'mad4b/original305-incident-review','contract'=>'mad4b.original305-incident-closure-review-request.v2','host_release_authorized'=>false,'legacy_hold_sha256'=>str_repeat('a',64),'operation_id'=>'host.source.release','registry_sha256'=>str_repeat('b',64),'service_unit_sha256'=>str_repeat('c',64),'state'=>'REQUIRES_FIRSTPARTY_SIGNED_MASTER_REVIEW','supervisor_sha256'=>str_repeat('d',64)];ksort($p,SORT_STRING);$p['request_sha256']=hash('sha256',json_encode($p,JSON_UNESCAPED_SLASHES|JSON_UNESCAPED_UNICODE));$req=new Request(['incident_request'=>$p,'agent_public_id'=>'fixture']);
function check($v){if(!$v)throw new Exception('preflight assertion failed');}
foreach ([[],['ready'=>false,'profile_ready'=>true],['ready'=>true,'profile_ready'=>false]] as $state){MAD4B_SCP_Approval_Decision_Admin::$state=$state;$r=MAD4B_SCP_Original305_Incident_Review::create_pending($req);check($r instanceof WP_Error && $r->code==='mad4b_original305_candidate_unavailable');check(MAD4B_SCP_Approval_Tickets::$calls===0);}
MAD4B_SCP_Approval_Decision_Admin::$state=['ready'=>true,'profile_ready'=>true];$r=MAD4B_SCP_Original305_Incident_Review::create_pending($req);check($r instanceof WP_Error&&$r->code==='fixture_binding_recheck');check(MAD4B_SCP_Approval_Tickets::$calls===1&&MAD4B_SCP_Approval_Tickets::$binds===1);
echo "4/4 incident preflight cases PASS; original binding recheck preserved\n";
