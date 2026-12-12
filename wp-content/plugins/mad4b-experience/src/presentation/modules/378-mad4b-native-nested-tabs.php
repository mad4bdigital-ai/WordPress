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

    /** Inspect authored dependencies before projection, including currently
     * hidden branches. Positive evidence only: no absence certification. */
    public static function document_dependency_keys(array $data,array $pages):array {
        $deps=[];
        $scan=static function($value)use(&$scan,&$deps,$pages){
            if(!is_array($value))return;
            foreach(($value['__dynamic__']??[]) as $raw){
                if(!is_string($raw)||!function_exists('shortcode_parse_atts')||
                    !preg_match('/^\[elementor-tag\s+([^\]]+)\]$/D',$raw,$m))continue;
                $attrs=shortcode_parse_atts($m[1]);
                if(!is_array($attrs)||!in_array($attrs['name']??null,['jet-options-page','jet-options-image','jet-options-gallery'],true)||
                    !is_string($attrs['settings']??null))continue;
                $settings=json_decode(rawurldecode($attrs['settings']),true);
                $field=is_array($settings)?($settings['option_field']??null):null;
                if(!is_string($field)||substr_count($field,'::')!==1)continue;
                [$slug,$key]=explode('::',$field,2);
                $page=$pages[$slug]??null;
                if(!preg_match('/^[a-zA-Z0-9_-]+$/D',$slug)||$key===''||
                    !is_object($page)||!is_callable([$page,'get_field_type_by_name']))continue;
                $adapter='MAD4B_SCP_Native_Presentation_Adapters';
                // Older SCP releases retain the native lookup until upgraded.
                $type=is_callable([$adapter,'option_field_type'])
                    ?$adapter::option_field_type($page,$key):$page->get_field_type_by_name($key);
                if(!$type)continue;
                $deps['option_page:'.$slug]=true;
            }
            if(in_array($value['jedv_condition']??null,['query-has-items','query-has-not-items'],true)&&
                !isset($value['__dynamic__']['query_id'])){
                $id=filter_var($value['query_id']??null,FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]);
                if($id!==false)$deps['query_id:'.$id]=true;
            }

            // A Listing Grid can be hidden or have no results today. Its
            // explicit saved custom query is still a positive dependency.
            if(($value['widgetType']??null)==='jet-listing-grid'&&is_array($value['settings']??null)){
                $settings=$value['settings'];
                if(in_array($settings['custom_query']??null,['yes',true,1,'1'],true)&&
                    !isset($settings['__dynamic__']['custom_query'])&&!isset($settings['__dynamic__']['custom_query_id'])){
                    $id=filter_var($settings['custom_query_id']??null,FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]);
                    if($id!==false)$deps['query_id:'.$id]=true;
                }
            }
            foreach($value as $k=>$child)if($k!=='__dynamic__'&&is_array($child))$scan($child);
        };
        $scan($data);
        return array_keys($deps);
    }

    /** Walk only native typed, literal document references. Shared references
     * are visited once and missing/private/mismatched documents stay unknown. */
    public static function transitive_document_dependencies(array $root,array $pages,callable $references,callable $load,?callable $continue=null):array {
        $deps=[];$seen=[];$unknown=[];$queue=[$root];$stopped=false;
        for($i=0;$i<count($queue);++$i){
            if($continue!==null&&!$continue()){$stopped=true;break;}
            $doc=$queue[$i];
            foreach(self::document_dependency_keys($doc,$pages) as $key)$deps[$key]=true;
            try{$edges=$references($doc);}catch(Throwable $e){$unknown['parser']=true;continue;}
            if(!is_array($edges)){$unknown['parser']=true;continue;}
            foreach($edges as $edge){
                $family=$edge['target_family']??null;
                $id=filter_var($edge['reference']??null,FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]);
                if(!in_array($family,['elementor_template','listing'],true)||$id===false){$unknown['reference']=true;continue;}
                $key=($family==='listing'?'listing:':'template:').$id;
                $deps[$key]=true;
                if(isset($seen[$key]))continue;
                if($continue!==null&&!$continue()){$stopped=true;break 2;}
                $seen[$key]=true;
                try{$child=$load($family,$id);}catch(Throwable $e){$child=null;}
                if(!is_array($child)){$unknown[$key]=true;continue;}
                $queue[]=$child;
            }
        }
        return ['dependencies'=>array_keys($deps),'visited_references'=>count($seen),
            'unresolved_references'=>array_keys($unknown),'budget_deferred'=>$stopped,
            'coverage_complete'=>false];
    }
    private static function load_public_document(string $family,int $id):?array {
        $post=get_post($id);
        $expected=$family==='listing'?'jet-engine':'elementor_library';
        if(!$post||($post->post_type??null)!==$expected||($post->post_status??null)!=='publish'||
            !empty($post->post_password))return null;
        $raw=get_post_meta($id,'_elementor_data',true);
        if(!is_string($raw)||$raw==='')return null;
        $nodes=json_decode($raw,true);
        return is_array($nodes)&&array_is_list($nodes)?$nodes:null;
    }
    private static function observe_document_dependencies(array $data,int $post_id):void {
        if(!class_exists('MAD4B_Page_Dependency_Cache',false)||!is_callable(['MAD4B_Page_Dependency_Cache','depend'])||
            !function_exists('jet_engine'))return;
        try{
            $pages=jet_engine()->options_pages->registered_pages??null;
            if(!is_array($pages))$pages=[];
            $keys=self::document_dependency_keys($data,$pages);
            if(class_exists('MAD4B_SCP_Resource_Dependencies',false)&&
                is_callable(['MAD4B_SCP_Resource_Dependencies','authored_document_references'])){
                $started=microtime(true);
                $result=self::transitive_document_dependencies($data,$pages,
                    ['MAD4B_SCP_Resource_Dependencies','authored_document_references'],
                    [self::class,'load_public_document'],static fn()=>microtime(true)-$started<0.15);
                $keys=$result['dependencies'];
            }
            $type=get_post_type($post_id);
            if($type==='elementor_library')$keys[]='template:'.$post_id;
            elseif($type==='jet-engine')$keys[]='listing:'.$post_id;
            foreach(array_unique($keys) as $key)MAD4B_Page_Dependency_Cache::depend($key);
        }catch(Throwable $e){return;}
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
            self::observe_document_dependencies($data,$post_id);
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
