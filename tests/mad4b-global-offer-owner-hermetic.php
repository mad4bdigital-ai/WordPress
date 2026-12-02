<?php
define('ABSPATH',__DIR__);
define('WP_PLUGIN_DIR',dirname(__DIR__).'/wp-content/plugins');
$mode=$argv[1]??'commerce-first';
define('MAD4B_COMMERCE_RUNTIME_ENABLED',$mode!=='presentation');
define('MAD4B_PRESENTATION_RUNTIME_ENABLED',$mode==='presentation');
$hooks=[];$shortcodes=[];$types=[];$meta=[];
function add_action($h,$cb,$p=10,$args=1){$GLOBALS['hooks'][$h][$p][]=$cb;}
function add_filter($h,$cb,$p=10,$args=1){add_action($h,$cb,$p,$args);}
function add_shortcode($h,$cb){$GLOBALS['shortcodes'][$h][]=$cb;}
function post_type_exists($t){return isset($GLOBALS['types'][$t]);}
function register_post_type($t,$args){$GLOBALS['types'][$t][]=$args;}
function register_post_meta($t,$k,$args){$GLOBALS['meta'][$t][$k][]=$args;}
function get_option($k,$d=false){return $d;}
function wp_next_scheduled($h){return true;}
function check($ok,$why){if(!$ok)throw new RuntimeException($why);}
$legacy=WP_PLUGIN_DIR.'/mad4b-platform/modules/diagnostics/100-global-offers-lab.php';
$owner=WP_PLUGIN_DIR.'/mad4b-commerce/modules/commerce/100-global-offers-lab.php';
require WP_PLUGIN_DIR.'/mad4b-commerce/legacy-mu-tree/shared-product-core/pricing/campaign-event-v1.php';
if($mode==='existing-cpt')register_post_type('offer-campaign',['public'=>false]);
foreach($mode==='legacy-first'?[$legacy,$owner]:[$owner,$legacy] as $file)require_once $file;
ksort($hooks['init']);
foreach($hooks['init'] as $callbacks)foreach($callbacks as $cb)$cb();
check(count($types['offer-campaign']??[])===1,'one campaign CPT registration');
check($types['offer-campaign'][0]['public']===false,'private editorial campaign');
if($mode==='presentation'){
 check(!function_exists('global_offer_resolved')&&!$shortcodes&&!$meta,'no commerce offer publication or admin handlers');
}else{
 check((new ReflectionFunction('global_offer_resolved'))->getFileName()===$owner,'canonical commerce owner');
 check(count($shortcodes['global_offer_top_bar']??[])===1,'one shortcode');
 check(count($meta['offer-campaign']['promotion_rule_id']??[])===1,'one metadata contract');
 check(global_offer_resolved()===null,'unconfigured offer invisible');
 check(!global_offer_certified_discount_valid(['verified'=>true,'message'=>'unproven'],[1]),'uncertified quote denied');
}
echo "PASS $mode\n";
