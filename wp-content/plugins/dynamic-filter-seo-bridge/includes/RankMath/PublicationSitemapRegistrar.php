<?php
namespace DynamicFilterSEOBridge\RankMath;

use DynamicFilterSEOBridge\SEO\PublicationRegistry;
use DynamicFilterSEOBridge\Config\Configuration;
use DynamicFilterSEOBridge\SEO\NativeFeaturePriority;

final class PublicationSitemapRegistrar {
	// Preserve the existing public route and its native cache namespace.
	public const SITEMAP_TYPE = 'etg-filter-seo';
	private $publication;
    private $beforeTerm=[];
    private $pendingMetaTypes=[];
    private $pendingMetaGlobal=false;
    private $metaFlushScheduled=false;
	public function __construct( PublicationRegistry $publication ) { $this->publication=$publication; }
	public function register(): void {
		if (!NativeFeaturePriority::bridgeSeoFallbackAllowed()) { return; }
		add_filter('rank_math/sitemap/providers',array($this,'providers'));
        add_action('dfsb/publication_index_changed',array($this,'invalidateXml'),20,0);
        add_action('dfsb/runtime_topology_changed',array($this,'invalidate'),20,0);
        foreach(['added_post_meta','updated_post_meta','deleted_post_meta'] as $hook)
            add_action($hook,array($this,'postMetaChanged'),20,3);
        foreach(['update_option_permalink_structure','update_option_home','update_option_siteurl'] as $hook)
            add_action($hook,array($this,'invalidate'),20,0);
        add_action('edit_terms',array($this,'beforeTermEdit'),10,2);
        add_action('edited_term',array($this,'afterTermEdit'),20,3);
        foreach(['save_post','deleted_post'] as $hook)add_action($hook,array($this,'postChanged'),20,2);
        add_action('post_updated',array($this,'postTypeChanged'),20,3);
        add_action('set_object_terms',array($this,'objectTermsChanged'),20,1);
        // These are the actual JetEngine relation mutation events. A relation
        // can connect unlike object types, so unknown dependencies stay global.
        foreach(['jet-engine/relation/update/after','jet-engine/relation/delete/after','jet-engine/relation/update-all-meta/after','jet-engine/relations/before-relation-delete'] as $hook)
            add_action($hook,array($this,'invalidate'),20,0);
		foreach(array('created_term','delete_term') as $hook){add_action($hook,array($this,'invalidate'),20,10);}
		foreach(array('added_term_meta','updated_term_meta','deleted_term_meta') as $hook){add_action($hook,array($this,'termMetaChanged'),20,3);}
		add_action('update_option_'.Configuration::OPTION_NAME,array($this,'invalidate'),20,3);
	}
    public function beforeTermEdit($termId,$taxonomy):void{
        if(!function_exists('get_term'))return;
        $term=get_term((int)$termId,(string)$taxonomy);
        if($term instanceof \WP_Term)$this->beforeTerm[(int)$termId]=clone $term;
    }
    public function afterTermEdit($termId,$ttId,$taxonomy):void{
        $before=$this->beforeTerm[(int)$termId]??null;
        unset($this->beforeTerm[(int)$termId]);
        $after=function_exists('get_term')?get_term((int)$termId,(string)$taxonomy):null;
        if($before instanceof \WP_Term&&$after instanceof \WP_Term){
            $same=true;
            foreach(['term_id','term_taxonomy_id','taxonomy','name','slug','parent','term_group','count'] as $field)
                if($before->$field!==$after->$field){$same=false;break;}
            if($same&&$before->description!==$after->description
                &&$this->publication->invalidateTermContent((string)$taxonomy,(string)$after->slug)){
                $this->invalidateXml();return;
            }
        }
        $this->invalidate();
    }
    private function invalidatePostTypes(array $types):void{
        if($types&&$this->publication->invalidatePostContent($types)){$this->invalidateXml();return;}
        $this->invalidate();
    }
    public function postChanged($postId,$post=null):void{
        if(!is_object($post)&&function_exists('get_post'))$post=get_post((int)$postId);
        if(!is_object($post)||empty($post->post_type)){$this->invalidate();return;}
        if(($post->post_status??'')==='auto-draft')return;
        if(in_array($post->post_type,['revision','nav_menu_item'],true)){
            // Navigation can be part of a listing/template dependency.
            if($post->post_type==='nav_menu_item')$this->invalidate();
            return;
        }
        $this->invalidatePostTypes([(string)$post->post_type]);
    }
    public function postTypeChanged($postId,$after,$before):void{
        if(!is_object($before)||!is_object($after)||empty($before->post_type)||empty($after->post_type)){$this->invalidate();return;}
        if($before->post_type!==$after->post_type)$this->invalidatePostTypes([(string)$before->post_type,(string)$after->post_type]);
    }
    public function objectTermsChanged($objectId):void{$this->postChanged($objectId);}
    private static function isIgnorableMetaKey($key):bool{
        if(!is_string($key)||$key==='')return false;
        if(in_array($key,[
            '_edit_lock','_edit_last','_encloseme','_pingme','_wp_old_date',
            '_wp_trash_meta_time','_wp_trash_meta_status',
            '_elementor_element_cache','_elementor_css','_elementor_page_assets',
            'rank_math_internal_links_processed','rank_math_analytic_object_id','rank_math_seo_score',
        ],true))return true;
        foreach(['_oembed_','_transient_','_site_transient_'] as $prefix){
            if(strpos($key,$prefix)===0)return true;
        }
        return false;
    }
    public function termMetaChanged($metaId,$termId,$key):void{
        if(self::isIgnorableMetaKey($key))return;
        $this->invalidate();
    }
    public function postMetaChanged($metaId,$postId,$key):void{
        if(self::isIgnorableMetaKey($key))return;
        // A metadata hook may run inside the caller's database transaction.
        // Do not delete publication or Rank Math storage from that save stack.
        // Preserve conservative dependency coverage, coalesced per request.
        $post=function_exists('get_post')?get_post((int)$postId):null;
        if(!is_object($post)||empty($post->post_type)||$post->post_type==='nav_menu_item'){
            $this->pendingMetaGlobal=true;
        }elseif($post->post_type==='revision'){
            return;
        }else{
            $this->pendingMetaTypes[(string)$post->post_type]=true;
        }
        if(!$this->metaFlushScheduled){
            $this->metaFlushScheduled=true;
            add_action('shutdown',array($this,'flushPostMetaInvalidation'),PHP_INT_MAX,0);
        }
    }
    public function flushPostMetaInvalidation():void{
        $global=$this->pendingMetaGlobal;
        $types=array_keys($this->pendingMetaTypes);
        $this->pendingMetaGlobal=false;
        $this->pendingMetaTypes=[];
        if($global){$this->invalidate();return;}
        if($types){$this->invalidatePostTypes($types);}
    }

	public function providers( $providers ) {$providers=is_array($providers)?$providers:array();if(!NativeFeaturePriority::bridgeSeoFallbackAllowed()){return $providers;}if(interface_exists('\\RankMath\\Sitemap\\Providers\\Provider')){$providers[self::SITEMAP_TYPE]=new PublicationSitemapProvider($this->publication);}return $providers;}
    public function invalidate(...$ignored):void{$this->publication->invalidateCache();$this->invalidateXml();}
    public function invalidateXml():void{
        $class='\\RankMath\\Sitemap\\Cache';
        if(class_exists($class)&&method_exists($class,'invalidate_storage')){
            foreach([self::SITEMAP_TYPE,'index','1'] as $type){try{$class::invalidate_storage($type);}catch(\Throwable $e){}}
        }
    }
}
