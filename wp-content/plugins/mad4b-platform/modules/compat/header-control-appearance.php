<?php
/** Plugin Name: Header Control Appearance
 * Presentation only: native Elementor owns button/tab styling; these rules
 * normalize WPML, currency and market controls inside Theme Builder headers.
 */
defined('ABSPATH') || exit;
add_action('wp_enqueue_scripts',static function(){
 $root=dirname(__DIR__,2);
 $asset='assets/presentation/header-control-appearance.css';
 $file=$root.'/'.$asset;
 if(!is_readable($file))return;
 wp_enqueue_style('header-control-appearance',plugins_url($asset,$root.'/mad4b-platform.php'),[],hash_file('sha256',$file));
},99);
