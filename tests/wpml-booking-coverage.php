<?php
// Run from the repository root with php tests/wpml-booking-coverage.php.
if (PHP_SAPI !== 'cli') exit;
define('ABSPATH', getcwd().'/');
define('MAD4B_SCHEDULING_RUNTIME_ENABLED', true);
function add_action(...$args) {}
function add_filter(...$args) {}
function is_admin() { return $GLOBALS['admin']; }
function wp_doing_ajax() { return $GLOBALS['ajax']; }
function wp_doing_cron() { return false; }
function current_user_can($cap) { return true; }
function wp_cache_get($key, $group) { return 'coverage'; }
function get_option($key, $default = null) { return $default; }
function taxonomy_exists($tax) { return true; }
function is_object_in_taxonomy($post, $tax) { return true; }
function has_filter($hook) { return true; }
function apply_filters($hook, $value, ...$args) {
    return $hook === 'wpml_current_language' ? $GLOBALS['sitepress']->lang : $value;
}
function do_action($hook, ...$args) { throw new Exception("Unexpected action $hook"); }
class WP_Term {
    public $slug = 'lundi';
    public $term_id = 1;
}
function get_the_terms($id, $tax) { return [new WP_Term()]; }
function get_term($id, $tax) {
    if ($GLOBALS['fail']) throw new RuntimeException('lookup');
    $term = new WP_Term();
    if ($GLOBALS['sitepress']->lang === 'en') $term->slug = 'monday';
    return $term;
}
$sitepress = new class {
    public $lang = 'fr';
    public function switch_lang($lang, $cookie = true) {
        if ($cookie) throw new Exception('Cookie mutation');
        $this->lang = $lang;
    }
};
require ABSPATH.'wp-content/plugins/mad4b-commerce/modules/commerce/native-pricing-admin/277-mad4b-pricing-booking-date-policy.php';
require ABSPATH.'wp-content/plugins/mad4b-commerce/legacy-mu-tree/shared-product-core/scheduling/policy-settings.php';
$page = MAD4B_Pricing_Booking_Date_Policy_V1::PAGE;
foreach ([[false,false,$page,''],[true,true,$page,''],[true,false,'other',''],[true,false,$page,'coverage']] as [$admin,$ajax,$slug,$expected]) {
    $_GET['page'] = $slug;
    if (MAD4B_Pricing_Booking_Date_Policy_V1::coverage_html() !== $expected) throw new Exception('Coverage scope');
}
$fail = false;
for ($i=0; $i<300; ++$i) {
    if (Shared_Product_Schedule_Policy::weekdays(1) !== [1] || $sitepress->lang !== 'fr') throw new Exception('Weekday or language drift');
}
$fail = true;
try {
    Shared_Product_Schedule_Policy::weekdays(1);
    throw new Exception('Missing exception');
} catch (RuntimeException $e) {
    if ($e->getMessage() !== 'lookup' || $sitepress->lang !== 'fr') throw $e;
}
echo "PASS coverage scope, 300 localized lookups, exception recovery\n";
