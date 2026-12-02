<?php
/** Project native Nested Tabs only with a request-local, cache-safe owner decision. */
defined('ABSPATH') || exit;
final class MAD4B_Native_Nested_Tabs_Presentation {
    public static function register():void {
        add_filter('elementor/frontend/builder_content_data',[self::class,'project_document'],20,2);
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
            // The owner must opt in after deciding page/element cache variation.
            // No authored document or anonymous request is implicitly enrolled.
            $scope=apply_filters('mad4b_presentation_nested_tabs_render_scope',null,$post_id);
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
