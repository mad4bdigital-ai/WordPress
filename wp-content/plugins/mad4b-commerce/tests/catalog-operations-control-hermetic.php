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
    101 => ['tour_public_status' => '1', '_thumbnail_id' => 501],
    102 => ['tour_public_status' => '',  '_thumbnail_id' => 0],
    201 => ['_data_source' => 'taxonomies', '_source_taxonomy' => 'destinations', '_query_var' => 'tour_cities'],
];
$_terms = [101 => [30], 102 => [30, 20, 10]];
$_ancestors = [30 => [20, 10], 20 => [10], 10 => []];
$_abilities = []; $_routes = []; $_flushed = 0;

class WP_Error { public $code; public $msg; public function __construct($c,$m,$d=[]){$this->code=$c;$this->msg=$m;} public function get_error_message(){return $this->msg;} }
function is_wp_error($x){ return $x instanceof WP_Error; }
function add_action($h,$c,$p=10,$a=1){}
function do_action($h){ global $_flushed; if($h==='litespeed_purge_all') $_flushed++; }
function wp_cache_flush(){ global $_flushed; $_flushed++; }
function current_user_can($c){ return $c==='manage_options'; }
function sanitize_key($k){ return preg_replace('/[^a-z0-9_\-]/','',strtolower((string)$k)); }
function get_option($k,$d=false){ global $_opts; return $_opts[$k] ?? $d; }
function update_option($k,$v,$a=false){ global $_opts; $_opts[$k]=$v; return true; }
function get_posts($args){ global $_posts; $out=[]; foreach($_posts as $id=>$p){ if($p->post_type===$args['post_type']) $out[]=$id; } return $out; }
function get_post($id){ global $_posts; return $_posts[$id] ?? null; }
function get_post_meta($id,$k,$s=false){ global $_meta; return $_meta[$id][$k] ?? ''; }
function update_post_meta($id,$k,$v){ global $_meta; $_meta[$id][$k]=$v; return true; }
function get_attached_file($id){ return ''; }
function wp_get_object_terms($id,$t,$a=[]){ global $_terms; return $_terms[$id] ?? []; }
function wp_set_object_terms($id,$terms,$t,$ap=false){ global $_terms; $_terms[$id]=array_values(array_map('intval',$terms)); return $_terms[$id]; }
function get_ancestors($tid,$t,$type='taxonomy'){ global $_ancestors; return $_ancestors[$tid] ?? []; }
function register_rest_route($ns,$r,$args){ global $_routes; $_routes[]=$ns.$r; }
function wp_register_ability_category($c,$a){}
function wp_register_ability($n,$a){ global $_abilities; $_abilities[]=$n; }
function rest_ensure_response($d){ return $d; }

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
assert($anc_r['ok'] === true && $anc_r['repaired_count'] === 1 && in_array(20, $_terms[101], true) && in_array(10, $_terms[101], true));

// 7. REST + Abilities registration
assert(count($_routes) === 6 && count($_abilities) === 11);
echo "CATALOG_OPS_HERMETIC_OK\n";
