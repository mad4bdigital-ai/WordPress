<?php
/**
 * Plugin Name: MAD4B Page Dependency Cache Graph
 * Description: Local page, fragment and query dependency index, selective epochs, safe fallback and receipts.
 * Version: 0.5.6
 */
defined('ABSPATH') || exit;

final class MAD4B_Page_Dependency_Cache {
    const VERSION = '0.5.6';
    const OPTION = 'mad4b_page_dependency_cache_v1';
    const RECEIPTS = 'mad4b_page_dependency_receipts_v1';
    const GROUP = 'mad4b-page-dependency-v1';
    const LOOKUP_BATCH = 80;
    private static array $edges = [];
    private static array $queries = [];
    private static array $document_roots = [];
    private static string $pageKey = '';
    private static string $path = '';
    private static string $lang = '';
    private static string $device = '';
    private static bool $collecting = false;
    private static bool $unknown = false;
    private static ?array $collectionRevision = null;
    private static bool $collectionRevisionRejected = false;

    public static function defaults(): array {
        // Production begins with a schema-ready but non-writing graph. Native
        // FastCGI has no URL purge integration here, and cache authority must
        // not switch until Query Governor and policy contracts are certified.
        $isProduction=function_exists('wp_get_environment_type')
            && wp_get_environment_type()==='production';
        return ['strategy'=>$isProduction?'page_only':'hybrid',
            'unknown'=>'legacy_scope','refresh'=>'off',
            'collect'=>$isProduction?'off':'on','ttl_hours'=>48,'max_refresh'=>2];
    }
    public static function policy(array $context=[]): array {
        // Repeated Query Builder callbacks often ask for the same scoped policy.
        // Keep the decision only within this anonymous GET request; governance
        // changes in admin/CLI/REST/cron must always be read fresh.
        static $requestPolicies=[];
        $memoize=($_SERVER['REQUEST_METHOD']??'GET')==='GET'
            && !is_admin() && !wp_doing_ajax()
            && !(defined('WP_CLI') && WP_CLI)
            && !(defined('DOING_CRON') && DOING_CRON)
            && !(defined('REST_REQUEST') && REST_REQUEST);
        $memoKey=$memoize ? hash('sha256',wp_json_encode($context)) : '';
        if($memoKey!=='' && isset($requestPolicies[$memoKey]))
            return $requestPolicies[$memoKey];
        $raw=get_option(self::OPTION,[]);
        $legacy=array_replace(self::defaults(),is_array($raw)?$raw:[]);
        if(class_exists('MAD4B_Company_Policy_Registry_V2')){
            $resolved=MAD4B_Company_Policy_Registry_V2::resolve(
                'content.cache.dependency',$context,[
                    'strategy'=>$legacy['strategy'],'unknown'=>$legacy['unknown'],
                    'refresh'=>$legacy['refresh']]);
            $legacy=array_replace($legacy,$resolved['values']);
        }
        if($memoKey!=='' && count($requestPolicies)<128)
            $requestPolicies[$memoKey]=$legacy;
        return $legacy;
    }
    public static function provider($providers): array {
        if(!is_array($providers))$providers=[];
        $providers['page-dependency-cache']=[
            'label'=>'Page / Fragment / Query Dependencies',
            'policy_id'=>'content.cache.dependency',
            'fields'=>[
                'strategy'=>['type'=>'enum','options'=>[
                    'hybrid'=>'Hybrid: certified Query Dependency + safe Post Type fallback (default)',
                    'page_fragment_query'=>'Legacy Page + Fragment + Query tracking (compatibility)',
                    'page_only'=>'Page graph only; Query Cache keeps legacy scope',
                    'legacy_post_type'=>'Post Type Cache only']],
                'unknown'=>['type'=>'enum','options'=>[
                    'legacy_scope'=>'Fallback to legacy scope when coverage is unknown',
                    'no_cache'=>'Disable persistent query cache when unknown']],
                'refresh'=>['type'=>'enum','options'=>[
                    'off'=>'Do not schedule automatic warming',
                    'low_priority'=>'Warm at most two eligible affected pages']],
            ],
            'allowed_scopes'=>['company','template_family','listing','widget','query'],
        ];
        return $providers;
    }
    private static function table(string $suffix): string {
        global $wpdb;
        return $wpdb->prefix.'mad4b_pd_'.$suffix;
    }
    public static function install(): array {
        global $wpdb;
        $charset=$wpdb->get_charset_collate();
        $pages=self::table('pages');$edges=self::table('edges');
        require_once ABSPATH.'wp-admin/includes/upgrade.php';
        // Page hash includes pathname, WPML language and trusted device.
        $sql1="CREATE TABLE $pages (
            page_hash char(64) NOT NULL,
            page_path varchar(500) NOT NULL,
            language varchar(12) NOT NULL,
            device varchar(12) NOT NULL,
            node_kind varchar(12) NOT NULL,
            epoch bigint(20) unsigned NOT NULL DEFAULT 1,
            hit_count bigint(20) unsigned NOT NULL DEFAULT 0,
            coverage varchar(20) NOT NULL DEFAULT 'unknown',
            updated_at datetime NOT NULL,
            expires_at datetime NOT NULL,
            PRIMARY KEY  (page_hash),
            KEY expires_at (expires_at),
            KEY node_kind (node_kind)
        ) $charset;";
        $sql2="CREATE TABLE $edges (
            dep_hash char(64) NOT NULL,
            page_hash char(64) NOT NULL,
            dep_key varchar(190) NOT NULL,
            expires_at datetime NOT NULL,
            PRIMARY KEY  (dep_hash,page_hash),
            KEY page_hash (page_hash),
            KEY expires_at (expires_at)
        ) $charset;";
        dbDelta($sql1);dbDelta($sql2);
        $ok=$wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s',$pages))===$pages
          &&$wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s',$edges))===$edges;
        if($ok)update_option('mad4b_page_dependency_schema_v1','installed',false);
        return ['installed'=>$ok,'pages'=>$pages,'edges'=>$edges];
    }
    public static function ready(): bool {
        return get_option('mad4b_page_dependency_schema_v1')==='installed';
    }
    private static function public_request(): bool {
        if(!class_exists('MAD4B_Experience_Site_Scope_V1',false)
           || !MAD4B_Experience_Site_Scope_V1::bound())return false;
        if(!self::ready()||is_admin()||wp_doing_ajax()||is_user_logged_in()||is_preview()
            ||(defined('REST_REQUEST')&&REST_REQUEST)
            ||(defined('WP_CLI')&&WP_CLI)
            ||(defined('DOING_CRON')&&DOING_CRON))return false;
        if(($_SERVER['REQUEST_METHOD']??'GET')!=='GET')return false;
        foreach((array)$_GET as $key=>$value)
            if(!preg_match('/^(?:utm_[a-z0-9_]+|gclid|fbclid|msclkid)$/i',(string)$key))return false;
        foreach(array_keys((array)$_COOKIE) as $name)
            if(preg_match('/(?:woocommerce|wp_woocommerce|wordpress_logged_in|session|cart|market|currency|passport|country|jet_smart_filters|quote|token)/i',(string)$name))return false;
        if(function_exists('is_checkout')&&(is_checkout()||is_cart()||is_account_page()))return false;
        return (is_front_page()||is_home()||is_singular()||is_archive())&&!is_search();
    }
    public static function start(): void {
        if(!self::public_request())return;
        $p=self::policy();
        if(($p['strategy']??'')==='legacy_post_type'||($p['collect']??'on')!=='on')return;
        $uri=(string)($_SERVER['REQUEST_URI']??'/');
        $path=(string)(parse_url($uri,PHP_URL_PATH)?:'/');
        if(strlen($path)>500||!str_starts_with($path,'/')||str_contains($path,'..'))return;
        $lang=(string)apply_filters('wpml_current_language','');
        if(!preg_match('/^[a-z]{2}(?:-[a-z]{2})?$/i',$lang))$lang='en';
        $device=(isset($_SERVER['MAD4B_TRUSTED_DEVICE_CLASS'])
            && in_array($_SERVER['MAD4B_TRUSTED_DEVICE_CLASS'],['mobile','desktop'],true))
            ?$_SERVER['MAD4B_TRUSTED_DEVICE_CLASS']:(wp_is_mobile()?'mobile':'desktop');
        self::$path=$path;self::$lang=$lang;self::$device=$device;
        self::$pageKey=self::hash('page|'.$path.'|'.$lang.'|'.$device);
        self::$collectionRevision=self::source_revision();
        self::$collectionRevisionRejected=self::$collectionRevision===null;
        if(self::$collectionRevisionRejected)return;
        self::$collecting=true;self::$unknown=false;self::$edges=[];self::$document_roots=[];self::$queries=[];
        $id=get_queried_object_id();
        if($id && (is_singular()||is_page())){self::depend('post:'.(int)$id);self::document_root((int)$id);}
        if(is_tax()||is_category()||is_tag()){
            $term=get_queried_object();
            if($term instanceof WP_Term)self::depend('term:'.$term->taxonomy.':'.$term->term_id);
        }
        self::depend('page_path:'.$path);
        // Subscribe to render observers only when this request actually
        // collects dependencies. Production's default collect=off then pays
        // zero JetEngine/Elementor observation-hook overhead.
        self::register_observers();
    }
    private static function register_observers(): void {
        static $registered=false;
        if($registered)return;
        $registered=true;
        add_action('the_post',[self::class,'rendered_post'],30);
        add_action('jet-engine/listing/before-grid-item',[self::class,'rendered_listing_object'],10,1);
        add_filter('jet-engine/listing/content/elementor',[self::class,'listing'],4,2);
        add_action('elementor/frontend/widget/before_render',[self::class,'elementor_widget'],5,1);
        add_action('jet-engine/query-builder/query/after-query-setup',[self::class,'observe_query'],90);
    }
    public static function hash(string $key): string {return hash('sha256',$key);}
    private static function normalize_dependency($key) {
        if (is_string($key) && str_starts_with($key, 'page_path:/')
            && (strlen($key) > 190 || !preg_match('/^[a-z0-9:._|\/-]+$/iD', $key))) {
            return 'page_path_hash:'.self::hash(substr($key, 10));
        }
        return $key;
    }
    /** Admit observed dependencies by available request memory, not graph size.
     * Leave headroom for rendering and the existing transactional SQL writer.
     * A resource interruption never authorizes complete page coverage. */
    private static function collection_has_headroom(): bool {
        $limit=wp_convert_hr_to_bytes((string)ini_get('memory_limit'));
        return $limit<=0 || memory_get_usage(true)<$limit*0.75;
    }
    public static function depend(string $key): void {
        $key=self::normalize_dependency($key);
        if(!self::$collecting||strlen($key)>190||!preg_match('/^[a-z0-9:._|\/-]+$/i',$key)||isset(self::$edges[$key]))return;
        if(!self::collection_has_headroom()){self::$unknown=true;return;}
        self::$edges[$key]=true;
    }
    public static function rendered_post($post): void {
        if($post instanceof WP_Post)self::depend('post:'.(int)$post->ID);
    }
    public static function rendered_listing_object($object): void {
        if ($object instanceof WP_Post) self::depend('post:'.(int)$object->ID);
        elseif ($object instanceof WP_Term) self::depend('term:'.$object->taxonomy.':'.(int)$object->term_id);
    }
    public static function listing($input,$id) {
        // This observer runs once per rendered JetEngine listing item.
        // When dependency collection is OFF (notably Production), never
        // resolve JetEngine's current object just to discard the result.
        // Keep native HTML and all active graph collection unchanged.
        if (!self::$collecting) return $input;
        $id=absint($id);
        if($id){self::depend('listing:'.$id);self::document_root($id);}
        if(function_exists('jet_engine')){
            $je=jet_engine();
            $data=is_object($je)&&isset($je->listings->data)?$je->listings->data:null;
            if(is_object($data)&&method_exists($data,'get_current_object')){
                $obj=$data->get_current_object();
                self::rendered_listing_object($obj);
            }
        }
        return $input;
    }
    private static function document_root(int $id): void {
        if(!self::$collecting||$id<=0||isset(self::$document_roots[$id]))return;
        if(!self::collection_has_headroom()){self::$unknown=true;return;}
        self::$document_roots[$id]=true;
    }
    /** Positive stored references from observed native render roots only.
     * Reuse the adaptive owner's parser and keep dynamic/unobserved paths
     * unknown. No site-wide scan, frontend simulation or new graph store. */
    private static function expand_document_roots(): void {
        if(!self::$document_roots)return;
        $owner='MAD4B_SCP_Adaptive_Presentation_Discovery';
        if(!is_callable([$owner,'document_asset_inputs'])){self::$unknown=true;return;}
        $pending=array_keys(self::$document_roots);$seen=[];
        // Reuse the native authored option/query parser on every observed
        // document, not only documents eligible for Nested Tabs projection.
        $optionOwner='MAD4B_Native_Nested_Tabs_Presentation';$optionPages=[];
        if(is_callable([$optionOwner,'document_dependency_keys'])&&function_exists('jet_engine')){
            try{$registered=jet_engine()->options_pages->registered_pages??null;
                if(is_array($registered))$optionPages=$registered;
                else self::$unknown=true;
            }catch(\Throwable $e){self::$unknown=true;}
        }
        while($pending){
            if(!self::collection_has_headroom()){self::$unknown=true;return;}
            $id=(int)array_pop($pending);
            if(isset($seen[$id]))continue;
            $seen[$id]=true;
            if(get_post_status($id)!=='publish'){self::$unknown=true;continue;}
            $type=get_post_type($id);
            if($type==='jet-engine')self::depend('listing:'.$id);
            elseif($type==='elementor_library'||$type==='elementor-hf')self::depend('template:'.$id);
            else self::depend('post:'.$id);
            $values=get_post_meta($id,'_elementor_data',false);
            if(!$values)continue; // Native non-Elementor documents have no stored tree.
            if(!is_array($values)||count($values)!==1){self::$unknown=true;continue;}
            $tree=is_string($values[0])?json_decode($values[0],true):$values[0];
            if(!is_array($tree)){self::$unknown=true;continue;}
            try{$inputs=$owner::document_asset_inputs($tree);}catch(\Throwable $e){self::$unknown=true;continue;}
            if(is_callable([$optionOwner,'document_dependency_keys']))try{
                foreach($optionOwner::document_dependency_keys($tree,$optionPages) as $dependency)
                    self::depend($dependency);
            }catch(\Throwable $e){self::$unknown=true;}
            foreach((array)($inputs['references']??[]) as $ref){
                if(!is_string($ref)||!preg_match('/^(template|global|listing):([1-9][0-9]*)$/D',$ref,$match)){self::$unknown=true;continue;}
                $target=(int)$match[2];$expected=$match[1]==='listing'?'jet-engine':'elementor_library';
                if(get_post_status($target)!=='publish'||get_post_type($target)!==$expected){self::$unknown=true;continue;}
                self::depend(($match[1]==='listing'?'listing:':'template:').$target);
                if(!isset($seen[$target]))$pending[]=$target;
            }
        }
    }
    public static function elementor_widget($widget): void {
        if(!self::$collecting||!is_object($widget)||!method_exists($widget,'get_name'))return;
        // Actual Elementor document identity includes theme and nested templates.
        if(is_callable([$widget,'get_document']))try{
            $doc=$widget->get_document();
            if(is_object($doc)&&is_callable([$doc,'get_main_id']))self::document_root((int)$doc->get_main_id());
        }catch(\Throwable $e){self::$unknown=true;}
        $name=(string)$widget->get_name();
        if(!in_array($name,['template','global','global-widget','jet-listing-grid'],true))return;
        if(!method_exists($widget,'get_settings_for_display'))return;
        $settings=(array)$widget->get_settings_for_display();
        foreach(['template_id','listing_id','lisitng_id'] as $k){
            $id=absint($settings[$k]??0);
            if($id){self::depend(($k==='template_id'?'template:':'listing:').$id);self::document_root($id);}
        }
    }
    public static function terms_changed($postId,$terms,$ttids,$taxonomy,$append,$oldTtids): void {
        $postId=absint($postId);
        $tax=sanitize_key((string)$taxonomy);
        $type=$postId?get_post_type($postId):'';
        $object=$type?get_post_type_object($type):null;
        if(!$tax||!$object||empty($object->public))return;
        $newSet=array_values(array_unique(array_filter(array_map('absint',(array)$ttids))));
        $oldSet=array_values(array_unique(array_filter(array_map('absint',(array)$oldTtids))));
        sort($newSet);sort($oldSet);
        if($newSet===$oldSet)return;
        $all=array_values(array_unique(array_merge($newSet,$oldSet)));
        if(!$all)return;
        global $wpdb;
        $deps=['post:'.$postId,'query_pt:'.$type,'query_taxonomy:'.$tax];
        $incomplete=false;
        foreach(array_chunk($all,64) as $chunk){
            if(!self::collection_has_headroom()){$incomplete=true;break;}
            $placeholders=implode(',',array_fill(0,count($chunk),'%d'));
            $termIds=$wpdb->get_col($wpdb->prepare(
                "SELECT term_id FROM {$wpdb->term_taxonomy}
                 WHERE taxonomy=%s AND term_taxonomy_id IN ($placeholders)",$tax,...$chunk));
            if(!is_array($termIds)||$wpdb->last_error!==''||count($termIds)!==count($chunk))$incomplete=true;
            foreach((array)$termIds as $tid){
                $tid=absint($tid);if(!$tid){$incomplete=true;continue;}
                $deps[]='term:'.$tax.':'.$tid;
                $deps[]='query_tax:'.$tax.':'.$tid;
            }
        }
        if($incomplete&&self::ready())self::emergency_guard('term_membership_lookup_incomplete');
        self::invalidate($deps,'object_terms_change');
    }
    private static function query_signature($query): array {
        if(!is_object($query)||!isset($query->id,$query->query_type)||!is_array($query->final_query??null))
            return ['supported'=>false];
        $type=(string)$query->query_type;
        if(!in_array($type,['posts','terms'],true))return ['supported'=>false];
        $args=$query->final_query;
        $id=absint($query->id);
        if(!$id)return ['supported'=>false];
        $deps=['query_id:'.$id];
        if($type==='posts'){
            // Metadata-driven membership/order can change without save_post;
            // never certify such a query from post+term hooks alone.
            foreach(['meta_query','meta_key','meta_value','meta_value_num',
                'comment_count','suppress_filters','post_password'] as $key)
                if(!empty($args[$key]))return ['supported'=>false];
            $orderby=$args['orderby']??'date';
            if(is_array($orderby) || (is_string($orderby)
                && preg_match('/(?:meta|rand|comment|relevance|price|rating|views|stock)/i',$orderby)))
                return ['supported'=>false];
            $statuses=array_values(array_unique((array)($args['post_status']??['publish'])));
            if(count($statuses)!==1||$statuses[0]!=='publish')return ['supported'=>false];
            $types=(array)($args['post_type']??[]);
            if(!$types||count($types)>5)return ['supported'=>false];
            foreach($types as $pt){
                if(!is_string($pt)||!preg_match('/^[a-z0-9_-]{2,60}$/D',$pt)
                    ||preg_match('/(?:rate|booking|order|price|product|customer|stock|supplier)/i',$pt))
                    return ['supported'=>false];
            }
            $taxes=$args['tax_query']??[];
            if(!is_array($taxes))return ['supported'=>false];
            $filterCount=0;
            foreach($taxes as $key=>$item) {
                if($key==='relation'){
                    if($item!=='AND')return ['supported'=>false];
                    continue;
                }
                // Nested OR/NOT IN and non-term-ID operators need broader
                // fallback; a missed future member would serve stale data.
                if(!is_array($item)||!isset($item['taxonomy']))return ['supported'=>false];
                $tax=(string)$item['taxonomy'];
                if(!preg_match('/^[a-z0-9_-]{2,60}$/D',$tax)
                    ||($item['field']??'term_id')!=='term_id'
                    ||($item['operator']??'IN')!=='IN')return ['supported'=>false];
                $terms=$item['terms']??null;
                if(!is_array($terms)||!$terms||count($terms)>40)return ['supported'=>false];
                foreach($terms as $term){
                    if(!(is_int($term)&&$term>0) &&
                       !(is_string($term)&&ctype_digit($term)&&(int)$term>0))
                        return ['supported'=>false];
                    $deps[]='query_tax:'.$tax.':'.(int)$term;
                }
                ++$filterCount;
                if($filterCount>5)return ['supported'=>false];
            }
            // Unfiltered membership may change whenever any post of a type
            // changes. Tax-filtered membership changes are tracked by its
            // old/new term IDs on save and set_object_terms.
            if($filterCount===0)
                foreach($types as $pt)$deps[]='query_pt:'.$pt;
        }else{
            $taxes=(array)($args['taxonomy']??[]);
            if(!$taxes||count($taxes)>10)return ['supported'=>false];
            // Term visibility can depend on associated post counts. The
            // taxonomy-wide invalidation hook tracks those updates.
            foreach($taxes as $tax){
                if(!is_string($tax)||!preg_match('/^[a-z0-9_-]{2,60}$/D',$tax))
                    return ['supported'=>false];
                $deps[]='query_taxonomy:'.$tax;
            }
        }
        $encoded=wp_json_encode($args);
        if(!is_string($encoded)||strlen($encoded)>12288)return ['supported'=>false];
        return ['supported'=>true,
            'hash'=>self::hash($type.'|'.$id.'|'.$encoded),
            'dependencies'=>array_values(array_unique($deps))];
    }
    public static function unknown_query_policy($query): void {
        if(!self::ready()||!is_object($query)||empty($query->cache_query))return;
        $p=self::policy(['query_id'=>absint($query->id??0)]);
        if(($p['unknown']??'')!=='no_cache'||($p['strategy']??'')==='legacy_post_type')return;
        $signature=self::query_signature($query);
        $decision=['cache'=>true,'ttl'=>max(300,(int)($query->cache_expires??900))];
        if(empty($signature['supported'])||self::authority($query,$decision)!=='dependency'){
            $query->cache_query=false;
            $query->cache_expires=0;
        }
    }
    public static function observe_query($query): void {
        if(!self::$collecting||!self::ready())return;
        // Resource pressure keeps the graph partial; query count does not.
        if(!self::collection_has_headroom()){self::$unknown=true;return;}
        if(function_exists('mad4b_render_query_policy')){
            $eligible=mad4b_render_query_policy($query);
            if(empty($eligible['cache']))return;
        }
        $info=self::query_signature($query);
        if(!$info['supported']){self::$unknown=true;return;}
        $qKey=$info['hash'];
        self::depend('query:'.$qKey);
        self::$queries[$qKey]=$info['dependencies'];
        foreach($info['dependencies'] as $dep)self::depend($dep);
    }
    /** Resolve the actual cache-key owner. No graph proof means safe legacy. */
    public static function authority($query,array $decision): string {
        if(!self::ready() || empty($decision['cache']) || !is_object($query))
            return 'legacy';
        if(class_exists('MAD4B_Published_Content_Scope_Cache',false)
           && !MAD4B_Published_Content_Scope_Cache::hybrid_eligible())return 'legacy';
        $id=absint($query->id??0);
        if(!$id)return 'legacy';
        $ctx=['query_id'=>$id,'query_kind'=>'query_builder'];
        // Local company policy can target only one WPML language or device
        // while the Governor still isolates Query groups by language.
        $lang=(string)apply_filters('wpml_current_language','');
        if(preg_match('/^[a-z]{2}(?:-[a-z]{2})?$/iD',$lang))
            $ctx['language']=strtolower($lang);
        if(class_exists('MAD4B_Company_Policy_Registry_V2',false)){
            $device=MAD4B_Company_Policy_Registry_V2::device();
            if(in_array($device,['mobile','tablet','desktop'],true))
                $ctx['device']=$device;
        }
        foreach(['listing_id','widget_id','template_family_id'] as $k){
            $value=$query->$k??null;
            if($k==='widget_id'){
                if(is_string($value)&&preg_match('/^[a-z0-9_-]{1,64}$/D',$value))$ctx[$k]=$value;
            }elseif(is_numeric($value)&&absint($value)>0)$ctx[$k]=absint($value);
        }
        $p=self::policy($ctx);
        if(!in_array(($p['strategy']??'legacy_post_type'),['hybrid','page_fragment_query'],true))
            return 'legacy';
        $info=self::query_signature($query);
        if(empty($info['supported']) || empty($info['dependencies']))return 'legacy';
        if(!wp_using_ext_object_cache())return 'legacy';
        // A cached Query result can outlive a missing manifest. Require every
        // predicate edge to remain valid longer than the result's own TTL.
        $ttl=max(300,min(30*DAY_IN_SECONDS,(int)($decision['ttl']??900)));
        $proofKey='authority-'.$info['hash'].'-'.$ttl;
        $memo=wp_cache_get($proofKey,self::GROUP);
        if($memo==='complete')return 'dependency';
        if($memo==='unproven')return 'legacy';
        global $wpdb;$pages=self::table('pages');$edges=self::table('edges');
        $horizon=$ttl+120;
        $row=$wpdb->get_row($wpdb->prepare(
            "SELECT coverage FROM $pages WHERE page_hash=%s AND node_kind='query'
             AND coverage='complete' AND expires_at>DATE_ADD(UTC_TIMESTAMP(),INTERVAL %d SECOND)",
            $info['hash'],$horizon),ARRAY_A);
        if(!is_array($row)){
            wp_cache_set($proofKey,'unproven',self::GROUP,30);
            return 'legacy';
        }
        $required=array_values(array_unique(array_map([self::class,'hash'],$info['dependencies'])));
        $placeholders=implode(',',array_fill(0,count($required),'%s'));
        $params=array_merge([$info['hash']],$required,[$horizon]);
        $matched=(int)$wpdb->get_var($wpdb->prepare(
            "SELECT COUNT(DISTINCT dep_hash) FROM $edges
             WHERE page_hash=%s AND dep_hash IN ($placeholders)
               AND expires_at>DATE_ADD(UTC_TIMESTAMP(),INTERVAL %d SECOND)",...$params));
        if($matched!==count($required)||$wpdb->last_error!==''){
            wp_cache_set($proofKey,'unproven',self::GROUP,30);
            return 'legacy';
        }
        wp_cache_set($proofKey,'complete',self::GROUP,90);
        return 'dependency';
    }
    /** Read both native source fences from the current database, not the
     * request-local or persistent WordPress option cache. No option writes. */
    private static function source_revision(bool $currentRead=false): ?array {
        global $wpdb;
        $cssKey='mad4b_css_ai_epoch_v1';$guardKey='mad4b_page_dependency_guard_epoch_v1';
        $rows=$wpdb->get_results($wpdb->prepare(
            "SELECT option_name,option_value FROM {$wpdb->options} WHERE option_name IN (%s,%s)".($currentRead?' LOCK IN SHARE MODE':''),
            $cssKey,$guardKey),ARRAY_A);
        if(!is_array($rows)||$wpdb->last_error!=='')return null;
        $values=[];
        foreach($rows as $row){
            $key=$row['option_name']??null;$value=$row['option_value']??null;
            if(!is_string($key)||!in_array($key,[$cssKey,$guardKey],true)
                ||isset($values[$key])||!is_string($value))return null;
            $values[$key]=$value;
        }
        $css=$values[$cssKey]??'0';$guard=$values[$guardKey]??'initial';
        if(!preg_match('/^(?:0|[1-9][0-9]*)$/D',$css)||(string)(int)$css!==$css
            ||($guard!=='initial'&&!preg_match('/^[a-f0-9]{20}$/D',$guard)))return null;
        return ['css_epoch'=>(int)$css,'guard_epoch'=>$guard];
    }
    /** Internal positive-observation stamp, stored atomically with page edges.
     * Not an authored dependency or evidence of complete coverage. */
    private static function source_stamp(array $revision): string {
        return 'source_revision:'.self::hash(serialize([$revision['css_epoch'],$revision['guard_epoch']]));
    }
    private static function collection_revision_matches(bool $currentRead=false): bool {
        return self::$collectionRevision!==null&&self::source_revision($currentRead)===self::$collectionRevision;
    }
    public static function guard_epoch(): string {
        return (string)get_option('mad4b_page_dependency_guard_epoch_v1','initial');
    }
    private static function emergency_guard(string $reason): void {
        $new=hash('sha256',microtime(true).'|'.wp_rand(1,PHP_INT_MAX).'|'.$reason);
        update_option('mad4b_page_dependency_guard_epoch_v1',substr($new,0,20),false);
        do_action('mad4b/page_dependency/guard_bumped',$reason);
    }
    /** In hybrid mode the old type-wide epoch is replaced for proven queries. */
    public static function query_version($version,$query,$decision): string {
        if(self::authority($query,(array)$decision)!=='dependency')return (string)$version;
        $info=self::query_signature($query);
        if(empty($info['supported']))return (string)$version;
        // Hybrid namespace prevents reuse of pre-migration mixed-key cache.
        return (string)$version.':hybrid-graph-v1:'.self::guard_epoch().
            ':'.substr($info['hash'],0,18).':'.self::epoch($info['hash']);
    }
    public static function epoch(string $hash): int {
        if(!self::ready()||!preg_match('/^[a-f0-9]{64}$/D',$hash))return 1;
        $key='epoch-'.$hash;
        $v=wp_cache_get($key,self::GROUP);
        if(is_int($v)&&$v>=1)return $v;
        global $wpdb;$table=self::table('pages');
        $n=$wpdb->get_var($wpdb->prepare("SELECT epoch FROM $table WHERE page_hash=%s",$hash));
        $v=max(1,(int)$n);
        wp_cache_set($key,$v,self::GROUP,90);
        return $v;
    }
    /** Preserve the same prepared values, unique edges and enclosing
     * transaction. Bound packet size and verify each affected-row count. */
    private static function insert_edges(string $table,string $hash,array $deps,string $expiry): bool {
        global $wpdb;
        foreach(array_chunk(array_keys($deps),64) as $chunk){
            $values=[];$args=[];
            foreach($chunk as $dep){
                $values[]='(%s,%s,%s,%s)';
                array_push($args,self::hash($dep),$hash,$dep,$expiry);
            }
            $sql="INSERT INTO $table (dep_hash,page_hash,dep_key,expires_at) VALUES ".implode(',',$values);
            if($wpdb->query($wpdb->prepare($sql,$args))!==count($chunk))return false;
        }
        return true;
    }
    private static function persist_node(string $hash,string $path,string $lang,string $device,
                                         string $kind,array $deps,bool $complete): bool {
        if(!self::ready()||!$deps||self::$collectionRevision===null)return false;
        global $wpdb;
        $pages=self::table('pages');$edges=self::table('edges');
        // Query governor permits up to 30-day cache TTL. Keep query epochs
        // and predicates 35 days so stale cache groups can never reappear
        // due to this graph row expiring first.
        $seconds=$kind==='query'?35*DAY_IN_SECONDS
            :3600*max(24,min(168,(int)(self::policy()['ttl_hours']??48)));
        $now=gmdate('Y-m-d H:i:s');$expiry=gmdate('Y-m-d H:i:s',time()+$seconds);
        // A per-node short Redis lock reduces work across PHP workers, not a
        // distributed page-render lock. Existing Nginx lock remains independent.
        $lock='persist-'.$hash;
        $throttle='persist-throttle-'.$hash;
        // A page's old throttle must not suppress the first observation of
        // a new source revision. Preserve query-node throttle semantics.
        $throttleValue=$kind==='page'?self::source_stamp(self::$collectionRevision):1;
        $previousThrottle=wp_cache_get($throttle,self::GROUP);
        if($kind==='page'?$previousThrottle===$throttleValue:(bool)$previousThrottle)return false;
        if(!self::collection_revision_matches())return false;
        if($kind==='query') {
            // Bound steady-state MariaDB growth. Existing verified query
            // nodes can be refreshed even after the cap is reached.
            $count=wp_cache_get('query-node-budget',self::GROUP);
            if(!is_int($count)) {
                $count=(int)$wpdb->get_var("SELECT COUNT(*) FROM $pages WHERE node_kind='query'");
                wp_cache_set('query-node-budget',$count,self::GROUP,120);
            }
            if($count>=8000) {
                $exists=$wpdb->get_var($wpdb->prepare(
                    "SELECT 1 FROM $pages WHERE page_hash=%s LIMIT 1",$hash));
                if(!$exists)return false;
            }
        }
        if(!wp_cache_add($lock,1,self::GROUP,25))return false;
        try{
            if ($wpdb->query('START TRANSACTION') === false) return false;
            $saved = $wpdb->query($wpdb->prepare(
                "INSERT INTO $pages (page_hash,page_path,language,device,node_kind,epoch,hit_count,coverage,updated_at,expires_at)
                 VALUES (%s,%s,%s,%s,%s,1,1,%s,%s,%s)
                 ON DUPLICATE KEY UPDATE page_path=VALUES(page_path),language=VALUES(language),
                 device=VALUES(device),node_kind=VALUES(node_kind),hit_count=hit_count+1,
                 coverage=VALUES(coverage),updated_at=VALUES(updated_at),expires_at=VALUES(expires_at)",
                $hash,$path,$lang,$device,$kind,$complete?'complete':'unknown',$now,$expiry));
            if ($saved === false || $wpdb->query($wpdb->prepare("DELETE FROM $edges WHERE page_hash=%s",$hash)) === false) {
                $wpdb->query('ROLLBACK'); return false;
            }
            if($kind==='page')$deps[self::source_stamp(self::$collectionRevision)]=true;
            if(!self::insert_edges($edges,$hash,$deps,$expiry)){
                $wpdb->query('ROLLBACK');return false;
            }
            // A locking current read avoids a stale REPEATABLE READ snapshot.
            if(!self::collection_revision_matches(true)){
                $wpdb->query('ROLLBACK');return false;
            }
            if ($wpdb->query('COMMIT') === false) { $wpdb->query('ROLLBACK'); return false; }
            wp_cache_set($throttle,$throttleValue,self::GROUP,$kind==='query'?1800:120);
            if($kind==='query')wp_cache_delete('query-node-budget',self::GROUP);
            return true;
        }finally{wp_cache_delete($lock,self::GROUP);}
    }
    public static function finish(): void {
        if(!self::$collecting)return;
        self::expand_document_roots();
        self::$collecting=false;
        if(!self::collection_revision_matches()){
            self::$collectionRevisionRejected=true;
            self::$queries=[];self::$edges=[];self::$document_roots=[];
            return;
        }
        // Persist query nodes as graph entries even for queries with empty
        // results; predicate dependencies are required for newly published posts.
        foreach(self::$queries as $hash=>$keys){
            $deps=array_fill_keys($keys,true);
            self::persist_node($hash,'/_mad4b_query/'.$hash,self::$lang,self::$device,'query',$deps,true);
        }
        // Coverage is intentionally partial: Elementor/JetEngine or shortcodes
        // can produce indirect edges not proven by render callbacks. Do not
        // label this page complete or suppress legacy fallback on that basis.
        self::persist_node(self::$pageKey,self::$path,self::$lang,self::$device,'page',
            self::$edges,false);
        self::$collectionRevisionRejected=!self::collection_revision_matches();
        self::$queries=[];self::$edges=[];self::$document_roots=[];
    }
    /** The native generation coordinator must acknowledge the entire
     * submitted batch. An OK string alone is not an eviction receipt. */
    private static function qualify_origin_batch($reply,int $expected): bool {
        if($expected<1||!is_array($reply)||($reply['status']??null)!=='ok'||
            ($reply['paths']??null)!==$expected||($reply['versioned']??null)!==$expected||
            !is_int($reply['removed']??null)||$reply['removed']<0)return false;
        $duration=$reply['duration_ms']??null;
        return (is_int($duration)||is_float($duration))&&is_finite((float)$duration)&&$duration>=0;
    }

    /** Both adapters are supported on every site; select an observed local capability. */
    public static function origin_provider_status(): array {
        $configured=function_exists('get_option')?get_option('mad4b_cache_origin_provider_v1','auto'):'auto';
        $endpoint=defined('WP_CONTENT_DIR')?WP_CONTENT_DIR.'/.mad4b-purge/origin.sock':'';
        if($endpoint!=='')clearstatcache(true,$endpoint);
        $available=[
            'path_generation'=>$endpoint!==''&&!is_link($endpoint)&&@filetype($endpoint)==='socket',
            'native_litespeed_web'=>defined('LSCWP_V')&&function_exists('has_action')&&has_action('litespeed_purge_url')!==false&&is_callable(['MAD4B_Cache_Lifecycle_V1','queue_urls']),
        ];
        $selected='unavailable';$reason='no_local_provider';
        if($configured==='auto'){
            foreach($available as $provider=>$ready)if($ready){$selected=$provider;$reason='auto_detected';break;}
        }elseif(is_string($configured)&&array_key_exists($configured,$available)){
            $reason='configured_provider_unavailable';
            if($available[$configured]){$selected=$configured;$reason='explicit_selection';}
        }else{$reason='invalid_provider_configuration';}
        return ['contract'=>'mad4b.cache.origin-provider-selection.v1',
            'configured'=>is_string($configured)?$configured:null,
            'supported'=>array_keys($available),'available'=>$available,'selected'=>$selected,
            'reason'=>$reason,'provider_receipt_verified'=>false,'fresh_response_verified'=>false];
    }
    public static function origin_provider(): string {
        return self::origin_provider_status()['selected'];
    }
    private static function origin_url(string $path): ?string {
        if($path===''||!str_starts_with($path,'/')||preg_match('/[?#\\x00-\\x20\\x7f]/',$path)||preg_match('/%(?![a-f0-9]{2})/i',$path))return null;
        $decoded=rawurldecode($path);
        if(str_contains($decoded,'//')||str_contains($decoded,chr(92))||preg_match('~(?:^|/)\\.{1,2}(?:/|$)~',$decoded)||preg_match('/[?#\\x00-\\x1f\\x7f]/',$decoded))return null;
        $url=rtrim((string)get_option('home'),'/').$path;
        return MAD4B_Cache_Lifecycle_V1::safe_url($url)?$url:null;
    }
    private static function purge_origin(array $paths, array $deps, string $cause = 'unspecified'): array {
        foreach ($deps as $dep) {
            $url = null;
            if (preg_match('/^term:([a-z0-9_-]+):([0-9]+)$/D', $dep, $m)) {
                $url = get_term_link((int)$m[2], $m[1]);
            } elseif (preg_match('/^post:([0-9]+)$/D', $dep, $m) && get_post_status((int)$m[1]) === 'publish') {
                $url = get_permalink((int)$m[1]);
            }
            if (is_string($url) && wp_parse_url($url, PHP_URL_HOST) === wp_parse_url(home_url(), PHP_URL_HOST)) {
                $paths[] = wp_parse_url($url, PHP_URL_PATH);
            }
        }
        $paths = array_values(array_unique(array_filter($paths, 'is_string')));
        $result = ['status'=>'ok','paths'=>0,'removed'=>0,'versioned'=>0,'duration_ms'=>0,
            'requested_paths'=>count($paths),'generation_acknowledged'=>false,'fresh_response_verified'=>false];
        $provider=self::origin_provider();
        $result['provider']=$provider;
        if(!$paths){$result['status']='no_paths';return $result;}
        if($provider==='native_litespeed_web'){
            $urls=[];
            foreach($paths as $path){$url=self::origin_url($path);if($url===null){$result['status']='invalid_path';return $result;}$urls[]=$url;}
            $queued=MAD4B_Cache_Lifecycle_V1::queue_urls($urls,'page_dependency_origin');
            $result['queued_paths']=count($queued);
            $result['status']=count($queued)===count($urls)?'queued_native_litespeed':'queue_incomplete';
            // Durable intent is not a generation acknowledgement or fresh HTTP proof.
            return $result;
        }
        if($provider==='unavailable'){$result['status']='unavailable';return $result;}
        if(defined('WP_CONTENT_DIR')){
            $bt=[];
            foreach(array_slice(debug_backtrace(DEBUG_BACKTRACE_IGNORE_ARGS,8),1) as $frame){
                $fn=($frame['class']??'').($frame['type']??'').($frame['function']??'');
                $loc=isset($frame['file'])?basename($frame['file']).':'.($frame['line']??0):'';
                $bt[]=trim($fn.($loc!==''?'@'.$loc:''));
            }
            $logLine=(function_exists('wp_json_encode')?wp_json_encode([
                'ts'=>gmdate('c'),'sapi'=>PHP_SAPI,'cause'=>(function_exists('sanitize_key')?sanitize_key($cause):$cause),
                'paths_count'=>count($paths),'sample_paths'=>array_slice($paths,0,3),
                'sample_deps'=>array_slice($deps,0,5),'bt'=>$bt,
            ],JSON_UNESCAPED_SLASHES|JSON_UNESCAPED_UNICODE):json_encode([
                'ts'=>gmdate('c'),'sapi'=>PHP_SAPI,'cause'=>$cause,
                'paths_count'=>count($paths),'sample_paths'=>array_slice($paths,0,3),
                'sample_deps'=>array_slice($deps,0,5),'bt'=>$bt,
            ]))."\n";
            if((defined('MAD4B_DIAG_PURGE_LOG')&&MAD4B_DIAG_PURGE_LOG)||is_file(WP_CONTENT_DIR.'/.mad4b-purge/.diag-enabled')){@file_put_contents(WP_CONTENT_DIR.'/.mad4b-purge/origin-callers.log',$logLine,FILE_APPEND|LOCK_EX);}
        }
        foreach (array_chunk($paths, 80) as $batch) {
            $socket = @stream_socket_client('unix://'.WP_CONTENT_DIR.'/.mad4b-purge/origin.sock', $errno, $error, 2);
            if (!$socket) { $result['status']='unavailable'; break; }
            stream_set_timeout($socket, 5);
            $line = wp_json_encode($batch)."\n";
            $written = fwrite($socket, $line);
            $reply = $written === strlen($line) ? json_decode((string)fgets($socket, 4096),true) : null;
            fclose($socket);
            if (!self::qualify_origin_batch($reply,count($batch))) {
                $result['status']='unverified_receipt'; break;
            }
            $result['paths'] += (int)$reply['paths'];
            $result['removed'] += (int)$reply['removed'];
            $result['versioned'] += (int)($reply['versioned'] ?? 0);
            $result['duration_ms'] += (float)($reply['duration_ms'] ?? 0);
        }
        $result['generation_acknowledged']=$result['status']==='ok'&&$result['requested_paths']>0&&
            $result['paths']===$result['requested_paths']&&$result['versioned']===$result['requested_paths'];
        return $result;
    }

    /** Exact positive matches, with keyset pagination and bounded SQL packets.
     * The inventory remains partial when resources or a read fail. No node
     * epochs are changed until the lookup completes. Unknown page coverage
     * still requires legacy fallback, even after every observed match is read. */
    private static function affected_nodes(array $deps): array {
        global $wpdb;$pages=self::table('pages');$edges=self::table('edges');
        $nodes=[];
        foreach(array_chunk(array_map([self::class,'hash'],$deps),64) as $hashes){
            $cursor='';
            $placeholders=implode(',',array_fill(0,count($hashes),'%s'));
            do {
                if(!self::collection_has_headroom())return ['status'=>'graph_lookup_resource_pressure','nodes'=>[]];
                $sql=$wpdb->prepare(
                    "SELECT DISTINCT e.page_hash,p.page_path,p.node_kind,p.coverage
                     FROM $edges e JOIN $pages p ON p.page_hash=e.page_hash
                     WHERE e.dep_hash IN ($placeholders) AND e.expires_at>UTC_TIMESTAMP()
                       AND p.expires_at>UTC_TIMESTAMP() AND e.page_hash>%s
                     ORDER BY e.page_hash ASC LIMIT ".self::LOOKUP_BATCH,
                    ...array_merge($hashes,[$cursor]));
                $rows=$wpdb->get_results($sql,ARRAY_A);
                if(!is_array($rows)||$wpdb->last_error!==''||count($rows)>self::LOOKUP_BATCH)
                    return ['status'=>'graph_lookup_failed','nodes'=>[]];
                foreach($rows as $row){
                    $hash=$row['page_hash']??'';
                    if(!is_string($hash)||!preg_match('/^[a-f0-9]{64}$/D',$hash)||strcmp($hash,$cursor)<=0
                        ||!is_string($row['page_path']??null)||!in_array($row['node_kind']??null,['page','query'],true)
                        ||!in_array($row['coverage']??null,['complete','unknown'],true))
                        return ['status'=>'graph_lookup_inconsistent','nodes'=>[]];
                    if(isset($nodes[$hash])&&$nodes[$hash]!==$row)
                        return ['status'=>'graph_lookup_inconsistent','nodes'=>[]];
                    $nodes[$hash]=$row;$cursor=$hash;
                }
            }while(count($rows)===self::LOOKUP_BATCH);
        }
        return ['status'=>'ok','nodes'=>array_values($nodes)];
    }

    public static function invalidate(array $deps,string $cause='manual'): array {
        if(!self::ready())return ['status'=>'schema_not_ready','affected'=>0,'fallback'=>true];
        $deps=array_map([self::class,'normalize_dependency'],$deps);
        $deps=array_values(array_unique(array_filter($deps,static fn($d)=>is_string($d)&&
            strlen($d)<=190&&preg_match('/^[a-z0-9:._|\/-]+$/i',$d))));
        if(!$deps)return ['status'=>'unknown','affected'=>0,'fallback'=>true];
        global $wpdb;$pages=self::table('pages');
        $lookup=self::affected_nodes($deps);
        if($lookup['status']!=='ok'){
            self::emergency_guard($lookup['status']);
            return ['status'=>$lookup['status'],'affected'=>0,'fallback'=>true,
                'hybrid_guard_bumped'=>true];
        }
        $hits=$lookup['nodes'];
        $unknown=false;$changed=[];
        foreach($hits as $row){
            if(($row['coverage']??'unknown')!=='complete')$unknown=true;
            $hash=(string)$row['page_hash'];
            $changedRows=$wpdb->query($wpdb->prepare(
                "UPDATE $pages SET epoch=epoch+1,updated_at=UTC_TIMESTAMP()
                 WHERE page_hash=%s",$hash));
            if($changedRows!==1){
                self::emergency_guard('epoch_update_failed');
                return ['status'=>'epoch_update_failed','affected'=>count($changed),
                    'fallback'=>true,'hybrid_guard_bumped'=>true];
            }
            wp_cache_delete('epoch-'.$hash,self::GROUP);
            wp_cache_delete('persist-throttle-'.$hash,self::GROUP);
            $changed[]=['kind'=>$row['node_kind'],'path'=>$row['page_path'],'hash'=>$hash];
        }
        if(($policy=self::policy()) && ($policy['refresh']??'off')==='low_priority') {
            $budget=max(0,min(2,(int)($policy['max_refresh']??2)));
            $pageHits=array_values(array_filter($changed,static fn($c)=>
                ($c['kind']??'')==='page' && self::safe_origin_path((string)($c['path']??''))));
            $pageHits=array_slice($pageHits,0,$budget);
            foreach($pageHits as $hit) {
                $id='warm-'.$hit['hash'];
                if(!wp_cache_add($id,1,self::GROUP,120))continue;
                wp_schedule_single_event(time()+35,'mad4b/page_dependency/refresh',[$hit['hash']]);
            }
        }
        $receipt=['contract'=>'mad4b.page-dependency.invalidate.v1',
            'at'=>gmdate('c'),'cause'=>(function_exists('sanitize_key')?sanitize_key($cause):$cause),
            'dependencies'=>$deps,'affected'=>count($changed),
            'affected_nodes'=>array_slice($changed,0,25),
            'coverage_unknown'=>$unknown,
            'fallback'=>!$hits||$unknown,
            'fastcgi_coordinator'=>'path_generation',
            'origin_purge'=>self::purge_origin(array_column(array_filter($changed,static fn($n)=>$n['kind']==='page'),'path'),$deps,sanitize_key($cause)),
        ];
        $existing=(array)get_option(self::RECEIPTS,[]);
        $existing[]=$receipt;
        update_option(self::RECEIPTS,array_slice($existing,-30),false);
        do_action('mad4b/page_dependency/invalidation_receipt',$receipt);
        return $receipt;
    }
    /**
     * Reuse Nginx's verified public HTML cache. Never send bypass, cookies,
     * market, currency or Authorization headers. Only canonical public Tour
     * pages on this company's exact HTTPS host may be requested.
     */
    private static function safe_origin_path(string $path): bool {
        if(strlen($path)>200 || !str_starts_with($path,'/')
            || str_contains($path,'//') || str_contains($path,chr(0)))return false;
        $decoded=rawurldecode($path);
        if(str_contains($decoded,'..') || str_contains($decoded,'/') && $decoded!==$path
           || str_contains($decoded,chr(0)))return false;
        // Home, Tour archive and Tour Single; WPML languages are URL-scoped.
        // More taxonomies need a separate canonical/consent proof.
        if($path==='/' || preg_match('~^/(?:en|ar|fr|de|es|it)/$~iD',$path))return true;
        if(preg_match('~^/(?:(?:en|ar|fr|de|es|it)/)?tours-and-activities/$~iD',$path))return true;
        return (bool)preg_match('~^/(?:(?:en|ar|fr|de|es|it)/)?tours-and-activities/[a-z0-9-]{1,180}/$~iD',$path);
    }
    private static function request_public_origin(string $url): array {
        $site=(string)wp_parse_url((string)get_option('home',''),PHP_URL_HOST);
        $host=(string)wp_parse_url($url,PHP_URL_HOST);
        $path=(string)wp_parse_url($url,PHP_URL_PATH);
        if($site==='' || !hash_equals(strtolower($site),strtolower($host))
            || wp_parse_url($url,PHP_URL_SCHEME)!=='https'
            || wp_parse_url($url,PHP_URL_QUERY)!==null
            || wp_parse_url($url,PHP_URL_FRAGMENT)!==null
            || !self::safe_origin_path($path))
            return ['status'=>'rejected_path'];
        $response=wp_safe_remote_get($url,[
            'timeout'=>12,'redirection'=>0,'blocking'=>true,'sslverify'=>true,
            'cookies'=>[],
            'headers'=>[
                'User-Agent'=>'MAD4B-Page-Dependency-Origin-Warmer/0.6',
                'Accept'=>'text/html',
            ],
        ]);
        if(is_wp_error($response))return ['status'=>'network_failed'];
        $code=(int)wp_remote_retrieve_response_code($response);
        $control=strtolower((string)wp_remote_retrieve_header($response,'cache-control'));
        $setCookie=wp_remote_retrieve_header($response,'set-cookie');
        $origin=strtoupper((string)wp_remote_retrieve_header($response,'x-wayfa-origin-cache'));
        if($origin==='')$origin=strtoupper((string)wp_remote_retrieve_header($response,'x-mad4b-preset-cache'));
        if($code!==200)return ['status'=>'http_failed','http_code'=>$code];
        if(!preg_match('/(?:^|[\s,])public(?:[\s,]|$)/',$control)
            ||preg_match('/private|no-store|no-cache/i',$control)
            ||!empty($setCookie))
            return ['status'=>'not_public','http_code'=>$code];
        if(!in_array($origin,['MISS','HIT','STALE','UPDATING','EXPIRED'],true))
            return ['status'=>'origin_unconfirmed','http_code'=>$code];
        return ['status'=>'confirmed_public','http_code'=>200,'cache_status'=>$origin];
    }
    public static function refresh(string $hash): void {
        if(!self::ready()||(self::policy()['refresh']??'off')!=='low_priority'
            ||!preg_match('/^[a-f0-9]{64}$/D',$hash))return;
        if(!wp_cache_add('refresh-lock-'.$hash,1,self::GROUP,65))return;
        try{
            global $wpdb;$pages=self::table('pages');
            $node=$wpdb->get_row($wpdb->prepare(
                "SELECT page_path,coverage,node_kind FROM $pages
                 WHERE page_hash=%s AND expires_at>UTC_TIMESTAMP()",$hash),ARRAY_A);
            if(!is_array($node)||($node['node_kind']??'')!=='page')return;
            $path=(string)($node['page_path']??'');
            if(!self::safe_origin_path($path))return;
            $url=home_url($path);
            if(wp_parse_url($url,PHP_URL_HOST)!==wp_parse_url(home_url('/'),PHP_URL_HOST))return;
            // Never make a cold PHP render worse during server saturation.
            // This request warms only canonical anonymous public HTML and
            // reuses the site's existing Nginx FastCGI policy, not a new cache.
            $load=function_exists('sys_getloadavg')?sys_getloadavg():false;
            if(is_array($load)&&isset($load[0])&&(float)$load[0]>=6.0){
                do_action('mad4b/page_dependency/refresh_result',[
                    'page_hash'=>$hash,'status'=>'skipped_cpu_pressure',
                    'http_code'=>null,'at'=>gmdate('c')]);
                return;
            }
            $result=self::request_public_origin($url);
            do_action('mad4b/page_dependency/refresh_result',[
                'page_hash'=>$hash,'status'=>$result['status'],
                'http_code'=>$result['http_code']??null,
                'cache_status'=>$result['cache_status']??null,
                'at'=>gmdate('c'),
            ]);
        }finally{wp_cache_delete('refresh-lock-'.$hash,self::GROUP);}
    }
    public static function prune(): void {
        if(!self::ready())return;
        global $wpdb;
        $pages=self::table('pages');$edges=self::table('edges');
        // Bounded per-cron cleanup; expired graph nodes are never considered
        // evidence of complete query coverage.
        $wpdb->query("DELETE FROM $edges WHERE expires_at < UTC_TIMESTAMP() LIMIT 150");
        $wpdb->query("DELETE FROM $pages WHERE expires_at < UTC_TIMESTAMP() LIMIT 150");
    }
    public static function cron_init(): void {
        if(!wp_next_scheduled('mad4b/page_dependency/prune'))
            wp_schedule_event(time()+3600,'hourly','mad4b/page_dependency/prune');
    }
    public static function event_post($postId): void {
        $postId=absint($postId);
        if(!$postId||wp_is_post_revision($postId))return;
        $type=get_post_type($postId);
        $object=$type?get_post_type_object($type):null;
        if(!$object||empty($object->public))return;
        $deps=['post:'.$postId,'query_pt:'.$type];
        $taxonomies=get_object_taxonomies($type,'names');
        foreach((array)$taxonomies as $tax){
            $deps[]='query_taxonomy:'.$tax;
            $terms=wp_get_object_terms($postId,$tax,['fields'=>'ids']);
            if(is_wp_error($terms)){
                if(self::ready())self::emergency_guard('post_term_lookup_failed');
                continue;
            }
            foreach((array)$terms as $term){
                if(!self::collection_has_headroom()){
                    if(self::ready())self::emergency_guard('post_term_lookup_resource_pressure');
                    break 2;
                }
                $tid=absint($term);if(!$tid)continue;
                $deps[]='term:'.$tax.':'.$tid;
                $deps[]='query_tax:'.$tax.':'.$tid;
            }
        }
        self::invalidate($deps,'post_change');
    }
    // Pre-removal lifecycle: invalidate the ORIGINAL public URL before WP
    // deletes its permalink metadata. save_post does not cover force deletion.
    private static array $removal_seen = [];
    public static function event_before_public_remove($postId): void {
        $postId=absint($postId);
        if(!$postId || isset(self::$removal_seen[$postId]))return;
        $post=get_post($postId);
        if(!$post || $post->post_status!=='publish')return;
        $object=get_post_type_object($post->post_type);
        if(!$object || empty($object->public))return;
        $url=get_permalink($postId);
        $home=(string)wp_parse_url(home_url('/'),PHP_URL_HOST);
        if(!is_string($url) || strtolower((string)wp_parse_url($url,PHP_URL_HOST))!==strtolower($home))return;
        $path=(string)wp_parse_url($url,PHP_URL_PATH);
        if(!preg_match('#^/[a-z0-9/_%-]+/$#iD',$path))return;
        self::$removal_seen[$postId]=true;
        $deps=['post:'.$postId,'query_pt:'.$post->post_type];
        $graph=self::invalidate($deps,'pre_public_remove');
        // Direct path-generation is required even with incomplete graph
        // coverage or while the graph engine is still initializing.
        $origin=self::purge_origin([$path],[],'pre_public_remove');
        do_action('mad4b/page_dependency/pre_remove_receipt',[
            'contract'=>'mad4b.page-dependency.pre-remove.v1',
            'post_id'=>$postId,'path'=>$path,
            'graph_status'=>$graph['status']??'checked',
            'origin_purge'=>$origin
        ]);
    }
    public static function event_before_status_update($postId,$data): void {
        $old=get_post(absint($postId));
        if(!$old || $old->post_status!=='publish' || !is_array($data))return;
        $newStatus=$data['post_status']??$old->post_status;
        $newSlug=$data['post_name']??$old->post_name;
        if($newStatus!=='publish' || ($newSlug!=='' && $newSlug!==$old->post_name))
            self::event_before_public_remove($postId);
    }

    public static function event_term($termId,$ttid,$taxonomy): void {
        $termId=absint($termId);$tax=sanitize_key((string)$taxonomy);
        if(!$termId||!$tax)return;
        self::invalidate(['term:'.$tax.':'.$termId,'query_tax:'.$tax.':'.$termId,
            'query_taxonomy:'.$tax],'term_change');
    }
    public static function event_template($postId): void {
        $postId=absint($postId);$type=get_post_type($postId);
        if(in_array($type,['elementor_library','jet-engine'],true))
            self::invalidate(['template:'.$postId,'listing:'.$postId],'template_change');
    }
    public static function query_context_key(): array {
        return ['page_hash'=>self::$pageKey,'path'=>self::$path,'language'=>self::$lang,'device'=>self::$device];
    }
    public static function summary(): array {
        global $wpdb;
        $out=['contract'=>'mad4b.page-dependency.status.v1','version'=>self::VERSION,
            'policy'=>self::policy(),'schema_ready'=>self::ready(),
            'origin_provider'=>self::origin_provider(),
            'origin_provider_selection'=>self::origin_provider_status(),
            'fastcgi'=>'path_generation',
            'cache_authority'=>'hybrid_certified_query_or_legacy',
            'hybrid_guard_epoch'=>self::guard_epoch(),
            'note'=>'Fragments use existing template/term keys; FastCGI uses selective path eviction and TTL.'];
        if(self::ready()){
            $pages=self::table('pages');$edges=self::table('edges');
            $out['pages']=(int)$wpdb->get_var("SELECT COUNT(*) FROM $pages WHERE node_kind='page' AND expires_at>UTC_TIMESTAMP()");
            $out['queries']=(int)$wpdb->get_var("SELECT COUNT(*) FROM $pages WHERE node_kind='query' AND expires_at>UTC_TIMESTAMP()");
            $out['edges']=(int)$wpdb->get_var("SELECT COUNT(*) FROM $edges WHERE expires_at>UTC_TIMESTAMP()");
        }
        $out['recent_receipts']=array_slice((array)get_option(self::RECEIPTS,[]),-5);
        return $out;
    }
    /** Read-only route observation from the existing graph, never a CSS certificate.
     * Global source and guard revisions remain mandatory qualification inputs.
     * A missing edge is not proof that an authored change is unrelated. */
    public static function route_revision(string $path,string $language,string $device,bool $includeDependencies=false): array {
        $out=['contract'=>'mad4b.page-dependency.route-revision.v1',
            'path'=>$path,'language'=>$language,'device'=>$device,
            'mutation_performed'=>false,'selective_reuse_authorized'=>false];
        if(strlen($path)>500||!str_starts_with($path,'/')||str_contains($path,'//')||str_contains($path,'..')
            ||preg_match('/[?#\x00-\x20\x7f]/',$path)||!preg_match('/^[a-z]{2}(?:-[a-z]{2})?$/iD',$language)
            ||!in_array($device,['mobile','desktop'],true))return $out+['state'=>'invalid_context'];
        if(!self::ready())return $out+['state'=>'schema_not_ready'];
        if(!self::collection_has_headroom())return $out+['state'=>'resource_pressure'];
        $owner='MAD4B_SCP_Adaptive_Asset_Intelligence';
        $identity=is_callable([$owner,'identity'])?$owner::identity():[];
        if(!$identity)return $out+['state'=>'site_identity_unavailable'];
        if(self::$collectionRevisionRejected)return $out+['state'=>'render_revision_changed'];
        $revision=self::source_revision();
        if($revision===null)return $out+['state'=>'source_revision_unavailable'];
        if(self::$collectionRevision!==null&&self::$collectionRevision!==$revision)
            return $out+['state'=>'render_revision_changed'];
        $guard=$revision['guard_epoch'];$global=$revision['css_epoch'];
        if($global<1)return $out+['state'=>'global_revision_unavailable'];
        $hash=self::hash('page|'.$path.'|'.$language.'|'.$device);
        global $wpdb;$pages=self::table('pages');$edges=self::table('edges');
        // One statement gives a consistent observation of node and live edges.
        $rows=$wpdb->get_results($wpdb->prepare(
            "SELECT p.epoch,p.coverage,e.dep_hash,e.dep_key
             FROM $pages p LEFT JOIN $edges e ON e.page_hash=p.page_hash AND e.expires_at>UTC_TIMESTAMP()
             WHERE p.page_hash=%s AND p.page_path=%s AND p.language=%s AND p.device=%s
               AND p.node_kind='page' AND p.expires_at>UTC_TIMESTAMP()
             ORDER BY e.dep_hash ASC",$hash,$path,$language,$device),ARRAY_A);
        if(!is_array($rows)||$wpdb->last_error!=='')return $out+['state'=>'graph_read_failed'];
        if(!$rows)return $out+['state'=>'route_not_observed'];
        if(!self::collection_has_headroom())return $out+['state'=>'resource_pressure'];
        $epoch=(string)($rows[0]['epoch']??'');$coverage=$rows[0]['coverage']??null;
        if(!preg_match('/^[1-9][0-9]*$/D',$epoch)||!in_array($coverage,['unknown','complete'],true))
            return $out+['state'=>'graph_inconsistent'];
        $digest=hash_init('sha256');$last='';$count=0;$stamp=null;$dependencies=[];
        foreach($rows as $row){
            $dep=$row['dep_hash']??null;$key=$row['dep_key']??null;
            if((string)($row['epoch']??'')!==$epoch||($row['coverage']??null)!==$coverage
                ||!is_string($dep)||!is_string($key)||self::hash($key)!==$dep||strcmp($dep,$last)<=0)
                return $out+['state'=>'graph_inconsistent'];
            $last=$dep;
            if(str_starts_with($key,'source_revision:')){
                if($stamp!==null||!preg_match('/^source_revision:[a-f0-9]{64}$/D',$key))
                    return $out+['state'=>'graph_inconsistent'];
                $stamp=$key;continue;
            }
            hash_update($digest,$dep);++$count;
            if($includeDependencies){
                if(!self::collection_has_headroom())return $out+['state'=>'resource_pressure'];
                $dependencies[]=$key;
            }
        }
        if(self::source_revision()!==$revision)
            return $out+['state'=>'source_changed_during_read'];
        if($stamp===null)return $out+['state'=>'graph_source_unbound'];
        if($stamp!==self::source_stamp($revision))return $out+['state'=>'graph_source_stale'];
        if(!$count)return $out+['state'=>'graph_inconsistent'];
        $edgesDigest=hash_final($digest);
        $local=self::hash(serialize([$identity['uuid'],$identity['host'],$identity['environment'],$hash,$epoch,$coverage,$edgesDigest]));
        return $out+['state'=>'observed','site_uuid'=>$identity['uuid'],'site_host'=>$identity['host'],
            'environment'=>$identity['environment'],'graph_epoch'=>$epoch,'coverage'=>$coverage,'edge_count'=>$count,
            'edge_digest'=>$edgesDigest,'route_observation_revision'=>$local,'global_css_epoch'=>$global,
            'guard_epoch'=>$guard,'qualification_revision'=>self::hash(serialize([$local,$global,$guard])),
            'requires_global_epoch'=>true,'runtime_certified'=>false]
            +($includeDependencies?['dependencies'=>$dependencies]:[]);
    }

    /**
     * Exact read-only graph census for cache invalidation previews.
     * It does not change page epochs, cache groups or FastCGI generations.
     * A graph with unknown coverage is never certified as complete.
     */
    public static function impact_census(string $dependency): array {
        if (!self::ready())return ['status'=>'schema_not_ready','mutation_performed'=>false];
        if (!preg_match('/^(?:post:[1-9][0-9]*|template:[1-9][0-9]*|listing:[1-9][0-9]*|term:[a-z0-9_-]+:[1-9][0-9]*|query_pt:[a-z0-9_-]+|query_id:[1-9][0-9]*)$/D',$dependency))
            return ['status'=>'invalid_dependency','mutation_performed'=>false];
        global $wpdb;
        $pages=self::table('pages');$edges=self::table('edges');
        $hash=self::hash($dependency);
        $query=$wpdb->prepare(
            "SELECT p.node_kind,p.coverage,COUNT(*) AS total,
                COUNT(DISTINCT p.page_path) AS distinct_paths
             FROM $edges e JOIN $pages p ON p.page_hash=e.page_hash
             WHERE e.dep_hash=%s AND e.expires_at>UTC_TIMESTAMP()
               AND p.expires_at>UTC_TIMESTAMP()
             GROUP BY p.node_kind,p.coverage",$hash);
        $rows=$wpdb->get_results($query,ARRAY_A);
        if(!is_array($rows) || $wpdb->last_error!=='')
            return ['status'=>'graph_read_unavailable','mutation_performed'=>false];
        $groups=[];$total=0;$unknown=0;
        foreach($rows as $row) {
            $kind=(string)($row['node_kind']??'unknown');
            $coverage=(string)($row['coverage']??'unknown');
            $n=max(0,(int)($row['total']??0));
            $groups[]=['kind'=>$kind,'coverage'=>$coverage,
                       'nodes'=>$n,'distinct_paths'=>max(0,(int)($row['distinct_paths']??0))];
            $total+=$n;
            if($coverage!=='complete')$unknown+=$n;
        }
        return ['contract'=>'mad4b.page-dependency.impact-census.v1',
            'status'=>'ok','dependency'=>$dependency,'total_nodes'=>$total,
            'unknown_coverage_nodes'=>$unknown,
            'complete_nodes'=>$total-$unknown,
            'all_nodes_proven_complete'=>$total>0 && $unknown===0,
            'groups'=>$groups,'mutation_performed'=>false];
    }

    public static function impact_preview(string $dependency): array {
        if(!self::ready())return ['status'=>'schema_not_ready','mutation_performed'=>false];
        if(!preg_match('/^(?:post:[1-9][0-9]*|template:[1-9][0-9]*|listing:[1-9][0-9]*|term:[a-z0-9_-]+:[1-9][0-9]*|query_pt:[a-z0-9_-]+|query_id:[1-9][0-9]*)$/D',$dependency))
            return ['status'=>'invalid_dependency','mutation_performed'=>false];
        global $wpdb;$pages=self::table('pages');$edges=self::table('edges');
        $hash=self::hash($dependency);
        $sql=$wpdb->prepare(
            "SELECT p.page_path,p.language,p.device,p.node_kind,p.coverage,p.epoch
             FROM $edges e JOIN $pages p ON p.page_hash=e.page_hash
             WHERE e.dep_hash=%s AND e.expires_at>UTC_TIMESTAMP()
               AND p.expires_at>UTC_TIMESTAMP()
             ORDER BY p.node_kind,p.page_path LIMIT 51",$hash);
        $rows=$wpdb->get_results($sql,ARRAY_A);
        if(!is_array($rows))$rows=[];
        $truncated=count($rows)>50;
        return ['contract'=>'mad4b.page-dependency.impact-preview.v1',
            'dependency'=>$dependency,'observed_matches'=>min(50,count($rows)),
            'truncated'=>$truncated,'nodes'=>array_slice($rows,0,50),
            'coverage'=>'partial_unknown_requires_legacy_fallback',
            'fastcgi'=>'path_generation','mutation_performed'=>false];
    }
    public static function expose(): void {
        register_rest_route('mad4b-policy/v2','/page-dependencies',[
            'methods'=>'GET','permission_callback'=>static fn()=>current_user_can('manage_options'),
            'callback'=>static fn()=>rest_ensure_response(self::summary()),
        ]);
        register_rest_route('mad4b-policy/v2','/page-dependencies/impact',[
            'methods'=>'GET','permission_callback'=>static fn()=>current_user_can('manage_options'),
            'callback'=>static function(WP_REST_Request $request){
                $dependency=(string)$request->get_param('dependency');
                if(strlen($dependency)>190)
                    return new WP_Error('mad4b_page_dependency_invalid','Invalid dependency',['status'=>422]);
                $result=self::impact_preview($dependency);
                if(($result['status']??'')==='invalid_dependency')
                    return new WP_Error('mad4b_page_dependency_invalid','Unsupported dependency',['status'=>422]);
                return rest_ensure_response($result);
            },
        ]);
    }
    public static function admin_panel(): void {
        if(!current_user_can('manage_options'))return;
        $status=self::summary();
        echo '<hr><h2>Page Dependency Cache</h2>';
        echo '<p>Native dependency collector and reverse graph. Pricing and checkout remain uncached; FastCGI eviction results are recorded in invalidation receipts.</p>';
        echo '<p><strong>Strategy:</strong> '.esc_html($status['policy']['strategy']).' · <strong>Fallback:</strong> '.
            esc_html($status['policy']['unknown']).' · <strong>Schema:</strong> '.
            ($status['schema_ready']?'Ready':'Pending').' · <strong>Pages:</strong> '.(int)($status['pages']??0).
            ' · <strong>Queries:</strong> '.(int)($status['queries']??0).'</p>';
        echo '<p>Change policy via the dynamic Provider Registry above: <code>content.cache.dependency</code>. Legacy scope invalidation remains active until coverage and FastCGI acceptance.</p>';
    }
    public static function boot(): void {
        add_filter('mad4b/policy_registry/providers',[self::class,'provider'],25);
        add_action('wp',[self::class,'start'],190);
        add_action('jet-engine/query-builder/query/after-query-setup',[self::class,'unknown_query_policy'],105);
        add_filter('mad4b/render_query/query_version',[self::class,'query_version'],30,3);
        add_action('init',[self::class,'cron_init'],35);
        add_action('mad4b/page_dependency/prune',[self::class,'prune']);
        add_action('mad4b/page_dependency/refresh',[self::class,'refresh'],10,1);
        add_action('wp_footer',[self::class,'finish'],99999);
        add_action('shutdown',[self::class,'finish'],99999);
        add_action('before_delete_post',[self::class,'event_before_public_remove'],9,1);
        add_action('wp_trash_post',[self::class,'event_before_public_remove'],9,1);
        add_action('pre_post_update',[self::class,'event_before_status_update'],9,2);
        add_action('save_post',[self::class,'event_post'],49);
        add_action('save_post',[self::class,'event_template'],50);
        add_action('set_object_terms',[self::class,'terms_changed'],55,6);
        add_action('created_term',[self::class,'event_term'],45,3);
        add_action('edited_term',[self::class,'event_term'],45,3);
        add_action('deleted_term',[self::class,'event_term'],45,3);
        add_action('rest_api_init',[self::class,'expose']);
        add_action('mad4b/company_adaptive/page_after',[self::class,'admin_panel'],20);
    }
}
MAD4B_Page_Dependency_Cache::boot();
