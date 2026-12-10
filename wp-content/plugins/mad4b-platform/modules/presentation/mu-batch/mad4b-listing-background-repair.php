<?php
/** Restore JetEngine term-image background in destination listing cards. */
add_action('elementor/frontend/container/before_render', static function ($element) {
    $target = array('95d1c9c', '46370df3', '85bc6bc');
    if (!in_array($element->get_id(), $target, true)) return;
    if (!function_exists('jet_engine') || !isset(jet_engine()->listings->data)) return;
    $term = jet_engine()->listings->data->get_current_object();
    if (!($term instanceof WP_Term) || $term->taxonomy !== 'destinations') return;
    $value = get_term_meta($term->term_id, 'featured_image', true);
    if (is_numeric($value)) $url = wp_get_attachment_image_url((int) $value, 'full');
    else $url = filter_var($value, FILTER_VALIDATE_URL) ? $value : false;
    if (!$url) return;
    $upload = wp_get_upload_dir();
    $urlpath = wp_parse_url($url, PHP_URL_PATH);
    $basepath = wp_parse_url($upload['baseurl'], PHP_URL_PATH);
    $basepath = rtrim((string) $basepath, '/');
    if (!is_string($urlpath) || strpos($urlpath, $basepath . '/') !== 0) return;
    $relative = rawurldecode(substr($urlpath, strlen($basepath) + 1));
    if (strpos($relative, '..') !== false || !is_file($upload['basedir'] . '/' . $relative)) return;
    $element->add_render_attribute('_wrapper', 'style', 'background-image:url("' . esc_url($url) . '")!important;');
}, 50);
