<?php
/**
 * MAD4B Content Readiness & Alerts.
 * Site-neutral issue registry for existing WordPress content owners.
 * No writes on GET or plugin bootstrap; no automatic external notifications.
 */
defined('ABSPATH') || exit;
require_once __DIR__.'/class-mad4b-scp-readiness-workflow-options.php';
require_once __DIR__.'/class-mad4b-scp-content-completeness.php';
require_once __DIR__.'/class-mad4b-scp-geo-quality.php';
require_once __DIR__.'/class-mad4b-scp-locale-experience-alerts.php';
require_once __DIR__.'/class-mad4b-scp-brand-experience-quality.php';
require_once __DIR__.'/class-mad4b-scp-presentation-integrity.php';
require_once __DIR__.'/class-mad4b-scp-browser-context-coverage.php';
require_once __DIR__.'/class-mad4b-scp-native-render-binding.php';
require_once __DIR__.'/class-mad4b-scp-native-query-consumers.php';
require_once __DIR__.'/trait-mad4b-scp-content-readiness-scanning.php';
require_once __DIR__.'/trait-mad4b-scp-content-readiness-reconciliation.php';

final class MAD4B_SCP_Content_Readiness_Alerts {
    use MAD4B_SCP_Content_Readiness_Scanning_Trait;
    use MAD4B_SCP_Content_Readiness_Reconciliation_Trait;
    const VERSION = '1.0.0';
    const PAGE = 'mad4b-content-readiness-alerts';
    const STORE = 'mad4b_content_readiness_issues_v1';
    const RESOLVED_ARCHIVE = 'mad4b_content_readiness_resolved_archive_v1';
    const POLICY = 'mad4b_content_readiness_rules_v1';
    const AUDIT = 'mad4b_content_readiness_audit_v1';
    const MAX_POSTS = 3000;
    // Preserve the deployed shared ledger capacity; resolved history remains archive-backed.
    const MAX_ISSUES = 6000;

    public static function boot() {
        MAD4B_SCP_Admin_Route_Registry::schedule_submenu(array(__CLASS__, 'menu'));
        add_action('admin_post_mad4b_readiness_scan', array(__CLASS__, 'handle_scan'));
        add_action('admin_post_mad4b_readiness_board_sync', array(__CLASS__, 'handle_board_sync'));
        add_action('admin_post_mad4b_readiness_batch_sync', array(__CLASS__, 'handle_batch_sync'));
        add_action('admin_post_mad4b_readiness_save_rules', array(__CLASS__, 'handle_save_rules'));
        add_action('admin_post_mad4b_readiness_export', array(__CLASS__, 'handle_export'));
        add_action('admin_bar_menu', array(__CLASS__, 'admin_bar'), 95);
        add_action('rest_api_init', array(__CLASS__, 'register_rest_routes'));
        add_action('wp',array(__CLASS__,'browser_register_frontend_locations'),100);
        add_action('wp',[MAD4B_SCP_Native_Render_Binding::class,'register'],100);
        add_action('wp',[MAD4B_SCP_Native_Query_Consumers::class,'register'],100);
        add_action('jet-engine/listings/ajax/load-more',[MAD4B_SCP_Native_Query_Consumers::class,'register_load_more'],PHP_INT_MAX);
        add_action('jet-smart-filters/render/ajax/before',[MAD4B_SCP_Native_Query_Consumers::class,'register_filter_render'],PHP_INT_MAX,4);
        add_action('wp_footer',array(__CLASS__,'browser_emit_frontend_locations'),PHP_INT_MAX);
        add_action('wp_footer',array(__CLASS__,'browser_emit_response_freshness'),PHP_INT_MAX);
        add_action('admin_notices', array(__CLASS__, 'admin_notice'));
        add_action('save_post',array(__CLASS__,'browser_post_changed'),100,3);
        // Direct native metadata writes need not fire save_post. Exclude generated
        // CSS/cache metadata, otherwise regeneration itself would create a new alert.
        add_action('added_post_meta',array(__CLASS__,'browser_elementor_meta_changed'),100,4);
        add_action('updated_post_meta',array(__CLASS__,'browser_elementor_meta_changed'),100,4);
        add_action('deleted_post_meta',array(__CLASS__,'browser_elementor_meta_changed'),100,4);
        add_action('transition_post_status',array(__CLASS__,'browser_post_status_changed'),100,3);
        add_action('jet-engine/query-builder/after-query-update',array(__CLASS__,'browser_query_definition_changed'),100,1);
        add_filter('rest_request_after_callbacks',array(__CLASS__,'browser_query_delete_response'),100,3);
        foreach(['added_post_meta','updated_post_meta','deleted_post_meta'] as $hook)
            add_action($hook,array(__CLASS__,'browser_resource_meta_changed'),100,4);

        // Elementor saves Theme Builder rules through document metadata, independently of save_post.
        foreach(['added_post_meta','updated_post_meta','deleted_post_meta'] as $hook)
            add_action($hook,array(__CLASS__,'browser_template_meta_changed'),100,4);
        // Active kit changes invalidate every responsive plan and page receipt.
        add_action('updated_option',array(__CLASS__,'browser_option_changed'),100,1);
        add_action('added_option',array(__CLASS__,'browser_option_changed'),100,1);
        add_action('deleted_option',array(__CLASS__,'browser_option_changed'),100,1);
        // Taxonomy archives and term relationships can change without save_post.
        add_action('created_term',array(__CLASS__,'browser_term_changed'),100,3);
        add_action('edited_term',array(__CLASS__,'browser_term_changed'),100,3);
        add_action('delete_term',array(__CLASS__,'browser_term_changed'),100,3);
        add_action('set_object_terms',array(__CLASS__,'browser_object_terms_changed'),100,6);
        add_action('upgrader_process_complete',array(__CLASS__,'browser_upgrade_changed'),100,2);
        add_action('mad4b_browser_recheck_requested',array(__CLASS__,'queue_browser_recheck'),10,2);
        add_action('mad4b_native_index_cache_retry',[self::class,'retry_index_cache_cron'],10,1);
        add_action('mad4b_native_index_cache_watchdog',[self::class,'index_cache_watchdog']);
        add_action('init',[self::class,'ensure_index_cache_recovery_schedule'],35);
        MAD4B_SCP_Readiness_Workflow_Options::boot();
        MAD4B_SCP_Content_Completeness::boot();
        MAD4B_SCP_Native_Presentation_Adapters::register();
        MAD4B_SCP_Native_Index_Calculation::register();
    }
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
    const BROWSER_QUEUE='mad4b_browser_recheck_queue_v1';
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
        // Each event has its own generation; an old worker cannot acknowledge a newer event.
        global $wpdb;$lock='mad4b_browser_queue_'.get_current_blog_id();
        if((int)$wpdb->get_var($wpdb->prepare('SELECT GET_LOCK(%s,2)',$lock))!==1)return false;
        try {
            $queue=(array)get_option(self::BROWSER_QUEUE,[]);
            $key=hash('sha256',$reason.'|'.$object_id);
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
    private static function index_recovery_dependencies(array $deps):?array {
        $set=[];
        foreach($deps as $dep){
            if(!is_string($dep)||strlen($dep)>190||
                !preg_match('/^(?:post|template|listing|query_id):[1-9][0-9]*$|^(?:query_pt|query_taxonomy):[a-z0-9_-]+$|^(?:term|query_tax):[a-z0-9_-]+:[1-9][0-9]*$/D',$dep))return null;
            $set[$dep]=true;
        }
        // Native cache owner uses this bound; no overflow/global purge.
        if(!$set||count($set)>160)return null;
        $keys=array_keys($set);sort($keys,SORT_STRING);return $keys;
    }

    /** Site policy may tune the retry interval; invalid policy values
     * retain conservative defaults. No environment-specific gate. */
    public static function index_cache_retry_policy():array {
        $raw=get_option(self::POLICY,[]);
        $raw=is_array($raw)?($raw['index_cache_recovery']??[]):[];
        $raw=is_array($raw)?$raw:[];
        $int=static fn($key,$default,$min,$max)=>is_int($raw[$key]??null)&&$raw[$key]>=$min&&$raw[$key]<=$max?$raw[$key]:$default;
        $base=$int('base_seconds',30,10,3600);
        $cap=max($base,$int('max_seconds',3600,30,86400));
        return ['base_seconds'=>$base,'max_seconds'=>$cap,'watchdog_seconds'=>$int('watchdog_seconds',300,30,3600)];
    }

    /** A separate native cron event recovers a missing single-event retry.
     * Ordinary public GET requests neither enqueue nor execute recovery. */
    public static function ensure_index_cache_recovery_schedule():bool {
        if(!current_user_can('manage_options')&&!(function_exists('wp_doing_cron')&&wp_doing_cron()))return false;
        $item=((array)get_option(self::BROWSER_QUEUE,[]))[hash('sha256','native_index_repaired|0')]??null;
        if(($item['origin_pending']??null)!==true||!is_string($item['generation']??null)||
            !is_array($item['cache_recovery']??null))return false;
        $policy=self::index_cache_retry_policy();
        $hook='mad4b_native_index_cache_watchdog';
        // Arm watchdog first, so a failed retry schedule remains recoverable.
        $watchdog=wp_next_scheduled($hook,[])!==false||
            wp_schedule_single_event(time()+$policy['watchdog_seconds'],$hook,[],true)===true||
            wp_next_scheduled($hook,[])!==false;
        $retry=self::schedule_index_cache_retry($item['generation']);
        return $watchdog&&$retry;
    }

    public static function index_cache_watchdog():void {
        if(!function_exists('wp_doing_cron')||!wp_doing_cron())return;
        self::ensure_index_cache_recovery_schedule();
    }

    /** Retain a verified post-repair scope in the existing recheck queue.
     * Cron receives only its generation, not arbitrary dependency inputs. */
    public static function schedule_index_cache_retry(string $generation):bool {
        if(!current_user_can('manage_options')&&!(function_exists('wp_doing_cron')&&wp_doing_cron()))return false;
        $item=((array)get_option(self::BROWSER_QUEUE,[]))[hash('sha256','native_index_repaired|0')]??null;
        $recovery=$item['cache_recovery']??null;
        if(($item['generation']??null)!==$generation||($item['origin_pending']??null)!==true||
            !is_array($recovery)||!is_int($recovery['next_retry_at']??null))return false;
        $args=[$generation];
        if(wp_next_scheduled('mad4b_native_index_cache_retry',$args)!==false)return true;
        $scheduled=wp_schedule_single_event(max(time()+1,$recovery['next_retry_at']),'mad4b_native_index_cache_retry',$args,true);
        return $scheduled===true||wp_next_scheduled('mad4b_native_index_cache_retry',$args)!==false;
    }

    public static function retry_index_cache_cron($generation):void {
        if(!is_string($generation)||!function_exists('wp_doing_cron')||!wp_doing_cron())return;
        self::retry_index_cache($generation);
    }

    /** Idempotent with respect to repaired content: only cache invalidation
     * is replayed. The native owner may increment an epoch again. */
    public static function retry_index_cache(string $generation):array {
        $result=['state'=>'NOT_ADMITTED','index_rewritten'=>false,'origin_barrier_recorded'=>false,'retry_scheduled'=>false,'closed'=>false];
        if(!current_user_can('manage_options')&&!(function_exists('wp_doing_cron')&&wp_doing_cron()))return $result;
        global $wpdb;
        $worker='mad4b_index_cache_retry_'.get_current_blog_id();$lock='mad4b_browser_queue_'.get_current_blog_id();
        if((int)$wpdb->get_var($wpdb->prepare('SELECT GET_LOCK(%s,0)',$worker))!==1)
            return array_replace($result,['state'=>'BUSY','retry_scheduled'=>self::schedule_index_cache_retry($generation)]);
        try{
            $key=hash('sha256','native_index_repaired|0');
            if((int)$wpdb->get_var($wpdb->prepare('SELECT GET_LOCK(%s,2)',$lock))!==1)
                return array_replace($result,['state'=>'QUEUE_BUSY','retry_scheduled'=>self::schedule_index_cache_retry($generation)]);
            try{
                $queue=(array)get_option(self::BROWSER_QUEUE,[]);$item=$queue[$key]??null;$recovery=$item['cache_recovery']??null;
                if(($item['generation']??null)!==$generation||($item['origin_pending']??null)!==true||!is_array($recovery))
                    return array_replace($result,['state'=>'SUPERSEDED_OR_UNAVAILABLE']);
                $deps=self::index_recovery_dependencies((array)($recovery['dependencies']??[]));
                if($deps===null||$deps!==$recovery['dependencies'])return array_replace($result,['state'=>'SCOPE_UNQUALIFIED']);
                if(($recovery['next_retry_at']??PHP_INT_MAX)>time())
                    return array_replace($result,['state'=>'NOT_DUE','retry_scheduled'=>self::schedule_index_cache_retry($generation)]);
                $attempt=min(1000000,(int)($recovery['attempts']??0)+1);
                // Persist the next opportunity before invoking the owner.
                $recovery['attempts']=$attempt;
                $policy=self::index_cache_retry_policy();
                $recovery['next_retry_at']=time()+min($policy['max_seconds'],$policy['base_seconds']*(2**min(16,$attempt-1)));
                $recovery['state']='attempting';
                $queue[$key]['cache_recovery']=$recovery;
                update_option(self::BROWSER_QUEUE,$queue,false);
                if((array)get_option(self::BROWSER_QUEUE,[])!==$queue)return array_replace($result,['state'=>'QUEUE_WRITE_FAILED']);
            }finally{$wpdb->get_var($wpdb->prepare('SELECT RELEASE_LOCK(%s)',$lock));}
            $result['retry_scheduled']=self::ensure_index_cache_recovery_schedule();
            $receipt=[];
            try{
                if(class_exists('MAD4B_Page_Dependency_Cache',false)&&MAD4B_Page_Dependency_Cache::ready())
                    $receipt=MAD4B_Page_Dependency_Cache::invalidate($deps,'native_index_repaired');
            }catch(Throwable $e){}
            $result['cache_receipt']=$receipt;
            $origin=$receipt['origin_purge']??[];
            if(($receipt['contract']??null)==='mad4b.page-dependency.invalidate.v1'&&empty($receipt['status'])&&
                self::record_index_origin_ack($generation,$origin)){
                $result['origin_barrier_recorded']=true;$result['state']='BROWSER_RECHECK_PENDING';
                return $result;
            }
            $result['state']='CACHE_RETRY_PENDING';
            return $result;
        }finally{$wpdb->get_var($wpdb->prepare('SELECT RELEASE_LOCK(%s)',$worker));}
    }

    /** Only the exact pending repair generation may accept its full
     * coordinator acknowledgment. The barrier is measured after the reply. */
    public static function record_index_origin_ack(string $generation,array $origin):bool {
        if((!current_user_can('manage_options')&&!(function_exists('wp_doing_cron')&&wp_doing_cron()))||$generation===''||
            ($origin['status']??null)!=='ok'||($origin['generation_acknowledged']??null)!==true||
            !is_int($origin['requested_paths']??null)||$origin['requested_paths']<1||
            ($origin['paths']??null)!==$origin['requested_paths']||($origin['versioned']??null)!==$origin['requested_paths'])return false;
        global $wpdb;$lock='mad4b_browser_queue_'.get_current_blog_id();
        if((int)$wpdb->get_var($wpdb->prepare('SELECT GET_LOCK(%s,2)',$lock))!==1)return false;
        try{
            $queue=(array)get_option(self::BROWSER_QUEUE,[]);$key=hash('sha256','native_index_repaired|0');
            $item=$queue[$key]??null;
            if(!is_array($item)||($item['generation']??null)!==$generation||($item['origin_pending']??null)!==true)return false;
            $item['origin_pending']=false;$item['origin_acknowledged_ms']=(int)floor(microtime(true)*1000);
            $item['origin_path_count']=$origin['requested_paths'];
            if(isset($item['cache_recovery']))$item['cache_recovery']['state']='origin_acknowledged';
            unset($item['observed_contexts'],$item['observed_pages']);
            $queue[$key]=$item;update_option(self::BROWSER_QUEUE,$queue,false);
            return (array)get_option(self::BROWSER_QUEUE,[])===$queue;
        }finally{$wpdb->get_var($wpdb->prepare('SELECT RELEASE_LOCK(%s)',$lock));}
    }

    public static function browser_index_response_fresh(array $input,array $item,?array $raw):bool {
        if(($item['origin_pending']??null)!==false||!is_int($item['origin_acknowledged_ms']??null)||
            ($input['recheck']['generation']??null)!==($item['generation']??null)||
            ($raw['available']??null)!==true||($raw['complete']??null)!==true)return false;
        $receipt=$raw['response_freshness']??null;
        $captured=is_string($input['captured_at']??null)?strtotime($input['captured_at']):false;
        $path=wp_parse_url($input['recheck']['page']??'',PHP_URL_PATH);
        return is_array($receipt)&&($receipt['receipt_bound']??null)===true&&
            is_string($path)&&hash_equals(hash('sha256',$path),$receipt['path_digest']??'')&&
            is_int($receipt['request_started_ms']??null)&&is_int($receipt['rendered_ms']??null)&&$captured!==false&&
            $receipt['request_started_ms']>$item['origin_acknowledged_ms']&&
            $receipt['rendered_ms']>=$receipt['request_started_ms']&&
            $receipt['rendered_ms']<($captured+1)*1000&&
            $captured*1000-$receipt['rendered_ms']<=300000;
    }

    // A receipt is successful only when every check belongs to the probed page,
    // all checks passed, and the browser emitted an explicit completion marker.
    private static function browser_page_checks_pass(array $input,string $url):bool {
        $checks=$input['checks']??null;
        if(!is_array($checks)||!$checks||!array_is_list($checks))return false;
        $complete=false;
        foreach($checks as $check){
            if(!is_array($check)||($check['page']??null)!==$url||($check['status']??null)!=='passed')return false;
            if(($check['channel']??null)==='observer'&&($check['kind']??null)==='page_probe_complete')$complete=true;
        }
        return $complete;
    }
    public static function browser_elementor_receipt_fresh(array $input,array $item,array $impact):bool {
        $r=$input['recheck']??null;
        $e=$input['elementor_evidence']??null;
        if(!is_array($r)||!is_array($e)||($e['contract']??null)!=='mad4b.elementor-location-evidence.v1')return false;
        if(!is_string($r['scope_digest']??null)||!is_string($impact['scope_digest']??null)||
            !hash_equals($impact['scope_digest'],$r['scope_digest'])||
            ($r['generation']??null)!==($item['generation']??null))return false;
        $rendered=is_string($e['rendered_at']??null)?strtotime($e['rendered_at']):false;
        $requested=is_string($item['requested_at']??null)?strtotime($item['requested_at']):false;
        $captured=is_string($input['captured_at']??null)?strtotime($input['captured_at']):false;
        if($rendered===false||$requested===false||$captured===false||
            $rendered<$requested||$rendered>$captured||$captured-$rendered>300)return false;
        $locations=$e['locations']??null;
        if(!is_array($locations)||!$locations)return false;
        // A receipt for an unrelated registered location cannot establish target coverage.
        foreach($impact['elementor_condition_inventory']['documents']??[] as $document){
            $required=$document['location']??null;
            if(is_string($required)&&$required!==''&&!array_key_exists($required,$locations))return false;
        }
        $valid_ids=static function($ids):bool{
            return is_array($ids)&&array_is_list($ids)&&!array_filter($ids,static fn($id)=>!is_int($id)||$id<=0)&&
                count($ids)===count(array_unique($ids,SORT_REGULAR));
        };
        foreach($locations as $location=>$row){
            if(!is_string($location)||!preg_match('/^[a-zA-Z0-9_-]{1,80}$/D',$location)||!is_array($row)||($row['complete']??null)!==true)return false;
            if(!$valid_ids($row['expected']??null)||!$valid_ids($row['printed']??null))return false;
            $expected=$row['expected'];$printed=$row['printed'];sort($expected,SORT_NUMERIC);sort($printed,SORT_NUMERIC);
            if($expected!==$printed)return false;
            $matched=false;
            foreach($input['checks']??[] as $check)
                if(($check['channel']??null)==='elementor'&&($check['kind']??null)==='elementor_location_template_parity'&&
                    ($check['component']??null)===$location&&($check['status']??null)==='passed')$matched=true;
            if(!$matched)return false;
        }
        return true;
    }
    private static function ack_browser_recheck(array $input,?array $validated_raw=null):bool {
        $r=$input['recheck'];if(!is_array($r)||!is_string($r['key']??null)||!is_string($r['generation']??null))return false;
        global $wpdb;$lock='mad4b_browser_queue_'.get_current_blog_id();
        if((int)$wpdb->get_var($wpdb->prepare('SELECT GET_LOCK(%s,2)',$lock))!==1)return false;
        try {
            $queue=(array)get_option(self::BROWSER_QUEUE,[]);$key=$r['key'];$item=$queue[$key]??null;
            if(!$item||($item['generation']??'')!==$r['generation'])return false;
            if(($item['reason']??'')==='native_index_repaired'&&
                (!self::repair_lease_receipt_matches($r,$item,time())||!self::browser_index_response_fresh($input,$item,$validated_raw)))return false;
            $captured=is_string($input['captured_at']??null)?strtotime($input['captured_at']):false;
            $requested=is_string($item['requested_at']??null)?strtotime($item['requested_at']):false;
            if($captured===false||$requested===false||$captured<$requested||$captured>time()+300)return false;
            if(($item['reason']??'')!=='public_content_changed'){
                $url=$r['page']??'';if(!is_string($url)||!$url)return false;
                // Only record local evidence progress; never close an unresolved impact scope.
                $impact=self::browser_impact_candidates((int)$item['object_id'],0,250);
                $plan=$impact['viewport_plan']??[];
                if(!is_string($impact['scope_digest']??null)||($r['scope_digest']??null)!==$impact['scope_digest'])return false;
                $device=MAD4B_SCP_Browser_Context_Coverage::receipt_device($input,$url,$plan);
                if($device===null)return false;
                $in_scope=in_array($url,$impact['pages'],true);
                $cursor=$impact['next_cursor']??null;
                while(!$in_scope&&$cursor!==null){
                    if(!is_int($cursor)||$cursor<=0||$cursor>=(int)$impact['total'])return false;
                    $batch=self::browser_impact_candidates((int)$item['object_id'],$cursor,250);
                    if($batch['scope_digest']!==$impact['scope_digest']||($batch['total']??null)!==$impact['total'])return false;
                    $in_scope=in_array($url,$batch['pages'],true);
                    $next=$batch['next_cursor']??null;
                    if($next!==null&&(!is_int($next)||$next<=$cursor))return false;
                    $cursor=$next;
                }
                if(!$in_scope)return false;
                $passed=($input['component_instances']['complete']??null)===true&&self::browser_page_checks_pass($input,$url)&&
                    (empty($impact['elementor_condition_inventory'])||self::browser_elementor_receipt_fresh($input,$item,$impact));
                $queue[$key]=MAD4B_SCP_Browser_Context_Coverage::record($item,$url,$device,$plan,$impact['scope_digest'],$input['captured_at'],$passed);
                $stored=$queue[$key]['observed_contexts'][MAD4B_SCP_Browser_Context_Coverage::key($url,$device)]??[];
                if(!$passed||($stored['captured_at']??null)!==$input['captured_at']||($stored['status']??null)!=='passed'){
                    update_option(self::BROWSER_QUEUE,$queue,false);return false;
                }
                if(MAD4B_SCP_Browser_Context_Coverage::page_covered($queue[$key]['observed_contexts']??[],$url,$plan,$requested))
                    $queue[$key]['observed_pages'][hash('sha256',$url)]=['page'=>$url,'captured_at'=>$input['captured_at']];
                if($impact['complete']){
                    $covered=$impact['total']>0;
                    for($offset=0;$offset<$impact['total'];$offset+=250){
                        $batch=$offset===0?$impact:self::browser_impact_candidates((int)$item['object_id'],$offset,250);
                        if($batch['scope_digest']!==$impact['scope_digest']||!$batch['complete']){$covered=false;break;}
                        foreach($batch['pages'] as $page){
                            if(!MAD4B_SCP_Browser_Context_Coverage::page_covered($queue[$key]['observed_contexts']??[],$page,$plan,$requested)){
                                $covered=false;break;
                            }
                        }
                        if(!$covered)break;
                    }
                    if($covered)unset($queue[$key]);
                }
                update_option(self::BROWSER_QUEUE,$queue,false);
                return (array)get_option(self::BROWSER_QUEUE,[])===$queue;
            }
            $url=get_permalink((int)$item['object_id']);
            // A page can be unpublished after the request was queued. Do not keep an
            // impossible page-specific receipt pending forever: require a fresh
            // site-wide inventory and browser verification instead.
            if(!$url||get_post_status((int)$item['object_id'])!=='publish'){
                unset($queue[$key]);
                $queue['sitewide']= ['reason'=>'sitewide_recheck','object_id'=>0,
                    'generation'=>wp_generate_uuid4(),'requested_at'=>gmdate('c')];
                update_option(self::BROWSER_QUEUE,$queue,false);
                return false;
            }
            // A page-specific request needs a completed page probe, not a missing/empty audit.
            $plan=MAD4B_SCP_Browser_Context_Coverage::native_plan();
            $scope=MAD4B_SCP_Browser_Context_Coverage::page_scope($url,$plan);
            if(($r['scope_digest']??null)!==$scope)return false;
            $device=MAD4B_SCP_Browser_Context_Coverage::receipt_device($input,$url,$plan);
            if($device===null)return false;
            $passed=($input['component_instances']['complete']??null)===true&&self::browser_page_checks_pass($input,$url);
            $queue[$key]=MAD4B_SCP_Browser_Context_Coverage::record($item,$url,$device,$plan,$scope,$input['captured_at'],$passed);
            $stored=$queue[$key]['observed_contexts'][MAD4B_SCP_Browser_Context_Coverage::key($url,$device)]??[];
            $passed=$passed&&($stored['captured_at']??null)===$input['captured_at']&&($stored['status']??null)==='passed';
            if($passed&&MAD4B_SCP_Browser_Context_Coverage::page_covered($queue[$key]['observed_contexts']??[],$url,$plan,$requested))
                unset($queue[$key]);
            update_option(self::BROWSER_QUEUE,$queue,false);
            return $passed&&(array)get_option(self::BROWSER_QUEUE,[])===$queue;
        }finally{$wpdb->get_var($wpdb->prepare('SELECT RELEASE_LOCK(%s)',$lock));}
    }
    private static function browser_active_languages() {
        return has_filter('wpml_object_id')!==false?apply_filters('wpml_active_languages',null,['skip_missing'=>0]):[];
    }
    /** A bounded, deterministic inventory of public URLs. Never imply completeness from a partial page. */
    public static function browser_impact_candidates($id, $cursor=0, $limit=100):array {
        if(!current_user_can('manage_options'))return ['pages'=>[],'complete'=>false,'blockers'=>['permission_denied']];
        $id=absint($id);$cursor=max(0,(int)$cursor);$limit=max(1,min(250,(int)$limit));
        // One immutable inventory per template in this PHP request. Cursor reads and
        // acknowledgement checks must not rescan the whole database repeatedly.
        // Never persist this across requests: published content may change meanwhile.
        static $request_snapshots=[];
        if(isset($request_snapshots[$id])){
            $snapshot=$request_snapshots[$id];$total=$snapshot['total'];
            $snapshot['pages']=array_slice($snapshot['all_pages'],$cursor,$limit);
            unset($snapshot['all_pages']);
            $snapshot['cursor']=$cursor;
            $snapshot['next_cursor']=$cursor+$limit<$total?$cursor+$limit:null;
            return $snapshot;
        }
        $urls=[];$blockers=[];$nodes=[];$conditions=[];$elementor_inventory=[];$dependency_snapshot=null;
        $viewport_plan=MAD4B_SCP_Browser_Context_Coverage::native_plan();
        if(!$viewport_plan['complete'])$blockers[]='native_viewport_plan_unavailable';
        $add=static function($url)use(&$urls){if(is_string($url)&&$url!=='')$urls[$url]=$url;};
        $add(home_url('/'));
        // Resolve WPML languages once per inventory, not once for every post and term.
        // A missing language registry must not silently certify translated coverage.
        $wpml_enabled=has_filter('wpml_object_id')!==false;
        $languages=self::browser_active_languages();
        if($wpml_enabled&&(!is_array($languages)||!$languages))$blockers[]='wpml_language_inventory_unavailable';
        if(!is_array($languages))$languages=[];
        // Resolve each language homepage explicitly; active_languages['url']
        // refers to the current request and is not necessarily the homepage.
        foreach($languages as $language_code=>$language){
            if(!is_string($language_code)||$language_code===''){
                $blockers[]='wpml_language_code_invalid';
                continue;
            }
            $language_home=apply_filters('wpml_permalink',home_url('/'),$language_code,true);
            if(!is_string($language_home)||$language_home===''){
                $blockers[]='wpml_language_home_unavailable:'.sanitize_key($language_code);
                continue;
            }
            $add($language_home);
        }
        $types=get_post_types(['public'=>true],'objects');
        foreach($types as $type){
            if(!is_post_type_viewable($type))continue;
            if(!empty($type->has_archive)){
                $archive_link=get_post_type_archive_link($type->name);
                if(!is_string($archive_link)||$archive_link==='')$blockers[]='public_archive_link_resolution_failed:'.$type->name;
                else $add($archive_link);
            }
            // Enumerate every published public object in deterministic, bounded SQL pages.
            $last_post_id=0;
            do{
                // Keyset pagination avoids increasingly expensive OFFSET scans on large sites.
                // Query the canonical posts table without language filtering; WPML URLs
                // are expanded explicitly below.
                global $wpdb;
                $posts=$wpdb->get_col($wpdb->prepare(
                    "SELECT ID FROM {$wpdb->posts} WHERE post_type = %s AND post_status = 'publish' AND ID > %d ORDER BY ID ASC LIMIT 250",
                    $type->name,$last_post_id
                ));
                if(!is_array($posts)||$wpdb->last_error){$blockers[]='public_content_inventory_failed:'.$type->name;break;}
                if($posts&&((int)reset($posts)<=$last_post_id||(int)end($posts)<=$last_post_id)){$blockers[]='public_content_inventory_nonprogress:'.$type->name;break;}
                if($posts)$last_post_id=(int)end($posts);
                foreach($posts as $post_id){
                    $permalink=get_permalink($post_id);
                    if(!is_string($permalink)||$permalink==='')$blockers[]='public_permalink_resolution_failed:'.$type->name;
                    else $add($permalink);
                    if($wpml_enabled)foreach($languages as $lang=>$data){
                        $translated=apply_filters('wpml_object_id',$post_id,$type->name,false,$lang);
                        if(!$translated)continue;
                        if(get_post_status((int)$translated)!=='publish')continue;
                        $translated_permalink=get_permalink((int)$translated);
                        if(!is_string($translated_permalink)||$translated_permalink==='')$blockers[]='public_translation_permalink_failed:'.$type->name;
                        else $add($translated_permalink);
                    }
                }
            }while(count($posts)===250);
        }
        foreach(get_taxonomies(['public'=>true],'objects') as $taxonomy){
            // A public taxonomy may still be non-viewable at runtime. Only
            // enumerate taxonomies whose archives WordPress can expose.
            if(!is_taxonomy_viewable($taxonomy))continue;
            $last_term_id=0;
            do{
                // Term IDs are globally monotonic; avoid OFFSET-based term scans.
                // Restrict the SQL to the registered taxonomy, then resolve the
                // public term object through WordPress for link and WPML handling.
                global $wpdb;
                $term_ids=$wpdb->get_col($wpdb->prepare(
                    "SELECT t.term_id FROM {$wpdb->terms} t INNER JOIN {$wpdb->term_taxonomy} tt ON tt.term_id = t.term_id WHERE tt.taxonomy = %s AND t.term_id > %d ORDER BY t.term_id ASC LIMIT 250",
                    $taxonomy->name,$last_term_id
                ));
                if(!is_array($term_ids)||$wpdb->last_error){$blockers[]='taxonomy_inventory_failed:'.$taxonomy->name;break;}
                $terms=[];
                foreach($term_ids as $term_id){
                    $term=get_term((int)$term_id,$taxonomy->name);
                    if(is_wp_error($term)||!$term){$blockers[]='taxonomy_term_resolution_failed:'.$taxonomy->name;break;}
                    $terms[]=$term;
                }
                if(count($terms)!==count($term_ids))break;
                if($terms&&((int)reset($terms)->term_id<=$last_term_id||(int)end($terms)->term_id<=$last_term_id)){$blockers[]='taxonomy_inventory_nonprogress:'.$taxonomy->name;break;}
                if($terms)$last_term_id=(int)end($terms)->term_id;
                foreach($terms as $term){
                    $link=get_term_link($term);
                    if(is_wp_error($link)||!is_string($link)||$link==='')$blockers[]='taxonomy_link_resolution_failed:'.$taxonomy->name;
                    else $add($link);
                    if($wpml_enabled)foreach($languages as $lang=>$data){
                        $translated=apply_filters('wpml_object_id',$term->term_id,$taxonomy->name,false,$lang);
                        if(!$translated)continue;
                        $translated_term=get_term((int)$translated,$taxonomy->name);
                        if(is_wp_error($translated_term)||!$translated_term){
                            $blockers[]='taxonomy_translation_resolution_failed:'.$taxonomy->name;
                            continue;
                        }
                        $translated_link=get_term_link($translated_term);
                        if(is_wp_error($translated_link)||!is_string($translated_link)||$translated_link==='')$blockers[]='taxonomy_translation_link_failed:'.$taxonomy->name;
                        else $add($translated_link);
                    }
                }
            }while(count($term_ids)===250);
        }
        if($id){
            $conditions=get_post_meta($id,'_elementor_conditions',true);
            if(!is_array($conditions))$conditions=[];
            if(class_exists('MAD4B_SCP_Resource_Dependencies')){
                $graph=MAD4B_SCP_Resource_Dependencies::inspect(['root'=>'elementor_template:'.$id]);
                if(is_wp_error($graph)||!is_array($graph))$blockers[]='dependency_graph_unavailable';
                else {
                    $nodes=(array)($graph['dependent_nodes']??[]);
                    $dependency_snapshot=$graph['snapshot_sha256']??null;
                    if(!is_string($dependency_snapshot)||!preg_match('/^[a-f0-9]{64}$/D',$dependency_snapshot)){
                        $dependency_snapshot=null;$blockers[]='dependency_snapshot_unavailable';
                    }
                    sort($nodes,SORT_STRING);
                }
            }else $blockers[]='dependency_graph_unavailable';
            foreach($nodes as $node)if(is_string($node)&&preg_match('/^(?:elementor_template|page|post|elementor_document|wordpress_post):([0-9]+)$/D',$node,$m)){
                $post=get_post((int)$m[1]);
                if(!$post||$post->post_status!=='publish'||!is_post_type_viewable($post->post_type))continue;
                $dependent_permalink=get_permalink($post);
                if(!is_string($dependent_permalink)||$dependent_permalink==='')$blockers[]='dependency_permalink_resolution_failed:'.$post->post_type;
                else $add($dependent_permalink);
            }
            // Theme Builder display conditions apply to Elementor templates,
            // not to ordinary posts referenced by a taxonomy/status recheck.
            // Never claim exhaustive Elementor scope without runtime evaluation.
            $impact_post=get_post($id);
            if(!$impact_post)$blockers[]='impact_object_unavailable';
            elseif($impact_post->post_type==='elementor_library'){
                $elementor_inventory=self::browser_elementor_condition_inventory($id,$languages);
                $blockers=array_merge($blockers,$elementor_inventory['blockers']);
                // Native rule discovery is not proof of front-end evaluation or rendering.
                $blockers[]='elementor_display_conditions_not_verified';
            }
        }
        foreach((array)get_option(MAD4B_SCP_Locale_Experience_Alerts::BROWSER_OPTION,[]) as $row)$add($row['page']??null);
        $trusted_origins=MAD4B_SCP_Locale_Experience_Alerts::trusted_browser_origins();$rejected_urls=0;
        $urls=array_values(array_filter($urls,static function($url)use($trusted_origins,&$rejected_urls){
            $u=wp_parse_url($url);
            $origin=MAD4B_SCP_Locale_Experience_Alerts::browser_origin($url);
            $allowed=is_array($u)&&$origin!==''&&in_array($origin,$trusted_origins,true)&&!isset($u['fragment'])&&!isset($u['query']);
            if(!$allowed)$rejected_urls++;
            return $allowed;
        }));
        if($rejected_urls)$blockers[]='public_url_scope_rejected:'.$rejected_urls;
        sort($urls,SORT_STRING);$total=count($urls);$pages=array_slice($urls,$cursor,$limit);
        $snapshot=['all_pages'=>$urls,'total'=>$total,
            'trusted_origins'=>$trusted_origins,'inventory_complete'=>!$blockers,'complete'=>!$blockers,'blockers'=>$blockers,'dependent_nodes'=>$nodes,'elementor_conditions'=>$conditions,'elementor_condition_inventory'=>$elementor_inventory,'dependency_snapshot'=>$dependency_snapshot,'viewport_plan'=>$viewport_plan,
            // The snapshot identity must change when the template's rules or dependency graph changes,
            // even if the resulting public URLs happen to remain identical.
            'scope_digest'=>hash('sha256',wp_json_encode(['urls'=>$urls,'conditions'=>$conditions,'nodes'=>$nodes,'blockers'=>$blockers,'trusted_origins'=>$trusted_origins,'elementor_condition_inventory'=>$elementor_inventory,'dependency_snapshot'=>$dependency_snapshot,'viewport_plan'=>$viewport_plan]))];
        $request_snapshots[$id]=$snapshot;
        unset($snapshot['all_pages']);
        return array_merge($snapshot,['pages'=>$pages,'cursor'=>$cursor,'next_cursor'=>$cursor+$limit<$total?$cursor+$limit:null]);
    }
    /** Priority suggestions only: simple stored Include rules identify
     * candidate content types, not native display-condition resolution. */
    /** Advisory priority expansion using the native translation identity.
     * Missing mappings never shrink the full browser verification inventory. */
    public static function browser_priority_template_variants(array $ids,?array $language_inventory=null):array {
        $variants=[];$valid=static function(int $id):bool {
            $post=get_post($id);
            return $post&&$post->post_type==='elementor_library'&&$post->post_status==='publish'&&$post->post_password==='';
        };
        foreach($ids as $id)if(is_int($id)&&$id>0&&$valid($id))$variants[$id]=$id;
        if(!$variants||has_filter('wpml_object_id')===false)return array_values($variants);
        try {
            $languages=$language_inventory??self::browser_active_languages();
            if(!is_array($languages))return array_values($variants);
            foreach(array_values($variants) as $id){
                $details=apply_filters('wpml_element_language_details',null,['element_id'=>$id,'element_type'=>'post_elementor_library']);
                if(!is_object($details)||empty($details->language_code)||empty($details->trid))continue;
                $type=get_post_meta($id,'_elementor_template_type',true);
                if(!is_string($type)||$type==='')continue;
                foreach($languages as $language=>$unused){
                    if(!is_string($language)||$language==='')continue;
                    $raw=apply_filters('wpml_object_id',$id,'elementor_library',false,$language);
                    if((!is_string($raw)&&!is_int($raw))||!preg_match('/^[1-9][0-9]*$/D',(string)$raw)||(string)(int)$raw!==(string)$raw)continue;
                    $target=(int)$raw;
                    if(isset($variants[$target])||!$valid($target)||get_post_meta($target,'_elementor_template_type',true)!==$type)continue;
                    $translated=apply_filters('wpml_element_language_details',null,['element_id'=>$target,'element_type'=>'post_elementor_library']);
                    if(!is_object($translated)||($translated->language_code??null)!==$language||
                       (string)($translated->trid??'')!==(string)$details->trid)continue;
                    $variants[$target]=$target;
                }
            }
        }catch(Throwable $e){/* Preserve known positive hints on provider failure. */}
        sort($variants,SORT_NUMERIC);return array_values($variants);
    }
    private static function browser_resource_priority(array $roots,array $observations,array $languages):array {
        $types=[];$templates=[];$observedTemplates=[];
        foreach($roots as $root)foreach(($observations[$root]['consumers']??[]) as $consumer){
            if(($consumer['family']??null)!=='elementor_template'||
                !preg_match('/^elementor_template:([1-9][0-9]*)$/D',$consumer['node']??'',$m))continue;
            $id=(int)$m[1];$doc=get_post($id);
            if(!$doc||$doc->post_type!=='elementor_library'||$doc->post_status!=='publish'||$doc->post_password!=='')continue;
            $observedTemplates[$id]=$id;
            $rules=get_post_meta($id,'_elementor_conditions',true);
            if(!is_array($rules))continue;
            foreach($rules as $rule){
                if(!is_string($rule)||!preg_match('~^include/singular/([a-z0-9_-]+)$~D',$rule,$match))continue;
                $type=get_post_type_object($match[1]);
                if($type&&!empty($type->public)&&is_post_type_viewable($type)){
                    $types[$match[1]]=true;$templates[$id]=$id;
                }
            }
        }
        $types=array_keys($types);sort($types,SORT_STRING);sort($templates,SORT_NUMERIC);
        $pages=[];
        if($types){
            $posts=get_posts(['post_type'=>$types,'post_status'=>'publish','has_password'=>false,
                'fields'=>'ids','posts_per_page'=>100,'orderby'=>'ID','order'=>'ASC',
                'suppress_filters'=>true,'no_found_rows'=>true]);
            foreach((array)$posts as $id){
                $url=get_permalink((int)$id);
                if(is_string($url)&&$url!=='')$pages[$url]=$url;
            }
        }
        $observedVariants=self::browser_priority_template_variants(array_values($observedTemplates),$languages);
        $observedPages=MAD4B_SCP_Locale_Experience_Alerts::observed_document_pages($observedVariants);
        return ['priority_pages'=>array_values(array_unique(array_merge($observedPages,array_values($pages)))),
            'observed_priority_pages'=>$observedPages,'observed_priority_template_ids'=>$observedVariants,'priority_template_ids'=>array_values($templates),
            'priority_post_types'=>$types,'priority_only'=>true,'priority_scope_verified'=>false];
    }
    /** Dispatch progress is scheduling metadata, not browser evidence. */
    public static function repair_dispatch_cursor(array $input,array $item,array $impact):?array {
        $keys=['key','generation','scope_digest','viewport_digest','page','viewport','page_index','expected_revision'];
        if(array_diff(array_keys($input),$keys)||count($input)!==count($keys)||
            ($input['key']??null)!==hash('sha256','native_index_repaired|0')||
            ($item['reason']??null)!=='native_index_repaired'||($item['origin_pending']??null)!==false||
            !is_string($input['generation']??null)||$input['generation']!==($item['generation']??null)||
            !is_string($input['scope_digest']??null)||!preg_match('/^[a-f0-9]{64}$/D',$input['scope_digest'])||
            ($impact['scope_digest']??null)!==$input['scope_digest']||
            !is_int($input['page_index']??null)||$input['page_index']<0||
            !is_int($impact['cursor']??null)||!is_int($impact['total']??null)||$input['page_index']>=$impact['total']||
            !is_int($input['expected_revision']??null)||$input['expected_revision']<0)return null;
        $offset=$input['page_index']-$impact['cursor'];
        if($offset<0||!is_string($input['page']??null)||($impact['pages'][$offset]??null)!==$input['page'])return null;
        $plan=$impact['viewport_plan']??[];
        if(($plan['complete']??null)!==true||($input['viewport_digest']??null)!==($plan['digest']??null)||
            !is_array($input['viewport']??null))return null;
        $view=array_search($input['viewport'],$plan['viewports'],true);
        if($view===false)return null;
        $revision=$item['dispatch_cursor']['revision']??0;
        if(!is_int($revision)||$revision!==$input['expected_revision']||$revision>=PHP_INT_MAX-1)return null;
        return ['contract'=>'mad4b.repair-dispatch-cursor.v1','revision'=>$revision+1,
            'scope_digest'=>$input['scope_digest'],'viewport_digest'=>$plan['digest'],
            'page_index'=>$input['page_index'],'viewport_index'=>$view,'recorded_at'=>gmdate('c')];
    }

    public static function repair_lease_policy():array {
        $raw=get_option(self::POLICY,[]);
        $raw=is_array($raw)?($raw['index_cache_recovery']??[]):[];
        $raw=is_array($raw)?$raw:[];
        $seconds=$raw['browser_lease_seconds']??900;
        if(!is_int($seconds)||$seconds<60||$seconds>900)$seconds=900;
        $heartbeat=$raw['browser_heartbeat_seconds']??30;
        if(!is_int($heartbeat)||$heartbeat<10||$heartbeat>300)$heartbeat=30;
        return ['lease_seconds'=>$seconds,'heartbeat_seconds'=>min($heartbeat,intdiv($seconds,3))];
    }

    public static function record_repair_dispatch(array $input):array {
        $denied=['contract'=>'mad4b.repair-dispatch-cursor.v1','persisted'=>false,'certifies_behavior'=>false];
        if(!current_user_can('manage_options')||!is_int($input['page_index']??null)||$input['page_index']<0)return $denied;
        global $wpdb;$lock='mad4b_browser_queue_'.get_current_blog_id();
        if((int)$wpdb->get_var($wpdb->prepare('SELECT GET_LOCK(%s,2)',$lock))!==1)return $denied;
        try{
            $queue=(array)get_option(self::BROWSER_QUEUE,[]);$key=hash('sha256','native_index_repaired|0');
            $item=$queue[$key]??null;
            if(!is_array($item)||($item['generation']??null)!==($input['generation']??null)||($item['origin_pending']??null)!==false)return $denied;
            $impact=self::browser_impact_candidates(0,intdiv($input['page_index'],250)*250,250);
            if(self::repair_lease_active($item,time()))return $denied+['state'=>'lease_busy'];
            $cursor=self::repair_dispatch_cursor($input,$item,$impact);
            if($cursor===null)return $denied;
            $token=bin2hex(random_bytes(32));
            $now=time();$policy=self::repair_lease_policy();$expires=$now+$policy['lease_seconds'];
            $queue[$key]['dispatch_cursor']=$cursor;
            $queue[$key]['dispatch_lease']=['revision'=>$cursor['revision'],'token_sha256'=>hash('sha256',$token),
                'expires_at'=>$expires,'page_sha256'=>hash('sha256',$input['page']),
                'device'=>MAD4B_SCP_Browser_Context_Coverage::device($input['viewport']),
                'scope_digest'=>$cursor['scope_digest'],'viewport_digest'=>$cursor['viewport_digest']];
            update_option(self::BROWSER_QUEUE,$queue,false);
            if((array)get_option(self::BROWSER_QUEUE,[])!==$queue)return $denied;
            return array_replace($denied,['persisted'=>true,'cursor'=>$cursor,
                'lease'=>['contract'=>'mad4b.repair-dispatch-lease.v1','token'=>$token,'expires_at'=>$expires,'server_now'=>$now,'heartbeat_seconds'=>$policy['heartbeat_seconds']]]);
        }finally{$wpdb->get_var($wpdb->prepare('SELECT RELEASE_LOCK(%s)',$lock));}
    }

    public static function repair_lease_active(array $item,int $now):bool {
        $lease=$item['dispatch_lease']??null;
        return is_array($lease)&&is_int($lease['expires_at']??null)&&$lease['expires_at']>$now;
    }
    private static function repair_lease_identity(array $input,array $item,int $now):bool {
        $lease=$item['dispatch_lease']??[];
        return self::repair_lease_active($item,$now)&&($item['origin_pending']??null)===false&&
            ($input['generation']??null)===($item['generation']??null)&&
            is_int($input['dispatch_revision']??null)&&$input['dispatch_revision']===($lease['revision']??null)&&
            is_string($input['dispatch_token']??null)&&preg_match('/^[a-f0-9]{64}$/D',$input['dispatch_token'])&&
            is_string($lease['token_sha256']??null)&&hash_equals($lease['token_sha256'],hash('sha256',$input['dispatch_token']));
    }
    public static function repair_lease_receipt_matches(array $input,array $item,int $now):bool {
        if(!self::repair_lease_identity($input,$item,$now))return false;
        $lease=$item['dispatch_lease'];
        $view=$input['viewport']??null;
        return is_string($input['page']??null)&&hash_equals($lease['page_sha256'],hash('sha256',$input['page']))&&
            is_array($view)&&is_int($view['width']??null)&&is_int($view['height']??null)&&
            MAD4B_SCP_Browser_Context_Coverage::device($view)===$lease['device']&&
            ($input['scope_digest']??null)===$lease['scope_digest']&&($input['viewport_digest']??null)===$lease['viewport_digest'];
    }
    public static function renew_repair_dispatch(array $input):array {
        $result=['contract'=>'mad4b.repair-dispatch-lease.v1','renewed'=>false,'certifies_behavior'=>false];
        if(!current_user_can('manage_options')||array_diff(array_keys($input),['generation','dispatch_revision','dispatch_token']))return $result;
        global $wpdb;$lock='mad4b_browser_queue_'.get_current_blog_id();
        if((int)$wpdb->get_var($wpdb->prepare('SELECT GET_LOCK(%s,2)',$lock))!==1)return $result;
        try{
            $queue=(array)get_option(self::BROWSER_QUEUE,[]);$key=hash('sha256','native_index_repaired|0');$item=$queue[$key]??null;
            $now=time();
            if(!is_array($item)||!self::repair_lease_identity($input,$item,$now))return $result;
            $policy=self::repair_lease_policy();
            $expires=$now+$policy['lease_seconds'];
            $queue[$key]['dispatch_lease']['expires_at']=$expires;
            update_option(self::BROWSER_QUEUE,$queue,false);
            if((array)get_option(self::BROWSER_QUEUE,[])!==$queue)return $result;
            return array_replace($result,['renewed'=>true,'revision'=>$input['dispatch_revision'],
                'server_now'=>$now,'expires_at'=>$expires,'heartbeat_seconds'=>$policy['heartbeat_seconds']]);
        }finally{$wpdb->get_var($wpdb->prepare('SELECT RELEASE_LOCK(%s)',$lock));}
    }

    public static function release_repair_dispatch(array $input):array {
        $result=['contract'=>'mad4b.repair-dispatch-lease.v1','released'=>false,'certifies_behavior'=>false];
        if(!current_user_can('manage_options')||array_diff(array_keys($input),['generation','dispatch_revision','dispatch_token']))return $result;
        global $wpdb;$lock='mad4b_browser_queue_'.get_current_blog_id();
        if((int)$wpdb->get_var($wpdb->prepare('SELECT GET_LOCK(%s,2)',$lock))!==1)return $result;
        try{
            $queue=(array)get_option(self::BROWSER_QUEUE,[]);$key=hash('sha256','native_index_repaired|0');$item=$queue[$key]??null;
            if(!is_array($item)||!self::repair_lease_identity($input,$item,time()))return $result;
            unset($queue[$key]['dispatch_lease']);update_option(self::BROWSER_QUEUE,$queue,false);
            $result['released']=(array)get_option(self::BROWSER_QUEUE,[])===$queue;
            return $result;
        }finally{$wpdb->get_var($wpdb->prepare('SELECT RELEASE_LOCK(%s)',$lock));}
    }

    public static function browser_queue_status() {
        $plan=MAD4B_SCP_Browser_Context_Coverage::native_plan();
        $requests=(array)get_option(self::BROWSER_QUEUE,[]);
        foreach($requests as &$item){
            if(isset($item['dispatch_lease']))unset($item['dispatch_lease']['token_sha256']);
            if(($item['reason']??'')==='public_content_changed'&&get_post_status((int)$item['object_id'])==='publish'){
                $item['page']=get_permalink((int)$item['object_id']);
                if(is_string($item['page'])&&$item['page']!=='')$item['page_scope_digest']=MAD4B_SCP_Browser_Context_Coverage::page_scope($item['page'],$plan);
            }
        }unset($item);
        // One graph scan for the queue; no graph is needed on ordinary page events.
        $roots=[];
        foreach($requests as $item)foreach((array)($item['resource_roots']??[]) as $root)
            if(is_string($root))$roots[$root]=true;
        if($roots&&current_user_can('manage_options')&&class_exists('MAD4B_SCP_Resource_Dependencies')){
            try {
                $graph=MAD4B_SCP_Resource_Dependencies::inspect_resource_roots(array_keys($roots));
                if(is_array($graph)&&is_array($graph['roots']??null)){
                    $languages=self::browser_active_languages();
                    if(!is_array($languages))$languages=[];
                    foreach($requests as &$item){
                        if(empty($item['resource_roots']))continue;
                        $item+=self::browser_resource_priority((array)$item['resource_roots'],$graph['roots'],$languages);
                    }
                    unset($item);
                }
            }catch(\Throwable $error){
                // Priority discovery failure must not suppress normal coverage.
            }
        }
        return ['contract'=>'mad4b.browser-recheck-queue.v1','repair_dispatch_contract'=>'mad4b.repair-dispatch-cursor.v1','repair_lease_contract'=>'mad4b.repair-dispatch-lease.v1','repair_heartbeat_contract'=>'mad4b.repair-dispatch-lease.v1','trusted_origins'=>MAD4B_SCP_Locale_Experience_Alerts::trusted_browser_origins(),'viewport_plan'=>$plan,'requests'=>$requests];
    }
    public static function summary($issues=null) {
        $issues=is_array($issues)?$issues:(array)get_option(self::STORE,array());
        // Summarize the current ledger only. Resolved archive history has
        // a separate lifecycle; it is not included in these counters.
        $summary=array('open'=>0,'critical'=>0,'high'=>0,'medium'=>0,'low'=>0,
            'unclassified'=>0,'invalid_records'=>0,'resolved'=>0,'board_linked'=>0);
        foreach($issues as $issue) {
            if(!is_array($issue)){$summary['invalid_records']++;continue;}
            if(($issue['status']??'')==='resolved'){$summary['resolved']++;continue;}
            $summary['open']++;
            $priority=$issue['severity']??null;
            if(is_string($priority)&&in_array($priority,array('critical','high','medium','low'),true))
                $summary[$priority]++;
            else $summary['unclassified']++;
            if(!empty($issue['board_task_id']))$summary['board_linked']++;
        }
        return $summary;
    }
    /** Read endpoints plus local-client-only, governed task synchronization. */
    public static function register_rest_routes() {
        $namespace='mad4b-content-readiness/v1';
        register_rest_route($namespace, '/browser-impact', array(
            'methods'=>'GET',
            'permission_callback'=>static fn()=>current_user_can('manage_options'),
            'callback'=>static fn($request)=>self::browser_impact_candidates($request->get_param('object_id'),$request->get_param('cursor'),$request->get_param('limit')),
            'args'=>['object_id'=>['type'=>'integer','required'=>true],'cursor'=>['type'=>'integer','default'=>0],'limit'=>['type'=>'integer','default'=>100]],
        ));
        register_rest_route($namespace, '/browser-rechecks', array(
            'methods'=>'GET',
            'permission_callback'=>static fn()=>current_user_can('manage_options'),
            'callback'=>array(__CLASS__,'browser_queue_status'),
        ));
        register_rest_route($namespace, '/browser-repair-renew', array(
            'methods'=>'POST',
            'permission_callback'=>static fn()=>current_user_can('manage_options'),
            'callback'=>static function($request){
                $input=$request->get_json_params();
                return self::renew_repair_dispatch(is_array($input)?$input:[]);
            },
        ));
        register_rest_route($namespace, '/browser-repair-release', array(
            'methods'=>'POST',
            'permission_callback'=>static fn()=>current_user_can('manage_options'),
            'callback'=>static function($request){
                $input=$request->get_json_params();
                return self::release_repair_dispatch(is_array($input)?$input:[]);
            },
        ));
        register_rest_route($namespace, '/browser-repair-dispatch', array(
            'methods'=>'POST',
            'permission_callback'=>static fn()=>current_user_can('manage_options'),
            'callback'=>static function($request){
                $input=$request->get_json_params();
                return self::record_repair_dispatch(is_array($input)?$input:[]);
            },
        ));
        register_rest_route($namespace, '/browser-observations', array(
            'methods'=>'POST',
            'permission_callback'=>static fn()=>current_user_can('manage_options'),
            'callback'=>static fn($request)=>self::ingest_browser_observations($request->get_json_params()),
        ));
        register_rest_route($namespace, '/browser-observations', array(
            'methods'=>'GET',
            'permission_callback'=>array(__CLASS__,'rest_permission'),
            'callback'=>static fn()=>MAD4B_SCP_Locale_Experience_Alerts::browser_discover(),
        ));
        register_rest_route($namespace, '/summary', array(
            'methods' => 'GET',
            'callback' => array(__CLASS__, 'rest_summary'),
            'permission_callback' => array(__CLASS__, 'rest_permission'),
        ));
        register_rest_route($namespace, '/issues', array(
            'methods' => 'GET',
            'callback' => array(__CLASS__, 'rest_issues'),
            'permission_callback' => array(__CLASS__, 'rest_permission'),
            'args'=>array(
                'source'=>array('type'=>'string','required'=>false),
                'language'=>array('type'=>'string','required'=>false),
                'assignment'=>array('type'=>'string','required'=>false,
                    'enum'=>array('all','linked','unassigned','content_job','board')),
            ),
        ));
        // Only real, authenticated local-client credentials may write.
        register_rest_route($namespace, '/sync-one', array(
            'methods'=>'POST',
            'callback'=>array(__CLASS__,'rest_sync_one'),
            'permission_callback'=>array(__CLASS__,'rest_local_client_write_permission'),
            'args'=>array('issue_id'=>array('required'=>true,'type'=>'string')),
        ));
        register_rest_route($namespace, '/sync-batch', array(
            'methods'=>'POST',
            'callback'=>array(__CLASS__,'rest_sync_batch'),
            'permission_callback'=>array(__CLASS__,'rest_local_client_write_permission'),
        ));
    }
    public static function rest_permission() {
        return current_user_can('edit_others_posts');
    }
    public static function rest_local_client_write_permission() {
        if(!current_user_can('manage_options') || !class_exists('MAD4B_SCP_Local_Client')
           || !MAD4B_SCP_Local_Client::bound()
           || !class_exists('MAD4B_SCP_Identity_Context')
           || !class_exists('MAD4B_SCP_Policy'))return false;
        $identity=MAD4B_SCP_Identity_Context::current();
        if(is_wp_error($identity)||empty($identity['authenticated'])
           ||($identity['subject_type']??'')!=='wp_app_password'
           ||($identity['auth_method']??'')!=='wp_application_password'
           ||(int)($identity['wp_user_id']??0)!==get_current_user_id())return false;
        return MAD4B_SCP_Policy::can_mutate();
    }
    public static function rest_sync_one($request) {
        $id=strtolower(trim((string)$request->get_param('issue_id')));
        if(!preg_match('/^[a-f0-9]{64}$/D',$id))
            return new WP_Error('mad4b_readiness_invalid_issue','Exact source issue fingerprint required.',array('status'=>400));
        $res=self::sync_board($id);
        return is_wp_error($res)?$res:rest_ensure_response(array(
            'contract'=>'mad4b.content-readiness.sync.v1','issue_id'=>$id,
            'status'=>$res['status']??'unknown','task_id'=>absint($res['task_id']??0)));
    }
    public static function rest_sync_batch($request) {
        $res=self::batch_sync();
        return is_wp_error($res)?$res:rest_ensure_response(array(
            'contract'=>'mad4b.content-readiness.batch-sync.v1','result'=>$res));
    }
    public static function rest_summary($request) {
        $rows=(array)get_option(self::STORE,array());
        $audit=(array)get_option(self::AUDIT,array());
        $last=null;
        for($i=count($audit)-1;$i>=0;$i--) {
            if (($audit[$i]['event']??'')==='scan') {
                $last=$audit[$i]['at']??null;break;
            }
        }
        return rest_ensure_response(array(
            'contract'=>'mad4b.content-readiness.summary.v1',
            'counts'=>self::summary($rows),
            'last_reconciled_at'=>$last,
            'snapshot_count'=>count($rows),
            // Verified browser control is QA evidence, never an Issue/Task.
            'media_verification'=>class_exists('MAD4B_Listing_Media_Diagnostics',false)
                ? MAD4B_Listing_Media_Diagnostics::verification_evidence() : null,
            'media_verification_history'=>class_exists('MAD4B_Listing_Media_Diagnostics',false)
                ? MAD4B_Listing_Media_Diagnostics::verification_history_summary() : null,
            'media_incident_outbox'=>class_exists('MAD4B_Media_Incident_Bridge',false)
                ? MAD4B_Media_Incident_Bridge::summary() : null,
            'read_only'=>true,
        ));
    }
    private static function priority_compare($a,$b) {
        $sa=(($a['status']??'open')==='resolved')?1:0;
        $sb=(($b['status']??'open')==='resolved')?1:0;
        if($sa!==$sb)return $sa<=>$sb;
        $priority=array('critical'=>0,'high'=>1,'medium'=>2,'low'=>3);
        $pa=$priority[$a['severity']??'low']??4;
        $pb=$priority[$b['severity']??'low']??4;
        if($pa!==$pb)return $pa<=>$pb;
        if (($a['source']??'')==='mad4b-home-translation' || ($b['source']??'')==='mad4b-home-translation') {
            $ap=(int)($a['priority']??0); $bp=(int)($b['priority']??0);
            if($ap!==$bp)return $bp<=>$ap;
        }
        // Among equally severe issues, prioritize verified WPML term
        // translation work before ordinary SEO housekeeping.
        $ar=(str_starts_with((string)($a['code']??''),'dfsb_wpml_') ? 0 : 1);
        $br=(str_starts_with((string)($b['code']??''),'dfsb_wpml_') ? 0 : 1);
        if($ar!==$br)return $ar<=>$br;
        $ap=max(0,min(100,(int)($a['priority']??0)));
        $bp=max(0,min(100,(int)($b['priority']??0)));
        // Dynamic verified public-surface impact overrides only ordering INSIDE
        // the existing severity/taxonomy tier. Never rewrites provider priority.
        $impactA=apply_filters('mad4b/content_readiness/impact_score',null,$a);
        $impactB=apply_filters('mad4b/content_readiness/impact_score',null,$b);
        if(is_int($impactA) && is_int($impactB) && $impactA!==$impactB)
            return $impactB<=>$impactA;
        if(is_int($impactA) && !is_int($impactB))return -1;
        if(!is_int($impactA) && is_int($impactB))return 1;
        if($ap!==$bp)return $bp<=>$ap;
        return strcmp($b['last_seen']??'',$a['last_seen']??'');
    }
    public static function rest_issues($request) {
        $page=max(1,absint($request->get_param('page')??1));
        $per_page=max(1,min(100,absint($request->get_param('per_page')??25)));
        $status=sanitize_key((string)($request->get_param('status')??'open'));
        if(!in_array($status,array('open','resolved','all'),true))$status='open';
        $severity=sanitize_key((string)($request->get_param('severity')??''));
        $type=sanitize_key((string)($request->get_param('post_type')??''));
        $code=sanitize_key((string)($request->get_param('code')??''));
        $source=sanitize_key((string)($request->get_param('source')??''));
        $languageRaw=(string)($request->get_param('language')??'');
        $language=strtolower(trim($languageRaw));
        // Deny invalid input before sanitization can silently turn a malformed
        // or injected language into an unfiltered site-wide request.
        if($language!=='' && !preg_match('/^[a-z]{2}$/D',$language))
            return new WP_Error('mad4b_readiness_locale_filter_invalid',
                'Use an exact two-letter language.',array('status'=>400));
        $assignment=sanitize_key((string)($request->get_param('assignment')??'all'));
        if(!in_array($assignment,array('all','linked','unassigned','content_job','board'),true))
            return new WP_Error('mad4b_readiness_assignment_filter_invalid',
                'Unsupported assignment filter.',array('status'=>400));
        $result=array();
        foreach((array)get_option(self::STORE,array()) as $row) {
            if(!is_array($row))continue;
            $state=(($row['status']??'open')==='resolved')?'resolved':'open';
            if($status!=='all' && $state!==$status)continue;
            if($severity && ($row['severity']??'')!==$severity)continue;
            if($type && ($row['post_type']??'')!==$type)continue;
            if($code && ($row['code']??'')!==$code)continue;
            $sourceValue=sanitize_key((string)($row['source']??'native'));
            if($source && $sourceValue!==$source)continue;
            $issueLanguage=sanitize_key((string)($row['content_job_request']['language']??''));
            if(!$issueLanguage && preg_match('/_([a-z]{2})$/D',(string)($row['code']??''),$m))
                $issueLanguage=$m[1];
            if($language && $issueLanguage!==$language)continue;
            $hasJob=!empty($row['content_job_id']);
            $hasBoard=!empty($row['board_task_id']);
            if(($assignment==='linked' && !$hasJob && !$hasBoard)
                ||($assignment==='unassigned' && ($hasJob||$hasBoard))
                ||($assignment==='content_job' && !$hasJob)
                ||($assignment==='board' && !$hasBoard))continue;
            $e=(array)($row['source_evidence']??array());
            $result[]=array(
                'issue_id'=>(string)($row['id']??''),
                'post_type'=>(string)($row['post_type']??''),
                'object_id'=>absint($row['object_id']??0),
                'code'=>(string)($row['code']??''),
                'severity'=>(string)($row['severity']??'medium'),
                'priority'=>max(0,min(100,absint($row['priority']??0))),
                'source'=>$sourceValue,
                'language'=>$issueLanguage?:null,
                'content_job_id'=>$hasJob?sanitize_text_field((string)$row['content_job_id']):null,
                'locale_evidence'=>($row['source']??'')==='mad4b-locale-experience'
                    ?(array)($row['source_evidence']??array()):null,
                'content_job_request'=>($row['source']??'')==='mad4b-locale-experience'
                    ?(array)($row['content_job_request']??array()):null,
                'label'=>(string)($row['label']??''),
                'status'=>$state,
                'first_seen'=>$row['first_seen']??null,
                'last_seen'=>$row['last_seen']??null,
                'resolved_at'=>$row['resolved_at']??null,
                'board_task_id'=>absint($row['board_task_id']??0)?:null,
                'gttd_checklist'=>($row['source']??'')==='mad4b-google-ttd-pricing' ?(array)($e['checklist']??[]):null,
                'source_evidence'=>$e?array(
                    'taxonomy'=>sanitize_key((string)($e['taxonomy']??'')),
                    'term_id'=>absint($e['term_id']??0),
                    'level'=>sanitize_key((string)($e['level']??'')),
                ):null,
            );
        }
        usort($result,array(__CLASS__,'priority_compare'));
        $total=count($result);
        return rest_ensure_response(array(
            'contract'=>'mad4b.content-readiness.issues.v1',
            'read_only'=>true,'total'=>$total,'page'=>$page,
            'per_page'=>$per_page,'pages'=>(int)ceil($total/$per_page),
            'items'=>array_slice($result,($page-1)*$per_page,$per_page),
        ));
    }

    public static function menu() {
        MAD4B_SCP_Admin_Route_Registry::register(self::PAGE,'manage_options');
        add_submenu_page('mad4b-control-plane','Content Readiness & Alerts',
            'Content Readiness','manage_options',self::PAGE,array(__CLASS__,'render'));
    }
    public static function admin_bar($bar) {
        if (!is_admin_bar_showing() || !current_user_can('manage_options'))return;
        $counts=self::summary();if(!$counts['open'])return;
        $bar->add_node(array('id'=>'mad4b-content-alerts','title'=>'Content Alerts: '.(int)$counts['open'],
            'href'=>admin_url('admin.php?page='.self::PAGE)));
    }
    public static function admin_notice() {
        if (!current_user_can('edit_others_posts') || get_current_screen() === null) return;
        if (get_current_screen()->id !== 'dashboard') return;
        $workflow=MAD4B_SCP_Readiness_Workflow_Options::settings();
        if(empty($workflow['dashboard_alerts']))return;
        $counts=self::summary();
        if(!$counts['critical']&&!$counts['high'])return;
        $link=esc_url(admin_url('admin.php?page='.self::PAGE));
        echo '<div class="notice notice-warning"><p><strong>Content Readiness:</strong> '.
            (int)$counts['critical'].' Critical / '.(int)$counts['high'].
            ' High issues. <a href="'.$link.'">Review and assign</a></p></div>';
    }
    /** Export currently observed issues for a human source-data repair queue. */
    public static function handle_export() {
        if (!current_user_can('edit_others_posts')) wp_die('Forbidden',403);
        check_admin_referer('mad4b_readiness_export');
        $status=sanitize_key((string)wp_unslash($_GET['readiness_status']??'open'));
        if (!in_array($status,array('open','resolved','all'),true)) $status='open';
        $severity=sanitize_key((string)wp_unslash($_GET['readiness_severity']??'all'));
        if (!in_array($severity,array('all','critical','high','medium','low'),true)) $severity='all';
        $rows=array_values(array_filter((array)get_option(self::STORE,array()),
            static function($row)use($status,$severity){
                if(!is_array($row))return false;
                $state=(($row['status']??'open')==='resolved')?'resolved':'open';
                return ($status==='all'||$state===$status)
                    && ($severity==='all'||($row['severity']??'medium')===$severity);
            }));
        usort($rows,array(__CLASS__,'priority_compare'));
        nocache_headers();
        header('Content-Type: text/csv; charset=utf-8');
        header('Content-Disposition: attachment; filename="mad4b-content-readiness-'.gmdate('Ymd').'.csv"');
        $output=fopen('php://output','w');
        fputcsv($output,array('issue_id','severity','status','post_type','post_id','content_title','code',
            'source_taxonomy','source_term_id','source_level','description','edit_url','last_seen'),',','"','');
        foreach($rows as $row){
            $e=(array)($row['source_evidence']??array());
            $id=absint($row['object_id']??0);
            // Reuse the same native review target as the dashboard and board task.
            $url=self::issue_review_url($row,true);
            $values=array($row['id']??'',$row['severity']??'',$row['status']??'',
                $row['post_type']??'',$id,($id?html_entity_decode(wp_strip_all_tags(get_the_title($id)),ENT_QUOTES,'UTF-8'):''),$row['code']??'',$e['taxonomy']??'',
                absint($e['term_id']??0),$e['level']??'',$row['label']??'',
                $url,$row['last_seen']??'');
            // Prevent spreadsheet formula execution in exported source labels.
            $values=array_map(static function($v){
                $v=(string)$v;
                return preg_match('/^[=+@\-\t\r]/',$v)?"'".$v:$v;
            },$values);
            fputcsv($output,$values,',','"','');
        }
        fclose($output);
        exit;
    }
    public static function handle_scan() {
        if(!current_user_can('manage_options'))wp_die('Forbidden',403);
        check_admin_referer('mad4b_readiness_scan');
        $result=self::reconcile(self::discover());
        set_transient('mad4b_readiness_result_'.get_current_user_id(),
            is_wp_error($result)?$result->get_error_code():$result,120);
        wp_safe_redirect(admin_url('admin.php?page='.self::PAGE));exit;
    }
    public static function handle_save_rules() {
        if(!current_user_can('manage_options'))wp_die('Forbidden',403);
        check_admin_referer('mad4b_readiness_rules');
        $names=['origin_fields','origin_source_fields','origin_source_taxonomies','location_taxonomies','media_fields','owner_fields','end_date_fields','stop_sale_fields'];
        $settings=array();
        $types=explode(',',(string)wp_unslash($_POST['post_types']??''));
        $settings['post_types']=array_slice(array_values(array_filter(array_map('sanitize_key',$types))),0,24);
        foreach($names as $key) {
            $settings[$key]=array();
            $pairs=explode(',',(string)wp_unslash($_POST[$key]??''));
            foreach($pairs as $pair) {
                $parts=explode(':',trim($pair),2);
                if(count($parts)===2){$t=sanitize_key($parts[0]);$v=sanitize_key($parts[1]);if($t&&$v)$settings[$key][$t]=$v;}
            }
        }
        $settings['invalid_origin_levels']=array_values(array_filter(array_map('sanitize_key',explode(',',(string)wp_unslash($_POST['invalid_origin_levels']??'')))));
        $settings['board_id']=absint($_POST['board_id']??0);
        $settings['stage_id']=absint($_POST['stage_id']??0);
        $settings['assignee_id']=absint($_POST['assignee_id']??0);
        $settings['media_reuse_threshold']=max(0,min(100,absint($_POST['media_reuse_threshold']??0)));
        $settings['form_id']=absint($_POST['form_id']??0);
        $settings['form_unread_days']=max(1,min(90,absint($_POST['form_unread_days']??7)));
        $settings['geo_quality_enabled']=isset($_POST['geo_quality_enabled']);
        $settings['scheduled_scan_enabled']=isset($_POST['scheduled_scan_enabled']);
        $settings['scheduled_scan_interval_minutes']=max(15,min(1440,absint($_POST['scheduled_scan_interval_minutes']??60)));
        $settings['check_wpml']=isset($_POST['check_wpml']);
        $settings['check_cron']=isset($_POST['check_cron']);
        $settings['cron_max_age_seconds']=86400;
        update_option(self::POLICY,$settings,false);
        self::audit('rule_update',array('post_types'=>$settings['post_types']));
        wp_safe_redirect(admin_url('admin.php?page='.self::PAGE));exit;
    }
    /** Browser-only intake; serialize observations and shared ledger under the existing lock. */
    public static function ingest_browser_observations($input) {
        if(!current_user_can('manage_options'))return new WP_Error('browser_observation_permission_denied');
        global $wpdb;$lock='mad4b_wpml_url_jobs_'.get_current_blog_id();
        if((int)$wpdb->get_var($wpdb->prepare('SELECT GET_LOCK(%s,0)',$lock))!==1)return new WP_Error('browser_observation_ledger_busy');
        try {
            $ajax_snapshot=null;
            if(is_array($input)&&array_key_exists('ajax_lifecycle',$input)){
                $ajax_snapshot=MAD4B_SCP_Presentation_Browser_Evidence_V1::normalize_ajax_observation($input);
                if($ajax_snapshot===null)return new WP_Error('ajax_observation_invalid');
            }
            $component_snapshot=null;
            if(is_array($input)&&array_key_exists('component_instances',$input)){
                $component_snapshot=MAD4B_SCP_Presentation_Browser_Evidence_V1::normalize_component_observation($input);
                if($component_snapshot===null)return new WP_Error('component_observation_invalid');
            }
            $receipt=MAD4B_SCP_Locale_Experience_Alerts::import_browser_observations($input);
            if(is_wp_error($receipt))return $receipt;
            if($ajax_snapshot!==null){
                if(!MAD4B_SCP_Presentation_Browser_Evidence_V1::store_ajax_observation($ajax_snapshot))
                    return new WP_Error('ajax_observation_readback_failed');
                $receipt['ajax_observation_readback']=true;
            }
            if($component_snapshot!==null){
                if(!MAD4B_SCP_Presentation_Browser_Evidence_V1::store_component_observation($component_snapshot))
                    return new WP_Error('component_observation_readback_failed');
                $receipt['component_observation_readback']=true;
            }
            $old=(array)get_option(self::STORE,[]);$new=$old;$now=gmdate('c');
            $archive=(array)get_option(self::RESOLVED_ARCHIVE,[]);$seen=[];$resolved=0;
            foreach(MAD4B_SCP_Locale_Experience_Alerts::browser_discover()['issues'] as $row){
                $key=$row['id'];$before=$old[$key]??$archive[$key]??[];
                if($before&&($before['source']??'')!=='mad4b-browser-experience')return new WP_Error('browser_observation_scope_collision');
                $seen[$key]=true;
                $new[$key]=array_merge($before,$row,['status'=>($before['status']??'')==='resolved'?'open':($before['status']??'open'),'first_seen'=>$before['first_seen']??$now,'last_seen'=>$now,'resolved_at'=>null,'reopens'=>(int)($before['reopens']??0)+(($before['status']??'')==='resolved'?1:0)]);
            }
            foreach($new as $key=>$row){
                if(($row['source']??'')!=='mad4b-browser-experience'||isset($seen[$key])||($row['status']??'')==='resolved')continue;
                if(!MAD4B_SCP_Locale_Experience_Alerts::browser_can_resolve($row))continue;
                $new[$key]['status']='resolved';$new[$key]['resolved_at']=$now;$resolved++;
            }
            if(count($new)>self::MAX_ISSUES)return new WP_Error('browser_observation_ledger_capacity');
            if($new!==$old)update_option(self::STORE,$new,false);
            if((array)get_option(self::STORE,[])!==$new)return new WP_Error('browser_observation_ledger_readback_failed');
            self::audit('browser_observation_reconcile',['current'=>count($seen),'resolved'=>$resolved]);
            $result=array_merge($receipt,['ledger_reconciled'=>true,'active_findings'=>count($seen),'resolved'=>$resolved]);
            if(isset($input['elementor_document_observation'])){
                $result['document_observation']=MAD4B_SCP_Locale_Experience_Alerts::store_document_observation($input);
            }

            if(isset($input['recheck'])){
                $ack_input=$input;
                $raw_source=$component_snapshot['raw_html']??null;
                if(is_array($raw_source)&&(!$raw_source['complete']||
                    (isset($raw_source['location_alignment'])&&
                    !in_array($raw_source['location_alignment']['status'],['passed','not_applicable'],true))||
                    (isset($input['elementor_evidence'])&&empty($raw_source['location_alignment']['receipt_bound']))))
                    $ack_input['component_instances']['complete']=false;
                $render_decisions=$raw_source['render_decisions']??null;
                if(is_array($render_decisions)&&(in_array($render_decisions['state'],['UNRESOLVED','PARTIAL'],true)||
                    ($render_decisions['source_count_comparison']['different']??0)>0||
                    ($render_decisions['source_count_comparison']['unresolved']??0)>0))
                    $ack_input['component_instances']['complete']=false;
                $source_alignment=$raw_source['component_alignment']??null;
                if(is_array($source_alignment)&&(($source_alignment['summary']['stale']??0)>0||
                    ($source_alignment['summary']['unresolved']??0)>0||!empty($source_alignment['truncated'])))
                    $ack_input['component_instances']['complete']=false;
                // A stale native marker must invalidate that viewport's receipt;
                // preserve diagnostic ingestion without claiming current coverage.
                foreach($component_snapshot['instances']??[] as $row)
                    if(is_array($row['native_binding']??null)&&($row['native_binding']['state']??null)!=='current_definition_matched'){
                        $ack_input['component_instances']['complete']=false;break;
                    }
                $filters=$component_snapshot['filter_providers']??null;
                if(is_array($filters)&&(!$filters['complete']||!in_array($filters['status'],['passed','not_applicable'],true)))
                    $ack_input['component_instances']['complete']=false;
                $filter_indexer=$component_snapshot['filter_indexer']??null;
                if(is_array($filter_indexer)&&(!$filter_indexer['complete']||
                    !in_array($filter_indexer['status'],['passed','not_applicable'],true)))
                    $ack_input['component_instances']['complete']=false;
                $filter_indexer_rules=$component_snapshot['filter_indexer_rules']??null;
                if(is_array($filter_indexer_rules)&&(!$filter_indexer_rules['complete']||
                    !in_array($filter_indexer_rules['status'],['passed','not_applicable'],true)||
                    ($filter_indexer_rules['filters']>0&&($filter_indexer_rules['effect_status']??null)!=='passed')))
                    $ack_input['component_instances']['complete']=false;
                $filter_hierarchy=$component_snapshot['filter_hierarchy']??null;
                if(is_array($filter_hierarchy)&&(!$filter_hierarchy['complete']||
                    !in_array($filter_hierarchy['status'],['passed','not_applicable'],true)||
                    (($filter_hierarchy['events']['updates']??0)>0&&
                        (($filter_hierarchy['response_status']??null)!=='passed'||($filter_hierarchy['parent_status']??null)!=='passed'))))
                    $ack_input['component_instances']['complete']=false;
                $filter_events=$component_snapshot['filter_events']??null;
                if(is_array($filter_events)&&(!$filter_events['complete']||!in_array($filter_events['status'],['passed','not_observed'],true)||
                    ($filter_events['completed']>0&&(($filter_events['dom_status']??null)!=='passed'||
                        !in_array($filter_events['listing_status']??null,['passed','not_applicable'],true)||
                        ($filter_events['generation_status']??null)!=='passed'||
                        (isset($filter_events['semantic_coverage_status'])&&!in_array($filter_events['semantic_coverage_status'],['passed','not_applicable'],true))))))
                    $ack_input['component_instances']['complete']=false;
                if(is_array($filter_events)&&isset($filter_events['policy_coverage_status'])&&
                    !in_array($filter_events['policy_coverage_status'],['passed','not_applicable','not_observed'],true))
                    $ack_input['component_instances']['complete']=false;
                $direct=$component_snapshot['direct_listing_transport']??null;
                if(is_array($direct)&&(!$direct['complete']||!in_array($direct['generation_status'],['passed','not_observed'],true)||
                    !in_array($direct['coverage_status'],['passed','not_observed'],true)||
                    !in_array($direct['policy_coverage_status']??'not_observed',['passed','not_observed'],true)))
                    $ack_input['component_instances']['complete']=false;
                $listing=$component_snapshot['listing_results']??null;
                if(is_array($listing)){
                    $lazy=$listing['lazy']??null;
                    if(($listing['complete']??false)!==true||!is_array($lazy)||!$lazy['complete']||$lazy['pending']>0)
                        $ack_input['component_instances']['complete']=false;
                    foreach($listing['groups'] as $group)
                        if($group['status']!=='passed'||($group['identity_status']??null)!=='passed'||
                            !in_array($group['pagination_status']??null,['passed','not_applicable'],true)||
                            (isset($group['semantic']['selector_status'])&&$group['semantic']['selector_status']!=='passed')||
                            (isset($group['semantic']['delta_status'])&&$group['semantic']['delta_status']!=='passed')){
                            $ack_input['component_instances']['complete']=false;break;
                        }
                }
                $result['recheck_acknowledged']=self::ack_browser_recheck($ack_input,$raw_source);
                $key=is_array($input['recheck'])?($input['recheck']['key']??null):null;
                $generation=is_array($input['recheck'])?($input['recheck']['generation']??null):null;
                $queue=(array)get_option(self::BROWSER_QUEUE,[]);
                $result['recheck_closed']=$result['recheck_acknowledged']&&is_string($key)&&is_string($generation)&&!isset($queue[$key]);
            }
            return $result;
        }finally{$wpdb->get_var($wpdb->prepare('SELECT RELEASE_LOCK(%s)',$lock));}
    }
    /** Provider-scoped reconciliation: never resolves another source or an unexamined Tour. */
    public static function reconcile_rate_plan(array $rows,array $covered,string $scope) {
        if(!class_exists('MAD4B_Lifecycle_Access')||!MAD4B_Lifecycle_Access::can('commerce_manage_pricing'))return new WP_Error('rate_plan_alert_permission_denied');
        foreach($covered as $id)if(get_post_type($id)!=='tours-and-activities'||!current_user_can('edit_post',$id))return new WP_Error('rate_plan_alert_object_denied');
        global $wpdb;$lock='mad4b_wpml_url_jobs_'.get_current_blog_id();if((int)$wpdb->get_var($wpdb->prepare('SELECT GET_LOCK(%s,0)',$lock))!==1)return new WP_Error('rate_plan_alert_ledger_busy');
        try {
            $old=(array)get_option(self::STORE,[]);$new=$old;$seen=[];$now=gmdate('c');
            foreach($rows as $row){$type=$row['post_type']??'';$id=(int)($row['object_id']??0);$code=$row['code']??'';$key=hash('sha256',get_current_blog_id().'|'.$type.'|'.$id.'|'.$code);
                if(($row['source']??'')!=='mad4b-rate-planner'||$type!=='tours-and-activities'||!in_array($id,$covered,true)||!preg_match('/^rate_plan_[a-z0-9_]+_[a-f0-9]{12}$/D',$code)||!hash_equals($key,(string)($row['id']??''))||($row['source_evidence']['planner_scope']??'')!==$scope)return new WP_Error('rate_plan_alert_row_invalid');
                $seen[$key]=true;$before=$old[$key]??[];$new[$key]=array_merge($before,$row,['status'=>'open','first_seen'=>$before['first_seen']??$now,'last_seen'=>$now,'resolved_at'=>null,'reopens'=>(int)($before['reopens']??0)+(($before['status']??'')==='resolved'?1:0)]);
            }
            foreach($new as $key=>$row)if(($row['source']??'')==='mad4b-rate-planner'&&($row['source_evidence']['planner_scope']??'')===$scope&&in_array((int)$row['object_id'],$covered,true)&&!isset($seen[$key])&&($row['status']??'')!=='resolved'){$new[$key]['status']='resolved';$new[$key]['resolved_at']=$now;}
            if(count($new)>self::MAX_ISSUES)return new WP_Error('rate_plan_native_alert_capacity');
            update_option(self::STORE,$new,false);if(get_option(self::STORE)!==$new)return new WP_Error('rate_plan_alert_readback_failed');
            self::audit('rate_plan_reconcile',['scope'=>$scope,'covered'=>count($covered),'current'=>count($rows)]);
            if(class_exists('MAD4B_SCP_Readiness_Integrations'))MAD4B_SCP_Readiness_Integrations::record_changes($old,$new);
        }finally{$wpdb->get_var($wpdb->prepare('SELECT RELEASE_LOCK(%s)',$lock));}
        // Tasks are a separate provider receipt; task failures never erase ledger alerts.
        $tasks=[];$workflow=MAD4B_SCP_Readiness_Workflow_Options::settings();$allow=class_exists('MAD4B_Lifecycle_Access')&&MAD4B_Lifecycle_Access::can('commerce_manage_request_tasks');
        if($allow){
            foreach($new as $key=>$row){if(($row['source']??'')!=='mad4b-rate-planner'||($row['source_evidence']['planner_scope']??'')!==$scope||!in_array((int)$row['object_id'],$covered,true))continue;
                if(!empty($row['board_task_id'])&&class_exists(\FluentBoards\App\Models\Task::class)){$task=\FluentBoards\App\Models\Task::find((int)$row['board_task_id']);if($task&&$task->source==='mad4b-readiness'&&(string)$task->source_id===$key){if($row['status']==='resolved')$task->close();elseif($task->status==='closed')$task->reopen();}}
            }
            if(!empty($workflow['board_tasks']))foreach($rows as $row){$key=$row['id'];$weights=['critical'=>3,'high'=>2,'medium'=>1,'low'=>0];if(($weights[$row['severity']]??0)<($weights[$workflow['minimum_severity']]??2))continue;if(!empty($new[$key]['board_task_id']))continue;$result=self::sync_rate_plan_board($key);$tasks[$key]=is_wp_error($result)?['error'=>$result->get_error_code()]:$result;}
        }
        return ['status'=>'native_ledger_reconciled','issues'=>count($rows),'tasks'=>$tasks,'email_sent'=>false];
    }
    public static function sync_rate_plan_board(string $id) {
        global $wpdb;$lock='mad4b_wpml_url_jobs_'.get_current_blog_id();if((int)$wpdb->get_var($wpdb->prepare('SELECT GET_LOCK(%s,0)',$lock))!==1)return new WP_Error('rate_plan_alert_ledger_busy');
        try {$rows=(array)get_option(self::STORE,[]);if(($rows[$id]['source']??'')!=='mad4b-rate-planner')return new WP_Error('rate_plan_board_source_invalid');return self::sync_board($id);}
        finally{$wpdb->get_var($wpdb->prepare('SELECT RELEASE_LOCK(%s)',$lock));}
    }

    public static function sync_board($issue_id) {
        $sourceRows=(array)get_option(self::STORE,[]);$ratePlan=($sourceRows[$issue_id]['source']??'')==='mad4b-rate-planner';
        $scoped=$ratePlan&&class_exists('MAD4B_Lifecycle_Access')&&MAD4B_Lifecycle_Access::can('commerce_manage_pricing')&&MAD4B_Lifecycle_Access::can('commerce_manage_request_tasks')&&current_user_can('edit_post',(int)$sourceRows[$issue_id]['object_id']);
        if(!$scoped&&!current_user_can('manage_options'))return new WP_Error('mad4b_readiness_permission_denied');
        if(!$scoped&&(!class_exists('MAD4B_SCP_Policy') || !MAD4B_SCP_Policy::can_mutate()))
            return new WP_Error('mad4b_readiness_write_gate_closed');
        $workflow=MAD4B_SCP_Readiness_Workflow_Options::settings();
        if(empty($workflow['board_tasks']))
            return new WP_Error('mad4b_readiness_board_sync_disabled');
        $board=$workflow['board_id'];$stage=$workflow['stage_id'];
        if(!MAD4B_SCP_Readiness_Workflow_Options::validate_board_stage($board,$stage) ||
           !class_exists(\FluentBoards\App\Services\TaskService::class))
            return new WP_Error('mad4b_readiness_board_not_configured');
        $issues=(array)get_option(self::STORE,array());
        $row=$issues[$issue_id]??null;
        if(!$row || ($row['status']??'')==='resolved')return new WP_Error('mad4b_readiness_issue_not_open');
        if(!empty($row['board_task_id']))return array('status'=>'already_linked','task_id'=>(int)$row['board_task_id']);
        global $wpdb;
        $existing=(int)$wpdb->get_var($wpdb->prepare(
            "SELECT id FROM {$wpdb->prefix}fbs_tasks WHERE board_id=%d AND source=%s AND source_id=%s LIMIT 1",
            $board,'mad4b-readiness',$issue_id));
        if($existing){
            $issues[$issue_id]['board_task_id']=$existing;
            update_option(self::STORE,$issues,false);
            return array('status'=>'recovered_link','task_id'=>$existing);
        }
        // Native board service enforces stage membership. Source ID is the issue fingerprint.
        $subject='['.strtoupper($row['severity']).'] '.$row['code'].' #'.$row['object_id'];
        $link=self::issue_review_url($row,true);
        $taskChecklist='';
        if (($row['source']??'')==='mad4b-google-ttd-pricing') {
            foreach(['price','fees_and_taxes','occupancy','availability','checkout_match'] as $name) {
                $entry=$row['source_evidence']['checklist'][$name]??[];
                $taskChecklist.="\n- [".(($entry['status']??'')==='passed'?'x':' ')."] ".$name.
                    ': '.sanitize_text_field((string)($entry['action']??''));
            }
            $taskChecklist.="\nClose only after a fresh live Google Things to do price, fees, occupancy, availability and checkout readback.";
        }
        $taskData=array('title'=>$subject,'stage_id'=>$stage,'source'=>'mad4b-readiness',
            'source_id'=>$issue_id,
            'description'=>'Readiness Issue: '.$issue_id."\n".esc_url_raw((string)$link).'  '.sanitize_text_field($row['label']).$taskChecklist. (!empty($row['content_job_id']) ? "\nNative ContentJob: ".sanitize_text_field((string)$row['content_job_id']) : ''));
        $assigned=MAD4B_SCP_Readiness_Workflow_Options::assigned_user($row);
        if($assigned)$taskData['assignees']=array($assigned);
        try {
            $svc=self::suppress_board_modify_mail($row)?new class extends \FluentBoards\App\Services\TaskService {public function sendMailAfterTaskModify($column,$assigneeIds,$taskId){return;}}:new \FluentBoards\App\Services\TaskService();
            $task=$svc->createTask($taskData,$board);
        } catch (Throwable $e) {
            return new WP_Error('mad4b_readiness_board_provider_failed','Fluent Boards rejected task creation.');
        }
        $taskId=absint($task->id??0);
        if(!$taskId)return new WP_Error('mad4b_readiness_board_receipt_missing');
        $issues[$issue_id]['board_task_id']=$taskId;
        update_option(self::STORE,$issues,false);
        self::audit('board_task_created',array('issue'=>$issue_id,'task_id'=>$taskId));
        return array('status'=>'created','task_id'=>$taskId);
    }
    private static function issue_review_url(array $row,$raw=false) {
        $id=(int)($row['object_id']??0);
        if(!$id)return '';
        if(class_exists('MAD4B_Dynamic_Cost_Alerts_V1',false) && MAD4B_Dynamic_Cost_Alerts_V1::costLink($row))
            return MAD4B_Dynamic_Cost_Alerts_V1::url($id,(array)($row['source_evidence']['context']??array()));
        if(($row['source']??'')==='mad4b-destination-term-integrity')
            return get_edit_term_link($id,'destinations');
        return $raw?get_edit_post_link($id,'raw'):get_edit_post_link($id);
    }
    private static function suppress_board_modify_mail(array $row) {
        return in_array(($row['source']??''),array('mad4b-rate-planner','mad4b-dynamic-cost-readiness'),true);
    }
    public static function batch_sync() {
        if(!current_user_can('manage_options'))
            return new WP_Error('mad4b_readiness_permission_denied');
        if(!class_exists('MAD4B_SCP_Policy')||!MAD4B_SCP_Policy::can_mutate())
            return new WP_Error('mad4b_readiness_write_gate_closed');
        $workflow=MAD4B_SCP_Readiness_Workflow_Options::settings();
        if(empty($workflow['board_tasks'])||
            !MAD4B_SCP_Readiness_Workflow_Options::validate_board_stage($workflow['board_id'],$workflow['stage_id']))
            return new WP_Error('mad4b_readiness_board_not_configured');
        $issues=array_values((array)get_option(self::STORE,array()));
        usort($issues,array(__CLASS__,'priority_compare'));
        $priority=array('critical'=>0,'high'=>1,'medium'=>2,'low'=>3);
        $ceiling=$priority[$workflow['minimum_severity']]??1;
        $results=array();$limit=$workflow['batch_limit'];
        foreach($issues as $issue){
            if(count($results)>=$limit)break;
            if(!is_array($issue)||($issue['status']??'')==='resolved'||!empty($issue['board_task_id']))continue;
            if(($priority[$issue['severity']??'medium']??3)>$ceiling)continue;
            $result=self::sync_board((string)($issue['id']??''));
            $results[]=array('issue'=>$issue['id']??'',
                'status'=>is_wp_error($result)?$result->get_error_code():($result['status']??'unknown'),
                'task_id'=>is_wp_error($result)?0:absint($result['task_id']??0));
        }
        return array('processed'=>count($results),'results'=>$results);
    }
    public static function handle_batch_sync() {
        if(!current_user_can('manage_options'))wp_die('Forbidden',403);
        check_admin_referer('mad4b_readiness_batch_sync');
        $result=self::batch_sync();
        set_transient('mad4b_readiness_result_'.get_current_user_id(),
            is_wp_error($result)?$result->get_error_code():$result,120);
        wp_safe_redirect(admin_url('admin.php?page='.MAD4B_SCP_Readiness_Workflow_Options::PAGE));
        exit;
    }
    public static function handle_board_sync() {
        if(!current_user_can('manage_options'))wp_die('Forbidden',403);
        check_admin_referer('mad4b_readiness_board_sync');
        $issue=sanitize_text_field((string)($_POST['issue_id']??''));
        $result=self::sync_board($issue);
        set_transient('mad4b_readiness_result_'.get_current_user_id(),
            is_wp_error($result)?$result->get_error_code():$result,120);
        wp_safe_redirect(admin_url('admin.php?page='.self::PAGE));exit;
    }
    public static function render() {
        if(!current_user_can('edit_others_posts'))wp_die('Forbidden',403);
        $rules=self::rules();$issues=(array)get_option(self::STORE,array());$counts=self::summary($issues);
        $flash=get_transient('mad4b_readiness_result_'.get_current_user_id());
        delete_transient('mad4b_readiness_result_'.get_current_user_id());
        echo '<div class="wrap"><h1>Content Readiness &amp; Alerts</h1>';
        echo '<p>Source-backed issue ledger. Approved local scheduler reconciles issues; external tasks and messages remain governed separately.</p>';
        echo '<p><a class="button button-secondary" href="'.esc_url(admin_url('admin.php?page='.MAD4B_SCP_Readiness_Workflow_Options::PAGE)).'">Follow-up &amp; Notifications Settings</a></p>';
        if($flash)echo '<div class="notice notice-info"><pre>'.esc_html(wp_json_encode($flash)).'</pre></div>';
        echo '<h2>Open: '.(int)$counts['open'].' | Critical: '.(int)$counts['critical'].' | High: '.(int)$counts['high']
            .' | Medium: '.(int)$counts['medium'].' | Low: '.(int)$counts['low']
            .' | Resolved (current ledger): '.(int)$counts['resolved'].'</h2>';
        if($counts['unclassified']||$counts['invalid_records'])
            echo '<p class="description">Unclassified open issues: '.(int)$counts['unclassified']
                .' | Invalid ledger records: '.(int)$counts['invalid_records'].'</p>';
        if(class_exists('MAD4B_Listing_Media_Diagnostics',false)) {
            $mediaEvidence=MAD4B_Listing_Media_Diagnostics::verification_evidence();
            echo '<h2>Listing media verification (read-only)</h2>';
            echo '<p>Controlled CSS injection is QA evidence only; it never opens an issue or dispatches a task. ';
            echo 'Status: <strong>'.esc_html($mediaEvidence['state']??'unavailable').'</strong>';
            if(!empty($mediaEvidence['observed_at']))
                echo ' | Observed: '.esc_html(gmdate('Y-m-d H:i:s', (int)$mediaEvidence['observed_at'])).' UTC';
            echo '</p>';
            $mediaHistory=MAD4B_Listing_Media_Diagnostics::verification_history_summary();
            echo '<p class="description">Saved QA readbacks: '.(int)$mediaHistory['count'].
                '. Stored separately from active content incidents.</p>';
            if(class_exists('MAD4B_Media_Incident_Bridge',false)) {
                $bridge=MAD4B_Media_Incident_Bridge::summary();
                echo '<p class="description">Verified source transitions pending original Broker ACK: '.
                    (int)$bridge['pending_original_broker_ack'].
                    '. No external dispatch from this bridge.</p>';
            }
        }
        if(current_user_can('manage_options')) {
        echo '<form method="post" action="'.esc_url(admin_url('admin-post.php')).'">';
        wp_nonce_field('mad4b_readiness_scan');
        echo '<input type="hidden" name="action" value="mad4b_readiness_scan">';
        submit_button('Scan & reconcile content issues','primary','submit',false);echo '</form>';
        echo '<h2>Site-specific source rules</h2><form method="post" action="'.esc_url(admin_url('admin-post.php')).'">';
        wp_nonce_field('mad4b_readiness_rules');echo '<input type="hidden" name="action" value="mad4b_readiness_save_rules">';
        $fields=array('post_types'=>'Content post types (comma-separated)',
            'origin_fields'=>'Origin meta by post type',
            'origin_source_fields'=>'Origin source term ID meta by post type',
            'origin_source_taxonomies'=>'Origin term taxonomy by post type',
            'location_taxonomies'=>'Location taxonomy by post type',
            'media_fields'=>'Media meta by post type',
            'owner_fields'=>'Owner meta by post type',
            'end_date_fields'=>'End date meta by post type',
            'stop_sale_fields'=>'Stop sale meta by post type');
        foreach($fields as $field=>$name){
            $value=$rules[$field];
            if(is_array($value)) {
                $parts=array();foreach($value as $t=>$key)$parts[]=is_string($t)?$t.':'.$key:$key;
                $value=implode(', ',$parts);
            }
            echo '<p><label>'.esc_html($name).'<br><input class="large-text" name="'.esc_attr($field).'" value="'.esc_attr((string)$value).'"></label></p>';
        }
        echo '<p><label>Disallowed origin levels (CSV)<br><input class="large-text" name="invalid_origin_levels" value="'.esc_attr(implode(',',(array)$rules['invalid_origin_levels'])).'"></label></p>';
        foreach(array('scheduled_scan_interval_minutes'=>'Scheduled scan minimum interval (minutes)', 'media_reuse_threshold'=>'Shared gallery review threshold (0 disables)', 'form_id'=>'Fluent Forms ID', 'form_unread_days'=>'Unread follow-up threshold (days)') as $field=>$label)
            echo '<p><label>'.esc_html($label).' <input type="number" min="0" name="'.esc_attr($field).'" value="'.(int)$rules[$field].'"></label></p>';
        foreach(array('geo_quality_enabled'=>'Enable source-only station, cruise boarding and transport-price quality alerts (no geocoding or pricing writes)','scheduled_scan_enabled'=>'Enable local server-side scheduled scans (issue ledger only; no notifications or tasks)','check_wpml'=>'Detect missing WPML language','check_cron'=>'Detect overdue WP-Cron') as $field=>$label)
            echo '<p><label><input type="checkbox" name="'.esc_attr($field).'" '.checked($rules[$field],true,false).'>'.esc_html($label).'</label></p>';
        submit_button('Save rules');echo '</form>';
        }
        $requestedStatus=sanitize_key((string)wp_unslash($_GET['readiness_status']??'open'));
        if(!in_array($requestedStatus,array('open','resolved','all'),true))$requestedStatus='open';
        $requestedSeverity=sanitize_key((string)wp_unslash($_GET['readiness_severity']??'all'));
        if(!in_array($requestedSeverity,array('all','critical','high','medium','low'),true))$requestedSeverity='all';
        $rows=array_values(array_filter($issues,static function($row) use($requestedStatus,$requestedSeverity){
            if(!is_array($row))return false;
            $state=(($row['status']??'open')==='resolved')?'resolved':'open';
            return ($requestedStatus==='all'||$state===$requestedStatus) &&
                ($requestedSeverity==='all'||($row['severity']??'medium')===$requestedSeverity);
        }));
        usort($rows,array(__CLASS__,'priority_compare'));
        $totalRows=count($rows);
        $totalPages=max(1,(int)ceil($totalRows/100));
        $issuePage=max(1,min($totalPages,absint($_GET['readiness_page']??1)));
        echo '<h2>Issues</h2><form method="get" style="margin:12px 0">';
        echo '<input type="hidden" name="page" value="'.esc_attr(self::PAGE).'">';
        foreach(array('readiness_status'=>array('open'=>'Open','resolved'=>'Resolved','all'=>'All'),
                      'readiness_severity'=>array('all'=>'All severities','critical'=>'Critical','high'=>'High','medium'=>'Medium','low'=>'Low')) as $field=>$options){
            $selected=$field==='readiness_status'?$requestedStatus:$requestedSeverity;
            echo '<label>'.esc_html($field==='readiness_status'?'Status':'Severity').' <select name="'.esc_attr($field).'">';
            foreach($options as $key=>$value)echo '<option value="'.esc_attr($key).'" '.selected($selected,$key,false).'>'.esc_html($value).'</option>';
            echo '</select></label> ';
        }
        echo '<button class="button">Filter</button></form>';
        $exportUrl=wp_nonce_url(add_query_arg(array('action'=>'mad4b_readiness_export',
            'readiness_status'=>$requestedStatus,'readiness_severity'=>$requestedSeverity),
            admin_url('admin-post.php')),'mad4b_readiness_export');
        echo '<p><a class="button button-secondary" href="'.esc_url($exportUrl).'">Export matching issues (CSV)</a></p>';
        echo '<p class="description">Showing '.($totalRows?((($issuePage-1)*100)+1):0).'-'.min($issuePage*100,$totalRows).' of '.$totalRows.' matching issues.</p>';
        echo '<table class="widefat striped"><thead><tr><th>Severity</th><th>Source</th><th>Issue</th><th>Status</th><th>Fluent Boards</th></tr></thead><tbody>';
        foreach(array_slice($rows,($issuePage-1)*100,100) as $row) {
            $url=self::issue_review_url($row);
            $label=esc_html((string)$row['post_type'].' #'.(int)$row['object_id']);
            if($url)$label='<a href="'.esc_url($url).'">'.$label.'</a>';
            $evidence=(array)($row['source_evidence']??array());
            if (!empty($evidence['term_id']) && !empty($evidence['taxonomy'])) {
                $termUrl=get_edit_term_link(absint($evidence['term_id']),sanitize_key($evidence['taxonomy']));
                $sourceLabel='Source: '.sanitize_key($evidence['taxonomy']).' #'.absint($evidence['term_id']).
                    ' / '.sanitize_key($evidence['level']??'unverified');
                if (is_string($termUrl) && $termUrl)
                    $label.='<p class="description"><a href="'.esc_url($termUrl).'">'.esc_html($sourceLabel).'</a></p>';
                else $label.='<p class="description">'.esc_html($sourceLabel).'</p>';
            }
            $qualityDetails='';
            if(($row['source']??'')==='mad4b-brand-experience') {
                $ctx=(array)($row['source_evidence']??[]);
                $authority=sanitize_key((string)($ctx['authority_level']??'provisional'));
                $guidance=sanitize_text_field((string)($ctx['review_guidance']??''));
                $qualityDetails='<details style="margin-top:7px;max-width:590px"><summary>Brand Context &amp; review evidence · '
                    .esc_html($authority).'</summary>';
                $qualityDetails.='<p><strong>Brand:</strong> '.esc_html((string)($ctx['brand_scope']['brand_name']??'unavailable'))
                    .' · <strong>Context revision:</strong> '.(int)($ctx['brand_scope']['revision']??0).'</p>';
                if($guidance!=='')$qualityDetails.='<p>'.esc_html($guidance).'</p>';
                $request=(array)($row['content_job_request']??[]);
                if($request)$qualityDetails.='<p><strong>Content Job intake:</strong> '
                    .esc_html((string)($request['status']??'PRIORITY_INTAKE'))
                    .' · publication not authorized</p>';
                if(!empty($ctx['media_candidates']) && is_array($ctx['media_candidates'])) {
                    $qualityDetails.='<p><a href="'.esc_url(admin_url('admin.php?page=dfsb-media-lab'))
                        .'">Open Media Lab</a></p><div style="display:flex;flex-wrap:wrap;gap:8px">';
                    foreach(array_slice($ctx['media_candidates'],0,4) as $img) {
                        $url=esc_url((string)($img['url']??''));
                        if($url==='')continue;
                        $qualityDetails.='<a href="'.$url.'" target="_blank" rel="noopener noreferrer"><img alt="Media review candidate" loading="lazy" src="'
                            .$url.'" style="width:92px;height:62px;object-fit:cover;border-radius:5px"></a>';
                    }
                    $qualityDetails.='</div>';
                }
                $qualityDetails.='</details>';
            }
            echo '<tr><td>'.esc_html($row['severity']).'</td><td>'.$label.'</td><td>'
                .esc_html($row['label']).$qualityDetails.'</td><td>'.esc_html($row['status']).'</td><td>';
            if(!empty($row['board_task_id']))echo 'Task #'.(int)$row['board_task_id'];
            elseif(($row['status']??'')!=='resolved' && current_user_can('manage_options')) {
                echo '<form method="post" action="'.esc_url(admin_url('admin-post.php')).'">';
                wp_nonce_field('mad4b_readiness_board_sync');
                echo '<input type="hidden" name="action" value="mad4b_readiness_board_sync">';
                echo '<input type="hidden" name="issue_id" value="'.esc_attr($row['id']).'">';
                echo '<button class="button" '.disabled(empty(MAD4B_SCP_Readiness_Workflow_Options::settings()['board_tasks'])||!class_exists('MAD4B_SCP_Policy')||!MAD4B_SCP_Policy::can_mutate(),true,false).'>Create Board Task</button></form>';
            }
            echo '</td></tr>';
        }
        echo '</tbody></table>';
        if($totalPages>1){
            echo '<p class="tablenav-pages">Page '.(int)$issuePage.' of '.(int)$totalPages.' ';
            foreach(array('Previous'=>$issuePage-1,'Next'=>$issuePage+1) as $label=>$target){
                if($target<1||$target>$totalPages)continue;
                $url=add_query_arg(array('page'=>self::PAGE,'readiness_status'=>$requestedStatus,
                    'readiness_severity'=>$requestedSeverity,'readiness_page'=>$target),admin_url('admin.php'));
                echo '<a class="button" style="margin-left:8px" href="'.esc_url($url).'">'.esc_html($label).'</a>';
            }
            echo '</p>';
        }
        echo '</div>';
    }
}
