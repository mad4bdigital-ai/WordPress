<?php
define('ABSPATH',__DIR__);
function add_action(){}
function add_filter(){}
class WP_Error {private $c;function __construct($c,$m=''){$this->c=$c;}function get_error_code(){return $this->c;}}
function is_wp_error($v){return $v instanceof WP_Error;}
function get_current_user_id(){return $GLOBALS['uid'];}
class MAD4B_SCP_Identity_Context {static function current(){return $GLOBALS['identity'];}}
class MAD4B_SCP_Agent_Registry {static $calls=0;static function resolve_agent($v){self::$calls++;return ['public_id'=>'11111111-1111-4111-8111-111111111111'];}}
class MAD4B_SCP_Execution_Authority {
 static function registered_host_actor_for_attribution(){
 if(get_current_user_id()!==0||empty($GLOBALS['host']))return null;
 return ['type'=>'nhi','id'=>'22222222-2222-4222-8222-222222222222','nhi'=>'22222222-2222-4222-8222-222222222222'];
 }}
class MAD4B_Native_Origin_Content_Jobs_V1 {
 static function is_admitted(){return $GLOBALS['native'];}
 static function checkpoint_admitted($c){return ($c['exact']??false)===true;}
 static function actor(){return ['type'=>'nhi','id'=>'33333333-3333-5333-a333-333333333333','nhi'=>'33333333-3333-5333-a333-333333333333'];}
}
require dirname(__DIR__).'/includes/class-mad4b-scp-content-jobs.php';
require dirname(__DIR__).'/includes/class-mad4b-scp-artifacts.php';
function ck($v,$m){if(!$v)throw new RuntimeException($m);echo "PASS $m\n";}
function art(){return (new ReflectionMethod('MAD4B_SCP_Artifacts','actor_ref'))->invoke(null);}
function job($exact=true){return (new ReflectionMethod('MAD4B_SCP_Content_Jobs','actor'))->invoke(null,['exact'=>$exact]);}
$GLOBALS['uid']=7;$GLOBALS['native']=false;$GLOBALS['host']=false;
$GLOBALS['identity']=['authenticated'=>true,'wp_user_id'=>7,'subject_fingerprint'=>str_repeat('a',64)];
ck(art()===str_repeat('a',64),'authenticated historical subject reference retained');
ck(job()['nhi']==='11111111-1111-4111-8111-111111111111','registered OAuth agent');
$GLOBALS['identity']['authenticated']=false;
ck(art()==='wp-user:7'&&job()['nhi']===''&&MAD4B_SCP_Agent_Registry::$calls===1,'unauthenticated fingerprint not attributed');
$GLOBALS['identity']['authenticated']=true;$GLOBALS['identity']['wp_user_id']=8;
ck(art()==='wp-user:7'&&job()['nhi']==='','wrong user identity not attributed');
$GLOBALS['uid']=0;$GLOBALS['identity']=null;$GLOBALS['host']=true;
ck(art()==='host-agent:22222222-2222-4222-8222-222222222222'&&job()['nhi']==='22222222-2222-4222-8222-222222222222','existing verified host attribution');
$GLOBALS['host']=false;
ck(art()==='system'&&job()['nhi']==='','unverified host not attributed');
$GLOBALS['native']=true;
ck(job()['nhi']==='33333333-3333-5333-a333-333333333333','native origin exact checkpoint');
ck(is_wp_error(job(false)),'native stale checkpoint rejected');
$GLOBALS['uid']=7;
ck(is_wp_error(job()),'native origin cannot impersonate user');
