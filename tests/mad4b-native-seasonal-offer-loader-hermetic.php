<?php
/** Actual native module loader, with no WordPress database or live offer activation. */
$mode=$argv[1]??'native';
define('ABSPATH',__DIR__.'/');
define('MAD4B_COMMERCE_RUNTIME_ENABLED',$mode!=='disabled');
$shortcodes=[];$hooks=[];$writes=0;$taxonomies=['season'=>['tours-and-activities','tour-rates']];
function add_action($h,$cb,$p=10,$args=1){$GLOBALS['hooks'][$h][$p][]=$cb;}
function add_filter($h,$cb,$p=10,$args=1){add_action($h,$cb,$p,$args);}
function add_shortcode($h,$cb){$GLOBALS['shortcodes'][$h][]=$cb;}
function post_type_exists($type){return $type==='offer-campaign';}
function taxonomy_exists($tax){return isset($GLOBALS['taxonomies'][$tax]);}
function register_taxonomy_for_object_type($tax,$type){
    $GLOBALS['taxonomies'][$tax]=array_values(array_unique(array_merge($GLOBALS['taxonomies'][$tax],[$type])));
    return true;
}
function register_taxonomy($tax,$types,$args){$GLOBALS['taxonomies'][$tax]=$types;}
function shortcode_exists($h){return !empty($GLOBALS['shortcodes'][$h]);}
function shortcode_atts($defaults,$attrs,$tag=''){return array_replace($defaults,$attrs);}
function get_option($k,$default=false){return $default;}
function do_shortcode($s){return $s==='[global_offer_top_bar]'?'original-fallback':'';}
function update_option(...$args){$GLOBALS['writes']++;throw new RuntimeException('UNEXPECTED_WRITE');}
function current_user_can($cap){return ($GLOBALS['term_editor_allowed']??false)&&$cap==='manage_categories';}
function wp_verify_nonce($nonce,$action){return false;}
function wp_unslash($v){return $v;}
function sanitize_text_field($v){return trim((string)$v);}
function update_term_meta(...$args){$GLOBALS['writes']++;throw new RuntimeException('UNEXPECTED_TERM_WRITE');}
function sanitize_key($v){return preg_replace('/[^a-z0-9_-]/','',strtolower((string)$v));}
function apply_filters($tag,$value,...$args){
    if($tag==='shared_offer/mad4b_site_profile')return ['site_uuid'=>'test-site'];
    if($tag==='shared_offer/mad4b_market_profile')return ['site_uuid'=>'test-site','profile_id'=>'test-market','language'=>'en','authority_status'=>'site_approved'];
    return $value;
}
function global_offer_resolved(){return null;}
function check($ok,$why){if(!$ok)throw new RuntimeException($why);}
$root=dirname(__DIR__).'/wp-content/plugins/mad4b-commerce/modules/commerce/';
if($mode!=='no-fallback')add_shortcode('global_offer_top_bar','original_callback');
if($mode==='existing-master')require_once $root.'105-global-offer-seasonal-master.php';
if($mode==='existing-all'){
    foreach(['102-global-offers-woocommerce-admin.php','105-global-offer-seasonal-master.php','106-seasonal-mad4b-context-bridge.php'] as $file)require_once $root.$file;
    require_once dirname(__DIR__).'/wp-content/plugins/mad4b-platform/modules/operations/107-mad4b-seasonal-market-registry.php';
    require_once $root.'109-seasonal-topbar-content.php';
    require_once $root.'111-woo-offer-shared-targeting.php';
}
require_once $root.'native-seasonal-offer-loader.php';
mad4b_commerce_load_native_seasonal_offer_group();
mad4b_commerce_load_native_seasonal_offer_group();
if(in_array($mode,['disabled','no-fallback'],true)){
    check(!shortcode_exists('global_offer_master_top_bar'),'inactive or incomplete owner must not register seasonal master');
    check(!shortcode_exists('shared_season_announcement'),'inactive or incomplete owner must not register announcement');
    check(!$hooks,'no hook changes');
}else{
    check(count($shortcodes['global_offer_master_top_bar']??[])===1,'single original seasonal master');
    check(count($shortcodes['shared_season_announcement']??[])===1,'single original announcement');
    check(count($shortcodes['global_offer_top_bar']??[])===1,'original fallback preserved');
    check(count($hooks['admin_post_shared_global_offers_save'][10]??[])===1,'single original offer admin handler');
    check(count($hooks['admin_post_shared_offer_seasons_save'][10]??[])===1,'single original seasons admin handler');
    check(count($hooks['shared_offer/seasonal_rule_eligible'][10]??[])===1,'single original context filter');
    check(function_exists('shared_offer_current_visible_language'),'native market consumer');
    check(shared_offer_current_visible_language()==='','missing authority cannot invent language');
    check(function_exists('shared_woo_approved_market_options'),'native targeting owner');
    check(count($hooks['shared_offer/woo_campaign_eligible'][10]??[])===1,'single campaign eligibility filter');
    check(count($hooks['shared_offer/seasonal_rule_eligible'][12]??[])===1,'single market targeting filter');
    check(count($hooks['init'][9999]??[])===1,'single late taxonomy registration');
    $hooks['init'][9999][0]();
    check(in_array('offer-campaign',$taxonomies['season'],true),'native campaign-season link');
    check($taxonomies['offer-category']===['offer-campaign'],'native offer category');
    check(!shared_woo_market_rule_match(['enabled'=>true,'scope'=>'global']),'missing market authority fails closed');
    check(shared_offer_seasonal_master_shortcode([])==='original-fallback','unconfigured seasonal offer retains native fallback');
    check(shared_offer_mad4b_context()['market']===[],'missing optional market provider must not confer authority or fatal');
    check(count($hooks['edited_season'][20]??[])===1,'single original term edit handler');
    $_POST=['shared_season_term_nonce'=>'invalid','shared_season_mode'=>'global','shared_season_date_windows'=>'2027-01-01 | 2027-01-31'];
    $GLOBALS['term_editor_allowed']=false;
    $hooks['edited_season'][20][0](42);
    $GLOBALS['term_editor_allowed']=true;
    $hooks['edited_season'][20][0](42);
    check($writes===0,'unauthorized actor or invalid nonce cannot edit season metadata');
    $_POST=[];

    check((new ReflectionFunction('shared_offer_seasonal_master_shortcode'))->getFileName()===$root.'105-global-offer-seasonal-master.php','original module owns shortcode');
}
check($writes===0,'no options or activation writes');
echo "PASS $mode\n";
