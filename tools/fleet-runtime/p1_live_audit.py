#!/usr/bin/env python3
"""Read-only live P1 audit across Central, ARE, ETG:
- DFSB plugin version
- Fluent Forms 6 fields & structure
- Discover the Nile queries (254/260/254) & destination counts (Aswan, Saudi Arabia)
- ARE template 30843 containers (af8517d, dd162ab, 26164c57, 7d67ce7)
"""
import concurrent.futures, json, shlex, subprocess, sys
from pathlib import Path

RT = Path("/opt/mad4b-company-transport/reconciliation-runtime-v1")
sys.path.insert(0, str(RT))
from wpml_census import load, ROOT
from environment_target import resolve_target
from plugin_release_runtime_inventory import target as inv_target
from mutation_guard import atomic_json

PHP = r'''
global $wpdb;
$out = ['site' => home_url('/'), 'env' => wp_get_environment_type()];

// 1. Plugins (DFSB & MAD4B)
if (!function_exists('get_plugins')) require_once ABSPATH . 'wp-admin/includes/plugin.php';
$active = get_option('active_plugins', []);
$plugins = [];
foreach (get_plugins() as $file => $data) {
    if (stripos($file, 'dfsb') !== false || stripos($file, 'style-bridge') !== false || stripos($file, 'mad4b') !== false || stripos($file, 'wpml-meta-id-mapper') !== false) {
        $plugins[$file] = ['version' => $data['Version'], 'active' => in_array($file, $active, true)];
    }
}
$out['plugins'] = $plugins;

// 2. Fluent Forms 6
$ff_table = $wpdb->prefix . 'fluentform_forms';
$ff = $wpdb->get_row("SELECT id, title, status, LENGTH(form_fields) AS fields_len, form_fields FROM `$ff_table` WHERE id=6", ARRAY_A);
if ($ff) {
    $fields_json = json_decode($ff['form_fields'], true);
    $names = [];
    $phone_req = null;
    $nat_count = 0;
    $walk = function($arr) use (&$walk, &$names, &$phone_req, &$nat_count) {
        if (!is_array($arr)) return;
        if (isset($arr['attributes']['name']) && $arr['attributes']['name'] !== '') {
            $n = $arr['attributes']['name'];
            $names[] = $n;
            if (stripos($n, 'phone') !== false) {
                $phone_req = $arr['settings']['validation_rules']['required']['value'] ?? null;
            }
            if (stripos($n, 'national') !== false && isset($arr['settings']['advanced_options'])) {
                $nat_count = count($arr['settings']['advanced_options']);
            }
        }
        foreach ($arr as $v) if (is_array($v)) $walk($v);
    };
    $walk($fields_json);
    $out['fluent_form_6'] = [
        'id' => (int)$ff['id'], 'title' => $ff['title'], 'status' => $ff['status'],
        'field_count' => count($names), 'phone_required' => $phone_req, 'nationality_options' => $nat_count,
    ];
} else {
    $out['fluent_form_6'] = null;
}

// 3. Discover the Nile query & Destinations check
$qtbl = $wpdb->prefix . 'jet_post_types';
$qids = (strpos(home_url('/'), 'allroyalegypt') !== false) ? [260] : [254];
$nile_q = [];
foreach ($qids as $qid) {
    $row = $wpdb->get_row($wpdb->prepare("SELECT id, slug, labels, args FROM `$qtbl` WHERE id=%d AND status='query'", $qid), ARRAY_A);
    if ($row) {
        $args = maybe_unserialize($row['args']);
        $nile_q[$qid] = ['slug' => $row['slug'], 'name' => is_array($args) ? ($args['name'] ?? null) : null, 'query_type' => is_array($args) ? ($args['query_type'] ?? null) : null, 'terms_args' => is_array($args) ? ($args['terms'] ?? null) : null];
    }
}
$out['nile_queries'] = $nile_q;

// Count published tours linked to Aswan and Saudi Arabia (English)
$dest_check = [];
foreach (['aswan', 'saudi-arabia', 'cairo', 'giza'] as $slug) {
    $term = get_term_by('slug', $slug, 'destinations');
    if ($term) {
        $pub_status = get_term_meta($term->term_id, 'destination_public_status', true);
        $cnt = (int)$wpdb->get_var($wpdb->prepare(
            "SELECT COUNT(DISTINCT p.ID) FROM {$wpdb->posts} p JOIN {$wpdb->term_relationships} tr ON tr.object_id=p.ID WHERE tr.term_taxonomy_id=%d AND p.post_type='tours-and-activities' AND p.post_status='publish'",
            $term->term_taxonomy_id
        ));
        $dest_check[$slug] = ['term_id' => (int)$term->term_id, 'count_field' => (int)$term->count, 'published_tours' => $cnt, 'public_status' => $pub_status];
    } else {
        $dest_check[$slug] = null;
    }
}
$out['destinations_en'] = $dest_check;

// 4. ARE Template 30843 containers check (only on ARE)
if (strpos(home_url('/'), 'allroyalegypt') !== false) {
    $raw = get_post_meta(30843, '_elementor_data', true);
    $data = json_decode($raw, true);
    $wanted = ['af8517d', 'dd162ab', '26164c57', '7d67ce7'];
    $found = [];
    $find_el = function($nodes) use (&$find_el, $wanted, &$found) {
        if (!is_array($nodes)) return;
        foreach ($nodes as $n) {
            if (!is_array($n)) continue;
            if (isset($n['id']) && in_array($n['id'], $wanted, true)) {
                $s = $n['settings'] ?? [];
                $found[$n['id']] = [
                    'elType' => $n['elType'] ?? null,
                    'sticky' => $s['sticky'] ?? null,
                    'sticky_on' => $s['sticky_on'] ?? null,
                    'sticky_offset' => $s['sticky_offset'] ?? null,
                    'sticky_parent' => $s['sticky_parent'] ?? null,
                    'flex_direction' => $s['flex_direction'] ?? null,
                    'border_border' => $s['border_border'] ?? null,
                ];
            }
            if (!empty($n['elements'])) $find_el($n['elements']);
        }
    };
    $find_el($data);
    $out['are_template_30843'] = $found;
}

echo wp_json_encode($out);
'''

def run_site(site_name: str):
    if site_name == "tours-central:staging":
        cid = inv_target("tours-central", "staging")["target_container_id"]
        argv = ["docker", "exec", "-u", "www-data", cid, "wp", "--path=/var/www/html", "eval", PHP]
    else:
        t = resolve_target(site_name)
        assert t.environment == "staging"
        remote = load(ROOT / "registry-remote-v1/registry_remote.py")
        base, host, _, _ = remote.ssh_base(t.transport)
        argv = base + [host, shlex.join(["wp", "--path=" + t.root, "--allow-root", "eval", PHP])]
    cp = subprocess.run(argv, text=True, capture_output=True, timeout=120)
    if cp.returncode != 0:
        raise RuntimeError(f"{site_name} exit {cp.returncode}: {cp.stderr[-800:]}")
    return site_name, json.loads(cp.stdout)

with concurrent.futures.ThreadPoolExecutor(max_workers=3) as pool:
    results = dict(pool.map(lambda s: run_site(s), ["tours-central:staging", "all-royal-egypt:staging", "egypt-tour-gates:staging"]))

out_dir = RT / "runs/p1-live-audit-20261217-v1"
out_dir.mkdir(parents=True, exist_ok=True)
out_file = out_dir / "p1-fleet-audit.json"
if not out_file.exists():
    atomic_json(out_file, results)

for s, d in results.items():
    print(f"\n=== {s} ({d['site']}) ===")
    print("  DFSB/Plugins:", {k: v for k, v in d["plugins"].items() if "dfsb" in k.lower() or "style" in k.lower() or "wpml" in k.lower()})
    print("  FF6:", d["fluent_form_6"])
    print("  Nile queries:", d["nile_queries"])
    print("  Destinations (EN):", d["destinations_en"])
    if "are_template_30843" in d:
        print("  ARE 30843 containers:", json.dumps(d["are_template_30843"]))
