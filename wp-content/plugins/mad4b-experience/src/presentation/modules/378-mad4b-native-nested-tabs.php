<?php
/** Project native Nested Tabs only with a request-local, cache-safe owner decision. */
defined('ABSPATH') || exit;
final class MAD4B_Native_Nested_Tabs_Presentation {
    public static function register():void {
        add_filter('elementor/frontend/builder_content_data',[self::class,'project_document'],20,2);
    }

    /** Automatic admission only for a response already isolated by the cache
     * lifecycle owner, with native Elementor element caching inactive. */
    private static function native_scope(array $data,int $post_id,object $elementor): ?array {
        if(!class_exists('MAD4B_Cache_Lifecycle_V1',false)||
            !is_callable(['MAD4B_Cache_Lifecycle_V1','render_isolation_evidence'])||
            !is_callable(['MAD4B_SCP_Presentation_Runtime_Behavior','current_server_context']))return null;
        $evidence=MAD4B_Cache_Lifecycle_V1::render_isolation_evidence();
        if(($evidence['isolated']??false)!==true||
            ($evidence['scope']??null)!=='current_origin_response_only')return null;
        $experiments=$elementor->experiments??null;
        if(!is_object($experiments)||!is_callable([$experiments,'is_feature_active'])||
            $experiments->is_feature_active('e_element_cache')!==false||
            !self::no_explicit_element_cache($data))return null;
        $context=MAD4B_SCP_Presentation_Runtime_Behavior::current_server_context($post_id);
        if(($context['complete']??false)!==true)return null;
        return ['cache_safe'=>true,'document_id'=>$post_id,'context'=>$context,
            'cache_evidence'=>$evidence,'element_cache'=>'native_feature_inactive'];
    }
    private static function no_explicit_element_cache(array $nodes):bool {
        foreach($nodes as $node){
            if(!is_array($node))return false;
            $s=$node['settings']??[];
            if(!is_array($s)||!in_array($s['_element_cache']??'', ['',null],true)||
                isset($s['__dynamic__']['_element_cache']))return false;
            if(isset($node['elements'])&&(!is_array($node['elements'])||
                !self::no_explicit_element_cache($node['elements'])))return false;
        }
        return true;
    }
    public static function project_document($data,$post_id) {
        if(!is_array($data)||!$data||!is_int($post_id)||$post_id<1||
            !MAD4B_Presentation_Experience::enabled('native-nested-tabs')||
            !did_action('wp')||is_admin()||is_user_logged_in()||is_preview()||
            wp_doing_ajax()||wp_doing_cron()||(defined('REST_REQUEST')&&REST_REQUEST)||
            !class_exists('MAD4B_SCP_Presentation_Runtime_Behavior',false)||
            !class_exists('MAD4B_SCP_Native_Presentation_Adapters',false)||
            !class_exists('Elementor\Plugin',false))return $data;
        try{
            $elementor=\Elementor\Plugin::$instance;
            if($elementor->editor->is_edit_mode()||$elementor->preview->is_preview_mode())return $data;
            // Existing cache owner isolation is discovered automatically.
            // Shared cache routes still need explicit evidence from their owner.
            $native=self::native_scope($data,$post_id,$elementor);
            $scope=apply_filters('mad4b_presentation_nested_tabs_render_scope',$native,$post_id);
            if(!is_array($scope)||($scope['cache_safe']??false)!==true||
                ($scope['document_id']??null)!==$post_id)return $data;
            $context=$scope['context']??null;
            if(!is_array($context)||($context['complete']??false)!==true||
                !is_string($context['context_digest']??null)||$context['context_digest']===''||
                ($context['site_id']??null)!==get_current_blog_id())return $data;
            $manager=$elementor->elements_manager;
            if(!is_callable([$manager,'create_element_instance']))return $data;
            return MAD4B_SCP_Presentation_Runtime_Behavior::project_nested_tabs_tree($data,
                static function(array $node)use($manager,$context,$post_id){
                    $unknown=['state'=>'unresolved','node'=>$node];$instances=[];
                    foreach($node['elements']??[] as $panel){
                        $id=$panel['id']??null;
                        if(!is_string($id)||$id===''||isset($instances[$id])||
                            ($panel['elType']??null)!=='container'||
                            !filter_var($panel['settings']['jedv_enabled']??false,FILTER_VALIDATE_BOOLEAN))return $unknown;
                        $instance=$manager->create_element_instance($panel);
                        if(!is_object($instance))return $unknown;
                        $instances[$id]=$instance;
                    }
                    // Owners may provide observations from the exact execution;
                    // this hook never runs a Query Builder query speculatively.
                    $bindings=apply_filters('mad4b_presentation_nested_tabs_query_bindings',[],$instances,$node,$context,$post_id);
                    if(!is_array($bindings))return $unknown;
                    return MAD4B_SCP_Native_Presentation_Adapters::nested_tabs_projection($node,$context,$instances,$bindings);
                });
        }catch(Throwable $e){return $data;}
    }
}
MAD4B_Native_Nested_Tabs_Presentation::register();
