<?php
namespace DynamicFilterSEOBridge;

use DynamicFilterSEOBridge\Acceptance\BrowserAcceptanceProvider;
use DynamicFilterSEOBridge\Acceptance\CaseSelector;
use DynamicFilterSEOBridge\Acceptance\CanonicalStateNormalizer;
use DynamicFilterSEOBridge\Acceptance\LiveAcceptanceProvider;
use DynamicFilterSEOBridge\Acceptance\SemanticQueryEvaluator;
use DynamicFilterSEOBridge\Admin\AdminAssets;
use DynamicFilterSEOBridge\Admin\AdminDiscoveryController;
use DynamicFilterSEOBridge\Admin\OperationalPage;
use DynamicFilterSEOBridge\Admin\PublicationPage;
use DynamicFilterSEOBridge\Admin\DynamicContentPage;
use DynamicFilterSEOBridge\Admin\AnalyticsDashboardPage;
use DynamicFilterSEOBridge\Admin\InventoryControlPage;
use DynamicFilterSEOBridge\Admin\UsageGuidePage;
use DynamicFilterSEOBridge\Admin\JetEngineInspectorPage;
use DynamicFilterSEOBridge\Admin\MediaLabPage;
use DynamicFilterSEOBridge\Config\Configuration;
use DynamicFilterSEOBridge\Config\ProfileRegistry;
use DynamicFilterSEOBridge\Content\ContentComposer;
use DynamicFilterSEOBridge\Content\GalleryComposer;
use DynamicFilterSEOBridge\Context\FilterContextBuilder;
use DynamicFilterSEOBridge\Diagnostics\DecisionLogger;
use DynamicFilterSEOBridge\Diagnostics\RuntimeInventory;
use DynamicFilterSEOBridge\Diagnostics\InventoryReconciler;
use DynamicFilterSEOBridge\Diagnostics\DynamicTaxonomyDiscovery;
use DynamicFilterSEOBridge\Diagnostics\InventoryProfilePlanner;
use DynamicFilterSEOBridge\Diagnostics\PublicationEvidenceBundle;
use DynamicFilterSEOBridge\Elementor\Shortcodes;
use DynamicFilterSEOBridge\Elementor\DynamicTagRegistrar;
use DynamicFilterSEOBridge\Elementor\ArchiveHeroPreset;
use DynamicFilterSEOBridge\Elementor\ContainerDynamicBackground;
use DynamicFilterSEOBridge\JetEngine\QueryIdentityResolver;
use DynamicFilterSEOBridge\JetEngine\ValueNormalizer;
use DynamicFilterSEOBridge\JetEngine\ListingContextResolver;
use DynamicFilterSEOBridge\JetEngine\QueryRunner;
use DynamicFilterSEOBridge\JetEngine\RelationResolver;
use DynamicFilterSEOBridge\JetEngine\FieldDiscovery;
use DynamicFilterSEOBridge\JetEngine\ListingIntegration;
use DynamicFilterSEOBridge\JetSmartFilters\FilterUrlParser;
use DynamicFilterSEOBridge\JetSmartFilters\AjaxFilterStateParser;
use DynamicFilterSEOBridge\Language\LocaleLanguageResolver;
use DynamicFilterSEOBridge\Presentation\ContentSlotRegistry;
use DynamicFilterSEOBridge\Presentation\InventoryContentCatalog;
use DynamicFilterSEOBridge\Presentation\ContentSourceResolver;
use DynamicFilterSEOBridge\Presentation\PresentationResolver;
use DynamicFilterSEOBridge\Presentation\AjaxPresentationEndpoint;
use DynamicFilterSEOBridge\Presentation\MediaDiscoveryRegistry;
use DynamicFilterSEOBridge\Presentation\MediaInspector;
use DynamicFilterSEOBridge\RankMath\MetadataAdapter;
use DynamicFilterSEOBridge\RankMath\PublicationSitemapRegistrar;
use DynamicFilterSEOBridge\Runtime\BootGuard;
use DynamicFilterSEOBridge\Runtime\CapabilityRequirements;
use DynamicFilterSEOBridge\Runtime\Readiness;
use DynamicFilterSEOBridge\Runtime\RequestScope;
use DynamicFilterSEOBridge\Runtime\PostTypeObserver;
use DynamicFilterSEOBridge\Runtime\RuntimeTopologyDiscoverer;
use DynamicFilterSEOBridge\Runtime\RuntimeQueryBindingResolver;
use DynamicFilterSEOBridge\SEO\CanonicalBuilder;
use DynamicFilterSEOBridge\SEO\CombinationRegistry;
use DynamicFilterSEOBridge\SEO\ContentReadiness;
use DynamicFilterSEOBridge\SEO\IndexingPolicy;
use DynamicFilterSEOBridge\SEO\NativeFeaturePriority;
use DynamicFilterSEOBridge\SEO\JetEngineResultCountAdapter;
use DynamicFilterSEOBridge\SEO\PublicationCache;
use DynamicFilterSEOBridge\SEO\PublicationRegistry;
use DynamicFilterSEOBridge\SEO\PublicationResultCountProbe;
use DynamicFilterSEOBridge\SEO\ResultCountResolver;
use DynamicFilterSEOBridge\Simulation\ScenarioSimulator;
use DynamicFilterSEOBridge\Terms\TermMetaReader;
use DynamicFilterSEOBridge\WPML\HreflangAdapter;
use DynamicFilterSEOBridge\WPML\LanguageResolver;

final class Bootstrap {
    private static $instance;private $builder;private $context;private $booted=false;private $readiness;private $policy;private $config;private $presentation;
    public static function instance():self{if(null===self::$instance){self::$instance=new self();}return self::$instance;}

    public function boot():void{
        if($this->booted){return;}
        $this->booted=true;
        $this->config=new Configuration();
        $profiles=new ProfileRegistry($this->config);
        $compatibility=new Compatibility();
        $this->readiness=new Readiness($compatibility,$this->config,$profiles);

        $migration=$this->config->migrationStatus();
        $runtimeBlocked=in_array((string)($migration['state']??''),array('legacy_configuration_review_required','future_schema_unsupported'),true);
        // Distinct from publishing authority: prepared, disabled profiles
        // can still register read-only Elementor presentation on a certified
        // full boot. Safe Boot itself is enforced before Bootstrap is called.
        $previewRequirements=CapabilityRequirements::forProfiles($profiles->all(),false);
        $previewAdapters=(array)($previewRequirements['adapters']??array());
        $previewElementor=!$runtimeBlocked&&$compatibility->elementor()
            &&(in_array('elementor',$previewAdapters,true)||in_array('elementor_pro',$previewAdapters,true));
        $previewJetEngine=!$runtimeBlocked&&$compatibility->jetEngine()&&in_array('jet_engine',$previewAdapters,true);
        $previewJetSmartFilters=!$runtimeBlocked&&$compatibility->jetSmartFilters()&&in_array('jet_smart_filters',$previewAdapters,true);
        $requirements=CapabilityRequirements::forProfiles($profiles->all(),true);
        $requiredAdapters=(array)($requirements['adapters']??array());
        $semanticCapabilities=(array)($requirements['semantic_capabilities']??array());
        $needsJetEngine=!$runtimeBlocked&&in_array('jet_engine',$requiredAdapters,true);
        $needsJetSmartFilters=!$runtimeBlocked&&in_array('jet_smart_filters',$requiredAdapters,true);
        $needsElementor=!$runtimeBlocked&&(in_array('elementor',$requiredAdapters,true)||in_array('elementor_pro',$requiredAdapters,true));
        $needsRankMath=!$runtimeBlocked&&in_array('rank_math',$requiredAdapters,true);
        $needsWpml=!$runtimeBlocked&&in_array('wpml',$requiredAdapters,true);
        $globalRuntimeEnabled=!$runtimeBlocked&&$this->config->enabled();

        // Opt-in generic Elementor Shortcode Widget slots. These do not
        // install/modify any template or publish SEO while Safe Boot is held.
        // Standalone read-only layer already registered native shortcodes.

        $mediaRegistry=new MediaDiscoveryRegistry();
        $gallery=new GalleryComposer();
        $content=new ContentComposer($gallery);
        $scope=new RequestScope($this->config,$profiles);
        $queryIdentityResolver=new QueryIdentityResolver();
        $topology=new RuntimeTopologyDiscoverer();
        if($needsJetEngine||$needsElementor){$topology->registerInvalidationHooks();}
        $queryBindingResolver=new RuntimeQueryBindingResolver($topology,$queryIdentityResolver);
        $adapter=($needsJetEngine||$previewJetEngine)?new JetEngineResultCountAdapter($queryBindingResolver):null;
        $resultCounts=new ResultCountResolver($this->config,$adapter);
        $languages=$needsWpml&&$compatibility->wpml()?new LanguageResolver():new LocaleLanguageResolver();
        if($languages instanceof LanguageResolver){$languages->registerArchiveLanguageCodes();}

        $parserTaxonomies=array_values(array_unique(array_merge($profiles->allowedTaxonomies(),(array)$this->config->get('allowed_taxonomies',array()))));
        $managedRoutes=null;
        // Vendor settings initialize on init; do not inspect them prematurely
        // during plugins_loaded. The parser closure sees this same later value.
        add_action('init',function()use(&$managedRoutes,$profiles):void{
            $managedRoutes=\DynamicFilterSEOBridge\IndexFlow\ManagedRoutesRuntime::fromEnvironment($this->config,$profiles);
            if($managedRoutes){$managedRoutes->register();}
        },10);
        $managedResolver=static function(string$uri)use(&$managedRoutes):?string{return$managedRoutes?$managedRoutes->technicalUriFor($uri):null;};
        (new DynamicTaxonomyDiscovery())->registerHooks($profiles);
        $parser=new FilterUrlParser($parserTaxonomies,(array)$this->config->get('allowed_query_params',array()),(array)$this->config->get('tracking_query_params',array()),$managedResolver);
        // Recover legacy root /jsf/ links using the exact configured archive.
        // Keep the REST scope strict: the browser must navigate to the real archive.
        if($globalRuntimeEnabled && $needsJetSmartFilters){
            add_action('template_redirect',static function()use($parser,$profiles):void{
                if(is_admin()||wp_doing_ajax()||is_feed()||is_preview()|| (defined('REST_REQUEST')&&REST_REQUEST)
                    || 'GET'!==($_SERVER['REQUEST_METHOD']??''))return;
                $uri=isset($_SERVER['REQUEST_URI'])?wp_unslash((string)$_SERVER['REQUEST_URI']):'';
                if(0!==strpos($uri,'/jsf/')||preg_match('/[\x00-\x20\x7f\\\\]/',$uri))return;
                $archive=$profiles->canonicalRootArchivePath($parser->parse($uri));
                if(''===$archive)return;
                if(wp_safe_redirect(rtrim($archive,'/').$uri,302,'DFSB native archive recovery'))exit;
            },1);
        }
        $ajaxParser=new AjaxFilterStateParser($parserTaxonomies);
        $combinations=new CombinationRegistry($this->config);
        $this->builder=new FilterContextBuilder($parser,$languages,new TermMetaReader($mediaRegistry),$content,$scope,$resultCounts,$this->readiness,$combinations,new ContentReadiness($this->config),new PostTypeObserver($queryBindingResolver),$ajaxParser);
        $this->policy=new IndexingPolicy($this->config);
        $canonical=new CanonicalBuilder($this->config);
        $publicationCache=new PublicationCache($this->config);
        $publication=new PublicationRegistry($this->config,$profiles,$this->builder,$this->policy,$content,$gallery,$languages,new PublicationResultCountProbe($queryBindingResolver,$languages),$canonical,$publicationCache);
        add_action('init',array($publication,'scheduleDiscovery'),30);
        add_action(PublicationRegistry::DISCOVERY_HOOK,array($publication,'discoverNextBatch'));
        add_action('init',array($publication,'scheduleRefresh'),30);
        add_action(PublicationRegistry::REFRESH_HOOK,array($publication,'refreshEvidence'));
        // Legacy Alpha13 CI marker only; diagnostics intentionally use the new non-persistent form instead of $topology->discover(false).
        // Diagnostics are read-only: bypass persistent topology cache for both
        // operational and catalog inventory surfaces.
        $runtimeInventory=new RuntimeInventory(null,null,function()use($topology){return$topology->readInventorySnapshot()?:$topology->discover(true,false);});
        $catalogInventory=new RuntimeInventory(null,null,function()use($topology){
            $snapshot=$topology->readCatalogBindings();
            // A native pending snapshot remains fail-closed. Explicit editor,
            // admin and CLI contexts may use the existing diagnostic fallback
            // only when a native checkpoint worker is unavailable.
            if($snapshot)return $snapshot;
            if(is_admin()||(defined('WP_CLI')&&WP_CLI))return $topology->discover(false,false);
            return ['available'=>false,'truncated'=>true,'scan_state'=>'pending','bindings'=>[]];
        });
        $reconciler=new InventoryReconciler();
        $profilePlanner=new InventoryProfilePlanner();

        $acceptanceProvider=new LiveAcceptanceProvider(
            function()use($profiles):array{return$profiles->all();},
            function(string$uri):array{return$this->builder?$this->builder->buildEvidence($uri):array();},
            function(array$payload):array{return$this->builder?$this->builder->buildAjaxEvidence($payload):array();},
            new SemanticQueryEvaluator($queryBindingResolver),
            new CaseSelector(),
            new CanonicalStateNormalizer()
        );
        $acceptanceProvider->register();
        (new BrowserAcceptanceProvider($acceptanceProvider,function():array{return \DynamicFilterSEOBridge\Diagnostics\BuildIdentity::collect();}))->register();

        $provider=array($this,'context');
        $seoProvider=function()use($publication):array{return $publication->withNativeCount($this->context());};
        $evidenceProvider=function():array{return$this->builder?$this->builder->buildEvidence():array();};
        $slots=new ContentSlotRegistry('alpha13'===(string)$this->config->get('compatibility_profile',''));
        $catalog=new InventoryContentCatalog();
        $normalizer=new ValueNormalizer();
        $listingContext=new ListingContextResolver($normalizer);
        $queryRunner=new QueryRunner();
        $relationResolver=new RelationResolver();
        $fieldDiscovery=new FieldDiscovery($normalizer,$listingContext);
        $sourceResolver=new ContentSourceResolver($listingContext,$queryRunner,$relationResolver,$normalizer,$fieldDiscovery);
        $mediaInspector=new MediaInspector($mediaRegistry);
        $this->presentation=new PresentationResolver($provider,$content,$gallery,$slots,$evidenceProvider,$sourceResolver);
        $publicCatalogCache=new \DynamicFilterSEOBridge\Presentation\PublicCatalogCache();
        $publicCatalogCache->registerInvalidationHooks();
        $catalogProvider=function()use($catalog,$catalogInventory,$profiles,$publicCatalogCache):array{
            return $publicCatalogCache->get($profiles->all(),function()use($catalogInventory){return $catalogInventory->collectPresentationCatalog();},$catalog);
        };
        $previewContextProvider=function(string$previewUrl):array{return$this->previewEvidenceContext($previewUrl);};

        // Optional runtime adapters are registered only when an enabled profile
        // requires their semantic capability. Fresh inert installations register
        // no vendor runtime path.
        if($needsElementor||$previewElementor){
            $shortcodes=new Shortcodes($provider,$content,$gallery,$evidenceProvider,$this->presentation);add_action('init',array($shortcodes,'register'),20);
            (new DynamicTagRegistrar($this->presentation,$slots,$catalogProvider,$previewContextProvider))->registerHooks();
            (new ArchiveHeroPreset($this->presentation))->register();
            (new ContainerDynamicBackground($this->presentation,$slots))->register();
        }
        if($needsJetEngine||$previewJetEngine){(new ListingIntegration($this->presentation))->register();}
        // The read-only AJAX presentation endpoint must be discoverable even when all
        // profiles are disabled. Its handler remains fail-closed (rate limit,
        // scope, provider observations and publication policy are independent).
        // Frontend scripts stay strictly gated by profile adapter requirements.
        $ajaxPresentation=new AjaxPresentationEndpoint($this->builder,$this->presentation,$slots,$catalogProvider);
        add_action('rest_api_init',array($ajaxPresentation,'routes'));
        $this->registerPresentationAssets($ajaxPresentation,$runtimeBlocked,$requiredAdapters,$previewAdapters);

        // Admin/read-only surfaces remain available while Global is OFF so an
        // operator can inspect, resolve migration state and prepare authority.
        (new AdminAssets())->register();
        (new AdminDiscoveryController($mediaInspector,$sourceResolver,$profiles,$slots))->register();
        (new DynamicContentPage($runtimeInventory,$catalog,$slots,$profiles,$sourceResolver))->register();
        (new MediaLabPage($mediaRegistry,$mediaInspector,$gallery,$previewContextProvider))->register();
        (new JetEngineInspectorPage($sourceResolver,$previewContextProvider))->register();
        (new UsageGuidePage($runtimeInventory,$catalog,$slots,$profiles))->register();
        (new InventoryControlPage($this->config,$profiles,$runtimeInventory,$profilePlanner))->register();
        (new AnalyticsDashboardPage($this->config,$profiles))->register();
        (new \DynamicFilterSEOBridge\REST\SettingsControlController($this->config,$profiles))->register();
        (new \DynamicFilterSEOBridge\Admin\UrlArchitecturePage())->register();

        // JetSmartFilters initializes its SEO feature at init -999.
        // Resolve actual feature ownership afterwards, before normal init
        // consumers and parse_request. Never mutate vendor configuration.
        if($globalRuntimeEnabled&&$needsRankMath&&$compatibility->rankMath()){
            add_action('init',function()use($seoProvider,$content,$gallery,$canonical,$publication,$semanticCapabilities):void{
                if(!NativeFeaturePriority::bridgeSeoFallbackAllowed()){return;}
                (new MetadataAdapter($seoProvider,$content,$gallery,$this->policy,$canonical,$publication))->register();
                if(in_array('seo.sitemap',$semanticCapabilities,true)){(new PublicationSitemapRegistrar($publication))->register();}
            },-900);
        }
        if($globalRuntimeEnabled&&$needsWpml&&$compatibility->wpml()&&in_array('language.hreflang',$semanticCapabilities,true)){
            (new HreflangAdapter($seoProvider,$publication))->register();
        }

        (new DecisionLogger($provider,$this->policy,$this->config))->register();
        $simulator=new ScenarioSimulator($this->config,$profiles,$combinations,$this->policy);
        $evidenceBundle=new PublicationEvidenceBundle($this->config,$profiles,$this->readiness,$runtimeInventory,$publication);
        (new OperationalPage($this->config,$profiles,$this->readiness,$this->builder,$this->policy,$simulator,$runtimeInventory,$reconciler))->register();
        (new PublicationPage($this->config,$profiles,$publication,$evidenceBundle))->register();
        if(defined('WP_CLI')&&WP_CLI&&class_exists('\\WP_CLI')){(new \DynamicFilterSEOBridge\CLI\Commands($runtimeInventory,$reconciler,$profiles,$publication))->register();}
        do_action('etg_filter_seo_bridge_booted',$this->readiness->report());
    }

    /** Register once at full boot; observe vendor readiness at the original enqueue phase. */
    private function registerPresentationAssets(AjaxPresentationEndpoint $endpoint,bool $runtimeBlocked,array $requiredAdapters,array $previewAdapters):void {
        if($runtimeBlocked)return;
        $adapters=array_unique(array_merge($requiredAdapters,$previewAdapters));
        if(!array_intersect($adapters,array('jet_smart_filters','jet_engine')))return;
        // Do not depend on the earlier plugins_loaded snapshot of vendor functions.
        add_action('wp_enqueue_scripts',array($endpoint,'assets'),30);
        // The adapter independently verifies the current shared catalog route,
        // native vendor, locale and enqueued AJAX dependency before mapping terms.
        add_action('wp_enqueue_scripts',array(new \DynamicFilterSEOBridge\WPML\ActiveFacetLanguageSwitcher(),'enqueue'),45);
    }

    public function context():array{if(null!==$this->context){return$this->context;}if(!$this->builder){return array();}$context=$this->builder->build();$stable=empty($context['active'])||empty($context['in_scope'])||!empty($context['result_count_authoritative'])||!$this->config||!$this->config->get('require_result_count_for_index',true);if($stable){$this->context=$context;}return$context;}
    public function readiness():array{$report=$this->readiness?$this->readiness->report():array();$report['safe_boot']=BootGuard::status();return$report;}
    public function indexingDecision():array{return$this->policy?$this->policy->decide($this->context()):array();}
    public function presentationValue(string$token,?array$context=null){return$this->presentation?$this->presentation->value($token,$context):'';}
    public function presentationSlot(string$slotId,?array$context=null):string{return$this->presentation?$this->presentation->slot($slotId,$context):'';}
    public function presentationResolver(){return$this->presentation;}

    private function previewEvidenceContext(string$previewUrl):array{
        if(!$this->builder){return array();}
        $previewUrl=trim($previewUrl);if(''===$previewUrl){return array();}
        $parts=function_exists('wp_parse_url')?wp_parse_url($previewUrl):parse_url($previewUrl);if(false===$parts||!is_array($parts)){return array();}
        if(isset($parts['user'])||isset($parts['pass'])||!$this->previewOriginAllowed($parts)){return array();}
        $path=(string)($parts['path']??'/');if(''===$path){$path='/';}if('/'!==substr($path,0,1)){$path='/'.$path;}
        $query=isset($parts['query'])?trim((string)$parts['query']):'';$uri=$path.(''!==$query?'?'.$query:'');
        return$this->builder->buildEvidence($uri);
    }

    private function previewOriginAllowed(array$parts):bool{
        $hasHost=!empty($parts['host']);$hasScheme=!empty($parts['scheme']);
        if(!$hasHost&&!$hasScheme&&!isset($parts['port'])){return true;}
        if(!$hasHost||!$hasScheme){return false;}
        $scheme=strtolower((string)$parts['scheme']);if(!in_array($scheme,array('http','https'),true)){return false;}
        $home=function_exists('home_url')?home_url('/'):'';$homeParts=function_exists('wp_parse_url')?wp_parse_url($home):parse_url($home);
        if(false===$homeParts||!is_array($homeParts)||empty($homeParts['scheme'])||empty($homeParts['host'])){return false;}
        $homeScheme=strtolower((string)$homeParts['scheme']);$host=strtolower((string)$parts['host']);$homeHost=strtolower((string)$homeParts['host']);
        if($scheme!==$homeScheme||$host!==$homeHost){return false;}
        return$this->effectivePort($parts,$scheme)===$this->effectivePort($homeParts,$homeScheme);
    }

    private function effectivePort(array$parts,string$scheme):int{
        if(isset($parts['port'])&&is_numeric($parts['port'])){return(int)$parts['port'];}
        return'https'===strtolower($scheme)?443:80;
    }

    private function __construct(){}
}
