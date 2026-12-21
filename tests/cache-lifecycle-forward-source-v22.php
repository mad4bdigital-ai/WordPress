<?php
/** Disposable runtime behavior checks; does not load a WordPress database. */
define('ABSPATH', '/');
$GLOBALS['action_hooks']=[];
$GLOBALS['filter_hooks']=[];
function add_action($name,$callable,$priority=10,$args=1){$GLOBALS['action_hooks'][]=$name;}
function add_filter($name,$callable,$priority=10,$args=1){$GLOBALS['filter_hooks'][]=$name;}
function get_post_type($id){return false;}
function get_post($id){$GLOBALS['post_reads']=($GLOBALS['post_reads']??0)+1;return null;}
require dirname(__DIR__) . '/wp-content/plugins/mad4b-cache-lifecycle/includes/runtime.php';
$class='MAD4B_Cache_Lifecycle_V1';
function verify(bool $condition,string $reason):void {
  if(!$condition)throw new RuntimeException('CACHE_LIFECYCLE_V22_FAIL_'.$reason);
}
$cases=[];
$_COOKIE=[];$_GET=[];
verify($class::context()===null,'ANONYMOUS_PAGE_WRONGLY_PRIVATE');
$cases['public_anonymous']='PASS';
foreach(['wcmlc','mad4b_date_from','mad4b_date_to','mad4b_date_mode','travel_date','wc-ajax'] as $name){
 $_GET=[$name=>'sample'];$_COOKIE=[];
 verify($class::context()==='personalized_query','PERSONAL_QUERY_NOT_PRIVATE_'.$name);
}
$cases['query_context']='PASS';
$_GET=['utm_source'=>'campaign'];$_COOKIE=[];
verify($class::context()===null,'ANALYTICS_PARAMETER_WRONGLY_PRIVATE');
$cases['analytics_query_public']='PASS';
$_GET=[];$_COOKIE=['currency'=>'USD'];
verify($class::context()==='personalized_cookie','PERSONAL_COOKIE_NOT_PRIVATE');
$cases['personal_cookie']='PASS';
$_COOKIE=[];$_GET=[];
foreach(['_edit_lock','_edit_last','_wp_old_slug','_elementor_controls_usage','_elementor_element_cache'] as $name){
 verify($class::metadata_changes_public_html($name)===false,'DERIVED_META_FLUSHES_'.$name);
}
foreach(['tour_price','_elementor_data','_unknown_custom_field',''] as $name){
 verify($class::metadata_changes_public_html($name)===true,'REAL_META_NOT_FLUSHED_'.$name);
}
$cases['metadata_invalidation']='PASS';
$GLOBALS['post_reads']=0;
$class::post_terms_changed(7,[],[3,2,3],'fixture',false,[2,3]);
verify($GLOBALS['post_reads']===0,'IDENTICAL_TERMS_INVALIDATE');
$class::post_terms_changed(7,[],[2],'fixture',false,[3]);
$class::post_terms_changed(7,[],[2],'fixture',true,[]);
verify($GLOBALS['post_reads']===2,'REAL_OR_UNCERTAIN_MEMBERSHIP_SKIPPED');
$cases['term_membership_noop']='PASS';
$ready=['delivery_state'=>'READY','state'=>'PENDING_INVALIDATION'];
$rows=[
 'home'=>$ready+['reason'=>'content_change'],
 'other'=>$ready+['reason'=>'content_change'],
 'query'=>$ready+['reason'=>'query_definition_change'],
 'dep'=>$ready+['reason'=>'page_dependency_origin'],
 'entered'=>['delivery_state'=>'ENTERED','state'=>'PENDING_INVALIDATION','reason'=>'content_change'],
 'returned'=>['delivery_state'=>'HOOK_RETURNED','state'=>'PENDING_INVALIDATION','reason'=>'page_dependency_origin'],
];
verify(array_keys($class::web_delivery_candidates($rows,'home'))===['home'],'CURRENT_READY_ROUTE_STRANDED');
verify(array_keys($class::web_delivery_candidates($rows,'query'))===['query'],'QUERY_READY_ROUTE_STRANDED');
verify(array_keys($class::web_delivery_candidates($rows,'entered'))===['dep'],'ENTERED_REPLAYED');
verify(array_keys($class::web_delivery_candidates($rows,null))===['dep'],'UNRELATED_CONTENT_DELIVERED');
$cases['web_ready_route_recovery']='PASS';
verify($class::home_impact_preview([])['purge']===true,'UNKNOWN_HOME_DEPENDENCIES_SKIPPED');
verify($class::home_impact_preview([10],true)['purge']===true,'TAXONOMY_HOME_CHANGE_SKIPPED');
verify($class::home_impact_preview([10],false)['purge']===true,'UNKNOWN_TYPE_HOME_CHANGE_SKIPPED');
$cases['homepage_fail_closed']='PASS';
verify(in_array('set_object_terms',$GLOBALS['action_hooks'],true),'TERM_HOOK_MISSING');
verify(in_array('updated_post_meta',$GLOBALS['action_hooks'],true),'META_HOOK_MISSING');
verify(in_array('shutdown',$GLOBALS['action_hooks'],true),'PUBLISH_FLUSH_MISSING');
$cases['hooks']='PASS';
verify($class::early_headers([])===[],'PUBLIC_HEADERS_PRIVATE');
$_GET=['wcmlc'=>'EUR'];
$headers=$class::early_headers([]);
verify(isset($headers['Cache-Control'])&&false!==strpos($headers['Cache-Control'],'no-store'),'PRIVATE_HEADERS_MISSING');
$cases['cache_control']='PASS';
$default=(object)['storage_type'=>'default'];
$separate=new class {
 public $storage_type='separate'; public $page=['fields'=>[['name'=>'zero']]];
 public function get_separate_option_name($name){return 'fixture_'.$name;}
};
$pages=['alpha'=>$default,'beta'=>$separate,'unknown'=>(object)['storage_type'=>'unknown']];
verify($class::presentation_option_dependencies('alpha',$pages)===['option_page:alpha'],'DEFAULT_OPTION_SCOPE');
verify($class::presentation_option_dependencies('fixture_zero',$pages)===['option_page:beta'],'SEPARATE_OPTION_SCOPE');
verify($class::presentation_option_dependencies('unknown',$pages)===[],'UNKNOWN_OPTION_NO_GUESS');
$cases['option_scope']='PASS';
verify($class::classify_render_isolation(['private, no-store'],['private-context'])['isolated']===true,'PRIVATE_RESPONSE');
foreach([['public, no-store'],['private, no-store, s-maxage=60'],['private'],['private, no-store','public']] as $headers)
 verify($class::classify_render_isolation($headers,['private-context'])['isolated']===false,'UNSAFE_RESPONSE_NOT_ISOLATED');
verify($class::classify_render_isolation(['private, no-store'],[])['isolated']===false,'MISSING_POLICY');
$cases['render_isolation']='PASS';
// Source-only generation identity and planning checks. No DB or cache writes.
$codec=MAD4B_Cache_Generation_Identity_V1::class;
$g1=str_repeat('a',64);$g2=str_repeat('b',64);
$keys=[
 $codec::key(7,'post_meta',$g1),
 $codec::key(7,'term_meta',$g1),
 $codec::key(7,'post_meta',$g2),
 $codec::key('7','options',$g1),
 $codec::key('fixture_table_7','jet_engine_custom_tables',$g1),
];
verify(!in_array(null,$keys,true)&&count(array_unique($keys))===5,'GENERATION_SCOPE_ALIAS');
verify($keys[0]===$codec::key(7,'post_meta',$g1),'GENERATION_IDENTITY_UNSTABLE');
verify($codec::option_name(7,'post_meta')==='mad4b_cache_resource_generation_v1_post_meta_7','LEGACY_HEAD_IDENTITY_CHANGED');
$cases['generation_scope_isolation']='PASS';
foreach([[0,'post_meta',$g1],['7','post_meta',$g1],[7,'arbitrary_group',$g1],
 ['mad4b_cache_lifecycle_routes_v1','options',$g1],
 ['mad4b_cache_resource_generation_v1_post_meta_7','options',$g1],
 ['bad key','options',$g1],['table_0','jet_engine_custom_tables',$g1],
 [7,'term_meta','invalid']] as [$id,$group,$generation]){
 verify($codec::key($id,$group,$generation)===null,'INVALID_GENERATION_ACCEPTED');
}
$cases['generation_invalid_scope']='PASS';
$plan=$class::preview_object_dependencies([
 ['group'=>'post_meta','key'=>7,'scope'=>'native_metadata_object'],
 ['group'=>'post_meta','key'=>7,'scope'=>'native_metadata_object'],
 ['group'=>'term_meta','key'=>7,'scope'=>'native_metadata_object'],
 ['group'=>'options','key'=>'alloptions','scope'=>'shared_bucket'],
 ['group'=>'options','key'=>'fixture_option','scope'=>'individual_option'],
 ['group'=>'options','key'=>'mad4b_cache_lifecycle_routes_v1','scope'=>'individual_option'],
 ['group'=>'options','key'=>'notoptions','scope'=>'individual_option'],
]);
verify(count($plan['objects'])===4&&$plan['rejected']===2,'OBJECT_PLAN_DEDUP_OR_RESERVED_SCOPE');
verify($plan['authorizing']===false&&$plan['persist_qualified']===false,'OBJECT_PLAN_UNEXPECTED_AUTHORITY');
$cases['object_dependency_projection']='PASS';
echo json_encode(['state'=>'PASS','cases'=>$cases,'count'=>count($cases),
 'staging_modified'=>false,'wordpress_database_modified'=>false],JSON_THROW_ON_ERROR);
