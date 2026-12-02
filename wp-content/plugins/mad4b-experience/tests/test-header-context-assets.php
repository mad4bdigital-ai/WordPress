<?php
/** Hermetic test: tenant presentation assets do not require Site Identity/MU. */
define('ABSPATH', '/tmp/');
define('WPMU_PLUGIN_DIR', '/nonexistent-mu-headers');
class MAD4B_Presentation_Experience {
    const OPTION = 'mad4b-presentation-experience_features_v1';
    public static function asset_path(string $name): string { return dirname(__DIR__).'/src/presentation/assets/'.$name; }
    public static function asset_url(string $name): string { return 'https://tenant.example/plugin-assets/'.$name; }
}
class_alias('stdClass', 'Elementor\\Plugin');
$GLOBALS['hooks'] = [];
$GLOBALS['styles'] = [];
$GLOBALS['scripts'] = [];
$GLOBALS['flags'] = [];
function add_action($hook, $callback, $priority=10) { $GLOBALS['hooks'][$hook][] = [$callback,$priority]; }
function get_option($key,$fallback=[]) { return $GLOBALS['flags']; }
function wp_style_is($handle,$state='registered') { return false; }
function wp_script_is($handle,$state='registered') { return false; }
function wp_enqueue_style($handle,$url,$deps=[],$version='') { $GLOBALS['styles'][$handle] = $url; }
function wp_enqueue_script($handle,$url,$deps=[],$version='',$footer=false) { $GLOBALS['scripts'][$handle] = [$url,$deps]; }
function rest_url($path) { return 'https://tenant.example/subsite/index.php?rest_route=/'. $path; }
function wp_json_encode($value,$flags=0) { return json_encode($value,$flags); }
function wp_add_inline_script($handle,$script,$position='after') { $GLOBALS['inline_routes'][$handle]=[$script,$position]; }
function wp_deregister_style($handle) {}
function wp_deregister_script($handle) {}
require dirname(__DIR__).'/src/presentation/modules/376-mad4b-header-context-assets.php';
if (count($GLOBALS['hooks']['wp_enqueue_scripts']??[]) !== 1) throw new Exception('hook_missing');
$enqueue = $GLOBALS['hooks']['wp_enqueue_scripts'][0][0];
$enqueue();
if (count($GLOBALS['styles']) !== 2 || count($GLOBALS['scripts']) !== 2) throw new Exception('missing_assets');
if ($GLOBALS['scripts']['company-header-market-country-search'][1] !== ['company-header-context-controls']) throw new Exception('dependency_drift');
if (($GLOBALS['inline_routes']['company-header-context-controls'][1]??null)!=='before'
    || !str_contains($GLOBALS['inline_routes']['company-header-context-controls'][0], 'rest_route')
    || !str_contains($GLOBALS['inline_routes']['company-header-context-controls'][0], 'visitor-preferences')) throw new Exception('native_rest_route_missing');

$GLOBALS['flags'] = ['header-context-assets'=>false];
$GLOBALS['styles']=[];$GLOBALS['scripts']=[];$enqueue();
if ($GLOBALS['styles'] || $GLOBALS['scripts']) throw new Exception('explicit_disable_not_respected');
echo "HEADER_CONTEXT_ASSETS_TEST:PASS\n";
