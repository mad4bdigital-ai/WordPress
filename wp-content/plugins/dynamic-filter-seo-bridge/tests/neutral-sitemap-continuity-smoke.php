<?php
namespace RankMath\Sitemap\Providers { interface Provider {} }
namespace RankMath\Sitemap { class Cache { public static $types=[];public static function invalidate_storage($type){self::$types[]=$type;} } }
namespace DynamicFilterSEOBridge\Config { class Configuration { const OPTION_NAME='etg_dfsb_settings'; } }
namespace DynamicFilterSEOBridge\SEO {
 class PublicationRegistry {public $invalidations=0;public $auto=false;public function hasAutomaticSitemap(){return $this->auto;}public function invalidateCache(){$this->invalidations++;}public function publishedCount(){return 3;}public function sitemapLinks($max,$page){return [$max,$page];}}
}
namespace {
 function add_action($name,$callback,$priority=10,$args=1){$GLOBALS['actions'][$name]=$callback;}
 function add_filter($name,$callback,$priority=10,$args=1){$GLOBALS['filters'][$name]=$callback;}
 function has_action($name,$callback){return !empty($GLOBALS['native_hook'])?0:false;}
 function installNativeVendor(){function jet_smart_filters(){return $GLOBALS['vendor']??null;}}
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
 $GLOBALS['actions'][$hook]();verify($registry->invalidations===1&&\RankMath\Sitemap\Cache::$types===['etg-filter-seo'],'same native cache key');
 $providers=$registrar->providers(['existing'=>'keep']);verify(count($providers)===2&&$providers['existing']==='keep','one existing DFSB provider');
 $provider=$providers['etg-filter-seo'];verify($provider->handles_type('etg-filter-seo')&&!$provider->handles_type('dfsb'),'no new published route');
 verify(array_column($provider->get_index_links(2),'loc')===['https://example.test/etg-filter-seo-sitemap1.xml','https://example.test/etg-filter-seo-sitemap2.xml'],'existing sitemap pagination');
 verify($provider->get_sitemap_links('etg-filter-seo',2,1)===[2,1],'native publication result');
 $cacheFilter=$GLOBALS['filters']['rank_math/sitemap/enable_caching'];
 $GLOBALS['query_type']='etg-filter-seo';
 verify($cacheFilter(true)===true,'manual sitemap caching changed');
 $registry->auto=true;
 verify($cacheFilter(true)===false,'automatic XML cache can outlive evidence');
 $GLOBALS['query_type']='index';verify($cacheFilter(true)===false,'index cache can outlive automatic pages');
 $GLOBALS['query_type']='post';verify($cacheFilter(true)===true,'unrelated sitemap cache disabled');
 $GLOBALS['query_type']='';verify($cacheFilter(true)===true&&$cacheFilter(false)===false,'non sitemap cache changed');
 $settings->is_seo_enabled=true;$settings->raw='true';
 verify($provider->get_index_links(2)===[]&&$provider->get_sitemap_links('etg-filter-seo',2,1)===[],'late native ownership blocks existing provider output');
 verify($registrar->providers(['existing'=>'keep'])===['existing'=>'keep'],'native provider remains unique');
 $bootstrap=file_get_contents(dirname(__DIR__).'/includes/Bootstrap.php');
 verify(strpos($bootstrap,"},-900);")!==false&&strpos($bootstrap,'if(!NativeFeaturePriority::bridgeSeoFallbackAllowed()){return;}')!==false,'ownership must be discovered after vendor initialization');
 echo 'DFSB_SITEMAP_CONTINUITY: PASS'.PHP_EOL;
}
