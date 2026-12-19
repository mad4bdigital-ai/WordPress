<?php
/**
 * Plugin Name: MAD4B Rate Filter Provider Binding Integrity
 * Description: Bind signed JetSmartFilters rate providers to the actual JetEngine Query 310 widget, not an unrelated listing's first stored settings.
 * Version: 1.0.0
 */
defined('ABSPATH') || exit;
final class MAD4B_Rate_Filter_Provider_Binding_V1 {
    private static array $nativeSettings=[];
    public static function capture($args,$widget,$settings=null) {
        if(is_admin()||wp_doing_ajax()||!is_singular('tours-and-activities')
          ||!is_object($widget)||!method_exists($widget,'get_name')
          ||$widget->get_name()!=='jet-listing-grid'
          ||!method_exists($widget,'get_settings')
          ||!method_exists($widget,'get_required_settings'))return $args;
        $raw=$widget->get_settings();
        if(!is_array($raw))return $args;
        $provider=(string)($raw['_element_id']??'');
        if(!in_array($provider,['tour_rates','tour_rates_accordion'],true))return $args;
        if((int)($raw['custom_query_id']??0)!==310
          ||!filter_var($raw['custom_query']??false,FILTER_VALIDATE_BOOLEAN))return $args;
        $listing=(int)($raw['lisitng_id']??0);
        if(!$listing||get_post_status($listing)!=='publish')return $args;
        $required=$widget->get_required_settings();
        if(!is_array($required)
            ||(int)($required['custom_query_id']??0)!==310
            ||(int)($required['lisitng_id']??0)!==$listing
            ||(string)($required['_element_id']??'')!==$provider)return $args;
        self::$nativeSettings[$provider]=$required;
        return $args;
    }
    private static function from_published_template(string $provider):array {
        if(!in_array($provider,['tour_rates','tour_rates_accordion'],true))return [];
        $locale=(string)apply_filters('wpml_current_language','en');
        // Current portable source Tour Rate template; WPML mapping follows
        // its translated Elementor documents rather than fixed language IDs.
        $source=absint(apply_filters('mad4b_rate_provider_elementor_template',48317));
        $template=(int)apply_filters('wpml_object_id',$source,'elementor_library',true,$locale);
        if(!$template||get_post_type($template)!=='elementor_library'
            ||get_post_status($template)!=='publish')return [];
        $nodes=json_decode((string)get_post_meta($template,'_elementor_data',true),true);
        if(!is_array($nodes))return [];
        $matches=[];
        $walk=static function($children)use(&$walk,&$matches,$provider):void {
            foreach((array)$children as $node){
                if(!is_array($node))continue;
                $s=$node['settings']??[];
                if(($node['widgetType']??'')==='jet-listing-grid'
                  &&is_array($s)&&($s['_element_id']??'')===$provider
                  &&(int)($s['custom_query_id']??0)===310
                  &&filter_var($s['custom_query']??false,FILTER_VALIDATE_BOOLEAN))
                    $matches[]=$node;
                if(!empty($node['elements']))$walk($node['elements']);
            }
        };
        $walk($nodes);
        if(count($matches)!==1||!function_exists('jet_engine'))return [];
        $node=$matches[0];
        $listing=(int)($node['settings']['lisitng_id']??0);
        if(!$listing||get_post_status($listing)!=='publish')return [];
        $instance=jet_engine()->listings->get_render_instance('listing-grid',$node['settings']);
        if(!is_object($instance)||!method_exists($instance,'get_required_settings'))return [];
        $required=$instance->get_required_settings();
        if(!is_array($required)||($required['_element_id']??'')!==$provider
           ||(int)($required['custom_query_id']??0)!==310
           ||(int)($required['lisitng_id']??0)!==$listing)return [];
        $required['_id']=(string)($node['id']??'');
        return $required;
    }
    public static function expected_listing(string $provider):int {
        $s=self::from_published_template($provider);
        return is_array($s)?absint($s['lisitng_id']??0):0;
    }
    public static function bind(array $localized):array {
        if(is_admin()||wp_doing_ajax()||!is_singular('tours-and-activities'))return $localized;
        // Vendor computes its original jsf_signature AFTER this filter.
        // Never generate a replacement signature or weaken verification.
        // Query 310's rate widget can be rendered from a nested Elementor
        // document without passing the normal posts-query-args capture hook.
        // Resolve its authored settings only when the existing provider is
        // demonstrably misbound, via the site's WPML Elementor template.
        foreach(['tour_rates','tour_rates_accordion'] as $provider) {
            if(!isset($localized['settings']['jet-engine'][$provider]))continue;
            $prior=$localized['settings']['jet-engine'][$provider];
            if(!is_array($prior))continue;
            if((int)($prior['custom_query_id']??0)===310
                &&(string)($prior['_element_id']??'')===$provider)continue;
            if(empty(self::$nativeSettings[$provider]))
                self::$nativeSettings[$provider]=self::from_published_template($provider);
        }
        foreach(self::$nativeSettings as $provider=>$required) {
            if(!is_array($required)||!$required)continue;
            if(!isset($localized['settings']['jet-engine'][$provider]))continue;
            $prior=$localized['settings']['jet-engine'][$provider];
            if(!is_array($prior))continue;
            if((int)($prior['lisitng_id']??0)===(int)$required['lisitng_id']
              &&(int)($prior['custom_query_id']??0)===310)continue;
            $localized['settings']['jet-engine'][$provider]=$required;
        }
        return $localized;
    }
}
add_filter('jet-engine/listing/grid/posts-query-args',
    ['MAD4B_Rate_Filter_Provider_Binding_V1','capture'],95,3);
add_filter('jet-smart-filters/filters/localized-data',
    ['MAD4B_Rate_Filter_Provider_Binding_V1','bind'],95,1);

