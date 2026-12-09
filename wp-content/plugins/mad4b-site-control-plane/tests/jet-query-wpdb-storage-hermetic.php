<?php
namespace {
 define('ABSPATH',__DIR__.'/'); define('ARRAY_A','ARRAY_A');
 class FakeQueryDb {
  public $prefix='wp_'; public $row;public $backup;public $tx=false;public $engine='InnoDB';public $begin_count=0;public $commit_count=0;public $rollback_count=0;public $update_count=0;public $wrong_engine=false;public $external_tx=false;public $fail_commit=false;public $last_update_query='';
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
  public function get_results($q,$mode){$x=$this->unpack($q);if(!$x||$mode!==ARRAY_A)return []; $locked=str_contains($x['template'],'LIMIT 2 FOR UPDATE');$plain=str_contains($x['template'],'LIMIT 2')&&!$locked; if(($locked&&!$this->tx)||(!$locked&&!$plain))return []; [$id,$status]=$x['args'];return $id===(int)$this->row['id']&&$status==='query'&&$this->row['status']==='query'?[$this->row]:[];}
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
 echo "TOTAL=$n PASS HERMETIC_FAKE_DB_NO_SITE_WRITE\n";
}
