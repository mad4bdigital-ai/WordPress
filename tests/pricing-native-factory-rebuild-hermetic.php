<?php
/** Actual installed factory and parent, synthetic registry/options, fresh PHP process per mode. */
define('ABSPATH','/fixture/');define('WPINC','wp-includes');
function add_action($tag,$cb,$priority=10,$argc=1){$GLOBALS['hooks'][]=[$tag,$priority];}
function add_filter(...$args){}
function do_action($tag,...$args){$GLOBALS['events'][]=$tag;}
function apply_filters($tag,$value,...$rest){
 if($tag==='jet-engine/options-pages/raw-fields'){
  $GLOBALS['filter_calls']++;
  return MAD4B_Component_Selling_Basis_V1::admin_fields($value,$rest[0]);
 }
 return $value;
}
function get_option($key,$default=false){return array_key_exists($key,$GLOBALS['options'])?$GLOBALS['options'][$key]:$default;}
function update_option($key,$value,$autoload=null){$GLOBALS['writes'][]=$key;$GLOBALS['options'][$key]=$value;return true;}
function wp_unslash($v){return $v;}
function maybe_unserialize($v){return $v;}
function __($s,$domain=''){return $s;}
function esc_html__($s,$domain=''){return $s;}
function wp_kses_post($v){return $v;}
function ck($ok,$name){if(!$ok){fwrite(STDERR,"FAIL $name\n");exit(1);}echo "PASS $name\n";}
class Jet_Engine_Tools {static function is_empty($v,$key=null){return $key===null?empty($v):!isset($v[$key])||$v[$key]==='';}}
class FixtureData {function get_items(){return $GLOBALS['definitions'];}}
function jet_engine(){return $GLOBALS['jet'];}
$root=$argv[1]??'';$mode=$argv[2]??'';
if(!in_array($mode,['old','new','ambiguous'],true))exit(2);
foreach(['includes/components/options-pages/sanitize.php','includes/components/meta-boxes/post.php','includes/components/options-pages/options-page.php'] as $file){
 if(!is_file($root.'/'.$file))exit(2);
 echo basename($file).' SHA256='.hash_file('sha256',$root.'/'.$file).PHP_EOL;
 require $root.'/'.$file;
}
require dirname(__DIR__).'/wp-content/mu-plugins/013-mad4b-component-selling-basis-v1.php';
require dirname(__DIR__).'/wp-content/plugins/mad4b-commerce/legacy-mu-tree/shared-product-core/pricing/page-options-provider.php';
$slug=$mode==='old'?MAD4B_Pricing_Page_Context_V1::LEGACY_STORAGE_SLUG:'dynamic-pricing-controls';
$fields=array_map(static fn($n)=>['name'=>$n,'type'=>'text','object_type'=>'field','sanitize'=>'raw'],['pricing_engine_enabled','tax_percent','service_fee_percent']);
$fields[]=['name'=>'fixture_repeater','type'=>'repeater','object_type'=>'field','repeater-fields'=>[['name'=>'amount','type'=>'text','sanitize'=>'raw']]];
$definition=['slug'=>$slug,'meta_fields'=>$fields,'args'=>['storage_type'=>'separate','option_prefix'=>true]];
$GLOBALS['definitions']=[$definition];
if($mode==='ambiguous')$GLOBALS['definitions'][]=array_replace($definition,['slug'=>'other']);
$GLOBALS['jet']=(object)['options_pages'=>(object)['data'=>new FixtureData,'registered_pages'=>[]]];
$GLOBALS['options']=[$slug.'_tax_percent'=>'0',$slug.'_fixture_repeater'=>[['amount'=>'0']],$slug.'_component_sale_unit_tour'=>'per_person','unrelated'=>'keep'];
$GLOBALS['writes']=$GLOBALS['events']=$GLOBALS['hooks']=[];$GLOBALS['filter_calls']=0;
$_GET=['page'=>$slug];
$factory=new Jet_Engine_Options_Page_Factory(['slug'=>$slug,'fields'=>$fields,'position'=>0,'storage_type'=>'separate','option_prefix'=>true,'autoload_option'=>false]);
$GLOBALS['jet']->options_pages->registered_pages[$slug]=$factory;
ck($factory->slug===$slug&&$factory->is_page_now(),'fresh_factory_identity');
ck($GLOBALS['filter_calls']===1,'single_raw_field_registration');
ck($factory->get_separate_option_name('tax_percent')===$slug.'_tax_percent','native_physical_key');
ck($factory->get('tax_percent')==='0'&&$factory->get('fixture_repeater')===[['amount'=>'0']],'native_zero_and_repeater_read');
$names=array_column($factory->meta_box,'name');$units=array_values(array_filter($names,static fn($n)=>str_starts_with($n,'component_sale_unit_')));
ck(count($units)===($mode==='ambiguous'?0:8),'component_fields_expected');
if($mode==='ambiguous'){ck(shared_product_pricing_field_inventory_v1()===null,'ambiguous_inventory_rejected');exit;}
$r=shared_product_pricing_field_inventory_v1();
ck($r['state']==='native_runtime_observed'&&count($r['runtime_added_names'])===8,'runtime_inventory_matches_factory');
$factory->update_options(['tax_percent'=>'0','fixture_repeater'=>[['amount'=>'7']]],false,true);
ck($GLOBALS['writes']===[$slug.'_tax_percent',$slug.'_fixture_repeater'],'native_partial_update_exact_keys');
ck($factory->get('fixture_repeater')===[['amount'=>'7']],'native_updated_repeater_readback');
ck($GLOBALS['options'][$slug.'_component_sale_unit_tour']==='per_person'&&$GLOBALS['options']['unrelated']==='keep','other_values_preserved');
ck($GLOBALS['events']===['jet-engine/options-pages/updated/'.$slug,'jet-engine/options-pages/updated'],'native_updated_hooks');
