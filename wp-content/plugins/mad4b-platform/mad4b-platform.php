<?php
/**
 * Plugin Name: MAD4B Platform
 * Description: Shared platform services and tenant presentation components; central administration remains separately scoped.
 * Version: 0.2.36
 * Requires PHP: 8.0
 */
defined('ABSPATH')||exit;
// Runtime modules are loaded early from the one MU bootstrap, in original
// order, to preserve authority and inter-module dependencies. This plugin
// supplies the inventory/Settings surface and the native presentation owners below.
final class MAD4B_Platform_Modules_V1 {
 public const VERSION='0.2.36';
 public static function installed():bool {return true;}
}

/**
 * Provider-neutral discovery of durable event infrastructure.
 * Discovery never writes, dispatches, or grants authority.
 */
final class MAD4B_Platform_Event_Registry_V1 {
 public static function providers():array {
  $entries=apply_filters('mad4b/platform/event_storage_providers',[]);
  if(!is_array($entries))return [];
  $out=[];$conflicts=[];
  foreach($entries as $entry){
   if(!is_array($entry)||!isset($entry['id'],$entry['owner'])
    ||!is_string($entry['id'])||!is_string($entry['owner'])
    ||!preg_match('/^[a-z][a-z0-9_-]{1,63}$/D',$entry['id']))continue;
   $id=$entry['id'];
   if(isset($out[$id])||isset($conflicts[$id])){
    unset($out[$id]);$conflicts[$id]=true;continue;
   }
   $out[$id]=['id'=>$id,'owner'=>$entry['owner'],
    'append_only'=>($entry['append_only']??false)===true,
    'join_transaction'=>($entry['join_transaction']??false)===true,
    'publish'=>($entry['publish']??false)===true,
    'idempotent'=>($entry['idempotent']??false)===true,
    'ready'=>($entry['ready']??false)===true];
  }
  ksort($out,SORT_STRING);
  return array_values($out);
 }
 /** Select only a uniquely qualified provider; never silently switch stores. */
 public static function select(array $required=[],?string $providerId=null){
  $allowed=['append_only','join_transaction','publish','idempotent'];
  foreach($required as $capability){
   if(!is_string($capability)||!in_array($capability,$allowed,true))
    return new WP_Error('mad4b_event_capability_unknown','Unknown event storage capability.');
  }
  $matches=[];
  foreach(self::providers() as $provider){
   if(!$provider['ready']||($providerId!==null&&$provider['id']!==$providerId))continue;
   foreach($required as $capability){
    if(!$provider[$capability])continue 2;
   }
   $matches[]=$provider;
  }
  if(count($matches)!==1)return new WP_Error(
   $matches?'mad4b_event_provider_ambiguous':'mad4b_event_provider_unavailable',
   $matches?'Select an explicit event storage provider.':'No qualified event storage provider is available.'
  );
  return $matches[0];
 }
}


/** Validate the shared event envelope without granting publishing authority. */
final class MAD4B_Platform_Event_Contract_V1 {
 public const CONTRACT='mad4b.event.v1';
 public static function validate(array $event){
  foreach(['event_id','type','producer','subject_id','idempotency_key'] as $key){
   if(!isset($event[$key])||!is_string($event[$key])||trim($event[$key])!==$event[$key]||$event[$key]===''||strlen($event[$key])>191)
    return new WP_Error('mad4b_event_invalid_identity','Invalid event identity.', ['field'=>$key]);
  }
  if(($event['contract']??null)!==self::CONTRACT
   ||!preg_match('/^[a-z][a-z0-9_-]*(?:\.[a-z][a-z0-9_-]*)+$/D',$event['type'])
   ||!isset($event['schema_version'])||!is_int($event['schema_version'])||$event['schema_version']<1
   ||!isset($event['payload'])||!is_array($event['payload']))
   return new WP_Error('mad4b_event_invalid_contract','Invalid event envelope.');
  $json=wp_json_encode($event);
  if(!is_string($json)||strlen($json)>65536)
   return new WP_Error('mad4b_event_payload_invalid','Event envelope exceeds encoding or size limits.');
  return true;
 }
}

/** Inspect the current database session; never start or terminate a transaction. */
final class MAD4B_Platform_Event_Transaction_V1 {
 public static function verify(bool $join){
  global $wpdb;
  $state=$wpdb->get_var('SELECT @@in_transaction');
  if($wpdb->last_error||!in_array($state,[0,1,'0','1'],true))
   return new WP_Error('mad4b_event_transaction_unknown','Cannot establish database transaction state.');
  if(((int)$state===1)!==$join)
   return new WP_Error('mad4b_event_transaction_mismatch','Requested publishing mode does not match the database transaction.');
  return true;
 }
}

/** Internal publishing boundary. Producers retain authorization responsibility. */
final class MAD4B_Platform_Event_Publisher_V1 {
 public static function publish(array $event,string $providerId,bool $joinTransaction){
  $valid=MAD4B_Platform_Event_Contract_V1::validate($event);
  if(is_wp_error($valid))return $valid;
  $required=['append_only','publish','idempotent'];
  if($joinTransaction)$required[]='join_transaction';
  $provider=MAD4B_Platform_Event_Registry_V1::select($required,$providerId);
  if(is_wp_error($provider))return $provider;
  $handler=apply_filters('mad4b/platform/event_publisher/'.$provider['id'],null);
  if(!is_callable($handler))return new WP_Error('mad4b_event_publisher_missing','Qualified provider has no publisher.');
  $transaction=MAD4B_Platform_Event_Transaction_V1::verify($joinTransaction);
  if(is_wp_error($transaction))return $transaction;
  // Do not retry or fall back after an uncertain write.
  return $handler($event,$joinTransaction);
 }
}

/** Discover subscriptions without executing consumers or granting authority. */
final class MAD4B_Platform_Event_Consumers_V1 {
 public static function discover(string $type):array {
  if(!preg_match('/^[a-z][a-z0-9_-]*(?:\.[a-z][a-z0-9_-]*)+$/D',$type))return [];
  $entries=apply_filters('mad4b/platform/event_consumers',[]);
  if(!is_array($entries))return [];
  $out=[];$seen=[];
  foreach($entries as $entry){
   if(!is_array($entry)||!isset($entry['id'],$entry['owner'],$entry['types'])
    ||!is_string($entry['id'])||!preg_match('/^[a-z][a-z0-9_-]{1,127}$/D',$entry['id'])
    ||!is_string($entry['owner'])||trim($entry['owner'])===''
    ||!is_array($entry['types']))continue;
   $id=$entry['id'];
   if(isset($seen[$id])){unset($out[$id]);continue;}
   $seen[$id]=true;
   if(!in_array($type,$entry['types'],true))continue;
   $out[$id]=['id'=>$id,'owner'=>$entry['owner'],'type'=>$type,
    'ready'=>($entry['ready']??false)===true];
  }
  ksort($out,SORT_STRING);
  return array_values($out);
 }
}

/** Shared delivery transition policy; persistence must enforce the same predicates atomically. */
final class MAD4B_Platform_Event_Delivery_V1 {
 public static function transition(array $row,string $operation,string $worker,int $fence,int $now,int $delay=30){
  if($worker===''||strlen($worker)>128||$fence<0||$now<0||$delay<1||$delay>86400||$now>PHP_INT_MAX-$delay)
   return new WP_Error('mad4b_delivery_invalid_context','Invalid delivery context.');
  foreach(['fence','lease_until','attempts','next_attempt'] as $key){
   if(!isset($row[$key])||!is_int($row[$key])||$row[$key]<0)
    return new WP_Error('mad4b_delivery_invalid_state','Invalid delivery state.');
  }
  $state=$row['state']??null;
  $expired=$row['lease_until']<=$now;
  $owned=($row['owner']??null)===$worker&&$row['fence']===$fence&&!$expired;
  $next=$row;
  if($operation==='claim'&&(($state==='pending'&&$row['next_attempt']<=$now)||($state==='leased'&&$expired))){
   if($row['fence']===PHP_INT_MAX||$row['attempts']===PHP_INT_MAX)return new WP_Error('mad4b_delivery_counter_exhausted','Delivery counter exhausted.');
   $next['state']='leased';$next['owner']=$worker;$next['fence']++;$next['attempts']++;$next['lease_until']=$now+$delay;
  }elseif($operation==='enter'&&$state==='leased'&&$owned){
   $next['state']='entered';
  }elseif($operation==='reconcile'&&in_array($state,['entered','reconciling'],true)&&$expired){
   if($row['fence']===PHP_INT_MAX)return new WP_Error('mad4b_delivery_counter_exhausted','Delivery counter exhausted.');
   $next['state']='reconciling';$next['owner']=$worker;$next['fence']++;$next['lease_until']=$now+$delay;
  }elseif($operation==='confirm'&&in_array($state,['entered','reconciling'],true)&&$owned){
   $next['state']='confirmed';$next['lease_until']=0;
  }elseif($operation==='retry'&&$state==='leased'&&$owned){
   $next['state']='pending';$next['owner']='';$next['lease_until']=0;$next['next_attempt']=$now+$delay;
  }else return new WP_Error('mad4b_delivery_transition_denied','Delivery transition is not eligible.');
  return ['expected'=>$row,'next'=>$next,'requires_atomic_compare_and_swap'=>true,'effect_verified'=>false];
 }
}

/** Provider-owned persistence boundary. No implicit retries or dispatch. */
interface MAD4B_Platform_Event_Delivery_Store_V1 {
 public function read(string $deliveryId);
 /** Return true only for one durably applied atomic transition, false for conflict, or WP_Error for failure/uncertainty. */
 public function compare_and_swap(string $deliveryId,array $expected,array $next);
}

final class MAD4B_Platform_Event_Delivery_Coordinator_V1 {
 public static function advance(MAD4B_Platform_Event_Delivery_Store_V1 $store,string $deliveryId,string $operation,string $worker,int $fence,int $now,int $delay=30){
  if($deliveryId===''||strlen($deliveryId)>191)return new WP_Error('mad4b_delivery_invalid_id','Invalid delivery identity.');
  $transaction=MAD4B_Platform_Event_Transaction_V1::verify(false);
  if(is_wp_error($transaction))return $transaction;
  $row=$store->read($deliveryId);
  if(is_wp_error($row))return $row;
  if(!is_array($row))return new WP_Error('mad4b_delivery_missing','Delivery record unavailable.');
  $transition=MAD4B_Platform_Event_Delivery_V1::transition($row,$operation,$worker,$fence,$now,$delay);
  if(is_wp_error($transition))return $transition;
  $result=$store->compare_and_swap($deliveryId,$transition['expected'],$transition['next']);
  if(is_wp_error($result))return $result;
  if($result!==true)return new WP_Error($result===false?'mad4b_delivery_conflict':'mad4b_delivery_outcome_unknown','Delivery transition not confirmed.');
  return ['delivery_id'=>$deliveryId,'state'=>$transition['next']['state'],'fence'=>$transition['next']['fence'],'effect_verified'=>false];
 }
}

/** SQL adapter for an explicitly provisioned, provider-owned delivery table.
 * Provisioning and topology qualification remain the owner's responsibility.
 */
final class MAD4B_Platform_Event_SQL_Store_V1 implements MAD4B_Platform_Event_Delivery_Store_V1 {
 private $db;
 private string $table;
 private const FIELDS=['state','owner','fence','lease_until','attempts','next_attempt'];
 public function __construct(string $table){
  global $wpdb;
  if(!preg_match('/^[A-Za-z0-9_]{1,64}$/D',$table)||strpos($table,$wpdb->prefix)!==0)
   throw new InvalidArgumentException('Invalid delivery table.');
  $this->db=$wpdb;$this->table=$table;
 }
 public function qualify_storage(){
  $db=$this->db;
  if($db!==$GLOBALS['wpdb'])return new WP_Error('mad4b_delivery_connection_changed','Database adapter changed.');
  $session=$db->get_row('SELECT @@autocommit AS autocommit, @@in_transaction AS in_transaction',ARRAY_A);
  if($db->last_error||!is_array($session)||(string)$session['autocommit']!=='1'||(string)$session['in_transaction']!=='0')
   return new WP_Error('mad4b_delivery_session_unqualified','Autocommit session required.');
  $engine=$db->get_var($db->prepare('SELECT ENGINE FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=%s',$this->table));
  if($db->last_error||strcasecmp((string)$engine,'InnoDB')!==0)
   return new WP_Error('mad4b_delivery_engine_unqualified','InnoDB delivery table required.');
  $indexes=$db->get_results($db->prepare('SELECT INDEX_NAME, NON_UNIQUE, SEQ_IN_INDEX, COLUMN_NAME, SUB_PART FROM information_schema.STATISTICS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=%s',$this->table),ARRAY_A);
  if($db->last_error||!is_array($indexes))return new WP_Error('mad4b_delivery_index_unknown','Cannot inspect delivery indexes.');
  $groups=[];
  foreach($indexes as $index)$groups[$index['INDEX_NAME']][]=$index;
  foreach($groups as $group){
   if(count($group)===1&&(string)$group[0]['NON_UNIQUE']==='0'&&(string)$group[0]['SEQ_IN_INDEX']==='1'&&$group[0]['COLUMN_NAME']==='delivery_id'&&$group[0]['SUB_PART']===null)return true;
  }
  return new WP_Error('mad4b_delivery_identity_unqualified','Full unique delivery identity required.');
 }
 public function read(string $deliveryId){
  $row=$this->db->get_row($this->db->prepare("SELECT state,owner,fence,lease_until,attempts,next_attempt FROM `{$this->table}` WHERE delivery_id=%s",$deliveryId),ARRAY_A);
  if($this->db->last_error)return new WP_Error('mad4b_delivery_read_failed','Delivery read failed.');
  if(!$row)return null;
  foreach(['fence','lease_until','attempts','next_attempt'] as $key){
   $v=filter_var($row[$key],FILTER_VALIDATE_INT,['options'=>['min_range'=>0]]);
   if($v===false)return new WP_Error('mad4b_delivery_invalid_counter','Invalid persisted counter.');
   $row[$key]=$v;
  }
  return $row;
 }
 public function compare_and_swap(string $deliveryId,array $expected,array $next){
  $tx=MAD4B_Platform_Event_Transaction_V1::verify(false);
  if(is_wp_error($tx))return $tx;
  $qualified=$this->qualify_storage();
  if(is_wp_error($qualified))return $qualified;
  $set=[];$where=[];$values=[];$prior=[];
  foreach(self::FIELDS as $key){
   $numeric=!in_array($key,['state','owner'],true);
   foreach([$expected,$next] as $row){
    if(!isset($row[$key])||($numeric?(!is_int($row[$key])||$row[$key]<0):!is_string($row[$key])))
     return new WP_Error('mad4b_delivery_invalid_state','Invalid CAS state.');
   }
   $format=$numeric?'%d':'%s';
   $set[]="`$key`=$format";$where[]=$numeric?"`$key`=$format":"BINARY `$key`=BINARY $format";
   $values[]=$next[$key];$prior[]=$expected[$key];
  }
  $sql="UPDATE `{$this->table}` SET ".implode(',',$set)." WHERE BINARY delivery_id=BINARY %s AND ".implode(' AND ',$where);
  $count=$this->db->query($this->db->prepare($sql,array_merge($values,[$deliveryId],$prior)));
  if($count===1)return true;
  if($count===0)return false;
  return new WP_Error('mad4b_delivery_outcome_unknown','CAS outcome not confirmed.');
 }
}

/** Execute one explicitly routed delivery; scheduling and durable payload ownership stay with the provider. */
final class MAD4B_Platform_Event_Worker_V1 {
 public static function run(MAD4B_Platform_Event_Delivery_Store_V1 $store,string $deliveryId,string $worker,callable $deliver,callable $verify,int $lease=60){
  $claim=MAD4B_Platform_Event_Delivery_Coordinator_V1::advance($store,$deliveryId,'claim',$worker,0,time(),$lease);
  if(is_wp_error($claim))return $claim;
  $fence=$claim['fence'];
  $entry=MAD4B_Platform_Event_Delivery_Coordinator_V1::advance($store,$deliveryId,'enter',$worker,$fence,time(),$lease);
  if(is_wp_error($entry))return $entry;
  try{
   $result=$deliver($deliveryId,$fence);
   if(is_wp_error($result)||$verify($deliveryId,$fence,$result)!==true)
    return new WP_Error('mad4b_delivery_reconciliation_required','Delivery effect not independently confirmed.');
  }catch(Throwable $error){
   return new WP_Error('mad4b_delivery_reconciliation_required','Delivery outcome uncertain.');
  }
  $confirmed=MAD4B_Platform_Event_Delivery_Coordinator_V1::advance($store,$deliveryId,'confirm',$worker,$fence,time(),$lease);
  if(is_wp_error($confirmed))return $confirmed;
  $confirmed['effect_verified']=true;
  return $confirmed;
 }
}

/** Recover uncertain effects by readback only; never invoke the original consumer. */
final class MAD4B_Platform_Event_Recovery_V1 {
 public static function recover(MAD4B_Platform_Event_Delivery_Store_V1 $store,string $deliveryId,string $worker,callable $readback,int $lease=60){
  $claim=MAD4B_Platform_Event_Delivery_Coordinator_V1::advance($store,$deliveryId,'reconcile',$worker,0,time(),$lease);
  if(is_wp_error($claim))return $claim;
  $fence=$claim['fence'];
  try{
   $observed=$readback($deliveryId,$fence);
  }catch(Throwable $error){
   return new WP_Error('mad4b_delivery_readback_unknown','Recovery readback failed.');
  }
  if(is_wp_error($observed))return $observed;
  if($observed!==true)return new WP_Error('mad4b_delivery_effect_unresolved','Effect not proven; delivery remains in reconciliation.');
  $confirmed=MAD4B_Platform_Event_Delivery_Coordinator_V1::advance($store,$deliveryId,'confirm',$worker,$fence,time(),$lease);
  if(is_wp_error($confirmed))return $confirmed;
  $confirmed['effect_verified']=true;
  $confirmed['recovered']=true;
  return $confirmed;
 }
}

/** Stable producer-scoped identity and exact envelope fingerprint. */
final class MAD4B_Platform_Event_Idempotency_V1 {
 private static function canonical($value,int $depth=0){
  if($depth>64)throw new InvalidArgumentException('Event nesting exceeds limit.');
  if(is_array($value)){
   $list=$value===[]||array_keys($value)===range(0,count($value)-1);
   if(!$list)ksort($value,SORT_STRING);
   foreach($value as $key=>$item)$value[$key]=self::canonical($item,$depth+1);
   return $list?$value:(object)$value;
  }
  if(is_null($value)||is_bool($value)||is_int($value)||is_string($value)||(is_float($value)&&is_finite($value)))return $value;
  throw new InvalidArgumentException('Unsupported event value.');
 }

 public static function identity(array $event,string $consumer){
  $valid=MAD4B_Platform_Event_Contract_V1::validate($event);
  if(is_wp_error($valid))return $valid;
  if(!preg_match('/^[a-z][a-z0-9_-]{1,127}$/D',$consumer))
   return new WP_Error('mad4b_event_consumer_invalid','Invalid consumer identity.');
  $identity=wp_json_encode([$event['producer'],$event['idempotency_key'],$consumer]);
  try{
   $payload=json_encode(self::canonical($event),JSON_THROW_ON_ERROR|JSON_PRESERVE_ZERO_FRACTION|JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES);
  }catch(Throwable $error){
   return new WP_Error('mad4b_event_canonicalization_failed','Event cannot be canonically encoded.');
  }
  if(!is_string($identity)||!is_string($payload))return new WP_Error('mad4b_event_encoding_failed','Event encoding failed.');
  return ['delivery_id'=>hash('sha256',$identity),'payload_sha256'=>hash('sha256',$payload)];
 }
 public static function classify(array $identity,?array $persisted){
  if($persisted===null)return 'new';
  foreach(['delivery_id','payload_sha256'] as $key){
   if(!isset($identity[$key],$persisted[$key])||!is_string($identity[$key])||!is_string($persisted[$key])||!hash_equals($identity[$key],$persisted[$key]))
    return new WP_Error('mad4b_event_idempotency_conflict','Persisted delivery identity or envelope differs.');
  }
  return 'replay';
 }
}

/** Provider must atomically insert or return the existing immutable identity.
 * Joined admission is provisional until the caller commits.
 */
interface MAD4B_Platform_Event_Admission_Store_V1 {
 public function insert_or_read(array $identity,array $event,string $consumer,bool $joinTransaction);
}
final class MAD4B_Platform_Event_Admission_V1 {
 public static function admit(MAD4B_Platform_Event_Admission_Store_V1 $store,array $event,string $consumer,bool $joinTransaction){
  $identity=MAD4B_Platform_Event_Idempotency_V1::identity($event,$consumer);
  if(is_wp_error($identity))return $identity;
  $tx=MAD4B_Platform_Event_Transaction_V1::verify($joinTransaction);
  if(is_wp_error($tx))return $tx;
  $receipt=$store->insert_or_read($identity,$event,$consumer,$joinTransaction);
  if(is_wp_error($receipt))return $receipt;
  if(!is_array($receipt)||!isset($receipt['inserted'])||!is_bool($receipt['inserted']))
   return new WP_Error('mad4b_event_admission_unknown','Admission outcome not established.');
  $match=MAD4B_Platform_Event_Idempotency_V1::classify($identity,$receipt);
  if(is_wp_error($match))return $match;
  return array_merge($identity,['status'=>$receipt['inserted']?'inserted':'replay','commit_pending'=>$joinTransaction]);
 }
}

/** Native admission requires a provisioned InnoDB table with a primary delivery_id. */
final class MAD4B_Platform_Event_SQL_Admission_V1 implements MAD4B_Platform_Event_Admission_Store_V1 {
 private $db;
 private string $table;
 public function __construct(string $table){
  global $wpdb;
  if(!preg_match('/^[A-Za-z0-9_]{1,64}$/D',$table)||strpos($table,$wpdb->prefix)!==0)throw new InvalidArgumentException('Invalid event table.');
  $this->db=$wpdb;$this->table=$table;
 }
 public function insert_or_read(array $identity,array $event,string $consumer,bool $joinTransaction){
  $expected=MAD4B_Platform_Event_Idempotency_V1::identity($event,$consumer);
  if(is_wp_error($expected))return $expected;
  if($expected!==$identity)return new WP_Error('mad4b_event_identity_mismatch','Invalid admission identity.');
  if($this->db!==$GLOBALS['wpdb'])return new WP_Error('mad4b_event_connection_changed','Database connection changed.');
  $tx=MAD4B_Platform_Event_Transaction_V1::verify($joinTransaction);
  if(is_wp_error($tx))return $tx;
  $db=$this->db;$table=$this->table;
  $engine=$db->get_var($db->prepare('SELECT ENGINE FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=%s',$table));
  if($db->last_error||strcasecmp((string)$engine,'InnoDB')!==0)return new WP_Error('mad4b_event_storage_unqualified','InnoDB event storage required.');
  $keys=$db->get_col($db->prepare("SELECT COLUMN_NAME FROM information_schema.STATISTICS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=%s AND INDEX_NAME='PRIMARY' ORDER BY SEQ_IN_INDEX",$table));
  if($db->last_error||$keys!==['delivery_id'])return new WP_Error('mad4b_event_storage_unqualified','Unique delivery primary key required.');
  $payload=wp_json_encode($event);
  if(!is_string($payload))return new WP_Error('mad4b_event_encoding_failed','Event encoding failed.');
  $sql=$db->prepare("INSERT INTO `$table` (delivery_id,payload_sha256,payload,event_id,producer_id,consumer_id,state,owner,fence,lease_until,attempts,next_attempt) VALUES (%s,%s,%s,%s,%s,%s,'pending','',0,0,0,0) ON DUPLICATE KEY UPDATE delivery_id=delivery_id",$identity['delivery_id'],$identity['payload_sha256'],$payload,$event['event_id'],$event['producer'],$consumer);
  $affected=$db->query($sql);
  if($affected===false||$db->last_error)return new WP_Error('mad4b_event_admission_unknown','Insert outcome not established.');
  $rowCount=$db->get_var('SELECT ROW_COUNT()');
  if($db->last_error||!in_array((string)$rowCount,['0','1','2'],true))
   return new WP_Error('mad4b_event_admission_unknown','Insert row count unavailable.');
  $row=$db->get_row($db->prepare("SELECT delivery_id,payload_sha256 FROM `$table` WHERE delivery_id=%s".($joinTransaction?' FOR UPDATE':''),$identity['delivery_id']),ARRAY_A);
  if($db->last_error||!is_array($row))return new WP_Error('mad4b_event_admission_unknown','Admission readback unavailable.');
  $row['inserted']=(int)$rowCount===1;
  return $row;
 }
}

/** Schema definition only; provisioning belongs to an explicit lifecycle operation. */
final class MAD4B_Platform_Event_Schema_V1 {
 public const VERSION=1;
 public static function definition(string $table){
  global $wpdb;
  if(!preg_match('/^[A-Za-z0-9_]{1,64}$/D',$table)||strpos($table,$wpdb->prefix)!==0)
   return new WP_Error('mad4b_event_table_invalid','Invalid event storage table.');
  return "CREATE TABLE `$table` (
 delivery_id char(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
 payload_sha256 char(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
 payload longtext NOT NULL,
 event_id varbinary(191) NOT NULL,
 producer_id varbinary(191) NOT NULL,
 consumer_id varbinary(128) NOT NULL,
 state varchar(24) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
 owner varbinary(128) NOT NULL,
 fence bigint unsigned NOT NULL DEFAULT 0,
 lease_until bigint unsigned NOT NULL DEFAULT 0,
 attempts bigint unsigned NOT NULL DEFAULT 0,
 next_attempt bigint unsigned NOT NULL DEFAULT 0,
 PRIMARY KEY  (delivery_id),
 KEY pending_due (state,next_attempt,delivery_id),
 KEY lease_due (state,lease_until,delivery_id)
 ) ENGINE=InnoDB DEFAULT CHARACTER SET utf8mb4";
 }
}

/** Discover explicitly advertised storage; never infer ownership from table names. */
final class MAD4B_Platform_Event_Storage_Discovery_V1 {
 public static function discover(){
  global $wpdb;
  $entries=apply_filters('mad4b/platform/event_delivery_storage',[]);
  if(!is_array($entries))return new WP_Error('mad4b_event_discovery_invalid','Invalid storage registry.');
  $providers=MAD4B_Platform_Event_Registry_V1::providers();
  $owners=[];
  foreach($providers as $provider)$owners[$provider['id']]=$provider['owner'];
  $results=[];$seen=[];
  foreach($entries as $entry){
   if(!is_array($entry)||!isset($entry['provider_id'],$entry['owner'],$entry['table'])||!is_string($entry['provider_id'])||!is_string($entry['owner'])||!is_string($entry['table']))continue;
   $id=$entry['provider_id'];$table=$entry['table'];
   if(!isset($owners[$id])||$owners[$id]!==$entry['owner'])continue;
   if(!preg_match('/^[A-Za-z0-9_]{1,64}$/D',$table)||strpos($table,$wpdb->prefix)!==0)continue;
   if(isset($seen[$id])){unset($results[$id]);continue;}
   $seen[$id]=true;
   $engine=$wpdb->get_var($wpdb->prepare('SELECT ENGINE FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=%s',$table));
   $failed=(bool)$wpdb->last_error;$exists=!$failed&&is_string($engine);
   $qualification=$exists?MAD4B_Platform_Event_Schema_Qualification_V1::inspect($table):null;
   $results[$id]=['provider_id'=>$id,'owner'=>$entry['owner'],'table'=>$table,
    'exists'=>$exists,'engine'=>$failed?null:$engine,'inspection_failed'=>$failed||is_wp_error($qualification),
    'qualified'=>is_array($qualification)&&!empty($qualification['schema_qualified']),
    'runtime_qualified'=>false,'gaps'=>is_array($qualification)?$qualification['gaps']:['schema_inspection_unavailable']];
  }
  ksort($results);
  return array_values($results);
 }
}

/** Read-only structural qualification; runtime semantics require separate tests. */
final class MAD4B_Platform_Event_Schema_Qualification_V1 {
 public static function inspect(string $table){
  global $wpdb;
  $definition=MAD4B_Platform_Event_Schema_V1::definition($table);
  if(is_wp_error($definition))return $definition;
  $engine=$wpdb->get_var($wpdb->prepare('SELECT ENGINE FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=%s',$table));
  if($wpdb->last_error)return new WP_Error('mad4b_event_schema_inspection_failed','Engine inspection failed.');
  $rows=$wpdb->get_results($wpdb->prepare('SELECT COLUMN_NAME,DATA_TYPE,COLUMN_TYPE,IS_NULLABLE,CHARACTER_MAXIMUM_LENGTH,COLLATION_NAME FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=%s',$table),ARRAY_A);
  if($wpdb->last_error||!is_array($rows))return new WP_Error('mad4b_event_schema_inspection_failed','Column inspection failed.');
  $columns=array_column($rows,null,'COLUMN_NAME');$gaps=[];
  if(strcasecmp((string)$engine,'InnoDB')!==0)$gaps[]='engine';
  $required=['delivery_id'=>['char',64,'ascii_bin'],'payload_sha256'=>['char',64,'ascii_bin'],'payload'=>['longtext',null,null],'event_id'=>['varbinary',191,null],'producer_id'=>['varbinary',191,null],'consumer_id'=>['varbinary',128,null],'state'=>['varchar',24,'ascii_bin'],'owner'=>['varbinary',128,null],'fence'=>['bigint',null,null],'lease_until'=>['bigint',null,null],'attempts'=>['bigint',null,null],'next_attempt'=>['bigint',null,null]];
  foreach($required as $name=>$spec){
   $c=$columns[$name]??[];
   if(($c['DATA_TYPE']??null)!==$spec[0]||($c['IS_NULLABLE']??null)!=='NO'||($spec[1]!==null&&(int)($c['CHARACTER_MAXIMUM_LENGTH']??0)!==$spec[1])||($spec[2]!==null&&($c['COLLATION_NAME']??null)!==$spec[2])||($spec[0]==='bigint'&&strpos((string)($c['COLUMN_TYPE']??''),'unsigned')===false)||($name==='payload'&&strpos((string)($c['COLLATION_NAME']??''),'utf8mb4_')!==0))$gaps[]='column:'.$name;
  }
  $indexes=$wpdb->get_results($wpdb->prepare('SELECT INDEX_NAME,NON_UNIQUE,SEQ_IN_INDEX,COLUMN_NAME,SUB_PART FROM information_schema.STATISTICS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=%s ORDER BY INDEX_NAME,SEQ_IN_INDEX',$table),ARRAY_A);
  if($wpdb->last_error||!is_array($indexes))return new WP_Error('mad4b_event_schema_inspection_failed','Index inspection failed.');
  $groups=[];foreach($indexes as $index)$groups[$index['INDEX_NAME']][]=$index;
  $primary=$groups['PRIMARY']??[];
  if(count($primary)!==1||($primary[0]['COLUMN_NAME']??null)!=='delivery_id'||(int)($primary[0]['NON_UNIQUE']??1)!==0||($primary[0]['SUB_PART']??null)!==null)$gaps[]='primary';
  foreach([['state','next_attempt','delivery_id'],['state','lease_until','delivery_id']] as $wanted){
   $found=false;foreach($groups as $group){if(array_column($group,'COLUMN_NAME')===$wanted&&count(array_filter($group,static function($i){return $i['SUB_PART']!==null;}))===0)$found=true;}
   if(!$found)$gaps[]='index:'.implode(',',$wanted);
  }
  return ['table'=>$table,'schema_qualified'=>$gaps===[],'runtime_qualified'=>false,'gaps'=>$gaps];
 }
}

/** Read-only lifecycle planning; never alter an existing provider table implicitly. */
final class MAD4B_Platform_Event_Schema_Lifecycle_V1 {
 public static function plan(string $providerId){
  $entries=MAD4B_Platform_Event_Storage_Discovery_V1::discover();
  if(is_wp_error($entries))return $entries;
  foreach($entries as $entry){
   if($entry['provider_id']!==$providerId)continue;
   if($entry['inspection_failed'])return new WP_Error('mad4b_event_schema_inspection_failed','Storage inspection failed.');
   $action=$entry['exists']?($entry['qualified']?'reuse':'migration_review'):'provision_review';
   return ['provider_id'=>$providerId,'owner'=>$entry['owner'],'table'=>$entry['table'],
    'schema_version'=>MAD4B_Platform_Event_Schema_V1::VERSION,'action'=>$action,
    'gaps'=>$entry['gaps'],'runtime_qualified'=>false,'writes_performed'=>false];
  }
  return new WP_Error('mad4b_event_storage_unavailable','No unambiguous provider storage declaration.');
 }
}

/** Explicit provisioning only. Existing incompatible tables require a separate migration. */
final class MAD4B_Platform_Event_Schema_Executor_V1 {
 public static function provision(string $providerId,string $expectedTable){
  global $wpdb;
  if(!current_user_can('manage_options'))return new WP_Error('mad4b_event_schema_forbidden','Schema provisioning requires administrative authority.');
  $plan=MAD4B_Platform_Event_Schema_Lifecycle_V1::plan($providerId);
  if(is_wp_error($plan))return $plan;
  if($plan['table']!==$expectedTable)return new WP_Error('mad4b_event_schema_plan_changed','Storage declaration changed.');
  if($plan['action']==='reuse')return $plan;
  if($plan['action']!=='provision_review')return new WP_Error('mad4b_event_schema_migration_required','Existing storage requires explicit migration.');
  $tx=MAD4B_Platform_Event_Transaction_V1::verify(false);
  if(is_wp_error($tx))return $tx;
  $autocommit=$wpdb->get_var('SELECT @@autocommit');
  if($wpdb->last_error||(string)$autocommit!=='1')return new WP_Error('mad4b_event_schema_session_invalid','Autocommit required for provisioning.');
  $ddl=MAD4B_Platform_Event_Schema_V1::definition($expectedTable);
  if(is_wp_error($ddl))return $ddl;
  $ddl=preg_replace('/^CREATE TABLE /','CREATE TABLE IF NOT EXISTS ',$ddl,1);
  $result=$wpdb->query($ddl);
  if($result===false||$wpdb->last_error)return new WP_Error('mad4b_event_schema_provision_unknown','Provisioning failed or outcome uncertain.');
  $verified=MAD4B_Platform_Event_Schema_Lifecycle_V1::plan($providerId);
  if(is_wp_error($verified))return $verified;
  if($verified['table']!==$expectedTable||$verified['action']!=='reuse')return new WP_Error('mad4b_event_schema_verification_failed','Provisioned schema not qualified.');
  $verified['ddl_executed']=true;
  $verified['writes_performed']=true;
  return $verified;
 }
}

// Central, read-only WordPress / JetEngine field schema service. Other MAD4B
// plugins consume this public contract; ownership and lifecycle stay here.
require_once __DIR__.'/includes/class-mad4b-field-mapping-discovery-v1.php';
require_once __DIR__.'/includes/class-mad4b-cost-source-qualification-v1.php';
require_once __DIR__.'/includes/class-mad4b-private-supplier-evidence-vault-v1.php';
require_once __DIR__.'/includes/class-mad4b-supplier-document-trust-registry-v1.php';
MAD4B_Cost_Source_Qualification_V1::boot();
require_once __DIR__.'/includes/class-mad4b-jetengine-cct-field-discovery-adapter-v1.php';
MAD4B_JetEngine_CCT_Field_Discovery_Adapter_V1::boot();

// Read-only operational inventory, no write or module-disable endpoints.
require_once __DIR__ . '/includes/class-mad4b-module-registry-admin.php';

// Transitional native owner of the original local lifecycle protection.
// Existing MU deployments retain the early owner and its original order.
add_action('plugins_loaded', static function (): void {
    if (class_exists('MAD4B_Lifecycle_Access', false) || did_action('init')) return;
    if (!class_exists('MAD4B_Commerce_Modules_V1', false)
        || !class_exists('MAD4B_Company_Runtime_Capability_Contract_V1', false)
        || MAD4B_Company_Runtime_Capability_Contract_V1::runtime_mode() !== 'commerce') return;
    if (class_exists('MAD4B_MU_File_Resolver_V1', false)) return;
    $file = __DIR__.'/modules/authority/003-mad4b-lifecycle-access.php';
    if (is_file($file) && is_readable($file)) require_once $file;
}, 6);

require_once __DIR__.'/includes/class-mad4b-native-presentation-loader.php';
require_once __DIR__.'/modules/presentation/destination-continent-expansion.php';
require_once __DIR__.'/modules/presentation/secondary-listing-delivery-guard.php';
require_once __DIR__.'/modules/presentation/navigation-lazy-listings.php';
require_once __DIR__.'/modules/presentation/elementor-sticky-lifecycle.php';
// Preserve the existing early MU owner, but cover ordinary plugin deployments.
add_action('plugins_loaded', static function (): void {
    if (!function_exists('jet_engine') || function_exists('mad4b_secondary_grid_lazy_eligible')) return;
    require_once __DIR__.'/modules/presentation/secondary-listing-lazy.php';
}, 9);

require_once __DIR__.'/modules/compat/destination-url-aliases.php';
add_action('plugins_loaded', [MAD4B_Native_Presentation_Loader_V1::class, 'boot'], 8);
add_action('plugins_loaded', [MAD4B_Native_Presentation_Loader_V1::class, 'boot_compatibility_helpers'], 8);
add_action('plugins_loaded', [MAD4B_Native_Presentation_Loader_V1::class, 'boot_compatibility_tags'], 8);
add_action('plugins_loaded', [MAD4B_Native_Presentation_Loader_V1::class, 'boot_compatibility_services'], 8);
add_action('plugins_loaded', [MAD4B_Native_Presentation_Loader_V1::class, 'boot_compatibility_diagnostics'], 8);
add_action('plugins_loaded', [MAD4B_Native_Presentation_Loader_V1::class, 'boot_compatibility_admin'], 8);
add_action('plugins_loaded', [MAD4B_Native_Presentation_Loader_V1::class, 'boot_shared_providers'], 8);
add_action('plugins_loaded', [MAD4B_Native_Presentation_Loader_V1::class, 'boot_destination_hierarchy_tags'], 9);
add_action('plugins_loaded', [MAD4B_Native_Presentation_Loader_V1::class, 'boot_taxonomy_archive_tag'], 9);
add_action('plugins_loaded', [MAD4B_Native_Presentation_Loader_V1::class, 'boot_brand_tags'], 111);
// The original Commerce selection view owner is not a checkout grant.
add_action('plugins_loaded', static function (): void {
    if (!class_exists('MAD4B_Commerce_Modules_V1', false)
        || !class_exists('MAD4B_Company_Runtime_Capability_Contract_V1', false)
        || MAD4B_Company_Runtime_Capability_Contract_V1::runtime_mode() !== 'commerce'
        || class_exists('MAD4B_MU_File_Resolver_V1', false)
        || did_action('wp_enqueue_scripts')) return;
    $file = __DIR__.'/modules/compat/local-presentation-selection-registry-v1.php';
    if (is_readable($file)) require_once $file;
}, 8);

// Load the original WPML reconciliation owner before its plugins_loaded boot.
// Retain a pre-existing MU owner; discovery is independent of write opt-in.
add_action('plugins_loaded', static function (): void {
    if (!defined('ICL_SITEPRESS_VERSION') || class_exists('MAD4B_WPML_Design_Reconciliation_V1', false)
        || did_action('init')) return;
    $file=__DIR__.'/modules/presentation/349-mad4b-wpml-design-reconciliation.php';
    if (is_readable($file)) require_once $file;
}, 60);

add_action('plugins_loaded', static function (): void {
    if (!defined('ICL_SITEPRESS_VERSION') || did_action('init')) return;
    foreach ([
        'MAD4B_Elementor_Localization_V1'=>'301-mad4b-elementor-localization.php',
        'MAD4B_Elementor_Style_Parity_V1'=>'305-mad4b-elementor-style-parity.php',
        'MAD4B_WPML_ContentJob_Adapter'=>'350-wpml-job-adapter.php',
        'MAD4B_WPML_Translation_Need_V1'=>'351-mad4b-wpml-translation-need.php',
        'MAD4B_WPML_Technical_Copy_V1'=>'352-mad4b-wpml-technical-copy.php',
        'MAD4B_WPML_Section_Content_Jobs'=>'355-mad4b-wpml-section-content-jobs.php',
    ] as $owner=>$relative) {
        $file=__DIR__.'/modules/presentation/'.$relative;
        if (!class_exists($owner,false)&&is_readable($file))require_once $file;
    }
}, 15);

// Local UI owners do not require a portable tenant MU bootstrap.
add_action('plugins_loaded',static function():void {
    if(did_action('init'))return;
    foreach([
        'MAD4B_Fluent_Passport_Locale_V1'=>'presentation/327-mad4b-fluent-passport-locale.php',
        'MAD4B_JS_CPU_Intelligence'=>'compat/338-mad4b-js-cpu-intelligence.php',
        'MAD4B_Critical_Front_Scripts_V1'=>'compat/340-mad4b-critical-front-scripts.php',
        'MAD4B_Archive_Hero_Price_V1'=>'compat/342-mad4b-archive-compact-hero-price.php',
    ] as $owner=>$relative){
        $file=__DIR__.'/modules/'.$relative;
        if(!class_exists($owner,false)&&is_readable($file))require_once $file;
    }
    $file=__DIR__.'/modules/services/311-mad4b-explore-global-contrast.php';
    if(is_readable($file))require_once $file;
},15);

require_once __DIR__.'/includes/class-mad4b-native-tour-navigation-loader.php';
if (class_exists('MAD4B_Native_Tour_Navigation_Loader_V1', false))
    add_action('plugins_loaded', [MAD4B_Native_Tour_Navigation_Loader_V1::class, 'boot'], 8);

// Media integrity is a shared service, not a gallery rendering dependency.
add_action('plugins_loaded',static function():void{
    $loader=__DIR__.'/modules/services/media-integrity/class-mad4b-local-media-integrity-loader.php';
    if(is_readable($loader)){require_once $loader;MAD4B_Local_Media_Integrity_Loader_V1::boot();}
},7);

// Optional separately catalogued gallery component.
add_action('plugins_loaded', static function (): void {
    $loader = __DIR__.'/includes/class-mad4b-native-tour-gallery-loader.php';
    if (!is_readable($loader)) return;
    require_once $loader;
    MAD4B_Native_Tour_Gallery_Loader_V1::boot();
}, 30);

add_action('plugins_loaded', static function (): void {
    $loader=__DIR__.'/includes/class-mad4b-native-destination-activity-loader.php';
    if(!is_readable($loader))return;
    require_once $loader;
    MAD4B_Native_Destination_Activity_Loader_V1::boot();
}, 31);

add_action('plugins_loaded',static function():void{
    $loader=__DIR__.'/includes/class-mad4b-native-contact-presentation-loader.php';
    if(!is_readable($loader))return;
    require_once $loader;
    MAD4B_Native_Contact_Presentation_Loader_V1::boot();
},32);

add_action('plugins_loaded',static function():void{
    $loader=__DIR__.'/includes/class-mad4b-native-contact-delivery-loader.php';
    if(!is_readable($loader))return;
    require_once $loader;
    MAD4B_Native_Contact_Delivery_Loader_V1::boot();
},33);

// Public contact details are independent of the operational mail owner.
add_action('plugins_loaded',static function():void{
    $module=__DIR__.'/modules/presentation/contact/public-details.php';
    if(is_readable($module)&&!class_exists('MAD4B_Native_Contact_Details_V1',false))
        require_once $module;
},34);
