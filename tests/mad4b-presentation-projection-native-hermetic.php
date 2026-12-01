<?php
define('ABSPATH',__DIR__.'/');
define('WPMU_PLUGIN_DIR',__DIR__.'/missing-fixture-mu');
$mode=$argv[1]??'presentation';
if(in_array($mode,['presentation','partial','existing','conflict'],true))define('MAD4B_PRESENTATION_RUNTIME_ENABLED',true);
if(in_array($mode,['commerce','conflict'],true))define('MAD4B_COMMERCE_RUNTIME_ENABLED',true);
$GLOBALS['hooks']=[];
function add_action($h,$cb,$p=10,$a=1){$GLOBALS['hooks'][]=$h;}
function add_filter($h,$cb,$p=10,$a=1){$GLOBALS['hooks'][]=$h;}
function add_shortcode($h,$cb){$GLOBALS['hooks'][]=$h;}
if($mode==='partial'){function pricing_currency_convert(){}}
$root=dirname(__DIR__).'/wp-content/plugins/mad4b-commerce';
require $root.'/modules/presentation/company-runtime-capability-contract-v1.php';
if($mode==='existing'){
 require $root.'/legacy-mu-tree/shared-product-core/pricing/currency-provider.php';
 require $root.'/legacy-mu-tree/shared-product-core/pricing/price-presenter.php';
}
$s=MAD4B_Company_Runtime_Capability_Contract_V1::load_presentation_projection_group();
$expected=match($mode){'presentation','existing'=>'symbols_available','partial'=>'partial_provider_conflict',default=>'not_applicable'};
if($s!==$expected)throw new RuntimeException($s);
if($s==='symbols_available'){
 foreach(MAD4B_Company_Runtime_Capability_Contract_V1::presentation_projection_load_plan() as $r)foreach($r['symbols'] as $symbol)if(!function_exists($symbol))throw new RuntimeException($symbol);
 $hooks=$GLOBALS['hooks'];
 if(MAD4B_Company_Runtime_Capability_Contract_V1::load_presentation_projection_group()!=='symbols_available'||$hooks!==$GLOBALS['hooks'])throw new RuntimeException('duplicate registration');
 if(pricing_price_amount('12.5')!==12.5||pricing_price_amount(-1)!==null)throw new RuntimeException('native amount contract');
}elseif(function_exists('pricing_tour_price_projection'))throw new RuntimeException('unexpected projection');
echo 'PASS '.$mode.PHP_EOL;
