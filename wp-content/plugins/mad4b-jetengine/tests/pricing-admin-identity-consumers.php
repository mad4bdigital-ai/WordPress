<?php
define('ABSPATH','/fixture/');
function is_admin(){return true;}
function add_action($hook,$cb,$priority=10,$argc=1){$GLOBALS['hooks'][]=[$hook,$cb,$priority,$argc];}
function add_filter($hook,$cb,$priority=10,$argc=1){}
function get_option($key,$default=false){return $default;}
function current_user_can($cap){return false;}
function admin_url($s){return '/wp-admin/'.$s;}
function sanitize_key($s){return $s;}
class MAD4B_JetEngine_Pricing_Controls_Access_V1 {
 const SOURCE_SLUG='fixture-pricing',PUBLIC_ALIAS='dynamic-pricing-controls';
 static function authorized():bool{return false;}
}
$p=dirname(__DIR__).'/modules/functional-modes/';
foreach(['pricing-page-navigation','page-recipes','pricing-dimensions','provider-jetengine-bridge'] as $name)require $p.'class-'.$name.'.php';
function ck($ok,$name){if(!$ok){fwrite(STDERR,"FAIL $name\n");exit(1);}echo "PASS $name\n";}
ck(MAD4B_JetEngine_Page_Recipes_V1::CANARY==='fixture-pricing','recipe_owner_reference');
ck(MAD4B_JetEngine_Page_Recipes_V1::config('fixture-pricing')['enabled']===true,'recipe_applies_owner');
ck(MAD4B_JetEngine_Page_Recipes_V1::config('unrelated')['enabled']===false,'recipe_not_other_page');
ck(MAD4B_JetEngine_Page_Recipes_V1::config('fixture-pricing')['can_toggle']===false,'recipe_permission_unchanged');
MAD4B_JetEngine_Pricing_Dimensions_V1::boot();
MAD4B_Provider_JetEngine_Bridge_V1::boot();
$h='jet-engine/options-pages/after-save/fixture-pricing';
ck(in_array([$h,[MAD4B_JetEngine_Pricing_Dimensions_V1::class,'native_after_save'],10,1],$GLOBALS['hooks'],true),'dimension_native_hook_exact');
ck(in_array([$h,[MAD4B_Provider_JetEngine_Bridge_V1::class,'record_audit'],20,1],$GLOBALS['hooks'],true),'provider_native_hook_exact');
ck(MAD4B_Provider_JetEngine_Bridge_V1::SLUG===MAD4B_JetEngine_Pricing_Dimensions_V1::SLUG,'single_owner_identity');
ck(MAD4B_JetEngine_Pricing_Dimensions_V1::SAVE_ACTION==='mad4b_pricing_dimensions_native_save_v1','nonce_action_unchanged');
