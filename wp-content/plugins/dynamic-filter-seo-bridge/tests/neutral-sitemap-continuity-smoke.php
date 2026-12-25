<?php
namespace RankMath\Sitemap\Providers { interface Provider {} }
namespace RankMath\Sitemap { class Cache { public static $types=[];public static function invalidate_storage($type){self::$types[]=$type;} } }
namespace DynamicFilterSEOBridge\Config { class Configuration { const OPTION_NAME='etg_dfsb_settings'; } }
namespace DynamicFilterSEOBridge\SEO {
 class PublicationRegistry {public $invalidations=0;public $termInvalidations=[];public $postInvalidations=[];public function invalidatePostContent(array $types){$this->postInvalidations[]=$types;return true;}public $auto=false;public function invalidateTermContent($taxonomy,$slug){$this->termInvalidations[]=[$taxonomy,$slug];return true;}public function hasAutomaticSitemap(){return $this->auto;}public function invalidateCache(){$this->invalidations++;}public function publishedCount(){return 3;}public function sitemapLinks($max,$page){return [$max,$page];}}
}
namespace {
 function add_action($name,$callback,$priority=10,$args=1){$GLOBALS['actions'][$name]=$callback;}
 function add_filter($name,$callback,$priority=10,$args=1){$GLOBALS['filters'][$name]=$callback;}
 function has_action($name,$callback){return !empty($GLOBALS['native_hook'])?0:false;}
 function installNativeVendor(){function jet_smart_filters(){return $GLOBALS['vendor']??null;}}
 class WP_Term {public $term_id=1,$term_taxonomy_id=1,$taxonomy='category',$name='Cairo',$slug='cairo',$parent=0,$term_group=0,$count=3,$description='before';}
 function get_term($id,$taxonomy){return $GLOBALS['fixture_term'];}
 function get_post($id){return $GLOBALS['fixture_posts'][$id]??null;}
 function get_query_var($name){return $GLOBALS['query_type']??'';}
 function home_url($path){return 'https://example.test'.$path;}
 function verify($ok,$message){if(!$ok)throw new \RuntimeException($message);}
 require dirname(__DIR__).'/includes/SEO/NativeFeaturePriority.php';
 require dirname(__DIR__).'/includes/RankMath/PublicationSitemapRegistrar.php';
 require dirname(__DIR__).'/includes/RankMath/PublicationSitemapProvider.php';
 $registry=new \DynamicFilterSEOBridge\SEO\PublicationRegistry();
 $registrar=new \DynamicFilterSEOBridge\RankMath\PublicationSitemapRegistrar($registry);
 $priority=\DynamicFilterSEOBridge\SEO\NativeFeaturePriority::class;
 verify($priority::bridgeSeoFallbackAllowed(),'absent vendor permits fallback');
 installNativeVendor();
 verify(!$priority::bridgeSeoFallbackAllowed()&&$priority::nativeSeoState()==='unknown','uninitialized vendor must not be interpreted as disabled');
 $settings=new class {public $is_seo_enabled=true;public $raw='true';public function get($key,$default){return $this->raw;}};
 $GLOBALS['vendor']=(object)['settings'=>$settings,'seo'=>(object)['frontend'=>new \stdClass(),'sitemap'=>new \stdClass()]];
 $registrar->register();verify(empty($GLOBALS['actions'])&&empty($GLOBALS['filters']),'active native SEO ownership unchanged');
 $settings->is_seo_enabled=false;verify(!$priority::bridgeSeoFallbackAllowed(),'contradictory native setting');
 $settings->raw='false';$GLOBALS['native_hook']=true;verify(!$priority::bridgeSeoFallbackAllowed(),'registered native frontend SEO still owns output');
 $GLOBALS['native_hook']=false;verify($priority::nativeSeoState()==='disabled'&&$priority::bridgeSeoFallbackAllowed(),'disabled native SEO must allow DFSB');
 $settings->raw='unknown';verify(!$priority::bridgeSeoFallbackAllowed(),'unknown setting must fail closed');
 $settings->raw='false';$registrar->register();
 $hook='update_option_'.\DynamicFilterSEOBridge\Config\Configuration::OPTION_NAME;verify(isset($GLOBALS['actions'][$hook]),'authoritative settings hook');
 $GLOBALS['actions'][$hook]();verify($registry->invalidations===1&&\RankMath\Sitemap\Cache::$types===['etg-filter-seo','index','1'],'same native cache key');
 $providers=$registrar->providers(['existing'=>'keep']);verify(count($providers)===2&&$providers['existing']==='keep','one existing DFSB provider');
 $provider=$providers['etg-filter-seo'];verify($provider->handles_type('etg-filter-seo')&&!$provider->handles_type('dfsb'),'no new published route');
 verify(array_column($provider->get_index_links(2),'loc')===['https://example.test/etg-filter-seo-sitemap1.xml','https://example.test/etg-filter-seo-sitemap2.xml'],'existing sitemap pagination');
 verify($provider->get_sitemap_links('etg-filter-seo',2,1)===[2,1],'native publication result');
 verify(!isset($GLOBALS['filters']['rank_math/sitemap/enable_caching']),'native Rank Math caching overridden');
 $GLOBALS['actions']['dfsb/publication_index_changed']();
 verify($registry->invalidations===1&&\RankMath\Sitemap\Cache::$types===['etg-filter-seo','index','1','etg-filter-seo','index','1'],'index updates invalidate only native XML caches');
 $GLOBALS['actions']['dfsb/runtime_topology_changed']();
 verify($registry->invalidations===2,'topology changes do not invalidate native eligibility');
 $GLOBALS['fixture_term']=new WP_Term();
 $GLOBALS['actions']['edit_terms'](1,'category');
 $GLOBALS['fixture_term']->description='after';
 $GLOBALS['actions']['edited_term'](1,1,'category');
 verify($registry->termInvalidations===[['category','cairo']]&&$registry->invalidations===2,'copy-only edit reset unrelated eligibility');
 $GLOBALS['actions']['edit_terms'](1,'category');
 $GLOBALS['fixture_term']->slug='new-cairo';
 $GLOBALS['actions']['edited_term'](1,1,'category');
 verify($registry->invalidations===3&&count($registry->termInvalidations)===1,'structural edit did not invalidate globally');
 $post=(object)['ID'=>7,'post_type'=>'tour'];
 $GLOBALS['actions']['save_post'](7,$post);
 verify($registry->postInvalidations===[['tour']]&&$registry->invalidations===3,'post edit reset all profiles');
 $GLOBALS['actions']['deleted_post'](7,$post);
 verify(count($registry->postInvalidations)===2,'post delete lost type');
 verify(isset($GLOBALS['actions']['jet-engine/relation/update/after'],$GLOBALS['actions']['jet-engine/relation/delete/after'],$GLOBALS['actions']['jet-engine/relation/update-all-meta/after']),'native relationship events missing');
 $GLOBALS['actions']['jet-engine/relation/update/after']();
 verify($registry->invalidations===4,'relationship change did not invalidate unknown dependencies');
 // Post metadata changes are observed immediately but cache mutation is
 // delayed until the native request shutdown, after normal caller saves.
 $GLOBALS['fixture_posts']=[7=>(object)['post_type'=>'tour'],8=>(object)['post_type'=>'elementor_library'],9=>(object)['post_type'=>'revision'],10=>(object)['post_type'=>'nav_menu_item']];
 $beforeCount=count($registry->postInvalidations);$beforeGlobal=$registry->invalidations;$beforeXml=count(\RankMath\Sitemap\Cache::$types);
 $GLOBALS['actions']['updated_post_meta'](1,9,'_elementor_data');
 $GLOBALS['actions']['updated_post_meta'](1,7,'_edit_lock');
 $GLOBALS['actions']['updated_post_meta'](1,7,'_oembed_abc123');
 $GLOBALS['actions']['updated_post_meta'](1,7,'_transient_dfsb_test');
 $GLOBALS['actions']['updated_post_meta'](1,7,'_elementor_element_cache');
 $GLOBALS['actions']['updated_post_meta'](1,7,'rank_math_internal_links_processed');
 $GLOBALS['actions']['updated_post_meta'](1,99,'_encloseme');
 $GLOBALS['actions']['updated_post_meta'](1,10,'_pingme');
 verify(!isset($GLOBALS['actions']['shutdown']),'revision or ignorable meta must not schedule invalidation');
 $GLOBALS['actions']['updated_term_meta'](1,1,'_transient_term_cache');
 $GLOBALS['actions']['updated_term_meta'](1,1,'rank_math_seo_score');
 verify($registry->invalidations===$beforeGlobal,'ignorable term meta must not bump global epoch');
 $GLOBALS['actions']['updated_term_meta'](1,1,'custom_term_field');
 verify($registry->invalidations===$beforeGlobal+1,'non-ignorable term meta must still invalidate');
 $beforeGlobal=$registry->invalidations;$beforeXml=count(\RankMath\Sitemap\Cache::$types);
 $GLOBALS['actions']['updated_post_meta'](2,8,'_elementor_page_settings');
 $GLOBALS['actions']['updated_post_meta'](3,8,'_elementor_data');
 $GLOBALS['actions']['added_post_meta'](4,7,'price');
 $GLOBALS['actions']['deleted_post_meta']([5],7,'price');
 verify(count($registry->postInvalidations)===$beforeCount&&$registry->invalidations===$beforeGlobal&&count(\RankMath\Sitemap\Cache::$types)===$beforeXml,'postmeta save stack mutated publication cache');
 verify(isset($GLOBALS['actions']['shutdown']),'native shutdown callback missing');
 $GLOBALS['actions']['shutdown']();
 verify(array_slice($registry->postInvalidations,$beforeCount)===[['elementor_library','tour']]&&count(\RankMath\Sitemap\Cache::$types)===$beforeXml+3,'coalesced invalidation lost types or repeated XML purge');
 $GLOBALS['actions']['shutdown']();
 verify(count($registry->postInvalidations)===$beforeCount+1,'empty flush repeated invalidation');
 $GLOBALS['actions']['updated_post_meta'](6,7,'new_dynamic_meta');
 $GLOBALS['actions']['updated_post_meta'](7,99,'unknown');
 $GLOBALS['actions']['updated_post_meta'](8,10,'_menu_item_url');
 verify($registry->invalidations===$beforeGlobal,'unknown or menu mutation invalidated within save');
 $GLOBALS['actions']['shutdown']();
 verify($registry->invalidations===$beforeGlobal+1&&count($registry->postInvalidations)===$beforeCount+1,'global fallback must dominate typed pending mutations');
 $settings->is_seo_enabled=true;$settings->raw='true';
 verify($provider->get_index_links(2)===[]&&$provider->get_sitemap_links('etg-filter-seo',2,1)===[],'late native ownership blocks existing provider output');
 verify($registrar->providers(['existing'=>'keep'])===['existing'=>'keep'],'native provider remains unique');
 $bootstrap=file_get_contents(dirname(__DIR__).'/includes/Bootstrap.php');
 verify(strpos($bootstrap,"},-900);")!==false&&strpos($bootstrap,'if(!NativeFeaturePriority::bridgeSeoFallbackAllowed()){return;}')!==false,'ownership must be discovered after vendor initialization');
 echo 'DFSB_SITEMAP_CONTINUITY: PASS'.PHP_EOL;
}
