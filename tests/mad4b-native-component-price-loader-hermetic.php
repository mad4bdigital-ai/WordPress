<?php
namespace Elementor\Core\DynamicTags { class Tag {} class Data_Tag extends Tag {} }
namespace Elementor\Modules\DynamicTags { class Module {} }
namespace {
define('ABSPATH',__DIR__.'/');
$case=$argv[1]??'presentation';
if(in_array($case,['legacy-first','property-legacy'],true)){
 $mu=sys_get_temp_dir().'/mad4b-price-tag-fixture-'.bin2hex(random_bytes(8));
 if(!mkdir($mu,0700))throw new RuntimeException('fixture directory');
 register_shutdown_function(static function()use($mu){foreach(glob($mu.'/*.php')?:[] as $file)unlink($file);rmdir($mu);});
 define('WPMU_PLUGIN_DIR',$mu);
}else define('WPMU_PLUGIN_DIR',__DIR__.'/missing-fixture-mu');
if(in_array($case,['property-native','property-legacy'],true)){
 class WP_Error{public function __construct(public string $code){}public function get_error_code(){return $this->code;}}
 function is_wp_error($v){return $v instanceof WP_Error;}
 function absint($v){return abs((int)$v);}
 function sanitize_key($v){return preg_replace('/[^a-z0-9_-]/','',strtolower($v));}
 function sanitize_text_field($v){return trim(strip_tags($v));}
 function get_post_type($id){return [1=>'property-rates',2=>'properties',3=>'units'][$id]??'post';}
 function get_post_status($id){return 'draft';}
 function get_post_meta($id,$key,$single){return $GLOBALS['meta_fixture'][$id][$key]??'';}
 function term_exists($id,$taxonomy){return $taxonomy==='amenities'&&in_array($id,[10,11,12,13,14],true);}
 function has_filter($h){return false;}
 function wp_get_object_terms($id,$tax,$args){return $id===2?[10,11,12,13]:[10];}
 function get_term($id,$tax){return term_exists($id,$tax)?(object)['name'=>'Amenity '.$id,'slug'=>'amenity-'.$id]:null;}
 function add_filter($h,$cb,$priority=10,$args=1){add_action($h,$cb,$priority,$args);}
 $base=dirname(__DIR__).'/wp-content/plugins/mad4b-commerce';
 require $base.'/modules/presentation/company-runtime-capability-contract-v1.php';
 require $base.'/legacy-mu-tree/shared-product-core/pricing/shared-extra-unit-v1.php';
 foreach(['367-mad4b-property-market-pricing.php','368-shared-property-amenity-offers.php'] as $file){
  $path=$base.'/modules/commerce/'.$file;
  if($case==='property-legacy'){$copy=WPMU_PLUGIN_DIR.'/'.$file;if(!copy($path,$copy))throw new RuntimeException('fixture copy');$path=$copy;}
  require $path;
 }
 $checks=0;
 $check=static function($ok,$name)use(&$checks){if(!$ok)throw new RuntimeException($name);++$checks;};
 $error=static fn($v,$code)=>is_wp_error($v)&&$v->get_error_code()===$code;
 $m=MAD4B_Property_Market_Pricing::class;$a=Shared_Property_Amenity_Offers::class;
 $row=['profile_id'=>'fixture','enabled'=>false,'mode'=>'percent','amount'=>'125','eligibility_basis'=>'approved_market'];
 $check($m::validate([$row],1)[0]['amount']===125.0,'disabled valid row');
 $check($error($m::validate([array_replace($row,['enabled'=>true])],1),'property_market_profile_not_approved'),'missing profile rejected');
 $check($error($m::validate([array_replace($row,['amount'=>'301'])],1),'property_market_percent_invalid'),'percent bounds');
 $check($error($m::validate([array_replace($row,['valid_from'=>'2026-02-30'])],1),'property_market_dates_invalid'),'invalid date');
 $check($error($m::validate([$row,$row],1),'property_market_duplicate_rule'),'duplicate market rule');
 $check($error($m::validate([$row],2),'property_market_rate_invalid'),'wrong rate type');
 $check($m::resolve(null,['rate_id'=>1])===null,'draft rate rejected');
 $check($m::resolve('existing',['rate_id'=>1])==='existing','existing provider preserved');
 $check($error($m::evaluate_source_verified([$row],['rate_id'=>1]),'property_market_reference_invalid'),'reference validation');
 $check($m::age([],[],['children'=>1],[])['age_preview']['checkout_ready']===false,'minor pricing nonbinding');
 $offers=[['term_id'=>10,'mode'=>'paid','amount'=>'20','currency'=>'USD','basis'=>'per_room_night'],['term_id'=>11,'mode'=>'included'],['term_id'=>12,'mode'=>'paid','amount'=>'5','currency'=>'USD','fulfillment'=>'pay_at_property'],['term_id'=>13,'mode'=>'on_request']];
 $normalized=$a::normalize($offers,2,[10,11,12,13]);$check(is_array($normalized)&&count($normalized)===4,'amenity normalization');
 $check($error($a::normalize([$offers[0]],2,[]),'amenity_offer_unassigned_term'),'unassigned offer rejected');
 $check($error($a::normalize([$offers[0],$offers[0]],2,[10]),'amenity_offer_duplicate_term'),'duplicate offer rejected');
 $check($error($a::normalize([array_replace($offers[0],['amount'=>'0'])],2,[10]),'amenity_offer_invalid_amount'),'zero paid amount rejected');
 $check($error($a::normalize([array_replace($offers[1],['fulfillment'=>'pay_at_property'])],2,[11]),'amenity_offer_included_cannot_be_pay_at_property'),'included conflict rejected');
 $GLOBALS['meta_fixture']=[2=>[$a::META=>$normalized],3=>[$a::META=>$a::normalize([array_replace($offers[0],['amount'=>'25'])],3,[10])]];
 $cat=$a::catalog(2,3);$check(count($cat)===4&&$cat[0]['price']===25.0&&$cat[0]['source_type']==='unit','unit override');
 $check($error($a::catalog(1,3),'amenity_catalog_entity_invalid'),'invalid catalog type');
 $ctx=['nights'=>3,'units'=>2,'adults'=>2,'children'=>0,'unit_kind'=>'per_room_night'];
 $quote=$a::quote_selection([['term_id'=>10,'quantity'=>1],['term_id'=>11,'quantity'=>1],['term_id'=>12,'quantity'=>1]],$cat,$ctx,'USD');
 $check($quote['addon_total']===150.0&&!$quote['checkout_ready']&&$quote['lines'][1]['amount']===0.0&&$quote['lines'][2]['amount_due_at_property_unverified'],'nonbinding quote and exclusions');
 $check($error($a::quote_selection([['term_id'=>13,'quantity'=>1]],$cat,$ctx,'USD'),'amenity_price_on_request'),'request-only rejected');
 $check($error($a::quote_selection([['term_id'=>14,'quantity'=>1]],$cat,$ctx,'USD'),'amenity_selection_unavailable'),'unavailable selection');
 $check($error($a::quote_selection([['term_id'=>10,'quantity'=>2]],$cat,$ctx,'USD'),'shared_extra_quantity_basis_not_supported'),'quantity basis');
 $owners=MAD4B_Company_Runtime_Capability_Contract_V1::compatibility_owner_observations();
 foreach(['property_market_pricing','property_amenity_offers'] as $key)$check($owners[$key]['state']===($case==='property-native'?'native':'legacy_mu')&&!$owners[$key]['retirement_authorized'],'owner evidence '.$key);
 $check(count($GLOBALS['hooks']['shared_product_market/accommodation_override'][20]??[])===1&&count($GLOBALS['hooks']['save_post_properties'][95]??[])===1&&count($GLOBALS['hooks']['save_post_property-rates'][50]??[])===1,'registration contract');
 echo 'PASS '.$case.' '.$checks.' assertions'.PHP_EOL;exit;
}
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
