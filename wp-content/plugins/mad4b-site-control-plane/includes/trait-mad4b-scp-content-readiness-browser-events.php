<?php
/** Content Readiness browser events; original facade methods preserved. */
defined('ABSPATH') || exit;
trait MAD4B_SCP_Content_Readiness_Browser_Events_Trait {
    private static $browser_frontend_locations=[];
    private static $browser_frontend_registered=false;
    private static $browser_frontend_module=null;
    public static function browser_register_frontend_locations() {
        if(is_admin()||is_preview()||is_feed()||is_404()||self::$browser_frontend_registered)return;
        $class='ElementorPro\\Modules\\ThemeBuilder\\Module';
        if(!class_exists($class))return;
        try {
            $module=$class::instance();
            $locations=$module->get_locations_manager()->get_locations();
            if(!is_array($locations)||!$locations)return;
            self::$browser_frontend_registered=true;self::$browser_frontend_module=$module;
            foreach(array_keys($locations) as $location){
                if(!is_string($location)||!preg_match('/^[a-zA-Z0-9_-]{1,80}$/D',$location))continue;
                add_action('elementor/theme/before_do_'.$location,static function($manager)use($module,$location){
                    try {
                        $selected=$module->get_conditions_manager()->get_documents_for_location($location);
                        $queued=$manager->get_documents_for_location($location);
                        if(!is_array($selected)||!is_array($queued))throw new RuntimeException('invalid_location_inventory');
                        $ids=array_values(array_unique(array_merge(array_map('intval',array_keys($selected)),array_map('intval',array_keys($queued)))));
                        sort($ids,SORT_NUMERIC);
                        if(in_array(0,$ids,true))throw new RuntimeException('invalid_document_id');
                        if(function_exists('get_post_status'))foreach($ids as $id)
                            if(get_post_status($id)!=='publish')throw new RuntimeException('nonpublic_document');
                        $previous=self::$browser_frontend_locations[$location]??null;
                        $prior=$previous['expected']??[];
                        $ids=array_values(array_unique(array_merge($prior,$ids)));sort($ids,SORT_NUMERIC);
                        self::$browser_frontend_locations[$location]=['expected'=>$ids,'complete'=>false,'printed'=>[],
                            'selection_complete'=>$previous===null||(($previous['selection_complete']??false)&&($previous['complete']??false))];
                    }catch(Throwable $e){self::$browser_frontend_locations[$location]=['expected'=>[],'complete'=>false,'printed'=>[],'selection_complete'=>false];}
                },100,1);
                add_action('elementor/theme/after_do_'.$location,static function($manager)use($location){
                    if(!isset(self::$browser_frontend_locations[$location]))return;
                    $row=&self::$browser_frontend_locations[$location];
                    try {
                        $row['printed']=array_values(array_filter($row['expected'],static fn($id)=>$manager->is_printed($location,$id)));
                        // A successfully invoked location with no native selection is a valid empty state.
                        $row['complete']=($row['selection_complete']??false)===true;
                    }catch(Throwable $e){$row['complete']=false;}
                },100,1);
            }
        }catch(Throwable $e){self::$browser_frontend_registered=false;}
    }
    /** Native do_location returns before its hooks when the selection/queue is empty.
     * Observe missing locations in the actual request after rendering. A nonempty
     * selection without render hooks remains unresolved, including custom layouts. */
    private static function browser_complete_unobserved_locations(): void {
        $module=self::$browser_frontend_module;
        if(!$module)return;
        try {
            $manager=$module->get_locations_manager();
            $conditions=$module->get_conditions_manager();
            foreach($manager->get_locations() as $location=>$settings){
                if(!is_string($location)||!preg_match('/^[a-zA-Z0-9_-]{1,80}$/D',$location)||
                    isset(self::$browser_frontend_locations[$location]))continue;
                $row=['expected'=>[],'printed'=>[],'complete'=>false,'selection_complete'=>false,'invocation'=>'unobserved'];
                try {
                    $selected=$conditions->get_documents_for_location($location);
                    $queued=$manager->get_documents_for_location($location);
                    if(is_array($selected)&&is_array($queued)&&!$selected&&!$queued){
                        $row['selection_complete']=true;$row['complete']=true;
                        $row['invocation']='not_required_empty_selection';
                    }
                }catch(Throwable $e){/* incomplete native selection is not exclusion */}
                self::$browser_frontend_locations[$location]=$row;
            }
        }catch(Throwable $e){/* retain only completed native evidence */}
    }
    public static function browser_emit_frontend_locations() {
        if(!self::$browser_frontend_registered||is_admin()||is_preview()||is_feed()||is_404()||(function_exists('is_user_logged_in')&&is_user_logged_in()))return;
        self::browser_complete_unobserved_locations();
        // Public template IDs already occur in Elementor markup. No credentials, rules,
        // private content or writes are exposed by this diagnostic-only marker.
        $json=wp_json_encode(['contract'=>'mad4b.elementor-location-evidence.v1','rendered_at'=>gmdate('c'),'locations'=>self::$browser_frontend_locations],JSON_HEX_TAG|JSON_HEX_AMP|JSON_HEX_APOS|JSON_HEX_QUOT);
        if(is_string($json))echo '<script type="application/json" id="mad4b-elementor-location-evidence">'.$json.'</script>';
    }
    /** Public origin-render receipt. A full-page cached copy retains its
     * original request start, even when delivered after an invalidation. */
    public static function browser_emit_response_freshness():void {
        if(is_admin()||is_preview()||is_feed()||is_404()||is_user_logged_in()||
            ($_SERVER['REQUEST_METHOD']??'')!=='GET'||!empty($_GET))return;
        $uri=$_SERVER['REQUEST_URI']??null;$start=$_SERVER['REQUEST_TIME_FLOAT']??null;
        if(!is_string($uri)||!str_starts_with($uri,'/')||str_starts_with($uri,'//')||
            str_contains($uri,'?')||str_contains($uri,'#')||strlen($uri)>500||
            (!is_float($start)&&!is_int($start))||$start<=0)return;
        $started=(int)floor($start*1000);$rendered=(int)floor(microtime(true)*1000);
        if($started>$rendered||$rendered-$started>300000)return;
        $marker=['contract'=>'mad4b.origin-response-freshness.v1','path_digest'=>hash('sha256',$uri),
            'request_started_ms'=>$started,'rendered_ms'=>$rendered];
        $json=wp_json_encode($marker,JSON_HEX_TAG|JSON_HEX_AMP|JSON_HEX_APOS|JSON_HEX_QUOT);
        if(is_string($json))echo '<script type="application/json" id="mad4b-origin-response-freshness">'.$json.'</script>';
    }
    /** Native provider identity, not guessed post type names or numeric IDs. */
    private static function browser_definition_family($type):string {
        if(!is_string($type)||$type==='')return '';
        if(function_exists('jet_engine')){
            $provider=jet_engine();
            $post_type=$provider->listings->post_type??null;
            if(is_object($post_type)&&is_callable([$post_type,'slug'])&&$post_type->slug()===$type)return 'listing';
        }
        if(function_exists('jet_smart_filters')){
            $provider=jet_smart_filters();
            $post_type=$provider->post_type??null;
            if(is_object($post_type)&&is_callable([$post_type,'slug'])&&$post_type->slug()===$type)return 'smart_filter';
        }
        return '';
    }
    public static function browser_is_definition_post_type($type):bool {
        return self::browser_definition_family($type)!=='';
    }
    private static function browser_resource_root(string $family,$id):?string {
        if(!is_int($id)&&!is_string($id))return null;
        if(!preg_match('/^[1-9][0-9]*$/D',(string)$id)||(string)(int)$id!==(string)$id)return null;
        if($family==='listing'){
            $entry=get_post_meta((int)$id,'_entry_type',true);
            if($entry==='component')$family='component';
            elseif(!in_array($entry,['','listing'],true))return null;
        }
        return $family.':'.$id;
    }
    public static function browser_query_definition_changed($data) {
        // This native after-update hook is emitted by successful add/edit
        // endpoints. Creation may not have an ID in the request.
        if(!is_object($data)||!is_a($data,\Jet_Engine\Query_Builder\Data::class))return;
        $root=self::browser_resource_root('query',$data->request['id']??null);
        self::queue_browser_recheck('query_definition_changed',0,$root);
    }
    /** Observe the native delete endpoint only; never execute or certify deletion. */
    public static function browser_query_delete_response($response,$handler,$request) {
        $callback=$handler['callback']??null;
        if(!is_array($callback)||count($callback)!==2||!is_object($callback[0])
            ||get_class($callback[0])!==\Jet_Engine\Query_Builder\Rest\Delete_Query::class
            ||$callback[1]!=='callback'||!($request instanceof WP_REST_Request)
            ||$request->get_method()!=='DELETE'||!current_user_can('manage_options')
            ||!($response instanceof WP_REST_Response)
            ||$response->get_status()<200||$response->get_status()>=300)return $response;
        $data=$response->get_data();
        if(is_array($data)&&($data['success']??null)===true)
            self::queue_browser_recheck('query_definition_changed',0,self::browser_resource_root('query',$request->get_param('id')));
        return $response;
    }
    public static function browser_resource_meta_changed($meta_id,$post_id,$key,$value) {
        if(!is_string($key)||in_array($key,['_edit_lock','_edit_last'],true))return;
        $post=get_post((int)$post_id);
        if(!$post||$post->post_status!=='publish')return;
        $family=self::browser_definition_family($post->post_type);
        if($family!=='')self::queue_browser_recheck($family.'_definition_changed',0,$key==='_entry_type'?null:self::browser_resource_root($family,$post_id));
    }
    public static function browser_post_changed($id,$post,$update) {
        if(wp_is_post_revision($id)||wp_is_post_autosave($id)||($post->post_status??'')!=='publish')return;
        if(self::browser_is_active_kit((int)$id))self::queue_browser_recheck('runtime_changed',0);
        elseif(($post->post_type??'')==='elementor_library')self::queue_browser_recheck('template_changed',(int)$id);
        elseif(($family=self::browser_definition_family($post->post_type))!=='')self::queue_browser_recheck($family.'_definition_changed',0,self::browser_resource_root($family,$post->ID));
        elseif(is_post_type_viewable($post->post_type))self::queue_browser_recheck('public_content_changed',(int)$id);
    }
    public static function browser_elementor_meta_changed($meta_id,$object_id,$meta_key,$value) {
        if(!in_array($meta_key,array('_elementor_data','_elementor_page_settings','_elementor_conditions','_elementor_template_type','_elementor_edit_mode'),true))return;
        $post=get_post((int)$object_id);
        if(!$post)return;
        self::browser_post_changed((int)$object_id,$post,true);
    }
    public static function browser_post_status_changed($new_status,$old_status,$post) {
        if(!$post instanceof WP_Post||$new_status===$old_status)return;
        // save_post handles edits to already published content. Transitions cover
        // deletion/unpublishing and newly public routes that alter archive coverage.
        if($new_status!=='publish'&&$old_status!=='publish')return;
        if(self::browser_is_active_kit((int)$post->ID))self::queue_browser_recheck('runtime_changed',0);
        elseif($post->post_type==='elementor_library')self::queue_browser_recheck('template_status_changed',(int)$post->ID);
        elseif(($family=self::browser_definition_family($post->post_type))!=='')self::queue_browser_recheck($family.'_definition_changed',0,self::browser_resource_root($family,$post->ID));
        elseif(is_post_type_viewable($post->post_type))self::queue_browser_recheck('public_status_changed',0);
    }
    public static function browser_template_meta_changed($meta_id,$post_id,$meta_key,$value) {
        // Native Elementor can persist design and display settings independently of save_post.
        if(!in_array($meta_key,['_elementor_conditions','_elementor_template_type','_elementor_data','_elementor_page_settings'],true))return;
        $id=(int)$post_id;
        $post=get_post($id);
        if(!$post||wp_is_post_revision($id)||wp_is_post_autosave($id))return;
        if(self::browser_is_active_kit($id)){
            self::queue_browser_recheck('runtime_changed',0);return;
        }
        if($post->post_status!=='publish')return;
        if($post->post_type==='elementor_library')self::queue_browser_recheck('template_changed',$id);
        elseif(is_post_type_viewable($post->post_type))
            self::queue_browser_recheck('public_content_changed',$id);
    }
    private static function browser_is_active_kit(int $id): bool {
        if($id<1)return false;
        // Elementor Core Kits Manager::OPTION_ACTIVE; WPML may filter the option.
        return (int)get_option('elementor_active_kit',0)===$id;
    }
    public static function browser_option_changed($option): void {
        // WordPress's generic post-commit option hooks also cover add/delete.
        if($option==='elementor_active_kit')self::queue_browser_recheck('runtime_changed',0);
    }
    // Read Elementor's registered condition definitions, never evaluate them in REST context.
    // An unresolved condition is evidence of incomplete scope, not an exclusion.
    public static function browser_elementor_condition_inventory(int $id,array $languages):array {
        $ids=[$id];$blockers=[];$documents=[];
        foreach($languages as $language=>$data){
            $translated=apply_filters('wpml_object_id',$id,'elementor_library',false,$language);
            if($translated)$ids[]=(int)$translated;
        }
        $ids=array_values(array_unique($ids));sort($ids,SORT_NUMERIC);
        $module_class='ElementorPro\\Modules\\ThemeBuilder\\Module';
        try {
            $module=class_exists($module_class)?$module_class::instance():null;
            $manager=$module&&is_callable([$module,'get_conditions_manager'])?$module->get_conditions_manager():null;
        }catch(Throwable $e){$module=null;$manager=null;}
        foreach($ids as $template_id){
            $post=get_post($template_id);
            if(!$post||$post->post_type!=='elementor_library'){
                $blockers[]='elementor_translation_document_unavailable:'.$template_id;continue;
            }
            $raw=get_post_meta($template_id,'_elementor_conditions',true);
            $entry=['id'=>$template_id,'status'=>$post->post_status,'type'=>get_post_meta($template_id,'_elementor_template_type',true),'raw'=>$raw,'location'=>null,'conditions'=>[]];
            if($raw!==''&&!is_array($raw)){
                $blockers[]='elementor_conditions_malformed:'.$template_id;
            }elseif(is_array($raw)&&$raw){
                try {
                    $document=$module&&is_callable([$module,'get_document'])?$module->get_document($template_id):null;
                    if(!$document||!$manager||!is_callable([$manager,'get_document_conditions'])||!is_callable([$manager,'get_condition'])||!is_callable([$document,'get_location']))
                        throw new RuntimeException('native_condition_api_unavailable');
                    $entry['location']=$document->get_location();
                    $parsed=$manager->get_document_conditions($document);
                    if(!is_string($entry['location'])||$entry['location']===''||!is_array($parsed)||count($parsed)!==count($raw))
                        throw new RuntimeException('native_condition_inventory_invalid');
                    $entry['conditions']=$parsed;
                    foreach($parsed as $rule){
                        if(!is_array($rule)||!in_array($rule['type']??null,['include','exclude'],true)||
                            !is_string($rule['name']??null)||$rule['name']===''||
                            !$manager->get_condition($rule['name'])||
                            (!empty($rule['sub_name'])&&(!is_string($rule['sub_name'])||!$manager->get_condition($rule['sub_name'])))){
                            $blockers[]='elementor_condition_unregistered_or_invalid:'.$template_id;
                        }
                    }
                }catch(Throwable $e){$blockers[]='elementor_native_condition_inventory_unavailable:'.$template_id;}
            }
            $documents[]=$entry;
        }
        return ['documents'=>$documents,'blockers'=>array_values(array_unique($blockers))];
    }
    public static function browser_term_changed($term_id,$term_taxonomy_id,$taxonomy) {
        if(is_string($taxonomy)&&taxonomy_exists($taxonomy)&&is_taxonomy_viewable($taxonomy))
            self::queue_browser_recheck('taxonomy_changed',0);
    }
    public static function browser_object_terms_changed($object_id,$terms,$tt_ids,$taxonomy,$append,$old_tt_ids) {
        if(!is_string($taxonomy)||!taxonomy_exists($taxonomy)||!is_taxonomy_viewable($taxonomy))return;
        $post=get_post((int)$object_id);
        if($post&&$post->post_status==='publish'&&is_post_type_viewable($post->post_type))
            self::queue_browser_recheck('taxonomy_relationship_changed',0);
    }
    public static function browser_upgrade_changed($upgrader,$extra) {
        if(in_array($extra['type']??'',['plugin','theme','core'],true))self::queue_browser_recheck('runtime_changed',0);
    }
    public static function queue_browser_recheck($reason='manual',$object_id=0,$resource_root=null,&$queued_generation=null) {
        $queued_generation=null;
        $reason=sanitize_key($reason);$object_id=absint($object_id);
        if(!$reason||($reason==='native_index_repaired'&&$object_id!==0))return false;
        // Internal JetEngine listings and filters are definition dependencies, not public pages.
        if($reason==='public_content_changed'&&$object_id>0){
            $post=get_post($object_id);
            if(!$post||$post->post_status!=='publish')return false;
            $type_object=get_post_type_object($post->post_type);
            $family=self::browser_definition_family($post->post_type);
            if($family!==''||!$type_object||empty($type_object->publicly_queryable)){
                if(!in_array($family,['listing','smart_filter'],true))return false;
                $resource_root=self::browser_resource_root($family,$object_id);
                if(!$resource_root)return false;
                $reason=$family.'_definition_changed';
                $object_id=0;
            }
        }
        // Each event has its own generation; an old worker cannot acknowledge a newer event.
        global $wpdb;$lock='mad4b_browser_queue_'.get_current_blog_id();
        if((int)$wpdb->get_var($wpdb->prepare('SELECT GET_LOCK(%s,2)',$lock))!==1)return false;
        try {
            $queue=(array)get_option(self::BROWSER_QUEUE,[]);
            // Retired template events cannot retain a stable object-specific scope.
            // Consolidate under the existing queue lock, without touching recovery jobs.
            $retired=false;
            foreach($queue as $pending_key=>$pending){
                if(!is_array($pending)||!in_array($pending['reason']??null,['template_changed','template_status_changed'],true))continue;
                $id=(int)($pending['object_id']??0);
                if($id>0&&get_post_status($id)!=='publish'){
                    unset($queue[$pending_key]);
                    $retired=true;
                }
            }
            if(in_array($reason,['template_changed','template_status_changed'],true)&&$object_id>0&&get_post_status($object_id)!=='publish'){
                $reason='sitewide_recheck';$object_id=0;
            }
            // Advance the generation so pre-retirement receipts cannot close the new scope.
            if($retired&&$reason!=='sitewide_recheck'){
                $queue['sitewide']=['reason'=>'sitewide_recheck','object_id'=>0,'generation'=>wp_generate_uuid4(),'requested_at'=>gmdate('c')];
            }
            if($reason==='sitewide_recheck'&&$object_id===0)unset($queue[hash('sha256','sitewide_recheck|0')]);
            $key=$reason==='sitewide_recheck'&&$object_id===0?'sitewide':hash('sha256',$reason.'|'.$object_id);
            $previous=$queue[$key]??null;
            $queue[$key]=['reason'=>$reason,'object_id'=>$object_id,'generation'=>wp_generate_uuid4(),'requested_at'=>gmdate('c')];
            if($reason==='native_index_repaired'){
                $queue[$key]['origin_pending']=true;
                // Preserve every outstanding dependency if a new repair
                // supersedes a generation. Never silently trim the scope.
                $old=$previous['cache_recovery']['dependencies']??[];
                if($resource_root!==null){
                    if(!current_user_can('manage_options')||!is_array($resource_root))return false;
                    $deps=self::index_recovery_dependencies(array_merge($old,$resource_root));
                    if($deps===null)return false;
                    $queue[$key]['cache_recovery']=['dependencies'=>$deps,'attempts'=>0,'next_retry_at'=>time(),'state'=>'pending'];
                }elseif($old){
                    // A caller without a fresh scope cannot supersede
                    // a previously qualified recovery.
                    return false;
                }
            }
            // These roots are diagnostic hints. Preserve broad legacy impact
            // inventory and never reinterpret a Query ID as a WordPress post.
            $families=['query_definition_changed'=>['query'],'listing_definition_changed'=>['listing','component'],'smart_filter_definition_changed'=>['smart_filter']];
            if($object_id===0&&isset($families[$reason])){
                $roots=[];
                $unknown=is_array($previous)&&(!isset($previous['resource_roots'])||!empty($previous['resource_roots_partial']));
                foreach(array_merge((array)($previous['resource_roots']??[]),[$resource_root]) as $root){
                    if(!is_string($root)||!preg_match('/^([a-z_]+):([1-9][0-9]*)$/D',$root,$m)
                        ||!in_array($m[1],$families[$reason],true)||(string)(int)$m[2]!==$m[2]){$unknown=true;continue;}
                    $roots[$root]=true;
                }
                $roots=array_keys($roots);sort($roots,SORT_STRING);
                // Limit advisory metadata only; the full recheck is unchanged.
                if(count($roots)>200){$roots=array_slice($roots,0,200);$unknown=true;}
                $queue[$key]['resource_roots']=$roots;
                $queue[$key]['resource_roots_partial']=$unknown;
                $queue[$key]['resource_scope_verified']=false;
            }

            // Retain a site-wide invalidation rather than silently dropping work on overflow.
            if(count($queue)>500){
                $pending=array_filter($queue,static fn($row)=>($row['reason']??null)==='native_index_repaired');
                $queue=['sitewide'=>['reason'=>'sitewide_recheck','object_id'=>0,'generation'=>wp_generate_uuid4(),'requested_at'=>gmdate('c')]]+$pending;
            }
            update_option(self::BROWSER_QUEUE,$queue,false);
            $ok=(array)get_option(self::BROWSER_QUEUE,[])===$queue;
            if($ok)$queued_generation=$queue[$key]['generation']??null;
            return $ok;
        }finally{$wpdb->get_var($wpdb->prepare('SELECT RELEASE_LOCK(%s)',$lock));}
    }
}
