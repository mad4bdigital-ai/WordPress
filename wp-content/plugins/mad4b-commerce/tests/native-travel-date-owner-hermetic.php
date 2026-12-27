<?php
// Run without a WordPress installation or MU directory.
define('ABSPATH','/fixture/');
define('MAD4B_PRESENTATION_RUNTIME_ENABLED',true);
function current_time($format){return (new DateTimeImmutable('today',wp_timezone()))->format($format);}
function wp_parse_url($url,$component=-1){return parse_url($url,$component);}
function wp_timezone(){return new DateTimeZone('Africa/Cairo');}
function add_action(...$args){}
function add_filter(...$args){$GLOBALS['date_test_hooks'][]=$args;}
function wp_doing_ajax(){return false;}
function wp_unslash($v){return $v;}
function sanitize_text_field($v){return trim(strip_tags((string)$v));}
function get_option($key,$default=false){return $GLOBALS['date_test_options'][$key]??$default;}
function is_user_logged_in(){return false;}
function is_admin(){return false;}
function is_singular($type){return false;}
function is_wp_error($v){return $v instanceof WP_Error;}
class WP_Error { public function __construct(public string $code){} public function get_error_code(){return $this->code;} }
define('DAY_IN_SECONDS',86400);
require dirname(__DIR__).'/modules/presentation/unified-date-presentation-v1.php';
function check($ok,$name){if(!$ok)throw new RuntimeException($name);echo "PASS $name\n";}
$cases=[['2028.2.9','2028-02-09'],[' 2028-02-29 ','2028-02-29'],['2027-02-29',null],['2028.2.30',null],['2028-13-01',null],['2028-2-09',null],['',null],[[],null],[null,null],[str_repeat('1',91),null],['2028-02-09T00:00:00',null]];
foreach($cases as $i=>[$input,$expected])check(MAD4B_Unified_Date_Intent_V1::parse_legacy_date($input)===$expected,'parser_'.$i);
check(!function_exists('mad4b_shared_travel_date_parse_v1'),'no_mu_parser');
$future=(new DateTimeImmutable('today',wp_timezone()))->modify('+15 days');$_GET=['travel_date'=>$future->format('Y.n.j')];$r=mad4b_unified_date_request_v1();check($r['status']==='valid'&&$r['intent']['date_from']===$future->format('Y-m-d')&&!$r['intent']['booking_authorized'],'native_request_without_mu');
$_GET=['travel_date'=>'2028-02-30'];check(mad4b_unified_date_request_v1()['status']==='absent','invalid_legacy_request');
$_GET=['travel_date'=>(new DateTimeImmutable('today',wp_timezone()))->format('Y-m-d')];check(mad4b_unified_date_request_v1()['status']==='absent','lead_time_preserved');

require dirname(__DIR__).'/legacy-mu-tree/shared-product-core/adapters/presentation-catalog-context-v1.php';
$end=$future->modify('+30 days');$range=$future->format('Y.n.j').'-'.$end->format('Y.n.j');
check(MAD4B_Unified_Date_Intent_V1::parse_legacy_window($range)===['from'=>$future->format('Y-m-d'),'to'=>$end->format('Y-m-d')],'legacy_range_maximum');
check(MAD4B_Unified_Date_Intent_V1::parse_legacy_window($future->format('Y.n.j').'-'.$end->modify('+1 day')->format('Y.n.j'))===null,'range_above_maximum_denied');
check(MAD4B_Unified_Date_Intent_V1::parse_legacy_window($end->format('Y.n.j').'-'.$future->format('Y.n.j'))===null,'reverse_range_denied');
check(MAD4B_Unified_Date_Intent_V1::parse_legacy_window((new DateTimeImmutable('yesterday',wp_timezone()))->format('Y-m-d'))===null,'past_range_denied');
check(!function_exists('mad4b_shared_travel_date_window_v1'),'no_mu_window');
check(is_array(shared_presentation_catalog_url_context_v1('/tours-and-activities/?travel_date='.$future->format('Y.n.j'))),'catalog_date_without_mu');
check(shared_presentation_catalog_url_context_v1('/tours-and-activities/?travel_date=2028-02-30')===null,'catalog_invalid_date_denied');
$facet='/tours-and-activities/jsf/jet-engine:tours_query_archive/meta/advanced_date__any__mad4b_tour_date_start__mad4b_tour_date_end!date:';
check(is_array(shared_presentation_catalog_url_context_v1($facet.$range.'/')),'catalog_range_without_mu');
check(shared_presentation_catalog_url_context_v1($facet.$end->format('Y.n.j').'-'.$future->format('Y.n.j').'/')===null,'catalog_invalid_range_denied');

$_GET=[];$_SERVER['REQUEST_URI']=$facet.$range.'/';
$r=mad4b_unified_date_request_v1();
check($r['status']==='valid'&&$r['intent']['mode']==='flex'&&$r['intent']['date_from']===$future->format('Y-m-d')&&$r['intent']['date_to']===$end->format('Y-m-d'),'legacy_pretty_route_native_intent');
check(!$r['intent']['booking_authorized']&&!$r['intent']['availability_confirmed'],'legacy_date_display_only');
$_SERVER['REQUEST_URI']=$facet.$future->format('Y.n.j').'/';
$r=mad4b_unified_date_request_v1();
check($r['status']==='valid'&&$r['intent']['mode']==='fixed','legacy_pretty_fixed');
$_SERVER['REQUEST_URI']=$facet.$end->format('Y.n.j').'-'.$future->format('Y.n.j').'/';
check(mad4b_unified_date_request_v1()['status']==='invalid','legacy_invalid_does_not_broaden');
$_SERVER['REQUEST_URI']='/unrelated/jsf/jet-engine:tours_query_archive/meta/advanced_date__any__mad4b_tour_date_start__mad4b_tour_date_end!date:'.$range.'/';
check(mad4b_unified_date_request_v1()['status']==='invalid','unqualified_archive_rejected');
$_SERVER['REQUEST_URI']=$facet.$range.'/';
$_GET=['mad4b_date_mode'=>'fixed','mad4b_date_from'=>$future->format('Y-m-d')];
check(mad4b_unified_date_request_v1()['intent']['mode']==='fixed','explicit_canonical_precedence');
$from=(new DateTimeImmutable($future->format('Y-m-d'),new DateTimeZone('UTC')))->getTimestamp();
$to=(new DateTimeImmutable($end->format('Y-m-d'),new DateTimeZone('UTC')))->getTimestamp()+DAY_IN_SECONDS-1;
$pair=['relation'=>'OR',['key'=>'mad4b_tour_date_start','value'=>[$from,$to],'type'=>'NUMERIC','compare'=>'BETWEEN'],['key'=>'mad4b_tour_date_end','value'=>[$from,$to],'type'=>'NUMERIC','compare'=>'BETWEEN']];
$unrelated=['key'=>'start_price','compare'=>'>=','value'=>100];
$other=$pair;$other[0]['value'][0]++;
$meta=['relation'=>'AND',1=>$pair,2=>$unrelated,3=>$other];
check(mad4b_unified_date_strip_legacy_archive_meta_v1($meta,['from'=>$future->format('Y-m-d'),'to'=>$end->format('Y-m-d')])===['relation'=>'AND',2=>$unrelated,3=>$other],'only_exact_synthetic_meta_removed');
check(mad4b_unified_date_intersect_post_ids_v1([11,12],['post__in'=>[0]])===[0],'deny_all_preserved');

$orMeta=$meta;$orMeta['relation']='OR';
check(mad4b_unified_date_strip_legacy_archive_meta_v1($orMeta,['from'=>$future->format('Y-m-d'),'to'=>$end->format('Y-m-d')])===$orMeta,'outer_or_not_rewritten');

$mu=dirname(__DIR__,3).'/plugins/mad4b-platform/modules/infra/481-mad4b-travel-date-presentation.php';
if(is_file($mu)){
 require $mu;
 $legacy=null;
 foreach($GLOBALS['date_test_hooks'] as $hook){
  if($hook[0]==='jet-engine/query-builder/types/posts-query/args'&&($hook[2]??null)===75)$legacy=$hook[1];
 }
 check(is_callable($legacy),'legacy_callback_present');
 $GLOBALS['date_test_options']['mad4b_unified_date_enabled_v1']='on';
 $_GET=['travel_date'=>'2028-02-30'];
 $args=['post__in'=>[0],'meta_query'=>$meta];
 check($legacy($args,(object)['id'=>5,'query_id'=>'tours_query_archive'])===$args,'legacy_yields_to_native_owner');
 $GLOBALS['date_test_options']['mad4b_unified_date_enabled_v1']='off';
 check($legacy(['post__in'=>[11]],(object)['id'=>5,'query_id'=>'tours_query_archive'])===['post__in'=>[0]],'legacy_retains_disabled_native_fallback');
}

function has_filter($hook){return !empty($GLOBALS['date_test_wpml'])&&in_array($hook,['wpml_current_language','wpml_object_id'],true);}
function apply_filters($hook,$value,...$args){
 if($hook==='wpml_current_language')return $GLOBALS['date_test_language'];
 if($hook==='wpml_object_id'){
  $language=$args[2]??'';
  return $language==='en'?$value:($value===11?21:0);
 }
 return $value;
}
function wp_json_encode($value){return json_encode($value);}
function get_posts($args){return [100,101];}
function update_meta_cache($type,$ids){}
function get_post_meta($id,$key,$single){return [100=>11,101=>12][$id]??0;}
function get_post_type($id){return in_array($id,[11,12,21],true)?'tours-and-activities':'tour-rates';}
function get_post_status($id){return 'publish';}
$projection=null;$owner=null;
foreach($GLOBALS['date_test_hooks'] as $hook){
 if($hook[0]==='dfsb_commerce_date_count_projection')$projection=$hook[1];
 if($hook[0]==='jet-engine/query-builder/types/posts-query/args'&&($hook[2]??null)===65)$owner=$hook[1];
}
check(is_callable($projection)&&is_callable($owner),'date_projection_and_owner_registered');
$GLOBALS['date_test_wpml']=true;
$GLOBALS['date_test_options']['mad4b_unified_date_enabled_v1']='on';
$ctx=['provider'=>'jet-engine','query_id'=>'tours_query_archive','commerce_date_params'=>['mad4b_date_mode'=>'fixed','mad4b_date_from'=>$future->format('Y-m-d')]];
foreach(['en'=>[11,12],'de'=>[21]] as $lang=>$ids){
 $GLOBALS['date_test_language']=$lang;$ctx['language']=$lang;
 $before=$_GET; $r=$projection(null,$ctx);
 check($r['post_ids']===$ids&&!$r['authorizing']&&!$r['booking_authorized'],'projection_locale_'.$lang);
 check($_GET===$before,'projection_does_not_mutate_request_'.$lang);
 $_GET=$ctx['commerce_date_params'];
 $args=$owner([], (object)['query_id'=>'tours_query_archive']);
 check($args['post__in']===$ids,'native_owner_projection_parity_'.$lang);
}
check($projection(null,array_replace($ctx,['language'=>'en']))===null,'projection_wrong_context_rejected');
check($projection(null,array_replace($ctx,['query_id'=>'other']))===null,'projection_wrong_provider_rejected');
check($projection(null,array_replace($ctx,['commerce_date_params'=>['mad4b_date_mode'=>'fixed','mad4b_date_from'=>[]]]))===null,'projection_invalid_shape_rejected');
$GLOBALS['date_test_options']['mad4b_unified_date_enabled_v1']='off';
check($projection(null,$ctx)===null,'projection_disabled_owner_rejected');

$GLOBALS['date_test_options']['mad4b_unified_date_enabled_v1']='on';
$legacyContext=array_replace($ctx,['commerce_date_params'=>['legacy_archive_date'=>$range],'commerce_native_meta_query'=>[$pair]]);
$r=$projection(null,$legacyContext);
check(is_array($r)&&$r['native_meta_consumed']===true&&$r['post_ids']===[21],'projection_consumes_exact_legacy_pair');
$extra=$legacyContext;$extra['commerce_native_meta_query'][]=$unrelated;
check($projection(null,$extra)===null,'projection_rejects_extra_meta');
$wrong=$legacyContext;$wrong['commerce_native_meta_query']=[$other];
check($projection(null,$wrong)===null,'projection_rejects_wrong_legacy_bounds');
$ajaxLegacy=$legacyContext;unset($ajaxLegacy['commerce_native_meta_query']);
check(is_array($projection(null,$ajaxLegacy)),'projection_normalizes_explicit_legacy_payload');
$conflict=$ajaxLegacy;$conflict['commerce_date_params']['mad4b_date_mode']='fixed';
check($projection(null,$conflict)===null,'projection_rejects_mixed_legacy_canonical');
