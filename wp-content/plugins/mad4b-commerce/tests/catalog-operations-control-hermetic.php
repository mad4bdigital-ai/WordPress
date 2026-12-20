<?php
define('ABSPATH', __DIR__ . '/');
$_opts = [
    'destination-activation' => ['active_continents' => [10], 'active_countries' => [20], 'active_governorates' => [30]],
    'service-activation'     => ['active_services' => ['tours'], 'properties_channel_mode' => 'tour_only', 'transportations_channel_mode' => 'tour_only', 'discovery_enabled' => 'enabled', 'operating_country_ids' => [20]],
];
$_posts = [
    101 => (object) ['ID' => 101, 'post_type' => 'tours-and-activities', 'post_status' => 'publish'],
    102 => (object) ['ID' => 102, 'post_type' => 'tours-and-activities', 'post_status' => 'publish'],
    201 => (object) ['ID' => 201, 'post_type' => 'jet-smart-filters', 'post_status' => 'publish'],
];
$_meta = [
    101 => ['tour_public_status' => '1', '_thumbnail_id' => 501, 'start_price' => '150'],
    102 => ['tour_public_status' => '',  '_thumbnail_id' => 0,   'start_price' => ''],
    201 => ['_data_source' => 'taxonomies', '_source_taxonomy' => 'destinations', '_query_var' => 'tour_cities'],
];
$_terms_by_tax = [
    'destinations'     => [101 => [30], 102 => []],
    'duration-options' => [101 => [40], 102 => []],
];
$_term_meta = [
    30 => ['destination_public_status' => '0'],
    20 => ['destination_public_status' => '1'],
    10 => ['destination_public_status' => '0'],
];
$_ancestors = [30 => [20, 10], 20 => [10], 10 => []];
$_abilities = []; $_routes = []; $_flushed = 0;

class FakeWpdb {
    public $prefix = 'wp_';
    public $rows = [];
    public $updates = [];
    public function get_var($sql) { return 'wp_jet_post_types'; }
    public function get_results($sql) { return $this->rows; }
    public function update($table, $data, $where, $fmt = null, $wfmt = null) {
        $this->updates[] = [$table, $data, $where];
        foreach ($this->rows as $r) {
            if ((int) $r->id === (int) $where['id']) {
                $r->args = $data['args'];
            }
        }
        return 1;
    }
}
$wpdb = new FakeWpdb();
$wpdb->rows = [
    (object) ['id' => 8, 'slug' => 'tour_related_gov', 'args' => json_encode(['query_type' => 'terms', 'terms' => ['taxonomy' => ['destinations', 'durations']]])],
];

class WP_Error { public $code; public $msg; public function __construct($c,$m,$d=[]){$this->code=$c;$this->msg=$m;} public function get_error_message(){return $this->msg;} }
function is_wp_error($x){ return $x instanceof WP_Error; }
function add_action($h,$c,$p=10,$a=1){}
function do_action($h){ global $_flushed; if($h==='litespeed_purge_all') $_flushed++; }
function has_filter($h){ return in_array($h, ['wpml_object_id', 'wpml_default_language', 'wpml_post_language_details'], true); }
function apply_filters($h, $v = null) {
    $args = func_get_args();
    if ($h === 'wpml_default_language') { return 'en'; }
    if ($h === 'wpml_object_id') {
        $id = (int) $args[1]; $type = (string) $args[2]; $lang = (string) ($args[4] ?? '');
        if ($type === 'tours-and-activities' && $id === 102 && $lang === 'en') { return 101; }
        return $id;
    }
    if ($h === 'wpml_post_language_details') { return ['language_code' => ((int) $args[2] === 102) ? 'fr' : 'en']; }
    return $v;
}
function wp_cache_flush(){ global $_flushed; $_flushed++; }
function current_user_can($c){ return $c==='manage_options'; }
function sanitize_key($k){ return preg_replace('/[^a-z0-9_\-]/','',strtolower((string)$k)); }
function get_option($k,$d=false){ global $_opts; return $_opts[$k] ?? $d; }
function update_option($k,$v,$a=false){ global $_opts; $_opts[$k]=$v; return true; }
function get_posts($args){ global $_posts; $out=[]; foreach($_posts as $id=>$p){ if($p->post_type===$args['post_type']) $out[]=$id; } return $out; }
function get_post($id){ global $_posts; return $_posts[$id] ?? null; }
function get_post_meta($id,$k,$s=false){ global $_meta; return $_meta[$id][$k] ?? ''; }
function update_post_meta($id,$k,$v){ global $_meta; $_meta[$id][$k]=$v; return true; }
function get_term_meta($id,$k,$s=false){ global $_term_meta; return $_term_meta[$id][$k] ?? ''; }
function update_term_meta($id,$k,$v){ global $_term_meta; $_term_meta[$id][$k]=$v; return true; }
function get_attached_file($id){ return ''; }
function taxonomy_exists($t){ return in_array($t, ['destinations', 'duration-options'], true); }
function wp_get_object_terms($id,$t,$a=[]){ global $_terms_by_tax; return $_terms_by_tax[$t][$id] ?? []; }
function wp_set_object_terms($id,$terms,$t,$ap=false){ global $_terms_by_tax; $_terms_by_tax[$t][$id]=array_values(array_map('intval',$terms)); return $_terms_by_tax[$t][$id]; }
function get_ancestors($tid,$t,$type='taxonomy'){ global $_ancestors; return $_ancestors[$tid] ?? []; }
function register_rest_route($ns,$r,$args){ global $_routes; $_routes[]=$ns.$r; }
function wp_register_ability_category($c,$a){}
function wp_register_ability($n,$a){ global $_abilities; $_abilities[]=$n; }
function rest_ensure_response($d){ return $d; }
function esc_sql($s){ return addslashes((string)$s); }

require_once __DIR__ . '/../modules/commerce/mad4b-tour-card-integrity-guard-v1.php';
require_once __DIR__ . '/../modules/commerce/mad4b-catalog-operations-control-v1.php';
MAD4B_Catalog_Operations_Control_V1::register_rest_routes();
MAD4B_Catalog_Operations_Control_V1::register_abilities();

// 1. Destination activation dry-run vs apply
$r1 = MAD4B_Catalog_Operations_Control_V1::set_destination_activation(['active_countries' => [20, 21], 'dry_run' => true]);
assert($r1['changed'] === true && $r1['dry_run'] === true && $_opts['destination-activation']['active_countries'] === [20]);
$r2 = MAD4B_Catalog_Operations_Control_V1::set_destination_activation(['active_countries' => [20, 21], 'dry_run' => false]);
assert($r2['changed'] === true && $_opts['destination-activation']['active_countries'] === [20, 21] && $_flushed > 0);

// 2. Service activation validation + apply
$bad = MAD4B_Catalog_Operations_Control_V1::set_service_activation(['active_services' => ['invalid_svc']]);
assert(is_wp_error($bad));
$ok = MAD4B_Catalog_Operations_Control_V1::set_service_activation(['active_services' => ['tours', 'properties'], 'dry_run' => false]);
assert($ok['changed'] === true && $ok['after']['active_services'] === ['tours', 'properties']);

// 3. Tour visibility audit + bulk set
$vis = MAD4B_Catalog_Operations_Control_V1::audit_tour_visibility();
assert($vis['counts']['public_1'] === 1 && $vis['counts']['unset'] === 1);
$bvis = MAD4B_Catalog_Operations_Control_V1::bulk_set_tour_visibility(['post_ids' => [102], 'public_status' => '1', 'dry_run' => false]);
assert($bvis['updated_count'] === 1 && $_meta[102]['tour_public_status'] === '1');

// 4. Featured images audit
$img = MAD4B_Catalog_Operations_Control_V1::audit_featured_images();
assert($img['ok'] === false && $img['missing_count'] === 1 && $img['missing'][0]['id'] === 102);

// 5. JSF filter audit + repair
$jsf_a = MAD4B_Catalog_Operations_Control_V1::audit_jsf_destination_filters(false, true);
assert($jsf_a['ok'] === false && $jsf_a['drift_count'] === 1);
$jsf_r = MAD4B_Catalog_Operations_Control_V1::audit_jsf_destination_filters(true, false);
assert($jsf_r['ok'] === true && $jsf_r['repaired_count'] === 1 && $_meta[201]['_query_var'] === 'destinations');

// 6. Ancestor closure audit + repair
$anc_a = MAD4B_Catalog_Operations_Control_V1::audit_taxonomy_ancestor_closure(['repair' => false, 'dry_run' => true]);
assert($anc_a['ok'] === false && $anc_a['gap_count'] === 1 && $anc_a['gaps'][0]['post_id'] === 101);
$anc_r = MAD4B_Catalog_Operations_Control_V1::audit_taxonomy_ancestor_closure(['repair' => true, 'dry_run' => false]);
assert($anc_r['ok'] === true && $anc_r['repaired_count'] === 1 && in_array(20, $_terms_by_tax['destinations'][101], true) && in_array(10, $_terms_by_tax['destinations'][101], true));

// 7. Tour card integrity audit + dry-run + repair (and read-only price reporting)
$tc_a = MAD4B_Catalog_Operations_Control_V1::audit_tour_card_integrity(['repair' => false, 'dry_run' => true]);
assert($tc_a['ok'] === false);
assert($tc_a['counts']['missing_destinations'] === 1);
assert($tc_a['counts']['unpublished_used_destinations'] === 2);
assert($tc_a['counts']['missing_durations'] === 1);
assert($tc_a['counts']['missing_prices'] === 1);
assert($tc_a['counts']['query_taxonomy_drift'] === 1);

$tc_r = MAD4B_Catalog_Operations_Control_V1::audit_tour_card_integrity(['repair' => true, 'dry_run' => false]);
assert($tc_r['ok'] === true);
assert($tc_r['repaired']['destinations_synced'] === 1);
assert($tc_r['repaired']['durations_synced'] === 1);
assert($tc_r['repaired']['destinations_activated'] === 2);
assert($tc_r['repaired']['queries_cleaned'] === 1);
assert($tc_r['counts']['missing_prices'] === 1 && $_meta[102]['start_price'] === '');
assert($_term_meta[30]['destination_public_status'] === '1' && $_term_meta[10]['destination_public_status'] === '1');
assert(!empty($_terms_by_tax['duration-options'][102]));

// 8. Guard runtime hooks directly prevent recurrence
$_term_meta[30]['destination_public_status'] = '0';
MAD4B_Tour_Card_Integrity_Guard_V1::on_set_object_terms(101, [30], [30], 'destinations', false, []);
assert($_term_meta[30]['destination_public_status'] === '1');

$_terms_by_tax['duration-options'][102] = [];
MAD4B_Tour_Card_Integrity_Guard_V1::on_save_tour(102, $_posts[102], true);
assert($_terms_by_tax['duration-options'][102] === [40]);

// 9. REST + Abilities registration
assert(count($_routes) === 7 && count($_abilities) === 13);
echo "CATALOG_OPS_HERMETIC_OK\n";
