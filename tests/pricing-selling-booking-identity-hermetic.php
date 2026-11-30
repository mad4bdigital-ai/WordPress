<?php
define('ABSPATH','/fixture/');
define('MAD4B_PRESENTATION_RUNTIME_ENABLED',true);
function add_action(...$args){}
function add_filter(...$args){}
function is_admin(){return false;}
function get_option($k,$d=false){$GLOBALS['reads'][]=$k;return array_key_exists($k,$GLOBALS['options'])?$GLOBALS['options'][$k]:$d;}
function ck($ok,$name){if(!$ok){fwrite(STDERR,"FAIL $name\n");exit(1);}echo "PASS $name\n";}
$root=dirname(__DIR__).'/wp-content/';
require $root.'mu-plugins/013-mad4b-component-selling-basis-v1.php';
require $root.'mu-plugins/489-mad4b-booking-fulfillment-policy-v1.php';
require $root.'plugins/mad4b-commerce/modules/presentation/company-runtime-capability-contract-v1.php';
$c=MAD4B_Pricing_Page_Context_V1::class;$b=MAD4B_Booking_Fulfillment_Policy_V1::class;$r=MAD4B_Company_Runtime_Capability_Contract_V1::class;
ck(MAD4B_Component_Selling_Basis_V1::PAGE===$c::LEGACY_STORAGE_SLUG,'same_component_physical_namespace');
ck($b::OPTION===$c::BOOKING_FULFILLMENT_OPTION&&$b::OPTION===$r::BOOKING_OPTION,'same_booking_physical_key');
$fields=MAD4B_Component_Selling_Basis_V1::admin_fields([], (object)['slug'=>$c::LEGACY_STORAGE_SLUG]);
ck(count($fields)===8&&count(array_unique(array_column($fields,'name')))===8,'original_component_fields_retained');
ck(MAD4B_Component_Selling_Basis_V1::admin_fields([], (object)['slug'=>'unrelated'])===[],'other_page_unchanged');
foreach(['inquiry_only','request_to_book','instant_booking','invalid',false,[]] as $v){
 $GLOBALS['options']=[$b::OPTION=>$v,'dynamic-pricing-controls_booking_fulfillment_mode'=>'instant_booking'];
 $GLOBALS['reads']=[];
 $s=$r::snapshot();
 $expected=in_array($v,['inquiry_only','request_to_book','instant_booking'],true)?$v:'inquiry_only';
 ck($s['booking_policy']===$expected&&$GLOBALS['reads']===[$b::OPTION],'one_original_policy_read_'.gettype($v).'_'.(is_string($v)?$v:'other'));
 ck(!$s['intents']['request_authorized']&&!$s['intents']['instant_authorized']&&!$s['execution_authority']['granted_by_this_contract'],'no_authority_grant_'.gettype($v));
}
$GLOBALS['options']=[];ck($r::snapshot()['booking_policy']==='inquiry_only','missing_policy_safe_default');
