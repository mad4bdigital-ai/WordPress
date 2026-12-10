<?php
/** Plugin Name: MAD4B Destination Card Native Interaction
 * Decorative overlays never own the pointer; existing native anchors own navigation.
 */
defined('ABSPATH')||exit;
add_action('wp_enqueue_scripts',static function(){
 wp_register_style('mad4b-destination-card-interaction',false,[], '1.0.0');wp_enqueue_style('mad4b-destination-card-interaction');
 wp_add_inline_style('mad4b-destination-card-interaction', '
.mad4b-role-destination-card{position:relative;isolation:isolate;cursor:pointer}
.mad4b-role-destination-card::before,
.mad4b-role-destination-card::after{pointer-events:none!important}
.mad4b-role-destination-card .elementor-widget-heading,
.mad4b-role-destination-card .elementor-widget-heading>.elementor-widget-container,
.mad4b-role-destination-card .elementor-heading-title,
.mad4b-role-destination-card .elementor-heading-title>a{position:static}
.mad4b-role-destination-card .elementor-heading-title>a::after{content:"";position:absolute;inset:0;z-index:3;border-radius:inherit}
.mad4b-role-destination-card:focus-within{outline:2px solid currentColor;outline-offset:3px}
.mad4b-role-destination-banner .elementor-cta::before,
.mad4b-role-destination-banner .elementor-cta::after,
.mad4b-role-destination-banner .elementor-cta__bg-wrapper,
.mad4b-role-destination-banner .elementor-cta__bg-overlay{pointer-events:none!important}
.mad4b-role-destination-banner .elementor-cta__content{position:relative;z-index:2}
.mad4b-role-destination-banner .elementor-cta__button{position:relative;z-index:3;pointer-events:auto!important}
');
},99);
