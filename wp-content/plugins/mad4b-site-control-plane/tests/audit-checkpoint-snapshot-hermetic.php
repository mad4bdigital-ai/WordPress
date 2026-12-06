<?php
/** Actual Audit and Audit Integrity classes with an isolated SQL read fixture. */
define('ABSPATH', __DIR__.'/');
define('ARRAY_A', 'ARRAY_A');
define('MAD4B_SCP_DIR', dirname(__DIR__).'/');
function wp_json_encode($value,$flags=0){return json_encode($value,$flags);}
function get_option($key,$default=false){return $default;}
function absint($value){return abs((int)$value);}
function sanitize_key($value){return strtolower(preg_replace('/[^a-zA-Z0-9_-]/','',$value));}
class WP_Error {public function __construct(...$args){}}
function is_wp_error($value){return $value instanceof WP_Error;}
function add_filter($hook,$callback,$priority=10,$accepted_args=1){return true;}
class MAD4B_SCP_Schema {
 public static function tables(){return ['audit_events'=>'fixture_events','audit_heads'=>'fixture_heads'];}
}
class AuditSnapshotFixtureDB {
 public $last_error='',$snapshot=null,$snapshot_error=false,$rows=[],$advance=null;
 public function prepare($sql,...$args){return [$sql,$args];}
 public function esc_like($value){return addcslashes($value,'_%');}
 public function get_var($query){$this->last_error='';return $query[1][0];}
 public function get_row($query,$format){
  $this->last_error='';
  if(strpos($query[0],'SHOW TABLE STATUS')===0)return ['Engine'=>'InnoDB'];
  if($this->snapshot_error)$this->last_error='fixture snapshot failure';
  return $this->snapshot;
 }
 public function get_results($query,$format){
  $this->last_error='';
  if(strpos($query[0],'summary_json LIKE')!==false){
   $observed=array_reverse($this->rows);
   if($this->advance!==null){[$this->snapshot,$this->rows]=$this->advance;$this->advance=null;}
   return $observed;
  }
  return $this->rows;
 }
}
require MAD4B_SCP_DIR.'includes/class-mad4b-scp-audit.php';
$wpdb=new AuditSnapshotFixtureDB();
function check_snapshot($condition,$name){if(!$condition)throw new RuntimeException($name);}
$anchor=MAD4B_SCP_Audit_Integrity::legacy_snapshot()['anchor_sha256'];
$empty=['head_sequence'=>null,'head_entry_hash'=>null,'legacy_anchor_sha256'=>null,'legacy_chain_valid'=>null,'event_count'=>'0','last_sequence'=>null,'last_entry_hash'=>null];
$wpdb->snapshot=$empty;
check_snapshot(MAD4B_SCP_Audit::storage_status()['ready']===true,'Valid uninitialized chain');
$wpdb->snapshot=null;
check_snapshot(MAD4B_SCP_Audit::storage_status()['ready']===false,'Missing SQL row');
$wpdb->snapshot=[];
check_snapshot(MAD4B_SCP_Audit::storage_status()['ready']===false,'Empty SQL row');
$wpdb->snapshot=$empty;unset($wpdb->snapshot['last_sequence']);
check_snapshot(MAD4B_SCP_Audit::storage_status()['ready']===false,'Partial SQL row');
$wpdb->snapshot=$empty;$wpdb->snapshot_error=true;
check_snapshot(MAD4B_SCP_Audit::storage_status()['ready']===false,'SQL error with apparent row');
$wpdb->snapshot_error=false;$wpdb->snapshot['event_count']=null;
check_snapshot(MAD4B_SCP_Audit::storage_status()['ready']===false,'Missing event count');
$wpdb->snapshot=$empty;$wpdb->snapshot['event_count']='-1';
check_snapshot(MAD4B_SCP_Audit::storage_status()['ready']===false,'Negative event count');
$wpdb->snapshot=$empty;$wpdb->snapshot['event_count']='1';
check_snapshot(MAD4B_SCP_Audit::storage_status()['ready']===false,'Orphan events');
function audit_fixture_row($sequence,$previous,$attempt){
 $row=['chain_name'=>'primary','sequence'=>$sequence,'event_id'=>'event-'.$sequence,'occurred_at'=>'2026-12-03 00:00:00','request_id'=>'fixture','user_id'=>1,'ability'=>'mad4b/authorization:fixture','status'=>'completed','summary_json'=>json_encode(['execution_attempt_sha256'=>$attempt,'reason_code'=>'unified_execution_receipt_committed']),'previous_hash'=>$previous,'entry_hash'=>''];
 $row['entry_hash']=MAD4B_SCP_Audit_Integrity::entry_hash(MAD4B_SCP_Audit_Integrity::row_to_entry($row));
 return $row;
}
function audit_fixture_head($row,$anchor){return ['head_sequence'=>$row['sequence'],'head_entry_hash'=>$row['entry_hash'],'legacy_anchor_sha256'=>$anchor,'legacy_chain_valid'=>1,'event_count'=>$row['sequence'],'last_sequence'=>$row['sequence'],'last_entry_hash'=>$row['entry_hash']];}
$attempt=str_repeat('a',64);
$first=audit_fixture_row(1,$anchor,$attempt);
$second=audit_fixture_row(2,$first['entry_hash'],str_repeat('b',64));
$wpdb->rows=[$first];$wpdb->snapshot=audit_fixture_head($first,$anchor);
$lookup=MAD4B_SCP_Audit::execution_checkpoint_events($attempt,50);
check_snapshot(!is_wp_error($lookup)&&$lookup['chain_valid']===true&&$lookup['head_consistent']===true&&$lookup['count']===1,'Stable lookup');
$wpdb->advance=[audit_fixture_head($second,$anchor),[$first,$second]];
$lookup=MAD4B_SCP_Audit::execution_checkpoint_events($attempt,50);
check_snapshot(!is_wp_error($lookup)&&$lookup['chain_valid']===true&&$lookup['head_consistent']===false&&$lookup['count']===1,'Concurrent append must invalidate lookup head');
echo "PASS audit checkpoint snapshot; 10 cases\n";
