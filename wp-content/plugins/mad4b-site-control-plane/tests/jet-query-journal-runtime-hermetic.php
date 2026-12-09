<?php
/** Registered adapter + original journal + bounded SQL model. No WordPress bootstrap. */
define('ABSPATH',__DIR__.'/');define('ARRAY_A','ARRAY_A');
class WP_Error {
 private $code;private $data;
 function __construct($c,$m='',$d=null){$this->code=$c;$this->data=$d;}
 function get_error_code(){return $this->code;}
 function get_error_data($code=null){return $this->data;}
 function add_data($data,$code=null){$this->data=$data;}
}
function is_wp_error($x){return $x instanceof WP_Error;}
function wp_json_encode($v,$flags=0){return json_encode($v,$flags);}
function sanitize_key($v){return preg_replace('/[^a-z0-9_-]/','',strtolower($v));}
function sanitize_text_field($v){return trim($v);}
function wp_generate_uuid4(){static $i=0;return sprintf('00000000-0000-4000-8000-%012d',++$i);}
function get_current_user_id(){return 7;}
function current_user_can($cap){return $cap==='manage_options'&&($GLOBALS['admin']??true);}
function taxonomy_exists($tax){return $tax==='tour-types';}
function apply_filters($tag,$value,...$args){return $value;}
function add_action(...$args){}
function add_filter(...$args){}
function wp_register_ability($name,$args){$GLOBALS['registered'][$name]=$args;}
class Jet_Engine {}
class MAD4B_SCP_Policy {static function can_mutate(){return ($GLOBALS['policy']??true);}}
class MAD4B_SCP_Identity_Context {
 static function current(){return ['authenticated'=>true,'subject_type'=>'ci','subject_fingerprint'=>str_repeat('a',64),'request_id'=>'test']+($GLOBALS['fixture_recert_identity']??[]);}
 static function request_id(){return 'test';}
}
class MAD4B_SCP_Agent_Registry {
 static function resolve_agent($id){return ['id'=>$GLOBALS['agent']??7,'status'=>'enabled'];}
}
class MAD4B_SCP_Provider_Compatibility_Certification {
 const ACTIVATION_SHADOW='shadow';
 static function supports_provider($p){return $p==='jetengine';}
 static function adapter_for_provider($p){return MAD4B_SCP_Adapter_Registry::instance()->get($p);}
 static function ability_status($p,$a,$adapter){return ['capability_id'=>'query_builder.existing-query-update','risk'=>'bounded_write','reversible'=>true,'structural_compatible'=>true,'write_eligible'=>($GLOBALS['certified']??true),'activation_stage'=>'shadow','rollback_contract'=>'mad4b.rollback.jetengine-query.v1','artifact'=>['runtime_artifact_fingerprint'=>str_repeat('c',64)],'capability_contract_digest'=>str_repeat('d',64)];}
 static function clear_request_cache(){}
 static function assess_provider(...$a){return [];}
 static function adapter_mount_projection(...$a){return [];}
 static function mutation_guard($p,$a,...$args){return $p==='jetengine'&&$a==='jetengine/update-existing-query'&&($GLOBALS['certified']??true);}
}
class MAD4B_SCP_Provider_Contracts {
 static function runtime_status(...$a){return ['installed_version'=>'fixture'];}
 static function mutation_guard(...$a){return ($GLOBALS['certified']??true);}
}
class MAD4B_SCP_Authorization {
 static function authorize_mutation(...$a){return ($GLOBALS['authorized']??true)?true:new WP_Error('fixture_authority_denied');}
}
class MAD4B_SCP_Impact_Policy {static function impact_for(...$a){return 'bounded';}}
class MAD4B_SCP_Schema {static function tables(){return ['mutations'=>'wp_ci_mutations','audit_events'=>'wp_ci_audit'];}}
class MAD4B_SCP_Audit {
 static function storage_status(){return ['ready'=>true];}
 static function record($ability,$summary=[],$status='ok'){
  $id=wp_generate_uuid4();
  $r=['event_id'=>$id,'entry_hash'=>hash('sha256',wp_json_encode([$ability,$summary,$status])),'ability'=>$ability,'status'=>$status];
  $GLOBALS['fixture_audit'][$id]=$r;return $r;
 }
}
class MAD4B_SCP_Adapter_Registry {
 static $adapter;
 static function instance(){return new self();}
 function get($id){return $id==='jetengine'?self::$adapter:null;}
}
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

class JournalQueryDb extends FakeQueryDb {
 public $journal=[]; public $last_error=''; public $fault='';public $post_reads=0;
 public function get_row($sql,$mode){$p=json_decode($sql,true);return str_contains($p['template']??'','wp_ci_audit')?($GLOBALS['fixture_audit'][$p['args'][0]??'']??null):($this->journal[$p['args'][0]??'']??null);}
 public function insert($table,$row,$formats=null){
   if($table!=='wp_ci_mutations')throw new RuntimeException('unexpected insert');
   if($this->fault==='insert_fail')return false;
   $this->journal[$row['mutation_id']]=$row;return 1;
 }
 public function update($table,$values,$where,$formats=null,$where_formats=null){
   $id=$where['mutation_id']??'';$row=$this->journal[$id]??null;
   if(!$row)return 0;
   foreach($where as $k=>$v)if(($row[$k]??null)!==$v)return 0;
   if($this->fault==='execute_fail'&&($values['status']??'')==='executing')return 0;
   if($this->fault==='finalize_fail'&&($values['status']??'')==='verified')return 0;
   $this->journal[$id]=array_merge($row,$values);
   if($this->fault==='prewrite_drift'&&($values['status']??'')==='executing')$this->row['labels']='newer edit';
   return 1;
 }
 public function get_results($sql,$mode){
   $p=json_decode($sql,true);
   if($this->fault==='postcommit_drift'&&$this->commit_count===1&&!$this->tx&&
     str_contains($p['template']??'','SELECT * FROM `wp_jet_post_types`')&&++$this->post_reads===2)$this->row['labels']='newer edit';
   return parent::get_results($sql,$mode);
 }
}
$root=dirname(__DIR__).'/includes/';
require $root.'adapters/class-mad4b-scp-adapter-base.php';
require $root.'adapters/class-mad4b-scp-jetengine-adapter.php';
require $root.'class-mad4b-scp-mutation-manager.php';
require $root.'class-mad4b-scp-provider-postcondition-profile.php';
require $root.'class-mad4b-scp-reversible-adapter-mutations.php';
$adapter=new MAD4B_SCP_JetEngine_Adapter();MAD4B_SCP_Adapter_Registry::$adapter=$adapter;
$adapter->register_abilities();
$ability='jetengine/update-existing-query';$registered=$GLOBALS['registered'][$ability];
$checks=0;
function ck($yes,$message){global $checks;if(!$yes)throw new RuntimeException('ASSERTION_FAILED:'.$message);++$checks;echo 'PASS '.$message.PHP_EOL;}
ck($registered['meta']['mcp']['mad4b_reversible_contract']==='mad4b.rollback.jetengine-query.v1','Actual registered ability is routed through reversible journal');
$args=['query_type'=>'posts','posts'=>['post_type'=>['tour'],'tax_query'=>[['_id'=>'exact','taxonomy'=>'tour-types','field'=>'term_id','operator'=>'IN','terms'=>'0']]]];
$original=['id'=>'186','status'=>'query','labels'=>'original','args'=>serialize($args)];
$input=['query_id'=>'186','expected_args_sha256'=>hash('sha256',$original['args']),'taxonomy'=>'tour-types','term_slug'=>'combined-tours','language_code'=>'en'];
$j=MAD4B_SCP_Reversible_Adapter_Mutations::class;
foreach(['success','noop','commit_failure','insert_fail','execute_fail','prewrite_drift','postcommit_drift','finalize_fail','direct','admin_denied','provider_denied','authority_denied','policy_denied'] as $case){
 $row=$original;$request=$input;
 if($case==='noop'){
  $correct=$args;$correct['posts']['tax_query'][0]['terms']='2893';
  $row['args']=serialize($correct);$request['expected_args_sha256']=hash('sha256',$row['args']);
 }
 $wpdb=new JournalQueryDb($row);$wpdb->fault=$case;
 $wpdb->fail_commit=$case==='commit_failure';
 $GLOBALS['admin']=$case!=='admin_denied';$GLOBALS['certified']=$case!=='provider_denied';$GLOBALS['authorized']=$case!=='authority_denied';$GLOBALS['policy']=$case!=='policy_denied';$GLOBALS['agent']=7;
 if($case==='direct')$result=$adapter->update_existing_query($input);
 else {
  $permission=$registered['permission_callback']($request);
  $result=$permission===true?$registered['execute_callback']($request):$permission;
 }
 if($case==='success'){
   ck(is_array($result)&&$result['verified']&&$result['reversible']&&$result['rollback_receipt_retained_on_server'],'Registered mutation returns confirmed durable evidence');
   $id=$result['mutation_id'];$record=$wpdb->journal[$id];
   ck($record['status']==='verified'&&$wpdb->update_count===1&&$j::can_undo_record($record),'Actual original journal holds verified forward state');
   ck(!isset($result['rollback'])&&!isset($result['journal_expected_after_sha256']),'No private recovery material in response');
   ck($result['before_args_sha256']===hash('sha256',$original['args'])&&$result['after_args_sha256']===hash('sha256',$wpdb->row['args'])&&$result['before_sha256']===$record['before_sha256']&&$result['after_sha256']===$record['after_sha256'],'Raw args and journal state fingerprints remain distinct');
   $GLOBALS['agent']=8;
   ck(is_wp_error($j::undo($id))&&$wpdb->update_count===1,'Foreign original actor cannot undo');
   $GLOBALS['agent']=7;
   $undo=$j::undo($id);
   ck(is_array($undo)&&$undo['verified']&&$wpdb->row===$original&&$wpdb->update_count===2,'Actual original journal undo restores exact row');
   ck($wpdb->journal[$id]['status']==='undone'&&$wpdb->journal[$undo['recovery_mutation_id']]['status']==='undone','Parent and child undo journal completed');
 }elseif($case==='noop'){
   ck(is_array($result)&&$result['verified']&&!$result['changed']&&$wpdb->begin_count===0&&$wpdb->update_count===0,'Already-correct query needs no transaction');
   $undo=$j::undo($result['mutation_id']);
   ck(is_array($undo)&&$undo['verified']&&$wpdb->row===$row&&$wpdb->update_count===0,'Undo of verified no-op makes no provider write');
 }elseif($case==='commit_failure'){
   $record=reset($wpdb->journal);
   ck(is_wp_error($result)&&$result->get_error_code()==='query_transaction_commit_unconfirmed'&&$wpdb->row===$original,'Failed commit acknowledgment remains uncertain despite rollback');
   ck(!$j::can_undo_record($record)&&$record['after_sha256']===''&&$result->get_error_data()['mad4b_mutation_evidence']['postcondition_recovery']['retry_reclaim_eligible']===false,'Uncertain commit cannot be retried or undone automatically');
 }elseif(in_array($case,['postcommit_drift','finalize_fail'],true)){
   ck(is_wp_error($result)&&$wpdb->update_count===1,'Uncertain effect is never successful '.$case);
   $record=reset($wpdb->journal);
   ck(!$j::can_undo_record($record)&&($record['after_sha256']??null)==='','No undoable hash for uncertain result '.$case);
 }else{
   ck((is_wp_error($result)||$result===false)&&$wpdb->update_count===0&&$wpdb->begin_count===0,'No provider transaction '.$case);
 }
 ck($j::current_mutation_context()===[],'Execution context cleared '.$case);
}
echo "TOTAL=$checks PASS REGISTERED_JOURNAL_HERMETIC_NO_SITE_WRITE\n";

require_once $root.'class-mad4b-scp-provider-behavioral-recertification.php';
require_once $root.'class-mad4b-scp-provider-behavioral-evidence.php';
class MAD4B_SCP_Site_Profile {static function nonproduction_governed($f){return $f==='write';}}
class MAD4B_SCP_Staging_Write_Authority {const APPROVAL_INPUT_KEY='_mad4b_approval';static function eligible(){return true;}}
class MAD4B_SCP_Live_Acceptance_Observer {
 static function build_provenance_status(){return ['source_commit_sha'=>str_repeat('a',40),'build_fingerprint'=>str_repeat('b',64),'manifest_present'=>true,'manifest_valid'=>true,'runtime_manifest_match'=>true,'stale'=>false];}
}
class MAD4B_SCP_Approval_Tickets {
 static function get($id){return ['ticket_id'=>$id,'status'=>$GLOBALS['fixture_ticket_status'],'server_id'=>'mad4b-write','ability_name'=>'mad4b/provider-behavioral-recertify'];}
 static function candidate_binding($id){return ['candidate_sha'=>str_repeat('a',40),'build_fingerprint'=>str_repeat('b',64)];}
}
function wp_salt($scheme='auth'){return str_repeat('s',64);}
function get_option($k,$d=false){return $GLOBALS['fixture_options'][$k]??$d;}
function update_option($k,$v,$autoload=false){$GLOBALS['fixture_options'][$k]=$v;return true;}
$recert=MAD4B_SCP_Provider_Behavioral_Recertification::class;
$fixture_checks=$checks;
foreach(['success','noop','commit_failure','postcommit_drift','finalize_fail','admin_denied','ticket_denied'] as $case){
 $row=$original;$request=$input;
 if($case==='noop'){
  $correct=$args;$correct['posts']['tax_query'][0]['terms']='2893';
  $row['args']=serialize($correct);$request['expected_args_sha256']=hash('sha256',$row['args']);
 }
 $wpdb=new JournalQueryDb($row);$wpdb->fault=$case;$wpdb->fail_commit=$case==='commit_failure';
 $GLOBALS['admin']=$case!=='admin_denied';$GLOBALS['certified']=false;
 $GLOBALS['authorized']=true;$GLOBALS['policy']=true;$GLOBALS['agent']=7;
 $GLOBALS['fixture_options']=[];$GLOBALS['fixture_audit']=[];
 $GLOBALS['fixture_ticket_status']=$case==='ticket_denied'?'pending':'executing';
 $GLOBALS['fixture_recert_identity']=['approval_ticket_id'=>wp_generate_uuid4()];
 $probe=['provider_id'=>'jetengine','capability_id'=>'query_builder.existing-query-update','target_ability'=>$ability,
  'expected_candidate_sha'=>str_repeat('a',40),'expected_build_fingerprint'=>str_repeat('b',64),
  'expected_artifact_fingerprint'=>str_repeat('c',64),'expected_capability_contract_digest'=>str_repeat('d',64),'target_input'=>$request];
 $permission=$recert::can_run($probe);
 $result=$permission===true?$recert::run($probe):$permission;
 if($case==='success'){
  ck(is_array($result)&&$result['rollback_verified']&&$result['before_sha256']===$result['restored_sha256']&&$result['before_sha256']!==$result['observed_after_sha256'],'Public recertification restores exact query via original journal');
  ck($wpdb->row===$original&&$wpdb->update_count===2&&count($wpdb->journal)===2,'Original parent and child journal record both mutations');
  foreach($wpdb->journal as $record)ck($record['status']==='undone','Journal reaches terminal undo');
  $context=['provider_id'=>'jetengine','capability_id'=>$probe['capability_id'],'artifact_fingerprint'=>$probe['expected_artifact_fingerprint'],'capability_contract_digest'=>$probe['expected_capability_contract_digest']];
  ck($recert::provide_receipts([],$context)===[],'Pending ticket cannot expose behavioral receipt');
  $GLOBALS['fixture_ticket_status']='used';
  ck(count($recert::provide_receipts([],$context))===1,'Terminal fixture ticket exposes one receipt');
 }else{
  ck(is_wp_error($result)||$result===false,'No compatibility evidence for '.$case);
  ck($wpdb->update_count<=1,'No automatic second mutation for '.$case);
  ck(empty($GLOBALS['fixture_options']),'No receipt persists for '.$case);
 }
 ck(!$recert::probe_context_allows('jetengine',$ability,$request),'Probe scope cleared '.$case);
 ck(!$recert::probe_query_undo_allows([]),'Undo scope cleared '.$case);
}
$GLOBALS['fixture_recert_identity']=[];$GLOBALS['admin']=true;$GLOBALS['certified']=false;
$wpdb=new JournalQueryDb($original);
ck(is_wp_error($adapter->update_existing_query($input))&&$wpdb->update_count===0,'Ordinary uncertified mutation still denied');
echo 'TOTAL='.($checks-$fixture_checks)." PASS QUERY_PUBLIC_RECERTIFICATION_HERMETIC_NO_SITE_WRITE\n";
