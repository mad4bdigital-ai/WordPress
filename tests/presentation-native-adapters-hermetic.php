<?php
namespace Jet_Engine\Query_Builder {
 class Manager {
  public static $instance;
  public $queries=[];
  public $listings;
  public static function instance(){return self::$instance;}
  public function get_query_by_id($id){return $this->queries[$id]??false;}
 }
}
namespace Jet_Engine\Relations\Query_Builder {
 class Relations_Query {
  public $id=7;public $final_query=['rel_id'=>3,'rel_object'=>'child_object','rel_object_from'=>'current_object'];
  public $object=10;public function get_query_hash_args(){return ['rel_object_id'=>10];}
  public function get_object_id($args){return $this->object;}
 }
}
namespace Jet_Engine\Modules\Dynamic_Visibility {
 class Module {
  public static $instance;
  public static function instance(){return self::$instance;}
 }
 class Condition_Checker {
  public function prevent_check(){return $GLOBALS['prevent']??false;}
  public function check_cond($settings,$display){$GLOBALS['checker_calls']++;if(($display['jedv_conditions'][0]['jedv_condition']??null)==='exists')return !empty($display['jedv_conditions'][0]['jedv_field']);return $GLOBALS['native_visible'];}
 }
}
namespace {
 define('ABSPATH',__DIR__);
 require dirname(__DIR__).'/wp-content/plugins/mad4b-site-control-plane/includes/class-mad4b-scp-presentation-integrity.php';
 class WP_Error {}
 class WP_Post {public $ID;public $post_status='publish';public $post_password='';public $post_type='post';public $post_parent=0;public function __construct(int $id){$this->ID=$id;}}
 class WP_Term {public int $term_id;public function __construct(public int $term_taxonomy_id,public string $taxonomy='fixture_tax') {$this->term_id=$term_taxonomy_id;}}
 class WP_Tax_Query {public $primary_table;public $primary_id_column;public function __construct(public array $queries){} public function get_sql_for_clause(&$c,$p){$c['field']='term_taxonomy_id';if(!empty($c['include_children'])&&in_array(1,$c['terms']))$c['terms'][]=2;}}
 class WP_Meta_Query {public function __construct(public array $queries){}}
 function taxonomy_exists($t){return $t==='fixture_tax';}
 function get_object_term_cache($id,$tax){return $GLOBALS['fixture_terms'][$id]??false;}
 function wp_cache_get($id,$group){return $GLOBALS['fixture_meta'][$id]??false;}
 class WP_Query {
  public $tax_query=null;public $meta_query=null;public $posts=null;
  public function __construct(public array $query_vars,private bool $singular=false,private bool $home=false){}
  public function get($key){return $this->query_vars[$key]??null;}
  public function is_singular(){return $this->singular;}
  public function is_home(){return $this->home;}
 }
 class WP_Term_Query {public function __construct(public array $query_vars){}}
 function is_post_publicly_viewable($post){return $post->ID!==99;}

 function is_wp_error($v){return $v instanceof WP_Error;}
 function did_action($h){return ($GLOBALS['actions_ready']??true)?1:0;}
 function is_admin(){return $GLOBALS['admin']??false;}
 function add_action($hook,$cb,$priority=10,$args=1){$GLOBALS['hooks'][$hook][]=$cb;}
 function add_filter($hook,$cb,$priority=10,$args=1){$GLOBALS['filters'][$hook][]=$cb;}
 function apply_filters($hook,$v,...$args){foreach($GLOBALS['filters'][$hook]??[] as $cb)$v=$cb($v,...$args);return $v;}
 function get_option($key,$default=null){return $key==='zero'?0:($key==='sticky_posts'?($GLOBALS['sticky_posts']??[]):$default);}
 function get_post($id){return $id===12?(object)['post_type'=>'attachment']:null;}
 function jet_engine(){return $GLOBALS['engine'];}
 function check($v,$msg){if(!$v)throw new RuntimeException($msg);}
 class NativeQuery {public $id=5;public function get_items(){throw new RuntimeException('audit must not execute query');}}
 class Relation {
  public function get_children($id,$format){return $id===9?[]:[$id+1];}
  public function get_parents($id,$format){return false;}
  public function get_object_type_for($direction){return new class{public function get_name(){return 'posts';}};}
  public function get_object_name_for($direction){return 'post';}
 }
 class RelationData {public function get_raw(){if(!empty($GLOBALS['relation_db_error'])){$GLOBALS['wpdb']=(object)['last_error'=>'fixture database error'];return [];}return [['id'=>3],['id'=>4]];}}
 class RelationManager {
  public $data;
  public function __construct(){$this->data=new RelationData;}
  public function get_active_relations($id){return $id===3?new Relation:false;}
 }
 class Registry {public function get_condition($id){return in_array($id,['registered','exists','query-has-items','query-has-not-items'],true)?new \stdClass:false;}}
 class Element {
  public $rule='registered';
  public function get_settings(){return ['jedv_enabled'=>true,'jedv_relation'=>'OR'];}
  public function get_settings_for_display(){return ['jedv_conditions'=>[['jedv_condition'=>$this->rule]]];}
 }
 $manager=new \Jet_Engine\Query_Builder\Manager;
 $manager->listings=(object)['source'=>'native-fixture-query'];
 \Jet_Engine\Query_Builder\Manager::$instance=$manager;
 $query=new NativeQuery;$manager->queries[5]=$query;
 $GLOBALS['engine']=(object)['relations'=>new RelationManager];
 \Jet_Engine\Modules\Dynamic_Visibility\Module::$instance=(object)['conditions'=>new Registry];
 $GLOBALS['checker_calls']=0;$GLOBALS['native_visible']=false;
 $a='MAD4B_SCP_Native_Presentation_Adapters';$c='MAD4B_SCP_Presentation_Runtime_Behavior';
 $a::register();
 $ctx=['complete'=>true,'context_digest'=>'context'];
 $base=['component_key'=>'element'];
 $resolve=static fn($provider,$binding)=>$c::resolve($base+['provider'=>$provider,'binding'=>$binding],$ctx);
 check($resolve('wordpress_native_data',['type'=>'option','key'=>'zero'])['data_state']==='AVAILABLE','zero option');
 check($resolve('wordpress_native_data',['type'=>'option','key'=>'absent'])['data_state']==='MISSING','absent option');
 check($resolve('wordpress_native_data',['type'=>'attachment','object_id'=>12])['media_delivery_verified']===false,'record not delivery');
 check($resolve('wordpress_native_data',['type'=>'attachment','object_id'=>13])['data_state']==='REFERENCE_BROKEN','broken media reference');
 $binding=['query_id'=>5,'runtime_instance'=>$query];
 check($resolve('jetengine_query_data',$binding)['data_state']==='UNRESOLVED','unobserved query not executed');
 check($resolve('jetengine_query_data',['query_id'=>6])['data_state']==='REFERENCE_BROKEN','native missing query');
 check(MAD4B_SCP_Native_Policy_Contracts::register('fixture_selection.v2',['lane'=>'transformation','identity'=>'public_posts','projection'=>'ordered_keep']),'register fixture descriptor');
 $a::observe_queries();$a::query_started($query,false);$binding['execution_sequence']=$a::query_execution_sequence($query);
 check($resolve('jetengine_query_data',$binding)['data_state']==='PENDING','pending query');
 $items=[(object)['private_data'=>'secret']];
 check($a::query_finished($items,$query)===$items,'query result unchanged');
 $r=$resolve('jetengine_query_data',$binding);
 check($r['data_state']==='AVAILABLE'&&$r['count']===1&&!str_contains(json_encode($r),'secret'),'observed count only');
 $a::query_started($query,true);$a::query_finished([],$query);
 check($resolve('jetengine_query_data',$binding)['data_state']==='UNRESOLVED','previous execution token stale');
 $binding['execution_sequence']=$a::query_execution_sequence($query);
 check($resolve('jetengine_query_data',$binding)['data_state']==='EMPTY','observed native empty');
 $clone=clone $query;
 check($resolve('jetengine_query_data',['query_id'=>5,'runtime_instance'=>$clone])['data_state']==='UNRESOLVED','query instance isolated');
 $a::query_started($query);$a::query_finished(new WP_Error,$query);$binding['execution_sequence']=$a::query_execution_sequence($query);
 check($resolve('jetengine_query_data',$binding)['data_state']==='QUERY_ERROR','native query error');
 foreach([[3,9,'children','RELATION_EMPTY'],[3,10,'children','AVAILABLE'],[3,9,'parents','UNRESOLVED'],[4,9,'children','UNRESOLVED'],[6,9,'children','RELATION_MISSING']] as [$id,$obj,$direction,$state])
  check($resolve('jetengine_relation_data',['relation_id'=>$id,'object_id'=>$obj,'direction'=>$direction])['data_state']===$state,'relation '.$state);
 $GLOBALS['relation_db_error']=true;
 check($resolve('jetengine_relation_data',['relation_id'=>6,'object_id'=>9,'direction'=>'children'])['data_state']==='UNRESOLVED','relation inventory database error cannot establish absence');
 unset($GLOBALS['relation_db_error'],$GLOBALS['wpdb']);
 $element=new Element;
 $layer=['provider'=>'jetengine_dynamic_visibility','mandatory'=>true,'binding'=>['element_instance'=>$element,'evaluate_native'=>true]];
 $gate=$c::resolve_visibility_layers($base,$ctx,[$layer]);
 check($gate['complete']&&$gate['visibility']==='hidden','native deny');
 $actual=['component_key'=>'element','context_digest'=>'context','complete'=>true,'lifecycle'=>'settled','visible'=>false];
 $result=MAD4B_SCP_Presentation_Integrity_V1::evaluate_runtime_behavior($base+['visibility_layers'=>[$layer]],$ctx,$actual);
 check($result['result']['classification']==='EXPECTED_HIDDEN','integrated mandatory gate');
 $GLOBALS['native_visible']=true;
 check($c::resolve_visibility_layers($base,$ctx,[$layer])['visibility_gate']==='allow','native allow is not render proof');
 $element->rule='unknown';$before=$GLOBALS['checker_calls'];
 check($c::resolve_visibility_layers($base,$ctx,[$layer])['visibility_gate']==='unresolved'&&$GLOBALS['checker_calls']===$before,'unregistered condition not silently skipped');
 $render=(object)['query_vars'=>['request'=>['query_id'=>5]],'listing_query_id'=>5];$otherRender=clone $render;
 check($a::query_observation($query)!==null,'settled native query observation');
 $a::listing_query_bound($query,[],$render);
 $ordinal=$a::listing_observation_ordinal($render);
 $a::query_started($query);$a::query_finished($items,$query);
 check($a::listing_query_consumed($items,[],$render)===$items,'native listing output unchanged');
 $observed=$a::listing_query_observation($render,$ordinal);
 check($observed['state']==='COUNT_OBSERVED'&&$observed['count']===1&&!$observed['result_identity_verified'],'exact render count not semantic proof');
 check($a::listing_query_observation($otherRender,$ordinal)['state']==='UNRESOLVED','different render object rejected');
 $a::query_started($query);$a::query_finished([],$query);
 check($a::listing_query_observation($render,$ordinal)['state']==='UNRESOLVED','later execution invalidates older observation');
 $a::listing_query_bound($query,[],$render);$next=$a::listing_observation_ordinal($render);
 $a::query_started($query);$a::query_finished([],$query);
 $a::listing_query_consumed([],[],$render);
 check($a::listing_query_observation($render,$next)['count']===0,'empty native listing');
 check($a::listing_query_observation($render,$ordinal)['state']==='UNRESOLVED','old render ordinal rejected');
 $a::listing_query_bound($query,[],$render);
 $a::query_started($query);$a::query_finished($items,$query);
 $a::query_started($query);$a::query_finished($items,$query);
 $a::listing_query_consumed($items,[],$render);
 check($a::listing_query_observation($render,$a::listing_observation_ordinal($render))['state']==='UNRESOLVED','multiple executions ambiguous');
 $a::listing_query_bound($query,[],$render);
 $a::query_started($query);$a::query_finished($items,$query);
 $a::listing_query_consumed([],[],$render);
 check($a::listing_query_observation($render,$a::listing_observation_ordinal($render))['count_matches']===false,'count drift retained as diagnostic');
 $p1=new WP_Post(11);$p2=new WP_Post(12);$p2->post_type='page';$p2->post_parent=9;
 $selectorCases=[
  [['post_type'=>'post','post__in'=>[11],'post_parent'=>0],[$p1],'SELECTORS_MATCH',1,0],
  [['post_type'=>'post','post__in'=>[11],'post_parent'=>0],[$p1,$p2],'SELECTOR_MISMATCH',2,1],
  [['post__not_in'=>['12']],[$p2],'SELECTOR_MISMATCH',1,1],
  [['post__in'=>[11],'post__not_in'=>[11]],[$p1],'SELECTORS_MATCH',1,0],
  [['post_type'=>'any','post__in'=>[]],[$p1],'UNRESOLVED',0,0],
  [['post__in'=>[11]],[],'UNRESOLVED',0,0],
  [['post_type'=>'post'],[new WP_Post(99)],'UNRESOLVED',0,0],
  [['p'=>11,'post__in'=>[12]],[$p1],'UNRESOLVED',0,0]
 ];
 foreach($selectorCases as [$vars,$posts,$state,$checked,$mismatch]){
  $native=new WP_Query($vars);$a::query_started($query);
  check($a::observe_wp_query($native,$query)===$native,'native query not altered');
  check($a::query_finished($posts,$query)===$posts,'selector check never changes items');
  $obs=$a::query_observation($query)['selector_observation'];
  check($obs['state']===$state&&$obs['checked_items']===$checked&&$obs['mismatched_items']===$mismatch&&!$obs['certifies_semantics'],'explicit native selector state '.$state);
  check(!str_contains(json_encode($obs),'[11]'),'selector values not exported');
 }
 foreach(['cached','multiple','singular','sticky','unobserved'] as $kind){
  $a::query_started($query,$kind==='cached');
  $GLOBALS['sticky_posts']=$kind==='sticky'?[11]:[];
  $native=new WP_Query(['post_type'=>'post'],$kind==='singular',$kind==='sticky');
  if($kind!=='unobserved')$a::observe_wp_query($native,$query);
  if($kind==='multiple')$a::observe_wp_query($native,$query);
  $a::query_finished([$p1],$query);
  check($a::query_observation($query)['selector_observation']['state']==='UNRESOLVED','ambiguous or unavailable '.$kind);
 }
 foreach(['preflight','preflight-reused','preflight-duplicate','preflight-cached'] as $kind){
  $a::listing_query_bound($query,[],$render);$native=new WP_Query(['post_type'=>'post','post__in'=>[11]]);
  $a::observe_wp_query($native,$query);
  if($kind==='preflight-duplicate')$a::observe_wp_query($native,$query);
  $a::query_started($query,$kind==='preflight-cached');$a::query_finished([$p1],$query);
  if($kind==='preflight-reused'){$a::query_started($query);$a::query_finished([$p1],$query);}
  check($a::query_observation($query)['selector_observation']['state']===($kind==='preflight'?'SELECTORS_MATCH':'UNRESOLVED'),'exact one-use native preflight '.$kind);
  $a::discard_listing_observation($render);
 }
 $GLOBALS['wpdb']=(object)['posts'=>'fixture_posts','last_error'=>''];
 $GLOBALS['fixture_terms']=[11=>[new WP_Term(2)],12=>[new WP_Term(3)]];
 $GLOBALS['fixture_meta']=[11=>['price'=>['20.1234','30.0000']],12=>['price'=>['10']]];
 $taxClause=['taxonomy'=>'fixture_tax','terms'=>[1],'field'=>'term_id','operator'=>'IN','include_children'=>true];
 $metaClause=['key'=>'price','type'=>'DECIMAL(16,4)','compare'=>'BETWEEN','value'=>['20.1234','20.1234']];
 $p2->post_type='post';
 $checkCompound=static function($tax,$meta,$posts)use($a,$query){
  $n=new WP_Query([]);$n->tax_query=new WP_Tax_Query($tax);$n->meta_query=new WP_Meta_Query($meta);
  $a::query_started($query);$a::observe_wp_query($n,$query);$a::query_finished($posts,$query);
  return $a::query_observation($query)['selector_observation'];
 };
 $r=$checkCompound([$taxClause],[$metaClause],[$p1,$p2]);
 check($r['selectors']===['tax_query','meta_query']&&$r['mismatched_items']===1,'hierarchy and exact decimal conjunction');
 $r=$checkCompound(['relation'=>'OR',$taxClause,['taxonomy'=>'fixture_tax','operator'=>'IN','terms'=>[3],'field'=>'term_id','include_children'=>false]],[],[$p1,$p2]);
 check($r['state']==='SELECTORS_MATCH','taxonomy OR');
 $r=$checkCompound([],['relation'=>'AND',['relation'=>'OR',$metaClause,['key'=>'price','type'=>'SIGNED','compare'=>'=','value'=>10]],['key'=>'price','type'=>'DECIMAL(16,4)','compare'=>'>=','value'=>10]],[$p1,$p2]);
 check($r['state']==='SELECTORS_MATCH','nested numeric OR/AND and multivalue existence');
 $bad=$metaClause;$bad['value']=['20.12345','20.12345'];
 check($checkCompound([],[$bad],[$p1])['state']==='UNRESOLVED','rounding not inferred');
 $bad=$metaClause;$bad['compare']='LIKE';
 check($checkCompound([],['relation'=>'OR',$metaClause,$bad],[$p1])['state']==='UNRESOLVED','unsupported OR branch not partially asserted');
 unset($GLOBALS['fixture_meta'][12]);
 check($checkCompound([],[$metaClause],[$p1,$p2])['state']==='UNRESOLVED','missing native cache is not false');
 unset($GLOBALS['fixture_terms'],$GLOBALS['fixture_meta'],$GLOBALS['wpdb']);
 $relQuery=new \Jet_Engine\Relations\Query_Builder\Relations_Query;
 $relationCases=[
  ['valid',10,'current_object',false,[$p1],'SELECTORS_MATCH'],
  ['wrong member',10,'current_object',false,[$p2],'SELECTOR_MISMATCH'],
  ['changed object',12,'current_object',false,[$p1],'UNRESOLVED'],
  ['unsupported source',10,'query_var',false,[$p1],'UNRESOLVED'],
  ['cached',10,'current_object',true,[$p1],'UNRESOLVED']
 ];
 foreach($relationCases as [$label,$object,$source,$cached,$rows,$expected]){
  $relQuery->object=$object;$relQuery->final_query['rel_object_from']=$source;
  $a::query_started($relQuery,$cached);check($a::query_finished($rows,$relQuery)===$rows,'relation observer preserves results');
  $r=$a::query_observation($relQuery)['selector_observation'];
  check($r['state']===$expected,'relation predicate '.$label);
  check(!$r['certifies_semantics'],'relation is not whole-result proof');
 }
 $p3=new WP_Post(13);
 foreach([
  [[$p1,$p2],[$p1,$p2],'EXACT_SEQUENCE',0,0],
  [[$p1,$p2],[$p1],'MEMBERSHIP_DIFFERS',1,0],
  [[$p1,$p2],[$p1,$p3],'MEMBERSHIP_DIFFERS',1,1],
  [[$p1,$p2],[$p2,$p1],'ORDER_DIFFERS',0,0],
  [[$p1,$p2],[],'MEMBERSHIP_DIFFERS',2,0],
  [[],[],'EXACT_SEQUENCE',0,0],
  [[$p1,$p2],[$p1,$p1],'MEMBERSHIP_DIFFERS',1,1],
  [[new WP_Post(99)],[$p1],'UNRESOLVED',null,null],
 ] as [$nativeItems,$finalItems,$state,$missing,$extra]){
  $a::listing_query_bound($query,[],$render);
  $native=new WP_Query(['post_type'=>'post']);$native->posts=$nativeItems;
  $a::observe_wp_query($native,$query);
  $a::query_started($query);$a::query_finished($finalItems,$query);
  $a::listing_query_consumed($finalItems,[],$render);
  $r=$a::listing_query_observation($render,$a::listing_observation_ordinal($render))['native_page_delta'];
  check($r['state']===$state&&$r['missing']===$missing&&$r['extra']===$extra&&!$r['certifies_result_universe']&&!$r['classifies_authored_filters'],'native page delta '.$state);
  check(!isset($r['ids']),'native page IDs not exported');
  $a::discard_listing_observation($render);
 }
 foreach(['duplicate','cached','reused','pending'] as $mode){
  $a::listing_query_bound($query,[],$render);
  $native=new WP_Query(['post_type'=>'post']);$native->posts=[$p1,$p2];
  if($mode==='pending')$a::query_started($query);
  $a::observe_wp_query($native,$query);
  if($mode==='duplicate')$a::observe_wp_query($native,$query);
  if($mode!=='pending')$a::query_started($query,$mode==='cached');
  $a::query_finished([$p1],$query);
  if($mode==='reused'){$a::query_started($query);$a::query_finished([$p1],$query);}
  $delta=$a::query_observation($query)['native_page_delta'];
  check($delta['state']===($mode==='pending'?'MEMBERSHIP_DIFFERS':'UNRESOLVED'),'native page delta lifecycle '.$mode);
  $a::discard_listing_observation($render);
 }
 foreach([
  ['match',[$p1,$p2],[$p1],[$p1], [true,false],'OWNER_POLICY_MATCH'],
  ['wrong',[$p1,$p2],[$p2],[$p2], [true,false],'OWNER_POLICY_MISMATCH'],
  ['before',[$p2,$p1],[$p2],[$p2], [true,false],'UNRESOLVED'],
  ['after',[$p1,$p2],[$p1],[$p2], [true,false],'UNRESOLVED'],
  ['duplicate',[$p1,$p2],[$p1],[$p1], [true,false],'UNRESOLVED'],
  ['invalid',[$p1,$p2],[$p1],[$p1], [1,0],'UNRESOLVED'],
 ] as [$label,$input,$output,$final,$decisions,$expected]){
   $a::listing_query_bound($query,[],$render);
   $native=new WP_Query(['post_type'=>'post']);$native->posts=[$p1,$p2];
   $a::observe_wp_query($native,$query);$a::query_started($query);
   $a::observe_policy_transformation($query,'service_channel_visibility.v1',$input,$output,$decisions);
   if($label==='duplicate')$a::observe_policy_transformation($query,'service_channel_visibility.v1',$input,$output,$decisions);
   $a::query_finished($final,$query);$a::listing_query_consumed($final,[],$render);
   $receipt=$a::listing_query_observation($render,$a::listing_observation_ordinal($render));
   $policy=$receipt['policy_observation'];
   check($policy['state']===$expected&&!$policy['certifies_pagination']&&!$policy['certifies_result_universe'],'policy transformation '.$label);
   check(!array_key_exists('input',$policy)&&!array_key_exists('expected',$policy),'policy identity privacy');
   $a::discard_listing_observation($render);
 }
 foreach(['match','empty','gap','mismatch','duplicate','unknown','late','cached','nested'] as $mode){
   $a::listing_query_bound($query,[],$render);
   $native=new WP_Query(['post_type'=>'post']);$native->posts=[$p1,$p2,$p3];
   $a::observe_wp_query($native,$query);$a::query_started($query,$mode==='cached');
   if($mode==='nested')$a::query_started($query);
   $a::observe_policy_transformation($query,'service_channel_visibility.v1',[$p1,$p2,$p3],[$p1,$p2],[true,true,false]);
   $input=$mode==='gap'?[$p2,$p1]:[$p1,$p2];
   $output=$mode==='empty'?[]:($mode==='mismatch'?[$p2]:[$p1]);
   $decisions=$mode==='empty'?[false,false]:[true,false];
   $policy=$mode==='duplicate'?'service_channel_visibility.v1':($mode==='unknown'?'unreviewed_policy.v1':'recommendation_audience_visibility.v1');
   $a::observe_policy_transformation($query,$policy,$input,$output,$decisions);
   $final=$mode==='late'?[$p1,$p2]:$output;
   $a::query_finished($final,$query);
   if($mode==='nested')$a::query_finished($final,$query);
   $r=$a::query_observation($query)['policy_observation'];
   $expected=match($mode){'match','empty'=>'OWNER_POLICY_MATCH','mismatch'=>'OWNER_POLICY_MISMATCH','cached','nested'=>null,default=>'UNRESOLVED'};
   check(($r['state']??null)===$expected,'chain '.$mode);
   if(in_array($mode,['match','empty','mismatch'],true)){
    check(count($r['stages'])===2&&$r['stages'][0]['output_count']===$r['stages'][1]['input_count']&&
        $r['input_count']===3&&$r['output_count']===count($final)&&$r['removed']===(3-count($final))&&
        !$r['certifies_pagination']&&!$r['certifies_result_universe'],'chain conservation '.$mode);
    foreach($r['stages'] as $stage)check(!isset($stage['input'],$stage['output'],$stage['expected']),'stage IDs not exported');
   }
   $a::discard_listing_observation($render);
 }
 $terms=[new WP_Term(21,'destinations'),new WP_Term(22,'destinations'),new WP_Term(23,'destinations')];
 $termQuery=(object)['query_type'=>'terms'];
 foreach(['match','tie','missing','extra','before','after','bad-score','wrong-taxonomy','cached','duplicate-entry'] as $mode){
   $a::query_started($termQuery,$mode==='cached');
   $a::observe_term_policy_entry($terms,$termQuery);
   if($mode==='duplicate-entry')$a::observe_term_policy_entry($terms,$termQuery);
   $input=$mode==='before'?array_reverse($terms):$terms;
   if($mode==='wrong-taxonomy')$input=[new WP_Term(21,'other'),$terms[1],$terms[2]];
   $output=match($mode){
    'tie'=>[$terms[2],$terms[1],$terms[0]],
    'missing'=>[$terms[1],$terms[0]],
    'extra'=>[$terms[1],$terms[0],$terms[2],$terms[2]],
    default=>[$terms[1],$terms[0],$terms[2]]
   };
   $a::observe_policy_transformation($termQuery,'destination_demand_order.v1',$input,$output,$mode==='bad-score'?[1,-1,1]:[1,2,1]);
   $a::query_finished($mode==='after'?array_reverse($output):$output,$termQuery);
   $r=$a::query_observation($termQuery)['policy_observation'];
   $expected=match($mode){'match'=>'OWNER_POLICY_MATCH','tie','missing','extra'=>'OWNER_POLICY_MISMATCH','cached'=>null,default=>'UNRESOLVED'};
   check(($r['state']??null)===$expected,'ranking '.$mode);
   if($mode==='match')check($r['baseline']==='PROVIDER_FILTER_ENTRY'&&$r['identity_kind']==='destination_terms'&&$r['removed']===0&&!$r['certifies_pagination'],'ranking scope');
 }
 foreach(['match','gap','rank-wrong','empty','mixed-kind'] as $mode){
   $a::query_started($termQuery);$a::observe_term_policy_entry($terms,$termQuery);
   $filtered=$mode==='empty'?[]:[$terms[0],$terms[1]];
   $a::observe_policy_transformation($termQuery,'destination_featured_tour_eligibility.v1',$terms,$filtered,$mode==='empty'?[false,false,false]:[true,true,false]);
   $final=$filtered;
   if($mode!=='empty'){
    $input=$mode==='gap'?[$terms[0],$terms[2]]:$filtered;
    $final=$mode==='rank-wrong'?$filtered:array_reverse($input);
    if($mode==='mixed-kind'){
     $a::observe_policy_transformation($termQuery,'service_channel_visibility.v1',[$p1,$p2],[$p1],[true,false]);
    }else $a::observe_policy_transformation($termQuery,'destination_demand_order.v1',$input,$final,[0,2]);
   }
   $a::query_finished($final,$termQuery);
   $r=$a::query_observation($termQuery)['policy_observation'];
   $expected=match($mode){'match','empty'=>'OWNER_POLICY_MATCH','rank-wrong'=>'OWNER_POLICY_MISMATCH',default=>'UNRESOLVED'};
   check($r['state']===$expected,'destination filter-rank '.$mode);
   if($mode==='match')check(count($r['stages'])===2&&$r['input_count']===3&&$r['output_count']===2&&$r['removed']===1,'destination chain counts');
 }
 foreach(['match','outside','empty','wrong-empty','wrong-intersection','start-drift','end-drift','duplicate','cached','reuse','unknown'] as $mode){
   $q=(object)['query_type'=>'terms','final_query'=>['taxonomy'=>['destinations'],'include'=>[21]]];
   $prior=[21,23];$allowed=[21,22];$applied=[21];$result=[$terms[0]];
   if(in_array($mode,['empty','wrong-empty'],true)){$prior=[23];$applied=[0];$result=$mode==='empty'?[]:[$terms[0]];}
   if($mode==='outside')$result=[$terms[1]];
   if($mode==='wrong-intersection')$applied=[22];
   $q->final_query['include']=$applied;
   $policy=$mode==='unknown'?'unknown.v1':'destination_related_scope.v1';
   $a::observe_include_scope($q,$policy,$prior,$allowed,$applied);
   if($mode==='duplicate')$a::observe_include_scope($q,$policy,$prior,$allowed,$applied);
   if($mode==='start-drift')$q->final_query['include']=[22];
   $a::query_started($q,$mode==='cached');
   if($mode==='start-drift')$q->final_query['include']=$applied;
   if($mode==='end-drift')$q->final_query['include']=[22];
   $a::query_finished($result,$q);
   if($mode==='reuse'){$a::query_started($q);$a::query_finished($result,$q);}
   $r=$a::query_observation($q)['include_scope_observation'];
   $expected=match($mode){'match','empty'=>'OWNER_SCOPE_MATCH','outside','wrong-empty','wrong-intersection'=>'OWNER_SCOPE_MISMATCH','cached','reuse'=>null,default=>'UNRESOLVED'};
   check(($r['state']??null)===$expected,'include scope '.$mode);
   if($mode==='match')check($r['allowed_count']===1&&$r['returned_count']===1&&$r['outside_count']===0&&!$r['certifies_native_sql']&&!$r['certifies_pagination'],'include scope counts');
 }
 foreach(['match','duplicate','nested','outside','drift','repeated-endpoint','reset'] as $mode){
   $q=new WP_Term_Query(['taxonomy'=>['destinations'],'include'=>[21]]);
   $a::native_wp_policy_begin($q);
   $a::native_wp_policy_scope($q,'home_destination_include.v1',[21,23],[21,22],[21]);
   if($mode==='duplicate')$a::native_wp_policy_scope($q,'home_destination_include.v1',[21,23],[21,22],[21]);
   if($mode==='nested'){$a::native_wp_policy_begin($q);$a::native_wp_policy_scope($q,'home_destination_include.v1',[21],[21],[21]);}
   if($mode==='drift')$q->query_vars['include']=[22];
   $a::native_wp_policy_terms($mode==='outside'?[$terms[1]]:[$terms[0]],[],[],$q);
   if($mode==='repeated-endpoint')$a::native_wp_policy_terms([$terms[0]],[],[],$q);
   if($mode==='reset')$a::native_wp_policy_begin($q);
   $r=$a::native_wp_scope_observation($q);
   $expected=match($mode){'match'=>'OWNER_SCOPE_MATCH','outside'=>'OWNER_SCOPE_MISMATCH','reset'=>null,default=>'UNRESOLVED'};
   check(($r['state']??null)===$expected,'native WP term '.$mode);
 }
 foreach(['match','expanded','outside','empty'] as $mode){
   $q=new WP_Query(['post_type'=>$mode==='empty'?['__service_not_available__']:['post']]);
   $a::native_wp_policy_begin($q);
   $a::native_wp_policy_scope($q,'service_post_type_scope.v1',['post','transportations'],
    $mode==='empty'?[]:($mode==='expanded'?['properties']:['post']),$q->query_vars['post_type']);
   $outside=new WP_Post(43);$outside->post_type='transportations';
   $a::native_wp_policy_posts($mode==='empty'?[]:($mode==='outside'?[$outside]:[$p1]),$q);
   $r=$a::native_wp_scope_observation($q);
   $expected=match($mode){'match','empty'=>'OWNER_SCOPE_MATCH','outside'=>'OWNER_SCOPE_MISMATCH',default=>'UNRESOLVED'};
   check($r['state']===$expected,'native WP post '.$mode);
 }
 foreach(['match','preflight','late-native','late-provider','late-consumer','duplicate','replay','cached'] as $mode){
   $native=new WP_Query(['post_type'=>['post']]);$native->posts=[$p1];
   $a::native_wp_policy_begin($native);
   $a::native_wp_policy_scope($native,'service_post_type_scope.v1',['post','transportations'],['post'],['post']);
   $a::native_wp_policy_posts([$p1],$native);
   if($mode==='late-native')$native->posts=[$p2];
   $a::listing_query_bound($query,[],$render);
   if($mode!=='preflight')$a::query_started($query,$mode==='cached');
   $a::observe_wp_query($native,$query);
   if($mode==='duplicate')$a::observe_wp_query($native,$query);
   if($mode==='preflight')$a::query_started($query);
   $final=$mode==='late-provider'?[$p2]:$native->posts;
   $a::query_finished($final,$query);
   $r=$a::query_observation($query)['native_wp_scope_observation'];
   $a::listing_query_consumed($mode==='late-consumer'?[$p2]:$final,[],$render);
   $receipt=$a::listing_query_observation($render,$a::listing_observation_ordinal($render));
   $expected=in_array($mode,['match','preflight','replay','late-consumer'],true)?'EXACT_SEQUENCE':($mode==='late-provider'?'UNRESOLVED':null);
   check(($r['provider_binding']??null)===$expected,'WP provider scope '.$mode);
   check(($receipt['native_wp_scope_observation']['provider_binding']??null)===($mode==='late-consumer'?null:$expected),'WP listing scope '.$mode);
   if($mode==='replay'){
     $a::query_started($query);$a::observe_wp_query($native,$query);$a::query_finished($final,$query);
     check($a::query_observation($query)['native_wp_scope_observation']===null,'WP scope receipt single use');
   }
   $a::discard_listing_observation($render);
 }
 echo "NATIVE_WP_PROVIDER_SCOPE: PASS exact identity, preflight, drift and single-use receipt\n";
 echo "NATIVE_WP_SCOPE_POLICY: PASS native endpoint identity, duplicate, nested, reset and mismatch\n";
 echo "NATIVE_DESTINATION_INCLUDE_SCOPE: PASS intersection, empty, outside membership, drift, duplicate, cached and replay\n";
 echo "NATIVE_DESTINATION_FILTER_RANK_CHAIN: PASS membership, empty, ordering, gap and mixed identity\n";
 echo "NATIVE_DESTINATION_RANK_POLICY: PASS stable ties, membership, lifecycle and drift\n";
 $extensionQuery=new NativeQuery;
 $native=new WP_Query(['post_type'=>'post']);$native->posts=[$p1,$p2];
 $a::query_started($extensionQuery);$a::observe_wp_query($native,$extensionQuery);
 $a::observe_policy_transformation($extensionQuery,'fixture_selection.v2',[$p1,$p2],[$p1],[true,false]);
 $a::query_finished([$p1],$extensionQuery);
 $extension=$a::query_observation($extensionQuery)['policy_observation'];
 check($extension['state']==='OWNER_POLICY_MATCH'&&$extension['policy']==='fixture_selection.v2','dynamic policy qualification');
 echo "NATIVE_POLICY_EXTENSION: PASS registered contract uses existing projection engine\n";
 echo "NATIVE_POLICY_CHAIN: PASS ordered stages, empty result, intermediate gap, mismatch, duplicate, unknown, late, cached and nested\n";
 echo "NATIVE_POLICY_TRANSFORMATION: PASS exact owner decisions, mismatch, before/after drift, duplicate and invalid receipts\n";
 echo "NATIVE_PAGE_DELTA: PASS omission, substitution, ordering, empty, duplicates, privacy and lifecycle\n";
 echo "NATIVE_RELATION_PREDICATES: PASS exact object, membership, context drift, unsupported source and cached result\n";
 echo "NATIVE_COMPOUND_PREDICATES: PASS hierarchy, nested groups, exact decimal, multivalue, unknown cache and unsupported expressions\n";
 echo "NATIVE_QUERY_SELECTOR_OBSERVATION: PASS explicit constraints, precedence, privacy and unresolved paths\n";
 echo "NATIVE_LISTING_QUERY_OBSERVATION: PASS 9 assertions\n";
 $post1=new WP_Post(11);$post2=new WP_Post(12);$post3=new WP_Post(13);
 $identity=static function($before,$after)use($a,$query,$render){
   $a::listing_query_bound($query,[],$render);
   $a::query_started($query);$a::query_finished($before,$query);
   $a::listing_query_consumed($after,[],$render);
   return $a::listing_query_observation($render,$a::listing_observation_ordinal($render));
 };
 foreach([
   [[$post1,$post2],[$post1,$post2],'EXACT_SEQUENCE',0,0],
   [[$post1,$post2],[$post2,$post1],'ORDER_DIFFERS',0,0],
   [[$post1,$post2],[$post1,$post3],'MEMBERSHIP_DIFFERS',1,1],
   [[$post1,$post2],[$post1],'MEMBERSHIP_DIFFERS',1,0],
   [[$post1],[$post1,$post2],'MEMBERSHIP_DIFFERS',0,1],
   [[$post1,$post2],[$post1,$post1],'MEMBERSHIP_DIFFERS',1,1],
   [[$post1,$post1],[$post1,$post1],'EXACT_SEQUENCE',0,0],
   [[],[],'EXACT_SEQUENCE',0,0],
   [[new WP_Post(99)],[new WP_Post(99)],'UNRESOLVED',null,null],
   [[(object)['ID'=>11]],[(object)['ID'=>11]],'UNRESOLVED',null,null],
 ] as [$before,$after,$state,$missing,$extra]){
   $r=$identity($before,$after);$d=$r['native_result_identity'];
   check($d['state']===$state&&$d['missing']===$missing&&$d['extra']===$extra&&!$r['certifies_behavior']&&!$r['result_identity_verified'],'identity '.$state);
   check(!array_key_exists('ids',$d),'raw identities not projected');
 }
 $protected=clone $post1;$protected->post_password='secret';
 check($identity([$protected],[$protected])['native_result_identity']['state']==='UNRESOLVED','protected result not projected');
 echo "NATIVE_LISTING_RESULT_IDENTITY: PASS 11 scenarios\n";

 class NativeTabPanel {
  public function __construct(public array $row,public mixed $value){}
  public function get_id(){return $this->row['id'];}
  public function get_settings(){return $this->row['settings'];}
  public function get_settings_for_display(){$s=$this->get_settings();$s['jedv_conditions'][0]['jedv_field']=$this->value;return $s;}
 }
 $panel_settings=['jedv_enabled'=>'yes','jedv_conditions'=>[['jedv_condition'=>'exists','jedv_field'=>'test-field']]];
 $panels=[['id'=>'a','settings'=>$panel_settings],['id'=>'b','settings'=>$panel_settings]];
 $tabs=['widgetType'=>'nested-tabs','id'=>'tabs','settings'=>['tabs'=>[['_id'=>'ta'],['_id'=>'tb']]],'elements'=>$panels];
 foreach([[true,true,'unchanged'],[true,false,'projected'],[false,true,'projected'],[false,false,'empty']] as [$x,$y,$state]){
  $r=$a::nested_tabs_projection($tabs,$ctx,['a'=>new NativeTabPanel($panels[0],$x),'b'=>new NativeTabPanel($panels[1],$y)]);
  check($r['state']===$state,'native tab matrix '.$state);
 }
 check($a::nested_tabs_projection($tabs,$ctx,['a'=>new NativeTabPanel($panels[0],false)])['state']==='unresolved','missing panel instance');
 check($a::nested_tabs_projection($tabs,['complete'=>false],[])['state']==='unresolved','incomplete context');
 $qtab=$tabs;$qtab['elements'][1]['settings']['jedv_conditions'][0]=['jedv_condition'=>'query-has-items','query_id'=>5];
 check($a::nested_tabs_projection($qtab,$ctx,['a'=>new NativeTabPanel($panels[0],false),'b'=>new NativeTabPanel($qtab['elements'][1],false)])['state']==='unresolved','query condition does not execute unobserved query');
 $unknown=$tabs;$unknown['elements'][1]['settings']['jedv_conditions'][0]=['jedv_condition'=>'exists','__dynamic__'=>['jedv_field'=>'unregistered-tag']];
 check($a::nested_tabs_projection($unknown,$ctx,['a'=>new NativeTabPanel($panels[0],false),'b'=>new NativeTabPanel($unknown['elements'][1],false)])['state']==='unresolved','unknown dynamic option preserved');
 echo "NATIVE_TAB_GATES: PASS 8 cases\n";

 $GLOBALS['native_visible']=true;
 $qpanel=$qtab['elements'][1];
 $pa=new NativeTabPanel($panels[0],true);$pb=new NativeTabPanel($qpanel,false);
 $pair=['a'=>$pa,'b'=>$pb];
 $binding=['panel_instance'=>$pb,'runtime_instance'=>$query,'query_id'=>5,'context_digest'=>'context'];
 $a::query_started($query);$a::query_finished([],$query);
 $binding['execution_sequence']=$a::query_execution_sequence($query);
 $project=static fn($b)=>$a::nested_tabs_projection($qtab,$ctx,$pair,['b'=>$b]);
 $r=$project($binding);
 check($r['state']==='projected'&&array_column($r['node']['elements'],'id')===['a'],'observed empty query hides only its panel');
 $a::query_started($query);$a::query_finished($items,$query);
 check($project($binding)['state']==='unresolved','stale execution');
 $binding['execution_sequence']=$a::query_execution_sequence($query);
 check($project($binding)['state']==='unchanged','observed nonempty query retains both');
 check($project(array_replace($binding,['panel_instance'=>new NativeTabPanel($qpanel,false)]))['state']==='unresolved','wrong panel instance');
 check($project(array_replace($binding,['context_digest'=>'other']))['state']==='unresolved','wrong request context');
 check($project(array_replace($binding,['runtime_instance'=>clone $query]))['state']==='unresolved','wrong query instance');
 $a::query_started($query);$a::query_finished(new WP_Error,$query);
 $binding['execution_sequence']=$a::query_execution_sequence($query);
 check($project($binding)['state']==='unresolved','query error not empty');
 $a::query_started($query);$a::query_finished([],$query);
 $binding['execution_sequence']=$a::query_execution_sequence($query);
 foreach([['query-has-items','hide','unchanged'],['query-has-not-items','show','unchanged'],['query-has-not-items','hide','projected']] as [$type,$mode,$state]){
  $d=$qtab;$d['elements'][1]['settings']['jedv_conditions'][0]['jedv_condition']=$type;$d['elements'][1]['settings']['jedv_type']=$mode;
  $panel=new NativeTabPanel($d['elements'][1],false);
  check($a::nested_tabs_projection($d,$ctx,['a'=>$pa,'b'=>$panel],['b'=>array_replace($binding,['panel_instance'=>$panel])])['state']===$state,'native predicate '.$type.' '.$mode);
 }
 echo "NATIVE_TAB_QUERY_GATES: PASS 10 cases\n";
 $publicItems=[$post1,$post2];
 $a::query_started($query);$a::query_finished($publicItems,$query);
 $sequence=$a::query_execution_sequence($query);
 check($a::semantic_loop_matches($query,$sequence,$publicItems),'exact settled native loop');
 check(!$a::semantic_loop_matches($query,$sequence,array_reverse($publicItems)),'reordered loop not exact');
 check(!$a::semantic_loop_matches($query,$sequence+1,$publicItems),'different execution sequence rejected');
 check(!$a::semantic_loop_matches(clone $query,$sequence,$publicItems),'unobserved query instance rejected');
 check(!$a::semantic_loop_matches($query,$sequence,[$protected]),'protected item cannot qualify semantic evidence');
 $GLOBALS['admin']=true;
 check($resolve('jetengine_query_data',$binding)['data_state']==='UNRESOLVED','admin context rejected');
 echo "PRESENTATION_NATIVE_ADAPTERS: PASS WordPress data, native observed query, relation states, native visibility and integrated mandatory gates\n";
 echo "PASS native hermetic assertions complete\n";
}
