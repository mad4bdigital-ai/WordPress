<?php
define('ABSPATH',__DIR__);define('ARRAY_A','ARRAY_A');
class WP_Error{public $code; public $message; public $data; function __construct($code,$message='',$data=[]){$this->code=$code;$this->message=$message;$this->data=$data;}}
function is_wp_error($v){return $v instanceof WP_Error;}
function sanitize_key($v){return preg_replace('/[^a-z0-9_-]/','',strtolower($v));}
function wp_json_encode($v,$f=0){return json_encode($v,$f);}
function wp_get_environment_type(){return 'staging';}
function wp_has_ability($n){return false;}
class MAD4B_SCP_Identifiers{static function approval_ticket_id($v){return $v;}}
class MAD4B_SCP_Schema{static function critical_ready(){return true;}static function tables(){return ['approvals'=>'fixture_approvals'];}}
class MAD4B_SCP_Approval_Impact_Binding{}
class MAD4B_SCP_AI_Approval{static function delegation_status(...$a){throw new Exception('AI delegation must not be consulted for incident');}}
class FixtureDB{
 function prepare($q,...$a){return $q;}
 function get_row($q,$a){return $GLOBALS['ticket'];}
 function query($q){throw new Exception('no mutation permitted');}
}
$wpdb=new FixtureDB();
require dirname(__DIR__).'/includes/class-mad4b-scp-impact-policy.php';
require dirname(__DIR__).'/includes/class-mad4b-scp-approval-tickets.php';
function ck($v,$m){if(!$v)throw new Exception($m);echo "PASS $m\n";}
foreach([['mad4b/original305-incident-review','core'],['other/operation','mad4b-original305-incident']] as [$ability,$provider]){
 $r=MAD4B_SCP_Impact_Policy::classify($ability,$provider);
 ck($r['approval_lane']==='human_only'&&$r['ai_approval_eligible']===false&&$r['approval_required']===true,'classification human only');
 $GLOBALS['ticket']=['ability_name'=>$ability,'provider'=>$provider,'status'=>'pending'];
 foreach(['approve','reject'] as $decision){
  $r=MAD4B_SCP_Approval_Tickets::decide_pending_by_ai('aaaaaaaa-aaaa-4aaa-8aaa-aaaaaaaaaaaa',$decision,str_repeat('a',64),[],str_repeat('b',64));
  ck($r instanceof WP_Error&&$r->code==='mad4b_original305_independent_review_required','actual AI decision denied before delegation or write');
 }
}
