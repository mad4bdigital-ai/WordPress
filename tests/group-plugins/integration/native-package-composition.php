<?php
/** Pure current native Rate Planner consumer checks. No supplier or approval issuer. */
define('ABSPATH',__DIR__);
class WP_Error {function __construct(public string $code,...$args){}function get_error_code(){return $this->code;}}
function is_wp_error($v){return $v instanceof WP_Error;}
function add_action(...$a){}
function add_filter(...$a){}
function wp_json_encode($v,$f=0){return json_encode($v,$f);}
require dirname(__DIR__,3).'/wp-content/plugins/mad4b-commerce/legacy-mu-tree/shared-product-core/pricing/rate-planner.php';
$n=0;
function ck($v,$m){global $n;if(!$v)throw new RuntimeException($m);echo 'PASS '.$m.PHP_EOL;$n++;}
function err($v,$c){return is_wp_error($v)&&$v->get_error_code()===$c;}
$c=MAD4B_Rate_Planner::class;
$prices=['single'=>15000,'double'=>10000,'triple'=>8000];
$r=$c::packageNetRepresentation($prices);
ck(is_array($r)&&$r['amount']==='100.00','native double occupancy amount');
ck($r['factors']===['single'=>'1.5000','double'=>'1.0000','triple'=>'0.8000'],'native occupancy factor precision');
ck($r['net_person_minor']===$prices&&$r['price_basis']==='net_exclusive_tax','net minor amounts preserved without tax');
foreach([true,0,-1,'10000',10000.0,5000000001] as $v)
 ck(err($c::packageNetRepresentation(array_replace($prices,['double'=>$v])),'package_composition_occupancy_price_invalid'),'invalid minor amount refused: '.get_debug_type($v));
ck(err($c::packageNetRepresentation(['single'=>10000,'double'=>10000]),'package_composition_occupancy_prices_missing'),'missing occupancy refused');
ck(err($c::packageNetRepresentation($prices+['child'=>100]),'package_composition_occupancy_prices_missing'),'unknown occupancy refused');
ck(err($c::packageNetRepresentation(['single'=>100001,'double'=>100000,'triple'=>80000]),'package_composition_native_factor_precision_conflict'),'unrepresentable cent difference refused');
ck(err($c::packageNetRepresentation(['single'=>10001,'double'=>100,'triple'=>100]),'package_composition_native_factor_precision_conflict'),'factor outside allowed bound refused');
$stage=['applies'=>true,'ready'=>true,'source_digest'=>str_repeat('a',64),'blockers'=>[]];
$window=['from'=>'2027-08-15','to'=>'2027-08-18','season_id'=>0];
$policy=['status'=>'unresolved'];
ck(err($c::approvedPackagePrice(null,11,101,$window,$stage,$policy),'package_approved_composition_provider_missing'),'absent commercial composition refused');
ck(err($c::approvedPackagePrice([],11,101,$window,array_replace($stage,['ready'=>false]),$policy),'package_stage_source_incomplete'),'incomplete stage refused');
ck(err($c::approvedPackagePrice([],11,101,$window,array_replace($stage,['blockers'=>['missing_cost']]),$policy),'package_stage_source_incomplete'),'stage blockers cannot be ignored');
ck(err($c::approvedPackagePrice([],11,101,$window,array_replace($stage,['source_digest'=>'invalid']),$policy),'package_stage_source_incomplete'),'malformed stage fingerprint refused');
$historical=['contract'=>'mad4b.package-approved-price-composition.v1','source_digest'=>$stage['source_digest'],'amount'=>'1250','currency'=>'USD','factors'=>['single'=>'1.2','double'=>1,'triple'=>'0.9']];
ck(err($c::approvedPackagePrice($historical,11,101,$window,$stage,$policy),'package_composition_evidence_incomplete'),'historical amount-only contract is not commercial proof');
echo 'NATIVE_PACKAGE_COMPOSITION_CONTRACT: PASS '.$n.PHP_EOL;
