<?php
define( 'ABSPATH', __DIR__ );
class WP_Error { private $code; private $data; public function __construct($code='',$message='',$data=null){$this->code=$code;$this->data=$data;} public function get_error_code(){return $this->code;} public function get_error_data(){return $this->data;} public function add_data($data,$code=null){$this->data=$data;} }
function is_wp_error($v){return $v instanceof WP_Error;}
function sanitize_key($v){return strtolower(preg_replace('/[^a-z0-9_\-]/','',(string)$v));}
function apply_filters($tag,$value){return $value;}
function wp_json_encode($v,$flags=0){return json_encode($v,$flags);}
function maybe_serialize($v){return serialize($v);}
function wp_cache_delete($k,$g=''){return true;}
function wp_generate_uuid4(){return '11111111-1111-4111-8111-111111111111';}
$GLOBALS['_opts']=array();
function get_option($n,$d=array()){return array_key_exists($n,$GLOBALS['_opts'])?$GLOBALS['_opts'][$n]:$d;}
function add_option($n,$v,$deprecated='',$autoload=false){if(array_key_exists($n,$GLOBALS['_opts']))return false;$GLOBALS['_opts'][$n]=$v;return true;}
class FixtureWpdb { public $options='wp_options'; public function update($table,$data,$where,$formats=array(),$where_formats=array()){ $n=$where['option_name']; if(!array_key_exists($n,$GLOBALS['_opts'])||serialize($GLOBALS['_opts'][$n])!==$where['option_value'])return 0; $GLOBALS['_opts'][$n]=unserialize($data['option_value']); return 1;} public function delete($table,$where,$formats=array()){ if(!empty($GLOBALS['_delete_failure']))return 0; $n=$where['option_name']; if(!array_key_exists($n,$GLOBALS['_opts'])||serialize($GLOBALS['_opts'][$n])!==$where['option_value'])return 0; unset($GLOBALS['_opts'][$n]); return 1;} }
$GLOBALS['wpdb']=new FixtureWpdb();
class MAD4B_SCP_Resource_Constraint_Set { public static function compile($ability,$provider,$input){return array('resource_set_sha256'=>hash('sha256',$ability.'|'.$provider));} }
require __DIR__.'/../includes/class-mad4b-scp-authorization-target-fingerprint.php';
require __DIR__.'/../includes/class-mad4b-scp-managed-skills-lease.php';
function check($ok,$msg){if(!$ok){fwrite(STDERR,$msg."\n");exit(1);}}
$input=array('z'=>2,'a'=>array('b'=>true,'a'=>1));
$fp=MAD4B_SCP_Authorization_Target_Fingerprint::fingerprint('fixture/write','core',$input);
$payload=array('contract'=>'mad4b.authorization-target.v1','ability'=>'fixture/write','provider'=>'core','resource_set_sha256'=>hash('sha256','fixture/write|core'),'input'=>array('a'=>array('a'=>1,'b'=>true),'z'=>2));
check(hash_equals(hash('sha256',json_encode($payload,JSON_UNESCAPED_SLASHES|JSON_UNESCAPED_UNICODE)),$fp),'target fingerprint parity failed');
$too_deep=array(); $cursor=&$too_deep; for($i=0;$i<10;$i++){ $cursor['x']=array(); $cursor=&$cursor['x']; }
check(''===MAD4B_SCP_Authorization_Target_Fingerprint::fingerprint('fixture/write','core',$too_deep),'target depth guard failed');
$option='fixture_lock'; $owner=MAD4B_SCP_Managed_Skills_Lease::acquire($option,900);
check(is_string($owner)&&''!==$owner,'skills lease acquire failed');
check(true===MAD4B_SCP_Managed_Skills_Lease::refresh($option,900,$owner),'skills lease refresh failed');
$fenced=MAD4B_SCP_Managed_Skills_Lease::refresh($option,900,'different-owner');
check(is_wp_error($fenced)&&'mad4b_remote_skill_lock_fenced'===$fenced->get_error_code(),'skills lease fencing failed');
$release=MAD4B_SCP_Managed_Skills_Lease::release($option,$owner);
check($release['state']==='LEASE_RELEASE_REPORTED'&&$release['cas_delete_reported']&&$release['option_absence_observed'],'release result not verified');
check(!$release['worker_termination_verified']&&!$release['operation_effect_verified']&&!$release['authorizing']&&!$release['automatic_retry_allowed'],'release must not authorize retry or certify worker exit');
check(false===strpos(serialize($release),$owner),'owner token exposed');
$primary=new WP_Error('primary_failure','original',['checkpoint'=>'original']);
$attached=MAD4B_SCP_Managed_Skills_Lease::attach_release_evidence($primary,$release);
check($attached===$primary&&$attached->get_error_code()==='primary_failure'&&$attached->get_error_data()['checkpoint']==='original'&&$attached->get_error_data()['lease_release']===$release,'failure context preserved');
check(MAD4B_SCP_Managed_Skills_Lease::attach_release_evidence(['state'=>'in_progress'],$release)===['state'=>'in_progress','lease_release'=>$release],'in-progress outcome preserves release evidence');

check(array()===get_option($option,array()),'skills lease release failed');
$lease=MAD4B_SCP_Managed_Skills_Lease::class;
check($lease::status($option)===array('state'=>'IDLE','active'=>false,'read_only'=>true),'idle state');
foreach(array(
 array('owner'=>'','expires_at_epoch'=>time()+900),
 array('owner'=>'fixture-owner','expires_at_epoch'=>'invalid'),
 array('owner'=>'fixture-owner','expires_at_epoch'=>0),
 array('owner'=>123,'expires_at_epoch'=>time()+900)
) as $bad){
 $GLOBALS['_opts'][$option]=$bad;
 $status=$lease::status($option);
 check($status['state']==='INVALID_LEASE_REVIEW_REQUIRED'&&$status['active']===null,'malformed state');
 check(is_wp_error($lease::refresh($option,900,'fixture-owner')),'malformed heartbeat rejected');
 check(is_wp_error($lease::acquire($option,900)),'malformed acquisition rejected');
 check($lease::release($option,'fixture-owner')['state']==='UNQUALIFIED_RECORD','malformed release rejected');
 check($GLOBALS['_opts'][$option]===$bad,'malformed record unchanged');
}
$expired=array('owner'=>'expired-owner','expires_at_epoch'=>time()-5);
$GLOBALS['_opts'][$option]=$expired;
$status=$lease::status($option);
check($status['state']==='EXPIRED'&&$status['active']===false&&!isset($status['owner']),'expired status without owner');
check(is_wp_error($lease::refresh($option,900,'expired-owner')),'expired renewal denied');
$owner=$lease::acquire($option,900);
check(is_string($owner)&&$owner!=='expired-owner','expired lease reclaim');
$status=$lease::status($option);
check($status['state']==='ACTIVE'&&$status['active']===true&&!isset($status['owner']),'active status without owner');
check(is_wp_error($lease::acquire($option,900)),'active acquisition denied');
$foreign=$lease::release($option,'expired-owner');
check($foreign['state']==='FOREIGN_GENERATION_PRESERVED','foreign release reported incorrectly');
$GLOBALS['_delete_failure']=true;
$failed=$lease::release($option,$owner);
check($failed['state']==='LEASE_RELEASE_UNVERIFIED'&&!$failed['cas_delete_reported'],'failed CAS reported as successful');
check($lease::status($option)['state']==='ACTIVE','failed CAS removed active lease');
unset($GLOBALS['_delete_failure']);
check($lease::status($option)['state']==='ACTIVE','old owner cannot release current lease');
$lease::release($option,$owner);
check($lease::status($option)['state']==='IDLE','exact owner release');
check($lease::release($option,$owner)['state']==='NO_LEASE_RECORD_OBSERVED','absence is not deletion proof');
check($lease::release($option,'')['state']==='LEASE_RELEASE_UNVERIFIED','empty token rejected');
// The canonical diagnostic must preserve the old status contract and never mix records.
$observed=array('owner'=>'fixture-owner','expires_at_epoch'=>time()+300,'acquired_at'=>'first-acquired','heartbeat_at'=>'first-heartbeat');
$GLOBALS['_opts'][$option]=$observed;
$plain=$lease::status($option);
check(array_keys($plain)===array('state','active','expires_at_epoch','read_only'),'default lease status shape changed');
$diagnostic=$lease::status($option,true);
check($diagnostic===$plain+array('acquired_at'=>'first-acquired','heartbeat_at'=>'first-heartbeat'),'typed diagnostic fields lost');
$malformed=$observed;$malformed['acquired_at']=array();$malformed['heartbeat_at']=new stdClass();
$GLOBALS['_opts'][$option]=$malformed;
$diagnostic=$lease::status($option,true);
check($diagnostic['state']==='ACTIVE'&&$diagnostic['acquired_at']===''&&$diagnostic['heartbeat_at']==='','malformed diagnostic fields projected');
check($GLOBALS['_opts'][$option]===$malformed,'status changed stored lease');
$malformed['expires_at_epoch']='invalid';$GLOBALS['_opts'][$option]=$malformed;
check($lease::status($option,true)===array('state'=>'INVALID_LEASE_REVIEW_REQUIRED','active'=>null,'read_only'=>true),'invalid diagnostic lease shape changed');
unset($GLOBALS['_opts'][$option]);
check($lease::status($option,true)===array('state'=>'IDLE','active'=>false,'read_only'=>true),'idle diagnostic lease shape changed');
// Durable facade retains the exact receipt shape and validation error semantics.
function absint($value){return abs((int)$value);}
require_once __DIR__.'/../includes/class-mad4b-scp-durable-db-boundary.php';
$work='AAAAAAAA-AAAA-4AAA-8AAA-AAAAAAAAAAAA'; $type='content_job'; $aggregate=' job-1 '; $worker=' worker-a ';
check(true===MAD4B_SCP_Durable_DB_Boundary::validate_lease_identity($work,$type,$aggregate,$worker,1),'lease validation');
check($work==='aaaaaaaa-aaaa-4aaa-8aaa-aaaaaaaaaaaa' && $type==='content_job','lease normalization');
check($aggregate==='job-1' && $worker==='worker-a','lease identity trimming');
$row=array('work_id'=>$work,'aggregate_type'=>$type,'aggregate_id'=>$aggregate,'worker_id'=>$worker,'lease_epoch'=>'2','expected_aggregate_revision'=>'3','acquired_at'=>'a','heartbeat_at'=>'b','expires_at'=>'c','status'=>'active','reconciliation_ref'=>'ref');
$receipt=MAD4B_SCP_Durable_DB_Boundary::lease_receipt_from_row($row,'mad4b.execution-plane.v1');
check($receipt===array('contract'=>'mad4b.execution-plane.v1','work_id'=>$work,'aggregate_type'=>$type,'aggregate_id'=>$aggregate,'worker_id'=>$worker,'lease_epoch'=>2,'expected_aggregate_revision'=>3,'acquired_at'=>'a','heartbeat_at'=>'b','expires_at'=>'c','status'=>'active','reconciliation_ref'=>'ref'),'lease readback projection');
check(is_wp_error(MAD4B_SCP_Durable_DB_Boundary::lease_receipt_from_row(null,'mad4b.execution-plane.v1')),'missing lease denied');
$work='invalid';check(is_wp_error(MAD4B_SCP_Durable_DB_Boundary::validate_lease_identity($work,$type,$aggregate,$worker,1)),'invalid identity denied');
echo "mad4b.maintainability-domain-service-decomposition.v1: PASS\n";
