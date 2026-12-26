<?php
/** Plugin Name: Native Jet Listing Slider Layout Stability */
if(!defined('ABSPATH'))exit;
add_action('wp_enqueue_scripts',static function(){
 if(!is_tax())return;
 $l=__DIR__.'/assets/jet-listing-slider-layout.js';$file=is_file($l)?$l:(WPMU_PLUGIN_DIR.'/assets/jet-listing-slider-layout.js');$u=is_file($l)?plugins_url('assets/jet-listing-slider-layout.js',__FILE__):content_url('mu-plugins/assets/jet-listing-slider-layout.js');if(!is_file($file))return;wp_enqueue_script('native-jet-slider-layout',$u,
  [],(string)filemtime($file),true);
},30);
