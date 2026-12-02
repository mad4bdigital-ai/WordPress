<?php
if(!defined('WP_HOME')||WP_HOME!=='https://fixture.example.test'||wp_get_environment_type()!=='local')return;
add_action('jet-smart-filters/render/ajax/before',static function($render,$provider,$qid){
 if($provider!=='jet-engine'||$qid!=='p1-commerce-query'||!is_readable(ABSPATH.'commerce-query-ids.json'))return;
 $lang=apply_filters('wpml_current_language',null);
 $w=$GLOBALS['woocommerce_wpml']??null;
 if(!$w||!$w->multi_currency)return;
 $seed=json_decode(file_get_contents(ABSPATH.'commerce-query-ids.json'),true);
 $product=wc_get_product($seed['products'][$lang]??0);
 header('X-Fixture-Ajax-Context: '.base64_encode(wp_json_encode(['language'=>$lang,'currency'=>get_woocommerce_currency(),'native_currency'=>$w->multi_currency->get_client_currency(),'price'=>$product?$product->get_price():null,'currency_filters'=>$w->multi_currency->load_filters])));
},PHP_INT_MAX,3);
