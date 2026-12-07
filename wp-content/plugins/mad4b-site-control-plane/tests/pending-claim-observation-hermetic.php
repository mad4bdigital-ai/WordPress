<?php
// Isolated source fixture; no WordPress bootstrap, network or database connection.
define('ABSPATH',__DIR__.'/');
define('ARRAY_A','ARRAY_A');
class WP_Error {private $code;public function __construct($code,$message=''){$this->code=$code;}public function get_error_code(){return $this->code;}}
function is_wp_error($value){return $value instanceof WP_Error;}
function current_user_can($cap){return $cap==='manage_options' && $GLOBALS['admin'];}
class MAD4B_SCP_Database_Transaction_Guard {
 public static $calls=0,$deny_at=0,$storage=true;
 public static function assert_no_external_transaction(){return ++self::$calls===self::$deny_at?new WP_Error('external_transaction'):true;}
 public static function assert_storage($keys,$refresh){return self::$storage&&$keys===['idempotency']&&$refresh===true?['ready'=>true]:new WP_Error('storage');}
}
class MAD4B_SCP_Database_Topology {
 public static $ready=true,$same=true;
 public static function assert_write_ready($refresh){return self::$ready?['connection'=>'fixture']:new WP_Error('writer');}
 public static function assert_same_writer($expected){return self::$same&&$expected===['connection'=>'fixture']?$expected:new WP_Error('writer_changed');}
}
class MAD4B_SCP_Schema {public static function tables(){return ['idempotency'=>'fixture_idempotency'];}}
class MAD4B_SCP_Database_Failure_Semantics {}
class MAD4B_SCP_Provider_Postcondition_Profile {}
class MAD4B_SCP_Durable_DB_Boundary {}
class PendingFixtureDB {
 public $last_error='', $pages=[], $reads=0;
 public function prepare($sql,...$args){if(strpos($sql,'SELECT id,scope_key')!==0||strpos($sql,'LIMIT 2')===false||count($args)!==2)throw new RuntimeException('unexpected SQL');return [$sql,$args];}
 public function get_results($prepared,$mode){++$this->reads;return array_shift($this->pages);}
 public function query($sql){throw new RuntimeException('observation attempted mutation');}
}
require dirname(__DIR__).'/includes/class-mad4b-scp-durable-execution.php';
$scope=str_repeat('a',64);$request=str_repeat('b',64);$key='fixture-pending';$epoch=2;
$row=['id'=>'1','scope_key'=>$scope,'idempotency_key'=>$key,'request_sha256'=>$request,'claim_epoch'=>'2','status'=>'pending','result_sha256'=>'','reconciliation_ref'=>'','expires_at'=>'2026-12-04 00:00:00','updated_at'=>'2026-12-03 00:00:00','result_bytes'=>null,'result_json'=>null];
function reset_pending($pages){$GLOBALS['admin']=true;$GLOBALS['wpdb']=new PendingFixtureDB();$GLOBALS['wpdb']->pages=$pages;MAD4B_SCP_Database_Transaction_Guard::$calls=0;MAD4B_SCP_Database_Transaction_Guard::$deny_at=0;MAD4B_SCP_Database_Transaction_Guard::$storage=true;MAD4B_SCP_Database_Topology::$ready=true;MAD4B_SCP_Database_Topology::$same=true;}
function ck($v,$label){if(!$v)throw new RuntimeException($label);echo 'PASS '.$label.PHP_EOL;}
$read=static function()use($scope,$key,$request,$epoch){return MAD4B_SCP_Durable_Execution::observe_pending_claim($scope,$key,$request,$epoch);};
$held=static function($r){return $r['state']==='PENDING_CLAIM_UNAVAILABLE'&&$r['authorizing']===false&&$r['execution_ready']===false&&!isset($r['claim_row_sha256']);};
reset_pending([[$row],[$row]]);$r=$read();ck($r['state']==='PENDING_CLAIM_OBSERVED'&&$r['claim_row_sha256']===hash('sha256',serialize($row))&&$r['authorizing']===false&&$r['execution_ready']===false&&$wpdb->reads===2,'stable exact pending evidence');
reset_pending([[$row]]);$GLOBALS['admin']=false;ck($held($read())&&$wpdb->reads===0,'actor denied before read');
reset_pending([[$row]]);ck($held(MAD4B_SCP_Durable_Execution::observe_pending_claim('bad',$key,$request,$epoch))&&$wpdb->reads===0,'invalid identity denied before read');
reset_pending([[$row]]);MAD4B_SCP_Database_Transaction_Guard::$deny_at=1;ck($held($read())&&$wpdb->reads===0,'external transaction denied');
reset_pending([[$row]]);MAD4B_SCP_Database_Topology::$ready=false;ck($held($read())&&$wpdb->reads===0,'writer unavailable');
reset_pending([[$row]]);MAD4B_SCP_Database_Transaction_Guard::$storage=false;ck($held($read())&&$wpdb->reads===0,'storage unavailable');
reset_pending([[$row,$row]]);ck($held($read()),'ambiguous duplicate claim');
foreach(['request_sha256'=>str_repeat('c',64),'scope_key'=>str_repeat('c',64),'idempotency_key'=>'other','claim_epoch'=>'3','status'=>'completed','result_sha256'=>str_repeat('d',64),'result_bytes'=>262145] as $field=>$value){$bad=$row;$bad[$field]=$value;reset_pending([[$bad]]);ck($held($read()),'reject '.$field.' mismatch');}
$bad=$row;$bad['result_json']='{}';$bad['result_bytes']=2;$bad['result_sha256']=str_repeat('d',64);reset_pending([[$bad]]);ck($held($read()),'reject corrupt stored result digest');
$bad=$row;$bad['updated_at']='2026-12-03 00:00:01';reset_pending([[$row],[$bad]]);ck($held($read()),'reject second-read row drift');
reset_pending([[$row],[$row]]);MAD4B_SCP_Database_Topology::$same=false;ck($held($read()),'reject writer drift');
reset_pending([[$row],[$row]]);MAD4B_SCP_Database_Transaction_Guard::$deny_at=2;ck($held($read()),'reject transaction drift after observation');
reset_pending([[$row]]);$wpdb->last_error='fixture';ck($held($read()),'read error remains unavailable');
echo "PENDING_CLAIM_OBSERVATION: PASS\n";
