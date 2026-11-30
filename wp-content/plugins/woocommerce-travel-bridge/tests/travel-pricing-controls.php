<?php
define('ABSPATH','/fixture/');
function maybe_unserialize($v){return $v;}
function get_option($k,$default=null){$GLOBALS['reads'][]=$k;return array_key_exists($k,$GLOBALS['options'])?$GLOBALS['options'][$k]:$default;}
class FixtureOptionsData {function get_items(){return $GLOBALS['pages'];}}
function jet_engine(){return (object)['options_pages'=>(object)['data'=>new FixtureOptionsData]];}
if(($argv[1]??'')==='shared'){
 function shared_product_pricing_options_page(){return count($GLOBALS['pages'])===1?$GLOBALS['pages'][0]:null;}
}
if(($argv[1]??'')==='native-shared'){
 require dirname(__DIR__,2).'/mad4b-commerce/legacy-mu-tree/shared-product-core/pricing/page-options-provider.php';
}
require dirname(__DIR__).'/includes/class-travel-pricing-controls.php';
require dirname(__DIR__).'/includes/class-travel-storage-keys.php';
function check($ok,$name){if(!$ok){fwrite(STDERR,"FAIL $name\n");exit(1);}echo "PASS $name\n";}
function page($slug,$storage='separate',$prefix=true){
 return ['slug'=>$slug,'args'=>['storage_type'=>$storage,'option_prefix'=>$prefix],'meta_fields'=>array_map(static fn($n)=>['name'=>$n],['pricing_engine_enabled','tax_percent','service_fee_percent','tour_formula','stop_sale_global'])];
}
$GLOBALS['reads']=[];
$GLOBALS['pages']=[page('etg-dynamic-pricing-controls')];
$GLOBALS['options']=['etg-dynamic-pricing-controls_pricing_engine_enabled'=>'1','etg-dynamic-pricing-controls_tax_percent'=>0,'etg-dynamic-pricing-controls_stop_sale_global'=>false,'etg-dynamic-pricing-controls_tour_formula'=>'base*travelers'];
$a=Travel_Pricing_Controls::controls();
check($a['pricing_engine_enabled']==='1'&&$a['tax_percent']===0&&$a['stop_sale_global']===false&&$a['tour_formula']==='base*travelers','legacy_definition_preserved');
check($a['booking_enabled']===null,'unregistered_field_not_read');
$GLOBALS['pages']=[page('dynamic-pricing-controls')];
$GLOBALS['options']=['dynamic-pricing-controls_pricing_engine_enabled'=>'1','dynamic-pricing-controls_tax_percent'=>0,'dynamic-pricing-controls_stop_sale_global'=>false,'dynamic-pricing-controls_tour_formula'=>'base*travelers','etg-dynamic-pricing-controls_tax_percent'=>99];
check(Travel_Pricing_Controls::controls()===$a,'neutral_definition_same_values_no_legacy_override');
$GLOBALS['pages']=[page('other-company-controls','separate',false)];
$GLOBALS['options']=['pricing_engine_enabled'=>'1','tax_percent'=>0,'stop_sale_global'=>false,'tour_formula'=>'base*travelers'];
check(Travel_Pricing_Controls::controls()===$a,'unprefixed_native_storage');
$GLOBALS['pages']=[page('pricing-controls','single')];$GLOBALS['options']=['pricing-controls'=>$GLOBALS['options']];
check(Travel_Pricing_Controls::controls()===$a,'grouped_native_storage');
$GLOBALS['reads']=[];$GLOBALS['pages']=[page('first'),page('second')];
check(!array_filter(Travel_Pricing_Controls::controls(),static fn($x)=>$x!==null)&&!$GLOBALS['reads'],'ambiguous_page_no_option_read');
$GLOBALS['pages']=[];check(Travel_Pricing_Controls::controls()['pricing_engine_enabled']===null,'missing_page_disabled');
$p=page('first');$p['meta_fields'][]=['name'=>'tax_percent'];$GLOBALS['pages']=[$p];
check(Travel_Pricing_Controls::controls()['pricing_engine_enabled']===null,'duplicate_fields_rejected');
check(Travel_Storage_Keys::PRODUCT_SOURCE_ID==='_etg_source_post_id'&&Travel_Storage_Keys::PERIOD_MODE==='_etg_period_mode'&&Travel_Storage_Keys::SEASON_YEAR==='_etg_season_year','physical_meta_keys_unchanged');
