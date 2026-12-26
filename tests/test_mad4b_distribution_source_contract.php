<?php
// Pure fixtures; no database, external requests, or live WordPress options.
define('ABSPATH','/fixture/');
function add_action(...$a){} function add_filter(...$a){}
function get_post_type($id){return $id===5?'tours-and-activities':null;}
function get_post_status($id){return $id===5?'publish':null;}
function get_post_meta($id,$key,$single=true){return ['start_price'=>'100','tour_base_currency'=>'EGP','tour_price_unit'=>'per_room','tour_mode'=>'package'][$key]??'';}
function get_woocommerce_currency(){return 'USD';}
function current_time($f){return '2026-11-26';}
function home_url($p='/'){return 'https://fixture.invalid'.$p;}
function wp_parse_url($u,$part){return parse_url($u,$part);}
function esc_url_raw($v){return $v;}
function absint($x){return abs((int)$x);}
function get_current_blog_id(){return 1;}
function current_user_can($c){return false;}
function is_wp_error($x){return $x instanceof WP_Error;}
class WP_Error{public function __construct(private string $code){}public function get_error_code(){return $this->code;}}
function apply_filters($h,$value,...$args){return $h==='mad4b_distribution_confirmed_retail_price_v1'?($GLOBALS['confirmation']??null):$value;}
function shared_product_price_source_policy($m){return ['direct_weight'=>50,'rate_weight'=>100,'tie_break'=>'rate','fallback'=>true];}
function shared_lab_tour_price_resolve($id,$day){return ['status'=>'unavailable','reason'=>'no_valid_rate'];}
function shared_product_resolve_price_sources($c,$m){return isset($c['direct'])?array_merge($c['direct'],['source'=>'direct']):new WP_Error('missing');}
function pricing_currency_convert($a,$from,$to){throw new RuntimeException('unexpected currency conversion');}
class MAD4B_Component_Selling_Basis_V1{public static function currency($id){return 'USD';}public static function unit($id){return 'per_person';}}
require __DIR__.'/../wp-content/mu-plugins/mad4b-tour-price-distribution-v1.php';
require __DIR__.'/../wp-content/plugins/mad4b-platform/modules/infra/mad4b-google-things-to-do-readiness.php';
function check($ok,$n){if(!$ok)throw new RuntimeException($n);echo 'PASS '.$n.PHP_EOL;}
$p='MAD4B_Tour_Price_Distribution_V1';$g='MAD4B_GTTD_Readiness_V1';
$s=$p::snapshot(5);$q=$s['quote'];
check($s['state']==='price_reference_available'&&$q['amount']===100.0&&$q['currency']==='USD'&&$q['price_basis']==='per_person','native selling basis beats legacy metadata');
check($s['distribution']['content_eligible']&&!$s['distribution']['google_things_to_do_price_ready']&&!$s['distribution']['google_things_to_do_submission_ready'],'reference does not authorize submission');
check(count($s['google_things_to_do']['items'])===5,'five requirements');
$confirm=['checkout_ready'=>true,'fees_included'=>true,'standard_adult'=>true,'one_adult_bookable'=>true,'price_is_total_transaction'=>true,'availability_confirmed'=>true,'booking_window_verified'=>true,'total'=>100,'currency'=>'USD','booking_url'=>home_url('/checkout/')];
$GLOBALS['confirmation']=$confirm;$v=$p::snapshot(5);
check($v['distribution']['google_things_to_do_price_ready']&&!$v['distribution']['google_things_to_do_submission_ready'],'verified price still not submission authorization');
foreach(['fees_included'=>'fees_and_taxes','one_adult_bookable'=>'occupancy','booking_window_verified'=>'availability'] as $key=>$requirement){$bad=$confirm;$bad[$key]=false;check(in_array($requirement,$p::google_checklist($q,$bad)['missing'],true),'reject '.$requirement);}
$bad=$confirm;$bad['total']=101;check(in_array('checkout_match',$p::google_checklist($q,$bad)['missing'],true),'reject checkout mismatch');
$bad=$confirm;$bad['booking_url']='https://foreign.invalid/checkout/';check(in_array('checkout_match',$p::google_checklist($q,$bad)['missing'],true),'reject foreign checkout');
check($p::snapshot(5,'2026-99-99')['reason']==='invalid_date','invalid date rejected');
check($p::snapshot(-1)['state']==='price_on_request','missing tour has no price');
$i=$g::issue(5,$s);$other=['source'=>'other','code'=>'other','status'=>'open'];$rows=$g::merge_issues(['other'=>$other],[$i],'2026-11-26T00:00:00Z');$id=$i['id'];
check($rows['other']===$other&&$rows[$id]['status']==='open','preserve unrelated issues');
$resolved=$g::merge_issues($rows,[],'2026-11-26T00:01:00Z');check($resolved[$id]['status']==='resolved','resolve after fresh complete scan');
$reopened=$g::merge_issues($resolved,[$i],'2026-11-26T00:02:00Z');check($reopened[$id]['status']==='open'&&$reopened[$id]['reopens']===1,'reopen once');
check(is_wp_error($g::merge_issues([],[$i,$i],'2026-11-26T00:00:00Z')),'duplicate issue rejected');
check($g::sync_issues()->get_error_code()==='gttd_admin_permission_required','unauthenticated sync denied');
