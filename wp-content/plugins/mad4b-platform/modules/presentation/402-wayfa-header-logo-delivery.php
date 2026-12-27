<?php
/**
 * Plugin Name: Wayfa — Responsive Header Logo Delivery
 * Version: 1.0.0
 * Description: Restricts only the shared Wayfa header logo widget to a
 * right-sized, native attachment rendition. Retains its Elementor dynamic tag.
 */
defined('ABSPATH') || exit;
add_filter('elementor/widget/render_content', static function ($html, $widget) {
    if (!class_exists('MAD4B_Site_Runtime_Context')||!MAD4B_Site_Runtime_Context::matches_option_host('mad4b_header_logo_hosts',false))return $html;
    if (!is_object($widget) || !method_exists($widget,'get_id') ||
        $widget->get_id() !== 'd570071' || !method_exists($widget,'get_name') ||
        $widget->get_name() !== 'image') return $html;
    if (!str_contains((string)$html,'wp-image-67442'))return $html;
    $src=wp_get_attachment_image_src(67442,'medium');
    if (!$src || (int)$src[1]!==300 || (int)$src[2]!==196) return $html;
    if (!class_exists('WP_HTML_Tag_Processor'))return $html;
    $htmltag=new WP_HTML_Tag_Processor($html);
    while ($htmltag->next_tag('img')) {
        $classes=(string)$htmltag->get_attribute('class');
        if (!str_contains($classes,'wp-image-67442'))continue;
        $htmltag->set_attribute('src',$src[0]);
        $htmltag->set_attribute('srcset',$src[0].' 300w');
        $htmltag->set_attribute('sizes','(max-width: 767px) 100px, 110px');
        $htmltag->set_attribute('width',300);
        $htmltag->set_attribute('height',196);
        $htmltag->set_attribute('loading','eager');
        $htmltag->set_attribute('decoding','async');
        return $htmltag->get_updated_html();
    }
    return $html;
},80,2);
