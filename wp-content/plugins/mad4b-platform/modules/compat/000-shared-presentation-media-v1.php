<?php
/** Generic read-only media-visibility compatibility for JetEngine galleries. */
defined('ABSPATH')||exit;
add_action('wp_enqueue_scripts',static function():void {
 if((!defined('MAD4B_COMMERCE_RUNTIME_ENABLED') || !MAD4B_COMMERCE_RUNTIME_ENABLED)||is_admin()||is_feed())return;
 $contract=WP_PLUGIN_DIR.'/mad4b-commerce/modules/presentation/company-runtime-capability-contract-v1.php';
 if(!class_exists('MAD4B_Company_Runtime_Capability_Contract_V1',false)&&is_readable($contract))require_once $contract;
 if(is_callable(['MAD4B_Company_Runtime_Capability_Contract_V1','shared_asset'])){
  $asset=MAD4B_Company_Runtime_Capability_Contract_V1::shared_asset('presentation-media-visibility-v1.js');
 }else{
  $l=__DIR__.'/assets/presentation-media-visibility-v1.js';$path=is_file($l)&&is_readable($l)?$l:(WPMU_PLUGIN_DIR.'/shared-product-core/assets/presentation-media-visibility-v1.js');$u=is_file($l)&&is_readable($l)?plugins_url('assets/presentation-media-visibility-v1.js',__FILE__):content_url('mu-plugins/shared-product-core/assets/presentation-media-visibility-v1.js');$asset=is_file($path)&&is_readable($path)?['url'=>$u,'version'=>(string)filemtime($path)]:null;
 }
 if($asset===null)return;
 wp_enqueue_script('shared-presentation-media-visibility-v1',
  $asset['url'],
  [],$asset['version'],true);
},85);
