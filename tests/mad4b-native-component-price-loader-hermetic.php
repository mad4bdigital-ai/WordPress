<?php
namespace Elementor\Core\DynamicTags { class Tag {} class Data_Tag extends Tag {} }
namespace Elementor\Modules\DynamicTags { class Module {} }
namespace {
define('ABSPATH',__DIR__.'/');
$case=$argv[1]??'presentation';
if($case==='legacy-first'){
 $mu=sys_get_temp_dir().'/mad4b-price-tag-fixture-'.bin2hex(random_bytes(8));
 if(!mkdir($mu,0700))throw new RuntimeException('fixture directory');
 register_shutdown_function(static function()use($mu){foreach(glob($mu.'/*.php')?:[] as $file)unlink($file);rmdir($mu);});
 define('WPMU_PLUGIN_DIR',$mu);
}else define('WPMU_PLUGIN_DIR',__DIR__.'/missing-fixture-mu');
if(in_array($case,['presentation','missing','partial','late','conflict','legacy-first'],true))define('MAD4B_PRESENTATION_RUNTIME_ENABLED',true);
if(in_array($case,['commerce','conflict'],true))define('MAD4B_COMMERCE_RUNTIME_ENABLED',true);
if($case!=='missing') {function pricing_tour_price_projection(){} function pricing_currency_convert(){} function pricing_display_currency(){} function shared_product_resolve_price_sources(){} function wc_price(){}}
if($case==='partial'){function tour_component_price_date_scope(){}}
function add_action($h,$cb,$priority=10,$args=1){$GLOBALS['hooks'][$h][$priority][]=$cb;}
function did_action($h){return (int)($GLOBALS['case']==='late');}
function __($s,$d=''){return $s;}
$root=dirname(__DIR__).'/wp-content/plugins/mad4b-commerce/modules/presentation';
require $root.'/company-runtime-capability-contract-v1.php';
require $root.'/native-component-price-loader.php';
if($case==='legacy-first')foreach(['extra-tour-price-tags.php','tour-component-structured-price-tags.php'] as $file){$copy=WPMU_PLUGIN_DIR.'/'.$file;if(!copy(dirname($root).'/commerce/'.$file,$copy))throw new RuntimeException('fixture copy');require $copy;}
$before=MAD4B_Company_Runtime_Capability_Contract_V1::compatibility_owner_observations();
if(count($before)!==4)throw new RuntimeException('owner inventory count');
MAD4B_Native_Component_Price_Loader_V1::boot();
$expected=match($case){'disabled','conflict'=>'runtime_not_selected','missing'=>'dependency_missing:pricing_tour_price_projection','partial'=>'partial_existing_owner','late'=>'registration_already_completed','legacy-first'=>'existing_owner',default=>'loaded'};
if(MAD4B_Native_Component_Price_Loader_V1::status()!==$expected)throw new \RuntimeException(MAD4B_Native_Component_Price_Loader_V1::status());
$after=MAD4B_Company_Runtime_Capability_Contract_V1::compatibility_owner_observations();
$owner=match($case){'legacy-first'=>'legacy_mu','partial'=>'partial','presentation','commerce'=>'native',default=>'absent'};
if($after['extra_tour_price_tags']['state']!==$owner)throw new RuntimeException('price tag owner mismatch');
foreach($after as $key=>$row){
 if(!$row['native_file_present']||$row['retirement_authorized']||$row['hook_parity_verified']||$row['functional_parity_verified'])throw new RuntimeException('owner evidence contract');
 if($key!=='extra_tour_price_tags'&&($row['state']!=='absent'||$row['native_file_included']))throw new RuntimeException('unexpected provider load');
}
if($owner==='native'&&!$after['extra_tour_price_tags']['native_file_included'])throw new RuntimeException('native inclusion evidence');
if($owner==='legacy_mu'&&(!$after['extra_tour_price_tags']['legacy_file_included']||$after['extra_tour_price_tags']['native_file_included']))throw new RuntimeException('legacy inclusion evidence');
if(in_array($expected,['loaded','existing_owner'],true)){
 $m=new class {public array $tags=[];function register_group($id,$a){}function register($tag){$name=$tag->get_name();if(isset($this->tags[$name]))throw new \RuntimeException('duplicate');$this->tags[$name]=true;}};
 MAD4B_Native_Component_Price_Loader_V1::boot();
 if(MAD4B_Native_Component_Price_Loader_V1::status()!=='existing_owner')throw new \RuntimeException('not idempotent');
 $hooks=$GLOBALS['hooks']['elementor/dynamic_tags/register'];ksort($hooks);
 foreach($hooks as $items)foreach($items as $cb)$cb($m);
 foreach(['tour-component-price','tour-component-price-text','tour-component-price-amount','tour-component-price-currency'] as $tag)if(!isset($m->tags[$tag]))throw new \RuntimeException('missing '.$tag);
}
echo 'PASS '.$case.PHP_EOL;
}
