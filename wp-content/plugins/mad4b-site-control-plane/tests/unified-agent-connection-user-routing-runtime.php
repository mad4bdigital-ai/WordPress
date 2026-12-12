<?php
define('ABSPATH',__DIR__);
function absint($v){return abs((int)$v);}
require dirname(__DIR__).'/includes/class-mad4b-scp-unified-agent-connection.php';
$c=MAD4B_SCP_Unified_Agent_Connection::class;
$seen=[];
foreach(['local','development','staging','production'] as $env){
 foreach([7,8] as $uid){
  $slug=$c::new_connection_slug($uid,$env,true,'chatgpt-governed-write');
  if($slug!=="mad4b-connection-user-$uid-$env"||isset($seen[$slug]))throw new RuntimeException('delegated identity collision');
  $seen[$slug]=true;
 }
}
if($c::new_connection_slug(7,'production',false,'canonical')!=='canonical'||$c::new_connection_slug(7,'production',false,'')!=='chatgpt-governed-write-u7')throw new RuntimeException('independent compatibility');
if($c::new_connection_slug(0,'production',true,'canonical')!==''||$c::new_connection_slug(7,'unknown',true,'canonical')!=='')throw new RuntimeException('invalid identity admitted');
echo "PASS 12 connection routing cases".PHP_EOL;
$n=0;
foreach(['local','development','staging','production'] as $env){
 $agent=['wp_user_id'=>7,'environment'=>$env];
 foreach([
 [$agent,7,$env,true,true],
 [$agent,8,$env,true,false],
 [array_replace($agent,['wp_user_id'=>0]),7,$env,true,false],
 [array_replace($agent,['environment'=>'all']),7,$env,true,false],
 [$agent,7,'foreign',true,false],
 [array_replace($agent,['wp_user_id'=>0]),7,$env,false,true],
 [$agent,8,$env,false,false],
 [null,7,$env,true,false],
 [$agent,0,$env,true,false],
 ] as [$row,$uid,$site,$delegated,$expected]){
  if($c::connection_agent_selectable($row,$uid,$site,$delegated)!==$expected)throw new RuntimeException('connection selection mismatch');
  ++$n;
 }
}
echo "PASS $n connection selection parity cases".PHP_EOL;

// Exercise the actual user-scoped read path, not just its helper predicate.
define('ARRAY_A','ARRAY_A');
function current_user_can($cap){return $cap==='manage_options' && $GLOBALS['admin'];}
function get_current_user_id(){return $GLOBALS['uid'];}
function sanitize_title($s){return $s;}
function sanitize_key($s){return $s;}
class MAD4B_SCP_Policy {
 static function can_connect_user($id){return $GLOBALS['connect'] && $id>0;}
}
class MAD4B_SCP_Schema {
 static function is_ready(){return $GLOBALS['schema'];}
 static function tables(){return ['agents'=>'fixture_agents'];}
}
class MAD4B_SCP_Site_Profile {static function agent_slug(){return 'canonical';}}
class MAD4B_SCP_Environment {static function effective(){return $GLOBALS['env'];}}
class MAD4B_SCP_Delegation_Mode {
 const DELEGATED='delegated';
 static function selected_mode(){return $GLOBALS['mode'];}
}
class AgentReadFixture {
 public $calls=0;
 public $args=[];
 public $rows=[];
 function prepare($sql,...$args){
  if(strpos($sql,'SELECT public_id')===false || strpos($sql,'wp_user_id = %d')===false
    || strpos($sql,'slug = %s')===false || strpos($sql,'LIMIT 30')===false)
    throw new RuntimeException('expected bounded prepared selection');
  $this->args=$args;
  return $sql;
 }
 function get_results($sql,$format){$this->calls++;return $this->rows;}
}
$wpdb=new AgentReadFixture();
$GLOBALS['admin']=$GLOBALS['connect']=$GLOBALS['schema']=true;
$GLOBALS['uid']=7;
$GLOBALS['mode']='delegated';
foreach(['local','development','staging','production'] as $env){
 $GLOBALS['env']=$env;
 $wpdb->rows=[
  ['public_id'=>'mine','wp_user_id'=>7,'environment'=>$env,'slug'=>'mine'],
  ['public_id'=>'other','wp_user_id'=>8,'environment'=>$env,'slug'=>'other'],
  ['public_id'=>'orphan','wp_user_id'=>0,'environment'=>$env,'slug'=>'canonical'],
  ['public_id'=>'foreign','wp_user_id'=>7,'environment'=>'all','slug'=>'foreign'],
 ];
 if(array_column($c::available_agents(),'public_id')!==['mine'] || $wpdb->args!==[7,'canonical'])
  throw new RuntimeException('delegated list not bound to current user and environment');
}
foreach(['admin','connect','schema'] as $k){
 $GLOBALS[$k]=false;$before=$wpdb->calls;
 if($c::available_agents()!==[]||$wpdb->calls!==$before)throw new RuntimeException('read before admission '.$k);
 $GLOBALS[$k]=true;
}
$GLOBALS['mode']='independent';
if(array_column($c::available_agents(),'public_id')!==['orphan','mine','foreign'])
 throw new RuntimeException('independent compatibility or canonical ordering changed');
$GLOBALS['mode']='delegated';$wpdb->rows=null;
if($c::available_agents()!==[])throw new RuntimeException('unavailable DB read not handled');
echo "PASS 9 direct available-agent read cases (isolated DB and user stubs)".PHP_EOL;
