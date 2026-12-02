<?php
/** Native persistent cache isolation. Only synthetic fixture data, no live sites. */
if(PHP_SAPI!=='cli'||getenv('MAD4B_ISOLATED_NATIVE_FIXTURE')!=='1')exit(2);
require getcwd().'/wp-load.php';
if(!defined('WP_HOME')||WP_HOME!=='https://fixture.example.test'||wp_get_environment_type()!=='local')exit(2);
if(!wp_using_ext_object_cache()||!class_exists('LiteSpeed\\Object_Cache',false)||defined('LITESPEED_OC_FAILURE')||!function_exists('mad4b_render_query_policy'))throw new RuntimeException('native persistent cache and governor required');
$seed=json_decode(file_get_contents($argv[1]),true,512,JSON_THROW_ON_ERROR);
$lang=$argv[2];$currency=$argv[3];
if(!isset($seed['products'][$lang],$seed['prices'][$currency]))throw new RuntimeException('invalid fixture context');
global $sitepress,$woocommerce_wpml;
$sitepress->switch_lang($lang);
$woocommerce_wpml->multi_currency->set_client_currency($currency);
$hits=0;
add_action('jet-engine/query-builder/query/before-get-items',static function($q,$cached)use(&$hits){if($cached)$hits++;},10,2);
$make=static fn()=>new \Jet_Engine\Query_Builder\Queries\Posts_Query(['id'=>987654,'type'=>'posts','query'=>['post_type'=>['product'],'post_status'=>['publish'],'post__in'=>array_values($seed['products']),'posts_per_page'=>5,'suppress_filters'=>false],'cache_query'=>true,'cache_expires'=>120]);
$q=$make();$q->setup_query();
$policy=mad4b_render_query_policy($q);
if($policy['cache']||$q->cache_query)throw new RuntimeException('sensitive query admitted to shared cache');
$key=$q->get_query_hash();$group='jet-engine';
if(!str_starts_with($q->cache_group,'mad4b-rg-bypass-')||$q->cache_group===$group)throw new RuntimeException('denied group not quarantined');
$marker='p1-fixture-commerce-cross-process';
$phase=$argv[4]??'verify';
if($phase==='seed'){
 if(!wp_cache_set($marker,'persistent-fixture','mad4b-fixture',300))throw new RuntimeException('persistent seed failed');
 // Deliberately poison only this synthetic query key, never a production key.
 $wrong=get_post($seed['products'][$lang==='en'?'es':'en']);
 if(!wp_cache_set($key,[$wrong],$group,300))throw new RuntimeException('synthetic cache seed failed');
}elseif(wp_cache_get($marker,'mad4b-fixture')!=='persistent-fixture'){
 throw new RuntimeException('cross-process marker unavailable');
}
$cached=wp_cache_get($key,$group);
if(!is_array($cached)||count($cached)!==1)throw new RuntimeException('cross-process synthetic entry unavailable');
foreach([$q,$make()] as $query){
 $ids=array_map(static fn($p)=>(int)$p->ID,$query->get_items());
 if($ids!==[$seed['products'][$lang]]||$query->get_items_total_count()!==1||$query->cache_query)throw new RuntimeException('context query mismatch');
}
if($hits!==0)throw new RuntimeException('sensitive cache hit');
if(wp_cache_get($key,$group)[0]->ID!==$cached[0]->ID)throw new RuntimeException('unexpected shared cache overwrite');
echo wp_json_encode(['language'=>$lang,'currency'=>$currency,'ids'=>$ids,'cache_hits'=>$hits,'policy'=>$policy['reason'],'persistent_readback'=>true,'quarantine'=>true]).PHP_EOL;
