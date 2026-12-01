<?php
namespace Elementor\Core\DynamicTags { class Tag {} class Data_Tag extends Tag {} }
namespace Elementor\Modules\DynamicTags { class Module {} }
namespace {
define('ABSPATH',__DIR__.'/');
define('WPMU_PLUGIN_DIR',__DIR__.'/missing-fixture-mu');
$case=$argv[1]??'independent';
$GLOBALS['hooks']=[]; $GLOBALS['fired']=false;
function add_action($h,$cb,$priority=10,$args=1){$GLOBALS['hooks'][$h][$priority][]=$cb;}
function add_filter($h,$cb,$priority=10,$args=1){add_action($h,$cb,$priority,$args);}
function did_action($h){return (int)$GLOBALS['fired'];}
function jet_engine(){return (object)['options_pages'=>(object)[],'listings'=>(object)['data'=>(object)[]]];}
function __($s,$d=''){return $s;}
if($case==='navigation'){
 function service_channel_allowed($a,$b){return false;}
 class Presentation_Policy_Context_v1 {}
}
if($case==='partial'){function company_presentation_text_fields(){return [];}}
if($case==='late')$GLOBALS['fired']=true;
$root=dirname(__DIR__).'/wp-content/plugins/mad4b-platform';
require $root.'/includes/class-mad4b-native-presentation-loader.php';
MAD4B_Native_Presentation_Loader_V1::boot();
$s=MAD4B_Native_Presentation_Loader_V1::status();
$expected=['company_text'=>$case==='partial'?'partial_existing_owner':($case==='late'?'registration_already_completed':'loaded'),'brand_options'=>$case==='late'?'registration_already_completed':'loaded','service_policy'=>$case==='navigation'?'partial_existing_owner':($case==='late'?'registration_already_completed':'loaded'),'policy_context'=>$case==='navigation'?'dependency_missing':($case==='late'?'dependency_missing':'loaded'),'navigation'=>$case==='navigation'?'loaded':($case==='late'?'dependency_missing':'loaded')];
if($s!==$expected)throw new \RuntimeException(json_encode($s));
if($case==='independent'||$case==='navigation'){
 $m=new class {public array $tags=[];function register_group($id,$a){}function register($tag){$name=$tag->get_name();if(isset($this->tags[$name]))throw new \RuntimeException('duplicate');$this->tags[$name]=true;}};
 MAD4B_Native_Presentation_Loader_V1::boot();
 $hooks=$GLOBALS['hooks']['elementor/dynamic_tags/register'];ksort($hooks);
 foreach($hooks as $items)foreach($items as $cb)$cb($m);
 foreach(['company-presentation-option','mad4b-jetengine-option-text','mad4b-jetengine-option-image'] as $tag)if(!isset($m->tags[$tag]))throw new \RuntimeException('missing '.$tag);
 if(!isset($m->tags['product-navigation-url'],$m->tags['product-navigation-label']))throw new \RuntimeException('navigation tags missing');
 if(defined('MAD4B_COMMERCE_RUNTIME_ENABLED')||defined('MAD4B_PRESENTATION_RUNTIME_ENABLED'))throw new \RuntimeException('mode changed');
}
echo 'PASS '.$case.PHP_EOL;
}
