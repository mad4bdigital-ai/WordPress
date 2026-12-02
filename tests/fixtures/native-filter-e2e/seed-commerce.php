<?php
/** Only synthetic prices and translations; never run on a company database. */
if(PHP_SAPI!=='cli'||getenv('MAD4B_ISOLATED_NATIVE_FIXTURE')!=='1')exit(2);
require getcwd().'/wp-load.php';
if(!defined('WP_HOME')||WP_HOME!=='https://fixture.example.test'||wp_get_environment_type()!=='local')exit(2);
wp_set_current_user(1);
global $sitepress,$woocommerce_wpml;
if(!$sitepress->get_setting('setup_complete')||!wcml_is_multi_currency_on())throw new RuntimeException('native providers not configured');
update_option('woocommerce_coming_soon','no'); // Publish only the synthetic, isolated store.
$rates=['USD'=>1,'EUR'=>0.8,'EGP'=>50,'GBP'=>0.75];
$settings=$woocommerce_wpml->get_settings();
foreach($rates as $code=>$rate)$settings['currency_options'][$code]=['rate'=>$rate,'languages'=>['en'=>1,'es'=>1],'rounding'=>'disabled','num_decimals'=>2];
$settings['default_currencies']=['en'=>'USD','es'=>'EUR'];
$woocommerce_wpml->update_settings($settings);
$sitepress->set_setting('custom_posts_sync_option',array_merge((array)$sitepress->get_setting('custom_posts_sync_option'),['product'=>1]),true);
$products=[];
foreach(['en'=>'Fixture native product','es'=>'Producto de prueba'] as $lang=>$title){
 $sitepress->switch_lang($lang);
 $p=new WC_Product_Simple();
 $p->set_name($title);$p->set_slug('p1-commerce-'.$lang);$p->set_status('publish');$p->set_regular_price('100');$p->set_virtual(true);
 $id=$p->save();
 if(!$id)throw new RuntimeException('product creation failed');
 $sitepress->set_element_language_details($id,'post_product',$lang==='en'?null:$sitepress->get_element_trid($products['en'],'post_product'),$lang,$lang==='en'?null:'en');
 $products[$lang]=$id;
}
$sitepress->switch_lang('en');
$urls=[];
foreach($products as $lang=>$id){
 $sitepress->switch_lang($lang);$urls[$lang]=get_permalink($id);
}
$sitepress->switch_lang('en');
echo wp_json_encode(['products'=>$products,'urls'=>$urls,'prices'=>array_map(static fn($r)=>100*$r,$rates)]).PHP_EOL;
