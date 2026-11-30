<?php
define('ABSPATH','/fixture/');define('MAD4B_PRESENTATION_RUNTIME_ENABLED',true);
class WP_Error{public function __construct(public $code){}}
function is_wp_error($x){return $x instanceof WP_Error;}
function add_action(...$a){} function add_filter(...$a){} function is_admin(){return false;}
function maybe_unserialize($x){return $x;}
function get_option($k,$d=false){$GLOBALS['reads'][]=$k;return array_key_exists($k,$GLOBALS['options'])?$GLOBALS['options'][$k]:$d;}
function get_woocommerce_currencies(){return ['USD'=>'Dollar','EUR'=>'Euro'];}
function sanitize_key($x){return $x;}
function jet_engine(){return $GLOBALS['jet'];}
class FixtureData{function get_items(){return $GLOBALS['pages'];}}
function ck($ok,$name){if(!$ok){fwrite(STDERR,"FAIL $name\n");exit(1);}echo "PASS $name\n";}
$r=dirname(__DIR__).'/wp-content/';
require $r.'mu-plugins/013-mad4b-component-selling-basis-v1.php';
require $r.'mu-plugins/489-mad4b-booking-fulfillment-policy-v1.php';
require $r.'plugins/mad4b-commerce/modules/presentation/company-runtime-capability-contract-v1.php';
require $r.'plugins/mad4b-commerce/legacy-mu-tree/shared-product-core/pricing/page-options-provider.php';
$old=MAD4B_Pricing_Page_Context_V1::LEGACY_STORAGE_SLUG;
$fields=array_map(static fn($n)=>['name'=>$n],['pricing_engine_enabled','tax_percent','service_fee_percent']);
$jet=(object)['options_pages'=>(object)['data'=>new FixtureData,'registered_pages'=>[]]];
foreach([[$old,'separate',true],['dynamic-pricing-controls','separate',true],['fixture-other','separate',false],['fixture-group','default',false]] as [$slug,$storage,$prefix]){
 $pages=[['slug'=>$slug,'args'=>['storage_type'=>$storage,'option_prefix'=>$prefix],'meta_fields'=>$fields]];
 $booking=$storage==='separate'?($prefix?$slug.'_':'').'booking_fulfillment_mode':$slug;
 $unit=$storage==='separate'?($prefix?$slug.'_':'').'component_sale_unit_tour':$slug;
 $options=[$old.'_booking_fulfillment_mode'=>'instant_booking',$old.'_component_sale_unit_tour'=>'per_trip','woocommerce_currency'=>'USD'];
 if($storage==='separate'){$options[$booking]='request_to_book';$options[$unit]='per_person';}
 else $options[$slug]=['booking_fulfillment_mode'=>'request_to_book','component_sale_unit_tour'=>'per_person'];
 $reads=[];$snap=MAD4B_Company_Runtime_Capability_Contract_V1::snapshot();
 ck($snap['booking_policy']==='request_to_book'&&$snap['booking_policy_source']===$booking&&$reads===[$booking],'booking_exact_source_'.$slug);
 $reads=[];$basis=MAD4B_Component_Selling_Basis_V1::resolve_external('tour',['amount'=>1,'currency'=>'USD']);
 ck(!is_wp_error($basis)&&$basis['unit']==='per_person'&&$reads===[$unit],'selling_exact_source_'.$slug);
}
$pages[]=['slug'=>'other','args'=>['storage_type'=>'separate'],'meta_fields'=>$fields];$reads=[];
$snap=MAD4B_Company_Runtime_Capability_Contract_V1::snapshot();
ck($snap['booking_policy']==='inquiry_only'&&$snap['booking_policy_source']===null&&!$reads,'ambiguous_booking_no_legacy_read');
$reads=[];$basis=MAD4B_Component_Selling_Basis_V1::resolve_external('tour',['currency'=>'USD']);
ck(is_wp_error($basis)&&$basis->code==='component_basis_pricing_storage_unverified'&&!$reads,'ambiguous_selling_no_invented_unit');
$reads=[];ck(shared_product_pricing_policy_observation_v1('private_token')['state']==='unverified'&&!$reads,'ambiguous_no_unrelated_read');
array_pop($pages);$reads=[];ck(shared_product_pricing_policy_observation_v1('private_token')['state']==='unregistered'&&!$reads,'unrelated_option_not_read');
