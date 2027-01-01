#!/usr/bin/env python3
"""Safe WPML locale-reference reconciler for Elementor template_id / lisitng_id / listing_id.

Only rewrites a reference when:
  - Target ID is a published post in wp_posts
  - Document has an explicit WPML language_code (doc_lang)
  - Target has a different language_code
  - A published translation exists in the EXACT same trid with language_code == doc_lang
Supports --dry-run (default) and --apply (writes timestamped backup JSON before mutation).
Reads sites dynamically from fleet_sites_registry.json.
"""
from __future__ import annotations
import argparse, datetime, json, pathlib, subprocess, sys

REGISTRY = pathlib.Path("/opt/mad4b-company-transport/reconciliation-runtime-v1/fleet_sites_registry.json")

PHP_SCRIPT = r"""
$apply = ($GLOBALS['__RECON_APPLY'] ?? '0') === '1';
global $wpdb;
$icl = $wpdb->prefix . 'icl_translations';

$rows = $wpdb->get_results("
    SELECT p.ID, p.post_type, p.post_title, tr.language_code AS doc_lang, pm.meta_value AS edata
    FROM {$wpdb->posts} p
    INNER JOIN {$wpdb->postmeta} pm ON pm.post_id = p.ID AND pm.meta_key = '_elementor_data'
    INNER JOIN {$icl} tr ON tr.element_id = p.ID AND tr.element_type = CONCAT('post_', p.post_type)
    WHERE p.post_type IN ('elementor_library', 'jet-engine', 'page')
      AND p.post_status = 'publish'
      AND tr.language_code IS NOT NULL AND tr.language_code != ''
      AND pm.meta_value IS NOT NULL AND pm.meta_value != ''
    ORDER BY p.ID
");

// Cache published post info + trid + lang
$info = [];
$trid_lang_to_id = [];
$detached_slug_idx = [];
$detached_translation_candidates = [];
$all = $wpdb->get_results("
    SELECT p.ID, p.post_type, p.post_name, p.post_status, tr.trid, tr.language_code AS lang
    FROM {$wpdb->posts} p
    INNER JOIN {$icl} tr ON tr.element_id = p.ID AND tr.element_type = CONCAT('post_', p.post_type)
    WHERE p.post_status = 'publish'
");
foreach ($all as $a) {
    $id = (int)$a->ID;
    $info[$id] = ['post_type' => $a->post_type, 'trid' => (string)$a->trid, 'lang' => (string)$a->lang];
    if ($a->trid && $a->lang) {
        $trid_lang_to_id[$a->post_type . ':' . $a->trid . ':' . $a->lang] = $id;
        if (!empty($a->post_name)) { $detached_slug_idx[$a->post_type . ':' . strtolower($a->lang) . ':' . strtolower($a->post_name)][] = $id; }
    }
}

$ref_keys = ['template_id', 'lisitng_id', 'listing_id', 'filter_id', 'item_template_id'];
$corrupted_icl_null = $wpdb->get_results("SELECT translation_id, trid, element_type, language_code FROM {$icl} WHERE element_id IS NULL OR element_id <= 0", ARRAY_A);
$zero_or_invalid_refs = [];
$planned = [];
$backup = [];
$changed_posts = 0;
$rewritten_refs = 0;

$rewrite_scalar = function (&$val, $post_id, $doc_lang, $eid, $rk, &$pc) use ($info, $trid_lang_to_id, $detached_slug_idx, &$detached_translation_candidates, &$planned, &$zero_or_invalid_refs) {
    if (!is_string($val) && !is_int($val)) return;
    $sval = trim((string)$val);
    if ($sval === '' || !ctype_digit($sval)) {
        if ($rk === 'template_id') {
            $zero_or_invalid_refs[] = ['post_id' => (int)$post_id, 'doc_lang' => $doc_lang, 'element_id' => $eid, 'key' => $rk, 'value' => $val];
        }
        return;
    }
    $tid = (int)$sval;
    if ($tid <= 0) {
        $zero_or_invalid_refs[] = ['post_id' => (int)$post_id, 'doc_lang' => $doc_lang, 'element_id' => $eid, 'key' => $rk, 'value' => $val];
        return;
    }
    if (!isset($info[$tid])) return;
    $ti = $info[$tid];
    if ($ti['lang'] === $doc_lang) return;
    $cand_key = $ti['post_type'] . ':' . $ti['trid'] . ':' . $doc_lang;
    if (!isset($trid_lang_to_id[$cand_key])) {
        $sp = get_post($tid);
        if ($sp && !empty($sp->post_name)) {
            $dl = strtolower($doc_lang);
            $bs = strtolower($sp->post_name);
            $dhits = array_values(array_unique(array_merge($detached_slug_idx[$ti['post_type'].':'.$dl.':'.$bs.'-'.$dl] ?? [], $detached_slug_idx[$ti['post_type'].':'.$dl.':'.$bs] ?? [])));
            if (count($dhits) === 1 && $dhits[0] !== $tid) {
                $detached_translation_candidates[$tid.':'.$doc_lang] = ['src_id'=>$tid, 'candidate_id'=>$dhits[0], 'lang'=>$doc_lang, 'post_type'=>$ti['post_type'], 'match_reason'=>'detached_slug_match'];
            }
        }
        return;
    }
    $cand_id = $trid_lang_to_id[$cand_key];
    if ($cand_id === $tid) return;
    $planned[] = [
        'post_id' => (int)$post_id,
        'doc_lang' => $doc_lang,
        'element_id' => $eid,
        'key' => $rk,
        'from_id' => $tid,
        'from_lang' => $ti['lang'],
        'to_id' => $cand_id,
    ];
    $val = is_int($val) ? $cand_id : (string)$cand_id;
    $pc++;
};

foreach ($rows as $r) {
    $ed = json_decode((string)$r->edata, true);
    if (!is_array($ed)) continue;
    $doc_lang = (string)$r->doc_lang;
    $post_changes = 0;

    $walk_settings = function (&$arr, $eid) use (&$walk_settings, $r, $doc_lang, $ref_keys, $rewrite_scalar, &$post_changes) {
        if (!is_array($arr)) return;
        foreach ($arr as $k => &$v) {
            if (in_array((string)$k, $ref_keys, true)) {
                if (is_array($v)) {
                    foreach ($v as &$item) {
                        $rewrite_scalar($item, $r->ID, $doc_lang, $eid, (string)$k, $post_changes);
                    }
                    unset($item);
                } else {
                    $rewrite_scalar($v, $r->ID, $doc_lang, $eid, (string)$k, $post_changes);
                }
            } elseif (is_array($v)) {
                $walk_settings($v, $eid);
            }
        }
        unset($v);
    };

    $walk = function (&$nodes) use (&$walk, &$walk_settings) {
        if (!is_array($nodes)) return;
        foreach ($nodes as &$n) {
            if (!is_array($n)) continue;
            if (isset($n['settings']) && is_array($n['settings'])) {
                $eid = (string)($n['id'] ?? '');
                $walk_settings($n['settings'], $eid);
            }
            if (isset($n['elements']) && is_array($n['elements'])) {
                $walk($n['elements']);
            }
        }
        unset($n);
    };
    $walk($ed);

    if ($post_changes > 0) {
        $changed_posts++;
        $rewritten_refs += $post_changes;
        if ($apply) {
            $backup[(string)$r->ID] = (string)$r->edata;
            $new_json = wp_json_encode($ed, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
            if (is_string($new_json) && $new_json !== '' && $new_json !== 'null') {
                update_post_meta((int)$r->ID, '_elementor_data', wp_slash($new_json));
                delete_post_meta((int)$r->ID, '_elementor_css');
                delete_post_meta((int)$r->ID, '_elementor_element_cache');
                do_action('wpml_tm_save_post', (int)$r->ID, get_post((int)$r->ID), false);
            }
        }
    }
}

if ($apply && $changed_posts > 0) {
    if (class_exists('\Elementor\Plugin') && isset(\Elementor\Plugin::$instance->files_manager)) {
        \Elementor\Plugin::$instance->files_manager->clear_cache();
    }
    if (function_exists('wp_cache_flush')) {
        wp_cache_flush();
    }
}

echo 'RECON_JSON=' . json_encode([
    'apply' => $apply,
    'changed_posts' => $changed_posts,
    'rewritten_refs' => $rewritten_refs,
    'detached_translation_candidates_count' => count($detached_translation_candidates),
    'detached_translation_candidates' => array_values($detached_translation_candidates),
    'corrupted_icl_null_count' => count($corrupted_icl_null),
    'corrupted_icl_null' => array_slice($corrupted_icl_null, 0, 20),
    'zero_or_invalid_refs_count' => count($zero_or_invalid_refs),
    'zero_or_invalid_refs' => array_slice($zero_or_invalid_refs, 0, 20),
    'sample' => array_slice($planned, 0, 10),
    'backup_posts' => $apply ? array_keys($backup) : [],
], JSON_UNESCAPED_UNICODE) . "\n";
if ($apply && !empty($backup)) {
    echo 'BACKUP_JSON=' . json_encode($backup, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . "\n";
}
"""

def run_site(site: dict, apply: bool, backup_dir: pathlib.Path) -> dict:
    flag = "1" if apply else "0"
    wp_root = site.get("wp_root") or "/var/www/html"
    payload = f"<?php\n$GLOBALS['__RECON_APPLY'] = '{flag}';\ndefine('WP_USE_THEMES', false);\nrequire '{wp_root}/wp-load.php';\n" + PHP_SCRIPT
    if site["transport"] == "docker":
        cmd = ["docker", "exec", "-u", "0", "-i", site["container"], "php"]
    elif site["transport"] == "ssh":
        cmd = [
            "ssh", "-i", site["ssh_key"],
            "-o", f"UserKnownHostsFile={site['known_hosts']}",
            "-o", "StrictHostKeyChecking=yes", "-o", "BatchMode=yes",
            "-p", str(site.get("ssh_port", 65002)),
            f"{site['ssh_user']}@{site['ssh_host']}",
            "php"
        ]
    else:
        return {"key": site["key"], "error": f"unsupported transport {site['transport']}"}
    r = subprocess.run(cmd, input=payload, capture_output=True, text=True, timeout=180)
    if r.returncode != 0 or "RECON_JSON=" not in r.stdout:
        return {"key": site["key"], "error": (r.stderr + r.stdout)[-500:]}
    res_line = r.stdout.split("RECON_JSON=", 1)[1].splitlines()[0]
    res = json.loads(res_line)
    res["key"] = site["key"]
    res["domain"] = site["domain"]
    if apply and "BACKUP_JSON=" in r.stdout:
        bak_str = r.stdout.split("BACKUP_JSON=", 1)[1].splitlines()[0]
        backup_dir.mkdir(parents=True, exist_ok=True)
        ts = datetime.datetime.now(datetime.timezone.utc).strftime("%Y%m%dT%H%M%SZ")
        bak_file = backup_dir / f"{site['key']}-elementor-data-backup-{ts}.json"
        bak_file.write_text(bak_str, encoding="utf-8")
        res["backup_file"] = str(bak_file)
    return res

def main():
    ap = argparse.ArgumentParser(description=__doc__)
    ap.add_argument("--site", action="append", required=True, help="Site key(s) from fleet_sites_registry.json")
    ap.add_argument("--apply", action="store_true", help="Actually write updates (with backup)")
    ap.add_argument("--backup-dir", default="/tmp/mad4b-locale-reconcile-backups")
    args = ap.parse_args()
    sites = {s["key"]: s for s in json.loads(REGISTRY.read_text(encoding="utf-8")).get("sites", []) if s.get("enabled", True)}
    out = []
    for k in args.site:
        if k not in sites:
            out.append({"key": k, "error": "not_in_registry"})
            continue
        out.append(run_site(sites[k], args.apply, pathlib.Path(args.backup_dir)))
    print(json.dumps(out, indent=2, ensure_ascii=False))
    sys.exit(2 if any("error" in x for x in out) else 0)

if __name__ == "__main__":
    main()
