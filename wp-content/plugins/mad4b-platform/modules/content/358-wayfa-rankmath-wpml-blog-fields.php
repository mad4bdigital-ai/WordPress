<?php
/**
 * Plugin Name: Wayfa Rank Math — WPML Blog SEO Field Parity
 * Description: Use Rank Math SEO fields from the translated posts page on ES blog index.
 * Version: 0.1.0
 */
defined('ABSPATH') || exit;

function wayfa_rankmath_blog_translated_page_id(): int {
    if (!is_home() || is_front_page()) return 0;
    if (!class_exists('MAD4B_Site_Runtime_Context') || !MAD4B_Site_Runtime_Context::matches_option_host('mad4b_rankmath_wpml_blog_hosts', false)) return 0;
    if (!has_filter('wpml_current_language')) return 0;
    $lang=apply_filters('wpml_current_language', null);
    if ($lang !== 'es') return 0;
    $english=(int)get_option('page_for_posts',0);
    $spanish=(int)apply_filters('wpml_object_id',$english,'page',false,'es');
    if ($spanish===0 || $spanish===$english || get_post_status($spanish)!=='publish') return 0;
    return $spanish;
}
add_filter('rank_math/frontend/title', static function($title) {
    $id=wayfa_rankmath_blog_translated_page_id();
    if (!$id) return $title;
    $value=(string)get_post_meta($id,'rank_math_title',true);
    if ($value==='') return $title;
    return class_exists('RankMath\\Helper') ? \RankMath\Helper::replace_vars($value,get_post($id)) : $title;
}, 40);
add_filter('rank_math/frontend/description', static function($description) {
    $id=wayfa_rankmath_blog_translated_page_id();
    if (!$id) return $description;
    $value=(string)get_post_meta($id,'rank_math_description',true);
    return $value!=='' ? $value : $description;
}, 40);
