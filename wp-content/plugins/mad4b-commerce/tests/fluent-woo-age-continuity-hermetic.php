<?php
/** Real Fluent receipt -> native Woo quote -> cart edits; no DB or checkout writes. */
define('ABSPATH',__DIR__.'/');define('MAD4B_COMMERCE_RUNTIME_ENABLED',true);define('SHARED_PRODUCT_LAB_ONLY',true);
$mode=$argv[1]??'native';
$GLOBALS['hooks']=[];$GLOBALS['notices']=[];$GLOBALS['policy_revision']=1;
class WP_Error {public function __construct(private string $code){} public function get_error_code(){return $this->code;}}
function is_wp_error($v){return $v instanceof WP_Error;}
function absint($v){return abs((int)$v);}
function is_admin(){return false;}
function add_action($h,$cb,$p=10,$n=1){$GLOBALS['hooks'][$h][]=$cb;}
function add_filter($h,$cb,$p=10,$n=1){add_action($h,$cb,$p,$n);}
function get_option($k,$d=false){return $k==='mad4b_age_occupancy_fluent_forms_v1'?[6=>['children'=>'no_of_children','infants'=>'no_of_infants','strict'=>true]]:$d;}
function apply_filters($h,$v,...$args){
 if($h==='mad4b/age_occupancy/policy_level'&&($args[0]??'')==='global')return ['bands'=>[['id'=>'infant','min_age'=>0,'max_age'=>2],['id'=>'child','min_age'=>3,'max_age'=>17]],'count_in_capacity'=>$GLOBALS['policy_revision']===1];
 return $v;
}
function get_post_type($id){return $id===12?'tours-and-activities':($id===31?'tour-rates':'page');}
function get_post_status($id){return 'publish';}
function get_post($id){return (object)['post_type'=>get_post_type($id),'post_status'=>'publish','post_password'=>''];}
function get_post_meta($id,$key,$single=true){return $key==='related_tour_id'&&$id===31?12:'';}
function wp_json_encode($v){return json_encode($v);}
function shared_product_resolve_price_unit($id){return ['unit'=>'per_person','label'=>'Person'];}
function shared_product_quote_snapshot(...$a){return ['display_amount'=>100,'display_currency'=>'USD'];}
function shared_product_unit_extended_amount($amount,$unit,$qty){return ['amount'=>$amount*$qty['persons'],'quantity'=>$qty['persons']];}
function shared_product_composite_quote(...$a){return ['base_quote'=>shared_product_quote_snapshot(),'base_price_unit'=>shared_product_resolve_price_unit(31),'optional_total'=>0,'modifiers_total'=>0,'optional_rate_lines'=>[],'modifier_lines'=>[]];}
function wc_add_notice($s,$type){$GLOBALS['notices'][]=$s;}
class FixtureCart {public array $cart_contents=[];public int $saved=0;public function get_cart(){return $this->cart_contents;}public function calculate_totals(){}public function set_session(){++$this->saved;}}
$GLOBALS['woo']=(object)['cart'=>new FixtureCart()];
function WC(){return $GLOBALS['woo'];}
function check($ok,$name){if(!$ok)throw new RuntimeException($name);echo "PASS $name\n";}
function error_is($v,$s){return is_wp_error($v)&&$v->get_error_code()===$s;}
$adapter=$mode==='package'?dirname(__DIR__,4).'/packages/mad4b-shared-product-core/mu-plugins/shared-product-core/adapters/woocommerce-booking-configuration.php':dirname(__DIR__).'/legacy-mu-tree/shared-product-core/adapters/woocommerce-booking-configuration.php';
require $adapter;
if($mode==='missing-provider'){
 check(error_is(shared_product_booking_configuration_matches(['schema'=>1,'rate_id'=>31,'quantities'=>['persons'=>3],'options'=>[],'age_policy_receipt'=>['sha256'=>'fixture']]),'booking_age_registry_unavailable'),'missing_registry_returns_error');
 exit;
}
require dirname(__DIR__,2).'/mad4b-age-occupancy-registry/mad4b-age-occupancy-registry.php';
$form=['no_of_children'=>'1','no_of_infants'=>'1','mad4b_age_contract'=>'age-request.v1','mad4b_child_ages'=>['7'],'mad4b_infant_ages'=>['1'],'__fluent_form_embded_post_id'=>12];
$age=MAD4B_Age_Fluent_Forms::validated_receipt(6,$form,['domain'=>'tour','product_id'=>12,'rate_id'=>31],$form);
check(is_array($age)&&$age['child_ages']===[7,1]&&!$age['pricing_authorized'],'fluent_receipt_normalized');
$selection=['quantities'=>['persons'=>4],'options'=>[],'age_context'=>$age];
$quote=shared_product_booking_configuration_quote(31,'general','double',$selection);
check(is_array($quote)&&$quote['total']===400.0&&$quote['age_policy_receipt']['infant_ages']===[1]&&!$quote['age_policy_receipt']['pricing_authorized'],'woo_quote_bound_age_without_price_change');
check(is_array(shared_product_booking_configuration_matches($quote)),'saved_quote_revalidated');
$cart=WC()->cart;$cart->cart_contents['line']=['product_id'=>31,'quantity'=>1,'shared_booking_configuration'=>$quote];
$partial=['quantities'=>['persons'=>4],'options'=>[]];
$r=shared_product_booking_cart_update('line',$partial);
check(is_array($r)&&$cart->cart_contents['line']['shared_booking_configuration']['age_policy_receipt']===$quote['age_policy_receipt']&&$cart->saved===1,'partial_edit_preserves_receipt');
$changed=$partial;$changed['quantities']['persons']=5;
check(error_is(shared_product_booking_cart_update('line',$changed),'booking_age_context_required_for_person_change')&&$cart->saved===1,'person_change_requires_explicit_ages');
$invalid=$partial;$invalid['age_context']=null;
check(is_wp_error(shared_product_booking_cart_update('line',$invalid))&&$cart->saved===1,'invalid_explicit_age_cannot_erase_receipt');
foreach($GLOBALS['hooks']['woocommerce_check_cart_items'] as $cb)$cb();
check(count($GLOBALS['notices'])===1&&str_contains($GLOBALS['notices'][0],'not certified'),'existing_uncertified_checkout_policy_preserved');
$GLOBALS['policy_revision']=2;
check(error_is(shared_product_booking_cart_update('line',$partial),'booking_age_evidence_stale_or_invalid')&&$cart->saved===1,'stale_policy_no_implicit_requote');
$r=shared_product_booking_cart_update('line',$selection);
check(is_array($r)&&$cart->saved===2&&$cart->cart_contents['line']['shared_booking_configuration']['age_policy_receipt']['policy_sha256']!==$quote['age_policy_receipt']['policy_sha256'],'explicit_valid_ages_requote_current_policy');
