<?php
declare(strict_types=1);
$mode=$argv[1]??'commerce';
define('ABSPATH',__DIR__);
define('WP_CONTENT_DIR',dirname(__DIR__).'/wp-content');
define('WPMU_PLUGIN_DIR',WP_CONTENT_DIR.'/mu-plugins');
if($mode!=='undefined')define('MAD4B_COMMERCE_RUNTIME_ENABLED',$mode==='truthy'?1:in_array($mode,['commerce','conflict'],true));
define('MAD4B_PRESENTATION_RUNTIME_ENABLED',in_array($mode,['presentation','conflict'],true));
function ck($ok,$label){if(!$ok)throw new RuntimeException($label);echo "PASS $label\n";}
function is_admin(){return true;}
function current_user_can($cap){return in_array($cap,$GLOBALS['caps'],true);}
function add_action(...$args){}
function get_posts($args){return [];}
function wp_enqueue_style(...$args){$GLOBALS['css']=$args;}
function wp_enqueue_script(...$args){$GLOBALS['js']=$args;}
function wp_script_is($h,$s){return true;}
function wp_add_inline_script(...$args){}
function content_url($p){return 'https://fixture.invalid/wp-content/'.$p;}
function admin_url($p){return $p;}
function wp_create_nonce($x){return 'fixture';}
function wp_json_encode($x,$flags=0){return json_encode($x,$flags);}
require WP_CONTENT_DIR.'/plugins/mad4b-commerce/modules/presentation/company-runtime-capability-contract-v1.php';
$c='MAD4B_Company_Runtime_Capability_Contract_V1';
$active=in_array($mode,['commerce','presentation'],true);
ck($c::operational_provider_fallback_enabled()===$active,'fallback follows runtime '.$mode);
if($mode!=='commerce'){
 require WP_CONTENT_DIR.'/plugins/mad4b-commerce/modules/compat/shared-product-core-loader.php';
 ck(!isset($root)&&!isset($mad4b_shared_core_admin_registrars),'commerce phases not entered for '.$mode);
}
if($mode==='commerce'){
 $GLOBALS['caps']=['commerce_manage_pricing','manage_woocommerce'];
 $_GET=['page'=>'dynamic-pricing-controls'];
 require WP_CONTENT_DIR.'/mu-plugins/mad4b-package-supplier-admission-v1.php';
 $s='MAD4B_Package_Supplier_Admission_V1';
 $s::enqueue();
 ck(str_contains($GLOBALS['js'][1]??'','plugins/mad4b-platform/legacy-mu-tree/assets/'),'native supplier script restored');
 ck(str_contains($GLOBALS['css'][1]??'','plugins/mad4b-platform/legacy-mu-tree/assets/'),'native supplier style restored');
 ck($GLOBALS['js'][2]===['mad4b-jetengine-functional-modes','mad4b-jetengine-published-tours'],'original tour context dependencies maintained');
 unset($GLOBALS['js'],$GLOBALS['css']);$GLOBALS['caps']=['commerce_manage_pricing'];
 $s::enqueue();ck(!isset($GLOBALS['js']),'supplier permission unchanged');
 $GLOBALS['caps'][]='manage_woocommerce';$_GET=['page'=>'other'];
 $s::enqueue();ck(!isset($GLOBALS['js']),'unrelated admin page unchanged');
}
