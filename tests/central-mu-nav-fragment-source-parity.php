<?php
/** Hermetic checks for the preserved live navigation memo and its canary boundary. */
define('ABSPATH', '/tmp/');
$GLOBALS['filters'] = [];
function add_filter($hook,$callback,$priority=10,$argc=1){$GLOBALS['filters'][]=[$hook,$callback,$priority,$argc];}
function wp_get_environment_type(){return 'production';}
function get_option($key,$default=null){return $default;}
function wp_cache_get_last_changed($group){return 'epoch-'.$group;}
require dirname(__DIR__).'/wp-content/plugins/mad4b-platform/modules/presentation/449-mad4b-native-nav-fragment-cache.php';
if (count($GLOBALS['filters'])!==1 || $GLOBALS['filters'][0][0]!=='pre_do_shortcode_tag'
    || $GLOBALS['filters'][0][2]!==50 || $GLOBALS['filters'][0][3]!==4) throw new RuntimeException('filter_contract_drift');
if (MAD4B_Navigation_Shell_Continuity_V2::canary())throw new RuntimeException('canary_enabled_outside_staging');
if (MAD4B_Navigation_Shell_Continuity_V2::eligible())throw new RuntimeException('non_canary_eligible');
$revision=MAD4B_Navigation_Shell_Continuity_V2::revision();
if (!preg_match('/^[a-f0-9]{64}$/D',$revision))throw new RuntimeException('invalid_revision');
if (MAD4B_Navigation_Shell_Continuity_V2::listing_ids([])!==null)throw new RuntimeException('empty_listing_admitted');
$filter=$GLOBALS['filters'][0][1];
if ($filter(false,'other',[],[])!==false)throw new RuntimeException('unrelated_shortcode_intercepted');
echo "NAV_FRAGMENT_SOURCE_PARITY:PASS\n";
