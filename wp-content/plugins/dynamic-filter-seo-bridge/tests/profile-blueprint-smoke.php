<?php
declare(strict_types=1);
$GLOBALS['etg_options']=array();
function sanitize_key($key){return preg_replace('/[^a-z0-9_\-]/','',strtolower((string)$key));}
function sanitize_title($title){$title=preg_replace('/[^a-z0-9_\-]+/','-',strtolower(trim((string)$title)));return trim($title,'-');}
function get_option($key,$default=false){return $GLOBALS['etg_options'][$key]??$default;}
function wp_json_encode($value,$flags=0){return json_encode($value,$flags);}
function add_filter($hook,$callback){$GLOBALS['test_filters'][$hook][]=$callback;}
function has_filter($hook){return !empty($GLOBALS['test_filters'][$hook]);}
function apply_filters($hook,$value,...$args){foreach($GLOBALS['test_filters'][$hook]??[] as $callback){$value=$callback($value,...$args);}return $value;}
function get_post_types($args=array(),$output='names'){return array('property'=>(object)array('label'=>'Properties'),'product'=>(object)array('label'=>'Products'));}
function get_taxonomies($args=array(),$output='names'){return array(
 'property_city'=>(object)array('label'=>'Cities','object_type'=>array('property')),
 'property_type'=>(object)array('label'=>'Property Types','object_type'=>array('property')),
 'brand'=>(object)array('label'=>'Brands','object_type'=>array('product')),
);}
function expect_same($expected,$actual,string $message):void{if($expected!==$actual){fwrite(STDERR,"FAILED: {$message}\nExpected: ".var_export($expected,true)."\nActual: ".var_export($actual,true)."\n");exit(1);}}
$base=dirname(__DIR__);require_once $base.'/includes/Runtime/LegacyOptionMirror.php';require_once $base.'/includes/Config/Configuration.php';require_once $base.'/includes/Config/ProfileRegistry.php';
use DynamicFilterSEOBridge\Config\Configuration;use DynamicFilterSEOBridge\Config\ProfileRegistry;
$registry=new ProfileRegistry(new Configuration());
$draft=$registry->blueprint('property',array('property_city','property_type','brand'));
expect_same(true,$draft['synthetic'],'blueprint is synthetic');
expect_same(false,$draft['authorizing'],'blueprint cannot authorize indexing');
expect_same(false,$draft['profile']['enabled'],'generated profile starts disabled');
expect_same('query_builder',$draft['profile']['post_type_authority'],'safe query-builder post-type authority is scaffolded');
expect_same(array('property_city','property_type'),array_keys($draft['profile']['taxonomy_rules']),'only taxonomies attached to chosen Post Type are scaffolded');
expect_same(true,in_array('taxonomy_not_attached:brand',$draft['warnings'],true),'foreign taxonomy is warned and omitted');
expect_same(array(),$draft['profile']['routes'],'route authority remains intentionally empty');
expect_same(array(),$draft['profile']['archive_paths'],'archive authority remains intentionally empty');
expect_same(array(),$draft['profile']['allowed_taxonomy_sets'],'taxonomy shape authority remains intentionally empty');
fwrite(STDOUT,"Disabled profile blueprint smoke tests passed.\n");

require_once $base.'/includes/WPML/LanguageResolver.php';
$resolver=new \DynamicFilterSEOBridge\WPML\LanguageResolver();
$match=new ReflectionMethod(ProfileRegistry::class,'archivePathEqualsAuthority');
$resolver->registerArchiveLanguageCodes();
expect_same(false,$match->invoke($registry,'/ar/tours-and-activities/','/tours-and-activities/'),'no active language evidence fails closed');
$GLOBALS['active_languages']=array();
add_filter('wpml_active_languages',fn($value)=>$GLOBALS['active_languages']);
$GLOBALS['active_languages']=array_fill_keys(array('en','ar','de','es','fr','it'),array());
foreach(array_keys($GLOBALS['active_languages']) as $code){
 expect_same(true,$match->invoke($registry,'/'.$code.'/tours-and-activities/','/tours-and-activities/'),'active WPML prefix '.$code);
}
expect_same(true,$match->invoke($registry,'/tours-and-activities/','/tours-and-activities/'),'unprefixed route remains valid');
expect_same(false,$match->invoke($registry,'/xx/tours-and-activities/','/tours-and-activities/'),'unknown prefix remains invalid');
expect_same(false,$match->invoke($registry,'/ar/de/tours-and-activities/','/de/tours-and-activities/'),'nested locale remains invalid');
expect_same(false,$match->invoke($registry,'/ar/unrelated/','/tours-and-activities/'),'unrelated archive remains invalid');
unset($GLOBALS['active_languages']['ar']);
expect_same(false,$match->invoke($registry,'/ar/tours-and-activities/','/tours-and-activities/'),'removed language is no longer accepted');
expect_same(array('external','en','de','es','fr','it'),apply_filters('etg_filter_seo_language_codes',array('external','en')),'existing extension codes preserved and deduplicated');
fwrite(STDOUT,"Native WPML archive language matching smoke tests passed.\n");

class WP_Term {
 public function __construct(public int $term_id,public int $term_taxonomy_id,public string $taxonomy){}
}
$GLOBALS['test_language']='en';
$GLOBALS['sitepress']=new class {public function switch_lang($language,$restore){$GLOBALS['test_language']=$language;}};
add_filter('wpml_current_language',fn($value)=>$GLOBALS['test_language']);
add_filter('wpml_object_id',fn($value,$taxonomy,$fallback,$language)=>['en'=>192,'de'=>202,'fr'=>199][$language]??0);
add_filter('wpml_element_language_code',function($value,$args){
 expect_same('tax_tour-types',$args['element_type'],'native taxonomy element type');
 return [1192=>'en',1202=>'de',1199=>'fr'][$args['element_id']]??null;
});
function get_term($id,$taxonomy){
 // Reproduce WPML ambient-language remapping, or an explicit wrong return.
 $effective=$GLOBALS['wrong_identity']??(['en'=>192,'de'=>202,'fr'=>199][$GLOBALS['test_language']]??0);
 return new WP_Term($effective,1000+$effective,$taxonomy);
}
$source=new WP_Term(192,1192,'tour-types');
foreach(['en'=>192,'de'=>202,'fr'=>199] as $code=>$id){
 $resolved=$resolver->resolve($source,'tour-types',$code);
 expect_same($id,$resolved['term']->term_id,'target-language term identity '.$code);
 expect_same(false,$resolved['translation_fallback'],'native translated term '.$code);
 expect_same('en',$resolver->currentLanguage(),'restore source language '.$code);
}
$GLOBALS['wrong_identity']=192;
expect_same(true,$resolver->resolve($source,'tour-types','de')['translation_fallback'],'reject wrong returned term identity');
unset($GLOBALS['wrong_identity']);
expect_same(true,$resolver->resolve($source,'tour-types','xx')['translation_fallback'],'missing translated term rejected');
expect_same('en',$resolver->currentLanguage(),'restore source language after missing term');
fwrite(STDOUT,"Native cross-language term identity smoke tests passed.\n");

function sanitize_text_field($v){return trim(strip_tags((string)$v));}
require_once $base.'/includes/JetSmartFilters/FilterUrlParser.php';
require_once $base.'/includes/SEO/CombinationRegistry.php';
require_once $base.'/includes/SEO/IndexingPolicy.php';
$parser=new \DynamicFilterSEOBridge\JetSmartFilters\FilterUrlParser(['tour-styles','tour-types']);
$prefix='/de/tours-and-activities/jsf/jet-engine:tours_query_archive/tax/';
foreach(['city-tours,historical-tours'=>'IN','city-tours,historical-tours,operator_IN'=>'IN','city-tours,historical-tours,operator_AND'=>'AND'] as $tail=>$operator){
 $state=$parser->parse($prefix.'tour-styles:'.$tail.'/');
 expect_same([], $state['malformed'],'valid direct multi-term state '.$operator);
 expect_same(['city-tours','historical-tours'],$state['filter_values']['tour-styles'],'all direct terms retained');
 expect_same($operator,$state['filter_operators']['tour-styles'],'operator retained');
 expect_same(['tour-styles'],$state['multi_value_filters'],'multi-state marker');
 $state+=['in_scope'=>true,'runtime_ready'=>true,'scope_valid'=>true,'scope'=>['configuration_revision'=>'test']];
 $decision=(new \DynamicFilterSEOBridge\SEO\IndexingPolicy(new Configuration()))->decide($state);
 expect_same(false,$decision['index'],'multi-value must not inherit single-term indexing authority');
 expect_same('multi_value_url_not_indexable',$decision['reason'],'specific indexing reason');
 $comb=(new \DynamicFilterSEOBridge\SEO\CombinationRegistry(new Configuration()))->evaluate($state);
 expect_same(false,$comb['approved'],'multi-value does not inherit single-term combination');
 expect_same('',$comb['signature'],'no misleading first-term publication signature');
}
$single=$parser->parse($prefix.'tour-styles:city-tours;tour-types:day-tours/');
expect_same(['city-tours'],$single['filter_values']['tour-styles'],'single term compatibility');
expect_same([], $single['multi_value_filters'],'compound single values unchanged');
foreach(['city-tours,,historical-tours','city-tours+historical-tours','city-tours|historical-tours','city-tours,operator_NOT_IN','city-tours,operator_AND,operator_IN','city-tours/other/path','operator_AND'] as $tail){
 expect_same(true,!empty($parser->parse($prefix.'tour-styles:'.$tail.'/')['malformed']),'reject unsupported native state '.$tail);
}
expect_same(true,!empty($parser->parse($prefix.'tour-styles:'.implode(',',array_fill(0,21,'city-tours')).'/')['malformed']),'reject excessive term list');
fwrite(STDOUT,"Direct native multi-term presentation and publication isolation smoke tests passed.\n");

require_once $base.'/includes/JetSmartFilters/AjaxFilterStateParser.php';
$ajaxParser=new \DynamicFilterSEOBridge\JetSmartFilters\AjaxFilterStateParser(['tour-styles']);
foreach(['AND','IN'] as $op){
 $ajaxState=$ajaxParser->parse(['provider'=>'jet-engine','query_id'=>'tours_query_archive','archive_path'=>'/tours-and-activities/','current_query'=>['_tax_query_tour-styles'=>['city-tours','historical-tours','operator_'.$op]]]);
 expect_same(true,$ajaxState['filtered_query_complete'],'native AJAX '.$op.' complete');
 expect_same(['city-tours','historical-tours'],$ajaxState['filter_values']['tour-styles'],'native AJAX term set');
 expect_same($op,$ajaxState['filtered_query']['tax_query'][0]['operator'],'native AJAX operator');
 expect_same($op!=='AND',$ajaxState['filtered_query']['tax_query'][0]['include_children'],'native child inclusion parity');
}
$ajaxState=$ajaxParser->parse(['provider'=>'jet-engine','query_id'=>'tours_query_archive','archive_path'=>'/tours-and-activities/','current_query'=>['_tax_query_tour-styles'=>['city-tours','historical-tours','operator_AND','operator_IN']]]);
expect_same(false,$ajaxState['filtered_query_complete'],'duplicate operator cannot be counted');
fwrite(STDOUT,"Native AJAX operator and child-term parity smoke tests passed.\n");

$routeBase='/de/tours-and-activities/jsf/jet-engine:tours_query_archive/';
$tax='tax/tour-styles:city-tours,historical-tours,operator_AND';
$date='meta/advanced_date__any__mad4b_tour_date_start__mad4b_tour_date_end!date:2026.12.20-2026.12.25';
foreach([$tax.'/'.$date,$date.'/'.$tax,$tax.'/'.$date.'/pagenum/3',$tax.'/sort/orderby:date;order:DESC'] as $suffix){
 $s=$parser->parse($routeBase.$suffix.'/');
 expect_same([], $s['malformed'],'mixed native route grammar');
 expect_same(['city-tours','historical-tours'],$s['filter_values']['tour-styles'],'mixed route keeps full taxonomy terms');
 expect_same('AND',$s['filter_operators']['tour-styles'],'mixed route retains native operator');
 expect_same(true,!empty($s['native_route_segments']),'non-tax state remains explicit');
 expect_same(true,!empty($s['unsupported_query_params']),'non-tax state cannot publish as tax-only');
}
$s=$parser->parse($routeBase.$date.'/');
expect_same([], $s['malformed'],'date-only native route');
expect_same([], $s['filters'],'date-only route does not invent taxonomy');
expect_same('meta',$s['native_route_segments'][0]['kind'],'date source stays native meta');
$s=$parser->parse($routeBase.$tax.'/pagenum/3/');
expect_same(3,$s['pagination_page'],'native page offset discovered');
foreach([$tax.'/pagenum/0',$tax.'/pagenum/abc',$tax.'/date',$tax.'/tax/tour-types:day-tours',$tax.'/unknown/value'] as $suffix){
 expect_same(true,!empty($parser->parse($routeBase.$suffix.'/')['malformed']),'reject malformed native route '.$suffix);
}
fwrite(STDOUT,"Native mixed-route date/sort/pagination isolation smoke tests passed.\n");

$basePayload=['provider'=>'jet-engine','query_id'=>'tours_query_archive','archive_path'=>'/tours-and-activities/','current_query'=>['_tax_query_tour-styles'=>['city-tours','historical-tours','operator_AND']]];
foreach(['/tours-and-activities/?mad4b_date_mode=fixed&mad4b_date_from=2026-12-20','/tours-and-activities/?travel_date=2026.12.20',$routeBase.$tax.'/'.$date.'/'] as $uri){
 $s=$ajaxParser->parse($basePayload+['request_path'=>$uri]);
 expect_same(true,$s['presentation_state_complete'],'date preserves selected taxonomy presentation');
 expect_same(false,$s['filtered_query_complete'],'date without commerce count evidence is incomplete');
 expect_same(true,in_array('commerce_date_intent_unqualified',$s['unsupported_filter_props'],true),'explicit date count boundary');
}
$s=$ajaxParser->parse($basePayload+['request_path'=>'/tours-and-activities/']);
expect_same(true,$s['filtered_query_complete'],'reset restores qualified taxonomy count state');
fwrite(STDOUT,"Commerce date state isolation regression passed.\n");

$s=$parser->parse($routeBase.'tax/tour-styles:city-tours/?mad4b_date_mode=fixed&mad4b_date_from=2026-12-20');
$s+=['in_scope'=>true,'runtime_ready'=>true,'scope_valid'=>true,'scope'=>['configuration_revision'=>'test'],'commerce_date_params'=>['mad4b_date_mode'=>'fixed','mad4b_date_from'=>'2026-12-20'],'result_count'=>6,'result_count_authoritative'=>true];
$s['unsupported_query_params']=[];
$decision=(new \DynamicFilterSEOBridge\SEO\IndexingPolicy(new Configuration()))->decide($s);
expect_same(false,$decision['index'],'qualified date count is display only even if query params are allowlisted');
expect_same('commerce_date_display_only',$decision['reason'],'explicit date publishing denial');
fwrite(STDOUT,"Qualified Commerce date count publication isolation passed.\n");

$legacyKey='_meta_query_advanced_date__any__mad4b_tour_date_start__mad4b_tour_date_end|date';
$legacyValue='2026.12.20-2026.12.25';
$legacyPayload=$basePayload;
$legacyPayload['current_query'][$legacyKey]=$legacyValue;
$legacyPayload['request_path']=$routeBase.$tax.'/'.$date.'/';
$s=$ajaxParser->parse($legacyPayload);
expect_same(['legacy_archive_date'=>$legacyValue],$s['commerce_date_params'],'exact legacy date payload eligible for owner projection');
expect_same(['commerce_date_intent_unqualified'],$s['unsupported_filter_props'],'legacy date only pending owner qualification');
$conflict=$legacyPayload;$conflict['current_query'][$legacyKey]='2027.01.10-2027.01.15';
expect_same([], $ajaxParser->parse($conflict)['commerce_date_params'],'reject mismatched legacy URL and payload');
$conflict=$legacyPayload;$conflict['current_query']['_meta_query_other']='100';
expect_same([], $ajaxParser->parse($conflict)['commerce_date_params'],'reject additional native meta query');
$conflict=$legacyPayload;$conflict['request_path'].='?mad4b_date_mode=fixed&mad4b_date_from=2026-12-20';
expect_same([], $ajaxParser->parse($conflict)['commerce_date_params'],'reject simultaneous canonical and legacy date');
fwrite(STDOUT,"Legacy date AJAX state regression passed.\n");

/* Root JSF navigation must not admit an unregistered archive scope. */
$rootRegistry = new ProfileRegistry(new Configuration());
$property = new ReflectionProperty(ProfileRegistry::class, 'profiles');
$property->setValue($rootRegistry, array('tours'=>array('id'=>'tours','enabled'=>true,'routes'=>array(array('provider'=>'jet-engine','provider_query_id'=>'tours_query_archive')),'archive_paths'=>array('/tours-and-activities/'),'taxonomy_rules'=>array('destinations'=>array()))));
$root = array('active'=>true,'archive_path'=>'//','provider'=>'jet-engine','query_id'=>'tours_query_archive','filters'=>array('destinations'=>'egypt'));
expect_same('/tours-and-activities/',$rootRegistry->canonicalRootArchivePath($root),'unique native root route');
expect_same(false,$rootRegistry->resolve($root)['scope_valid'],'root REST authority remains denied');
expect_same('',$rootRegistry->canonicalRootArchivePath(array_replace($root,array('query_id'=>'other'))),'foreign query not recovered');
expect_same('',$rootRegistry->canonicalRootArchivePath(array_replace($root,array('archive_path'=>'/other/'))),'unrelated path not recovered');
expect_same('',$rootRegistry->canonicalRootArchivePath(array_replace($root,array('unknown_filters'=>array('foreign')))),'unknown filter not recovered');
fwrite(STDOUT,"Native root archive recovery tests passed.\n");
