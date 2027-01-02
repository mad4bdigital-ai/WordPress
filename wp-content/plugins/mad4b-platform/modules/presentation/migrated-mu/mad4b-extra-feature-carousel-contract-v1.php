<?php
/**
 * Plugin Name: MAD4B Extra Feature Carousel Contract
 * Description: Defines the authored Feature Carousel independently of the Listing widget and protects tour/locale-sensitive Elementor rendering from stale element cache.
 * Version: 1.0.0
 */
defined('ABSPATH') || exit;

final class MAD4B_Extra_Feature_Carousel_Contract_V1 {
    private const TEMPLATE = 53521; // Canonical WPML Elementor Tour Related Extra Activities template
    private const LISTING = 33747;  // Canonical native JetEngine feature card, NOT the Listing view 53516
    private const QUERY = '176';    // Authored JetEngine current_tour_extras query
    // Approved desktop design contract: 22% feature introduction, 78% cards.
    // Tablet uses 32/68 for readability; mobile stacks both at full width.
    private const DESKTOP_INTRO_PCT = 22;
    private const DESKTOP_CARDS_PCT = 78;
    private const FEATURE_ID = '7078b071';
    private const FEATURE_CLASS = 'shared-extra-feature-carousel';
    private const STANDARD_CLASS = 'shared-extra-standard-listing';
    private const FIXTURE = __DIR__.'/mad4b-extra-feature-contract-v1/feature-root.json';
    private static ?array $fixture = null;
    private static bool $invalidating = false;

    public static function tour(): int {
        if (is_admin() && !wp_doing_ajax()) return 0;
        if (!is_singular('tours-and-activities')) return 0;
        $post = function_exists('shared_presentation_primary_tour_post_v1')
            ? shared_presentation_primary_tour_post_v1() : null;
        $id = $post instanceof WP_Post ? (int)$post->ID : (int)get_queried_object_id();
        return $id > 0 && get_post_type($id)==='tours-and-activities'
            && get_post_status($id)==='publish' ? $id : 0;
    }
    public static function mode(int $id): string {
        return function_exists('mad4b_shared_extra_locale_value_v1')
            ? mad4b_shared_extra_locale_value_v1($id,'extra_options_display_mode')
            : (string)get_post_meta($id,'extra_options_display_mode',true);
    }
    private static function isTarget(int $template): bool {
        if ($template<=0 || get_post_type($template)!=='elementor_library'
            || get_post_status($template)!=='publish') return false;
        if ($template===self::TEMPLATE) return true;
        $default=(string)apply_filters('wpml_default_language','en');
        $canonical=(int)apply_filters('wpml_object_id',$template,'elementor_library',false,$default ?: 'en');
        return $canonical===self::TEMPLATE;
    }
    public static function templateMatches(int $template): bool {
        return self::isTarget($template);
    }
    private static function authored(array $nodes,string $cssClass): ?array {
        foreach($nodes as $node) {
            if (!is_array($node) || ($node['elType']??'')!=='container') continue;
            $classes=preg_split('/\s+/',(string)($node['settings']['css_classes']??''));
            if(in_array($cssClass,$classes,true))return $node;
        }
        return null;
    }
    private static function listingWidget(array &$root): int {
        $found=0;
        $walk=static function(&$nodes)use(&$walk,&$found):void {
            foreach($nodes as &$node){
                if(!is_array($node))continue;
                if(($node['elType']??'')==='widget' &&
                    ($node['widgetType']??'')==='jet-listing-grid') {
                    $id=(string)($node['id']??'');
                    if($id==='33a80c96' && ($node['settings']['custom_query_id']??'')===self::QUERY
                        && ($node['settings']['carousel_enabled']??'')==='yes') {
                        $found++;
                    }
                }
                if(!empty($node['elements']) && is_array($node['elements']))
                    $walk($node['elements']);
            }
            unset($node);
        };
        $roots=[$root];
        $walk($roots);
        return $found;
    }
    private static function fixture(): ?array {
        if(self::$fixture!==null) return self::$fixture?:null;
        self::$fixture=[];
        if(!is_readable(self::FIXTURE))return null;
        $raw=file_get_contents(self::FIXTURE);
        if(!is_string($raw)||strlen($raw)>40000||strlen($raw)<1000)return null;
        $node=json_decode($raw,true);
        if(!is_array($node) || ($node['id']??'')!==self::FEATURE_ID
            || ($node['elType']??'')!=='container'
            || !is_array($node['elements']??null)
            || !self::authored([$node],self::FEATURE_CLASS)
            || self::listingWidget($node)!==1)return null;
        return self::$fixture=$node;
    }
    private static function localizedFeature(array $feature,string $lang): ?array {
        $listing=(int)apply_filters('wpml_object_id',self::LISTING,'jet-engine',false,$lang);
        if(!$listing || get_post_status($listing)!=='publish'
           || get_post_type($listing)!=='jet-engine')return null;
        $count=0;
        $walk=static function(&$nodes)use(&$walk,$listing,&$count):void {
            foreach($nodes as &$node) {
                if(!is_array($node))continue;
                $settings=&$node['settings'];
                if(($node['elType']??'')==='widget'
                    && ($node['widgetType']??'')==='jet-listing-grid'
                    && ($node['id']??'')==='33a80c96'
                    && ($settings['custom_query_id']??'')===self::QUERY) {
                    $settings['lisitng_id']=(string)$listing;
                    $settings['carousel_enabled']='yes';
                    $settings['_element_id']='current_tour_extras';
                    $count++;
                }
                if(($node['elType']??'')==='widget'
                    && ($node['widgetType']??'')==='shortcode'
                    && ($node['id']??'')==='d3213173'
                    && !shortcode_exists('mad4b_extra_select_all_button')) {
                    // Never show an unregistered bulk-select action. The card's native
                    // Add/Remove remains authoritative; this is merely a scroll CTA.
                    $settings['shortcode']='<a class="elementor-button mad4b-extra-intro-link" href="#current_tour_extras">[extra_options_field field="link_label"]</a>';
                }
                if(!empty($node['elements']) && is_array($node['elements']))
                    $walk($node['elements']);
            }
            unset($node);
        };
        $nodes=[$feature];
        $walk($nodes);
        if($count!==1)return null;
        $feature=$nodes[0];
        // Enforce the authored Feature layout in the runtime projection without
        // editing WPML templates. A malformed template fails closed.
        if(count((array)($feature['elements']??[]))!==2
            || ($feature['elements'][0]['elType']??'')!=='container'
            || ($feature['elements'][1]['elType']??'')!=='container'
            || !str_contains((string)($feature['elements'][0]['settings']['css_classes']??''),'mad4b-extra-feature-intro')
            || !str_contains((string)($feature['elements'][1]['settings']['css_classes']??''),'mad4b-extra-feature-collection'))
            return null;
        $feature['elements'][0]['settings']['width']=['unit'=>'%','size'=>self::DESKTOP_INTRO_PCT];
        $feature['elements'][1]['settings']['width']=['unit'=>'%','size'=>self::DESKTOP_CARDS_PCT];
        $classes=preg_split('/\s+/',trim((string)($feature['settings']['css_classes']??'')));
        $classes=array_values(array_filter(array_unique(array_merge(
            $classes,[self::FEATURE_CLASS,'mad4b-extra-feature-cards-v1']))));
        $feature['settings']['css_classes']=implode(' ',$classes);
        return $feature;
    }
    public static function presentation(array $nodes,int $template): array {
        $tour=self::tour();
        if(!$tour || !self::isTarget($template) ||
            is_admin() || isset($_GET['elementor-preview']) ||
            self::mode($tour)!=='carousel' ||
            (string)get_post_meta($tour,'tour_extras_status',true)!=='1')
            return $nodes;
        // A populated, source-authorized relation is required. Never emit an
        // optional card or price without the canonical selection contract.
        if(!function_exists('shared_product_optional_tour_ids_for_tour'))return $nodes;
        $allowed=shared_product_optional_tour_ids_for_tour($tour);
        if(is_wp_error($allowed)||!is_array($allowed)||!$allowed)return $nodes;

        $lang=(string)apply_filters('wpml_current_language','en');
        if(!preg_match('/^[a-z]{2,5}$/D',$lang))return $nodes;
        $wayfa=class_exists('MAD4B_Site_Runtime_Context',false)&&MAD4B_Site_Runtime_Context::matches_option_host('mad4b_extra_feature_carousel_hosts',false);
        // The Tours.dev authored feature is the source-of-truth for design.
        // For Wayfa, use the pinned source fixture rather than turning the
        // old Listing card into a Swiper slide.
        $source=$wayfa?self::fixture():self::authored($nodes,self::FEATURE_CLASS);
        if(!$source && !$wayfa)$source=self::fixture();
        if(!$source)return $nodes;
        $feature=self::localizedFeature($source,$lang);
        if(!$feature)return $nodes;
        // Exactly one true Feature Carousel; do not render Listing, synthetic
        // duplicate cards, or the legacy unbounded second root.
        return [$feature];
    }
    private static function featureCard(int $template): bool {
        if(get_post_type($template)!=='jet-engine' || get_post_status($template)!=='publish')
            return false;
        if($template===self::LISTING)return true;
        $default=(string)apply_filters('wpml_default_language','en');
        return (int)apply_filters('wpml_object_id',$template,'jet-engine',false,$default?:'en')===self::LISTING;
    }
    public static function cardSelection(array $nodes,int $template): array {
        $tour=self::tour();
        if(!$tour || is_admin() || isset($_GET['elementor-preview'])
           || self::mode($tour)!=='carousel' || !self::featureCard($template)
           || !shortcode_exists('extra_select_actions'))return $nodes;
        $original=$nodes;
        if(!isset($nodes[0]) || ($nodes[0]['id']??'')!=='7d5f640' ||
           ($nodes[0]['elType']??'')!=='container' ||
           !is_array($nodes[0]['elements']??null))return $original;
        // Never duplicate an authored action or turn the card into the
        // unrelated standard Listing template. Only supply a missing action.
        // WPML card translations use independent Elementor widget IDs, e.g.
        // ES b3d4193 and IT 5cd26fc. Identity is the native shortcode
        // contract, not the English widget ID. Do not append duplicates.
        foreach($nodes[0]['elements'] as $child)
            if(($child['widgetType']??'')==='shortcode'
               && trim((string)($child['settings']['shortcode']??''))==='[extra_select_actions]')
                return $original;
        $source=json_decode((string)get_post_meta(self::LISTING,'_elementor_data',true),true);
        if(!is_array($source)||($source[0]['id']??'')!=='7d5f640')return $original;
        $matches=array_values(array_filter((array)($source[0]['elements']??[]),
            static fn($node)=>is_array($node) && ($node['id']??'')==='56c59488'
               && ($node['widgetType']??'')==='shortcode'
               && ($node['settings']['shortcode']??'')==='[extra_select_actions]'));
        if(count($matches)!==1)return $original;
        $nodes[0]['elements'][]=$matches[0];
        return $nodes;
    }
    public static function cacheOption($pre) {
        if(!class_exists('\Elementor\Plugin'))return $pre;
        $docs=\Elementor\Plugin::$instance->documents??null;
        if(!$docs || !method_exists($docs,'get_current'))return $pre;
        $document=$docs->get_current();
        if(!$document || !method_exists($document,'get_id'))return $pre;
        $document_id=(int)$document->get_id();
        $main_id=method_exists($document,'get_main_id')?(int)$document->get_main_id():0;
        // Nested JetEngine documents have a template get_id() distinct from
        // their enclosing page's get_main_id(). Both must be consulted:
        // otherwise first-party cache can store a tour-specific card globally.
        if(self::featureCard($document_id) || ($main_id && self::featureCard($main_id)))
            return 'disable';
        $tour=self::tour();
        if(!$tour || self::mode($tour)!=='carousel')return $pre;
        return (self::isTarget($document_id)||($main_id && self::isTarget($main_id)))
            ?'disable':$pre;
    }
    public static function metaChanged($meta_id,$id,$key,$value): void {
        if(self::$invalidating || !in_array((string)$key,
            ['extra_options_display_mode','tour_optional_extras','tour_extras_status'],true))return;
        $id=(int)$id;
        if(get_post_type($id)!=='tours-and-activities')return;
        self::$invalidating=true;
        try {
            $ids=[self::TEMPLATE,self::LISTING];
            global $wpdb;
            $t=$wpdb->prefix.'icl_translations';
            if($wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s',$t))===$t){
                foreach([[self::TEMPLATE,'post_elementor_library'],
                         [self::LISTING,'post_jet-engine']] as [$canonical,$elementType]){
                    $results=$wpdb->get_col($wpdb->prepare(
                        "SELECT b.element_id FROM $t a JOIN $t b ON a.trid=b.trid AND a.element_type=b.element_type
                         WHERE a.element_id=%d AND a.element_type=%s",$canonical,$elementType));
                    foreach($results as $v)$ids[]=(int)$v;
                }
            }
            foreach(array_unique($ids) as $template){
                if(!self::isTarget($template) && !self::featureCard($template))continue;
                delete_post_meta($template,'_elementor_element_cache');
                wp_cache_delete($template,'post_meta');
                clean_post_cache($template);
            }
        }finally{self::$invalidating=false;}
    }
    public static function css(): void {
        $id=self::tour();
        if(!$id || self::mode($id)!=='carousel')return;
        $brand_radius=16;
        $lf=get_option('look-and-feel',[]);
        if(is_array($lf) && isset($lf['mad4b_city_card_radius_v1']) && is_numeric($lf['mad4b_city_card_radius_v1'])){
            $brand_radius=max(0,min(40,(int)$lf['mad4b_city_card_radius_v1']));
        }elseif(function_exists('company_brand_presentation_context')){
            $ctx=company_brand_presentation_context();
            if(is_array($ctx) && isset($ctx['radii']['card']) && is_numeric($ctx['radii']['card'])){
                $brand_radius=max(0,min(40,(int)$ctx['radii']['card']));
            }
        }
        $kit_id=absint(get_option('elementor_active_kit',0));
        if($kit_id){
            $kit_settings=get_post_meta($kit_id,'_elementor_page_settings',true);
            if(is_array($kit_settings) && isset($kit_settings['container_border_radius']['top']) && is_numeric($kit_settings['container_border_radius']['top'])){
                $kit_r=max(0,min(40,(int)$kit_settings['container_border_radius']['top']));
                if(!is_array($lf) || empty($lf['mad4b_city_card_radius_v1']))$brand_radius=$kit_r;
            }
        }
        echo '<style id="mad4b-extra-feature-source-parity-v1">'
          .'.mad4b-extra-feature-cards-v1{display:flex;align-items:stretch;gap:0;max-width:100%;min-width:0;}'
          .'body.single-tours-and-activities #you_may_like{padding-inline:0!important;margin-inline:-10px!important;width:calc(100% + 20px)!important;max-width:none!important;}'
          .'.mad4b-extra-feature-cards-v1 .mad4b-extra-feature-intro{flex:0 0 '.self::DESKTOP_INTRO_PCT.'%;width:'.self::DESKTOP_INTRO_PCT.'%;min-width:0;box-sizing:border-box;padding:24px;z-index:auto!important;}'
          .'.mad4b-extra-feature-cards-v1 .mad4b-extra-feature-collection{flex:1 1 '.self::DESKTOP_CARDS_PCT.'%;width:'.self::DESKTOP_CARDS_PCT.'%;min-width:0;box-sizing:border-box;overflow:visible;position:relative;z-index:2;}'
          .'.mad4b-extra-feature-cards-v1 .jet-listing-grid,.mad4b-extra-feature-cards-v1 .jet-listing-grid__items{min-width:0;max-width:100%;}'
          // Wayfa's saved Elementor post-53521.css still contains the legacy
          // -120px widget margin and off-grid arrow coordinates. Runtime
          // design projection uses the newer source geometry; override only
          // the authored Feature widget, not other shared Tour cards.
          .'.mad4b-extra-feature-cards-v1 .mad4b-extra-cards-carousel > .elementor-widget-container{margin:0!important;padding:0!important;min-width:0!important;width:100%!important;max-width:100%!important;}'
          .'.mad4b-extra-feature-cards-v1 .mad4b-extra-cards-carousel .jet-listing-grid__slider-icon{z-index:5!important;}'
          .'.mad4b-extra-feature-cards-v1 .mad4b-extra-cards-carousel .jet-listing-grid__slider-icon.prev-arrow{left:10px!important;right:auto!important;}'
          .'.mad4b-extra-feature-cards-v1 .mad4b-extra-cards-carousel .jet-listing-grid__slider-icon.next-arrow{right:10px!important;left:auto!important;}'
          .'@media(max-width:1024px){.mad4b-extra-feature-cards-v1 .mad4b-extra-feature-intro{flex-basis:32%;width:32%;}.mad4b-extra-feature-cards-v1 .mad4b-extra-feature-collection{flex-basis:68%;width:68%;}}'
          .'@media(max-width:767px){.mad4b-extra-feature-cards-v1{flex-direction:column;gap:0!important;}.mad4b-extra-feature-cards-v1 .mad4b-extra-feature-intro,.mad4b-extra-feature-cards-v1 .mad4b-extra-feature-collection{flex:1 1 100%;width:100%;}.mad4b-extra-feature-cards-v1 .mad4b-extra-feature-intro{padding:20px;--m4-extra-intro-radius:'.$brand_radius.'px;border-radius:var(--company-brand-radius-card,var(--m4-extra-intro-radius,16px))!important;--border-radius:var(--company-brand-radius-card,var(--m4-extra-intro-radius,16px))!important;overflow:hidden;}.mad4b-extra-feature-cards-v1 .mad4b-extra-feature-collection{padding-top:8px!important;}.mad4b-extra-feature-cards-v1 .mad4b-extra-cards-carousel .jet-listing-grid__slider-icon.prev-arrow,.mad4b-extra-feature-cards-v1 .mad4b-extra-cards-carousel .jet-listing-grid__slider-icon.next-arrow{top:8px!important;}}'
          .'</style>';
    }
}
add_filter('elementor/frontend/builder_content_data',
    ['MAD4B_Extra_Feature_Carousel_Contract_V1','presentation'],9995,2);
add_filter('elementor/frontend/builder_content_data',
    ['MAD4B_Extra_Feature_Carousel_Contract_V1','cardSelection'],9996,2);
add_filter('pre_option_elementor_element_cache_ttl',
    ['MAD4B_Extra_Feature_Carousel_Contract_V1','cacheOption'],99,1);
foreach(['added_post_meta','updated_post_meta','deleted_post_meta'] as $hook)
    add_action($hook,['MAD4B_Extra_Feature_Carousel_Contract_V1','metaChanged'],95,4);
add_action('wp_head',['MAD4B_Extra_Feature_Carousel_Contract_V1','css'],70);
