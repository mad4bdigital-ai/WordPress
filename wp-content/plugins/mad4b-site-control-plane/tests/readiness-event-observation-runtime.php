<?php
define('ABSPATH',__DIR__.'/');define('ARRAY_A','ARRAY_A');
class WP_Error{public $code;public $message;public $data;public function __construct($code,$message='',$data=[]){$this->code=$code;$this->message=$message;$this->data=$data;}}
function ck($ok,$label){if(!$ok)throw new RuntimeException($label);echo "PASS $label
";}
function current_user_can($cap){return $GLOBALS['admin'];}
function get_current_blog_id(){return 17;}
function has_action($hook,$cb){return $GLOBALS['capture']?10:false;}
function wp_has_ability($name){return isset($GLOBALS['abilities'][$name]);}
function wp_get_ability($name){return $GLOBALS['abilities'][$name]??null;}
function wp_register_ability($name,$d){return $GLOBALS['abilities'][$name]=(object)$d;}
class MAD4B_SCP_Policy{public static function can_read(){return $GLOBALS['read'];}}
class FixtureDB{
 public $prefix='wp_';public $last_error='';public $queries=[];public $present=false;public $fail=false;public $rows=[];
 function prepare($q,...$args){$this->queries[]=[$q,$args];return $q;}
 function get_var($q){$this->last_error='';return $this->present?'wp_mad4b_readiness_event_outbox':null;}
 function get_results($q,$type){$this->last_error=$this->fail?'failure':'';return $this->fail?null:$this->rows;}
}
$GLOBALS['wpdb']=$db=new FixtureDB;
$GLOBALS['admin']=true;$GLOBALS['read']=true;$GLOBALS['capture']=false;
require dirname(__DIR__).'/includes/class-mad4b-scp-readiness-event-automation.php';
$c=MAD4B_SCP_Readiness_Event_Automation::class;
ck($c::OBSERVATION_ABILITY==='mad4b/readiness-event-observation','exact readiness observation ability identity');
ck($c::EVENT_HOOK==='mad4b/readiness/events_recorded','exact readiness events hook identity');
$r=$c::outbox_observation();
ck($r['schema_installed']===false&&$r['event_outbox']===null,'absent table is not an empty outbox');
ck(!$r['event_capture_hook_registered']&&$r['external_mail_locked']&&!$r['mutation_performed'],'passive read never activates capture or delivery');
$db->present=true;
$r=$c::outbox_observation();
ck($r['event_outbox']===['total'=>0,'held'=>0,'delivered'=>0],'existing empty outbox verified');
$db->rows=[['status'=>'held','amount'=>'7'],['status'=>'delivered','amount'=>'2']];
$r=$c::outbox_observation();
ck($r['event_outbox']===['total'=>9,'held'=>7,'delivered'=>2],'native status counts');
ck(end($db->queries)[1]===[17],'exact blog scope');
$db->fail=true;ck($c::outbox_observation()['event_outbox']===null,'failed read not zero');$db->fail=false;
$db->rows=[['status'=>'held','amount'=>'7'],['status'=>'held','amount'=>'8']];
ck($c::outbox_observation()['event_outbox']===null,'duplicate status rejected');
$db->rows=[['status'=>'total','amount'=>'7']];
ck($c::outbox_observation()['event_outbox']===null,'reserved total rejected');
// Every malformed aggregate stays unknown, rather than a false zero or partial count.
foreach([null,-1,'-1','1.5',true,1.5,'1000000001','99999999999'] as $amount){
    $db->rows=[['status'=>'held','amount'=>$amount]];
    ck($c::outbox_observation()['event_outbox']===null,'invalid count type or bound '.var_export($amount,true));
}
$db->rows=[['status'=>'held','amount'=>1000000000],['status'=>'delivered','amount'=>1]];
ck($c::outbox_observation()['event_outbox']===null,'aggregate overflow rejected');
foreach(['','HELD','unknown status','abcdefghijklmnopq'] as $status){
    $db->rows=[['status'=>$status,'amount'=>1]];
    ck($c::outbox_observation()['event_outbox']===null,'invalid status rejected '.$status);
}
$db->rows=[['status'=>'queued','amount'=>'3'],['status'=>'held','amount'=>0]];
ck($c::outbox_observation()['event_outbox']===['total'=>3,'held'=>0,'delivered'=>0,'queued'=>3],'future valid status counted without changing default fields');
$db->rows=[];$GLOBALS['capture']=true;
ck($c::outbox_observation()['event_capture_hook_registered'],'actual capture hook observed');
$n=$c::OBSERVATION_ABILITY;
$GLOBALS['abilities'][$n]=(object)[];
$c::register_observation();ck(!$c::registration_matches(),'foreign registration not adopted');
unset($GLOBALS['abilities'][$n]);$c::register_observation();
ck($c::registration_matches(),'native owned read registration');
$a=wp_get_ability($n);$call=$a->execute_callback;
ck($a->meta['annotations']['readonly']&&!$a->meta['public'],'private read lane');
$GLOBALS['read']=false;ck($call([]) instanceof WP_Error,'original read permission required');
$GLOBALS['read']=true;$GLOBALS['admin']=false;ck($call([]) instanceof WP_Error,'original readiness permission required');
$GLOBALS['admin']=true;ck($call(['send'=>true]) instanceof WP_Error,'no execution input admitted');
ck($call([])['external_mail_locked'],'authorized observation only');

$GLOBALS['abilities'][$n]=(object)[];
ck(!$c::registration_matches(),'replaced native registration loses ownership');
