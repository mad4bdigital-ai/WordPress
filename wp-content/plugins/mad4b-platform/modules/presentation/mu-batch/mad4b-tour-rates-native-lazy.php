<?php
/**
 * Plugin Name: MAD4B Tour Rates — Native Lazy Listing
 * Description: Defer only the expensive public rate-card/listing markup via JetEngine's signed native AJAX. Pricing and booking engines stay untouched.
 * Version: 1.2.4
 */
defined('ABSPATH') || exit;

final class MAD4B_Tour_Rates_Native_Lazy_V1 {
    private static ?bool $enabled = null;
    private static int $deferred = 0;
    private static int $signed_ajax_tour = 0;
    private static string $signed_ajax_lang = '';
    private static int $signed_ajax_listing = 0;
    private static int $active_rate = 0;

    // JetEngine calls this after it restores the widget from its saved Elementor
    // document and validates its settings signature. Never accept a client-side
    // tour ID without validating the public page, canonical route and locale.
    public static function verify_signed_rate_ajax(): void {
        if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST'
            || (string)($_REQUEST['action']??'') !== 'jet_engine_ajax'
            || (string)($_REQUEST['handler']??'') !== 'get_listing'
            || (string)($_REQUEST['listing_type']??'') !== 'elementor') return;
        $settings=$_REQUEST['widget_settings']??[];
        $page=$_REQUEST['page_settings']??[];
        if (!is_array($settings) || !is_array($page)) return;
        $widget_id=(string)($settings['_element_id']??'');
        if (!in_array($widget_id,['tour_rates_accordion','tour_rates'],true)
            || empty($settings['custom_query'])
            || !filter_var($settings['custom_query'],FILTER_VALIDATE_BOOLEAN)) return;
        $query_id=absint($settings['custom_query_id']??0);
        $listing_id=absint($settings['lisitng_id']??0);
        if (!$query_id || !$listing_id || get_post_status($listing_id)!=='publish'
            || !class_exists('\Jet_Engine\Query_Builder\Manager')) return;
        $query=\Jet_Engine\Query_Builder\Manager::instance()->get_query_by_id($query_id);
        if (!$query || $query->query_type!=='posts'
            || !preg_match('/rates?/i',(string)$query->name)) return;
        $queried=(string)($page['queried_id']??'');
        if (!preg_match('/^([1-9][0-9]*)[|]WP_Post$/D',$queried,$match)) return;
        $tour=absint($match[1]);
        if (get_post_type($tour)!=='tours-and-activities'
            || get_post_status($tour)!=='publish'
            || (int)get_queried_object_id()!==$tour
            || !is_singular('tours-and-activities')) return;
        $path=(string)wp_parse_url((string)($_SERVER['REQUEST_URI']??''),PHP_URL_PATH);
        $canonical=(string)wp_parse_url((string)get_permalink($tour),PHP_URL_PATH);
        if ($path==='' || $path!==$canonical) return;
        $language_data=apply_filters('wpml_post_language_details',null,$tour);
        $language=is_array($language_data)?(string)($language_data['language_code']??''):'';
        $current=(string)apply_filters('wpml_current_language','');
        $default=(string)apply_filters('wpml_default_language','');
        if (!preg_match('/^[a-z]{2,5}$/D',$language) || $current!==$language
            || $current===$default) return;
        self::$signed_ajax_tour=$tour;
        self::$signed_ajax_lang=$language;
        self::$signed_ajax_listing=$listing_id;
    }

    public static function trusted_ajax_language(int $tour): string {
        return $tour>0 && self::$signed_ajax_tour===$tour
            ? self::$signed_ajax_lang : '';
    }
    // JetEngine's first Ajax Rate item can lose its item context when
    // Elementor switches to the main Tour while opening the listing document.
    // Capture only a published Rate belonging to the signed Tour and the
    // matching WPML language. Do not mutate the saved Elementor document.
    public static function capture_rate($item): void {
        if (!($item instanceof \WP_Post) || $item->post_type!=='tour-rates'
            || get_post_status($item)!=='publish' || !self::$signed_ajax_listing) return;
        $owner=absint(get_post_meta($item->ID,'related_tour_id',true));
        if (!$owner || $owner!==self::$signed_ajax_tour
            || self::trusted_ajax_language($owner)==='')return;
        $details=apply_filters('wpml_post_language_details',null,$item->ID);
        if (!is_array($details)
            || (string)($details['language_code']??'')!==self::$signed_ajax_lang)return;
        self::$active_rate=$item->ID;
    }
    public static function restore_elementor_rate($nodes,$document_id) {
        if (!is_array($nodes) || (int)$document_id!==self::$signed_ajax_listing
            || !self::$signed_ajax_tour)return $nodes;
        // Native JetEngine object-stack retains the real listing item, even
        // when Elementor temporarily resets $post to the parent Tour.
        // Prefer this verified stack identity over request-local memory.
        $rate=null;
        $stack=jet_engine()->listings->objects_stack->get_stack();
        if (is_array($stack)) {
            foreach (array_reverse($stack) as $item) {
                if ($item instanceof \WP_Post && $item->post_type==='tour-rates'
                    && absint(get_post_meta($item->ID,'related_tour_id',true))===self::$signed_ajax_tour) {
                    $rate=$item;
                    break;
                }
            }
        }
        if (!$rate && self::$active_rate)$rate=get_post(self::$active_rate);
        if (!($rate instanceof \WP_Post) || $rate->post_type!=='tour-rates'
            || $rate->post_status!=='publish'
            || absint(get_post_meta($rate->ID,'related_tour_id',true))!==self::$signed_ajax_tour
            || self::trusted_ajax_language(self::$signed_ajax_tour)==='')return $nodes;
        // Restore JetEngine's own item state before Elementor starts the
        // listing document. Nested Rate pricing and Select Rate remain native.
        if ((int)jet_engine()->listings->data->get_current_object_id()!==$rate->ID) {
            $GLOBALS['post']=$rate;
            setup_postdata($rate);
            jet_engine()->listings->data->set_current_object($rate);
        }
        return $nodes;
    }
    // The eligible source has already enforced parent association, active
    // published status, Rate validity, currency and audience policy. Restrict
    // the WPML AJAX workaround to this verified native Rate query only.
    public static function maintain_verified_query($args,$query) {
        if (!is_array($args) || ($query->query_id??'')!=='tour_rates') return $args;
        $tour=absint($args['queried_object_id']??0);
        if (!$tour || self::trusted_ajax_language($tour)==='') return $args;
        $eligibility=function_exists('shared_product_eligible_tour_rate_ids')
            ? shared_product_eligible_tour_rate_ids($tour) : [];
        $post_in=array_map('absint',(array)($args['post__in']??[]));
        $post_in=array_values(array_intersect($post_in,$eligibility));
        $args['post__in']=$post_in?:[0];
        $args['suppress_filters']=true;
        return $args;
    }

    private static function public_tour_context(): bool {
        if (!is_singular('tours-and-activities')
            || is_admin() || wp_doing_ajax() || is_user_logged_in() || is_preview()
            || (defined('REST_REQUEST') && REST_REQUEST)
            || (defined('WP_CLI') && WP_CLI)
            || (function_exists('is_customize_preview') && is_customize_preview())
            || ($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'GET') return false;

        $mode=(string)get_option('mad4b_tour_rates_native_lazy_mode','canary');
        $is_canary=$mode==='canary' && isset($_GET['mad4b_rate_lazy_canary'])
            && (string)$_GET['mad4b_rate_lazy_canary']==='1';
        if ($mode!=='active' && !$is_canary) return false;
        // JetSmartFilters pretty permalinks encode active facets in the
        // path (/jsf/jet-engine:tour_rates_accordion/tax/season:summer/),
        // not in $_GET. Deferring such pages discards the native JSF
        // filters when JetEngine loads the listing via its independent AJAX.
        // Only canonical, unfiltered Tour URLs may use this lazy listing.
        $path=(string)wp_parse_url((string)($_SERVER['REQUEST_URI']??''),PHP_URL_PATH);
        $canonical=(string)wp_parse_url((string)get_permalink((int)get_queried_object_id()),PHP_URL_PATH);
        if ($path==='' || $canonical==='' ||
            untrailingslashit(rawurldecode($path))!==untrailingslashit(rawurldecode($canonical)))
            return false;
        foreach (array_keys((array)$_GET) as $k) {
            if (preg_match('/^(?:utm_[a-z0-9_]+|gclid|fbclid|msclkid)$/i', (string)$k)) continue;
            if ($is_canary && $k==='mad4b_rate_lazy_canary') continue;
            return false; // Filters, dates, market, permalink and booking context render natively.
        }
        return true;
    }
    private static function enabled(): bool {
        if (self::$enabled===null) self::$enabled=self::public_tour_context();
        return self::$enabled;
    }
    private static function is_rate_display($settings): bool {
        if (!self::enabled() || !is_array($settings) || empty($settings['custom_query'])
            || !filter_var($settings['custom_query'],FILTER_VALIDATE_BOOLEAN)) return false;
        $widget_id=(string)($settings['_element_id']??'');
        if (!in_array($widget_id,['tour_rates','tour_rates_accordion'],true)) return false;
        $query_id=absint($settings['custom_query_id']??0);
        $listing_id=absint($settings['lisitng_id']??0); // JetEngine's native key.
        if (!$query_id || !$listing_id || get_post_status($listing_id)!=='publish') return false;
        if (!class_exists('\Jet_Engine\Query_Builder\Manager')) return false;
        $query=\Jet_Engine\Query_Builder\Manager::instance()->get_query_by_id($query_id);
        if (!$query || $query->query_type!=='posts'
            || !preg_match('/rates?/i',(string)$query->name)) return false;
        foreach (['is_archive_template','pagination','use_load_more','use_load_more_pagination'] as $setting) {
            if (!empty($settings[$setting]) && filter_var($settings[$setting],FILTER_VALIDATE_BOOLEAN)) return false;
        }
        return true;
    }
    // JetEngine's native lazy renderer calls ensure_listing_item_assets() and
    // silently renders the first full Rate card just to discover CSS. Retain
    // its signed AJAX and pricing execution, but replay only a certified set
    // of stylesheet/script handles from a prior native render.
    private const ASSETS_GROUP='mad4b-rate-native-asset-proofs-v1';
    private static array $assetPending=[];
    private static array $assetMetrics=['native'=>0,'reused'=>0,'certified'=>0,'rejected'=>0];
    private static function asset_mode():string {
        if (!self::enabled() || !is_singular('tours-and-activities')
            || !wp_using_ext_object_cache() || is_user_logged_in() || is_preview()
            || (function_exists('mad4b_render_query_private_context')
                && mad4b_render_query_private_context()))return '';
        // The original company option controls rollout, even when QA headers exist.
        $mode=(string)get_option('mad4b_rate_native_asset_reuse_mode','off');
        if ($mode==='active')return 'active';
        // Company-owned canary is safe in Production only for explicit
        // diagnostic requests; the identical private-context guard above
        // prevents shared certificates for cart, currency and bookings.
        if ($mode!=='canary')return '';
        $qa=(string)($_SERVER['HTTP_X_MAD4B_RATE_ASSET_QA']??'');
        return in_array($qa,['collect-v1','reuse-v1'],true)?$qa:'';
    }
    private static function asset_proof(int $id):string {
        static $memo=[];
        if (array_key_exists($id,$memo))return $memo[$id];
        if (!class_exists('MAD4B_Render_Query_Public_Fragments',false)
            || !method_exists('MAD4B_Render_Query_Public_Fragments','dependency_index'))
            return $memo[$id]='';
        $graph=MAD4B_Render_Query_Public_Fragments::dependency_index($id);
        if (($graph['status']??'')!=='complete' || count($graph['docs']??[])<2
            || count($graph['docs']??[])>26 || empty($graph['manifest_sha256']))
            return $memo[$id]='';
        $lang=(string)apply_filters('wpml_current_language','');
        if (!preg_match('/^[a-z]{2,5}$/D',$lang))return $memo[$id]='';
        $translated=[];
        foreach (array_keys($graph['docs']) as $doc) {
            $posttype=(string)get_post_type($doc);
            $localized=absint(apply_filters('wpml_object_id',$doc,$posttype,false,$lang));
            if (!$localized)continue;
            if (get_post_status($localized)!=='publish'
                || get_post_type($localized)!==$posttype)return $memo[$id]='';
            $raw=get_post_meta($localized,'_elementor_data',true);
            if(!is_string($raw))return $memo[$id]='';
            $translated[$localized]=[hash('sha256',$raw),
                MAD4B_Render_Query_Public_Fragments::stable_css_manifest_digest(
                    get_post_meta($localized,'_elementor_css',true))];
        }
        $tour=(int)get_queried_object_id();
        if(!$tour || get_post_status($tour)!=='publish'
            || get_post_type($tour)!=='tours-and-activities')return $memo[$id]='';
        $context=[
            'mad4b-rate-asset-proof-1.2.2',home_url('/'),get_current_blog_id(),$lang,get_locale(),wp_is_mobile(),
            $tour,(string)get_post_modified_time('U',true,$tour),
            get_option('woocommerce_currency',''),get_woocommerce_currency(),
            (string)get_option('mad4b_render_query_data_generation','initial'),
            (int)get_option('elementor_active_kit'),
            defined('ELEMENTOR_VERSION')?ELEMENTOR_VERSION:'',
            defined('JET_ENGINE_VERSION')?JET_ENGINE_VERSION:'',
            defined('ICL_SITEPRESS_VERSION')?ICL_SITEPRESS_VERSION:'',
            $id,$graph['manifest_sha256'],$translated,
        ];
        $encoded=wp_json_encode($context);
        return $memo[$id]=is_string($encoded)?
            'rate-assets-'.substr(hash('sha256',$encoded),0,48):'';
    }
    private static function recorded_assets_valid(array $handles):bool {
        if(!$handles || count($handles)>24)return false;
        foreach($handles as $handle) {
            if(!is_string($handle) || !preg_match('/^[a-z][a-z0-9_-]{1,95}$/D',$handle))return false;
        }
        return true;
    }
    private static function enqueue_certified(array $record):bool {
        $styles=$record['styles']??null;
        $scripts=$record['scripts']??null;
        if(!is_array($styles)||!self::recorded_assets_valid($styles)
            || !is_array($scripts)||count($scripts)>12)return false;
        // Precheck every handle before enqueuing anything. Unavailable assets
        // must invoke the original native warmer rather than silently skip CSS.
        foreach ($styles as $h) {
            if(preg_match('/^elementor-post-([1-9][0-9]{0,9})$/D',$h,$m)) {
                $id=(int)$m[1];$post=get_post($id);
                if(!$post || $post->post_status!=='publish'
                    || !in_array($post->post_type,['elementor_library','jet-engine'],true)
                    || !is_file(WP_CONTENT_DIR.'/uploads/elementor/css/post-'.$id.'.css')
                    || !class_exists('\Elementor\Core\Files\CSS\Post'))return false;
            }elseif(!wp_style_is($h,'registered'))return false;
        }
        foreach($scripts as $h)if(!is_string($h)
            || !preg_match('/^[a-z][a-z0-9_-]{1,95}$/D',$h)
            || !wp_script_is($h,'registered'))return false;
        foreach($styles as $h) {
            if(preg_match('/^elementor-post-([1-9][0-9]{0,9})$/D',$h,$m)) {
                $css=\Elementor\Core\Files\CSS\Post::create((int)$m[1]);
                if(!$css)return false;
                $css->enqueue();
            }else wp_enqueue_style($h);
        }
        foreach($scripts as $h)wp_enqueue_script($h);
        return true;
    }
    /**
     * A Rate template can contain both Accordion and Grid, but native
     * visibility renders only the chosen layout. Avoid preparing a first
     * full Rate card merely to discover assets for the provably hidden one.
     * Read the exact authored JetEngine visibility rule and the Tour value.
     * Unknown/translated/changed rules fail open to native asset preparation.
     */
    private static function inactive_layout_assets_proven(array $settings): bool {
        $mode=(string)get_option('mad4b_rate_native_inactive_assets_mode','off');
        if($mode!=='active' && !($mode==='canary'
            && wp_get_environment_type()==='staging'
            && ($_SERVER['HTTP_X_MAD4B_RATE_LAYOUT_QA']??'')==='v1'))return false;
        $id=(string)($settings['_element_id']??'');
        $expected=$id==='tour_rates_accordion'?'Accordion'
            :($id==='tour_rates'?'Grid Listing':'');
        if($expected==='')return false;
        $tour=absint(get_queried_object_id());
        if(!$tour || get_post_type($tour)!=='tours-and-activities'
            || get_post_status($tour)!=='publish')return false;
        $selected=(string)get_post_meta($tour,'tour_rates_display_style',true);
        if(!in_array($selected,['Accordion','Grid Listing'],true)
            || $selected===$expected)return false;
        if((string)($settings['jedv_enabled']??'')!=='yes'
            || !in_array((string)($settings['jedv_type']??'show'),['','show'],true)
            || !is_array($settings['jedv_conditions']??null)
            || count($settings['jedv_conditions'])!==1)return false;
        $condition=reset($settings['jedv_conditions']);
        if(!is_array($condition)
            || (string)($condition['jedv_condition']??'')!=='value-checked'
            || (string)($condition['jedv_value']??'')!==$expected)return false;
        $dynamic=(string)($condition['__dynamic__']['jedv_field']??'');
        if(!str_contains($dynamic,'jet-post-custom-field')
            || !str_contains($dynamic,'tour_rates_display_style'))return false;
        return true;
    }
    public static function native_asset_ensure($decision,$listing,$settings) {
        if (!$decision || !is_array($settings) || !self::is_rate_display($settings)
            || absint($settings['lisitng_id']??0)!==absint($listing))return $decision;
        // This is narrower than the native asset-certification policy:
        // it ONLY affects a hidden layout with an exact authored condition.
        if(self::inactive_layout_assets_proven($settings))return false;
        $mode=self::asset_mode();
        if(!$mode)return $decision;
        $id=absint($listing);
        $key=self::asset_proof($id);
        if(!$key){self::$assetMetrics['rejected']++;return $decision;}
        if($mode!=='collect-v1') {
            $cached=wp_cache_get($key,self::ASSETS_GROUP);
            if(is_array($cached) && ($cached['proof']??'')===$key
                && self::enqueue_certified($cached)) {
                self::$assetMetrics['reused']++;
                return false;
            }
        }
        // Original JetEngine/Elementor execution is authoritative on first
        // request, missing certificate, changed CSS or unrecognized runtime.
        global $wp_styles,$wp_scripts;
        self::$assetPending[$id]=[
            'proof'=>$key,
            'styles'=>$wp_styles instanceof WP_Styles?$wp_styles->queue:[],
            'scripts'=>$wp_scripts instanceof WP_Scripts?$wp_scripts->queue:[]
        ];
        self::$assetMetrics['native']++;
        return $decision;
    }
    public static function capture_native_asset_receipt($html,$listing) {
        $id=absint($listing);
        if(!isset(self::$assetPending[$id]))return $html;
        $pending=self::$assetPending[$id];unset(self::$assetPending[$id]);
        if(($pending['proof']??'')!==self::asset_proof($id))return $html;
        global $wp_styles,$wp_scripts;
        if(!($wp_styles instanceof WP_Styles)
            || !($wp_scripts instanceof WP_Scripts))return $html;
        $styles=array_values(array_diff($wp_styles->queue,$pending['styles']));
        $scripts=array_values(array_diff($wp_scripts->queue,$pending['scripts']));
        if(!self::recorded_assets_valid($styles) || count($scripts)>12)return $html;
        foreach($styles as $handle) {
            if(!is_string($handle) || !wp_style_is($handle,'registered'))return $html;
        }
        foreach($scripts as $handle) {
            if(!is_string($handle) || !wp_script_is($handle,'registered'))return $html;
        }
        $record=['proof'=>$pending['proof'],'styles'=>$styles,
            'scripts'=>$scripts,'schema'=>1];
        // Bound re-certification; edits invalidate immediately through the
        // dependency/translation/CSS digest in the proof key.
        $ttl=max(300,min(3600,(int)get_option('mad4b_rate_native_asset_certificate_ttl',900)));
        if(wp_cache_set($pending['proof'],$record,self::ASSETS_GROUP,$ttl))
            self::$assetMetrics['certified']++;
        // $html is discarded by JetEngine's native ensure-assets caller;
        // never store or reuse its potentially personalized rate content.
        return $html;
    }
    public static function asset_qa_receipt():void {
        if(wp_get_environment_type()!=='staging'
            || !in_array(($_SERVER['HTTP_X_MAD4B_RATE_ASSET_QA']??''),['collect-v1','reuse-v1'],true))
            return;
        $lang=(string)apply_filters('wpml_current_language','');
        file_put_contents('/tmp/mad4b-native-rate-asset-proof-'.$lang.'.json',
            wp_json_encode(['metrics'=>self::$assetMetrics,'language'=>$lang],JSON_PRETTY_PRINT),LOCK_EX);
    }

    public static function lazy($current,$settings) {
        if ($current) return $current;
        if (!self::is_rate_display($settings)) return $current;
        self::$deferred++;
        return true;
    }
    public static function options($options,$settings) {
        if (is_array($options) && self::is_rate_display($settings)) {
            // Load just before the section approaches the viewport.
            $offset=(int)get_option('mad4b_tour_rates_native_lazy_offset',360);
            $options['offset']=max(0,min(800,$offset)).'px';
        }
        return $options;
    }
    public static function qa() {
        if (!isset($_GET['mad4b_rate_lazy_canary'])
            || (string)$_GET['mad4b_rate_lazy_canary']!=='1'
            || !self::enabled()) return;
        printf("\n<!-- MAD4B_RATE_NATIVE_LAZY deferred=%d mode=%s -->\n",
            self::$deferred,esc_html((string)get_option('mad4b_tour_rates_native_lazy_mode','canary')));
    }
}
add_filter('jet-engine/listing/grid/lazy-load/ensure-assets',
    ['MAD4B_Tour_Rates_Native_Lazy_V1','native_asset_ensure'],80,3);
add_filter('jet-engine/listing/content/elementor',
    ['MAD4B_Tour_Rates_Native_Lazy_V1','capture_native_asset_receipt'],PHP_INT_MAX,2);
add_action('shutdown',['MAD4B_Tour_Rates_Native_Lazy_V1','asset_qa_receipt'],PHP_INT_MAX);
add_filter('jet-engine/listing/grid/is_lazy_load',
    ['MAD4B_Tour_Rates_Native_Lazy_V1','lazy'],50,2);
add_filter('jet-engine/listing/grid/lazy-load/options',
    ['MAD4B_Tour_Rates_Native_Lazy_V1','options'],50,2);
add_action('wp_footer',['MAD4B_Tour_Rates_Native_Lazy_V1','qa'],999);

// A read-only context binding for the one native Rate listing AJAX handler.
add_action('jet-engine/ajax-handlers/before-call-handler',
    ['MAD4B_Tour_Rates_Native_Lazy_V1','verify_signed_rate_ajax'],10);
add_filter('jet-engine/query-builder/types/posts-query/args',
    ['MAD4B_Tour_Rates_Native_Lazy_V1','maintain_verified_query'],999,2);
// Preserve the signed per-Rate context across the initial Elementor
// document render, when JetEngine's main query is temporarily the Tour.
add_action('jet-engine/listings/frontend/setup-data',
    ['MAD4B_Tour_Rates_Native_Lazy_V1','capture_rate'],500,1);
add_filter('elementor/frontend/builder_content_data',
    ['MAD4B_Tour_Rates_Native_Lazy_V1','restore_elementor_rate'],PHP_INT_MAX,2);

