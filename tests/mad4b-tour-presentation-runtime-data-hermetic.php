<?php
// Source-only fixture. No WordPress instance or site settings are changed.
define('ABSPATH', __DIR__ . '/');
$fixture = sys_get_temp_dir() . '/mad4b-tour-data-' . bin2hex(random_bytes(8));
mkdir($fixture, 0700);mkdir($fixture . '/assets', 0700);
define('WPMU_PLUGIN_DIR', $fixture);
$GLOBALS['options'] = [];$GLOBALS['hooks'] = [];$GLOBALS['tour'] = true;
function get_option($key, $default = false) {return $GLOBALS['options'][$key] ?? $default;}
function content_url($path) {return 'https://fixture.invalid/wp-content/' . $path;}
function plugins_url($path, $owner) {return 'https://fixture.invalid/wp-content/plugins/mad4b-platform/' . $path;}
function home_url($path = '') {return 'https://fixture.invalid' . $path;}
function wp_parse_url($url, $part = -1) {return parse_url($url, $part);}
function is_admin() {return false;}function is_singular($type) {return $GLOBALS['tour'];}
function wp_doing_ajax() {return false;}function is_preview() {return false;}function is_user_logged_in() {return false;}
function get_queried_object_id() {return 42;}function post_password_required($id) {return false;}function get_post_status($id) {return 'publish';}
function add_action($h, $cb, $p = 10, $a = 1) {$GLOBALS['hooks'][$h][$p][] = $cb;}
function add_filter(...$args) {add_action(...$args);}
function add_query_arg($k, $v, $url) {return $url . '?' . rawurlencode($k) . '=' . rawurlencode($v);}
function esc_url($s) {return $s;}
function check($v, $message) {if (!$v) throw new RuntimeException($message);echo 'PASS ' . $message . PHP_EOL;}
$root = dirname(__DIR__) . '/wp-content/plugins/mad4b-platform';
require $root . '/includes/class-mad4b-tour-presentation-runtime-data.php';
$c = MAD4B_Tour_Presentation_Runtime_Data::class;
$option = 'mad4b_tour_visibility_recovery_policy_v1';$legacy = 'mad4b-tour-visibility-recovery.policy.json';$asset = $fixture . '/assets/mad4b-tour-visibility-recovery.js';
try {
    check($c::policy($option, $legacy) === [], 'missing policy remains off');
    $active = ['site'=>'@current','mode'=>'active'];
    file_put_contents($fixture.'/'.$legacy, json_encode($active));
    check($c::policy($option,$legacy)===$active,'legacy policy fallback');
    $GLOBALS['options'][$option]=['site'=>'@current','mode'=>'off'];
    check($c::policy($option,$legacy)['mode']==='off','explicit native off wins');
    $GLOBALS['options'][$option]='invalid';
    check($c::policy($option,$legacy)===[],'invalid native policy does not reactivate legacy');
    $GLOBALS['options'][$option]=$active;
    $native=$c::visibility_asset();
    check(str_contains($native['url'],'/plugins/mad4b-platform/legacy-mu-tree/assets/'),'native asset without MU asset');
    check($native['version']===substr(hash_file('sha256',$root.'/legacy-mu-tree/assets/mad4b-tour-visibility-recovery.js'),0,16),'native content version');
    file_put_contents($asset,'local-asset');
    check($c::visibility_asset()===['url'=>content_url('mu-plugins/assets/mad4b-tour-visibility-recovery.js'),'version'=>(string)filemtime($asset)],'existing local asset URL and version retained');
    require $root.'/modules/presentation/mu-batch/409-mad4b-tour-visibility-recovery.php';
    $cb=$GLOBALS['hooks']['wp_head'][8][0];ob_start();$cb();$html=ob_get_clean();
    check(str_contains($html,'id="mad4b-tour-visibility-recovery-js"')&&str_contains($html,'/mu-plugins/assets/'),'native callback preserves existing URL');
    unlink($asset);ob_start();$cb();$html=ob_get_clean();
    check(str_contains($html,$native['url'].'?ver='.$native['version']),'native callback serves packaged asset');
    $GLOBALS['tour']=false;ob_start();$cb();$html=ob_get_clean();check($html==='','homepage excluded');$GLOBALS['tour']=true;
    $GLOBALS['options'][$option]=['site'=>'another.invalid','mode'=>'active'];ob_start();$cb();$html=ob_get_clean();check($html==='','foreign site policy excluded');
    $GLOBALS['options']['mad4b_tour_css_segments_policy_v2']=['contract'=>'mad4b.tour-css-segments.v2','site'=>'@current','mode'=>'active'];
    require $root.'/modules/presentation/mu-batch/402-wayfa-safe-elementor-css-segments.php';
    check(MAD4B_Tour_CSS_Segments_V2::eligible(),'CSS segments reads native policy');
    $GLOBALS['options']['mad4b_tour_css_delivery_policy_v1']=['contract'=>'mad4b.tour-css-delivery.v1','site'=>'@current','mode'=>'active'];
    require $root.'/modules/presentation/mu-batch/416-mad4b-tour-css-delivery.php';
    check(MAD4B_Tour_CSS_Delivery_V1::eligible(),'CSS delivery reads native policy');
    check(isset($GLOBALS['hooks']['style_loader_src'][9998]),'CSS delivery explicit earlier priority');
} finally {
    if(is_file($asset))unlink($asset);if(is_file($fixture.'/'.$legacy))unlink($fixture.'/'.$legacy);rmdir($fixture.'/assets');rmdir($fixture);
}
