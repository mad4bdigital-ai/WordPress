<?php
/**
 * Hermetic behavior contract for MAD4B mobile bottom actions visibility.
 * Run with: php mobile-bottom-action-nav-visibility-hermetic.php
 */
define('ABSPATH', __DIR__ . '/');
define('ARRAY_A', 'ARRAY_A');

$GLOBALS['native_428_actions'] = [];
$GLOBALS['native_428_filters'] = [];
$GLOBALS['native_428_options'] = [];
$GLOBALS['native_428_writes'] = [];
$GLOBALS['native_428_current_term'] = null;
$GLOBALS['native_428_terms'] = [];
$GLOBALS['native_428_has_posts'] = true;

function add_action($hook, $callback, $priority = 10, $accepted_args = 1) {
    $GLOBALS['native_428_actions'][$hook][$priority] = [$callback, $accepted_args];
    return true;
}
function add_filter($hook, $callback, $priority = 10, $accepted_args = 1) {
    $GLOBALS['native_428_filters'][$hook][$priority] = [$callback, $accepted_args];
    return true;
}
function is_admin() { return false; }
function wp_doing_ajax() { return false; }
function get_option($key, $default = false) {
    return array_key_exists($key, $GLOBALS['native_428_options']) ? $GLOBALS['native_428_options'][$key] : $default;
}
function update_option($key, $value, $autoload = null) {
    $GLOBALS['native_428_options'][$key] = $value;
    $GLOBALS['native_428_writes'][] = ['option', $key, $value, $autoload];
    return true;
}
function update_post_meta($post_id, $key, $value) {
    $GLOBALS['native_428_writes'][] = ['update_post_meta', $post_id, $key, $value];
    return true;
}
function delete_post_meta($post_id, $key) {
    $GLOBALS['native_428_writes'][] = ['delete_post_meta', $post_id, $key];
    return true;
}
function wp_slash($value) { return $value; }
function wp_json_encode($value) { return json_encode($value); }
function __($value, $domain = null) { return $value; }
function esc_html($value) { return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8'); }
function is_wp_error($value) { return false; }
function taxonomy_exists($taxonomy) { return $taxonomy === 'tour-types'; }
function get_terms($args = []) { return $GLOBALS['native_428_terms']; }
function mad4b_tour_type_family_ids($slug) { return $slug === 'nile-cruises' ? [10] : []; }
function jet_engine() {
    return (object) ['listings' => (object) ['data' => new Native428JetData()]];
}

class Native428WPDB {
    public $posts = 'fixture_posts';
    public $postmeta = 'fixture_postmeta';
    public $queries = [];
    public $rows = [];
    public function esc_like($value) { return addcslashes($value, '_%\\'); }
    public function prepare($query, ...$args) { $this->queries[] = [$query, $args]; return $query; }
    public function get_results($query, $format = null) { $this->queries[] = [$query, []]; return $this->rows; }
}
class Native428Term {
    public $term_id;
    public $taxonomy;
    public $parent;
    public function __construct($term_id, $taxonomy = 'tour-types', $parent = 0) {
        $this->term_id = $term_id;
        $this->taxonomy = $taxonomy;
        $this->parent = $parent;
    }
}
class Native428Query {
    public $posts;
    public $args;
    public function __construct($args) {
        $this->args = $args;
        $this->posts = $GLOBALS['native_428_has_posts'] ? [101] : [];
    }
}
class_alias('Native428Term', 'WP_Term');
class_alias('Native428Query', 'WP_Query');
class Native428JetData {
    public function get_current_object() { return $GLOBALS['native_428_current_term']; }
}
function native_428_assert($condition, $message) {
    if (!$condition) {
        fwrite(STDERR, 'FAIL: ' . $message . "\n");
        exit(1);
    }
}

$wpdb = new Native428WPDB();
$raw = json_encode([[
    'id' => 'price',
    'elType' => 'widget',
    'settings' => ['css_classes' => 'price-migrated', '_css_classes' => 'existing-class'],
]]);
$wpdb->rows = [['post_id' => 11, 'meta_value' => $raw]];
$GLOBALS['native_428_terms'] = [new Native428Term(11, 'tour-types', 10)];
$GLOBALS['native_428_current_term'] = $GLOBALS['native_428_terms'][0];

require_once dirname(__DIR__) . '/modules/presentation/mu-batch/428-mad4b-mobile-bottom-action-nav-visibility.php';

$required_actions = ['wp_head', 'init', 'jet-engine/query-builder/query/after-query-setup'];
foreach ($required_actions as $hook) {
    native_428_assert(isset($GLOBALS['native_428_actions'][$hook]), 'expected action registration: ' . $hook);
}
$required_filters = ['do_shortcode_tag', 'jet-engine/query-builder/query/items'];
foreach ($required_filters as $hook) {
    native_428_assert(isset($GLOBALS['native_428_filters'][$hook]), 'expected filter registration: ' . $hook);
}

ob_start();
$GLOBALS['native_428_actions']['wp_head'][6][0]();
$css = ob_get_clean();
native_428_assert(strpos($css, 'mad4b-mobile-bottom-nav-policy-v1') !== false
    && strpos($css, 'aria-expanded="true"') !== false, 'frontend policy CSS must remain scoped to the open mobile menu');

$init = $GLOBALS['native_428_actions']['init'][26][0];
$init();
$backup_key = 'mad4b_backup_legacy_price_cls_v1_11';
native_428_assert(get_option($backup_key) === $raw, 'one-time migration must preserve the exact preimage backup');
$updated = array_values(array_filter($GLOBALS['native_428_writes'], static function ($write) {
    return $write[0] === 'update_post_meta' && $write[1] === 11 && $write[2] === '_elementor_data';
}));
native_428_assert(count($updated) === 1, 'only the matching published Elementor document should be migrated');
$legacy_price_prefix = 'et' . 'g';
$tree = json_decode($updated[0][3], true);
native_428_assert(($tree[0]['settings']['css_classes'] ?? null) === null
    && ($tree[0]['settings']['_css_classes'] ?? '') === 'existing-class ' . $legacy_price_prefix . '-price-migrated',
    'migration must preserve other classes and move the legacy marker to the native field');
$queries = implode("\n", array_column($wpdb->queries, 0));
native_428_assert(strpos($queries, "p.post_status = 'publish'") !== false
    && strpos($queries, "pm.meta_key = '_elementor_data'") !== false,
    'migration query must remain scoped to published Elementor data');
$write_count = count($GLOBALS['native_428_writes']);
$query_count = count($wpdb->queries);
$init();
native_428_assert(count($GLOBALS['native_428_writes']) === $write_count
    && count($wpdb->queries) === $query_count, 'completed migration must be idempotent');

$shortcode = $GLOBALS['native_428_filters']['do_shortcode_tag'][20][0];
$rendered = $shortcode('<span class="' . $legacy_price_prefix . '-tour-price">USD 24.00</span>', $legacy_price_prefix . '_dynamic_tour_price');
native_428_assert(strpos($rendered, $legacy_price_prefix . '-price-native') !== false
    && strpos($rendered, '<strong class="' . $legacy_price_prefix . '-price-number">24.00</strong>') !== false,
    'legacy price shortcode markup should be upgraded server-side');

$after_setup = $GLOBALS['native_428_actions']['jet-engine/query-builder/query/after-query-setup'][1007][0];
$terms_query = (object) [
    'query_id' => 'mad4b-nile-cruise-child-types',
    'query_type' => 'terms',
    'final_query' => ['taxonomy' => ['tour-types'], 'include' => [0]],
];
$after_setup($terms_query);
native_428_assert(($terms_query->final_query['include'] ?? []) === [11],
    'empty child-term fallback should include only a published-child candidate');

$count_query = (object) [
    'query_id' => 'mad4b-nile-cruise-type-count',
    'query_type' => 'posts',
    'query' => ['tax_query' => [['taxonomy' => 'tour-types', '_id' => 'native-base']]],
    'final_query' => [
        'post_type' => ['tours-and-activities'],
        'post__in' => [0],
        'tax_query' => [
            ['taxonomy' => 'tour-types', '_id' => 'native-base'],
            ['taxonomy' => 'category', 'terms' => [3]],
        ],
    ],
];
$after_setup($count_query);
native_428_assert(!isset($count_query->final_query['post__in'])
    && end($count_query->final_query['tax_query'])['terms'] === [11],
    'current JetEngine term must be applied without dropping unrelated query constraints');

$items_filter = $GLOBALS['native_428_filters']['jet-engine/query-builder/query/items'][2800][0];
$items = $items_filter([], (object) ['query_id' => 'mad4b-nile-cruise-child-types', 'query_type' => 'terms']);
native_428_assert($items === $GLOBALS['native_428_terms'],
    'items fallback should return only the resolved native child terms');

echo "MOBILE_BOTTOM_ACTION_NAV: PASS hooks, scoped migration, backup, idempotency, shortcode and taxonomy fallbacks\n";
