<?php
define('ABSPATH',__DIR__);
class WP_Error {function __construct(public $code,public $message='',public $data=[]){}}
class WP_REST_Server {const READABLE='GET';const CREATABLE='POST';}
class MAD4B_SCP_Site_Profile {static function user_is_enrolled($id){return $GLOBALS['enrolled']??false;}}
class MAD4B_SCP_AI_Grant_Mode {static function status(){return ['mode'=>'off','mutated'=>false];}}
class Request {function __construct(private $mode){} function get_param($k){return $this->mode;}}
function get_current_user_id(){return $GLOBALS['uid']??0;}
function current_user_can($cap){return $GLOBALS['admin']??false;}
function register_rest_route($ns,$path,$args){$GLOBALS['routes'][$path]=$args;}
function add_action(...$a){}
function admin_url($path){return 'https://fixture.invalid/wp-admin/'.$path;}
function is_wp_error($v){return $v instanceof WP_Error;}
function ck($v,$m){if(!$v)throw new Exception($m);echo "PASS $m\n";}
require dirname(__DIR__,2).'/wp-content/plugins/mad4b-platform/modules/infra/mad4b-ai-grant-rest-review.php';
$c=MAD4B_AI_Grant_REST_Review::class;
$c::register();
ck(count($GLOBALS['routes'])===3,'three read/plan routes');
ck($c::status() instanceof WP_Error,'anonymous denied');
$GLOBALS['uid']=7;$GLOBALS['admin']=true;
ck($c::status() instanceof WP_Error,'unenrolled admin denied');
$GLOBALS['enrolled']=true;
ck($c::status()['mutation_performed']===false,'status non-mutating');
foreach(['off','ai_agent_only'] as $mode){
 $p=$c::plan(new Request($mode));ck($p['requested_mode']===$mode&&!$p['authorizing']&&!$p['mutation_performed']&&$p['owner_confirmation_required'],'non-authorizing plan '.$mode);
}
ck($c::plan(new Request('developer')) instanceof WP_Error,'privileged mode rejected');
$GLOBALS['admin']=false;
ck($c::plan(new Request('off')) instanceof WP_Error,'permission rechecked in callback');
