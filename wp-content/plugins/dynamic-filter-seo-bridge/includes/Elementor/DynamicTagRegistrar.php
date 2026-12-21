<?php
namespace DynamicFilterSEOBridge\Elementor;

use DynamicFilterSEOBridge\Elementor\DynamicTags\ContentSlotTag;
use DynamicFilterSEOBridge\Elementor\DynamicTags\ContentSlotImageTag;
use DynamicFilterSEOBridge\Elementor\DynamicTags\ContentSlotUrlTag;
use DynamicFilterSEOBridge\Elementor\DynamicTags\ContentSlotGalleryTag;
use DynamicFilterSEOBridge\Elementor\DynamicTags\DynamicTagRuntime;
use DynamicFilterSEOBridge\Elementor\DynamicTags\FilterArchiveUrlTag;
use DynamicFilterSEOBridge\Elementor\DynamicTags\FilterCurrentUrlTag;
use DynamicFilterSEOBridge\Elementor\DynamicTags\FilterGalleryTag;
use DynamicFilterSEOBridge\Elementor\DynamicTags\FilterSlideshowTag;
use DynamicFilterSEOBridge\Elementor\DynamicTags\FilterImageTag;
use DynamicFilterSEOBridge\Elementor\DynamicTags\FilterImageUrlTag;
use DynamicFilterSEOBridge\Elementor\DynamicTags\FilterIntroTag;
use DynamicFilterSEOBridge\Elementor\DynamicTags\FilterKeywordTag;
use DynamicFilterSEOBridge\Elementor\DynamicTags\FilterResultSummaryTag;
use DynamicFilterSEOBridge\Elementor\DynamicTags\FilterTitleTag;
use DynamicFilterSEOBridge\Elementor\DynamicTags\InventoryValueTag;
use DynamicFilterSEOBridge\Elementor\DynamicTags\InventoryUrlTag;
use DynamicFilterSEOBridge\Elementor\DynamicTags\TermFieldTag;
use DynamicFilterSEOBridge\Elementor\DynamicTags\TermMetaTag;
use DynamicFilterSEOBridge\Elementor\DynamicTags\TermSectionTag;
use DynamicFilterSEOBridge\Presentation\ContentSlotRegistry;
use DynamicFilterSEOBridge\Presentation\PresentationResolver;

final class DynamicTagRegistrar {
    private $resolver;private $slots;private $catalogProvider;private $previewContextProvider;
    public function __construct(PresentationResolver$resolver,ContentSlotRegistry$slots,callable$catalogProvider,?callable$previewContextProvider=null){$this->resolver=$resolver;$this->slots=$slots;$this->catalogProvider=$catalogProvider;$this->previewContextProvider=$previewContextProvider;}
    public function registerHooks():void{
        add_action('elementor/dynamic_tags/register',array($this,'register'));
        add_action('elementor/dynamic_tags/before_render',array(DynamicTagRuntime::class,'beginEditorRenderPass'));
        add_action('elementor/dynamic_tags/after_render',array(DynamicTagRuntime::class,'endEditorRenderPass'));
        add_action('elementor/editor/after_enqueue_styles',array($this,'enqueueEditorStyles'));

        // Plugin activation, governed exact-candidate boot and other late-load
        // paths can attach DFSB after Elementor has already fired its one-shot
        // dynamic-tag registration hook in the current request. Register against
        // the live manager immediately in that bounded case so the same request
        // cannot observe a false "tag unregistered" state.
        if(function_exists('did_action')&&did_action('elementor/dynamic_tags/register')
            &&class_exists('\\Elementor\\Plugin')&&isset(\Elementor\Plugin::$instance)
            &&isset(\Elementor\Plugin::$instance->dynamic_tags)){
            $this->register(\Elementor\Plugin::$instance->dynamic_tags);
        }
    }
    public function enqueueEditorStyles():void{
        wp_enqueue_style(
            'etg-dfsb-elementor-dynamic-tag-editor',
            plugins_url('assets/css/elementor-dynamic-tag-editor.css', DFSB_MAIN_FILE),
            array(),
            \DynamicFilterSEOBridge\Runtime\AssetVersion::forPath('assets/css/elementor-dynamic-tag-editor.css')
        );
    }
    public function register($manager):void{
        try{
        if(!class_exists('\\Elementor\\Core\\DynamicTags\\Tag')){return;}
        DynamicTagRuntime::configure($this->resolver,$this->slots,$this->catalogProvider,$this->previewContextProvider);
        // LiveBindingTrait owns the emitted data-etg-dfsb-token and data-etg-dfsb-slot
        // attributes. Registrar's contract is to keep every live-capable named tag
        // connected to that trait/runtime without constructor dependency drift.
        if(method_exists($manager,'register_group')){$manager->register_group('etg-dfsb',array('title'=>'DFSB Filter SEO'));}
        if(method_exists($manager,'register_group')){$manager->register_group('dfsb-filter-seo',array('title'=>'DFSB Filter SEO (Neutral)'));}
        $classes=array(FilterTitleTag::class,FilterIntroTag::class,FilterResultSummaryTag::class,FilterKeywordTag::class,FilterArchiveUrlTag::class,FilterCurrentUrlTag::class,InventoryValueTag::class,InventoryUrlTag::class,ContentSlotTag::class,ContentSlotUrlTag::class,TermFieldTag::class,TermMetaTag::class,TermSectionTag::class);
        $mediaAvailable=class_exists('\\Elementor\\Core\\DynamicTags\\Data_Tag')&&class_exists('\\Elementor\\Modules\\DynamicTags\\Module')&&$this->dataTagCompatible();
        if($mediaAvailable){$classes[]=FilterImageTag::class;$classes[]=FilterImageUrlTag::class;$classes[]=FilterGalleryTag::class;$classes[]=FilterSlideshowTag::class;$classes[]=ContentSlotImageTag::class;$classes[]=ContentSlotGalleryTag::class;}
        $neutralFile=__DIR__.'/DynamicTags/NeutralAliasTags.php';
        if(file_exists($neutralFile)){
            require_once $neutralFile;
            $neutralClasses=array(
                'DynamicFilterSEOBridge\\Elementor\\DynamicTags\\DfsbFilterTitleTag',
                'DynamicFilterSEOBridge\\Elementor\\DynamicTags\\DfsbFilterIntroTag',
                'DynamicFilterSEOBridge\\Elementor\\DynamicTags\\DfsbFilterResultSummaryTag',
                'DynamicFilterSEOBridge\\Elementor\\DynamicTags\\DfsbFilterKeywordTag',
                'DynamicFilterSEOBridge\\Elementor\\DynamicTags\\DfsbFilterArchiveUrlTag',
                'DynamicFilterSEOBridge\\Elementor\\DynamicTags\\DfsbFilterCurrentUrlTag',
                'DynamicFilterSEOBridge\\Elementor\\DynamicTags\\DfsbInventoryValueTag',
                'DynamicFilterSEOBridge\\Elementor\\DynamicTags\\DfsbInventoryUrlTag',
                'DynamicFilterSEOBridge\\Elementor\\DynamicTags\\DfsbContentSlotTag',
                'DynamicFilterSEOBridge\\Elementor\\DynamicTags\\DfsbContentSlotUrlTag',
                'DynamicFilterSEOBridge\\Elementor\\DynamicTags\\DfsbTermFieldTag',
                'DynamicFilterSEOBridge\\Elementor\\DynamicTags\\DfsbTermMetaTag',
                'DynamicFilterSEOBridge\\Elementor\\DynamicTags\\DfsbTermSectionTag',
            );
            if($mediaAvailable){
                $neutralClasses[]='DynamicFilterSEOBridge\\Elementor\\DynamicTags\\DfsbFilterImageTag';
                $neutralClasses[]='DynamicFilterSEOBridge\\Elementor\\DynamicTags\\DfsbFilterImageUrlTag';
                $neutralClasses[]='DynamicFilterSEOBridge\\Elementor\\DynamicTags\\DfsbFilterGalleryTag';
                $neutralClasses[]='DynamicFilterSEOBridge\\Elementor\\DynamicTags\\DfsbFilterSlideshowTag';
                $neutralClasses[]='DynamicFilterSEOBridge\\Elementor\\DynamicTags\\DfsbContentSlotImageTag';
                $neutralClasses[]='DynamicFilterSEOBridge\\Elementor\\DynamicTags\\DfsbContentSlotGalleryTag';
            }
            $classes=array_merge($classes,$neutralClasses);
        }
        foreach($classes as$class){if(!class_exists($class)){continue;}$this->registerTagClass($manager,$class);}
        }catch(\Throwable$e){\DynamicFilterSEOBridge\Runtime\BootGuard::recordThrowable('elementor_dynamic_tags',$e);}
    }
    private function dataTagCompatible():bool{
        try{$class='Elementor\\Core\\DynamicTags\\Data_Tag';if(!method_exists($class,'get_value')){return true;}$method=new \ReflectionMethod($class,'get_value');if($method->hasReturnType()){return false;}if($method->getNumberOfRequiredParameters()>0||$method->getNumberOfParameters()>1){return false;}$params=$method->getParameters();if($params&&$params[0]->hasType()&&(string)$params[0]->getType()!=='array'){return false;}return true;}catch(\Throwable$e){return false;}
    }
    private function registerTagClass($manager,string$class):void{if(method_exists($manager,'register')){$manager->register(new$class());return;}if(method_exists($manager,'register_tag')){$manager->register_tag($class);}}
}
