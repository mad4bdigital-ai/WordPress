<?php
declare(strict_types=1);

define('ABSPATH', __DIR__ . '/');

/**
 * Hermetic test for Destination Activation tour exclusion clauses and
 * standalone (no add_action) load compatibility.
 */

$mode = $argv[1] ?? 'single';

$GLOBALS['__mad4b_test_filters'] = [];
$GLOBALS['__mad4b_test_options'] = [
    'destination-activation' => [
        'active_countries' => $mode === 'multi' ? [10, 20] : [10],
    ],
];

if (!function_exists('add_filter')) {
    function add_filter(string $hook, $callback, int $priority = 10, int $accepted_args = 1): bool {
        $GLOBALS['__mad4b_test_filters'][$hook][] = $callback;
        return true;
    }
}
if (!function_exists('apply_filters')) {
    function apply_filters(string $hook, $value, ...$args) {
        if ($hook === 'wpml_default_language') {
            return 'en';
        }
        return $value;
    }
}
if (!function_exists('get_option')) {
    function get_option(string $name, $default = false) {
        return $GLOBALS['__mad4b_test_options'][$name] ?? $default;
    }
}
if (!function_exists('taxonomy_exists')) {
    function taxonomy_exists(string $taxonomy): bool {
        return in_array($taxonomy, ['destinations', 'tour-types'], true);
    }
}
if (!function_exists('is_admin')) {
    function is_admin(): bool {
        return false;
    }
}
if (!function_exists('wp_doing_ajax')) {
    function wp_doing_ajax(): bool {
        return false;
    }
}

if (!function_exists('get_post_meta')) {
    function get_post_meta($post_id, $key, $single) {
        return json_encode($GLOBALS['__mad4b_test_templates'][$post_id] ?? []);
    }
}
class Mad4bTestDestinationQueryManager {
    public static function instance() { return new self(); }
    public function get_queries(): array {
        return [(object) ['query_type' => 'terms', 'query_id' => 'mad4b_home_active_countries', 'id' => 123]];
    }
}
class_alias(Mad4bTestDestinationQueryManager::class, 'Jet_Engine\\Query_Builder\\Manager');

class Mad4bTestWpdb {
    public string $prefix = 'wp_';
    public string $terms = 'wp_terms';
    public string $term_taxonomy = 'wp_term_taxonomy';
    public string $termmeta = 'wp_termmeta';

    public function prepare(string $query, ...$args): string {
        foreach ($args as $arg) {
            $pos = strpos($query, '%');
            if ($pos === false) {
                break;
            }
            $spec = substr($query, $pos, 2);
            $rep = $spec === '%d' ? (string) (int) $arg : "'" . addslashes((string) $arg) . "'";
            $query = substr_replace($query, $rep, $pos, 2);
        }
        return $query;
    }

    public function get_results(string $query): array {
        if (strpos($query, "tm.meta_value = 'country'") !== false) {
            return [
                (object) ['term_id' => 10, 'term_taxonomy_id' => 110], // Egypt (EN)
                (object) ['term_id' => 11, 'term_taxonomy_id' => 111], // Egypt (FR)
                (object) ['term_id' => 20, 'term_taxonomy_id' => 120], // UAE (EN)
                (object) ['term_id' => 30, 'term_taxonomy_id' => 130], // Jordan (EN)
            ];
        }
        if (strpos($query, "t_any.element_type = 'tax_destinations'") !== false) {
            return [
                (object) ['ttid' => 110, 'canon_term_id' => 10],
                (object) ['ttid' => 111, 'canon_term_id' => 10],
                (object) ['ttid' => 120, 'canon_term_id' => 20],
                (object) ['ttid' => 130, 'canon_term_id' => 30],
            ];
        }
        return [];
    }

    public function get_var(string $query) {
        if (strpos($query, 'SHOW TABLES LIKE') !== false) {
            return 'wp_icl_translations';
        }
        if (strpos($query, "t.slug = 'combined-tours'") !== false) {
            return 500;
        }
        if (strpos($query, "element_type = 'tax_tour-types'") !== false && strpos($query, 'SELECT trid') !== false) {
            return 77;
        }
        return null;
    }

    public function get_col(string $query): array {
        if (strpos($query, 'tr.trid = 77') !== false) {
            return [50, 51];
        }
        return [];
    }
}

$GLOBALS['wpdb'] = new Mad4bTestWpdb();

// Intentionally load WITHOUT add_action defined to verify standalone/capability-parity safety.
require_once __DIR__ . '/../includes/mu-compat/mad4b-jsf-destination-activation-v1.php';

function mad4b_assert_same($expected, $actual, string $label): void {
    if ($expected !== $actual) {
        fwrite(STDERR, "FAIL: {$label}\nExpected: " . var_export($expected, true) . "\nActual:   " . var_export($actual, true) . "\n");
        exit(1);
    }
}

function mad4b_test_destination_widget(string $id, string $type, array $settings = []): array {
    return ['id' => $id, 'elType' => 'widget', 'widgetType' => $type, 'settings' => $settings, 'elements' => []];
}
function mad4b_test_destination_container(string $id, array $children): array {
    return ['id' => $id, 'elType' => 'container', 'elements' => $children];
}
function mad4b_test_destination_ids(array $nodes): array {
    $ids = [];
    foreach ($nodes as $node) {
        $ids[] = $node['id'];
        $ids = array_merge($ids, mad4b_test_destination_ids($node['elements'] ?? []));
    }
    return $ids;
}
function mad4b_test_destination_home_ownership(string $mode): void {
    $grid = mad4b_test_destination_widget('countries', 'jet-listing-grid', ['custom_query_id' => 123]);
    $hero = mad4b_test_destination_widget('hero', 'image');
    $section = mad4b_test_destination_container('country-section', [mad4b_test_destination_widget('heading', 'heading'), $grid]);
    $mixed = mad4b_test_destination_container('mixed', [$hero, $grid]);
    $hero_section = mad4b_test_destination_container('hero-section', [$hero]);
    $GLOBALS['__mad4b_test_templates'] = [1 => [$section], 2 => [$section, $hero_section]];
    $callbacks = $GLOBALS['__mad4b_test_filters']['elementor/frontend/builder_content_data'] ?? [];
    mad4b_assert_same(1, count($callbacks), 'native Elementor filter registered exactly once');
    $callback = $callbacks[0];
    $cases = [
        'nested parent keeps sibling' => [[mad4b_test_destination_container('outer', [$section, $hero_section])], ['outer', 'hero-section', 'hero']],
        'isolated section removed' => [[$section], []],
        'mixed container keeps unrelated widget' => [[$mixed], ['mixed', 'hero']],
        'mixed template preserved' => [[mad4b_test_destination_widget('embedded', 'template', ['template_id' => 2])], ['embedded']],
        'isolated template removed' => [[mad4b_test_destination_widget('embedded', 'template', ['template_id' => 1])], []],
        'different grid untouched' => [[mad4b_test_destination_widget('other', 'jet-listing-grid', ['custom_query_id' => 999])], ['other']],
    ];
    foreach ($cases as $label => [$nodes, $expected]) {
        $actual = $callback($nodes, 456);
        if ($mode === 'multi') {
            mad4b_assert_same($nodes, $actual, 'multi-country unchanged: ' . $label);
        } else {
            mad4b_assert_same($expected, mad4b_test_destination_ids($actual), 'single-country: ' . $label);
        }
    }
}

mad4b_test_destination_home_ownership($mode);

$clauses = mad4b_dest_activation_tour_exclusion_clauses_v1();

if ($mode === 'single') {
    mad4b_assert_same(2, count($clauses), 'single-country produces 2 exclusion clauses');
    mad4b_assert_same('destinations', $clauses[0]['taxonomy'], 'clause 0 targets destinations');
    mad4b_assert_same([20, 30], $clauses[0]['terms'], 'inactive countries exclude UAE and Jordan while keeping translated Egypt');
    mad4b_assert_same('tour-types', $clauses[1]['taxonomy'], 'clause 1 targets tour-types');
    mad4b_assert_same([50, 51], $clauses[1]['terms'], 'single-country excludes translated combined-tours terms');

    $merged = mad4b_dest_activation_merge_tax_query_v1(
        ['relation' => 'OR', ['taxonomy' => 'destinations', 'field' => 'term_id', 'terms' => [10]]],
        $clauses
    );
    mad4b_assert_same('AND', $merged['relation'], 'merge wraps existing OR tax_query in AND');
    mad4b_assert_same('OR', $merged[0]['relation'], 'merge preserves inner OR relation');

    // Also verify multi-country mode in a fresh process (clean static memo).
    $cmd = escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__FILE__) . ' multi';
    exec($cmd, $out, $rc);
    if ($rc !== 0) {
        fwrite(STDERR, "FAIL: multi-country sub-check exited {$rc}: " . implode("\n", $out) . "\n");
        exit(1);
    }
    echo "PASS destination-activation-tour-exclusion-hermetic (single + multi + no-add_action + Elementor ownership)\n";
    exit(0);
}

if ($mode === 'multi') {
    mad4b_assert_same(1, count($clauses), 'multi-country produces only inactive-country clause');
    mad4b_assert_same('destinations', $clauses[0]['taxonomy'], 'multi-country clause targets destinations');
    mad4b_assert_same([30], $clauses[0]['terms'], 'multi-country excludes only Jordan and allows combined-tours');
    exit(0);
}

fwrite(STDERR, "Unknown mode: {$mode}\n");
exit(2);
