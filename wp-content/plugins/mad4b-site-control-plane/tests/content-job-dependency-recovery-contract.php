<?php
define('ABSPATH', '/');
define('MAD4B_SCP_DIR', dirname(__DIR__) . '/');
function add_action() {}
function sanitize_key($v) { return strtolower(preg_replace('/[^a-z0-9_-]/', '', (string)$v)); }
function wp_json_encode($v, $opts=0) { return json_encode($v, $opts); }
require_once __DIR__ . '/../includes/class-mad4b-scp-content-jobs.php';
require_once __DIR__ . '/../includes/class-mad4b-scp-semantic-content-field-contracts.php';
function check($c, $label) { if (!$c) {fwrite(STDERR, "FAIL $label\n"); exit(1);} }
$job=['job_id'=>'2df68bc3-e54c-4edb-9c47-1c8a00000123','job_revision'=>4,'state'=>'BLOCKED','stage'=>'KNOWLEDGE_DISPATCH','subject'=>'Royal Lily test','target_post_type'=>'tours-and-activities','language'=>'en','target_post_id'=>null];
$coverage=['ready'=>false,'missing_required_context_sets'=>['brand_strategy','tone_of_voice','editorial_guidelines'],'context_fingerprint'=>str_repeat('a',64),'authority_manifest_fingerprint'=>str_repeat('b',64),'registry_revision'=>7];
$route=['ready'=>false,'state'=>'RECONCILIATION_REQUIRED','next_ability'=>'context/review-queue','snapshot_sha256'=>str_repeat('c',64),'categories'=>[['category'=>'brand_strategy','state'=>'REVIEW_EXISTING_ASSET','next_ability'=>'context/review-queue','dependencies'=>[]],['category'=>'tone_of_voice','state'=>'WAIT_UPSTREAM_AUTHORITY','next_ability'=>'context/brand-core-control-loop','dependencies'=>['brand_strategy']],['category'=>'editorial_guidelines','state'=>'WAIT_UPSTREAM_AUTHORITY','next_ability'=>'context/brand-core-control-loop','dependencies'=>['brand_strategy','tone_of_voice']]]];
$blocked=MAD4B_SCP_Content_Jobs::dependency_reduce($job,$coverage,$route);
check($blocked['state']==='RECOVER_BRAND_CORE' && !$blocked['resume_ready'],'missing Brand blocks');
check(count($blocked['recovery_steps'])===3,'dependency chain complete');
check(!$blocked['auto_approve_unreviewed_assets'] && !$blocked['mutation_performed'],'read-only fail closed');
check($blocked['next_transition']===[],'blocked job not blindly mutated');
check($blocked['original_task']['subject']===$job['subject'],'job kept');
$coverage['ready']=true;$coverage['missing_required_context_sets']=[];
$route['ready']=true;$route['state']='READY';$route['categories']=[];
$ready=MAD4B_SCP_Content_Jobs::dependency_reduce($job,$coverage,$route);
check($ready['state']==='RESUME_READY' && $ready['resume_ready'],'resume ready');
check($ready['next_transition']['input']['job_id']===$job['job_id'],'same job');
check($ready['next_transition']['input']['expected_revision']===4,'revision CAS');
check($ready['next_transition']['input']['state']==='RUNNING','resumes without creating duplicate');
$job['state']='CANCELLED';$terminal=MAD4B_SCP_Content_Jobs::dependency_reduce($job,$coverage,$route);
check($terminal['state']==='TERMINAL' && !$terminal['resume_ready'],'terminal cannot resume');
$input=['brand_id'=>'brand','subject'=>str_repeat('Internal pending test subject ',8),'language'=>'en','country'=>'eg','content_type'=>'tour','target_post_type'=>'tours-and-activities','reason'=>'Track pending intake'];
$c=MAD4B_SCP_Semantic_Content_Field_Contracts::classify('mad4b/content-job-create',$input);
check(!empty($c['field_contract_known'])&&!$c['required']&&!$c['review_required'],'internal intake classified operational');
echo "content-job-dependency-recovery-contract: PASS\n";

// Scope-bound read failures are distinct from a verified empty inventory.
class WP_Error {
 public $code;public $message;public $data;
 public function __construct($code,$message='',$data=[]){$this->code=$code;$this->message=$message;$this->data=$data;}
}
function is_wp_error($x){return $x instanceof WP_Error;}
function absint($x){return abs((int)$x);}
define('ARRAY_A','ARRAY_A');
class MAD4B_SCP_Schema {
 static function critical_ready(){return true;}
 static function tables(){return ['content_jobs'=>'fixture_jobs','content_job_events'=>'fixture_events'];}
}
class MAD4B_SCP_Operational_Integrity {
 static function capture(){return ['scope'=>['site_uuid'=>'fixture-site','brand_ref'=>'fixture-brand','tenant_ref'=>'fixture-tenant']];}
}
class MAD4B_SCP_Identifiers {
 static function job_id($id){return preg_match('/^[a-f0-9-]{36}$/D',$id)?$id:'';}
}
class MAD4B_SCP_MCP_Provider_Readiness_Matrix {
 static $seen=[];
 static function preflight($input){self::$seen[]=$input;return ['read_only'=>true];}
}
class FixtureContentJobDB {
 public $last_error='';public $rows=[];public $record=[];public $queries=[];
 function prepare($sql,...$args){$this->queries[]=[$sql,$args];return $sql;}
 function get_results($sql,$mode){return $this->rows;}
 function get_row($sql,$mode){return $this->record;}
}
$wpdb=new FixtureContentJobDB;
$c=MAD4B_SCP_Content_Jobs::class;
$empty=$c::list_jobs(['limit'=>1]);
check($empty['inventory_read_verified']&&$empty['count']===0&&!$empty['zero_rows_clear_site_wide_doctor'],'verified scoped empty not global clearance');
$wpdb->rows=[['id'=>'1','job_revision'=>'2']];
$page=$c::list_jobs(['limit'=>1]);
check($page['limit_reached']&&$page['items'][0]['job_revision']===2,'bounded inventory and typed readback');
$wpdb->last_error='fixture database failure';
$r=$c::list_jobs([]);
check(is_wp_error($r)&&$r->code==='mad4b_content_job_inventory_unverified'&&$r->data['retryable']&&!$r->data['mutation_performed'],'failed list distinct from empty');
$id='2df68bc3-e54c-4edb-9c47-1c8a00000123';
$r=$c::get_job(['job_id'=>$id]);
check(is_wp_error($r)&&$r->code==='mad4b_content_job_read_unverified','failed read distinct from missing');
$wpdb->last_error='';$wpdb->record=['job_id'=>$id];$wpdb->rows=null;
$r=$c::get_events(['job_id'=>$id]);
check(is_wp_error($r)&&$r->code==='mad4b_content_job_events_unverified'&&!$r->data['history_complete'],'unavailable history is not empty');
$wpdb->rows=[];
$r=$c::get_events(['job_id'=>$id]);
check($r['history_read_verified']&&!$r['limit_reached']&&$r['count']===0,'verified empty event history');
foreach(['Fake Provider','Provider','a/b','a b',[],null] as $invalid){
 $r=$c::mcp_provider_preflight(['provider_id'=>$invalid]);
 check(is_wp_error($r)&&$r->code==='mad4b_content_job_provider_invalid','invalid provider not rewritten');
}
check(!MAD4B_SCP_MCP_Provider_Readiness_Matrix::$seen,'invalid provider never dispatched');
$r=$c::mcp_provider_preflight(['provider_id'=>'native_provider']);
check(!$r['mutation_performed']&&MAD4B_SCP_MCP_Provider_Readiness_Matrix::$seen===[['provider_id'=>'native_provider']],'exact provider observation only');
echo "PASS scoped ContentJob read failures, pagination and exact provider identity\n";
