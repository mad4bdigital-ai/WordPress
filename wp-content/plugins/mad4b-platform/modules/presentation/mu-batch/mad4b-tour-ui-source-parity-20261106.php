<?php
/**
 * Plugin Name: MAD4B Tour UI Source Parity
 * Description: Scope source-matched Rate actions, quote typography and sticky inquiry to public single tours.
 * Version: 1.0.0
 */
defined('ABSPATH') || exit;
add_action('wp_enqueue_scripts', static function (): void {
    if (is_admin() || !is_singular('tours-and-activities')) return;
    $resolve = static function (string $name): ?array {
        $mu = defined('WPMU_PLUGIN_DIR') ? WPMU_PLUGIN_DIR . '/assets/' . $name : '';
        if ($mu !== '' && is_readable($mu)) return [$mu, content_url('mu-plugins/assets/' . $name)];
        $bundled = dirname(__DIR__, 3) . '/assets/bundled-mu/assets/' . $name;
        if (is_readable($bundled)) return [$bundled, plugins_url('assets/bundled-mu/assets/' . $name, dirname(__DIR__, 3) . '/mad4b-platform.php')];
        return null;
    };
    $style = $resolve('mad4b-tour-ui-source-parity-20261106.css');
    $js = $resolve('mad4b-tour-estimate-caption-20261106.js');
    if ($style !== null) wp_enqueue_style('mad4b-tour-ui-source-parity', $style[1], [], (string)filemtime($style[0]));
    if ($js !== null) {
        wp_enqueue_script('mad4b-tour-estimate-caption', $js[1], [], (string)filemtime($js[0]), true);
        $base_caption = 'Tour estimate · subject to confirmation';
        do_action('wpml_register_single_string','MAD4B Tour UI','tour_estimate_caption',$base_caption);
        $caption = apply_filters('wpml_translate_single_string',$base_caption,'MAD4B Tour UI','tour_estimate_caption');
        $language = strtolower(substr((string)apply_filters('wpml_current_language',determine_locale()),0,2));
        $fallback = [
            'ar'=>'تقدير تكلفة الرحلة · يخضع للتأكيد',
            'es'=>'Presupuesto del tour · sujeto a confirmación',
            'fr'=>'Estimation du voyage · sous réserve de confirmation',
            'de'=>'Reisepreis-Schätzung · vorbehaltlich Bestätigung',
            'it'=>'Preventivo del tour · soggetto a conferma',
        ];
        if (!is_string($caption) || $caption === $base_caption) $caption = $fallback[$language] ?? $base_caption;
        wp_add_inline_script('mad4b-tour-estimate-caption',
            'window.MAD4BTourUiSourceParityV1='.wp_json_encode(['caption'=>$caption],JSON_HEX_TAG|JSON_HEX_AMP|JSON_HEX_APOS|JSON_HEX_QUOT).';','before');
    }
    // Wayfatours uses the same Elementor Rate structures but does not have
    // the original source-owned inline Rate-selection UI script/styles.
    if (strpos((string)home_url('/'),'wayfatours.com') === false) return;
    $rate_css = $resolve('mad4b-source-rate-actions-20261106.css');
    $rate_js = $resolve('mad4b-source-rate-actions-20261106.js');
    if ($rate_css !== null) wp_enqueue_style('mad4b-source-rate-actions', $rate_css[1], ['mad4b-tour-ui-source-parity'], (string)filemtime($rate_css[0]));
    if ($rate_js !== null) wp_enqueue_script('mad4b-source-rate-actions', $rate_js[1], [], (string)filemtime($rate_js[0]), true);
}, 99);
add_filter('script_loader_tag', static function ($tag,$handle) {
    if (!in_array($handle,['mad4b-tour-estimate-caption','mad4b-source-rate-actions'],true)) return $tag;
    return preg_replace('/<script\b/i','<script data-no-defer="1" data-no-optimize="1"',$tag,1);
}, 50, 2);
