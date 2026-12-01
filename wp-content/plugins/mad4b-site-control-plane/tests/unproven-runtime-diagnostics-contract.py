#!/usr/bin/env python3
from pathlib import Path
s=(Path(__file__).resolve().parents[1]/'includes/class-mad4b-scp-reconnect-hardening.php').read_text()
a=s.index('private static function unproven_runtime_diagnostic_admission(')
b=s.index('private static function capability_scoped_verified_read_admission(',a)
part=s[a:b]
for x in ('! $post_auth_phase','missing_build_provenance','is_user_logged_in()','current_user_can( \'read\' )','mad4b-site-info','mad4b-session-safe-diagnostics'):
 assert x in part,x
for x in ('mad4b-read-execute','mad4b-enrollment-execute','mad4b-write-execute','mad4b-control-plane-native-apply'):
 assert x not in part,x
assert 'self::unproven_runtime_diagnostic_admission( $request, $restart_grace, $post_auth_phase )' in s
print('unproven-runtime-diagnostics-contract: PASS')

# Verify that the actual admission method rejects mutation and unbound callers.
import subprocess
php = r"""<?php
define('ABSPATH','/fixture/');
$logged=true; $read=true; $enrolled=true; $origin=true; $bearer=true; $full=true;
function is_user_logged_in(){return $GLOBALS['logged'];}
function current_user_can($name){return $name==='read' && $GLOBALS['read'];}
function get_current_user_id(){return 12;}
class MAD4B_SCP_Environment {static function effective(){return 'production';}}
class MAD4B_SCP_Site_Profile {static function origin_enrolled(){return $GLOBALS['origin'];} static function site_urls_match_enrollment(){return $GLOBALS['origin'];} static function user_is_enrolled($id){return $GLOBALS['enrolled'];}}
class MAD4B_SCP_Local_OAuth_Server {const CHATGPT_CIMD_CLIENT_ID='fixture-client';}
class MAD4B_SCP_OAuth_Resource_Bridge {static function verified_bearer_active(){return $GLOBALS['bearer'];} static function verified_bearer_client_is($id){return $id==='fixture-client';}}
class MAD4B_SCP_Live_Acceptance_Observer {static function build_provenance_status(){return array('runtime_manifest_match'=>$GLOBALS['full'],'stale'=>!$GLOBALS['full'],'artifact_identity'=>'fixture-b','version'=>'0.4.132','source_commit_sha'=>str_repeat('b',40),'build_fingerprint'=>str_repeat('b',64),'package_manifest_digest'=>str_repeat('b',64));}}
class Request {public $rpc; function __construct($rpc){$this->rpc=$rpc;} function get_json_params(){return $this->rpc;}}
require $argv[1];
function check($v,$label){if (!$v){fwrite(STDERR,$label);exit(1);}}
$g=array('active'=>true,'persisted_checkpoint_pending'=>true,'state'=>'pending_manual_resume','resume_blocker'=>'manual','exact_runtime_identity_match'=>false,'quiet_period_active'=>false,'checkpoint_age_seconds'=>120,'historical_capability_read_safe'=>true,'current_identity'=>array('artifact_identity'=>'fixture-b','version'=>'0.4.132','source_commit_sha'=>str_repeat('b',40),'build_fingerprint'=>str_repeat('b',64),'package_manifest_digest'=>str_repeat('b',64)),'target_identity'=>array('source_commit_sha'=>str_repeat('a',40)));
$m=new ReflectionMethod('MAD4B_SCP_Reconnect_Hardening','capability_scoped_verified_read_admission');if (PHP_VERSION_ID < 80100) $m->setAccessible(true);
$req=new Request(array('method'=>'tools/call','params'=>array('name'=>'mad4b-read-execute')));
check($m->invoke(null,$req,$g,true)===true,'authenticated read');
foreach(array('mad4b-write-execute','mad4b-enrollment-execute','mad4b-control-plane-native-apply','unknown') as $tool) check($m->invoke(null,new Request(array('method'=>'tools/call','params'=>array('name'=>$tool))),$g,true)===false,'mutation/unknown deny');
foreach(array('logged','read','enrolled','origin','bearer','full') as $flag){$GLOBALS[$flag]=false;check($m->invoke(null,$req,$g,true)===false,$flag.' deny');$GLOBALS[$flag]=true;}
check($m->invoke(null,$req,$g,false)===false,'preauth deny');
$bad=$g;$bad['quiet_period_active']=true;check($m->invoke(null,$req,$bad,true)===false,'quiet deny');
$bad=$g;$bad['current_identity']['artifact_identity']='different';check($m->invoke(null,$req,$bad,true)===false,'artifact identity deny');
$bad=$g;$bad['historical_capability_read_safe']=false;check($m->invoke(null,$req,$bad,true)===false,'graph deny');
echo "runtime-capability-transport: PASS\n";
"""
subprocess.run(["php", "--", str(Path(__file__).resolve().parents[1]/"includes/class-mad4b-scp-reconnect-hardening.php")], input=php, text=True, check=True)
