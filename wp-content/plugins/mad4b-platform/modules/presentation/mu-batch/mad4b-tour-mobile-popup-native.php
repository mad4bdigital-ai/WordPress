<?php
/**
 * Plugin Name: MAD4B Tour Native Elementor Popup Mobile Reliability
 * Description: Elementor Pro popup buttons keep their original dynamic targets; ensure touch activation and accessible tap targets only on Tour pages.
 * Version: 1.0.1
 */
defined('ABSPATH') || exit;
function mad4b_tour_mobile_popup_main_request_v1():bool {
 global $wp_the_query;
 if($wp_the_query instanceof WP_Query && $wp_the_query->is_singular('tours-and-activities'))return true;
 return is_singular('tours-and-activities');
}
add_action('elementor/frontend/before_enqueue_scripts',static function(){
 if(!mad4b_tour_mobile_popup_main_request_v1() || !class_exists('ElementorPro\\Plugin',false))return;
 if(!wp_script_is('elementor-pro-frontend','registered'))return;
 wp_enqueue_script('elementor-pro-frontend');
 $file=is_readable(__DIR__.'/mad4b-tour-mobile-popup/click.js')?__DIR__.'/mad4b-tour-mobile-popup/click.js':(WPMU_PLUGIN_DIR.'/mad4b-tour-mobile-popup/click.js');
 $js=is_readable($file)?file_get_contents($file):false;
 if(is_string($js)&&$js!=='')wp_add_inline_script('elementor-pro-frontend',$js,'after');
},30);
add_action('wp_enqueue_scripts',static function(){
 if(!mad4b_tour_mobile_popup_main_request_v1())return;
 $file=is_readable(__DIR__.'/mad4b-tour-mobile-popup/touch.css')?__DIR__.'/mad4b-tour-mobile-popup/touch.css':(WPMU_PLUGIN_DIR.'/mad4b-tour-mobile-popup/touch.css');
 if(!is_readable($file))return;
 wp_register_style('mad4b-tour-mobile-popup-touch',false,[], '1.0.0');
 wp_enqueue_style('mad4b-tour-mobile-popup-touch');
 wp_add_inline_style('mad4b-tour-mobile-popup-touch',file_get_contents($file));
},95);
