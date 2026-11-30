<?php
define('ABSPATH',__DIR__);
function get_option($key,$default=false){return $GLOBALS['fixture']??$default;}
require dirname(__DIR__).'/includes/class-mad4b-scp-original305-incident-review.php';
function check($v,$m){if(!$v)throw new Exception($m);echo "PASS $m\n";}
$c=['contract'=>'mad4b.original305.current-incident-review-context.v1',
'state'=>'CURRENT_INCIDENT_CONTEXT_READY_FOR_INDEPENDENT_REVIEW','registry_sha256'=>str_repeat('a',64),
'legacy_hold_sha256'=>str_repeat('b',64),'roles_verified'=>['original305','original312','original313'],
'current_registry_provenance_verified'=>true,'historical_transition_documented'=>true];
foreach(['historical_transition_signature_verified','review_request_issued','incident_closed','automatic_retry_allowed','host_release_authorized','mutation_performed'] as $k)$c[$k]=false;
$base=['contract'=>'mad4b.original305-diagnostic-snapshot.v1','observation_epoch'=>time(),'expires_epoch'=>time()+900,
'state'=>'ORIGINAL_REGISTRY_CHANGED_HOLD','legacy_hold_present'=>true,'timer_enabled'=>true,
'original_v8_registry_exact'=>false,'signed_readiness_admitted'=>false,'wordpress_readback_available'=>true,
'wordpress_readback_state'=>'SIGNED_LEASE_EXPIRED_OR_UNADMITTED','hold_evidence_consistency_verified'=>true,
'registry_sha256'=>$c['registry_sha256'],'legacy_hold_sha256'=>$c['legacy_hold_sha256'],'current_incident_context'=>$c];
$GLOBALS['fixture']=$base;$s=MAD4B_SCP_Original305_Incident_Review::status();
check($s['observation']['current_incident_context']['current_registry_provenance_verified']===true,'bound current context visible');
check($s['incident_closed']===false&&$s['host_release_authorized']===false,'no authority');
check(MAD4B_SCP_Original305_Incident_Review::operational_health()['code']==='ORIGINAL305_HISTORICAL_HOLD','HOLD remains critical');
foreach(['legacy_hold_sha256'=>str_repeat('c',64),'host_release_authorized'=>true,'roles_verified'=>['original305']] as $k=>$v){
$GLOBALS['fixture']=$base;$GLOBALS['fixture']['current_incident_context'][$k]=$v;
check(MAD4B_SCP_Original305_Incident_Review::status()['observation']['current_incident_context']===null,'reject '.$k);}
$GLOBALS['fixture']=$base;$GLOBALS['fixture']['expires_epoch']=time()-1;
check(MAD4B_SCP_Original305_Incident_Review::status()['observation']['current_incident_context']===null,'expired context rejected');
