<?php
define('ABSPATH',__DIR__);
if(!class_exists('WP_Error')){class WP_Error{private $code;public function __construct($code='error'){$this->code=$code;}public function get_error_code(){return $this->code;}}}
if(!function_exists('is_wp_error')){function is_wp_error($value){return $value instanceof WP_Error;}}
require dirname(__DIR__).'/wp-content/plugins/mad4b-site-control-plane/includes/class-mad4b-scp-presentation-browser-evidence.php';
require dirname(__DIR__).'/wp-content/plugins/mad4b-site-control-plane/includes/class-mad4b-scp-locale-experience-alerts.php';
function home_url($path='/'){return 'https://tours.example.invalid'.$path;}
function wp_parse_url($url,$part=-1){return parse_url($url,$part);}
function has_filter($hook){return false;}
function wp_json_encode($v){return json_encode($v);}
function current_user_can($cap){return $GLOBALS['admin']??true;}
function get_option($k,$default=[]){return $GLOBALS['options'][$k]??$default;}
function update_option($k,$value,$autoload=false){$GLOBALS['options'][$k]=$value;return true;}
function expect($ok,$message){if(!$ok)throw new RuntimeException($message);}
$c='MAD4B_SCP_Presentation_Browser_Evidence_V1';
$row=['document_id'=>123,'element_id'=>'same','object_id'=>40,'instance_ordinal'=>1,
 'identity_complete'=>true,'rendered'=>true,'visible'=>true,'geometry'=>['width'=>80,'height'=>40],'accessibility_hidden'=>false];
$other=array_replace($row,['object_id'=>41,'visible'=>false]);
$now=time();$packet=['captured_at'=>gmdate('c',$now),'checks'=>[['page'=>home_url('/tours/'),'device'=>'viewport-400x900','channel'=>'observer','kind'=>'page_probe_complete','status'=>'passed']],
 'recheck'=>['generation'=>'g1','scope_digest'=>str_repeat('a',64)],
 'component_instances'=>['contract'=>$c::COMPONENT_CONTRACT,'complete'=>true,'total'=>2,'instances'=>[$row,$other],
 'context'=>['language'=>'es-ES','viewport'=>['width'=>400,'height'=>900],'phase'=>'initial_observation']]];

$packet['component_instances']['page_layer_stack']=['contract'=>'mad4b.page-layer-stack.v1','complete'=>true,'total_layers'=>2,'page_key'=>'/tours/','language'=>'es-ES','viewport'=>['width'=>400,'height'=>900],'rendered_documents'=>[123],'rendered_documents_complete'=>true,
 'layers'=>[
  ['key'=>'id:sticky:1','role'=>'sticky_navigation','position'=>'sticky','z_index'=>'9999','context_path'=>['page-root'],'sticky_top'=>'0px','visible'=>true,'bounds'=>['left'=>0,'top'=>0,'right'=>400,'bottom'=>70]],
  ['key'=>'id:booking:2','role'=>'booking','position'=>'fixed','z_index'=>'100','context_path'=>['page-root'],'sticky_top'=>'','visible'=>true,'bounds'=>['left'=>0,'top'=>800,'right'=>400,'bottom'=>900]]
 ],'relations'=>[['front'=>'id:sticky:1','back'=>'id:booking:2']]];
$clean=$c::normalize_component_observation($packet);
expect(is_array($clean)&&count($clean['instances'])===2&&$clean['certifies_behavior']===false,'normalized repeated instances');

expect(is_array($clean['page_layer_stack'])&&$clean['page_layer_stack']['complete']&&$clean['page_layer_stack']['certifies_behavior']===false,'page-wide layer stack normalized without certification');
$bad=$packet;$bad['component_instances']['page_layer_stack']['page_key']='/foreign/';expect($c::normalize_component_observation($bad)===null,'layer stack route must match evidence page');
$bad=$packet;$bad['component_instances']['page_layer_stack']['layers'][0]['z_index']='99999999999';expect($c::normalize_component_observation($bad)===null,'unbounded z-index rejected');
$bad=$packet;$bad['component_instances']['page_layer_stack']['relations'][0]['back']='missing-layer';expect($c::normalize_component_observation($bad)===null,'dangling layer relationship rejected');
$bad=$packet;$bad['component_instances']['page_layer_stack']['complete']=false;expect(is_array($c::normalize_component_observation($bad))&&!$c::normalize_component_observation($bad)['page_layer_stack']['complete'],'partial layer inventory retained as noncertifying');


expect($c::store_component_observation($clean),'readback');
$baseline=$c::find_page_layer_stack_baseline(123,home_url('/tours/'),'es-ES',400,900,$clean['page_layer_stack']['snapshot_sha256']);
expect(is_array($baseline)&&$baseline['state']==='fresh_complete_page_baseline'&&$baseline['document_id']===123,'exact page/language/viewport baseline lookup');
expect($baseline['page_layer_stack_sha256']===$clean['page_layer_stack']['snapshot_sha256'],'baseline digest is bound to normalized stack');
$consumer=$c::discover_rendered_template_consumers(123,[home_url('/tours/')],[['width'=>400,'height'=>900]],[
 ['source_path'=>'mu-plugins/example-render.php','source_line'=>18,'source_ordinal'=>1,'source_sha256'=>str_repeat('b',64),'argument_state'=>'literal_template_id','method'=>'get_builder_content_for_display','template_id'=>123]
]);
expect($consumer['observed_consumer_count']===1&&$consumer['state']==='RENDERED_DOCUMENT_ROUTE_CANDIDATES_OBSERVED','route consumer is confirmed from full-page rendered document identity');
expect($consumer['observed_consumers'][0]['rendered_document_dom_observed']===true&&$consumer['observed_consumers'][0]['runtime_execution_path']==='unresolved','DOM presence confirms output but does not infer PHP call-path execution');
expect($consumer['direct_source_invocation_candidates'][0]['page_mapping']==='not_proven_by_source_call','literal PHP call remains a separate source candidate');
expect($consumer['direct_source_invocation_candidates'][0]['source_sha256']===str_repeat('b',64)&&$consumer['direct_source_invocation_candidates'][0]['source_ordinal']===1,'literal PHP source candidate binds an exact file digest and call ordinal');
$bad=$c::discover_rendered_template_consumers(123,[home_url('/tours/')],[['width'=>400,'height'=>900]],[
 ['source_path'=>'mu-plugins/example-render.php','source_line'=>18,'method'=>'get_builder_content_for_display','template_id'=>123]
]);
expect($bad['direct_source_invocation_candidates']===[],'source candidates without file digest and ordinal are rejected');

expect($consumer['coverage_complete']===false&&!$consumer['absence_proven'],'observed route does not imply complete consumer inventory');
$consumer=$c::discover_rendered_template_consumers(123,[home_url('/tours/')],[['width'=>400,'height'=>900],['width'=>800,'height'=>900]]);
expect($consumer['observed_consumer_count']===1&&$consumer['unobserved_route_viewport_context_count']===1,'unobserved viewport remains pending rather than absent');

expect($clean['page_layer_stack']['rendered_documents']===[123],'rendered Elementor document IDs are retained independently of layer rows');

expect($clean['page_layer_stack']['documents_complete']===true&&count($clean['page_layer_stack']['documents'])===1,'complete page baseline binds every rendered Elementor document hash');
$GLOBALS['document_nodes']=[['id'=>'changed-after-observation','settings'=>[]]];
expect(is_wp_error($c::find_page_layer_stack_baseline(123,home_url('/tours/'),'es-ES',400,900)),'native document hash drift invalidates the saved page baseline');
unset($GLOBALS['document_nodes']);
$baseline=$c::find_page_layer_stack_baseline(123,home_url('/tours/'),'es-ES',400,900,$clean['page_layer_stack']['snapshot_sha256']);
expect(is_array($baseline),'baseline remains available when all Elementor document hashes match');

expect($clean['page_layer_stack']['documents_complete']===true&&count($clean['page_layer_stack']['documents'])===1,'complete page baseline binds every rendered Elementor document hash');
$GLOBALS['document_nodes']=[['id'=>'changed-after-observation','settings'=>[]]];
expect(is_wp_error($c::find_page_layer_stack_baseline(123,home_url('/tours/'),'es-ES',400,900)),'native document hash drift invalidates the saved page baseline');
unset($GLOBALS['document_nodes']);
$baseline=$c::find_page_layer_stack_baseline(123,home_url('/tours/'),'es-ES',400,900,$clean['page_layer_stack']['snapshot_sha256']);
expect(is_array($baseline),'baseline remains available when all Elementor document hashes match');

expect(is_wp_error($c::find_page_layer_stack_baseline(123,home_url('/tours/'),'en',400,900)),'language mismatch does not reuse baseline');
expect(is_wp_error($c::find_page_layer_stack_baseline(123,home_url('/tours/'),'es-ES',800,900)),'viewport mismatch does not reuse baseline');
expect(is_wp_error($c::find_page_layer_stack_baseline(123,home_url('/tours/'),'es-ES',400,900,str_repeat('0',64))),'stale or wrong layer digest does not reuse baseline');
expect($c::store_component_observation($clean),'idempotent retry');
$old=$clean;$old['at']--;expect(!$c::store_component_observation($old),'stale replacement rejected');
$conflict=$clean;$conflict['instances'][0]['visible']=false;expect(!$c::store_component_observation($conflict),'same timestamp contradiction rejected');
$bad=$packet;$bad['component_instances']['instances'][1]=$row;expect($c::normalize_component_observation($bad)===null,'duplicate identity');
$bad=$packet;$bad['component_instances']['total']=3;expect($c::normalize_component_observation($bad)===null,'false completeness');
$bad['component_instances']['complete']=false;expect(is_array($c::normalize_component_observation($bad)),'partial observation accepted without certification');
$bad=$packet;$bad['checks'][0]['page']='https://foreign.example.invalid/';expect($c::normalize_component_observation($bad)===null,'foreign origin');
$bad=$packet;$bad['checks'][0]['device']='viewport-800x900';expect($c::normalize_component_observation($bad)===null,'viewport mismatch');
$bad=$packet;$bad['checks'][0]['status']='unknown';expect($c::normalize_component_observation($bad)===null,'missing completion');
$bad=$packet;$bad['captured_at']=gmdate('c',$now-30000);expect($c::normalize_component_observation($bad)===null,'expired observation');
$bad=$packet;$bad['captured_at']=gmdate('c',time()+600);expect($c::normalize_component_observation($bad)===null,'future observation');
$bad=$packet;$bad['checks'][0]['page'].='?private=1';expect($c::normalize_component_observation($bad)===null,'query-bearing page not a public canonical receipt');
$GLOBALS['admin']=false;$before=$GLOBALS['options'];
expect(!$c::store_component_observation($clean)&&$GLOBALS['options']===$before,'unauthorized evidence store has no effect');
$GLOBALS['admin']=true;

$bad=$packet;$bad['component_instances']['instances'][0]['secret']='private';$bad['component_instances']['context']['cookie']='private';
expect(!str_contains(json_encode($c::normalize_component_observation($bad)),'private'),'unknown raw fields not stored');
require_once dirname(__DIR__).'/wp-content/plugins/mad4b-site-control-plane/includes/class-mad4b-scp-presentation-integrity.php';
function get_post($id){return (object)['ID'=>$id,'post_status'=>'publish'];}
function get_post_meta($id,$key,$single){return json_encode($GLOBALS['document_nodes']??[]);}
$GLOBALS['document_nodes']=[['id'=>'parent','elType'=>'container','settings'=>[],'elements'=>[
 ['id'=>'same','widgetType'=>'heading','settings'=>['title'=>'one']]
]]];
$native=MAD4B_SCP_Presentation_Integrity_V1::document_components(123,$GLOBALS['document_nodes'])['components'][1];
$bound=$packet;
$bound['component_instances']['instances'][0]['native_binding']=['component_key'=>$native['component_key'],'definition_digest'=>$native['definition_digest']];
$clean_bound=$c::normalize_component_observation($bound);
expect($clean_bound['instances'][0]['native_binding']['state']==='current_definition_matched','native marker matches current definition');
expect($clean_bound['instances'][0]['native_binding']['certifies_behavior']===false,'definition is not behavior proof');
$GLOBALS['document_nodes'][0]['settings']['hide_mobile']='hidden-mobile';
expect($c::normalize_component_observation($bound)['instances'][0]['native_binding']['state']==='stale_or_mismatched_definition','ancestor edit makes marker stale');
$invalid=$bound;$invalid['component_instances']['instances'][0]['native_binding']['definition_digest']='bad';
expect($c::normalize_component_observation($invalid)===null,'invalid marker rejected');
$listing=$packet;
$listing['checks'][]=['page'=>$packet['checks'][0]['page'],'device'=>$packet['checks'][0]['device'],
 'channel'=>'listing','kind'=>'native_listing_loop_count_parity','component'=>'query:17:grid:1','status'=>'passed'];
$group=['ordinal'=>1,'query_id'=>17,'marker_query_id'=>17,'query_count'=>5,'loop_count'=>2,
 'conflicting_loop_counts'=>false,'result_count'=>2,'static_count'=>1,'unqualified_count'=>0,'empty_marker'=>false,'private'=>'not-exported'];
$listing['component_instances']['listing_results']=['contract'=>'mad4b.listing-result-observation.v1','complete'=>true,'settled'=>true,'groups'=>[$group]];
$result=$c::normalize_component_observation($listing)['listing_results'];
expect($result['complete']&&$result['groups'][0]['status']==='passed'&&!$result['certifies_result_semantics'],'final loop parity independent of initial query count');
expect(!str_contains(json_encode($result),'not-exported'),'count evidence only');
$listing['component_instances']['listing_results']['groups'][0]['result_count']=1;
$result=$c::normalize_component_observation($listing)['listing_results'];
expect(!$result['complete']&&$result['groups'][0]['status']==='failed','independent comparison rejects inconsistent success');
$listing['checks'][1]['status']='failed';
expect($c::normalize_component_observation($listing)['listing_results']['complete'],'consistent failed diagnostic evidence retained');
$listing['component_instances']['listing_results']['settled']=false;
expect($c::normalize_component_observation($listing)['listing_results']['groups'][0]['status']==='unknown','unsettled evidence cannot certify parity');
$listing['component_instances']['listing_results']['groups'][0]['result_count']=-1;
expect($c::normalize_component_observation($listing)===null,'negative count rejected');
$listing['component_instances']['listing_results']['groups'][0]=$group+['identity_qualified_count'=>2,'identity_mismatch_count'=>1];
$listing['component_instances']['listing_results']['settled']=true;
$listing['checks'][1]['status']='passed';
$listing['checks'][]=array_replace($listing['checks'][1],['kind'=>'native_listing_result_identity_parity','status'=>'failed']);
$verified=$c::normalize_component_observation($listing)['listing_results'];
expect($verified['complete']&&$verified['groups'][0]['status']==='passed'&&$verified['groups'][0]['identity_status']==='failed','equal count with different identity is detected');
$listing['checks'][2]['status']='passed';
expect(!$c::normalize_component_observation($listing)['listing_results']['complete'],'inconsistent identity success rejected');
$listing['component_instances']['listing_results']['groups'][0]['identity_mismatch_count']=0;
expect($c::normalize_component_observation($listing)['listing_results']['groups'][0]['identity_status']==='passed','complete identity parity');
$listing['component_instances']['listing_results']['groups'][0]['identity_qualified_count']=3;
expect($c::normalize_component_observation($listing)===null,'invalid qualified count rejected');
$listing['component_instances']['listing_results']['groups'][0]['identity_qualified_count']=2;
$legacy_listing=$listing;
$sem=$legacy_listing;
$sg=&$sem['component_instances']['listing_results']['groups'][0];
$sg['query_count']=2;
$sg['page_context']=['render_page'=>2,'native_page'=>2,'native_pages'=>4,'item_pages'=>[2],'unmarked_items'=>0];
$sg['semantic']=['bound_items'=>2,'selector'=>['state'=>'selectors_match','families'=>['post_type','tax_query'],'checked'=>2,'mismatches'=>0,'private'=>'hidden'],
 'delta'=>['state'=>'exact_sequence','missing'=>0,'extra'=>0],'private'=>'hidden'];
$sem['checks'][]=array_replace($sem['checks'][1],['kind'=>'native_listing_selector_integrity','status'=>'passed']);
$sem['checks'][]=array_replace($sem['checks'][1],['kind'=>'native_listing_page_delta','status'=>'passed']);
$sr=$c::normalize_component_observation($sem)['listing_results'];
expect($sr['complete']&&$sr['groups'][0]['semantic']['selector_status']==='passed'&&$sr['groups'][0]['semantic']['delta_status']==='passed','semantic independent readback');
expect(!str_contains(json_encode($sr),'hidden'),'semantic private fields removed');
unset($sg);
foreach([
 ['selector',['state'=>'selector_mismatch','families'=>['post_type'],'checked'=>2,'mismatches'=>1],'selector_status','failed'],
 ['delta',['state'=>'order_differs','missing'=>0,'extra'=>0],'delta_status','unknown'],
 ['bound_items',1,'selector_status','unknown'],
 ['selector',null,'selector_status','unknown']
] as [$key,$value,$statusKey,$expected]){
 $bad=$sem;$bad['component_instances']['listing_results']['groups'][0]['semantic'][$key]=$value;
 $r=$c::normalize_component_observation($bad)['listing_results'];
 expect(!$r['complete']&&$r['groups'][0]['semantic'][$statusKey]===$expected,'semantic false success '.$key);
}
$bad=$sem;$bad['component_instances']['listing_results']['groups'][0]['semantic']['selector']['families']=['private'];
expect($c::normalize_component_observation($bad)===null,'unknown family rejected');
$bad=$sem;$bad['component_instances']['listing_results']['groups'][0]['semantic']['delta']['missing']=1;
expect($c::normalize_component_observation($bad)===null,'contradictory delta rejected');
$bad=$sem;$bad['component_instances']['listing_results']['groups'][0]['semantic']['bound_items']=3;
expect($c::normalize_component_observation($bad)===null,'impossible binding count rejected');
echo "PRESENTATION_SEMANTIC_EVIDENCE: PASS independent verdict, binding, privacy and contradictory receipts\n";
$policy=$sem;
$pg=&$policy['component_instances']['listing_results']['groups'][0];
$pg['policy_evidence']=['post_scope'=>['state'=>'owner_scope_match','kind'=>'service_post_type_scope','allowed'=>1,'returned'=>2,'outside'=>0,'bound_items'=>2,'private'=>'hidden'],
 'transformation'=>['state'=>'owner_policy_match','kinds'=>['service_channel_visibility'],'input'=>3,'output'=>2,'removed'=>1,'bound_items'=>2]];
unset($pg);
foreach(['post_scope','transformation'] as $key)$policy['checks'][]=array_replace($policy['checks'][1],['kind'=>'native_listing_policy_'.$key,'status'=>'passed']);
$r=$c::normalize_component_observation($policy)['listing_results'];
expect($r['complete']&&$r['groups'][0]['policy_evidence']['post_scope']['status']==='passed'&&!str_contains(json_encode($r),'hidden'),'policy readback privacy');
$term=$policy;
$term['component_instances']['listing_results']['groups'][0]['policy_evidence']=['term_scope'=>['state'=>'owner_scope_match','kind'=>'home_destination_include','allowed'=>2,'returned'=>2,'outside'=>0,'bound_items'=>2]];
array_pop($term['checks']);array_pop($term['checks']);
$term['checks'][]=array_replace($term['checks'][1],['kind'=>'native_listing_policy_term_scope','status'=>'passed']);
expect($c::normalize_component_observation($term)['listing_results']['complete'],'term policy readback');
foreach(['bound_items'=>1,'returned'=>1,'state'=>'owner_scope_mismatch'] as $key=>$value){
 $bad=$term;$bad['component_instances']['listing_results']['groups'][0]['policy_evidence']['term_scope'][$key]=$value;
 expect(!$c::normalize_component_observation($bad)['listing_results']['complete'],'false scope success '.$key);
}
$bad=$term;$bad['component_instances']['listing_results']['groups'][0]['policy_evidence']['term_scope']['outside']=1;
expect($c::normalize_component_observation($bad)===null,'contradictory scope rejected');
$bad=$policy;$bad['component_instances']['listing_results']['groups'][0]['policy_evidence']['transformation']['removed']=2;
expect($c::normalize_component_observation($bad)===null,'contradictory transformation rejected');
$bad=$term;unset($bad['component_instances']['listing_results']['groups'][0]['policy_evidence']);
expect(!$c::normalize_component_observation($bad)['listing_results']['complete'],'orphan policy verdict rejected');
echo "PRESENTATION_POLICY_EVIDENCE: PASS independent scope and transformation validation\n";


$listing['component_instances']['listing_results']['groups'][0]['pagination']=['native_page'=>2,'native_pages'=>5,'actual_page'=>2,'actual_pages'=>5];
$listing['component_instances']['listing_results']['initial']=true;
$listing['component_instances']['listing_results']['lazy']=['pending'=>0,'complete'=>true];
$listing['checks'][]=array_replace($listing['checks'][1],['kind'=>'native_listing_pagination_parity','status'=>'passed']);
$r=$c::normalize_component_observation($listing)['listing_results'];
expect($r['complete']&&$r['groups'][0]['pagination_status']==='passed','native pagination independently compared');
$listing['component_instances']['listing_results']['groups'][0]['pagination']['actual_page']=3;
$r=$c::normalize_component_observation($listing)['listing_results'];
expect(!$r['complete']&&$r['groups'][0]['pagination_status']==='failed','pagination drift rejects claimed success');
$listing['checks'][3]['status']='failed';
$listing['component_instances']['listing_results']['lazy']['pending']=1;
expect(!$c::normalize_component_observation($listing)['listing_results']['complete'],'pending lazy requires explicit unknown');
$listing['checks'][]=array_replace($listing['checks'][1],['component'=>'page','kind'=>'native_listing_lazy_pending','status'=>'unknown']);
$r=$c::normalize_component_observation($listing)['listing_results'];
expect($r['complete']&&$r['lazy']['pending']===1,'pending lazy diagnostic retained');
$listing['component_instances']['listing_results']['initial']=false;
expect($c::normalize_component_observation($listing)['listing_results']['groups'][0]['pagination_status']==='unknown','post AJAX not initial parity');
$filter=$packet;
$filter['component_instances']['filter_providers']=['contract'=>'mad4b.filter-provider-observation.v1','available'=>true,'complete'=>true,
 'groups'=>2,'ready'=>1,'pending'=>1,'missing'=>0,'ambiguous'=>0,'unresolved'=>0,'private'=>'not-exported'];
$filter['checks'][]=array_replace($filter['checks'][0],['channel'=>'filter','kind'=>'native_filter_provider_readiness','component'=>'page','status'=>'unknown']);
$r=$c::normalize_component_observation($filter)['filter_providers'];
expect($r['complete']&&$r['status']==='unknown'&&!$r['certifies_filter_behavior'],'pending filter state retained');
expect(!str_contains(json_encode($r),'not-exported'),'no provider data projected');
$filter['checks'][1]['status']='passed';
expect(!$c::normalize_component_observation($filter)['filter_providers']['complete'],'false ready evidence rejected');
$filter['component_instances']['filter_providers']['ready']=2;
$filter['component_instances']['filter_providers']['pending']=0;
expect($c::normalize_component_observation($filter)['filter_providers']['status']==='passed','native readiness verified');
$filter['component_instances']['filter_providers']['groups']=3;
expect($c::normalize_component_observation($filter)===null,'invalid group totals rejected');
$events=$packet;
$events['component_instances']['filter_events']=['contract'=>'mad4b.filter-event-observation.v1','available'=>true,
 'attached'=>true,'initialized'=>true,'complete'=>true,'events'=>3,'completed'=>1,'without_update'=>0,
 'ambiguous'=>0,'orphan'=>0,'pending'=>0,'private'=>'not-exported'];
$events['checks'][]=array_replace($events['checks'][0],['channel'=>'filter','kind'=>'native_filter_event_sequence','component'=>'page','status'=>'passed']);
$r=$c::normalize_component_observation($events)['filter_events'];
expect($r['complete']&&$r['status']==='passed'&&!$r['certifies_filter_behavior'],'complete event sequence not semantic parity');
expect(!str_contains(json_encode($r),'not-exported'),'event evidence contains no response payload');
$events['component_instances']['filter_events']['events']=5;
$events['component_instances']['filter_events']['without_update']=1;
$r=$c::normalize_component_observation($events)['filter_events'];
expect(!$r['complete']&&$r['status']==='unknown','end without update rejects claimed pass');
$events['checks'][1]['status']='unknown';
expect($c::normalize_component_observation($events)['filter_events']['complete'],'consistent unknown retained');
$events['component_instances']['filter_events']['events']=1;
expect($c::normalize_component_observation($events)===null,'impossible event counts rejected');
$events['component_instances']['filter_events']['events']=3;
$events['component_instances']['filter_events']['without_update']=0;
$events['component_instances']['filter_events']+=['dom_changed'=>1,'dom_unchanged'=>0,'dom_unresolved'=>0];
$events['checks'][1]['status']='passed';
$events['checks'][]=array_replace($events['checks'][1],['kind'=>'native_filter_dom_transition']);
$r=$c::normalize_component_observation($events)['filter_events'];
expect($r['complete']&&$r['dom_status']==='passed'&&!$r['certifies_filter_behavior'],'structural transition evidence not semantic proof');
$events['component_instances']['filter_events']['dom_changed']=0;
$events['component_instances']['filter_events']['dom_unchanged']=1;
$r=$c::normalize_component_observation($events)['filter_events'];
expect(!$r['complete']&&$r['dom_status']==='unknown','unchanged DOM not certified by event completion');
$events['checks'][2]['status']='unknown';
expect($c::normalize_component_observation($events)['filter_events']['complete'],'valid unknown transition retained');
$events['component_instances']['filter_events']['dom_unresolved']=1;
expect($c::normalize_component_observation($events)===null,'inconsistent DOM totals rejected');
$events['component_instances']['filter_events']['dom_changed']=1;
$events['component_instances']['filter_events']['dom_unchanged']=0;
$events['component_instances']['filter_events']['dom_unresolved']=0;
$events['component_instances']['filter_events']+=['append_verified'=>1,'replace_verified'=>0,'listing_unresolved'=>0,'listing_not_applicable'=>0];
$events['checks'][2]['status']='passed';
$events['checks'][]=array_replace($events['checks'][1],['kind'=>'native_filter_listing_binding','status'=>'passed']);
$r=$c::normalize_component_observation($events)['filter_events'];
expect($r['complete']&&$r['listing_status']==='passed'&&!$r['certifies_filter_behavior'],'append evidence validated without semantic certification');
$generation=$events;
$generation['component_instances']['filter_events']['generation']=['attached'=>true,'verified'=>1,'stale'=>0,'unresolved'=>0];
$generation['checks'][]=array_replace($generation['checks'][1],['kind'=>'native_filter_generation_binding','status'=>'passed']);
$gr=$c::normalize_component_observation($generation)['filter_events'];
expect($gr['complete']&&$gr['generation_status']==='passed'&&!$gr['certifies_filter_behavior'],'transport generation is not semantic proof');
foreach(['stale'=>'failed','unresolved'=>'unknown'] as $field=>$expected){
 $bad=$generation;
 $bad['component_instances']['filter_events']['generation']['verified']=0;
 $bad['component_instances']['filter_events']['generation'][$field]=1;
 $gr=$c::normalize_component_observation($bad)['filter_events'];
 expect(!$gr['complete']&&$gr['generation_status']===$expected,'generation verdict independently checked');
 $bad['checks'][4]['status']=$expected;
 expect($c::normalize_component_observation($bad)['filter_events']['complete'],'consistent diagnostic accepted');
}
$bad=$generation;$bad['component_instances']['filter_events']['generation']['attached']=false;
expect($c::normalize_component_observation($bad)===null,'unattached transport cannot prove generation');
$bad=$generation;$bad['component_instances']['filter_events']['generation']['stale']=1;
expect($c::normalize_component_observation($bad)===null,'generation count conservation');
$bad=$generation;$bad['component_instances']['filter_events']['generation']['private']='secret-response';
expect(!str_contains(json_encode($c::normalize_component_observation($bad)),'secret-response'),'response contents excluded');
$cancel=$generation;
$cancel['component_instances']['filter_events']['events']=4;
$cancel['component_instances']['filter_events']['cancelled']=1;
$gr=$c::normalize_component_observation($cancel)['filter_events'];
expect($gr['complete']&&$gr['generation_status']==='passed'&&$gr['cancelled']===1,'superseded native abort accounted separately');
$bad=$cancel;$bad['component_instances']['filter_events']['cancelled']=2;
expect($c::normalize_component_observation($bad)===null,'impossible cancellation accounting');
$bad=$cancel;unset($bad['component_instances']['filter_events']['generation']);
expect($c::normalize_component_observation($bad)===null,'cancellation requires native transport evidence');
echo "PRESENTATION_FILTER_GENERATION: PASS independent verdict, stale, unresolved, count conservation and privacy\n";
$coverage=$generation;
$coverage['component_instances']['filter_events']['coverage']=['groups'=>[['state'=>'covered','pages'=>1,'observed_pages'=>1]]];
$coverage['checks'][]=array_replace($coverage['checks'][1],['kind'=>'native_filter_page_coverage','status'=>'passed']);
$cr=$c::normalize_component_observation($coverage)['filter_events'];
expect($cr['complete']&&$cr['coverage_status']==='passed'&&!$cr['coverage']['certifies_database_snapshot']&&!$cr['coverage']['certifies_result_semantics'],'observed page traversal only');
$bad=$coverage;$bad['component_instances']['filter_events']['coverage']['groups'][0]['pages']=2;
expect($c::normalize_component_observation($bad)===null,'cannot claim covered when page absent');
$bad['component_instances']['filter_events']['coverage']['groups'][0]['state']='partial';
$cr=$c::normalize_component_observation($bad)['filter_events'];
expect(!$cr['complete']&&$cr['coverage_status']==='unknown','partial traversal not pass');
$bad['checks'][5]['status']='unknown';
expect($c::normalize_component_observation($bad)['filter_events']['complete'],'consistent partial traversal retained');
$bad=$coverage;$bad['component_instances']['filter_events']['coverage']['groups'][0]['pages']=2;
$bad['component_instances']['filter_events']['coverage']['groups'][0]['observed_pages']=2;
expect($c::normalize_component_observation($bad)===null,'page count bounded by completed filter cycles');
$bad=$coverage;$bad['component_instances']['filter_events']['coverage']['groups'][0]['scope']='not-exported';
expect(!str_contains(json_encode($c::normalize_component_observation($bad)),'not-exported'),'scope values not exported');
$empty=$coverage;
$empty['component_instances']['filter_events']['coverage']['groups']=[['state'=>'empty','pages'=>0,'observed_pages'=>0]];
$empty['component_instances']['filter_events']['append_verified']=0;
$empty['component_instances']['filter_events']['replace_verified']=1;
$cr=$c::normalize_component_observation($empty)['filter_events'];
expect($cr['complete']&&$cr['coverage_status']==='passed','observed zero terminal scope');
$bad=$empty;$bad['component_instances']['filter_events']['coverage']['groups'][0]['pages']=1;
expect($c::normalize_component_observation($bad)===null,'zero scope cannot claim positive bounds');
$bad=$empty;$bad['component_instances']['filter_events']['coverage']['groups'][0]['observed_pages']=1;
expect($c::normalize_component_observation($bad)===null,'empty scope cannot claim observed pages');
$bad=$empty;$bad['component_instances']['filter_events']['replace_verified']=0;$bad['component_instances']['filter_events']['append_verified']=1;
expect($c::normalize_component_observation($bad)===null,'empty scope requires replacement');
$semantic=$coverage;
$batch=['page'=>1,'query_count'=>2,'result_count'=>2,'bound_items'=>2,
 'selector'=>['state'=>'selectors_match','families'=>['post_type','tax_query'],'checked'=>2,'mismatches'=>0],
 'delta'=>['state'=>'exact_sequence','missing'=>0,'extra'=>0],'private'=>'not-exported'];
$semantic['component_instances']['filter_events']['semantic_coverage']=['groups'=>[['batches'=>[$batch]]]];
$semantic['checks'][]=array_replace($semantic['checks'][1],['kind'=>'native_filter_semantic_coverage','status'=>'passed']);
$r=$c::normalize_component_observation($semantic)['filter_events'];
expect($r['complete']&&$r['semantic_coverage_status']==='passed'&&!$r['semantic_coverage']['certifies_result_semantics'],'cumulative scoped receipt');
expect(!str_contains(json_encode($r),'not-exported'),'cumulative private fields excluded');
foreach([
 ['bound_items',1,'unknown'],
 ['selector',null,'unknown'],
 ['selector',['state'=>'selector_mismatch','families'=>['post_type'],'checked'=>2,'mismatches'=>1],'failed'],
 ['delta',['state'=>'order_differs','missing'=>0,'extra'=>0],'unknown']
] as [$field,$value,$expected]){
 $bad=$semantic;$bad['component_instances']['filter_events']['semantic_coverage']['groups'][0]['batches'][0][$field]=$value;
 $r=$c::normalize_component_observation($bad)['filter_events'];
 expect(!$r['complete']&&$r['semantic_coverage_status']===$expected,'cumulative forged success '.$field);
}
$bad=$semantic;$bad['component_instances']['filter_events']['semantic_coverage']['groups'][0]['batches'][0]['page']=2;
expect($c::normalize_component_observation($bad)===null,'cumulative out of order receipt');
$bad=$semantic;$bad['component_instances']['filter_events']['semantic_coverage']['groups'][0]['batches']=[];
expect($c::normalize_component_observation($bad)===null,'cumulative missing batch');
$zero=$empty;$zero['component_instances']['filter_events']['semantic_coverage']=['groups'=>[['batches'=>[]]]];
expect($c::normalize_component_observation($zero)['filter_events']['semantic_coverage_status']==='not_applicable','empty not semantic proof');
$policy_batch=$semantic;
$policy_batch['component_instances']['filter_events']['semantic_coverage']['policy_observed']=true;
$pb=&$policy_batch['component_instances']['filter_events']['semantic_coverage']['groups'][0]['batches'][0];
$pb['policy_evidence']=['transformation'=>['state'=>'owner_policy_match','kinds'=>['service_channel_visibility'],'input'=>2,'output'=>2,'removed'=>0,'bound_items'=>2]];
unset($pb);
$policy_batch['checks'][]=array_replace($semantic['checks'][1],['kind'=>'native_filter_policy_coverage','status'=>'passed']);
$r=$c::normalize_component_observation($policy_batch)['filter_events'];
expect($r['complete']&&$r['policy_coverage_status']==='passed','cumulative policy readback');
foreach(['bound_items'=>1,'state'=>'owner_policy_mismatch'] as $field=>$value){
 $bad=$policy_batch;
 $bad['component_instances']['filter_events']['semantic_coverage']['groups'][0]['batches'][0]['policy_evidence']['transformation'][$field]=$value;
 $r=$c::normalize_component_observation($bad)['filter_events'];
 expect(!$r['complete']&&$r['policy_coverage_status']===($field==='state'?'failed':'unknown'),'cumulative policy drift '.$field);
}
$bad=$policy_batch;
unset($bad['component_instances']['filter_events']['semantic_coverage']['groups'][0]['batches'][0]['policy_evidence']);
expect($c::normalize_component_observation($bad)['filter_events']['policy_coverage_status']==='unknown','missing cumulative receipt');
$bad=$policy_batch;$bad['component_instances']['filter_events']['semantic_coverage']['policy_observed']=false;
expect($c::normalize_component_observation($bad)===null,'contradictory policy observation flag');
echo "PRESENTATION_CUMULATIVE_POLICY: PASS independent verdict and missing or unbound receipt\n";
echo "PRESENTATION_CUMULATIVE_SEMANTIC: PASS independent verdict, missing batches, scope, mismatch and privacy\n";
echo "PRESENTATION_FILTER_COVERAGE: PASS terminal and partial traversal, count conservation, privacy\n";

$events['component_instances']['filter_events']['append_verified']=0;
$events['component_instances']['filter_events']['listing_unresolved']=1;
$r=$c::normalize_component_observation($events)['filter_events'];
expect(!$r['complete']&&$r['listing_status']==='unknown','unresolved listing blocks claimed success');
$events['component_instances']['filter_events']['append_verified']=1;
expect($c::normalize_component_observation($events)===null,'inconsistent listing counters rejected');
$GLOBALS['admin']=false;expect(!$c::store_component_observation($clean),'admin required');
echo "PRESENTATION_COMPONENT_OBSERVATION: PASS normalized transport, readback, privacy, scope, freshness, partial evidence\n";

$GLOBALS['admin']=true;
$ajax=$packet;
$ajax['ajax_lifecycle']=['observed'=>3,'completed'=>1,'failed'=>1,'blocked'=>1,'pending'=>0,'state'=>'failed'];
foreach(['ajax_network_failure'=>'failed','ajax_lifecycle_unresolved'=>'unknown'] as $kind=>$status)
 $ajax['checks'][]=array_replace($packet['checks'][0],['channel'=>'ajax','kind'=>$kind,'status'=>$status,'component'=>'page']);
$a=$c::normalize_ajax_observation($ajax);
expect(is_array($a)&&$a['state']==='failed'&&!$a['certifies_behavior'],'mixed AJAX retained');
expect($c::store_ajax_observation($a)&&$c::store_ajax_observation($a),'exact readback and replay');
$old=$a;$old['at']--;expect(!$c::store_ajax_observation($old),'stale AJAX rejected');
$conflict=$a;$conflict['counts']['failed']=2;expect(!$c::store_ajax_observation($conflict),'same timestamp contradiction');
foreach(['state','observed','pending'] as $field){
 $bad=$ajax;$bad['ajax_lifecycle'][$field]='bad';expect($c::normalize_ajax_observation($bad)===null,'invalid AJAX '.$field);
}
$bad=$ajax;$bad['ajax_lifecycle']['observed']=4;expect($c::normalize_ajax_observation($bad)===null,'count conservation');
$bad=$ajax;$bad['checks'][1]['status']='passed';expect($c::normalize_ajax_observation($bad)===null,'false passing check rejected');
$bad=$ajax;array_pop($bad['checks']);expect($c::normalize_ajax_observation($bad)===null,'missing unresolved check rejected');
$bad=$ajax;$bad['checks'][1]['page']='https://foreign.example.invalid/';expect($c::normalize_ajax_observation($bad)===null,'mixed origin rejected');
$bad=$ajax;$bad['checks'][1]['device']='viewport-900x900';expect($c::normalize_ajax_observation($bad)===null,'mixed device rejected');
$bad=$ajax;$bad['ajax_lifecycle']['raw_request']='private';expect(!str_contains(json_encode($c::normalize_ajax_observation($bad)),'private'),'request content excluded');
$none=$packet;$none['ajax_lifecycle']=['observed'=>0,'completed'=>0,'failed'=>0,'blocked'=>0,'pending'=>0,'state'=>'not_observed'];
expect($c::normalize_ajax_observation($none)['state']==='not_observed','absence not success');
$GLOBALS['admin']=false;expect(!$c::store_ajax_observation($a),'permission retained');
echo "PRESENTATION_AJAX_OBSERVATION: PASS 15 count, context, privacy, replay and readback checks\n";

$GLOBALS['admin']=true;
$p=$legacy_listing;
$p['component_instances']['listing_results']['groups'][0]=$group+['identity_qualified_count'=>2,'identity_mismatch_count'=>0,
 'page_context'=>['render_page'=>2,'native_page'=>2,'native_pages'=>4,'item_pages'=>[2],'unmarked_items'=>0]];
$p['checks'][1]['status']='passed';$p['checks'][2]['status']='passed';
$cases=[
 ['single_page',[], 'passed'],
 ['multi_page',['item_pages'=>[1,2]],'unknown'],
 ['unresolved',['native_page'=>3],'unknown'],
 ['unresolved',['native_pages'=>1],'unknown'],
 ['unresolved',['unmarked_items'=>1],'unknown'],
 ['unresolved',['render_page'=>null],'unknown']
];
foreach($cases as [$state,$change,$status]){
 $test=$p;$test['component_instances']['listing_results']['groups'][0]['page_context']=array_replace($p['component_instances']['listing_results']['groups'][0]['page_context'],$change);
 $test['checks'][1]['status']=$status;$test['checks'][2]['status']=$status;
 $r=$c::normalize_component_observation($test)['listing_results'];
 expect($r['complete']&&$r['groups'][0]['page_context_state']===$state&&$r['groups'][0]['status']===$status,'page context '.$state);
}
$bad=$p;$bad['component_instances']['listing_results']['groups'][0]['page_context']['item_pages']=[2,2];
expect($c::normalize_component_observation($bad)===null,'duplicate page evidence rejected');
echo "PRESENTATION_LISTING_PAGE_CONTEXT: PASS 7 server cases\n";
$combined=$p;
$combined['component_instances']['listing_results']['initial']=true;
$combined['component_instances']['listing_results']['lazy']=['pending'=>1,'complete'=>true];
$combined['component_instances']['listing_results']['groups'][0]['pagination']=['native_page'=>2,'native_pages'=>4,'actual_page'=>2,'actual_pages'=>4];
$combined['checks'][]=array_replace($p['checks'][1],['kind'=>'native_listing_pagination_parity','status'=>'passed']);
$combined['checks'][]=array_replace($p['checks'][1],['component'=>'page','kind'=>'native_listing_lazy_pending','status'=>'unknown']);
$r=$c::normalize_component_observation($combined)['listing_results'];
expect($r['complete']&&$r['groups'][0]['page_context_state']==='single_page'&&$r['groups'][0]['pagination_status']==='passed'&&$r['lazy']['pending']===1,'combined page context pagination lazy evidence');
$joint=$p;
$joint['component_instances']['listing_results']['initial']=true;
$joint['component_instances']['listing_results']['lazy']=['pending'=>0,'complete'=>true];
$joint['component_instances']['listing_results']['groups'][0]['pagination']=['native_page'=>2,'native_pages'=>4,'actual_page'=>2,'actual_pages'=>4];
$joint['checks'][]=array_replace($joint['checks'][1],['kind'=>'native_listing_pagination_parity','status'=>'passed']);
$r=$c::normalize_component_observation($joint)['listing_results'];
expect($r['complete']&&$r['groups'][0]['status']==='passed'&&$r['groups'][0]['pagination_status']==='passed','joint page context and pagination parity');
echo "PRESENTATION_JOINT_PAGE_PAGINATION: PASS\n";


$batch=$p;
$batch['checks'][1]['status']='unknown';$batch['checks'][2]['status']='unknown';
$g=$group;
$g['result_count']=3;$g['static_count']=1;
$g['identity_qualified_count']=3;$g['identity_mismatch_count']=1;
$g['page_context']=['render_page'=>2,'native_page'=>2,'native_pages'=>4,'item_pages'=>[1,2],'unmarked_items'=>0,
 'batches'=>[
 ['page'=>1,'result_count'=>2,'static_count'=>1,'identity_qualified_count'=>2,'identity_mismatch_count'=>0,'loop_count'=>2,'conflicting_loop_counts'=>false],
 ['page'=>2,'result_count'=>1,'static_count'=>0,'identity_qualified_count'=>1,'identity_mismatch_count'=>0,'loop_count'=>1,'conflicting_loop_counts'=>false]
 ]];
$batch['component_instances']['listing_results']['groups'][0]=$g;
$r=$c::normalize_component_observation($batch)['listing_results']['groups'][0];
expect($r['status']==='unknown'&&$r['page_context_state']==='multi_page','global mixed page unresolved');
expect($r['page_context']['batches'][0]['local_identity_status']==='passed'&&$r['page_context']['batches'][1]['local_count_status']==='passed'&&!$r['page_context']['batches'][1]['certifies_fragment_scope'],'local batches only');
$bad=$batch;$bad['component_instances']['listing_results']['groups'][0]['page_context']['batches'][1]['result_count']=2;
expect($c::normalize_component_observation($bad)===null,'batch totals cannot exceed DOM totals');
$bad=$batch;$bad['component_instances']['listing_results']['groups'][0]['page_context']['batches'][1]['identity_mismatch_count']=2;
expect($c::normalize_component_observation($bad)===null,'batch mismatch bounded by qualification');
$bad=$batch;$bad['component_instances']['listing_results']['groups'][0]['page_context']['batches'][1]['loop_count']=2;
$r=$c::normalize_component_observation($bad)['listing_results']['groups'][0];
expect($r['page_context']['batches'][1]['local_count_status']==='failed'&&$r['status']==='unknown','local mismatch does not certify global scope');
echo "PRESENTATION_LISTING_PAGE_BATCHES: PASS 5 server cases\n";

$index=$packet;
$index['component_instances']['filter_indexer']=['contract'=>'mad4b.filter-indexer-observation.v1','complete'=>true,
 'filters'=>1,'items'=>3,'matched'=>3,'mismatched'=>0,'unresolved'=>0,'pending_filters'=>0,'unresolved_filters'=>0,'private'=>'not-exported'];
$index['checks'][]=array_replace($index['checks'][0],['channel'=>'filter','kind'=>'native_indexed_counter_parity','component'=>'page','status'=>'passed']);
$ri=$c::normalize_component_observation($index)['filter_indexer'];
expect($ri['complete']&&$ri['status']==='passed'&&!$ri['certifies_index_calculation'],'applied index count parity only');
expect(!str_contains(json_encode($ri),'not-exported'),'no individual indexed counts');
$index['component_instances']['filter_indexer']['matched']=2;
$index['component_instances']['filter_indexer']['mismatched']=1;
$ri=$c::normalize_component_observation($index)['filter_indexer'];
expect(!$ri['complete']&&$ri['status']==='failed','counter drift rejects pass');
$index['checks'][1]['status']='failed';
expect($c::normalize_component_observation($index)['filter_indexer']['complete'],'consistent failure retained');
$index['component_instances']['filter_indexer']['pending_filters']=1;
expect($c::normalize_component_observation($index)===null,'pending-only filter cannot have observed counts');
echo "PRESENTATION_FILTER_INDEXER: PASS applied counter parity, privacy and inconsistent receipts\n";

$fragment=$batch;
$fragment['component_instances']['listing_results']['initial']=false;
$fragment['component_instances']['listing_results']['lazy']=['pending'=>0,'complete'=>true];
$fg=&$fragment['component_instances']['listing_results']['groups'][0];
$fg['page_context']['render_page']=1;
$fg['pagination']=['native_page'=>1,'native_pages'=>4,'actual_page'=>2,'actual_pages'=>4];
$fg['fragment_context']=['marked_items'=>1,'invalid_items'=>0,'complete'=>true,'groups'=>[
 ['ordinal'=>1,'page'=>2,'query'=>17,'pages'=>4,'runs'=>1,'marker_conflicts'=>0,
  'result_count'=>1,'static_count'=>0,'identity_qualified_count'=>1,'identity_mismatch_count'=>0,
  'loop_count'=>1,'conflicting_loop_counts'=>false]
]];
$fragment['checks'][]=array_replace($fragment['checks'][1],['kind'=>'native_listing_pagination_parity','status'=>'unknown']);
$fragment['checks'][]=array_replace($fragment['checks'][1],['kind'=>'native_listing_fragment_integrity','status'=>'passed']);
$r=$c::normalize_component_observation($fragment)['listing_results'];
expect($r['complete']&&$r['groups'][0]['fragment_context']['status']==='passed'&&!$r['groups'][0]['fragment_context']['certifies_cumulative_scope']&&$r['groups'][0]['status']==='unknown','fragment parity does not certify cumulative coverage');
unset($fg);
foreach([['runs',2,null],['query',999,'failed'],['page',3,'unknown'],['pages',5,'unknown'],['identity_mismatch_count',1,'failed'],['loop_count',2,'failed']] as [$key,$value,$expected]){
 $bad=$fragment;$bad['component_instances']['listing_results']['groups'][0]['fragment_context']['groups'][0][$key]=$value;
 $r=$c::normalize_component_observation($bad);
 if($expected===null){expect($r===null,'impossible fragment '.$key);continue;}
 expect(!$r['listing_results']['complete']&&$r['listing_results']['groups'][0]['fragment_context']['status']===$expected,'independent fragment verdict '.$key);
 $bad['checks'][4]['status']=$expected;
 expect($c::normalize_component_observation($bad)['listing_results']['complete'],'consistent fragment diagnostic '.$key);
}
$bad=$fragment;$bad['component_instances']['listing_results']['groups'][0]['fragment_context']['marked_items']=2;
expect($c::normalize_component_observation($bad)===null,'fragment count conservation');
$bad=$fragment;$bad['component_instances']['listing_results']['groups'][0]['fragment_context']['groups'][0]['token']='private-token';
expect(!str_contains(json_encode($c::normalize_component_observation($bad)),'private-token'),'raw token excluded');
$sf=$fragment;
$sf['component_instances']['listing_results']['groups'][0]['fragment_context']['groups'][0]['semantic']=[
 'marked_items'=>1,'bound_items'=>1,'conflict'=>false,'query_count'=>1,
 'selector'=>['state'=>'selectors_match','families'=>['post_type'],'checked'=>1,'mismatches'=>0,'private'=>'never-export'],
 'delta'=>['state'=>'exact_sequence','missing'=>0,'extra'=>0]];
$sf['checks'][]=array_replace($sf['checks'][1],['kind'=>'native_listing_fragment_semantic_integrity','status'=>'passed']);
$r=$c::normalize_component_observation($sf)['listing_results'];
expect($r['complete']&&$r['groups'][0]['fragment_context']['semantic_status']==='passed','bound local fragment semantics');
expect(!str_contains(json_encode($r),'never-export'),'fragment receipt privacy');
foreach([
 ['bound_items',0,'unknown'],
 ['selector',['state'=>'selector_mismatch','families'=>['post_type'],'checked'=>1,'mismatches'=>1],'failed'],
 ['delta',['state'=>'order_differs','missing'=>0,'extra'=>0],'unknown'],
 ['selector',null,'unknown']
] as [$field,$value,$expected]){
 $bad=$sf;$bad['component_instances']['listing_results']['groups'][0]['fragment_context']['groups'][0]['semantic'][$field]=$value;
 $r=$c::normalize_component_observation($bad)['listing_results'];
 expect(!$r['complete']&&$r['groups'][0]['fragment_context']['semantic_status']===$expected,'independent fragment semantic verdict '.$field);
}
$bad=$sf;$bad['component_instances']['listing_results']['groups'][0]['fragment_context']['groups'][0]['semantic']['marked_items']=2;
expect($c::normalize_component_observation($bad)===null,'impossible semantic fragment marker count');
$dt=$sf;
$dt['component_instances']['direct_listing_transport']=[
 'contract'=>'mad4b.direct-listing-transport.v1','attached'=>true,'complete'=>true,'sent'=>1,
 'verified'=>1,'stale'=>0,'unresolved'=>0,'pending'=>0,'fragment_groups'=>1,
 'groups'=>[['pages'=>4,'verified_pages'=>1,'state'=>'partial','private'=>'never-export']]];
$dt['checks'][]=array_replace($dt['checks'][1],['kind'=>'native_direct_transport_generation','component'=>'page','status'=>'passed']);
$dt['checks'][]=array_replace($dt['checks'][1],['kind'=>'native_direct_transport_coverage','component'=>'page','status'=>'unknown']);
$r=$c::normalize_component_observation($dt)['direct_listing_transport'];
expect($r['complete']&&$r['generation_status']==='passed'&&$r['coverage_status']==='unknown','partial direct transport qualified');
expect(!str_contains(json_encode($r),'never-export'),'direct transport private fields stripped');
$bad=$dt;$bad['component_instances']['direct_listing_transport']['sent']=2;
expect($c::normalize_component_observation($bad)===null,'transport count conservation');
$bad=$dt;$bad['component_instances']['direct_listing_transport']['groups'][0]['state']='covered';
expect($c::normalize_component_observation($bad)===null,'impossible covered direct scope');
$bad=$dt;$bad['component_instances']['direct_listing_transport']['fragment_groups']=0;
$r=$c::normalize_component_observation($bad)['direct_listing_transport'];
expect(!$r['complete']&&$r['generation_status']==='unknown','DOM crosscheck prevents success');
$bad=$dt;$bad['component_instances']['direct_listing_transport']['groups'][0]['state']='unknown';
$r=$c::normalize_component_observation($bad)['direct_listing_transport'];
expect(!$r['complete']&&$r['generation_status']==='unknown','invalidated scope cannot pass');
$bad=$dt;$bad['component_instances']['direct_listing_transport']['sent']=2;
$bad['component_instances']['direct_listing_transport']['stale']=1;
$r=$c::normalize_component_observation($bad)['direct_listing_transport'];
expect(!$r['complete']&&$r['generation_status']==='failed'&&$r['coverage_status']==='failed','stale HTTP success overrides claimed pass');
$bad=$dt;unset($bad['component_instances']['direct_listing_transport']);
expect($c::normalize_component_observation($bad)===null,'orphan transport verdict rejected');
echo "DIRECT_LISTING_TRANSPORT: PASS counter conservation, partial coverage, DOM crosscheck, stale response and privacy\n";
echo "PRESENTATION_NATIVE_FRAGMENT_SEMANTICS: PASS bound local receipt, mismatch, missing marker, privacy\n";
echo "PRESENTATION_NATIVE_FRAGMENT_INTEGRITY: PASS server parity, forged verdicts, counts and privacy\n";

$rules=$packet;
$rules['component_instances']['filter_indexer_rules']=['contract'=>'mad4b.filter-indexer-rules.v1','complete'=>true,
 'filters'=>1,'items'=>3,'matched'=>3,'mismatched'=>0,'unresolved'=>0,'pending_filters'=>0,'unresolved_filters'=>0];
$rules['checks'][]=array_replace($rules['checks'][0],['channel'=>'filter','kind'=>'native_indexed_rule_parity','component'=>'page','status'=>'passed']);
$rr=$c::normalize_component_observation($rules)['filter_indexer_rules'];
expect($rr['complete']&&$rr['status']==='passed','native rule marker parity accepted independently');
$rules['component_instances']['filter_indexer_rules']['matched']=2;
$rules['component_instances']['filter_indexer_rules']['mismatched']=1;
$rr=$c::normalize_component_observation($rules)['filter_indexer_rules'];
expect(!$rr['complete']&&$rr['status']==='failed','hidden or disabled marker drift rejects pass');
$rules['checks'][1]['status']='failed';
expect($c::normalize_component_observation($rules)['filter_indexer_rules']['complete'],'rule mismatch retained');
$rules['component_instances']['filter_indexer_rules']['contract']='mad4b.filter-indexer-observation.v1';
expect($c::normalize_component_observation($rules)===null,'counter receipt cannot substitute rule receipt');
echo "PRESENTATION_FILTER_RULES: PASS independent rule marker evidence and invalid contract rejection\n";

$rules['component_instances']['filter_indexer_rules']['contract']='mad4b.filter-indexer-rules.v1';
$rules['component_instances']['filter_indexer_rules']['matched']=3;
$rules['component_instances']['filter_indexer_rules']['mismatched']=0;
$rules['component_instances']['filter_indexer_rules']['effects']=['matched'=>3,'mismatched'=>0,'external'=>0,'unresolved'=>0];
$rules['checks'][1]['status']='passed';
$rules['checks'][]=array_replace($rules['checks'][1],['kind'=>'native_indexed_rule_effect']);
$rr=$c::normalize_component_observation($rules)['filter_indexer_rules'];
expect($rr['complete']&&$rr['effect_status']==='passed'&&!$rr['certifies_interaction'],'CSS evidence not full interaction proof');
$rules['component_instances']['filter_indexer_rules']['effects']=['matched'=>2,'mismatched'=>1,'external'=>0,'unresolved'=>0];
$rr=$c::normalize_component_observation($rules)['filter_indexer_rules'];
expect(!$rr['complete']&&$rr['effect_status']==='failed','local CSS override rejects success');
$rules['component_instances']['filter_indexer_rules']['effects']=['matched'=>2,'mismatched'=>0,'external'=>1,'unresolved'=>0];
$rules['checks'][2]['status']='unknown';
$rr=$c::normalize_component_observation($rules)['filter_indexer_rules'];
expect($rr['complete']&&$rr['effect_status']==='unknown','external visibility kept distinct from local failure');
$rules['component_instances']['filter_indexer_rules']['matched']=2;
$rules['component_instances']['filter_indexer_rules']['mismatched']=1;
expect($c::normalize_component_observation($rules)===null,'effect qualification cannot exceed marker matches');
echo "PRESENTATION_FILTER_RULE_EFFECT: PASS local CSS, inherited context and inconsistent counts\n";

$hier=$packet;
$hier['component_instances']['filter_hierarchy']=['contract'=>'mad4b.filter-hierarchy-observation.v1','complete'=>true,
 'instances'=>1,'ready'=>1,'pending'=>0,'mismatched'=>0,'unresolved'=>0,
 'events'=>['complete'=>true,'updates'=>1,'completed'=>1,'ambiguous'=>0,'orphan'=>0,'pending'=>0,'private'=>'not-exported']];
$hier['checks'][]=array_replace($hier['checks'][0],['channel'=>'filter','kind'=>'native_hierarchy_consistency','component'=>'page','status'=>'passed']);
$hr=$c::normalize_component_observation($hier)['filter_hierarchy'];
expect($hr['complete']&&$hr['status']==='passed'&&!$hr['certifies_parent_query'],'hierarchy consistency is not parent query proof');
expect(!str_contains(json_encode($hr),'not-exported'),'no hierarchy payload persisted');
$hier['component_instances']['filter_hierarchy']['events']['completed']=0;
$hier['component_instances']['filter_hierarchy']['events']['pending']=1;
$hr=$c::normalize_component_observation($hier)['filter_hierarchy'];
expect(!$hr['complete']&&$hr['status']==='unknown','incomplete hierarchy update rejects claimed pass');
$hier['component_instances']['filter_hierarchy']['events']['completed']=2;
expect($c::normalize_component_observation($hier)===null,'impossible hierarchy completion counts');
echo "PRESENTATION_FILTER_HIERARCHY: PASS native level consistency, privacy and event validation\n";

$hier['component_instances']['filter_hierarchy']['events']=['complete'=>true,'updates'=>1,'completed'=>1,'ambiguous'=>0,'orphan'=>0,'pending'=>0,
 'response_matched'=>1,'response_mismatched'=>0,'response_unresolved'=>0];
$hier['checks'][]=array_replace($hier['checks'][1],['kind'=>'native_hierarchy_response_parity','status'=>'passed']);
$hr=$c::normalize_component_observation($hier)['filter_hierarchy'];
expect($hr['complete']&&$hr['response_status']==='passed'&&!$hr['certifies_parent_query'],'option parity is not parent request proof');
$hier['component_instances']['filter_hierarchy']['events']['response_matched']=0;
$hier['component_instances']['filter_hierarchy']['events']['response_mismatched']=1;
$hr=$c::normalize_component_observation($hier)['filter_hierarchy'];
expect(!$hr['complete']&&$hr['response_status']==='failed','response mismatch rejects pass');
$hier['checks'][2]['status']='failed';
expect($c::normalize_component_observation($hier)['filter_hierarchy']['complete'],'consistent response failure retained');
$hier['component_instances']['filter_hierarchy']['events']['response_matched']=1;
expect($c::normalize_component_observation($hier)===null,'response parity total bounded by completed updates');
echo "PRESENTATION_HIERARCHY_RESPONSE: PASS response parity, mismatch and counter validation\n";

$hier['component_instances']['filter_hierarchy']['events']['response_matched']=1;
$hier['component_instances']['filter_hierarchy']['events']['response_mismatched']=0;
$hier['component_instances']['filter_hierarchy']['events']['parent_binding']=['attached'=>true,'verified'=>1,'stale'=>0,'unresolved'=>0];
$hier['checks'][2]['status']='passed';
$hier['checks'][]=array_replace($hier['checks'][1],['kind'=>'native_hierarchy_parent_binding','status'=>'passed']);
$hr=$c::normalize_component_observation($hier)['filter_hierarchy'];
expect($hr['complete']&&$hr['parent_status']==='passed'&&!$hr['certifies_parent_query'],'parent binding distinct from semantic query proof');
$hier['component_instances']['filter_hierarchy']['events']['parent_binding']['verified']=0;
$hier['component_instances']['filter_hierarchy']['events']['parent_binding']['stale']=1;
$hr=$c::normalize_component_observation($hier)['filter_hierarchy'];
expect(!$hr['complete']&&$hr['parent_status']==='failed','stale parent binding rejects pass');
$hier['checks'][3]['status']='failed';
expect($c::normalize_component_observation($hier)['filter_hierarchy']['complete'],'consistent stale parent retained');
$hier['component_instances']['filter_hierarchy']['events']['parent_binding']['attached']=false;
expect($c::normalize_component_observation($hier)===null,'unattached observer cannot qualify stale binding');
echo "PRESENTATION_HIERARCHY_PARENT: PASS exact parent binding, stale generation and evidence validation\n";

$source=$packet;
$source['checks'][]=array_replace($packet['checks'][0],['channel'=>'source','kind'=>'raw_navigation_evidence','component'=>'page']);
$source['component_instances']['raw_html']=[
 'contract'=>'mad4b.raw-html-observation.v1','available'=>true,'complete'=>true,
 'response_sha256'=>str_repeat('b',64),'response_bytes'=>200,
 'source'=>['complete'=>true,'truncated'=>false,'malformed'=>0,'rows'=>[
 ['key'=>'document:123','count'=>1],['key'=>'filter:42','count'=>1],['key'=>'component:123:same','count'=>1]]],
 'dom'=>['complete'=>true,'truncated'=>false,'malformed'=>0,'rows'=>[
 ['key'=>'document:123','count'=>1],['key'=>'component:123:same','count'=>2],['key'=>'query:17','count'=>1]]],
 'comparison'=>['shared'=>1,'source_only'=>1,'dom_only'=>1,'count_changed'=>1],'html'=>'private source body'];
$r=$c::normalize_component_observation($source)['raw_html'];
expect($r['complete']&&$r['comparison']['source_only']===1&&!$r['absence_proven']&&!$r['certifies_behavior'],'source and DOM differences independently derived');
expect(!str_contains(json_encode($r),'private source body'),'raw HTML never stored');
$bad=$source;$bad['component_instances']['raw_html']['comparison']['shared']=2;
expect($c::normalize_component_observation($bad)===null,'forged marker comparison rejected');
$bad=$source;$bad['component_instances']['raw_html']['source']['rows'][]=['key'=>'document:123','count'=>1];
expect($c::normalize_component_observation($bad)===null,'duplicate marker rejected');
$bad=$source;$bad['component_instances']['raw_html']['response_bytes']=4194305;
expect($c::normalize_component_observation($bad)===null,'oversized response rejected');
$source['component_instances']['raw_html']=['contract'=>'mad4b.raw-html-observation.v1','available'=>false,'complete'=>false];
$source['checks'][1]['status']='unknown';
expect($c::normalize_component_observation($source)['raw_html']['available']===false,'unavailable capture recorded without certification');
$source['checks'][1]['status']='passed';
expect($c::normalize_component_observation($source)===null,'unavailable capture cannot claim pass');
echo "PRESENTATION_RAW_HTML: PASS normalization, exact deltas, privacy, duplicate and unavailable evidence\n";
$source['checks'][1]['status']='passed';
$source['component_instances']['raw_html']=[
 'contract'=>'mad4b.raw-html-observation.v1','available'=>true,'complete'=>true,
 'response_sha256'=>str_repeat('b',64),'response_bytes'=>200,
 'source'=>['complete'=>true,'truncated'=>false,'malformed'=>0,'rows'=>[
 ['key'=>'document:123','count'=>1],['key'=>'location:123:header','count'=>1],
 ['key'=>'filter:42','count'=>1],['key'=>'filter_binding:42:jet-engine:default','count'=>1]]],
 'dom'=>['complete'=>true,'truncated'=>false,'malformed'=>0,'rows'=>[['key'=>'document:123','count'=>1]]],
 'comparison'=>['shared'=>1,'source_only'=>3,'dom_only'=>0,'count_changed'=>0]];
$clean=$c::normalize_component_observation($source);
expect($clean['raw_html']['complete'],'location and filter provider binding normalized');
$GLOBALS['options'][$c::COMPONENT_OPTION]=['source'=>$clean,'stale'=>array_replace($clean,['page'=>home_url('/old/'),'at'=>time()-999999]),
 'foreign'=>array_replace($clean,['page'=>'https://foreign.example.invalid/'])];
$routes=$c::observed_filter_route_candidates();
expect(count($routes['routes'])===1&&$routes['routes'][0]['source']&&!$routes['routes'][0]['dom']&&!$routes['complete_graph'],'source-only route is positive evidence; stale and foreign excluded');
echo "PRESENTATION_RAW_HTML_IMPACT: PASS source-only route, typed location/provider, freshness and origin\n";

$aligned=$packet;
$aligned['checks'][]=array_replace($packet['checks'][0],['channel'=>'source','kind'=>'raw_navigation_evidence','component'=>'page']);
$aligned['checks'][]=array_replace($packet['checks'][0],['channel'=>'source','kind'=>'native_location_source_dom_alignment','component'=>'page']);
$evidence=['contract'=>'mad4b.elementor-location-evidence.v1','rendered_at'=>gmdate('c',$now),'locations'=>[
 'header'=>['expected'=>[123],'printed'=>[123],'complete'=>true,'selection_complete'=>true],
 'footer'=>['expected'=>[],'printed'=>[],'complete'=>true,'selection_complete'=>true]]];
$aligned['elementor_evidence']=$evidence;
$native=['state'=>'present','evidence'=>$evidence];
$projection=['complete'=>true,'truncated'=>false,'malformed'=>0,'rows'=>[['key'=>'location:123:header','count'=>1]]];
$aligned['component_instances']['raw_html']=[
 'contract'=>'mad4b.raw-html-observation.v1','available'=>true,'complete'=>true,'response_sha256'=>str_repeat('b',64),'response_bytes'=>200,
 'source'=>$projection,'dom'=>$projection,'comparison'=>['shared'=>1,'source_only'=>0,'dom_only'=>0,'count_changed'=>0],
 'native_source'=>$native,'native_dom'=>$native,
 'location_alignment'=>['status'=>'passed','receipt_bound'=>true,'locations'=>[['location'=>'footer','state'=>'NATIVE_EMPTY'],['location'=>'header','state'=>'CONSISTENT']]]];
$r=$c::normalize_component_observation($aligned)['raw_html'];
expect($r['location_alignment']['receipt_bound']&&$r['location_alignment']['status']==='passed'&&!$r['location_alignment']['certifies_conditions'],'three-layer parity independently recomputed');
$bad=$aligned;$bad['elementor_evidence']['locations']['header']['expected']=[124];
expect($c::normalize_component_observation($bad)===null,'top-level receipt must bind exact raw marker');
$bad=$aligned;$bad['component_instances']['raw_html']['location_alignment']['locations'][0]['state']='CONSISTENT';
expect($c::normalize_component_observation($bad)===null,'forged state rejected');
$transition=$aligned;
$transition['component_instances']['raw_html']['dom']['rows']=[];
$transition['component_instances']['raw_html']['comparison']=['shared'=>0,'source_only'=>1,'dom_only'=>0,'count_changed'=>0];
$transition['component_instances']['raw_html']['location_alignment']['status']='unknown';
$transition['component_instances']['raw_html']['location_alignment']['locations'][1]['state']='DOM_TRANSITION';
$transition['checks'][2]['status']='unknown';
expect($c::normalize_component_observation($transition)['raw_html']['location_alignment']['status']==='unknown','DOM change is unresolved, not native failure');
$forged=$transition;$forged['checks'][2]['status']='passed';
expect($c::normalize_component_observation($forged)===null,'DOM transition cannot claim successful check');
$bad=$aligned;$bad['component_instances']['raw_html']['native_dom']['evidence']['rendered_at']=gmdate('c',$now-1);
expect($c::normalize_component_observation($bad)===null,'changed native marker invalidates receipt binding');
echo "PRESENTATION_NATIVE_SOURCE_DOM: PASS exact native receipt, empty selection, server recomputation, transitions and forged binding\n";

// Compare exact component revisions without claiming that CSS hiding is a
// native deny or that a missing instance proves a data/visibility condition.
$native_now=MAD4B_SCP_Presentation_Integrity_V1::document_components(123,$GLOBALS['document_nodes'])['components'][1];
$binding=['component_key'=>$native_now['component_key'],'definition_digest'=>$native_now['definition_digest']];
$key='binding:123:same:'.$binding['component_key'].':'.$binding['definition_digest'];
$component=$packet;
$component['checks'][]=array_replace($packet['checks'][0],['channel'=>'source','kind'=>'raw_navigation_evidence','component'=>'page']);
$component['component_instances']['instances']=[array_replace($row,['native_binding'=>$binding,'visible'=>false])];
$component['component_instances']['total']=1;
$part=['complete'=>true,'truncated'=>false,'malformed'=>0,'rows'=>[['key'=>'component:123:same','count'=>1],['key'=>$key,'count'=>1]]];
$component['component_instances']['raw_html']=[
 'contract'=>'mad4b.raw-html-observation.v1','available'=>true,'complete'=>true,'response_sha256'=>str_repeat('b',64),'response_bytes'=>500,
 'source'=>$part,'dom'=>$part,'comparison'=>['shared'=>2,'source_only'=>0,'dom_only'=>0,'count_changed'=>0]];
$alignment=$c::normalize_component_observation($component)['raw_html']['component_alignment'];
expect($alignment['rows'][0]['state']==='CURRENT_MARKER_MATCHED'&&$alignment['summary']['hidden']===1&&
 !$alignment['certifies_visibility_policy']&&!$alignment['certifies_data_behavior'],'current definition and observed hiding are separate');
$removed=$component;
$removed['component_instances']['instances']=[];$removed['component_instances']['total']=0;
$removed['component_instances']['raw_html']['dom']['rows']=[];
$removed['component_instances']['raw_html']['comparison']=['shared'=>0,'source_only'=>2,'dom_only'=>0,'count_changed'=>0];
$alignment=$c::normalize_component_observation($removed)['raw_html']['component_alignment'];
expect($alignment['rows'][0]['state']==='SOURCE_ONLY'&&!$alignment['absence_proven'],'source-only exact marker is a transition, not condition denial');
$changed=$removed;$changed['component_instances']['instances']=$component['component_instances']['instances'];$changed['component_instances']['total']=1;
$alignment=$c::normalize_component_observation($changed)['raw_html']['component_alignment'];
expect($alignment['rows'][0]['state']==='UNRESOLVED'&&!$alignment['complete_marker_inventory'],'different live snapshot counts unresolved');
$original_nodes=$GLOBALS['document_nodes'];
$GLOBALS['document_nodes'][0]['settings']['hide_mobile']='new-setting';
$alignment=$c::normalize_component_observation($removed)['raw_html']['component_alignment'];
expect($alignment['rows'][0]['state']==='STALE_DEFINITION'&&$alignment['summary']['stale']===1,'stale response-only component detected against current authored ancestor');
$GLOBALS['document_nodes']=$original_nodes;
$bad=$component;
$bad['component_instances']['raw_html']['source']['rows'][1]['count']=2;
$bad['component_instances']['raw_html']['comparison']=['shared'=>1,'source_only'=>0,'dom_only'=>0,'count_changed'=>1];
expect($c::normalize_component_observation($bad)===null,'binding count cannot exceed complete ordinary marker count');
echo "PRESENTATION_COMPONENT_SOURCE_ALIGNMENT: PASS revision, hidden state, source-only transition, stale ancestor and snapshot mismatch\n";

$tree=MAD4B_SCP_Presentation_Integrity_V1::document_components(123,$GLOBALS['document_nodes'])['components'];
$attempt=static fn($id,$parent,$native,$gate)=>[
 'attempt'=>$id,'parent_attempt'=>$parent,'document_id'=>123,'element_id'=>$native['element_id'],
 'component_key'=>$native['component_key'],'definition_digest'=>$native['definition_digest'],
 'decision'=>$gate,'completed'=>true,'lineage_complete'=>true];
$decision_marker=['state'=>'present','evidence'=>['contract'=>'mad4b.native-component-render-decisions.v1',
 'rendered_at'=>gmdate('c',$now),'complete'=>true,
 'rows'=>[$attempt(1,null,$tree[0],'deny'),$attempt(2,1,$tree[1],'allow')]]];
$gates=$removed;
$gates['component_instances']['raw_html']['source']['rows']=[];
$gates['component_instances']['raw_html']['comparison']=['shared'=>0,'source_only'=>0,'dom_only'=>0,'count_changed'=>0];
$gates['component_instances']['raw_html']['decision_source']=$decision_marker;
$gates['component_instances']['raw_html']['decision_dom']=$decision_marker;
$r=$c::normalize_component_observation($gates)['raw_html']['render_decisions'];
expect($r['state']==='OBSERVED_GATES_QUALIFIED'&&$r['rows'][0]['effective_gate']==='deny'&&
 $r['rows'][1]['effective_gate']==='ancestor_deny'&&$r['source_count_comparison']['matched']===2,'buffered child suppressed by native parent');
expect(!$r['certifies_condition_cause']&&!$r['certifies_css_visibility']&&!$r['absence_proven'],'no provider cause or visibility proof');
$bad=$gates;$bad['component_instances']['raw_html']['decision_dom']['evidence']['rows'][0]['decision']='allow';
$r=$c::normalize_component_observation($bad)['raw_html']['render_decisions'];
expect($r['state']==='UNRESOLVED'&&!$r['receipt_bound'],'client-mutated gate receipt not trusted');
$bad=$gates;
foreach(['decision_source','decision_dom'] as $phase)$bad['component_instances']['raw_html'][$phase]['evidence']['rows'][1]['parent_attempt']=null;
$r=$c::normalize_component_observation($bad)['raw_html']['render_decisions'];
expect($r['state']==='PARTIAL'&&$r['summary']['unknown']===1,'missing native parent not proof of local allow');
$bad=$gates;
foreach(['decision_source','decision_dom'] as $phase)$bad['component_instances']['raw_html'][$phase]['evidence']['rows'][0]['definition_digest']=str_repeat('f',64);
$r=$c::normalize_component_observation($bad)['raw_html']['render_decisions'];
expect($r['summary']['stale']===1&&$r['state']==='PARTIAL','stale ancestor cannot qualify');
echo "PRESENTATION_NATIVE_RENDER_GATES: PASS final gate, inherited suppression, source count, mutated receipt and stale lineage\n";

$causal=$gates;
foreach(['decision_source','decision_dom'] as $phase){
    $rows=&$causal['component_instances']['raw_html'][$phase]['evidence']['rows'];
    $rows[0]['input_gate']='allow';$rows[0]['guard']='shared_false_guard_present';$rows[0]['condition_calls']=2;
    $rows[1]['input_gate']='allow';$rows[1]['guard']='shared_false_guard_absent';
    unset($rows);
}
$r=$c::normalize_component_observation($causal)['raw_html']['render_decisions'];
expect($r['rows'][0]['gate_transition']==='FILTER_SUPPRESSED_NATIVE_ALLOW'&&
 $r['rows'][0]['native_condition_invoked']&&$r['rows'][0]['condition_guard_candidate']&&
 !$r['rows'][0]['certifies_provider_cause']&&!$r['rows'][0]['certifies_data_state'],'native condition candidate not proof of exact provider cause');
expect($r['rows'][1]['gate_transition']==='ANCESTOR_SUPPRESSION','local allow inherited ancestor deny');
foreach(['decision_source','decision_dom'] as $phase){
    $rows=&$causal['component_instances']['raw_html'][$phase]['evidence']['rows'];
    $rows[0]['input_gate']='deny';$rows[0]['guard']='shared_false_guard_absent';$rows[0]['condition_calls']=0;
    unset($rows);
}
$r=$c::normalize_component_observation($causal)['raw_html']['render_decisions'];
expect($r['rows'][0]['gate_transition']==='NATIVE_INPUT_DENY_PRESERVED'&&!$r['rows'][0]['certifies_data_state'],'initial deny not evidence of missing field or empty data');
$bad=$causal;$bad['component_instances']['raw_html']['decision_source']['evidence']['rows'][0]['condition_calls']=101;
expect($c::normalize_component_observation($bad)===null,'bounded condition observations');
echo "PRESENTATION_NATIVE_GATE_CAUSE: PASS input/final transition, condition invocation, inherited suppression and data-state uncertainty\n";

$original_nodes=$GLOBALS['document_nodes'];
$field_nodes=[['id'=>'field','elType'=>'widget','widgetType'=>'jet-listing-dynamic-field','settings'=>[]]];
$GLOBALS['document_nodes']=$field_nodes;
$native=MAD4B_SCP_Presentation_Integrity_V1::document_components(123,$field_nodes)['components'][0];
$sample=$gates;
foreach(['decision_source','decision_dom'] as $phase){
 $sample['component_instances']['raw_html'][$phase]['evidence']['rows']=[
  $attempt(1,null,$native,'deny')+['input_gate'=>'deny','field_output'=>'empty_suppressed','field_observations'=>1]];
}
$r=$c::normalize_component_observation($sample)['raw_html']['render_decisions'];
expect($r['rows'][0]['native_field_state']==='NATIVE_EMPTY_SUPPRESSED'&&!$r['rows'][0]['certifies_data_state'],'native emptiness outcome is not metadata existence');
foreach(['decision_source','decision_dom'] as $phase){
 $sample['component_instances']['raw_html'][$phase]['evidence']['rows'][0]['field_output']='fallback_selected';
 $sample['component_instances']['raw_html'][$phase]['evidence']['rows'][0]['decision']='allow';
 $sample['component_instances']['raw_html'][$phase]['evidence']['rows'][0]['lineage_complete']=false;
}
$r=$c::normalize_component_observation($sample)['raw_html']['render_decisions'];
expect($r['rows'][0]['native_field_state']==='NATIVE_FALLBACK_SELECTED'&&$r['rows'][0]['local_decision_qualified']&&
 $r['rows'][0]['local_gate_transition']==='FILTER_ALLOWED_NATIVE_DENY'&&$r['rows'][0]['effective_gate']==='unknown'&&
 !$r['rows'][0]['certifies_fallback_output'],'detached fallback choice qualified locally, effective output unresolved');
$bad=$sample;$bad['component_instances']['raw_html']['decision_dom']['evidence']['rows'][0]['field_observations']=2;
expect($c::normalize_component_observation($bad)===null,'duplicate field invocation cannot claim selected output');
$GLOBALS['document_nodes']=$original_nodes;
echo "PRESENTATION_NATIVE_FIELD_OUTPUT: PASS native empty suppression, fallback selection, detached local gate and ambiguity\n";

$fresh=$component;
$marker=['state'=>'present','evidence'=>['contract'=>'mad4b.origin-response-freshness.v1','path_digest'=>hash('sha256','/fixture/'),'request_started_ms'=>$now*1000-500,'rendered_ms'=>$now*1000-100]];
foreach(['freshness_source','freshness_dom'] as $phase)$fresh['component_instances']['raw_html'][$phase]=$marker;
$r=$c::normalize_component_observation($fresh)['raw_html']['response_freshness'];
expect($r['receipt_bound']&&$r['request_started_ms']===$now*1000-500,'matching source and DOM origin marker');
$fresh['component_instances']['raw_html']['freshness_dom']['evidence']['rendered_ms']++;
$r=$c::normalize_component_observation($fresh)['raw_html']['response_freshness'];
expect(!$r['receipt_bound'],'changed origin marker not bound');
$fresh['component_instances']['raw_html']['freshness_dom']['evidence']['rendered_ms']=0;
expect($c::normalize_component_observation($fresh)===null,'invalid request interval rejected');
echo "PRESENTATION_ORIGIN_RESPONSE_MARKER: PASS exact source/DOM binding and invalid interval\n";
echo "PASS all isolated assertions complete\n";
