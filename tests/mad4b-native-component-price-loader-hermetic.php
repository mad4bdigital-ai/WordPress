<?php
namespace Elementor\Core\DynamicTags { class Tag {} class Data_Tag extends Tag {} }
namespace Elementor\Modules\DynamicTags { class Module {} }
namespace {
define('ABSPATH',__DIR__.'/');
define('WPMU_PLUGIN_DIR',__DIR__.'/missing-fixture-mu');
$case=$argv[1]??'presentation';
if(in_array($case,['presentation','missing','partial','late','conflict'],true))define('MAD4B_PRESENTATION_RUNTIME_ENABLED',true);
if(in_array($case,['commerce','conflict'],true))define('MAD4B_COMMERCE_RUNTIME_ENABLED',true);
if($case!=='missing') {function pricing_tour_price_projection(){} function pricing_currency_convert(){} function pricing_display_currency(){} function shared_product_resolve_price_sources(){} function wc_price(){}}
if($case==='partial'){function tour_component_price_date_scope(){}}
function add_action($h,$cb,$priority=10,$args=1){$GLOBALS['hooks'][$h][$priority][]=$cb;}
function did_action($h){return (int)($GLOBALS['case']==='late');}
function __($s,$d=''){return $s;}
$root=dirname(__DIR__).'/wp-content/plugins/mad4b-commerce/modules/presentation';
require $root.'/company-runtime-capability-contract-v1.php';
require $root.'/native-component-price-loader.php';
MAD4B_Native_Component_Price_Loader_V1::boot();
$expected=match($case){'disabled','conflict'=>'runtime_not_selected','missing'=>'dependency_missing:pricing_tour_price_projection','partial'=>'partial_existing_owner','late'=>'registration_already_completed',default=>'loaded'};
if(MAD4B_Native_Component_Price_Loader_V1::status()!==$expected)throw new \RuntimeException(MAD4B_Native_Component_Price_Loader_V1::status());
if($expected==='loaded'){
 $m=new class {public array $tags=[];function register_group($id,$a){}function register($tag){$name=$tag->get_name();if(isset($this->tags[$name]))throw new \RuntimeException('duplicate');$this->tags[$name]=true;}};
 MAD4B_Native_Component_Price_Loader_V1::boot();
 if(MAD4B_Native_Component_Price_Loader_V1::status()!=='existing_owner')throw new \RuntimeException('not idempotent');
 $hooks=$GLOBALS['hooks']['elementor/dynamic_tags/register'];ksort($hooks);
 foreach($hooks as $items)foreach($items as $cb)$cb($m);
 foreach(['tour-component-price','tour-component-price-text','tour-component-price-amount','tour-component-price-currency'] as $tag)if(!isset($m->tags[$tag]))throw new \RuntimeException('missing '.$tag);
}
echo 'PASS '.$case.PHP_EOL;
}
