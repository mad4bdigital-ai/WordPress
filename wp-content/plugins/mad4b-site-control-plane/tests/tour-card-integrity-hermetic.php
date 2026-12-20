<?php
define('ABSPATH', __DIR__ . '/');

$_posts = array(
    101 => (object) array('ID' => 101, 'post_type' => 'catalog_item', 'post_status' => 'publish'),
    102 => (object) array('ID' => 102, 'post_type' => 'catalog_item', 'post_status' => 'publish'),
    103 => (object) array('ID' => 103, 'post_type' => 'catalog_item', 'post_status' => 'publish'),
);
$_post_meta = array(
    101 => array('start_price' => '120'),
    102 => array('start_price' => ''),
    103 => array('start_price' => '85'),
);
$_obj_terms = array(
    'destinations' => array(
        101 => array(10),
        102 => array(),
        103 => array(11),
    ),
    'duration-options' => array(
        101 => array(20),
        102 => array(),
        103 => array(20),
    ),
);
$_term_meta = array(
    10 => array('destination_public_status' => '1'),
    11 => array('destination_public_status' => '0'),
);

class FakeWpdb {
    public $prefix = 'wp_';
    public $rows = array();
    public function get_var($sql) { return 'wp_jet_post_types'; }
    public function get_results($sql) { return $this->rows; }
}
$wpdb = new FakeWpdb();
$wpdb->rows = array(
    (object) array(
        'id'   => 8,
        'slug' => 'tour_related_gov',
        'args' => json_encode(array('query_type' => 'terms', 'terms' => array('taxonomy' => array('destinations', 'durations')))),
    ),
);

function get_current_blog_id() { return 1; }
function is_wp_error($x) { return false; }
function post_type_exists($pt) { return $pt === 'catalog_item'; }
function get_taxonomy($tx) { return (object) array('object_type' => array('catalog_item')); }
function taxonomy_exists($tx) { return in_array($tx, array('destinations', 'duration-options'), true); }
function get_posts($args) { global $_posts; return array_keys($_posts); }
function get_post_meta($id, $k, $s = false) { global $_post_meta; return isset($_post_meta[$id][$k]) ? $_post_meta[$id][$k] : ''; }
function get_term_meta($id, $k, $s = false) { global $_term_meta; return isset($_term_meta[$id][$k]) ? $_term_meta[$id][$k] : ''; }
function wp_get_object_terms($id, $tx, $a = array()) { global $_obj_terms; return isset($_obj_terms[$tx][$id]) ? $_obj_terms[$tx][$id] : array(); }
function esc_sql($s) { return addslashes((string) $s); }

require_once __DIR__ . '/../includes/class-mad4b-scp-tour-card-integrity.php';

$res = MAD4B_SCP_Tour_Card_Integrity::discover();
assert($res['complete'] === true);
assert($res['counts']['scanned_tours'] === 3);
assert($res['counts']['destinations_missing'] === 1);
assert($res['counts']['destination_unpublished'] === 1);
assert($res['counts']['duration_missing'] === 1);
assert($res['counts']['price_missing'] === 1);
assert($res['counts']['query_taxonomy_drift'] === 1);
assert(count($res['issues']) === 5);

$seen_ids = array();
$codes = array();
foreach ($res['issues'] as $row) {
    assert(preg_match('/^[a-f0-9]{64}$/D', $row['id']) === 1);
    assert(!isset($seen_ids[$row['id']]));
    $seen_ids[$row['id']] = true;
    $codes[] = $row['code'];
}
sort($codes);
$expected = MAD4B_SCP_Tour_Card_Integrity::CODES;
sort($expected);
assert($codes === $expected);

// Clean state yields zero issues
$_obj_terms['destinations'][102] = array(10);
$_obj_terms['duration-options'][102] = array(20);
$_post_meta[102]['start_price'] = '99';
$_term_meta[11]['destination_public_status'] = '1';
$wpdb->rows = array(
    (object) array(
        'id'   => 8,
        'slug' => 'tour_related_gov',
        'args' => json_encode(array('query_type' => 'terms', 'terms' => array('taxonomy' => array('destinations')))),
    ),
);
$clean = MAD4B_SCP_Tour_Card_Integrity::discover();
assert($clean['complete'] === true && count($clean['issues']) === 0);
echo "TOUR_CARD_INTEGRITY_HERMETIC_OK\n";
