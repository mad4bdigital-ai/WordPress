<?php
// Standalone contract test: php tests/test-system-pages.php
define('ABSPATH', __DIR__);
$GLOBALS['hooks'] = [];
$GLOBALS['option'] = [];
function add_action($name, $callback) { $GLOBALS['hooks'][$name] = $callback; }
function get_option($name, $default = []) { return $GLOBALS['option']; }
function get_theme_mod($name, $default) { return $default; }
function wp_register_style(...$args) { $GLOBALS['registered'][] = $args[0]; }
function wp_enqueue_style($name) { $GLOBALS['enqueued'][] = $name; }
function wp_add_inline_style($name, $css) { $GLOBALS['css'][] = $css; }
class MAD4B_Experience { const VERSION = '1.2.7'; }
require __DIR__ . '/../source/src/shared/class-mad4b-experience-system-pages.php';
assert(isset($GLOBALS['hooks']['admin_enqueue_scripts']));
assert(isset($GLOBALS['hooks']['login_enqueue_scripts']));
assert(isset($GLOBALS['hooks']['admin_init']));
assert(isset($GLOBALS['hooks']['admin_menu']));
MAD4B_Experience_System_Pages::admin_styles();
MAD4B_Experience_System_Pages::login_styles();
if (!empty($GLOBALS['enqueued'])) throw new RuntimeException('Disabled surfaces must not enqueue');
$clean = MAD4B_Experience_System_Pages::sanitize_settings(['admin' => '1', 'login' => '']);
if ($clean !== ['admin' => 1, 'login' => 0]) throw new RuntimeException('Sanitization failed');
$GLOBALS['option'] = ['admin' => 1, 'login' => 1];
MAD4B_Experience_System_Pages::admin_styles();
MAD4B_Experience_System_Pages::login_styles();
if (count($GLOBALS['enqueued']) !== 2) throw new RuntimeException('Enabled surfaces must enqueue');
foreach ($GLOBALS['css'] as $css) {
    if (!str_contains($css, '#2563eb')) throw new RuntimeException('Theme color fallback missing');
}
echo "System pages opt-in contract PASS\n";
