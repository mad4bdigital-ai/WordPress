<?php
/**
 * Plugin Name: MAD4B Global-Color CTA Contrast Fix (Staging)
 * Description: Scope Explorer CTA normal-text contrast to Elementor global primary, preserving hover and global typography.
 * Version: 0.1.0-staging
 */
defined('ABSPATH')||exit;
require_once dirname(__DIR__,2).'/includes/class-mad4b-portable-module-scope.php';
add_action('wp_head',static function(){
    if(is_admin()||!MAD4B_Portable_Module_Scope_V1::local_available())return;
    $config=get_option('mad4b_explore_global_contrast_v1',[]);
    if(!is_array($config)||empty($config['enabled']))return;
    $widget=$config['widget_id']??'';
    $legacy=$widget===''&&MAD4B_Portable_Module_Scope_V1::enabled('311-mad4b-explore-global-contrast');
    if($legacy)$widget='40a11b6b';
    $fallback=$legacy?'#102D40':'currentColor';
    if(!is_string($widget)||!preg_match('/^[a-zA-Z0-9_-]{1,64}$/D',$widget))return;
    // Normal state only. Hover/focus stays governed by the Elementor kit.
    echo '<style id="mad4b-global-cta-contrast" data-no-optimize="1">.elementor-element-'.esc_attr($widget).' a.elementor-button:not(:hover):not(:focus-visible),.elementor-element-'.esc_attr($widget).' a.elementor-button:not(:hover):not(:focus-visible) .elementor-button-text{color:var(--e-global-color-primary,'. $fallback .')!important}</style>';
},90);
