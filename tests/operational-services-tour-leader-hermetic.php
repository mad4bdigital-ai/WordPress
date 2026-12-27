<?php
// Isolated original service catalog and itinerary evidence. No WP database.
define('ABSPATH',__DIR__);
class WP_Error {function __construct(public string $code){}}
function is_wp_error($v){return $v instanceof WP_Error;}
function add_action(...$args){}
function add_filter(...$args){}
function post_type_exists($t){return $GLOBALS['native_cpt'];}
function taxonomy_exists($t){return $GLOBALS['native_cpt'];}
function register_post_type($t,$a){$GLOBALS['registered_cpt'][$t]=$a;}
function register_taxonomy($t,$o,$a){$GLOBALS['registered_tax'][$t]=$a;}
function register_post_meta($t,$m,$a){$GLOBALS['registered_meta'][$m]=$a;}
function current_user_can(...$a){return false;}
function wp_get_post_terms($id,$tax,$a){return $tax==='service-family'?['tour-leader']:['airport-meet-assist'];}
function get_post_type($id){return in_array($id,[101,102],true)?'operational-services':($id===1?'tours-and-activities':false);}
function get_post_meta($id,$key,$single){return $GLOBALS['meta'][$id][$key]??'';}
function get_term_meta($id,$key,$single){return $GLOBALS['term_meta'][$id][$key]??'';}
function get_the_title($id){return 'Fixture '.$id;}
function get_posts($args){return $GLOBALS['variants'][$args['tax_query'][0]['terms'][0]]??[];}
function wp_strip_all_tags($v){return strip_tags($v);}
function strip_shortcodes($v){return $v;}
function get_option($k,$default=false){return $GLOBALS['options'][$k]??$default;}
function add_meta_box(...$args){$GLOBALS['boxes']++;}
class MAD4B_Guide_Service_Composition_V1 {
 static function source($tour,$program){return $GLOBALS['guide_source'];}
}
$native_cpt=true;$registered_cpt=[];$registered_tax=[];$registered_meta=[];$boxes=0;
$options=['mad4b_operational_services_jet_owner_v1'=>true];
$variants=['airport-meet-assist'=>[101],'airport-departure-assistance'=>[101,102]];
$meta=[101=>['_mad4b_os_supplier_mode'=>'external','_mad4b_os_supplier_id'=>'','_mad4b_os_cost_state'=>'approved','_mad4b_os_base_cost_minor'=>15000],1=>['itinerary_item'=>[
 'arrival'=>['title'=>'Airport arrival','description'=>'Our representative will meet and assist you at the airport.'],
 'guide'=>['title'=>'Sightseeing','description'=>'Your Egyptologist guide will lead the guided tour.'],
 'departure'=>['title'=>'Airport departure','description'=>'Our representative will assist with departure.']
]]];
$guide_source=['source_id'=>1,'source_kind'=>'post','source_hash'=>str_repeat('a',64),'day_unit_basis'=>'explicit_one_day_aggregated_stages'];
require dirname(__DIR__).'/wp-content/plugins/mad4b-platform/modules/infra/mad4b-operational-services-v1.php';
require dirname(__DIR__).'/wp-content/plugins/mad4b-site-control-plane/includes/mad4b-tour-leader-itinerary-audit-v1.php';
$c='MAD4B_Operational_Services_V1';$t='MAD4B_Tour_Leader_Itinerary_Audit_V1';
function ck($v,$m){if(!$v)throw new RuntimeException($m);echo "PASS $m\n";}
$c::register();
ck(!$registered_cpt&&!$registered_tax,'native JetEngine registration preserved');
ck(count($registered_meta)===count($c::META),'native metadata registered');
ck($registered_meta['_mad4b_os_base_cost_minor']['show_in_rest']===false,'internal cost not public REST');
ck(!$registered_meta['_mad4b_os_base_cost_minor']['auth_callback'](false,'x',101),'meta edit permission preserved');
$c::boxes();ck($boxes===0,'no duplicate JetEngine editor');
$native_cpt=false;$c::register();
ck($registered_cpt[$c::CPT]['public']===false&&$registered_cpt[$c::CPT]['show_in_rest']===false,'fallback catalog internal');
ck(count($registered_tax)===2,'fallback taxonomy pair');
$d=$c::source(101);
ck($d['supplier_assignment_valid']===false,'missing external supplier not valid');
ck($d['cost_state']==='unpriced'&&$d['cost_approved']===false,'unsupported cost approval denied');
ck(!$d['retail_price_authorized']&&!$d['supplier_booking_confirmed']&&!$d['checkout_ready'],'source not commercial authority');
ck($c::source(1) instanceof WP_Error,'foreign post type rejected');
ck($c::byVariant('airport-departure-assistance')===0,'ambiguous catalog identity rejected');
$d=$t::classify('Airport arrival','Our representative will meet and assist at the airport.');
ck($d['variant']==='airport_meet_assist'&&$d['explicit_staff_in_source'],'explicit representative');
$d=$t::classify('Airport arrival','Private driver transfer from airport.');
ck($d['status']==='logistics_only_needs_owner_review','transport not staff commitment');
$d=$t::classify('Sightseeing','Your Egyptologist guide will lead the guided tour.');
ck($d['guide_only_not_tour_leader']&&$d['status']==='not_indicated','guide role separate');
$d=$t::classify('Airport waiting','Waiting at the airport.');
ck($d['extra_standby_billable']===false,'waiting not automatically billable');
$rows=$t::sourceRows(1);
ck(count($rows)===3&&array_column($rows,'day_index')===[1,1,1],'single day source aggregation');
$rows=$t::serviceRows(1);
ck(count($rows)===1&&$rows[0]['id']===101,'unique native service only');
$proof=$rows[0]['proof'];
ck($proof['source_hash']===str_repeat('a',64)&&$proof['assignment_state']==='review_candidate_only','original evidence retained');
ck(!$proof['included_in_tour_rate']&&!$proof['supplier_cost_verified']&&!$proof['supplier_booked']&&$proof['no_double_billing'],'no inferred financial inclusion');
$hint=$c::pricePreflight(['price'=>500],['kind'=>'tour','parent_id'=>1],[]);
ck($hint['price']===500&&$hint['tour_leader_cost_preflight']['candidate_count']===1,'rate preflight preserves amount');
ck(!$hint['tour_leader_cost_preflight']['cost_approved']&&!$hint['tour_leader_cost_preflight']['price_approved'],'preflight not cost or price approval');
ck($c::pricePreflight(['price'=>500],['kind'=>'property'],[])===['price'=>500],'non-tour plan unchanged');
$guide_source=new WP_Error('missing');
ck($t::serviceRows(1)===[],'missing original itinerary fails closed');
