<?php
// Standalone smoke test: php wp-content/plugins/mad4b-experience/tests/test-system-pages.php
define('ABSPATH', __DIR__);
$GLOBALS['hooks'] = [];
$GLOBALS['settings'] = [];
$GLOBALS['option'] = [];
function add_filter($name, $callback) { $GLOBALS['hooks'][$name] = $callback; }
function is_admin() { return true; }
function wp_doing_ajax() { return false; }
function current_user_can($cap) { return true; }
function sanitize_key($value) { return strtolower(preg_replace('/[^a-z0-9_-]/i', '', $value)); }
function wp_unslash($value) { return $value; }
function add_action($name, $callback) { $GLOBALS['hooks'][$name] = $callback; }
function get_option($name, $default = []) {
    if ($name === 'home') return $GLOBALS['home'] ?? 'https://example.test';
    return $GLOBALS['option'];
}
function wp_parse_url($url) { return parse_url($url); }
function get_theme_mod($name, $default) { return $default; }
function apply_filters($name, $value, ...$args) { return isset($GLOBALS['filter_overrides'][$name]) ? $GLOBALS['filter_overrides'][$name]($value, ...$args) : $value; }
function wp_register_style(...$args) { $GLOBALS['registered'][] = $args[0]; }
function plugin_dir_url($file) { return 'https://example.test/wp-content/plugins/mad4b-experience/'; }
function wp_enqueue_script($name, $url, $deps, $version, $footer) { $GLOBALS['scripts'][$name] = $url; }
function wp_enqueue_style($name, ...$args) { $GLOBALS['enqueued'][] = $name; }
function wp_add_inline_style($name, $css) { $GLOBALS['css'][] = $css; }
function wp_get_environment_type() { return 'production'; }
function wp_is_uuid($value) { return true; }
class MAD4B_Experience { const VERSION = '1.2.8'; }
require __DIR__ . '/../src/shared/class-mad4b-experience-site-scope.php';
require __DIR__ . '/../src/shared/class-mad4b-experience-system-pages.php';
foreach (['admin_body_class', 'admin_enqueue_scripts', 'login_enqueue_scripts', 'admin_init', 'admin_menu'] as $hook) {
    if (!isset($GLOBALS['hooks'][$hook])) throw new RuntimeException('Missing hook '.$hook);
}
MAD4B_Experience_System_Pages::admin_styles();
MAD4B_Experience_System_Pages::login_styles();
if (!empty($GLOBALS['enqueued'])) throw new RuntimeException('Disabled surfaces must not enqueue');
if (MAD4B_Experience_System_Pages::sanitize_settings('bad') !== ['admin'=>0,'login'=>0]) {
    throw new RuntimeException('Invalid settings not normalized');
}
$GLOBALS['option'] = ['admin'=>1, 'login'=>1];
MAD4B_Experience_System_Pages::admin_styles();
MAD4B_Experience_System_Pages::login_styles();
if (str_contains(MAD4B_Experience_System_Pages::admin_body_class('original'), 'mad4b-design-v2-page')) {
    throw new RuntimeException('Non-workspace pages must not receive design class');
}
if (MAD4B_Experience_System_Pages::owns_admin_design()) throw new RuntimeException('Unowned page must not trigger handoff');
class MAD4B_SCP_Admin_Workspace {
    public static function current_page() { return 'mad4b-workspace'; }
}
$_GET['page'] = 'mad4b-workspace';
if (!MAD4B_Experience_System_Pages::owns_admin_design()) throw new RuntimeException('Workspace must be owned when enabled');
if (!str_contains(MAD4B_Experience_System_Pages::admin_body_class('original'), 'mad4b-design-v2-page')) {
    throw new RuntimeException('Owned workspace must receive design class');
}
$beforeOwned = count($GLOBALS['enqueued']);
MAD4B_Experience_System_Pages::admin_styles();
if (count($GLOBALS['enqueued']) !== $beforeOwned + 2) {
    throw new RuntimeException('Owned workspace must load design CSS and accent CSS');
}
if (empty($GLOBALS['scripts']['mad4b-experience-admin-design-v2'])) {
    throw new RuntimeException('Owned workspace must load design JavaScript');
}
$_GET['page'] = 'company-custom-page';
$GLOBALS['filter_overrides']['mad4b_experience_admin_design_page_allowed'] = static function ($allowed, $page) {
    return $page === 'company-custom-page';
};
if (!MAD4B_Experience_System_Pages::owns_admin_design()) throw new RuntimeException('Site-approved page must be owned');
unset($GLOBALS['filter_overrides']['mad4b_experience_admin_design_page_allowed']);
$_GET['page'] = 'unrelated-plugin';
if (MAD4B_Experience_System_Pages::owns_admin_design()) throw new RuntimeException('Unrelated plugin page must remain legacy-owned');
unset($_GET['page']);
if (count($GLOBALS['enqueued']) !== 4) throw new RuntimeException('Unexpected style enqueue count');
foreach ($GLOBALS['css'] as $css) {
    if (!str_contains($css, '#2563eb')) throw new RuntimeException('Brand color missing');
}
$GLOBALS['home'] = 'http://example.test';
$before = count($GLOBALS['enqueued']);
MAD4B_Experience_System_Pages::admin_styles();
MAD4B_Experience_System_Pages::login_styles();
if (count($GLOBALS['enqueued']) !== $before) throw new RuntimeException('Insecure origin must not enqueue');
echo "System surfaces smoke PASS\n";
