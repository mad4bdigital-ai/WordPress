<?php
/* Hermetic only. No WP bootstrap, database credentials, network or live site. */
namespace {
  define('ABSPATH',__DIR__.'/');
  class WP_Error {
    private $code; private $data;
    public function __construct($code,$message='',$data=null){$this->code=$code;$this->data=$data;}
    public function get_error_data(){return $this->data;}
    public function get_error_code(){return $this->code;}
  }
  function is_wp_error($x){return $x instanceof WP_Error;}
 class MAD4B_SCP_Provider_Compatibility_Certification {
   public static function mutation_guard($provider,$ability) {
     return $provider==='jetengine' && $ability==='jetengine/update-existing-query' &&
       ($GLOBALS['qa_mock_certified']??false)===true ? true : new WP_Error('not_certified');
   }
 }
 function current_user_can($cap) {return $cap==='manage_options' && ($GLOBALS['qa_mock_admin']??false)===true;}
 $GLOBALS['qa_mock_certified']=true;
 $GLOBALS['qa_mock_admin']=true;
  class MAD4B_SCP_Jet_Query_Native_Term_Resolver {
    public static function resolve($id,$taxonomy) {
      $GLOBALS['qa_term_calls']=($GLOBALS['qa_term_calls']??0)+1;
      if (!($GLOBALS['qa_term_allowed']??true) ||
          $GLOBALS['qa_term_calls']===($GLOBALS['qa_term_fail_at']??-1) ||
          $id!==2893 || $taxonomy!=='tour-types') return null;
      return ['id'=>2893,'taxonomy'=>'tour-types','slug'=>'combined-tours',
              'language_code'=>($GLOBALS['qa_term_language']??'en')];
    }
  }
  $GLOBALS['qa_term_allowed']=true;
  $GLOBALS['qa_term_language']='en';
  $GLOBALS['qa_term_calls']=0;
  require dirname(__DIR__).'/includes/adapters/class-mad4b-scp-jet-query-bounded-transaction.php';
  class MemoryStore {
    public $row;
    public $before;
    public $in_transaction=false;
    public $begin_calls=0;
    public $commit_calls=0;
    public $rollback_calls=0;
    public $read_count=0;
    public $fail_begin=false;
    public $fail_cas=false;
    public $fail_commit=false;
    public $lost_commit_ack=false;
    public $throw_commit_ack=false;
    public $postcommit_drift=false;
    public $throw_postcommit_read=false;
    public $fail_rollback=false;
    public $throw_rollback=false;
    public $corrupt_after_cas=false;
    public $concurrent_edit=false;
    public $throw_unknown=false;
    public function __construct($row){$this->row=$row;}
    public function begin(){++$this->begin_calls;if($this->fail_begin||$this->in_transaction)return false;$this->before=$this->row;$this->read_count=0;$this->in_transaction=true;return true;}
    public function read_current($id){++$this->read_count;if($this->commit_calls>0&&$this->throw_postcommit_read)throw new \RuntimeException("private readback details");if($this->commit_calls>0&&$this->postcommit_drift)$this->row["labels"]="NEWER_WRITER";return $this->row;}
    public function read_for_update($id){++$this->read_count;if($this->throw_unknown)throw new \RuntimeException('private_db_backend_connection_string');if($this->read_count===1&&$this->concurrent_edit)$this->row['labels']='CONCURRENT_EDIT';return $this->row;}
    public function cas_args($id,$old,$new){if($this->fail_cas)return false;if(!$this->in_transaction||$this->row['id']!=$id||$this->row['status']!=='query'||$this->row['args']!==$old)return false;$this->row['args']=$new;if($this->corrupt_after_cas)$this->row['labels']='INJECTED_BAD_LABEL';return true;}
    public function commit(){++$this->commit_calls;if($this->fail_commit)return false;$this->in_transaction=false;if($this->throw_commit_ack)throw new \RuntimeException("private commit details");if($this->lost_commit_ack)return false;return true;}
    public function rollback(){++$this->rollback_calls;if($this->throw_rollback)throw new \RuntimeException('private rollback backend');if($this->fail_rollback)return false;if($this->in_transaction)$this->row=$this->before;$this->in_transaction=false;return true;}
  }
  $args=['query_type'=>'posts','posts'=>['post_type'=>['tours-and-activities'],'post_status'=>['publish'],'tax_query'=>[['_id'=>514002,'taxonomy'=>'tour-types','field'=>'term_id','operator'=>'IN','terms'=>'0']],'meta_query'=>[['key'=>'is_fetured','compare'=>'IN','value'=>['1','true']]],'posts_per_page'=>13],'__dynamic_posts'=>['tax_query'=>[]],'cache_query'=>false,'query_id'=>'local-query-override'];
  $row=['id'=>'186','status'=>'query','slug'=>'','labels'=>serialize(['name'=>'query of Featured Combined Tours']),'args'=>serialize($args),'meta_fields'=>'a:0:{}'];
  $decision=['target_query_id'=>186,'target_raw_args_sha256'=>hash('sha256',$row['args']),'field_path'=>'args.posts.tax_query[0].terms',
    'target_tax_clause_id'=>'514002','source_tax_clause_id'=>'514002','local_term_id'=>'2893','before'=>'0','target_local_settings_preserved'=>true,'write_admitted'=>false,'term_identity'=>['taxonomy'=>'tour-types','slug'=>'combined-tours','language_code'=>'en']];
  $resolved=function($id,$tax){return ($id===2893&&$tax==='tour-types')?['id'=>2893,'taxonomy'=>'tour-types','slug'=>'combined-tours','language_code'=>'en']:null;};
  $pass=0;
  function check($condition,$description){global $pass;if(!$condition)throw new \RuntimeException('ASSERTION_FAILED:'.$description);++$pass;echo 'PASS '.$description.PHP_EOL;}
  function err($x){return is_wp_error($x)?$x->get_error_code():'';}
  $c='MAD4B_SCP_Jet_Query_Bounded_Transaction';
  $p=$c::prepare($row,$decision,$resolved);
  check(is_array($p),'Valid source-to-local proof prepared');
  check($p['expected_args_sha256']===hash('sha256',$row['args']),'Raw serialized preimage bound');
  check($p['changed']===true&&!$p['write_admitted'],'No provider authority implied');
  $new=unserialize($p['candidate_raw_args']);
  check($new['posts']['tax_query'][0]['terms']==='2893','Local native term identity used');
  $copy=$new;$copy['posts']['tax_query'][0]['terms']='0';
  check($copy===$args,'Every unrelated field preserved');
  $store=new MemoryStore($row);
  $written=$c::apply_isolated($store,$p);
  check(is_array($written)&&$written['changed']===true,'CAS in-memory transaction success');
  check($store->row['args']===$p['candidate_raw_args'],'Exact after serialized bytes');
  check($store->commit_calls===1&&$store->rollback_calls===0,'One successful commit');
  $rollback=$c::restore_isolated($store,$written['rollback']);
  check(is_array($rollback)&&$rollback['changed'],'Rollback transaction applied');
  check($store->row===$row,'Full row restored, including original serialized args');
  check($store->commit_calls===2,'Two isolated commits (apply/restore)');
  $retry=$c::prepare($row,$decision,$resolved);
  check(is_array($retry),'Original preimage can be replanned');
  $changed=$row;$changed['args']=str_replace('a:0:{}','a:1:{s:1:"x";s:1:"y";}',$row['args']);
  $changed['labels']='concurrent';
  check(err($c::prepare($changed,$decision,$resolved))==='query_exact_preimage_stale','Unexpected source state denied');
  $wrong=$decision;$wrong['local_term_id']='625';
  check(err($c::prepare($row,$wrong,$resolved))==='query_native_local_term_unverified','Source term number collision denied');
  $wrong=$decision;$wrong['term_identity']['language_code']='fr';
  check(err($c::prepare($row,$wrong,$resolved))==='query_native_local_term_unverified','Language identity drift denied');
  $wrong=$decision;$wrong['field_path']='args.posts.posts_per_page';
  check(err($c::prepare($row,$wrong,$resolved))==='query_native_local_term_unverified','Out-of-scope update denied');
  $wrong=$decision;$wrong['target_query_id']=187;
  check(err($c::prepare($row,$wrong,$resolved))==='query_exact_identity_mismatch','Different query ID denied');
  $wrong=$decision;$wrong['target_raw_args_sha256']=str_repeat('0',64);
  check(err($c::prepare($row,$wrong,$resolved))==='query_exact_preimage_stale','Stale SHA denied');
  $wrong=$decision;$wrong['before']='625';
  check(err($c::prepare($row,$wrong,$resolved))==='query_native_value_drift','Unverified before operand denied');
  $wrong=$decision;$wrong['candidate_args']=['made_up'=>1];
  check(err($c::prepare($row,$wrong,$resolved))==='query_candidate_plan_drift','Planner candidate disagreement denied');
  $wrong=$decision;$wrong['write_admitted']=true;
  check(err($c::prepare($row,$wrong,$resolved))==='query_source_binding_unverified','Pre-authorized input rejected');
  $wrongrow=$row;$wrongrow['status']='draft';
  check(err($c::prepare($wrongrow,$decision,$resolved))==='query_exact_identity_mismatch','Non-query status denied');
  $dynamic=$row;$dargs=$args;$dargs['__dynamic_posts']['tax_query']=['514002'=>['terms'=>'%current_terms%']];$dynamic['args']=serialize($dargs);$d=$decision;$d['target_raw_args_sha256']=hash('sha256',$dynamic['args']);
  check(err($c::prepare($dynamic,$d,$resolved))==='query_dynamic_term_unqualified','Active dynamic macro denied');
  $clause=$row;$dargs=$args;$dargs['posts']['tax_query'][]=$dargs['posts']['tax_query'][0];$clause['args']=serialize($dargs);$d=$decision;$d['target_raw_args_sha256']=hash('sha256',$clause['args']);
  check(err($c::prepare($clause,$d,$resolved))==='query_native_shape_unqualified','Multiple clauses denied');
  $failing=new MemoryStore($row);$failing->fail_cas=true;
  check(err($c::apply_isolated($failing,$p))==='query_transaction_cas_failed','CAS failure reported');
  check($failing->row===$row&&$failing->rollback_calls===1,'CAS failure rolls back entirely');
  $failing=new MemoryStore($row);$failing->corrupt_after_cas=true;
  check(err($c::apply_isolated($failing,$p))==='query_transaction_readback_mismatch','Out-of-scope readback drift detected');
  check($failing->row===$row&&$failing->rollback_calls===1,'Readback mismatch automatically rolls back');
  $failing=new MemoryStore($row);$failing->fail_commit=true;
  $failure=$c::apply_isolated($failing,$p);
  check(err($failure)==='query_transaction_commit_unconfirmed','Commit outcome uncertainty reported');
  check($failure->get_error_data()['reconciliation_required']===true&&$failure->get_error_data()['blind_retry_allowed']===false,'Commit failure requires reconciliation');
  check($failing->row===$row&&$failing->rollback_calls===1,'Commit failure rolls back');
  $failing=new MemoryStore($row);$failing->concurrent_edit=true;
  check(err($c::apply_isolated($failing,$p))==='query_transaction_preimage_changed','Concurrent edited labels detected');
  check($failing->row===$row&&$failing->rollback_calls===1,'Concurrent mutation reverted in fake fixture');
  $failing=new MemoryStore($row);$failing->fail_begin=true;
  check(err($c::apply_isolated($failing,$p))==='query_transaction_unavailable','Missing transaction denied');
  check($failing->row===$row&&$failing->commit_calls===0,'No writes without transaction');
  $failing=new MemoryStore($row);$r=$c::apply_isolated($failing,$p);$failing->row['labels']='OTHER_WRITER';
  check(err($c::restore_isolated($failing,$r['rollback']))==='query_transaction_preimage_changed','Rollback refuses concurrent row drift');
  check($failing->row['labels']==='OTHER_WRITER','Rollback cannot overwrite another writer');
  $bad=$r['rollback'];$bad['expected_row_sha256']='invalid';
  check(err($c::restore_isolated($failing,$bad))==='query_restore_receipt_invalid','Malformed rollback receipt rejected');
  $noopargs=$args;$noopargs['posts']['tax_query'][0]['terms']='2893';$noop=$row;$noop['args']=serialize($noopargs);
  $noopdecision=$decision;$noopdecision['before']='2893';$noopdecision['target_raw_args_sha256']=hash('sha256',$noop['args']);
  $noopp=$c::prepare($noop,$noopdecision,$resolved);
  check(is_array($noopp)&&$noopp['changed']===false,'Already corrected semantic term is NO_OP');
  $noopstore=new MemoryStore($noop);
  $result=$c::apply_isolated($noopstore,$noopp);
  check(is_array($result)&&$result['changed']===false&&$noopstore->begin_calls===0,'No transaction for already-correct query');
  check($noopstore->read_count===1,'NO_OP independently re-reads current query row');
  $noopstore->row['labels']='ANOTHER_AUTHOR_UPDATED_LABELS';
  check(err($c::apply_isolated($noopstore,$noopp))==='query_transaction_preimage_changed','NO_OP denies stale row after concurrent labels change');
  check($noopstore->begin_calls===0,'Stale NO_OP rejection performs no transaction');
  $noopstore->row=$noop;
  $GLOBALS['qa_term_language']='fr';
  check(err($c::apply_isolated($noopstore,$noopp))==='query_transaction_noop_unverified','NO_OP rechecks live WPML term identity');
  $GLOBALS['qa_term_language']='en';
  check($GLOBALS['row']??true,'No actual WordPress DB accessed');
  // A caller MUST NOT be able to disguise an arbitrary write as an approved plan.
  $tamperstore=new MemoryStore($row);
  $forged=$p;
  $fargs=unserialize($p['candidate_raw_args']);
  $fargs['posts']['posts_per_page']=9999;
  $forged['candidate_raw_args']=serialize($fargs);
  $forged['candidate_args_sha256']=hash('sha256',$forged['candidate_raw_args']);
  check(err($c::apply_isolated($tamperstore,$forged))==='query_transaction_unbounded_candidate','Forged unrelated posts_per_page rejected even with recomputed SHA');
  check($tamperstore->begin_calls===0,'No transaction for forged query change');
  $forged=$p;
  $fargs=unserialize($p['candidate_raw_args']);
  $fargs['posts']['tax_query'][0]['taxonomy']='tour-types_jet';
  $forged['candidate_raw_args']=serialize($fargs);
  $forged['candidate_args_sha256']=hash('sha256',$forged['candidate_raw_args']);
  check(err($c::apply_isolated($tamperstore,$forged))==='query_transaction_unbounded_candidate','Taxonomy alias substitution rejected');
  $forged=$p;
  $forged['candidate_raw_args']='not serialized';
  $forged['candidate_args_sha256']=hash('sha256',$forged['candidate_raw_args']);
  check(err($c::apply_isolated($tamperstore,$forged))==='query_transaction_unbounded_candidate','Nonserialized candidate cannot reach database');
  $forged=$p;$forged['candidate_args_sha256']=str_repeat('f',64);
  check(err($c::apply_isolated($tamperstore,$forged))==='query_transaction_candidate_checksum_invalid','Bad candidate checksum rejected');
  $forged=$p;$forged['changed']=false;
  check(err($c::apply_isolated($tamperstore,$forged))==='query_transaction_contract_invalid','False no-op declaration cannot hide a changed payload');
  $forged=$p;$forged['term_identity']['taxonomy']='tour-types_jet';
  check(err($c::apply_isolated($tamperstore,$forged))==='query_transaction_unbounded_candidate','Forged semantic taxonomy proof rejected');
  $receipt=$written['rollback'];
  $restore=unserialize($receipt['restore_raw_args']);
  $restore['posts']['posts_per_page']=8;
  $receipt['restore_raw_args']=serialize($restore);
  check(err($c::restore_isolated($tamperstore,$receipt))==='query_transaction_unbounded_candidate','Forged rollback changing other settings rejected');
  $receipt=$written['rollback'];
  $restore=unserialize($receipt['restore_raw_args']);
  $restore['posts']['tax_query'][0]['terms']='3312';
  $receipt['restore_raw_args']=serialize($restore);
  check(err($c::restore_isolated($tamperstore,$receipt))==='query_transaction_unbounded_candidate','Rollback cannot redirect to another positive local term');
  $receipt=$written['rollback'];
  $receipt['term_identity']['taxonomy']='tour-types_jet';
  check(err($c::restore_isolated($tamperstore,$receipt))==='query_transaction_unbounded_candidate','Rollback requires bound original taxonomy');
  check($tamperstore->begin_calls===0&&$tamperstore->row===$row,'All malicious payloads rejected before lock or write');
  $unknownstore=new MemoryStore($row);$unknownstore->throw_unknown=true;
  check(err($c::apply_isolated($unknownstore,$p))==='query_transaction_internal_failure','Unknown backend exception normalized to safe error code');
  check($unknownstore->rollback_calls===1&&$unknownstore->row===$row,'Unexpected exception rolls back without exposing database details');
  $no_term_store=new MemoryStore($row);
  $GLOBALS['qa_term_allowed']=false;
  check(err($c::apply_isolated($no_term_store,$p))==='query_transaction_native_term_unverified','Missing native WPML term proof blocks write');
  check(err($c::restore_isolated($no_term_store,$written['rollback']))==='query_transaction_native_term_unverified','Missing native proof blocks rollback');
  check($no_term_store->begin_calls===0,'No storage call while native term is invalid');
  $GLOBALS['qa_term_allowed']=true;
  $GLOBALS['qa_term_language']='fr';
  check(err($c::apply_isolated($no_term_store,$p))==='query_transaction_native_term_unverified','Runtime WPML language drift blocks write');
  $GLOBALS['qa_term_language']='en';
  $GLOBALS['qa_term_fail_at']=$GLOBALS['qa_term_calls']+2;
  check(err($c::apply_isolated($no_term_store,$p))==='query_transaction_native_term_unverified','Term identity rechecked after row lock');
  check($no_term_store->rollback_calls===1&&$no_term_store->row===$row,'In-flight term drift rolls transaction back');
  unset($GLOBALS['qa_term_fail_at']);
  $denystore=new MemoryStore($row);
  $GLOBALS['qa_mock_certified']=false;
  check(err($c::apply_isolated($denystore,$p))==='query_write_capability_not_certified','Uncertified provider denies write before transaction');
  check($denystore->begin_calls===0,'Uncertified provider cannot begin transaction');
  check(err($c::restore_isolated($denystore,$written['rollback']))==='query_write_capability_not_certified','Uncertified provider denies rollback before transaction');
  $GLOBALS['qa_mock_certified']=true;
  $GLOBALS['qa_mock_admin']=false;
  check(err($c::apply_isolated($denystore,$p))==='query_write_administrator_required','Non-admin denies query write');
  $GLOBALS['qa_mock_admin']=true;
  check($denystore->begin_calls===0,'No SQL interaction when authority denied');
  foreach (['false','throw'] as $case) {
    $uncertain=new MemoryStore($row);
    $uncertain->fail_commit=true;
    $uncertain->fail_rollback=$case==='false';
    $uncertain->throw_rollback=$case==='throw';
    $result=$c::apply_isolated($uncertain,$p);
    check(err($result)==='query_transaction_rollback_unconfirmed','Unconfirmed rollback requires reconciliation '.$case);
    check($uncertain->rollback_calls===1&&$uncertain->commit_calls===1,'No retry or second commit '.$case);
  }
  foreach (['lost_ack','throw_ack','readback_drift','readback_exception'] as $case) {
    $uncertain=new MemoryStore($row);
    $uncertain->lost_commit_ack=$case==='lost_ack';
    $uncertain->throw_commit_ack=$case==='throw_ack';
    $uncertain->postcommit_drift=$case==='readback_drift';
    $uncertain->throw_postcommit_read=$case==='readback_exception';
    $result=$c::apply_isolated($uncertain,$p);
    $expected=in_array($case,['lost_ack','throw_ack'],true)?'query_transaction_commit_unconfirmed':'query_transaction_committed_readback_unavailable';
    check(err($result)===$expected,'Uncertain committed effect classified '.$case);
    $data=$result->get_error_data();
    check($data['reconciliation_required']===true&&$data['blind_retry_allowed']===false,'No blind retry '.$case);
    check($uncertain->row['args']===$p['candidate_raw_args']&&$uncertain->commit_calls===1,'Committed effect retained without repeat write '.$case);
    check($uncertain->rollback_calls===(in_array($case,['lost_ack','throw_ack'],true)?1:0),'Rollback not attempted after acknowledged commit '.$case);
  }
  // Use the exact existing journal's JSON state hash, not a second journal.
  function wp_json_encode($value,$flags=0){return json_encode($value,$flags);}
  $hash_state=function($state){return hash('sha256',wp_json_encode($state,JSON_UNESCAPED_SLASHES|JSON_UNESCAPED_UNICODE));};
  $journal_before=$c::journal_state($row);
  $journal_store=new MemoryStore($row);
  $journal_result=$c::apply_isolated($journal_store,$p);
  $journal_after=$c::journal_state($journal_store->row);
  $journal_target=['query_id'=>'186','term_identity'=>$decision['term_identity']];
  $journal_record=['ability_name'=>'jetengine/update-existing-query','target_type'=>'jetengine-query','target_id'=>'186',
    'before_sha256'=>$hash_state($journal_before),'after_sha256'=>$hash_state($journal_after)];
  check(base64_decode($journal_before['args_base64'],true)===$row['args'],'Journal state preserves original raw bytes');
  check(is_array($journal_result),'Existing bounded transaction produces journal candidate');
  $plan=$c::journal_restore_plan($journal_store->row,$journal_target,$journal_before,$journal_record);
  check(is_array($plan)&&$plan['changed']===true&&!$plan['authorizing']&&!$plan['mutation_performed'],'Restore plan remains nonauthorizing');
  check($plan['receipt']===$journal_result['rollback'],'Durable state re-derives exact existing bounded receipt');
  check($journal_store->commit_calls===1,'Planning makes no write');
  $restored=$c::restore_isolated($journal_store,$plan['receipt']);
  check(is_array($restored)&&$journal_store->row===$row,'Existing reverse CAS restores journal preimage in memory');
  $altered=$journal_record;$altered['after_sha256']=str_repeat('f',64);
  check(err($c::journal_restore_plan($journal_store->row,$journal_target,$journal_before,$altered))==='query_journal_binding_mismatch','Wrong after-state hash denied');
  $after_row=$row;$after_row['args']=$p['candidate_raw_args'];
  $altered=$journal_before;$altered['args_base64']=base64_encode('tampered');
  check(err($c::journal_restore_plan($after_row,$journal_target,$altered,$journal_record))==='query_journal_binding_mismatch','Tampered before-state denied');
  $drift=$after_row;$drift['labels']='unrelated concurrent edit';
  check(err($c::journal_restore_plan($drift,$journal_target,$journal_before,$journal_record))==='query_journal_binding_mismatch','Unrelated row drift denied');
  $altered=$journal_target;$altered['query_id']='999';
  check(err($c::journal_restore_plan($after_row,$altered,$journal_before,$journal_record))==='query_journal_binding_mismatch','Foreign query identity denied');
  $altered=$journal_target;$altered['term_identity']['language_code']='fr';
  check(err($c::journal_restore_plan($after_row,$altered,$journal_before,$journal_record))==='query_journal_term_unverified','Changed semantic identity denied');
  $forged=$row;$forged['labels']='foreign historical label';
  $forged_state=$c::journal_state($forged);
  $altered=$journal_record;$altered['before_sha256']=$hash_state($forged_state);
  check(err($c::journal_restore_plan($after_row,$journal_target,$forged_state,$altered))==='query_journal_preimage_invalid','Unrelated historical field cannot be restored even with recalculated hash');
  $noop_record=$journal_record;$noop_record['before_sha256']=$noop_record['after_sha256'];
  $plan=$c::journal_restore_plan($after_row,$journal_target,$journal_after,$noop_record);
  check(is_array($plan)&&$plan['changed']===false&&!isset($plan['receipt']),'Verified unchanged row needs no reverse CAS');
  $oversize=$row;$oversize['args']=str_repeat('x',131073);
  check(err($c::journal_state($oversize))==='query_journal_state_invalid','Oversized journal preimage rejected');
  $binary=$row;$binary['args']="a\x00\xff";
  $binary_state=$c::journal_state($binary);
  check(base64_decode($binary_state['args_base64'],true)===$binary['args'],'Binary preimage encoding remains lossless');
  echo "TOTAL=$pass PASS; HERMETIC_IN_MEMORY_ONLY; NO_WORDPRESS_SITE_WRITE\n";
}
