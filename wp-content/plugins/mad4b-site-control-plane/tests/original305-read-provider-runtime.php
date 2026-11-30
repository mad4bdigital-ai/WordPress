<?php
define('ABSPATH',__DIR__);
class WP_Error {function __construct(...$a){}}
class WP_REST_Server {const READABLE='GET';const CREATABLE='POST';}
class WP_Ability {
 private $n; private $d; function __construct($n,$d){$this->n=$n;$this->d=$d;}
 function get_name(){return $this->n;} function get_category(){return $this->d['category'];}
 function get_meta(){return $this->d['meta'];}
}
function add_action(...$a){} function add_filter(...$a){}
function get_current_user_id(){return 7;} function current_user_can($c){return $GLOBALS['admin']??false;}
class MAD4B_SCP_Site_Profile {static function user_is_enrolled($id){return $GLOBALS['enrolled']??false;}}
class MAD4B_Original_Native_Operation_Providers_V1 {static function legacy_admitted(...$a){return $GLOBALS['signed']??false;}}
function get_option($k,$default=false){return $GLOBALS['obs']??$default;}
function wp_has_ability($n){return isset($GLOBALS['abilities'][$n]);}
function wp_get_ability($n){return $GLOBALS['abilities'][$n]??null;}
function wp_register_ability($n,$d){return $GLOBALS['abilities'][$n]=new WP_Ability($n,$d);}
function register_rest_route($ns,$path,$d){$GLOBALS['routes'][$path]=$d;}
require dirname(__DIR__).'/includes/class-mad4b-scp-original305-incident-review.php';
$c=MAD4B_SCP_Original305_Incident_Review::class;
function ck($v,$s){if(!$v)throw new Exception($s);echo "PASS $s\n";}
$c::register_ability();$c::register_routes();
ck($c::read_ability_names()===[$c::ABILITY],'actual registered read owner discovered');
ck(count($GLOBALS['routes'])===5 && $GLOBALS['routes'][$c::PATH.'/status']['methods']==='GET','read and distinct native review routes');
ck($c::read_status() instanceof WP_Error,'anonymous or non-admin denied');
$GLOBALS['admin']=true;
ck($c::read_status() instanceof WP_Error,'unenrolled admin denied');
$GLOBALS['enrolled']=true;
ck(!$c::read_status()['observation']['fresh'],'missing evidence not ready');
$GLOBALS['obs']=['contract'=>'mad4b.original305-diagnostic-snapshot.v1','observation_epoch'=>time()-5,'expires_epoch'=>time()+100,'legacy_hold_present'=>false,'timer_enabled'=>true,'original_v8_registry_exact'=>true,'signed_readiness_admitted'=>true,'wordpress_readback_available'=>true,'wordpress_readback_state'=>'SIGNED_LEASE_CURRENT','hold_evidence_consistency_verified'=>true,'state'=>'SIGNED_HOST_READINESS_ACCEPTED'];
ck($c::operational_health()['status']==='critical','local signed provider must independently agree');
$GLOBALS['signed']=true;
ck($c::operational_health()['status']==='good','fresh independent agreement healthy');
$s=$c::read_status();
ck(!$s['host_release_authorized']&&!$s['incident_closed']&&!$s['ticket_review_route_available'],'health never confers authority');
// A fresh snapshot must not contradict its own independent lease readback.
$baseline=$GLOBALS['obs'];
foreach(['SIGNED_LEASE_ABSENT','SIGNED_LEASE_EXPIRED_OR_UNADMITTED','WPCLI_READ_FAILED','WPCLI_OUTPUT_INVALID'] as $state){
    $GLOBALS['obs']=$baseline;
    $GLOBALS['obs']['wordpress_readback_state']=$state;
    $GLOBALS['obs']['wordpress_readback_available']=in_array($state,['SIGNED_LEASE_ABSENT','SIGNED_LEASE_EXPIRED_OR_UNADMITTED'],true);
    ck(!$c::status()['observation']['fresh']&&$c::operational_health()['status']==='critical','admitted flag contradicts '.$state);
}
$GLOBALS['obs']=$baseline;
$GLOBALS['obs']['signed_readiness_admitted']=false;
ck(!$c::status()['observation']['fresh'],'current lease contradicts unadmitted flag');
foreach(['SIGNED_LEASE_ABSENT','SIGNED_LEASE_EXPIRED_OR_UNADMITTED'] as $state){
    $GLOBALS['obs']=$baseline;
    $GLOBALS['obs']['signed_readiness_admitted']=false;
    $GLOBALS['obs']['wordpress_readback_state']=$state;
    $GLOBALS['obs']['state']='NO_CURRENT_SIGNED_READINESS';
    ck($c::status()['observation']['fresh']&&$c::operational_health()['code']==='ORIGINAL305_SIGNED_READINESS_NOT_ACTIVE','consistent negative telemetry retained '.$state);
}
$GLOBALS['obs']=$baseline;
$GLOBALS['obs']['legacy_hold_present']=true;
ck($c::operational_health()['code']==='ORIGINAL305_HISTORICAL_HOLD','hold preserved');
$GLOBALS['obs']['expires_epoch']=time()-1;
ck(!$c::status()['observation']['fresh'],'expired snapshot rejected');
$GLOBALS['obs']['expires_epoch']=time()+100;
$GLOBALS['obs']['hold_evidence_consistency_verified']=false;
ck(!$c::status()['observation']['fresh'],'incomplete proof rejected');
$GLOBALS['abilities'][$c::ABILITY]=new WP_Ability($c::ABILITY,['category'=>'mad4b-read']);
ck($c::read_ability_names()===[],'same-name foreign registration rejected');
