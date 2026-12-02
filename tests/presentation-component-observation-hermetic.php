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
$GLOBALS['admin']=false;expect(!$c::store_component_observation($clean),'admin required');
echo "PRESENTATION_COMPONENT_OBSERVATION: PASS normalized transport, readback, privacy, scope, freshness, partial evidence\n";
