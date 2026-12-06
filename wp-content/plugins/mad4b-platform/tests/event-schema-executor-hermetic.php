<?php
/** Exact additive V1 migration and explicit new-table provisioning; fake DB only. */
define('ABSPATH',__DIR__);define('ARRAY_A','ARRAY_A');
class WP_Error {public function __construct(public string $code,public string $message=''){} public function get_error_code(){return $this->code;}}
function is_wp_error($v){return $v instanceof WP_Error;}
function current_user_can($cap){return $cap==='manage_options'&&(bool)($GLOBALS['admin']??false);}
function add_action(...$args){} function add_filter(...$args){}
function apply_filters($hook,$value,...$args){
 if($hook==='mad4b/platform/event_storage_providers')return $GLOBALS['providers']??[];
 if($hook==='mad4b/platform/event_delivery_storage')return $GLOBALS['storage']??[];
 return $value;
}
class EventSchemaFixtureDB {
 public string $prefix='wp_';public string $last_error='';public bool $exists=false;public bool $nonce=false;
 public string $engine='InnoDB';public string $autocommit='1';public string $transaction='0';
 public bool $fail_ddl=false;public int $ddl_count=0;
 public function prepare($sql,...$args){return ['sql'=>$sql,'args'=>$args];}
 public function get_var($q){
  $this->last_error='';$sql=is_array($q)?$q['sql']:$q;
  if($sql==='SELECT @@in_transaction')return $this->transaction;
  if($sql==='SELECT @@autocommit')return $this->autocommit;
  if(str_contains($sql,'SELECT ENGINE FROM information_schema.TABLES'))return $this->exists?$this->engine:null;
  if(str_contains($sql,'SELECT COUNT(*) FROM information_schema.COLUMNS')&&str_contains($sql,"COLUMN_NAME='admission_nonce'"))return $this->nonce?'1':'0';
  return null;
 }
 private function columns(){
  $defs=[
   'delivery_id'=>['char',64,'ascii_bin','char(64)'],'payload_sha256'=>['char',64,'ascii_bin','char(64)'],
   'payload'=>['longtext',null,'utf8mb4_general_ci','longtext'],'event_id'=>['varbinary',191,null,'varbinary(191)'],
   'producer_id'=>['varbinary',191,null,'varbinary(191)'],'consumer_id'=>['varbinary',128,null,'varbinary(128)'],
   'state'=>['varchar',24,'ascii_bin','varchar(24)'],'owner'=>['varbinary',128,null,'varbinary(128)'],
   'fence'=>['bigint',null,null,'bigint unsigned'],'lease_until'=>['bigint',null,null,'bigint unsigned'],
   'attempts'=>['bigint',null,null,'bigint unsigned'],'next_attempt'=>['bigint',null,null,'bigint unsigned']
  ];
  if($this->nonce)$defs['admission_nonce']=['char',64,'ascii_bin','char(64)'];
  $out=[];foreach($defs as $name=>$d)$out[]=['COLUMN_NAME'=>$name,'DATA_TYPE'=>$d[0],'CHARACTER_MAXIMUM_LENGTH'=>$d[1],'COLLATION_NAME'=>$d[2],'COLUMN_TYPE'=>$d[3],'IS_NULLABLE'=>'NO'];
  return $out;
 }
 private function indexes(){
  $out=[];$groups=['PRIMARY'=>['delivery_id'], 'pending_due'=>['state','next_attempt','delivery_id'],'lease_due'=>['state','lease_until','delivery_id']];
  foreach($groups as $name=>$cols)foreach($cols as $i=>$col)$out[]=['INDEX_NAME'=>$name,'NON_UNIQUE'=>$name==='PRIMARY'?0:1,'SEQ_IN_INDEX'=>$i+1,'COLUMN_NAME'=>$col,'SUB_PART'=>null];
  return $out;
 }
 public function get_results($q,$output=null){
  $this->last_error='';$sql=is_array($q)?$q['sql']:$q;
  if(!$this->exists)return [];
  if(str_contains($sql,'information_schema.COLUMNS'))return $this->columns();
  if(str_contains($sql,'information_schema.STATISTICS'))return $this->indexes();
  return [];
 }
 public function query($sql){
  $this->last_error='';$this->ddl_count++;
  if($this->fail_ddl){$this->last_error='fixture DDL failure';return false;}
  if(str_starts_with($sql,'ALTER TABLE')){$this->nonce=true;return 1;}
  if(str_starts_with($sql,'CREATE TABLE')){$this->exists=true;$this->nonce=true;return 1;}
  return false;
 }
}
$GLOBALS['wpdb']=new EventSchemaFixtureDB();
$GLOBALS['admin']=false;
$GLOBALS['providers']=[['id'=>'fixture_events','owner'=>'fixture-owner','append_only'=>true,'join_transaction'=>true,'publish'=>false,'idempotent'=>true,'ready'=>true]];
$GLOBALS['storage']=[['provider_id'=>'fixture_events','owner'=>'fixture-owner','table'=>'wp_fixture_events']];
function ck($ok,$label){if(!$ok)throw new RuntimeException($label);echo 'PASS '.$label.PHP_EOL;}
require dirname(__DIR__).'/modules/events/class-mad4b-platform-events-v1.php';
$denied=MAD4B_Platform_Event_Schema_Executor_V1::provision('fixture_events','wp_fixture_events');
ck(is_wp_error($denied)&&$denied->get_error_code()==='mad4b_event_schema_forbidden'&&$GLOBALS['wpdb']->ddl_count===0,'schema provisioning requires administrator');
$GLOBALS['admin']=true;
$wrong=MAD4B_Platform_Event_Schema_Executor_V1::provision('fixture_events','wp_other_events');
ck(is_wp_error($wrong)&&$wrong->get_error_code()==='mad4b_event_schema_plan_changed'&&$GLOBALS['wpdb']->ddl_count===0,'provision plan table binding exact');
$plan=MAD4B_Platform_Event_Schema_Lifecycle_V1::plan('fixture_events');
ck(is_array($plan)&&$plan['action']==='provision_review'&&$plan['writes_performed']===false,'missing storage remains read-only provision review');
$provision=MAD4B_Platform_Event_Schema_Executor_V1::provision('fixture_events','wp_fixture_events');
ck(is_array($provision)&&$provision['action']==='reuse'&&$provision['ddl_executed']===true&&$provision['writes_performed']===true,'new table provisioned then structurally read back');
ck($GLOBALS['wpdb']->ddl_count===1&&$GLOBALS['wpdb']->exists&&$GLOBALS['wpdb']->nonce,'provision applies one explicit DDL');
$reuse=MAD4B_Platform_Event_Schema_Executor_V1::provision('fixture_events','wp_fixture_events');
ck(is_array($reuse)&&!isset($reuse['ddl_executed'])&&$GLOBALS['wpdb']->ddl_count===1,'qualified existing table is reused without DDL');
$GLOBALS['wpdb']->exists=true;$GLOBALS['wpdb']->nonce=false;
$migration=MAD4B_Platform_Event_Schema_Lifecycle_V1::plan('fixture_events');
ck(is_array($migration)&&$migration['action']==='migration_review'&&$migration['gaps']===['column:admission_nonce'],'only missing V1 nonce column is migration candidate');
$migrated=MAD4B_Platform_Event_Schema_Executor_V1::migrate_v1('fixture_events','wp_fixture_events');
ck(is_array($migrated)&&$migrated['action']==='reuse'&&$migrated['ddl_executed']===true&&$migrated['migration_readback_verified']===true,'exact additive V1 migration readback');
ck($GLOBALS['wpdb']->nonce===true&&$GLOBALS['wpdb']->ddl_count===2,'migration adds only admission nonce');
$GLOBALS['wpdb']->exists=true;$GLOBALS['wpdb']->nonce=false;$GLOBALS['wpdb']->engine='MyISAM';$before=$GLOBALS['wpdb']->ddl_count;
$unsupported=MAD4B_Platform_Event_Schema_Executor_V1::migrate_v1('fixture_events','wp_fixture_events');
ck(is_wp_error($unsupported)&&$unsupported->get_error_code()==='mad4b_event_schema_migration_unsupported'&&$GLOBALS['wpdb']->ddl_count===$before,'incompatible legacy schema never auto-migrates');
$GLOBALS['wpdb']->engine='InnoDB';$GLOBALS['wpdb']->nonce=false;$GLOBALS['wpdb']->transaction='1';$before=$GLOBALS['wpdb']->ddl_count;
$nested=MAD4B_Platform_Event_Schema_Executor_V1::migrate_v1('fixture_events','wp_fixture_events');
ck(is_wp_error($nested)&&$nested->get_error_code()==='mad4b_event_transaction_mismatch'&&$GLOBALS['wpdb']->ddl_count===$before,'active transaction blocks DDL');
$GLOBALS['wpdb']->transaction='0';$GLOBALS['wpdb']->exists=false;$GLOBALS['wpdb']->nonce=false;$GLOBALS['wpdb']->fail_ddl=true;
$uncertain=MAD4B_Platform_Event_Schema_Executor_V1::provision('fixture_events','wp_fixture_events');
ck(is_wp_error($uncertain)&&$uncertain->get_error_code()==='mad4b_event_schema_provision_unknown','uncertain DDL never reported as successful');
$GLOBALS['wpdb']->fail_ddl=false;
$readback=MAD4B_Platform_Event_Native_Operation_V1::readback();
ck($readback['execution_authorized']===false&&$readback['provider_ready']===false,'native operation remains non-authorizing until executor qualification');
$bad=MAD4B_Platform_Event_Schema_V1::definition('other_fixture_events');
ck(is_wp_error($bad)&&$bad->get_error_code()==='mad4b_event_table_invalid','schema cannot target a foreign table prefix');
echo "EVENT_SCHEMA_EXECUTOR_HERMETIC: PASS\n";
