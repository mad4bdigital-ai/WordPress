<?php
/** Pure cache/query observation contracts. No WP bootstrap, JetEngine, DB, hooks or cache writes. */
define('ABSPATH', __DIR__ . '/');
class WP_Error { private $code; public function __construct($code,$message='',$data=array()){$this->code=$code;} public function get_error_code(){return $this->code;} }
function is_wp_error($v){return $v instanceof WP_Error;}
function is_serialized($v){return is_string($v)&&('N;'===$v||(bool)preg_match('/^(?:a|O|s|i|b|d):/',$v));}
function maybe_unserialize($v){return is_serialized($v)?@unserialize($v,array('allowed_classes'=>false)):$v;}
function taxonomy_exists($taxonomy){return in_array($taxonomy,array('category','post_tag'),true);}
function cache_check($ok,$label){if(!$ok)throw new RuntimeException('FAIL: '.$label);echo 'PASS '.$label.PHP_EOL;}
require_once dirname(__DIR__).'/includes/class-mad4b-scp-cache-event-contract.php';
require_once dirname(__DIR__).'/includes/class-mad4b-scp-cache-event-batch.php';
require_once dirname(__DIR__).'/includes/class-mad4b-scp-query-context-qualification.php';

// Dynamic expression scan: records registered references and preserves opaque/unknown state.
$registry=array('tags'=>array('jet-query-count'),'macros'=>array('query_count','rel_get_items'),'conditions'=>array('query-has-items'),'macro_args'=>array('query_count'=>array('query_id'),'rel_get_items'=>array('rel_id')));
$tree=array('visibility'=>array('jedv_condition'=>'query-has-items','query_id'=>'42'),'text'=>'%query_count|12% %unregistered_macro|7%','relation'=>'%rel_get_items|5%');
$scan=MAD4B_SCP_Dynamic_Expression_Intelligence::scan($tree,$registry);
cache_check(($scan['conditions']['registered:query-has-items']??0)===1,'dynamic condition registration is classified');
cache_check(($scan['macros']['registered:query_count']??0)===1&&($scan['macros']['registered:rel_get_items']??0)===1,'registered macro references are classified');
cache_check(count($scan['references'])===3&&$scan['unresolved_reference_count']===0,'typed literal query/relation references are extracted');
$unknown=MAD4B_SCP_Dynamic_Expression_Intelligence::scan('%not_registered|12%',$registry);
cache_check($unknown['percent_placeholders']===1,'unknown percent macro remains an opaque placeholder');

// Query cache dependency project and transitive impact are pure over stored rows.
$row=array('id'=>'1','args'=>serialize(array('query_type'=>'posts','posts'=>array('post_type'=>array('post'),'tax_query'=>array(array('taxonomy'=>'category')),'meta_query'=>array(array('key'=>'status')),'meta_key'=>'rank','orderby'=>array(array('orderby'=>'meta_value_num','meta_key'=>'score'))),'__dynamic_posts'=>array('post__in'=>'%query_count|12%'),'cache_query'=>true)));
$projected=MAD4B_SCP_Query_Cache_Dependencies::project($row,$registry);
cache_check(!is_wp_error($projected)&&$projected['cache_configured']&&$projected['activation_qualified']===false&&$projected['coverage_complete']===false,'query dependency projection remains advisory');
$kinds=array_column($projected['dependencies'],'kind');
cache_check(in_array('post_type',$kinds,true)&&in_array('taxonomy',$kinds,true)&&in_array('post_meta',$kinds,true)&&in_array('query',$kinds,true),'native post/taxonomy/meta/dynamic query selectors are captured');
$items=array(
 array('id'=>'1','cache_configured'=>true,'dependencies'=>array(array('kind'=>'post_meta','key'=>'status'))),
 array('id'=>'2','cache_configured'=>false,'dependencies'=>array(array('kind'=>'query','key'=>'1'))),
 array('id'=>'3','cache_configured'=>true,'dependencies'=>array(array('kind'=>'query','key'=>'2')))
);
$affected=MAD4B_SCP_Query_Cache_Dependencies::affected($items,'post_meta','status');
cache_check($affected['observed_query_ids']===array('1','2','3'),'transitive query consumers are observed');
cache_check($affected['configured_cached_query_ids']===array('1','3')&&!$affected['authorizing'],'only configured caches selected and no authority granted');
cache_check(is_wp_error(MAD4B_SCP_Query_Cache_Dependencies::affected(array($items[0],$items[0]),'post_meta','status')),'duplicate query identity rejected');

// Exact owner+field lookup and relation endpoint lookup.
$providers=array('post_type'=>array(array('id'=>'10','slug'=>'tour','meta_fields'=>serialize(array(array('name'=>'rows','type'=>'repeater'))))));
$relations=array(array('id'=>'4','args'=>serialize(array('parent_object'=>'posts::tour','child_object'=>'posts::rate'))));
$index=MAD4B_SCP_Query_Cache_Source_Resolution::index($providers,$relations);
$resolved=MAD4B_SCP_Query_Cache_Source_Resolution::resolve(array('kind'=>'repeater_source_candidate','key'=>'tour::rows'),$index);
cache_check($resolved['state']==='repeater_definition_matched'&&$resolved['event_candidate']['kind']==='post_meta','repeater event candidate requires exact owner/field/type');
$missing=MAD4B_SCP_Query_Cache_Source_Resolution::resolve(array('kind'=>'repeater_source_candidate','key'=>'tour::missing'),$index);
cache_check($missing['state']==='missing_field'&&$missing['event_candidate']===null,'missing owner field cannot become invalidation candidate');
$relation=MAD4B_SCP_Query_Cache_Source_Resolution::resolve(array('kind'=>'relation','key'=>'4'),$index);
cache_check($relation['state']==='relation_definition_matched'&&$relation['event_candidate']['kind']==='relation','relation definition requires both endpoints');

// Event normalization emits identities and redacts user values.
$meta=MAD4B_SCP_Cache_Event_Contract::observe('updated_post_meta',array(8,21,'rows','sensitive-value'),array('owner_slug'=>'tour'));
cache_check(!is_wp_error($meta)&&$meta['kind']==='post_meta'&&$meta['object_id']==='21'&&!str_contains(serialize($meta),'sensitive-value'),'post-meta event emits identity only, not value');
cache_check(is_wp_error(MAD4B_SCP_Cache_Event_Contract::observe('updated_post_meta',array(8,21,'rows','x'))),'post-meta event requires exact owner scope');
$relation_event=MAD4B_SCP_Cache_Event_Contract::observe('jet-engine/relation/update-all-meta/after',array(21,22,array('private'=>'x')),array('relation_id'=>4));
cache_check(!is_wp_error($relation_event)&&$relation_event['kind']==='relation'&&$relation_event['parent_id']==='21'&&!str_contains(serialize($relation_event),'private'),'relation event captures only exact identity');
$cct=MAD4B_SCP_Cache_Event_Contract::observe('jet-engine/custom-content-types/updated-item/boats',array(array('_ID'=>7,'private'=>'x'),array()));
cache_check(!is_wp_error($cct)&&$cct['possible_create_duplicate']===true&&!str_contains(serialize($cct),'private'),'CCT update flags duplicate-create uncertainty without payload');
$event_items=$items; $event_items[0]['dependencies'][0]['key']='rows';
$event_preview=MAD4B_SCP_Cache_Event_Contract::preview($meta,$event_items,$index);
cache_check($event_preview['selectors'][1]['kind']==='repeater_source_candidate'&&$event_preview['observed_query_ids']===array('1','2','3'),'event preview adds exact owner+field selector and transitive queries');
cache_check($event_preview['authorizing']===false&&$event_preview['commit_verified']===false&&$event_preview['coverage_complete']===false,'event preview cannot authorize invalidation');

// Batch reconciliation distinguishes changed, unchanged, rollback mismatch and unknown outcomes.
$other=MAD4B_SCP_Cache_Event_Contract::observe('edited_term',array(5,9,'category'));
$id1=MAD4B_SCP_Cache_Event_Batch::identity($meta);$id2=MAD4B_SCP_Cache_Event_Batch::identity($other);
cache_check(is_string($id1)&&strlen($id1)===64&&$id1!==$id2,'event batch uses domain-separated exact identity');
$before=array($id1=>str_repeat('a',64));$after=array($id1=>str_repeat('b',64));
$batch=MAD4B_SCP_Cache_Event_Batch::review(array($meta,$meta),$before,$after,'commit');
cache_check($batch['groups'][0]['observation_count']===2&&$batch['groups'][0]['state']==='changed_candidate'&&count($batch['changed_candidates'])===1,'batch coalesces duplicate observations and classifies changed candidate');
$rollback=MAD4B_SCP_Cache_Event_Batch::review(array($meta),$before,$before,'rollback');
cache_check($rollback['groups'][0]['state']==='rolled_back'&&$rollback['authorizing']===false,'rollback proof remains non-authorizing');
$unknown=MAD4B_SCP_Cache_Event_Batch::review(array($meta),array(),array(),'unknown');
cache_check($unknown['groups'][0]['state']==='outcome_unknown'&&is_wp_error(MAD4B_SCP_Cache_Event_Batch::review(array($meta),$before,$after,'committed')),'unknown/invalid transaction outcomes fail closed');

// Query context qualification only proposes candidates and records blockers.
$qrow=array('id'=>'12','args'=>serialize(array('query_type'=>'terms','terms'=>array('include'=>'%query_count|12%','taxonomy'=>array('category')),'__dynamic_terms'=>array('include'=>'%query_count|12%'),'cache_query'=>true)));
$context=MAD4B_SCP_Query_Context_Qualification::project($qrow,null,array('query_count'));
cache_check(count($context)===1&&$context[0]['polarity']==='positive'&&$context[0]['strategy_candidate']===null,'positive terms selector is only a candidate without runtime instance');
cache_check(in_array('runtime_instance_unavailable',$context[0]['blockers'],true)&&$context[0]['write_qualified']===false&&$context[0]['activation_qualified']===false,'runtime context absence blocks activation');
$badrow=array('id'=>'13','args'=>serialize(array('query_type'=>'terms','terms'=>array('exclude'=>array(4),'taxonomy'=>array('category')),'__dynamic_terms'=>array('exclude'=>'%query_count|12%'))));
$negative=MAD4B_SCP_Query_Context_Qualification::project($badrow,null,array());
cache_check($negative[0]['polarity']==='negative'&&in_array('negative_selector_not_candidate',$negative[0]['blockers'],true),'negative selectors never qualify for candidate handling');

// Native query candidate helpers are pure and preserve positive-ID semantics.
$native='MAD4B_SCP_Native_Query_Context_Candidate';
cache_check($native::positive_ids(array('12',12,'3','03',0,-1,'x'))===array(),'mixed malformed IDs fail as a set');
cache_check($native::positive_ids(array('4',4,7))===array(4,7),'valid positive IDs normalized and deduplicated');
$q=(object)array('id'=>'12','query_type'=>'terms','query'=>array('taxonomy'=>array('category')),'dynamic_query'=>array('include'=>'%query_count|12%'),'cache_query'=>false,'final_query'=>array('taxonomy'=>array('category'),'include'=>array(12)));
$fp=$native::fingerprint($q);$q->cache_query=true;
cache_check(is_string($fp)&&strlen($fp)===64&&$fp!==$native::fingerprint($q),'native query fingerprint binds exact query definition and cache mode');
$before=$q->final_query;
cache_check($native::apply($q,array('12'=>array('sha256'=>$native::fingerprint($q),'argument'=>'include','taxonomy'=>'category')))===false&&$q->final_query===$before,'untrusted query object cannot activate or mutate native query context');

// New query storage and option event observations remain candidates only.
$project=static function($type,$base,$dynamic=[])use($registry){
 return MAD4B_SCP_Query_Cache_Dependencies::project(['id'=>'7','args'=>['query_type'=>$type,$type=>$base,'__dynamic_'.$type=>$dynamic]],$registry);
};
$sql=$project('sql',['table'=>'posts','use_join'=>true,'join_tables'=>[['table'=>'postmeta']]]);
cache_check(array_column($sql['dependencies'],'key')===['posts','postmeta']&&in_array('sql_physical_table_binding_review',$sql['review'],true)&&!$sql['activation_qualified'],'SQL table candidates require physical binding');
$sql=$project('sql',['table'=>'posts','advanced_mode'=>true]);
cache_check(!$sql['dependencies']&&in_array('advanced_sql_dependency_review',$sql['review'],true),'advanced SQL stays opaque');
$sql=$project('sql',['table'=>'posts','use_join'=>true,'join_tables'=>[['table'=>'postmeta']]],['table'=>'dynamic','join_tables'=>'dynamic']);
cache_check(!$sql['dependencies']&&in_array('sql_table_unresolved',$sql['review'],true)&&in_array('sql_join_context_review',$sql['review'],true),'dynamic SQL selectors cannot qualify tables');
$c=$project('custom-content-type',['content_type'=>'fixture']);
cache_check(array_column($c['dependencies'],'key')===['fixture']&&in_array('cct_native_storage_review',$c['review'],true)&&!$c['coverage_complete'],'CCT is advisory');
$c=$project('custom-content-type',['content_type'=>'fixture'],['content_type'=>'dynamic']);
cache_check(!$c['dependencies']&&in_array('cct_source_unresolved',$c['review'],true),'dynamic CCT selector stays unresolved');
$c=$project('repeater',['source'=>'custom_content_type_field','custom_content_type_field'=>'fixture__items']);
cache_check(array_column($c['dependencies'],'kind')===['cct','cct_repeater_source_candidate']&&in_array('owner_context_required',$c['review'],true),'CCT repeater retains owner context');
$c=$project('repeater',['source'=>'custom_content_type_field','custom_content_type_field'=>'fixture__items__bad']);
cache_check(!$c['dependencies']&&in_array('cct_source_unresolved',$c['review'],true),'malformed CCT field remains unresolved');
foreach(['added_option','updated_option','deleted_option'] as $hook){
 $event=MAD4B_SCP_Cache_Event_Contract::observe($hook,['fixture_option','private-value']);
 $v=MAD4B_SCP_Cache_Event_Contract::object_cache_preview($event);
 cache_check(!str_contains(serialize($event),'private-value')&&array_column($v['object_key_candidates'],'key')===['alloptions','notoptions','fixture_option']&&!$v['authorizing']&&!$v['mutation_performed']&&!$v['commit_verified'],'option identity only '.$hook);
}
cache_check(MAD4B_SCP_Cache_Event_Contract::object_cache_preview($cct)['object_key_candidates']===[],'CCT does not fabricate native cache key');
cache_check(MAD4B_SCP_Cache_Event_Contract::object_cache_preview($meta)['object_key_candidates']===[['group'=>'post_meta','key'=>'21','scope'=>'native_metadata_object']],'native metadata key candidate');
cache_check(is_wp_error(MAD4B_SCP_Cache_Event_Contract::observe('deleted_option',[''])),'missing option identity refused');
foreach([
 ['custom','custom_field','rows','owner_meta_candidate'],
 ['jet_engine','jet_engine_field','fixture::rows','repeater_source_candidate'],
 ['jet_engine_option','jet_engine_option_field','fixture::rows','option_source_candidate']
] as [$source,$selector,$value,$kind]){
 $base=['source'=>$source,$selector=>$value];
 $v=$project('repeater',$base);
 cache_check(array_column($v['dependencies'],'kind')===[$kind]&&!$v['activation_qualified'],'literal repeater selector '.$source);
 foreach([['source'=>'dynamic'],[$selector=>'%query_count|12%']] as $dynamic){
  $v=$project('repeater',$base,$dynamic);
  cache_check(!in_array($kind,array_column($v['dependencies'],'kind'),true)&&in_array('repeater_source_unresolved',$v['review'],true),'dynamic override excludes stale literal '.$source);
 }
}
foreach(['fixture::','::rows','fixture::rows::','fixture::rows::user::extra'] as $selector){
 $v=$project('repeater',['source'=>'jet_engine','jet_engine_field'=>$selector]);
 cache_check(!$v['dependencies']&&in_array('repeater_source_unresolved',$v['review'],true),'malformed native repeater selector stays unresolved');
}
$v=$project('repeater',['source'=>'jet_engine','jet_engine_field'=>['fixture','rows']]);
cache_check(!$v['dependencies']&&in_array('repeater_source_unresolved',$v['review'],true),'non-string native repeater selector rejected');
$resolveRepeater=static function($providers,$selector='tour::rows'){
 $index=MAD4B_SCP_Query_Cache_Source_Resolution::index($providers,[]);
 return MAD4B_SCP_Query_Cache_Source_Resolution::resolve(['kind'=>'repeater_source_candidate','key'=>$selector],$index);
};
$valid=['id'=>'10','slug'=>'tour','meta_fields'=>serialize([['name'=>'rows','type'=>'repeater']])];
$invalid=['id'=>'20','slug'=>'tour','meta_fields'=>'not-a-definition'];
$r=$resolveRepeater(['post_type'=>[$valid],'taxonomy'=>[$invalid]]);
cache_check($r['state']==='ambiguous_owner'&&$r['event_candidate']===null,'unreadable second owner retains identity ambiguity');
$r=$resolveRepeater(['taxonomy'=>[$invalid]]);
cache_check($r['state']==='owner_definition_unobserved'&&$r['event_candidate']===null,'unreadable owner distinct from absent owner');
$empty=$valid;$empty['meta_fields']=serialize([]);
$r=$resolveRepeater(['post_type'=>[$empty]]);
cache_check($r['state']==='missing_field'&&$r['event_candidate']===null,'observed empty definition distinct from unreadable');
$invalidId=$valid;unset($invalidId['id']);
$r=$resolveRepeater(['post_type'=>[$invalidId]]);
cache_check($r['state']==='owner_identity_unresolved'&&$r['event_candidate']===null,'owner without native identifier cannot resolve');
$layout=$valid;$layout['meta_fields']=serialize([['name'=>'rows','type'=>'repeater','object_type'=>'section']]);
$r=$resolveRepeater(['post_type'=>[$layout]]);
cache_check($r['state']==='field_type_mismatch'&&$r['event_candidate']===null,'structural field not accepted as repeater');
$r=$resolveRepeater(['post_type'=>[$valid]],'tour::rows::user');
cache_check($r['state']==='owner_selector_review'&&$r['event_candidate']===null,'user selector remains separately scoped');
$r=$resolveRepeater(['taxonomy'=>[$valid]]);
cache_check($r['state']==='repeater_definition_matched'&&$r['event_candidate']['kind']==='term_meta'&&!$r['activation_qualified'],'taxonomy definition remains advisory');
echo "CACHE_QUERY_CONTRACTS_HERMETIC: PASS" . PHP_EOL;
