<?php
defined('ABSPATH') || exit;

/**
 * A lazy preference is not a delivery certificate. Preserve editor/AJAX
 * behavior, and retain native full SSR for unproven anonymous page renders.
 * Neither the stored widget nor JetEngine's signed request is rewritten.
 */
function mad4b_secondary_listing_delivery_guard_v1($enabled,$settings) {
    if (!$enabled || is_admin() || wp_doing_ajax() || is_user_logged_in()
        || is_preview() || (defined('REST_REQUEST') && REST_REQUEST)
        || (defined('WP_CLI') && WP_CLI)) return $enabled;
    if (class_exists('Elementor\\Plugin') && isset(\Elementor\Plugin::$instance->editor)
        && \Elementor\Plugin::$instance->editor->is_edit_mode()) return $enabled;
    if (!is_array($settings) || !function_exists('mad4b_secondary_grid_lazy_eligible')
        || !function_exists('mad4b_secondary_grid_lazy_ajax_parity_proven')
        || !function_exists('mad4b_secondary_grid_lazy_measured_mobile_height')) return false;
    $manager=class_exists('Elementor\\Plugin') ? (\Elementor\Plugin::$instance->documents??null) : null;
    $document=is_object($manager)&&method_exists($manager,'get_current')?$manager->get_current():null;
    $id=is_object($document)&&method_exists($document,'get_main_id')?absint($document->get_main_id()):0;
    $query=absint($settings['custom_query_id']??0);
    $listing=absint($settings['lisitng_id']??0);
    $element=$settings['_id']??'';
    if (!$id || !$query || !$listing || !is_string($element) || $element===''
        || !filter_var($settings['custom_query']??false,FILTER_VALIDATE_BOOLEAN)
        || !function_exists('mad4b_secondary_grid_inner_source_widget')) return false;
    $source=mad4b_secondary_grid_inner_source_widget($id,$element);
    if (!is_array($source) || absint($source['custom_query_id']??0)!==$query
        || absint($source['lisitng_id']??0)!==$listing
        || !filter_var($source['custom_query']??false,FILTER_VALIDATE_BOOLEAN)) return false;
    return mad4b_secondary_grid_lazy_eligible($settings)
        && mad4b_secondary_grid_lazy_ajax_parity_proven($query,$listing,$id)
        && mad4b_secondary_grid_lazy_measured_mobile_height($settings)>0
        && mad4b_secondary_grid_lazy_measured_mobile_height($settings,'wide')>0;
}
add_filter('jet-engine/listing/grid/is_lazy_load','mad4b_secondary_listing_delivery_guard_v1',1000,2);
