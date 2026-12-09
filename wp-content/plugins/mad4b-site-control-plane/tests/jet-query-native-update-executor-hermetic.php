<?php
/** In-memory contract for the Control Plane ability bridge. No WP bootstrap. */
define('ABSPATH',__DIR__.'/');
define('ARRAY_A','ARRAY_A');
class WP_Error {
    private $code;
    public function __construct($code,$message=''){$this->code=$code;}
    public function get_error_code(){return $this->code;}
}
function is_wp_error($a){return $a instanceof WP_Error;}
$GLOBALS['admin']=true;$GLOBALS['certified']=true;
function current_user_can($cap){return $cap==='manage_options' && $GLOBALS['admin'];}
class MAD4B_SCP_Provider_Compatibility_Certification {
  public static function mutation_guard($provider,$ability){
    return $GLOBALS['certified'] && $provider==='jetengine' && $ability==='jetengine/update-existing-query' ? true : new WP_Error('not_eligible');
  }
}
class MAD4B_SCP_Jet_Query_Native_Term_Resolver {
  public static function find($tax,$slug,$language){
    return $tax==='tour-types'&&$slug==='combined-tours'&&$language==='en' ?
      ['id'=>2893,'taxonomy'=>$tax,'slug'=>$slug,'language_code'=>$language] : null;
  }
  public static function resolve($id,$tax) {
    return self::find($tax,'combined-tours','en');
  }
}
class MAD4B_SCP_Jet_Query_Bounded_Transaction {
  public static $prepares=0;public static $applies=0;public static $last_decision;
  public static function journal_state($row){return ['contract'=>'mad4b.jet-query.journal-state.v1','query_id'=>(string)$row['id'],'row_sha256'=>hash('sha256',serialize($row)),'args_base64'=>base64_encode($row['args'])];}
  public static function prepare($row,$decision,$resolver) {
    ++self::$prepares;self::$last_decision=$decision;
    if((string)($decision['before']??'')!=='0'||(string)($decision['local_term_id']??'')!=='2893')
      return new WP_Error('unqualified_initial_term');
    $args=unserialize($row['args']);$args['posts']['tax_query'][0]['terms']='2893';
    return ['source'=>$row,'prepared_decision'=>$decision,'candidate_raw_args'=>serialize($args)];
  }
  public static function apply_isolated($store,$prepared) {
    ++self::$applies;
    return ['changed'=>true,'before_sha256'=>hash('sha256',$prepared['source']['args']),
      'after_sha256'=>str_repeat('e',64),'cache_reset_ok'=>true,
      'rollback'=>['private_source_serialized'=>'DO_NOT_LEAK']];
  }
}
class MAD4B_SCP_Jet_Query_Wpdb_Transaction_Store {
  public $wpdb;
  public function __construct($wpdb,$native=null){$this->wpdb=$wpdb;}
}
class FakeDb {
  public $prefix='wp_';public $rows;public $read_count=0;
  public function __construct() {
    $this->rows=[['id'=>'186','status'=>'query','labels'=>'a:0:{}','args'=>serialize(
      ['query_type'=>'posts','posts'=>['post_type'=>['tours-and-activities'],
        'tax_query'=>[['_id'=>'514002','taxonomy'=>'tour-types','field'=>'term_id','operator'=>'IN','terms'=>'0']]]
      ])]];
  }
  public function prepare($sql,...$args){return json_encode(['sql'=>$sql,'args'=>$args]);}
  public function get_results($sql,$mode){
    ++$this->read_count;
    $v=json_decode($sql,true);
    if(!is_array($v)||$mode!==ARRAY_A)throw new RuntimeException('invalid mock query');
    return ($v['args'][0]??null)===186&&($v['args'][1]??null)==='query'?$this->rows:[];
  }
}
$wpdb=new FakeDb();
require dirname(__DIR__).'/includes/adapters/class-mad4b-scp-query-executor.php';
$input=['query_id'=>'186','expected_args_sha256'=>hash('sha256',$wpdb->rows[0]['args']),
 'taxonomy'=>'tour-types','term_slug'=>'combined-tours','language_code'=>'en'];
$pass=0;
function check($v,$msg){global $pass;if(!$v)throw new RuntimeException('ASSERTION_FAILED:'.$msg);++$pass;echo "PASS $msg\n";}
function code($x){return is_wp_error($x)?$x->get_error_code():null;}
function wp_json_encode($v,$flags=0){return json_encode($v,$flags);}
class MAD4B_SCP_Reversible_Adapter_Mutations {
 public static $context=[];
 static function current_mutation_context(){return self::$context;}
}
class MAD4B_SCP_Mutation_Manager {
 public static $record;
 static function get($id){return self::$record;}
}
$state=MAD4B_SCP_Jet_Query_Bounded_Transaction::journal_state($wpdb->rows[0]);
$target=['query_id'=>'186','term_identity'=>['taxonomy'=>'tour-types','slug'=>'combined-tours','language_code'=>'en']];
$raw=wp_json_encode(['contract'=>'mad4b.rollback.adapter.v1','adapter_id'=>'jetengine','ability'=>'jetengine/update-existing-query','restore_contract'=>'mad4b.rollback.jetengine-query.v1','target'=>$target,'state'=>$state],JSON_UNESCAPED_SLASHES|JSON_UNESCAPED_UNICODE);
$ctx=['contract'=>'mad4b.reversible-execution-context.v1','mutation_id'=>'fixture','ability'=>'jetengine/update-existing-query','adapter_id'=>'jetengine','provider'=>'jetengine','target_type'=>'jetengine-query','target_id'=>'186','before_sha256'=>hash('sha256',wp_json_encode($state,JSON_UNESCAPED_SLASHES|JSON_UNESCAPED_UNICODE)),'rollback_payload_sha256'=>hash('sha256',$raw)];
MAD4B_SCP_Reversible_Adapter_Mutations::$context=$ctx;
MAD4B_SCP_Mutation_Manager::$record=['mutation_id'=>'fixture','ability_name'=>$ctx['ability'],'status'=>'executing','provider'=>'jetengine','target_type'=>'jetengine-query','target_id'=>'186','before_sha256'=>$ctx['before_sha256'],'after_sha256'=>'','rollback_payload_sha256'=>$ctx['rollback_payload_sha256'],'rollback_payload'=>$raw];
$r=MAD4B_SCP_Query_Executor::update_existing_query($input);
check(is_array($r)&&$r['changed']===true,'Single native update ability accepted under mock certification');
check($r['query_id']==='186' && $r['local_term_id']==='2893','No source numeric term ID propagated');
check(!isset($r['rollback'])&&!isset($r['args'])&&!isset($r['candidate_raw_args']),'No serialized query or raw rollback receipt leaks');
check(MAD4B_SCP_Jet_Query_Bounded_Transaction::$applies===1,'Exactly one simulated executor call');
check(MAD4B_SCP_Jet_Query_Bounded_Transaction::$last_decision['field_path']==='args.posts.tax_query[0].terms','Only exact native term field passed');
check(MAD4B_SCP_Jet_Query_Bounded_Transaction::$last_decision['write_admitted']===false,'Planner has no authority side-channel');
$baseline=MAD4B_SCP_Jet_Query_Bounded_Transaction::$applies;
$GLOBALS['certified']=false;
check(code(MAD4B_SCP_Query_Executor::update_existing_query($input))==='query_update_provider_not_certified','Uncertified provider blocked');
check($wpdb->read_count===1,'Uncertified provider blocks before database read');
$GLOBALS['certified']=true;$GLOBALS['admin']=false;
check(code(MAD4B_SCP_Query_Executor::update_existing_query($input))==='query_update_admin_required','Non-admin blocked');
$GLOBALS['admin']=true;
$bad=$input;$bad['expected_args_sha256']=str_repeat('0',64);
check(code(MAD4B_SCP_Query_Executor::update_existing_query($bad))==='query_update_stale','Stale raw args preimage rejected');
$bad=$input;$bad['query_id']='999';
check(code(MAD4B_SCP_Query_Executor::update_existing_query($bad))==='query_update_identity_unresolved','Wrong query ID rejected');
$bad=$input;$bad['taxonomy']='tour-types_jet';
check(code(MAD4B_SCP_Query_Executor::update_existing_query($bad))==='query_update_local_term_ambiguous','Taxonomy alias rejected');
$bad=$input;$bad['language_code']='fr';
check(code(MAD4B_SCP_Query_Executor::update_existing_query($bad))==='query_update_local_term_ambiguous','Wrong WPML language rejected');
$bad=$input;$bad['term_slug']='not-combined-tours';
check(code(MAD4B_SCP_Query_Executor::update_existing_query($bad))==='query_update_local_term_ambiguous','Wrong slug rejected');
$bad=$input;$bad['query_id']='186 OR 1=1';
check(code(MAD4B_SCP_Query_Executor::update_existing_query($bad))==='query_update_invalid_input','SQL injection input denied');
$bad=$input;$bad['term_slug']='combined-tours;DROP';
check(code(MAD4B_SCP_Query_Executor::update_existing_query($bad))==='query_update_invalid_input','Invalid semantic slug rejected');
$wpdb->rows[0]['args']=serialize(['query_type'=>'posts','posts'=>['tax_query'=>[['taxonomy'=>'tour-types_jet','terms'=>'0']]]]);
$bad=$input;$bad['expected_args_sha256']=hash('sha256',$wpdb->rows[0]['args']);
check(code(MAD4B_SCP_Query_Executor::update_existing_query($bad))==='query_update_invalid_clause','Wrong native query clause denied');
check(MAD4B_SCP_Jet_Query_Bounded_Transaction::$applies===$baseline,'Every invalid call prevented simulated update');
echo "TOTAL=$pass PASS ISOLATED_BRIDGE_NO_WORDPRESS_MUTATION\n";
