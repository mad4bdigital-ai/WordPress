<?php
/**
 * Plugin Name: MAD4B Public Critical CSS Coverage & Dependency Events
 * Version: 1.1.4
 * Description: Source-scoped dirty events and CLI-only public route discovery; no unverified CSS transformations.
 */
defined('ABSPATH') || exit;

final class MAD4B_Public_Critical_CSS_Coverage_V1 {
    private const DIRTY = 'mad4b_ccss_public_dirty_v1';
    private const EVENT_JOURNAL = 'mad4b_ccss_public_event_journal_v1';
    private const HOME_DIRTY = 'mad4b_critical_css_home_dirty_v1';
    private const TYPES = ['page','post','tours-and-activities','properties'];
    private const TAXONOMIES = ['category','destinations','tour-types','property-types','tour-categories'];
    private static bool $navigation_dirty_in_request=false;
    private static bool $event_lock_held=false;
    private static array $public_post_dirty_in_request=[];
    /**
     * Native Property/tour/article saves can invoke post_updated plus many
     * Elementor, JetEngine and WPML postmeta handlers in the same PHP
     * request. The first *real* mutation invalidates its exact object and
     * listing generation immediately. Later same-object events in this
     * same request are coalesced, but a final object and listing mark at
     * shutdown ALWAYS invalidates any concurrent CSS issued midway.
     *
     * One-edit saves have exactly their original single generation, so the
     * existing 422 unrelated-property-only proof is not weakened.
     * Multiple IDs each get independent first/final object revisions.
     * There is no clock-based or cross-request invalidation exclusion.
     */
    private static function public_post_changed(string $type,int $id): void {
        if (!self::authorized() || $id<=0 ||
            !in_array($type,['post','tours-and-activities','properties'],true))return;
        $key=$type.':'.$id;
        if (!isset(self::$public_post_dirty_in_request[$key])) {
            self::$public_post_dirty_in_request[$key]=['type'=>$type,'id'=>$id,'count'=>1];
            self::mark('post:'.$type,$id);
            add_action('shutdown',[__CLASS__,'public_post_flushed'],PHP_INT_MAX-2,0);
            return;
        }
        self::$public_post_dirty_in_request[$key]['count']++;
    }
    public static function public_post_flushed(): void {
        if (!self::$public_post_dirty_in_request)return;
        $items=self::$public_post_dirty_in_request;
        self::$public_post_dirty_in_request=[];
        foreach ($items as $item) {
            if (($item['count']??0)>1)
                self::mark('post:'.$item['type'],$item['id']);
        }
    }
    /**
     * Header and menu changes affect all locales and markets. Keep the
     * *first* global generation bump immediate so an ongoing request
     * cannot issue an earlier CSS proof against a changed header.
     *
     * Elementor/WordPress menu saves can trigger updated_post_meta
     * for 8-12 fields on each item in one PHP request. Coalesce the
     * remaining same-request events and mark once at shutdown too:
     * a CSS certification that races between the first and final menu
     * mutation is invalidated by the final generation.
     *
     * The event itself is never ignored, no timestamp debounce, and
     * separate PHP requests still get a fresh immediate bump.
     */
    private static function navigation_changed(int $id=0): void {
        if (!self::authorized())return;
        if (self::$navigation_dirty_in_request)return;
        self::$navigation_dirty_in_request=true;
        self::mark('navigation',$id,true);
        add_action('shutdown',[__CLASS__,'navigation_flushed'],PHP_INT_MAX,0);
    }
    public static function navigation_flushed(): void {
        if (!self::$navigation_dirty_in_request)return;
        self::$navigation_dirty_in_request=false;
        self::mark('navigation',0,true);
    }

    public static function authorized(): bool {
        $owner='MAD4B_SCP_Adaptive_Asset_Intelligence';
        if (!is_callable([$owner,'identity'])) return false;
        $identity=$owner::identity();
        $host=strtolower((string)wp_parse_url((string)get_option('home',''),PHP_URL_HOST));
        return $host!=='' && ($identity['host']??null)===$host
            && !empty($identity['uuid']) && in_array($identity['environment']??null,['staging','production'],true);
    }
    public static function supported_type(string $type): bool {
        return in_array($type,self::TYPES,true);
    }
    private static function page_allowed(int $id,string $lang): bool {
        if (!$id) return true;
        // WordPress's assigned Posts Page renders is_home(), not a page
        // template. The original Critical CSS runtime excludes is_home()
        // because the listing/market graph can vary independently. Never
        // queue its WPML translations as certifiable singular page routes:
        // they cannot emit the trusted market headers the publisher needs.
        $postsPage=(int)get_option('page_for_posts',0);
        if ($postsPage>0 && ($id===$postsPage
            || (int)apply_filters('wpml_object_id',$postsPage,'page',false,$lang)===$id))
            return false;
        if (!function_exists('wc_get_page_id')) return true;
        foreach (['cart','checkout','myaccount','terms'] as $slug) {
            if ($slug==='terms')continue;
            $base=(int)wc_get_page_id($slug);
            if ($base>0 && ($base===$id ||
                (int)apply_filters('wpml_object_id',$base,'page',false,$lang)===$id))
                return false;
        }
        return true;
    }
    public static function allowed_path(string $path): bool {
        if ($path==='' || $path[0]!=='/' || strlen($path)>350
            || !preg_match('~^/[a-zA-Z0-9/_\-%\.]*$~D',$path)
            || str_contains($path,'//') || str_contains($path,'..')) return false;
        $parts=array_values(array_filter(explode('/',strtolower(rawurldecode($path)))));
        if (count($parts)>12) return false;
        $sensitive=['wp-admin','wp-login.php','wp-json','feed','cart',
            'checkout','my-account','myaccount','order-pay','order-received',
            'payment-methods','invoice','billing','booking','thank-you',
            'lost-password','account','password-reset','add-payment-method',
            'carrito','carrello','panier','warenkorb','kasse','paiement',
            'pagamento','caisse','mi-cuenta','mon-compte','mio-account',
            'mein-konto','finalizar-compra'];
        foreach ($parts as $part) {
            if (in_array($part,$sensitive,true)) return false;
        }
        return true;
    }
    private static function clean_url($url): ?string {
        if (!is_string($url) || !str_starts_with($url,'https://')) return null;
        $host=strtolower((string)wp_parse_url($url,PHP_URL_HOST));
        $home=strtolower((string)wp_parse_url((string)get_option('home',''),PHP_URL_HOST));
        if ($home!==$host || (string)wp_parse_url($url,PHP_URL_QUERY)!==''
            || (string)wp_parse_url($url,PHP_URL_FRAGMENT)!=='') return null;
        $path=(string)wp_parse_url($url,PHP_URL_PATH);
        if ($path==='') $path='/';
        return self::allowed_path($path) ? $path : null;
    }
    /**
     * Ordered, bounded native dirty-event proof. The original 100-key
     * map keeps only the LAST generation per object, which loses the
     * intermediate events when a property is saved twice. Preserve every
     * generation in native 421 order without relaxing any invalidation.
     *
     * A concurrent/unknown/corrupt previous journal resets to a single
     * event, and 422 MUST reject a noncontiguous required history.
     * No visitor can write this option; it is only updated by mark().
     */
    private static function journal_event(int $generation,string $scope,int $id): void {
        $old=get_option(self::EVENT_JOURNAL,[]);
        $events=[];
        if (is_array($old)
            && ($old['contract']??null)==='mad4b.css.source-ordered-events.v1'
            && ($old['latest_generation']??null)===$generation-1
            && is_array($old['events']??null)
            && count($old['events'])>=1 && count($old['events'])<=512) {
            $prior=end($old['events']);
            if (is_array($prior)
                && ($prior['generation']??null)===$generation-1)
                $events=$old['events'];
        }
        $events[]=['generation'=>$generation,'scope'=>$scope,'id'=>$id];
        if (count($events)>512)$events=array_slice($events,-512);
        update_option(self::EVENT_JOURNAL,[
            'contract'=>'mad4b.css.source-ordered-events.v1',
            'latest_generation'=>$generation,
            'events'=>$events],false);
    }

    /** Serialize event generations across FPM, WP-CLI and WP-Cron writers.
     * Database advisory locks are connection-scoped and never require a new table.
     */
    private static function begin_event_lock(): ?string {
        // MySQL GET_LOCK is reentrant on the SAME DB connection.
        if (self::$event_lock_held) return null;
        global $wpdb;
        if (!is_object($wpdb) || !method_exists($wpdb,'prepare')
            || !method_exists($wpdb,'get_var') || !is_string($wpdb->prefix??null))
            return null;
        $db=defined('DB_NAME')?(string)DB_NAME:'unknown';
        $name='mad4b_ccss_'.substr(hash('sha256',$db.'|'.$wpdb->prefix),0,26);
        $obtained=$wpdb->get_var($wpdb->prepare('SELECT GET_LOCK(%s, 8)',$name));
        if ((string)$obtained!=='1')return null;
        self::$event_lock_held=true;
        return $name;
    }
    /** A missed lock must invalidate EVERY previous route proof, never be ignored. */
    private static function fail_closed_event_lock(): void {
        global $wpdb;
        if (!is_object($wpdb) || !method_exists($wpdb,'query')
            || !is_string($wpdb->options??null)
            || !preg_match('/^[A-Za-z0-9_]+$/D',$wpdb->options))
            throw new \RuntimeException('MAD4B_CCSS_EVENT_LOCK_NO_DATABASE');
        $table=$wpdb->options;
        $sql="INSERT INTO `{$table}` (option_name,option_value,autoload) "
            ."VALUES ('mad4b_ccss_global_generation_v1','1','off') "
            ."ON DUPLICATE KEY UPDATE option_value=CAST(option_value AS UNSIGNED)+1";
        if ($wpdb->query($sql)===false)
            throw new \RuntimeException('MAD4B_CCSS_EVENT_LOCK_INVALIDATION_FAILED');
        if (function_exists('wp_cache_delete'))
            wp_cache_delete('mad4b_ccss_global_generation_v1','options');
        error_log('MAD4B_CCSS_EVENT_LOCK_BUSY_GLOBAL_INVALIDATION');
    }
    private static function mark(string $scope,int $id=0,bool $global=false): void {
        if (!self::authorized()) return;
        $lock=self::begin_event_lock();
        if ($lock===null) {self::fail_closed_event_lock();return;}
        try {
            // Bypass stale per-worker option caches AFTER acquiring the lock.
            if (function_exists('wp_cache_delete')) {
                wp_cache_delete(self::DIRTY,'options');
                wp_cache_delete(self::EVENT_JOURNAL,'options');
                wp_cache_delete(self::HOME_DIRTY,'options');
            }
        $dirty=get_option(self::DIRTY,[]);
        if (!is_array($dirty)) $dirty=[];
        $generation=max(0,(int)($dirty['generation']??0))+1;
        $ids=(array)($dirty['ids']??[]);
        $key=$scope.':'.$id;
        $ids[$key]=['generation'=>$generation,'at'=>time()];
        if (count($ids)>100) $ids=array_slice($ids,-100,null,true);
        $dirty=['generation'=>$generation,'at'=>time(),
            'global'=>($global || !empty($dirty['global'])),
            'global_generation'=>$global?$generation:(int)($dirty['global_generation']??0),
            'types'=>array_values(array_unique(array_merge((array)($dirty['types']??[]),[$scope]))),
            'ids'=>$ids];
        update_option(self::DIRTY,$dirty,false);
        self::journal_event($generation,$scope,$id);
        // Constant-time per-object invalidation (independent of the size
        // of the bounded event ledger); frontend certificates check it
        // without enumerating all tours or translated pages.
        if (str_starts_with($scope,'post:') && $id>0) {
            update_post_meta($id,'_mad4b_ccss_route_generation_v1',$generation);
        }
        if ($global) {
            update_option('mad4b_ccss_global_generation_v1',$generation,false);
        }
        if (str_starts_with($scope,'taxonomy:') || $scope==='pricing'
            || in_array($scope,['post:tours-and-activities','post:properties','post:post',
                'activation','navigation'],true)) {
            update_option('mad4b_ccss_listing_generation_v1',$generation,false);
        }
        if ($global || $scope==='home') {
            // Only true first-paint/page-template changes invalidate home QA;
            // normal tour edits are delegated to the dependency-aware asset
            // job queue already used by the existing home CSS controller.
            update_option(self::HOME_DIRTY,max(0,(int)get_option(self::HOME_DIRTY,0))+1,false);
        }
        } finally {
            global $wpdb;
            try {
                $wpdb->get_var($wpdb->prepare('SELECT RELEASE_LOCK(%s)',$lock));
            } finally {
                self::$event_lock_held=false;
            }
        }
    }
    public static function post_updated(int $id,$after,$before): void {
        if (!self::authorized() || !is_object($after) || !is_object($before)) return;
        $type=(string)($after->post_type??'');
        if (!self::supported_type($type)
            && $type!=='elementor_library' && $type!=='tour-rates'
            && $type!=='nav_menu_item') return;
        $fields=['post_status','post_type','post_title','post_content','post_excerpt','post_name','post_parent','menu_order','post_password'];
        foreach ($fields as $field) {
            if (($after->$field??null)!==($before->$field??null)) {
                $scope=$type==='elementor_library'?'template':
                    ($type==='nav_menu_item'?'navigation':
                     ($type==='tour-rates'?'pricing':'post:'.$type));
                if ($type==='nav_menu_item')self::navigation_changed($id);
                elseif (in_array($type,['post','tours-and-activities','properties'],true))
                    self::public_post_changed($type,$id);
                else self::mark($scope,$id,$type==='elementor_library');
                if ($type==='page' && (int)get_option('page_on_front')===$id) self::mark('home',$id,true);
                return;
            }
        }
    }
    public static function post_inserted(int $id,$post,bool $update,$previous=null): void {
        if (!self::authorized() || $update || !is_object($post)
            || (string)($post->post_status??'')!=='publish') return;
        $type=(string)($post->post_type??'');
        if ($type==='nav_menu_item') {
            self::navigation_changed($id);
        }elseif ($type==='elementor_library') {
            self::mark('template',$id,true);
        }elseif (self::supported_type($type)) {
            if ($type==='page')self::mark('post:page',$id);
            else self::public_post_changed($type,$id);
            if ($type==='page' && $id===(int)get_option('page_on_front'))
                self::mark('home',$id,true);
        }
    }
    public static function post_deleted(int $id,$post=null): void {
        if (!self::authorized() || !is_object($post)) return;
        $type=(string)($post->post_type??'');
        if ($type==='nav_menu_item') {
            self::navigation_changed($id);
        }elseif ($type==='elementor_library') {
            self::mark('template',$id,true);
        }elseif (self::supported_type($type)) {
            if ($type==='page')self::mark('post:page',$id);
            else self::public_post_changed($type,$id);
            if ($type==='page' && $id===(int)get_option('page_on_front'))
                self::mark('home',$id,true);
        }
    }
    public static function terms_set(int $id,$terms,$term_ids,string $taxonomy,
        bool $append,$previous_term_ids): void {
        if (!self::authorized())return;
        $current=array_map('intval',(array)$term_ids);
        $prior=array_map('intval',(array)$previous_term_ids);
        sort($current);sort($prior);
        if ($current===$prior)return;
        if ($taxonomy==='nav_menu') {
            self::navigation_changed($id);
            return;
        }
        if (!in_array($taxonomy,self::TAXONOMIES,true))return;
        $post=get_post($id);
        if (!is_object($post) || !self::supported_type((string)($post->post_type??'')))return;
        if (in_array($post->post_type,['post','tours-and-activities','properties'],true))
            self::public_post_changed($post->post_type,$id);
        else self::mark('post:'.$post->post_type,$id);
        if ($post->post_type==='page' && $id===(int)get_option('page_on_front'))
            self::mark('home',$id,true);
    }
    public static function changed_meta($meta_id,int $post_id,string $key,$value): void {
        if (!self::authorized()) return;
        $post=get_post($post_id);
        if (!is_object($post)) return;
        $type=(string)($post->post_type??'');
        if ($type==='nav_menu_item') {
            // Native menu links/order/activation are stored in post meta,
            // not the post_content itself. The header is shared by every
            // public page and its first-screen CSS evidence depends on it.
            if (str_starts_with($key,'_menu_item_'))self::navigation_changed($post_id);
            return;
        }
        if (!self::supported_type($type)
            && $type!=='elementor_library' && $type!=='tour-rates') return;
        $isElementor=in_array($key,['_elementor_data','_elementor_page_settings',
            '_elementor_template_type','_wp_page_template','_elementor_conditions'],true);
        $isVisual=$key==='_thumbnail_id'
            || preg_match('/(?:image|gallery|photo|media|thumb|rate|price|season|tour|trip|itinerary|duration|availability|occupancy|property|destination|highlight|schedule|booking|hero|description|summary|amenities|program|rate_period)/i',$key);
        if (!$isElementor && !$isVisual) return;
        $scope=$type==='elementor_library'?'template':
            ($type==='tour-rates'?'pricing':'post:'.$type);
        if (in_array($type,['post','tours-and-activities','properties'],true))
            self::public_post_changed($type,$post_id);
        else self::mark($scope,$post_id,$type==='elementor_library');
        if ($type==='page' && (int)get_option('page_on_front')===$post_id) self::mark('home',$post_id,true);
    }
    public static function term_updated(int $id,int $tt_id=0,string $taxonomy=''): void {
        if ($taxonomy==='nav_menu') {
            self::navigation_changed($id);
            return;
        }
        if (!in_array($taxonomy,self::TAXONOMIES,true)) return;
        // Destination and service taxonomy labels/visibility are part of
        // the dynamic Elementor header. They can change layout/LCP even
        // without touching a stylesheet or homepage Elementor post.
        self::mark('taxonomy:'.$taxonomy,$id,true);
    }
    public static function term_meta_updated($meta_id,int $term_id,string $key,$value): void {
        if (!self::authorized()
            || !preg_match('/(?:image|gallery|photo|media|thumb|hero|description|summary|destination|city|cover|sort|visibility|amenities|price|rate)/i',$key))
            return;
        $term=get_term($term_id);
        if (!is_object($term) || is_wp_error($term)
            || !in_array((string)($term->taxonomy??''),self::TAXONOMIES,true))return;
        self::mark('taxonomy:'.$term->taxonomy,$term_id,true);
    }
    public static function menu_updated(int $menu_id=0): void {
        self::navigation_changed(max(0,$menu_id));
    }
    public static function option_added(string $key,$value): void {
        self::option_updated($key,null,$value);
    }
    public static function option_deleted(string $key): void {
        self::option_updated($key,true,null);
    }
    public static function option_updated(string $key,$old,$new): void {
        if (!self::authorized() || $old===$new) return;
        if ($key==='icl_sitepress_settings') {
            $a=is_array($old)?$old:[];
            $b=is_array($new)?$new:[];
            if (($a['active_languages']??[])===($b['active_languages']??[])
                && ($a['default_language']??'')===($b['default_language']??'')) return;
            self::mark('wpml',0,true);return;
        }
        // JetEngine service activation, country/destination activation and
        // native product navigation can regenerate the *header topology*
        // without changing CSS bytes. Invalidate the home first-paint
        // certificate, all public header-dependent certificates and the
        // listing generation exactly when the setting actually changes.
        if (in_array($key,['service-activation','destination-activation',
                'product_navigation_sources','look-and-feel'],true)) {
            self::mark('activation',0,true);
            return;
        }
        if ($key==='elementor_active_kit' || $key==='stylesheet'
            || str_starts_with($key,'theme_mods_')
            || in_array($key,['litespeed.conf.optm-css_comb','litespeed.conf.optm-css_min',
                'litespeed.conf.optm-css_comb_ext_inl','mad4b_perf_critical_css_v1'],true)) {
            self::mark('global_style',0,true);
        }
    }
    private static function lang_for(string $kind,int $id,string $default): string {
        $lang=apply_filters('wpml_element_language_code',null,
            ['element_id'=>$id,'element_type'=>$kind]);
        return is_string($lang) && preg_match('/^[a-z]{2}$/D',$lang) ? $lang : $default;
    }
    /** Read original published Theme Builder rules once per WPML catalog.
     * Keep actual template IDs/data SHA, never just post_type slug. Only
     * safely understood Elementor rules may prove a common source. */
    private static function source_template_rules(): array {
        static $cached=null;
        if ($cached!==null) return $cached;
        $cached=[];
        if (!function_exists('get_posts')) return $cached;
        $ids=get_posts(['post_type'=>'elementor_library','post_status'=>'publish',
            'fields'=>'ids','numberposts'=>-1,'suppress_filters'=>true,
            'orderby'=>'ID','order'=>'ASC']);
        if (!is_array($ids) || count($ids)>6000)return $cached;
        foreach($ids as $id){
            $id=(int)$id;
            $role=(string)get_post_meta($id,'_elementor_template_type',true);
            if (!in_array($role,['single','archive','header','footer'],true))continue;
            $rules=get_post_meta($id,'_elementor_conditions',true);
            if (!is_array($rules) || !$rules)continue;
            $raw=(string)get_post_meta($id,'_elementor_data',true);
            // Elementor Library changes invalidate generations via 421;
            // this extra digest also detects silent edits not hooked by a
            // conventional post_updated event.
            $dynamic=(bool)preg_match('/jet[-_]listing|jet[-_]engine|dynamic_tags|shortcode|tour[-_]rate|woocommerce|listing_id/i',$raw);
            $template_lang=apply_filters('wpml_element_language_code',null,
                ['element_id'=>$id,'element_type'=>'post_elementor_library']);
            $cached[]=['id'=>$id,'role'=>$role,'rules'=>$rules,
                'language'=>is_string($template_lang)?$template_lang:'',
                'dynamic'=>$dynamic,
                'content_sha'=>hash('sha256',$raw.'|'.(string)get_post_meta($id,'_elementor_css',true))];
        }
        return $cached;
    }
    /** Rule matcher: unknown conditions are never treated as approval. */
    private static function source_rule_match(string $rule,string $type,int $id): int {
        $parts=explode('/',$rule);
        if (count($parts)<2 || count($parts)>4) return -1;
        $place=$parts[1];$subject=$parts[2]??'';$target=$parts[3]??'';
        if ($place==='general' && $subject==='' && $target==='')return 1;
        $archive=str_starts_with($type,'archive:') || in_array($type,self::TAXONOMIES,true);
        if ($archive && $place==='archive') {
            if ($subject==='')return 1;
            $slug=str_starts_with($type,'archive:')?substr($type,8).'_archive':$type;
            if ($subject!==$slug)return 0;
            if ($target==='' || $target===(string)$id)return $target===''?3:5;
            return 0;
        }
        if (!$archive && $place==='singular'){
            if ($subject==='')return 1;
            if ($subject!==$type)return 0;
            if ($target==='' || $target===(string)$id)return $target===''?3:5;
            return 0;
        }
        if (in_array($place,['archive','singular'],true))return 0;
        return -1;
    }
    /** Conservative rule resolver: unresolved/tied templates remain native. */
    private static function source_graph(string $type,int $id,string $language='en'): array {
        $roles=['header','footer',str_starts_with($type,'archive:')
            || in_array($type,self::TAXONOMIES,true)?'archive':'single'];
        $groups=[];$ambiguous=false;
        foreach(self::source_template_rules() as $template){
            if (!in_array($template['role'],$roles,true))continue;
            $best=0;$denied=false;
            foreach($template['rules'] as $rule){
                if (!is_string($rule) || strlen($rule)>160){$ambiguous=true;continue;}
                $parts=explode('/',$rule);$direction=$parts[0]??'';
                if (!in_array($direction,['include','exclude'],true)){
                    $ambiguous=true;continue;
                }
                $specificity=self::source_rule_match($rule,$type,$id);
                if ($specificity<0){$ambiguous=true;continue;}
                if ($direction==='exclude' && $specificity>0)$denied=true;
                if ($direction==='include')$best=max($best,$specificity);
            }
            if (!$best || $denied)continue;
            $groups[$template['role']][]=['weight'=>$best,'template'=>$template];
        }
        $selected=[];$dynamic=false;
        $settings=get_option('icl_sitepress_settings',[]);
        $default=is_array($settings)?(string)($settings['default_language']??'en'):'en';
        foreach($roles as $role){
            $choices=$groups[$role]??[];
            if (!$choices)continue;
            // Localized Elementor templates can have the same include/general
            // rule. The language-attested template, not the source's English
            // sibling, owns this language's footer/header source identity.
            $exact=array_values(array_filter($choices,static fn($item)=>
                ($item['template']['language']??'')===$language));
            if ($exact)$choices=$exact;
            else {
                $fallback=array_values(array_filter($choices,static fn($item)=>
                    in_array(($item['template']['language']??''),[$default,''],true)));
                if ($fallback)$choices=$fallback;
                else {$ambiguous=true;continue;}
            }
            usort($choices,static fn($a,$b)=>$b['weight']<=>$a['weight']);
            if (count($choices)>1 && $choices[0]['weight']===$choices[1]['weight']){
                $ambiguous=true;continue;
            }
            $picked=$choices[0]['template'];
            $dynamic=$dynamic || !empty($picked['dynamic']);
            $selected[]=['role'=>$role,'id'=>$picked['id'],
                'content_sha'=>$picked['content_sha'],
                'rules'=>array_values((array)$picked['rules'])];
        }
        usort($selected,static fn($a,$b)=>strcmp($a['role'],$b['role']));
        // Negative listing dependency requires *positive* evidence: an
        // ordinary published page/post with no custom Elementor document,
        // shortcode, dynamic content or dynamic Theme Builder component.
        // All other contexts fail closed and retain listing invalidation.
        $static=false;
        if (!$ambiguous && !$dynamic && in_array($type,['page','post'],true)
            && function_exists('get_post')) {
            $post=get_post($id);
            $body=is_object($post)?(string)($post->post_content??''):'';
            $mode=(string)get_post_meta($id,'_elementor_edit_mode',true);
            $static=is_object($post) && $mode!=='builder'
                && !str_contains($body,'[') && !str_contains($body,'<!-- wp:shortcode')
                && !preg_match('/jet[-_]listing|jet[-_]engine|mad4b[-_]|woocommerce|tour[-_]rate/i',$body);
        }
        return ['status'=>$ambiguous?'ambiguous':'configured',
            'sha'=>hash('sha256',json_encode($selected,JSON_UNESCAPED_SLASHES)),
            'document_ids'=>array_column($selected,'id'),
            'listing_dependency'=>!$static];
    }
    /** Content originates in a shared template or an authored Elementor
     * document. This is a source *candidate*, not a blanket CSS certificate:
     * Elementor conditional Theme Builder templates, dynamic cards, LCP images
     * and WCML variants still need current proof before reusing any asset. */
    private static function source_profile(string $type,int $id): string {
        if (str_starts_with($type,'archive:')) return 'archive:'.$type;
        if (in_array($type,self::TAXONOMIES,true)) return 'taxonomy:'.$type;
        if (!in_array($type,self::TYPES,true) || $id<=0) return 'unclassified';
        $mode=(string)get_post_meta($id,'_elementor_edit_mode',true);
        if ($mode==='builder') return 'elementor-document:'.$id;
        $slug=(string)get_page_template_slug($id);
        if ($slug==='' || !preg_match('~^[a-zA-Z0-9/_-]{1,96}$~D',$slug))
            $slug='default';
        return 'shared-template:'.$type.':'.str_replace('/','-',$slug);
    }

    public static function catalog(): array {
        if (!self::authorized() || !defined('WP_CLI') || !WP_CLI) return [];
        $settings=get_option('icl_sitepress_settings',[]);
        $langs=(array)($settings['active_languages']??[]);
        $default=(string)($settings['default_language']??'');
        if (!in_array($default,$langs,true) || !preg_match('/^[a-z]{2}$/D',$default)
            || count($langs)>20 || !$langs) return [];
        $host=strtolower((string)wp_parse_url((string)get_option('home',''),PHP_URL_HOST));
        $rows=[];$seen=[];
        $push=static function($url,$type,$id,$language)use(&$rows,&$seen) {
            $path=self::clean_url($url);
            if ($path===null || !in_array($language,(array)(get_option('icl_sitepress_settings',[])['active_languages']??[]),true)) return;
            $key=$language.'|'.$path;
            if (isset($seen[$key])) return;
            $seen[$key]=true;
            $revision=in_array($type,self::TYPES,true)
                ? (int)get_post_meta((int)$id,'_mad4b_ccss_route_generation_v1',true) : 0;
            $graph=self::source_graph((string)$type,(int)$id,(string)$language);
            $rows[]=['path'=>$path,'type'=>$type,'id'=>(int)$id,'language'=>$language,
                'source_profile'=>self::source_profile((string)$type,(int)$id),
                'source_graph'=>$graph['sha'],
                'source_graph_status'=>$graph['status'],
                'source_document_ids'=>$graph['document_ids'],
                'source_listing_dependency'=>$graph['listing_dependency'],
                'revision'=>$revision,
                'route_key'=>hash('sha256',$key.'|'.$type.'|'.$id)];
        };
        // Build WPML ownership once, then switch actual SitePress language
        // for permalink calculation. Calling get_permalink() while the
        // request language is EN silently strips /es/, /de/, etc, from
        // translated pages and would create unsafe duplicate certificates.
        $owned=[];
        foreach (self::TYPES as $type) {
            $ids=get_posts(['post_type'=>$type,'post_status'=>'publish','numberposts'=>-1,
                'fields'=>'ids','suppress_filters'=>true,'orderby'=>'ID','order'=>'ASC']);
            foreach ((array)$ids as $id) {
                $id=(int)$id;
                $post=get_post($id);
                if (!is_object($post) || (string)$post->post_status!=='publish'
                    || post_password_required($post)) continue;
                $lang=self::lang_for('post_'.$type,$id,$default);
                if ($type==='page' && !self::page_allowed($id,$lang))continue;
                $owned[$lang][]=['type'=>$type,'id'=>$id,'kind'=>'post'];
            }
        }
        foreach (self::TAXONOMIES as $taxonomy) {
            if (!taxonomy_exists($taxonomy))continue;
            $terms=get_terms(['taxonomy'=>$taxonomy,'hide_empty'=>true,'number'=>0,
                'fields'=>'all','suppress_filter'=>true]);
            if (is_wp_error($terms))continue;
            foreach($terms as $term){
                $lang=self::lang_for('tax_'.$taxonomy,(int)$term->term_id,$default);
                $owned[$lang][]=['type'=>$taxonomy,'id'=>(int)$term->term_id,'kind'=>'term'];
            }
        }
        try {
            foreach ($langs as $lang) {
                do_action('wpml_switch_language',$lang);
                foreach (($owned[$lang]??[]) as $row) {
                    $url=$row['kind']==='term'
                        ? get_term_link((int)$row['id'],$row['type'])
                        : get_permalink((int)$row['id']);
                    if (is_wp_error($url)) continue;
                    $push($url,$row['type'],$row['id'],$lang);
                }
                foreach(['tours-and-activities','properties'] as $type){
                    if (!post_type_exists($type))continue;
                    $url=get_post_type_archive_link($type);
                    if (!is_string($url) || !$url)continue;
                    $path=(string)wp_parse_url($url,PHP_URL_PATH);
                    // If WPML did not publish a translated archive, its
                    // default-language URL must not be certified as another locale.
                    if ($lang!==$default && !str_starts_with($path,'/'.$lang.'/'))continue;
                    $push($url,'archive:'.$type,0,$lang);
                }
            }
        } finally {
            do_action('wpml_switch_language',$default);
        }
        usort($rows,static fn($a,$b)=>strcmp($a['language'].'|'.$a['path'],$b['language'].'|'.$b['path']));
        return ['contract'=>'mad4b.public-critical-css.routes.v1','host'=>$host,
            'wpml_languages'=>$langs,'default_language'=>$default,
            'generation'=>(int)(get_option(self::DIRTY,[])['generation']??0),
            'global_generation'=>(int)get_option('mad4b_ccss_global_generation_v1',0),
            'listing_generation'=>(int)get_option('mad4b_ccss_listing_generation_v1',0),
            'routes'=>$rows];
    }
    public static function boot(): void {
        add_action('post_updated',[__CLASS__,'post_updated'],20,3);
        add_action('wp_after_insert_post',[__CLASS__,'post_inserted'],20,4);
        add_action('deleted_post',[__CLASS__,'post_deleted'],20,2);
        add_action('set_object_terms',[__CLASS__,'terms_set'],20,6);
        add_action('updated_post_meta',[__CLASS__,'changed_meta'],20,4);
        add_action('added_post_meta',[__CLASS__,'changed_meta'],20,4);
        add_action('deleted_post_meta',[__CLASS__,'changed_meta'],20,4);
        add_action('edited_term',[__CLASS__,'term_updated'],20,3);
        add_action('created_term',[__CLASS__,'term_updated'],20,3);
        add_action('delete_term',[__CLASS__,'term_updated'],20,3);
        add_action('updated_term_meta',[__CLASS__,'term_meta_updated'],20,4);
        add_action('added_term_meta',[__CLASS__,'term_meta_updated'],20,4);
        add_action('deleted_term_meta',[__CLASS__,'term_meta_updated'],20,4);
        add_action('updated_option',[__CLASS__,'option_updated'],20,3);
        add_action('added_option',[__CLASS__,'option_added'],20,2);
        add_action('deleted_option',[__CLASS__,'option_deleted'],20,1);
        add_action('wp_update_nav_menu',[__CLASS__,'menu_updated'],20,1);
    }
}
add_action('init',['MAD4B_Public_Critical_CSS_Coverage_V1','boot'],3);
