<?php
// Isolated fixture: no WordPress installation, writes, user impersonation or network.
define('ABSPATH',__DIR__);
class WP_Error { function __construct(public $code,public $message='',public $data=[]){} }
function is_wp_error($v){return $v instanceof WP_Error;}
function wp_json_encode($v,$f=0){return json_encode($v,$f);}
function get_current_user_id(){return $GLOBALS['uid']??0;}
function current_user_can($cap){return ($GLOBALS['admin']??false) && $cap==='manage_options';}
function get_option($key,$default=false){return $GLOBALS['obs']??$default;}
class MAD4B_SCP_Site_Profile {static function user_is_enrolled($id){return $GLOBALS['enrolled']??false;}}
class WP_Ability {
    function __construct(private $d){}
    function get_meta(){return $this->d['meta'];}
}
function wp_has_ability($n){return isset($GLOBALS['abilities'][$n]);}
function wp_get_ability($n){return $GLOBALS['abilities'][$n]??null;}
function wp_register_ability($n,$d){return $GLOBALS['abilities'][$n]=new WP_Ability($d);}
class MAD4B_SCP_Approval_Tickets {static function create_pending(...$a){throw new Exception('PREFLIGHT MUST NOT CREATE TICKETS');}}
class MAD4B_SCP_Agent_Registry {}
class MAD4B_SCP_Approval_Impact_Binding {}
class MAD4B_SCP_Approval_Decision_Admin {static function current_candidate(){return $GLOBALS['candidate'];}}
class RequestFixture {function __construct(private $doc){} function get_json_params(){return $this->doc;}}
require dirname(__DIR__,2).'/wp-content/plugins/mad4b-site-control-plane/includes/class-mad4b-scp-original305-incident-review.php';
$c=MAD4B_SCP_Original305_Incident_Review::class;
function ck($v,$label){if(!$v)throw new Exception($label);echo "PASS $label\n";}
function request_for($plan){return new RequestFixture(['incident_request'=>$plan]);}
$plan=['action'=>$c::ACTION,'approval_ability'=>$c::REVIEW_ABILITY,'contract'=>$c::CONTRACT,
       'host_release_authorized'=>false,'legacy_hold_sha256'=>str_repeat('b',64),
       'operation_id'=>$c::OPERATION,'registry_sha256'=>str_repeat('a',64),
       'service_unit_sha256'=>str_repeat('c',64),'state'=>'REQUIRES_FIRSTPARTY_SIGNED_MASTER_REVIEW',
       'supervisor_sha256'=>str_repeat('d',64)];
ksort($plan);$plan['request_sha256']=hash('sha256',wp_json_encode($plan,JSON_UNESCAPED_SLASHES|JSON_UNESCAPED_UNICODE));
$c::register_ability();
$GLOBALS['candidate']=['ready'=>true,'profile_ready'=>true];
ck($c::review_preflight(request_for($plan))->code==='mad4b_original305_read_denied','anonymous preflight denied');
$GLOBALS['uid']=7;$GLOBALS['admin']=true;
ck($c::review_preflight(request_for($plan))->code==='mad4b_original305_read_denied','unenrolled administrator denied');
$GLOBALS['enrolled']=true;
$bad=$plan;$bad['registry_sha256']=str_repeat('e',64);
ck($c::review_preflight(request_for($bad))->code==='mad4b_original305_review_hash_changed','changed request digest denied');
ck($c::review_preflight(new RequestFixture(['incident_request'=>$plan,'grant'=>true]))->code==='mad4b_original305_review_input_invalid','unexpected input denied');
$ctx=['contract'=>'mad4b.original305.current-incident-review-context.v1','state'=>'CURRENT_INCIDENT_CONTEXT_READY_FOR_INDEPENDENT_REVIEW',
      'registry_sha256'=>$plan['registry_sha256'],'legacy_hold_sha256'=>$plan['legacy_hold_sha256'],
      'roles_verified'=>['original305','original312','original313'],'current_registry_provenance_verified'=>true,
      'historical_transition_documented'=>true,'supervisor_sha256'=>str_repeat('c',64),'service_unit_sha256'=>str_repeat('d',64)];
foreach(['historical_transition_signature_verified','review_request_issued','incident_closed','automatic_retry_allowed','host_release_authorized','mutation_performed'] as $k)$ctx[$k]=false;
$GLOBALS['obs']=['contract'=>'mad4b.original305-diagnostic-snapshot.v1','observation_epoch'=>time(),'expires_epoch'=>time()+900,
                 'state'=>'ORIGINAL_REGISTRY_CHANGED_HOLD','legacy_hold_present'=>true,'timer_enabled'=>true,
                 'original_v8_registry_exact'=>false,'signed_readiness_admitted'=>false,'wordpress_readback_available'=>true,
                 'wordpress_readback_state'=>'SIGNED_LEASE_EXPIRED_OR_UNADMITTED','hold_evidence_consistency_verified'=>true,
                 'registry_sha256'=>$plan['registry_sha256'],'legacy_hold_sha256'=>$plan['legacy_hold_sha256'],'current_incident_context'=>$ctx];
$r=$c::review_preflight(request_for($plan));
ck($r['blockers']===['ORIGINAL_REGISTRY_RECONCILIATION_REQUIRED'],'current context does not substitute historical admission');
ck(!$r['review_prerequisites_observed']&&!$r['ticket_created']&&!$r['authorizing'],'preflight cannot create approval');
ck($r['site_profile_ready']&&$r['exact_build_ready'],'profile and build reported separately');
ck($r['current_context_is_advisory']&&$r['current_incident_context']['current_registry_provenance_verified']===true,'current provenance visible without admission');

$GLOBALS['candidate']['ready']=false;
$r=$c::review_preflight(request_for($plan));
ck(in_array('EXACT_BUILD_PROVENANCE_NOT_READY',$r['blockers'],true),'build provenance blocker independent');
ck($r['site_profile_ready']&&!$r['exact_build_ready'],'build drift does not imply profile reenrollment');

$GLOBALS['candidate']['ready']=true;
$GLOBALS['obs']['expires_epoch']=time()-1;
$r=$c::review_preflight(request_for($plan));
ck(in_array('FRESH_HISTORICAL_HOLD_NOT_OBSERVED',$r['blockers'],true),'expired telemetry blocked');
ck($r['current_incident_context']===null,'expired current context not promoted');

$GLOBALS['obs']['expires_epoch']=time()+900;
$GLOBALS['obs']['original_v8_registry_exact']=true;
$GLOBALS['obs']['state']='LEGACY_AMBIGUOUS_WRITE_HOLD_NEEDS_GOVERNED_RECONCILIATION';
$r=$c::review_preflight(request_for($plan));
ck($r['review_prerequisites_observed']===true && $r['blockers']===[],'legacy matching observation reaches review preflight');
foreach(['authorizing','ticket_created','incident_closed','host_release_authorized','host_source_request_independently_verified_here'] as $k)
    ck($r[$k]===false,'preflight remains false '.$k);
ck($r['native_browser_authority_required']===true && $r['independent_master_review_required']===true,'independent approval still required');

$GLOBALS['obs']['original_v8_registry_exact']=false;
$GLOBALS['obs']['state']='ORIGINAL_REGISTRY_CHANGED_HOLD';
function context_digest($ctx){ksort($ctx,SORT_STRING);return hash('sha256',wp_json_encode($ctx,JSON_UNESCAPED_SLASHES|JSON_UNESCAPED_UNICODE));}
$h=['contract'=>'mad4b.original305.independent-review-evidence-handoff.v1','state'=>'READY_FOR_INDEPENDENT_ASSESSMENT_NOT_ADMISSION',
'hold_sha256'=>$ctx['legacy_hold_sha256'],'historical_index_sha256'=>str_repeat('e',64),'current_index_sha256'=>$ctx['registry_sha256'],
'supervisor_sha256'=>str_repeat('c',64),'service_unit_sha256'=>str_repeat('d',64),
'dossier_sha256'=>str_repeat('1',64),'context_sha256'=>context_digest($ctx),'recurrent_review_sha256'=>str_repeat('3',64),
'required_disposition'=>['PRE_GENESIS_EVIDENCE_ACCEPTANCE','UNKNOWN_HISTORICAL_ATTEMPT_DISPOSITION','ORIGINAL_TICKET_ADMISSION','INDEPENDENT_MASTER_SIGNATURE']];
foreach(['historical_transition_signature_verified','exact_failed_attempt_nonce_available','ticket_created','review_request_issued','incident_closed','automatic_retry_allowed','host_release_authorized','authorizing','mutation_performed'] as $k)$h[$k]=false;
function seal_handoff($h){unset($h['handoff_sha256']);ksort($h);$h['handoff_sha256']=hash('sha256',wp_json_encode($h,JSON_UNESCAPED_SLASHES|JSON_UNESCAPED_UNICODE));return $h;}
$h=seal_handoff($h);
$r=$c::review_preflight(request_for($h));
ck($r['state']==='CURRENT_EVIDENCE_CONTEXT_MATCHED_NOT_ADMISSION','same preflight accepts exact current evidence');
ck($r['blockers']===['CURRENT_INCIDENT_INDEPENDENT_DISPOSITION_REQUIRED'],'historical pin is not the current evidence blocker');
ck(!$r['review_prerequisites_observed']&&!$r['host_source_request_independently_verified_here']&&!$r['ticket_created']&&!$r['authorizing'],'current evidence cannot admit ticket');
ck(is_wp_error($c::exact_review_request($h)),'original executable ticket schema rejects handoff');
$bad=$h;$bad['dossier_sha256']=str_repeat('f',64);
ck($c::review_preflight(request_for($bad))->code==='mad4b_original305_evidence_hash_changed','tampered evidence rejected');
$bad=seal_handoff(array_replace($h,['authorizing'=>true]));
ck($c::review_preflight(request_for($bad))->code==='mad4b_original305_evidence_authority_invalid','authority claim rejected even with valid digest');
$bad=seal_handoff(array_replace($h,['current_index_sha256'=>str_repeat('f',64)]));
ck($c::review_preflight(request_for($bad))['current_context_matches_handoff']===false,'different registry not matched');
foreach(['supervisor_sha256','service_unit_sha256','context_sha256'] as $field){
    $bad=seal_handoff(array_replace($h,[$field=>str_repeat('f',64)]));
    ck($c::review_preflight(request_for($bad))['current_context_matches_handoff']===false,'different '.$field.' not matched');
}
unset($GLOBALS['obs']['current_incident_context']['supervisor_sha256']);
ck($c::review_preflight(request_for($h))['current_context_matches_handoff']===false,'legacy observation without runtime digest not matched');
$GLOBALS['obs']['current_incident_context']=$ctx;
$GLOBALS['obs']['expires_epoch']=time()-1;
ck($c::review_preflight(request_for($h))['current_context_matches_handoff']===false,'expired observation cannot match current evidence');
$GLOBALS['enrolled']=false;
ck($c::review_preflight(request_for($h))->code==='mad4b_original305_read_denied','same enrolled reader permission required');
