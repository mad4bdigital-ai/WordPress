<?php
define('ABSPATH','/fixture/');define('ARRAY_A','ARRAY_A');
function add_action(...$args){}
function get_option($k,$default=[]){return $default;}
function get_posts($args){return [];}
function get_post_meta($id,$k,$single=true){return $GLOBALS['fixture_meta'][$id][$k]??'';}
function get_post_type($id){return $id===10?'transportations':'post';}
class FixtureDb {public string $prefix='wp_';function prepare($sql,...$args){return $sql;}function get_results($sql,$fmt){return [];}}
$wpdb=new FixtureDb;
require dirname(__DIR__).'/includes/transport-cpt-readiness.php';
require dirname(__DIR__).'/includes/transport-source-operations-readiness.php';
function ck($v,$label){if(!$v)throw new RuntimeException('FAIL '.$label);echo 'PASS '.$label.PHP_EOL;}
$c=MAD4B_Transport_CPT_Readiness_V1::snapshot();
ck($c['contract']==='mad4b.transport-cpt-market-readiness.v1'&&$c['rates_count']===0&&!$c['ready_for_translation'],'empty tenant diagnostic remains unready');
ck(!$c['mutation_performed']&&!$c['published_price_changed']&&!$c['checkout_authorized'],'CPT observation is non-authorizing');
$r=MAD4B_Transport_Source_Operations_Readiness_V1::inspect(10);
ck(!$r['source_trusted']&&!$r['booking_ready'],'unknown source rejected');
$fixture_meta=[10=>['_mad4b_transfer_pdf_2026_sha256'=>MAD4B_Transport_Source_Operations_Readiness_V1::SHA,'_mad4b_transfer_pdf_2026_provider_id'=>'self','trans_available_status'=>'1','trans_use_in_tour_rate_generation'=>'1']];
$r=MAD4B_Transport_Source_Operations_Readiness_V1::inspect(10);
ck($r['source_trusted']&&$r['tour_component_opt_in']&&!$r['source_price_certified']&&!$r['capacity_supplier_confirmed']&&!$r['booking_ready']&&!$r['checkout_authorized'],'trusted source remains noncommercial without native supplier evidence');
ck($r['supplier_availability']==='on_request_unconfirmed','source availability not inferred from status flag');
