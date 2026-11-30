<?php
/** Public browser adapter: no route, product, post or site identity hardcoded. */
if(!defined('ABSPATH'))return;
add_action('wp_enqueue_scripts',static function(){
 $handle='booking-context-filter-bridge';
 $src=plugins_url('../assets/js/context-filter-bridge.js',__FILE__);
 wp_enqueue_script($handle,$src,['jquery'],filemtime(dirname(__DIR__).'/assets/js/context-filter-bridge.js'),true);
 $contracts=[];
 foreach(\BookingContext\filter_contracts() as $contract) {
  $contracts[]=['provider'=>$contract['provider'],'context_provider'=>$contract['context_provider']];
 }
 wp_add_inline_script($handle,'window.BookingContextSettings='.wp_json_encode([
  'endpoint'=>esc_url_raw(rest_url('booking-context/v1/issue')),'contracts'=>$contracts
 ],JSON_UNESCAPED_SLASHES|JSON_UNESCAPED_UNICODE).';','before');
},15);
