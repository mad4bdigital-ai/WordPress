<?php
// Run without a WordPress installation or MU directory.
define('ABSPATH','/fixture/');
define('MAD4B_PRESENTATION_RUNTIME_ENABLED',true);
function current_time($format){return (new DateTimeImmutable('today',wp_timezone()))->format($format);}
function wp_parse_url($url,$component=-1){return parse_url($url,$component);}
function wp_timezone(){return new DateTimeZone('Africa/Cairo');}
function add_action(...$args){}
function add_filter(...$args){}
function wp_doing_ajax(){return false;}
function wp_unslash($v){return $v;}
function get_option($key,$default=false){return $default;}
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
