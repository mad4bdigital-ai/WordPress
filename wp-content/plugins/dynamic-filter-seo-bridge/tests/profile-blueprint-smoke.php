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
$base=dirname(__DIR__);require_once $base.'/includes/Config/Configuration.php';require_once $base.'/includes/Config/ProfileRegistry.php';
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
