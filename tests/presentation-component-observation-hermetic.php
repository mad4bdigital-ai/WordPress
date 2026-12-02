<?php
define('ABSPATH',__DIR__);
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
$clean=$c::normalize_component_observation($packet);
expect(is_array($clean)&&count($clean['instances'])===2&&$clean['certifies_behavior']===false,'normalized repeated instances');
expect($c::store_component_observation($clean),'readback');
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
echo "PASS all isolated assertions complete\n";
