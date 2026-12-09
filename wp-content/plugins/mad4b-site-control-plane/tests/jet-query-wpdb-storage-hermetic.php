<?php
namespace {
 define('ABSPATH',__DIR__.'/'); define('ARRAY_A','ARRAY_A');
 class FakeQueryDb {
  public $prefix='wp_'; public $terms='wp_terms';public $term_taxonomy='wp_term_taxonomy';public $row;public $backup;public $tx=false;public $engine='InnoDB';public $begin_count=0;public $commit_count=0;public $rollback_count=0;public $update_count=0;public $wrong_engine=false;public $external_tx=false;public $fail_commit=false;public $last_update_query='';
  public function __construct($row){$this->row=$row;}
  public function prepare($query,...$args){return json_encode(['template'=>$query,'args'=>$args]);}
  private function unpack($q){$x=json_decode($q,true);return is_array($x)&&isset($x['template'],$x['args'])?$x:null;}
  public function get_var($q){if($q==='SELECT @@in_transaction')return $this->tx||$this->external_tx?'1':'0';$x=$this->unpack($q);return $x&&str_contains($x['template'],'information_schema.TABLES')?($this->wrong_engine?'MyISAM':$this->engine):null;}
  public function query($q){if($q==='START TRANSACTION'){if($this->tx)return false;$this->backup=$this->row;$this->tx=true;++$this->begin_count;return 0;}
    if($q==='COMMIT'){++$this->commit_count;if($this->fail_commit)return false;$this->tx=false;return 0;}
    if($q==='ROLLBACK'){++$this->rollback_count;$this->row=$this->backup;$this->tx=false;return 0;}
    $x=$this->unpack($q);if(!$x||!str_contains($x['template'],'UPDATE `wp_jet_post_types` SET args=%s')||!str_contains($x['template'],'BINARY args=BINARY %s LIMIT 1'))return false;
    $this->last_update_query=$x['template'];++$this->update_count;[$replace,$id,$status,$old]=$x['args'];
    if(!$this->tx||!is_int($id)||$id!==(int)$this->row['id']||$status!=='query'||$this->row['status']!=='query'||$old!==$this->row['args'])return 0;
    $this->row['args']=$replace;return 1;
  }
  public function get_results($q,$mode){$x=$this->unpack($q);if(!$x||$mode!==ARRAY_A)return [];
    if(str_contains($x['template'],'JOIN `wp_icl_translations`')){
      $args=$x['args'];$correct=str_contains($x['template'],'WHERE t.term_id=%d')?
        $args===['tax_tour-types',2893,'tour-types']:$args===['tax_tour-types','tour-types','combined-tours','en'];
      return $correct?[['term_id'=>'2893','slug'=>'combined-tours','taxonomy'=>'tour-types','term_taxonomy_id'=>'2902','language_code'=>'en']]:[];
    }
    $locked=str_contains($x['template'],'LIMIT 2 FOR UPDATE');$plain=str_contains($x['template'],'LIMIT 2')&&!$locked; if(($locked&&!$this->tx)||(!$locked&&!$plain))return []; [$id,$status]=$x['args'];return $id===(int)$this->row['id']&&$status==='query'&&$this->row['status']==='query'?[$this->row]:[];}
 }
 class NativeCacheStub {public $reset_count=0;public function reset_raw_cache(){++$this->reset_count;}}
 class NativeQueryCacheStub {public $query_cache=['query-186'=>'stale_native_result'];}
 class ThrowingCacheStub {public function reset_raw_cache(){throw new \RuntimeException('cache_refresh_failed');}}
 require dirname(__DIR__).'/includes/adapters/class-mad4b-scp-jet-query-wpdb-transaction-store.php';
 $n=0;function check($condition,$label){global $n;if(!$condition)throw new \RuntimeException('ASSERT:'.$label);++$n;echo 'PASS '.$label.PHP_EOL;}
 $orig=['id'=>'186','status'=>'query','labels'=>'serialized-labels','slug'=>'','meta_fields'=>'a:0:{}','args'=>serialize(['query_type'=>'posts','posts'=>['tax_query'=>[['terms'=>'0','taxonomy'=>'tour-types']]]])];
 $updated=$orig;$arr=unserialize($orig['args']);$arr['posts']['tax_query'][0]['terms']='2893';$updated['args']=serialize($arr);
 $db=new FakeQueryDb($orig);$cache=new NativeCacheStub();$query_cache=new NativeQueryCacheStub();$store=new MAD4B_SCP_Jet_Query_Wpdb_Transaction_Store($db,$cache,$query_cache);
 check($store->begin(),'InnoDB transaction opens');
 check($db->begin_count===1,'Exactly one transaction start');
 check($store->read_for_update(186)===$orig,'Row lock and exact read');
 check($store->read_current(186)===null,'No unlocked current read during transaction');
 check($store->cas_args(186,$orig['args'],$updated['args']),'CAS writes one exact native query row');
 check(isset($query_cache->query_cache['query-186'])&&$cache->reset_count===0,'Native result cache preserved until commit');
 check($db->row['args']===$updated['args'],'Only intended args field updated');
 check($store->read_for_update(186)===$updated,'Readback reflects candidate');
 check($store->commit(),'Commit succeeds');
 check($cache->reset_count===1,'Native raw cache reset only after commit');
 check($query_cache->query_cache===[],'JetEngine result cache reset after durable commit');
 check($db->row===$updated,'Commit preserves other columns');
 check($store->read_current(186)===$updated,'Read-only NO_OP preimage reader returns committed current row');
 check(!$store->cas_args(186,$orig['args'],$updated['args']),'No update outside transaction');
 $query_cache->query_cache=['query-186'=>'result_before_reverse_cas'];
 check($store->begin(),'Rollback transaction reopens');
 check(isset($query_cache->query_cache['query-186']),'JetEngine result cache unchanged while reverse CAS uncommitted');
 check($store->cas_args(186,$updated['args'],$orig['args']),'Reverse CAS restores original args');
 check($store->commit(),'Rollback commit succeeds');
 check($db->row===$orig,'Byte-exact full row restoration');
 check($cache->reset_count===2,'Native cache reset after restore');
 check($query_cache->query_cache===[],'JetEngine result cache reset after successful reverse CAS');
 check($store->begin(),'Stale SQL test begins transaction');
 check(!$store->cas_args(186,$updated['args'],$orig['args']),'Stale preimage CAS rejected');
 check($store->rollback(),'Failed CAS transaction rolled back');
 check($db->row===$orig,'Stale CAS does not modify row');
 $bad=new FakeQueryDb($orig);$bad->wrong_engine=true;$bstore=new MAD4B_SCP_Jet_Query_Wpdb_Transaction_Store($bad);
 check(!$bstore->begin(),'Nontransactional MyISAM denied');
 check($bad->begin_count===0,'No SQL BEGIN for wrong engine');
 $bad=new FakeQueryDb($orig);$bad->external_tx=true;$bstore=new MAD4B_SCP_Jet_Query_Wpdb_Transaction_Store($bad);
 check(!$bstore->begin(),'Existing external transaction denied');
 check($bad->begin_count===0,'No nested transaction');
 $bad=new FakeQueryDb($orig);$bad->prefix='wp_;DROP TABLE z';$bstore=new MAD4B_SCP_Jet_Query_Wpdb_Transaction_Store($bad);
 check(!$bstore->begin(),'Malformed table identifier denied');
 $bad=new FakeQueryDb($orig);$bstore=new MAD4B_SCP_Jet_Query_Wpdb_Transaction_Store($bad);
 check(!$bstore->cas_args(186,$orig['args'],$updated['args']),'CAS requires active transaction');
 check($bstore->begin(),'Failure simulation starts');
 $bad->fail_commit=true;
 check(!$bstore->commit(),'Commit failure detected');
 check($bstore->rollback(),'Commit failure transaction rollback');
 check($bad->row===$orig,'Commit failure leaves stored row intact');
 $failuredb=new FakeQueryDb($orig);$failuredb->fail_commit=true;
 $fail_data=new NativeCacheStub();$fail_results=new NativeQueryCacheStub();
 $fail_store=new MAD4B_SCP_Jet_Query_Wpdb_Transaction_Store($failuredb,$fail_data,$fail_results);
 check($fail_store->begin()&&$fail_store->cas_args(186,$orig['args'],$updated['args']),'Failure path executes pre-commit CAS');
 check(!$fail_store->commit(),'Failure path COMMIT rejected');
 check($fail_data->reset_count===0&&isset($fail_results->query_cache['query-186']),'Failed COMMIT does not invalidate native caches');
 check($fail_store->rollback(),'Failure path rollback succeeds');
 $durable=new FakeQueryDb($orig);$throwing=new ThrowingCacheStub();$dstore=new MAD4B_SCP_Jet_Query_Wpdb_Transaction_Store($durable,$throwing);
 check($dstore->begin(),'Durable commit with failing cache begins');
 check($dstore->cas_args(186,$orig['args'],$updated['args']),'CAS works with failing cache stub');
 check($dstore->commit(),'Cache failure does not mask successful database commit');
 check($durable->row===$updated&&!$dstore->cache_reset_ok(),'Committed data retained and cache failure recorded');
 check($n>=30,'Full SQL storage test coverage complete');
 // Actual JetEngine adapter hooks with synthetic authority and storage.
 class WP_Error {private $code;function __construct($code,$message='',$data=null){$this->code=$code;}function get_error_code(){return $this->code;}}
 function is_wp_error($x){return $x instanceof WP_Error;}
 function current_user_can($cap){return $cap==='manage_options'&&($GLOBALS['qa_query_admin']??true);}
 function taxonomy_exists($tax){return $tax==='tour-types';}
 function wp_json_encode($v,$flags=0){return json_encode($v,$flags);}
 class Jet_Engine {}
 class MAD4B_SCP_Adapter_Base {}
 class MAD4B_SCP_Provider_Compatibility_Certification {
  static function mutation_guard($provider,$ability){return $provider==='jetengine'&&$ability==='jetengine/update-existing-query'&&($GLOBALS['qa_query_certified']??true);}
 }
 class MAD4B_SCP_Reversible_Adapter_Mutations {
  public static $context=[];
  static function current_mutation_context(){return self::$context;}
 }
 class MAD4B_SCP_Mutation_Manager {
  public static $row=null;
  static function get($id){return (self::$row['mutation_id']??null)===$id?self::$row:null;}
 }
 require dirname(__DIR__).'/includes/adapters/class-mad4b-scp-jetengine-adapter.php';
 $adapter=new MAD4B_SCP_JetEngine_Adapter();
 $ability='jetengine/update-existing-query';
 $args=['query_type'=>'posts','posts'=>['post_type'=>['tour'],'tax_query'=>[['_id'=>'exact-clause','taxonomy'=>'tour-types','field'=>'term_id','operator'=>'IN','terms'=>'0']]]];
 $original=['id'=>'186','status'=>'query','labels'=>'unchanged','args'=>serialize($args)];
 $wpdb=new FakeQueryDb($original);
 $input=['query_id'=>'186','expected_args_sha256'=>hash('sha256',$original['args']),'taxonomy'=>'tour-types','term_slug'=>'combined-tours','language_code'=>'en'];
 $capture=$adapter->capture_reversible_state($ability,$input);
 check(is_array($capture)&&$capture['target_type']==='jetengine-query'&&$capture['target_id']==='186','Real adapter captures native query state');
 check(base64_decode($capture['state']['args_base64'],true)===$original['args']&&$wpdb->begin_count===0,'Capture preserves exact bytes without write');
 check($adapter->read_reversible_state($ability,$capture['target'])===$capture['state'],'Real adapter readback matches captured state');
 $bad=$input;$bad['expected_args_sha256']=str_repeat('0',64);
 check(is_wp_error($adapter->capture_reversible_state($ability,$bad))&&$wpdb->begin_count===0,'Capture refuses stale input');
 $bad=$capture['target'];$bad['query_id']='0186';
 check(is_wp_error($adapter->read_reversible_state($ability,$bad)),'Readback rejects noncanonical query identity');
 $GLOBALS['qa_query_admin']=false;
 check(is_wp_error($adapter->read_reversible_state($ability,$capture['target'])),'Readback requires current administrator');
 $GLOBALS['qa_query_admin']=true;
 // The future registered callback must bind the existing executing record
 // to the same captured row that will be locked by bounded CAS.
 $executor=MAD4B_SCP_Query_Executor::class;
 $journal=MAD4B_SCP_Reversible_Adapter_Mutations::class;
 $hash_state=function($s){return hash('sha256',wp_json_encode($s,JSON_UNESCAPED_SLASHES|JSON_UNESCAPED_UNICODE));};
 $payload=['contract'=>'mad4b.rollback.adapter.v1','adapter_id'=>'jetengine','ability'=>$ability,'restore_contract'=>'mad4b.rollback.jetengine-query.v1','target'=>$capture['target'],'state'=>$capture['state']];
 $raw=wp_json_encode($payload,JSON_UNESCAPED_SLASHES|JSON_UNESCAPED_UNICODE);
 $ctx=['contract'=>'mad4b.reversible-execution-context.v1','mutation_id'=>'fixture-forward','ability'=>$ability,'adapter_id'=>'jetengine','provider'=>'jetengine','target_type'=>'jetengine-query','target_id'=>'186','before_sha256'=>$hash_state($capture['state']),'rollback_payload_sha256'=>hash('sha256',$raw)];
 $rec=['mutation_id'=>'fixture-forward','status'=>'executing','ability_name'=>$ability,'provider'=>'jetengine','target_type'=>'jetengine-query','target_id'=>'186','before_sha256'=>$ctx['before_sha256'],'after_sha256'=>'','rollback_payload'=>$raw,'rollback_payload_sha256'=>$ctx['rollback_payload_sha256']];
 $pre_deny=function($code)use($executor,$input,$wpdb){$error=$executor::update_journaled_query($input);check(is_wp_error($error)&&$error->get_error_code()===$code&&$wpdb->begin_count===0&&$wpdb->update_count===0,'Journal prewrite denial: '.$code);};
 $pre_deny('query_journal_execution_intent_mismatch');
 $journal::$context=$ctx;
 $pre_deny('query_journal_execution_intent_missing');
 MAD4B_SCP_Mutation_Manager::$row=$rec;
 MAD4B_SCP_Mutation_Manager::$row['status']='planned';
 $pre_deny('query_journal_execution_intent_missing');
 MAD4B_SCP_Mutation_Manager::$row=$rec;
 $wpdb->row['labels']='concurrent edit before dispatch';
 $pre_deny('query_journal_execution_intent_mismatch');
 $wpdb->row=$original;
 MAD4B_SCP_Mutation_Manager::$row['rollback_payload'].=' ';
 $pre_deny('query_journal_execution_payload_invalid');
 MAD4B_SCP_Mutation_Manager::$row=$rec;
 MAD4B_SCP_Mutation_Manager::$row['after_sha256']=str_repeat('1',64);
 $pre_deny('query_journal_execution_intent_missing');
 MAD4B_SCP_Mutation_Manager::$row=$rec;
 $journal::$context['target_id']='999';
 $pre_deny('query_journal_execution_intent_mismatch');
 $journal::$context=$ctx;
 $result=$executor::update_journaled_query($input);
 check(is_array($result)&&$result['journal_expected_after_sha256']===$hash_state($adapter->read_reversible_state($ability,$capture['target'])),'Exact expected after-state matches independent provider readback');
 check(!isset($result['rollback'])&&!isset($result['args_base64']),'Journaled writer exposes no raw recovery payload');
 $journal::$context=[];
 MAD4B_SCP_Mutation_Manager::$row=null;
 check(is_array($result)&&$result['changed']&&$wpdb->update_count===1,'Journal-bound forward path writes once under existing mock certification');
 $state=$adapter->read_reversible_state($ability,$capture['target']);
 $hash=function($s){return hash('sha256',wp_json_encode($s,JSON_UNESCAPED_SLASHES|JSON_UNESCAPED_UNICODE));};
 $payload=['contract'=>'mad4b.rollback.adapter.v1','adapter_id'=>'jetengine','ability'=>$ability,'restore_contract'=>'mad4b.rollback.jetengine-query.v1','target'=>$capture['target'],'state'=>$capture['state']];
 $raw=wp_json_encode($payload,JSON_UNESCAPED_SLASHES|JSON_UNESCAPED_UNICODE);
 $record=['mutation_id'=>'fixture-original','status'=>'verified','ability_name'=>$ability,'provider'=>'jetengine','target_type'=>'jetengine-query','target_id'=>'186','before_sha256'=>$hash($capture['state']),'after_sha256'=>$hash($state),'rollback_payload'=>$raw,'rollback_payload_sha256'=>hash('sha256',$raw)];
 $target=$capture['target'];$before=$capture['state'];
 $deny=function($x,$code)use($wpdb){check(is_wp_error($x)&&$x->get_error_code()===$code&&$wpdb->update_count===1,'Restore denial: '.$code);};
 $deny($adapter->restore_reversible_state($ability,$target,$before,$record),'query_journal_undo_intent_missing');
 MAD4B_SCP_Mutation_Manager::$row=$record+['verification_code'=>'undo_intent_claimed'];
 MAD4B_SCP_Mutation_Manager::$row['status']='undo_pending';
 $GLOBALS['qa_query_certified']=false;
 $deny($adapter->restore_reversible_state($ability,$target,$before,$record),'query_journal_restore_denied');
 $GLOBALS['qa_query_certified']=true;
 $GLOBALS['qa_query_admin']=false;
 $deny($adapter->restore_reversible_state($ability,$target,$before,$record),'query_journal_restore_denied');
 $GLOBALS['qa_query_admin']=true;
 $bad=$record;$bad['after_sha256']=str_repeat('1',64);
 $deny($adapter->restore_reversible_state($ability,$target,$before,$bad),'query_journal_undo_intent_changed');
 $bad=$before;$bad['args_base64']=base64_encode('tampered');
 $deny($adapter->restore_reversible_state($ability,$target,$bad,$record),'query_journal_undo_payload_invalid');
 $wpdb->row['labels']='another writer';
 $deny($adapter->restore_reversible_state($ability,$target,$before,$record),'query_journal_binding_mismatch');
 $wpdb->row['labels']=$original['labels'];
 check($adapter->restore_reversible_state($ability,$target,$before,$record)===true,'Actual adapter reverse CAS works with claimed synthetic journal');
 check($wpdb->row===$original&&$wpdb->update_count===2,'Actual adapter restores byte-exact original row');
 check($adapter->read_reversible_state($ability,$target)===$before,'Independent adapter readback confirms original state');
 unset($GLOBALS['qa_query_certified'],$GLOBALS['qa_query_admin']);
 echo "TOTAL=$n PASS HERMETIC_FAKE_DB_NO_SITE_WRITE\n";
}
