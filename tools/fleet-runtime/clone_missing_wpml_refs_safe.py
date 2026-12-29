#!/usr/bin/env python3
"""Safely clone missing WPML translations for referenced elementor_library / jet-engine / jet-smart-filters posts.

Only clones when:
  - Source ID is a published post referenced by a published doc in another language (doc_lang)
  - No post of ANY status exists in the exact same (post_type, trid, doc_lang)
  - Preserves all postmeta (excluding _elementor_css, _elementor_element_cache, _edit_lock, _edit_last)
  - Copies taxonomy term relationships and binds exact icl_translations row (same trid, source_language_code)
Supports --dry-run (default) and --apply (writes manifest JSON for easy rollback).
"""
from __future__ import annotations
import argparse, datetime, json, pathlib, subprocess, sys

REGISTRY = pathlib.Path("/opt/mad4b-company-transport/reconciliation-runtime-v1/fleet_sites_registry.json")

PHP_BODY = r"""
$apply = ($GLOBALS['__CLONE_APPLY'] ?? '0') === '1';
global $wpdb;
$icl = $wpdb->prefix . 'icl_translations';

$rows = $wpdb->get_results("
    SELECT p.ID, p.post_type, tr.language_code AS doc_lang, pm.meta_value AS edata
    FROM {$wpdb->posts} p
    INNER JOIN {$wpdb->postmeta} pm ON pm.post_id = p.ID AND pm.meta_key = '_elementor_data'
    INNER JOIN {$icl} tr ON tr.element_id = p.ID AND tr.element_type = CONCAT('post_', p.post_type)
    WHERE p.post_type IN ('elementor_library', 'jet-engine', 'page')
      AND p.post_status = 'publish'
      AND tr.language_code IS NOT NULL AND tr.language_code != ''
      AND pm.meta_value IS NOT NULL AND pm.meta_value != ''
    ORDER BY p.ID
");

$info = [];
$trid_lang_any = [];
$all = $wpdb->get_results("
    SELECT p.ID, p.post_type, p.post_status, tr.trid, tr.language_code AS lang
    FROM {$wpdb->posts} p
    INNER JOIN {$icl} tr ON tr.element_id = p.ID AND tr.element_type = CONCAT('post_', p.post_type)
    WHERE p.post_status NOT IN ('trash', 'auto-draft')
");
foreach ($all as $a) {
    $id = (int)$a->ID;
    $k = $a->post_type . ':' . $a->trid . ':' . $a->lang;
    $trid_lang_any[$k] = ['id' => $id, 'status' => $a->post_status];
    if ($a->post_status === 'publish') {
        $info[$id] = ['pt' => $a->post_type, 'trid' => (string)$a->trid, 'lang' => (string)$a->lang];
    }
}

$mad4b_text_keys = ['title','heading','text','editor','description','description_text','title_text','placeholder','label','button_text','before_text','highlighted_text','after_text','empty_message','caption','prefix','suffix','item_title','tab_title','accordion_title','html','filter_label','custom_share_text'];
$mad4b_non_trans_slugs = ['twitter','x','facebook','linkedin','whatsapp','telegram','threads','email','pinterest','reddit','tumblr','vk','odnoklassniki','digg','skype','stumbleupon','mix','pocket','xing','print','weibo','viber','line'];
$mad4b_static_cache = [];
$mad4b_has_static_text = function($post_id) use (&$mad4b_has_static_text, &$mad4b_static_cache, $mad4b_text_keys, $mad4b_non_trans_slugs) {
    if (isset($mad4b_static_cache[$post_id])) return $mad4b_static_cache[$post_id];
    $raw = get_post_meta($post_id, '_elementor_data', true);
    if (!is_string($raw) || $raw === '') { $mad4b_static_cache[$post_id] = false; return false; }
    $arr = json_decode($raw, true);
    if (!is_array($arr)) { $mad4b_static_cache[$post_id] = false; return false; }
    $found = false;
    $scan_vals = function($obj, $wtype) use (&$scan_vals, &$found, $mad4b_text_keys, $mad4b_non_trans_slugs) {
        if ($found || !is_array($obj)) return;
        foreach ($mad4b_text_keys as $tk) {
            if (!isset($obj[$tk]) || !is_string($obj[$tk])) continue;
            $v = trim(wp_strip_all_tags($obj[$tk]));
            if ($v === '') continue;
            if (preg_match('/^(\[[^\]]+\]|#[0-9a-fA-F]{3,8}|https?:\/\/\S+|\d+[%a-zA-Z]*)$/', $v)) continue;
            if ($wtype === 'uael-social-share' && $tk === 'text' && in_array(strtolower($v), $mad4b_non_trans_slugs, true)) continue;
            if (preg_match('/\p{L}/u', $v)) { $found = true; return; }
        }
        if (isset($obj['__dynamic__']) && is_array($obj['__dynamic__'])) {
            foreach ($obj['__dynamic__'] as $dval) {
                if (!is_string($dval)) continue;
                if (preg_match_all('/settings="([^"]+)"/', $dval, $ms)) {
                    foreach ($ms[1] as $enc) {
                        $cfg = json_decode(rawurldecode($enc), true);
                        if (!is_array($cfg)) continue;
                        foreach (['before','after','fallback'] as $dk) {
                            $dv = trim((string)($cfg[$dk] ?? ''));
                            if ($dv !== '' && preg_match('/\p{L}/u', $dv)) { $found = true; return; }
                        }
                    }
                }
            }
        }
        foreach ($obj as $lv) {
            if (is_array($lv)) $scan_vals($lv, $wtype);
        }
    };
    $walk_el = function($nodes) use (&$walk_el, &$found, $scan_vals) {
        if ($found || !is_array($nodes)) return;
        foreach ($nodes as $n) {
            if (!is_array($n)) continue;
            $wt = strtolower((string)($n['widgetType'] ?? ''));
            if (isset($n['settings']) && is_array($n['settings'])) $scan_vals($n['settings'], $wt);
            if (isset($n['elements']) && is_array($n['elements'])) $walk_el($n['elements']);
        }
    };
    $walk_el($arr);
    $mad4b_static_cache[$post_id] = $found;
    return $found;
};

$ref_keys = ['template_id', 'lisitng_id', 'listing_id', 'filter_id', 'item_template_id'];
$skipped_language_neutral = [];
$needed = [];
$skipped_nonpublish = [];

$check_val = function($sv, $doc_lang) use ($info, $trid_lang_any, $mad4b_has_static_text, $by_type_lang_slug, $by_type_lang_title, &$needed, &$relink_existing, &$ambiguous_existing, &$skipped_nonpublish, &$skipped_language_neutral) {
    if (!is_string($sv) && !is_int($sv)) return;
    $s = trim((string)$sv);
    if ($s === '' || !ctype_digit($s)) return;
    $tid = (int)$s;
    if (!isset($info[$tid])) return;
    $ti = $info[$tid];
    if ($ti['lang'] === $doc_lang) return;
    $ck = $ti['pt'] . ':' . $ti['trid'] . ':' . $doc_lang;
    if (isset($trid_lang_any[$ck])) {
        if ($trid_lang_any[$ck]['status'] !== 'publish') {
            $skipped_nonpublish[$ck] = $trid_lang_any[$ck];
        }
        return;
    }
    if ($ti['pt'] === 'elementor_library' && !$mad4b_has_static_text($tid)) {
        $skipped_language_neutral[$ck] = ['src_id' => $tid, 'pt' => $ti['pt'], 'trid' => (int)$ti['trid'], 'doc_lang' => $doc_lang];
        return;
    }
    $src_p = get_post($tid);
    if ($src_p) {
        $dl = strtolower(trim((string)$doc_lang));
        $base_slug = strtolower(trim((string)$src_p->post_name));
        $cand_slugs = array_unique(array_filter([$base_slug . '-' . $dl, $base_slug]));
        $slug_hits = [];
        foreach ($cand_slugs as $cs) {
            foreach (($by_type_lang_slug[$ti['pt'] . ':' . $dl . ':' . $cs] ?? []) as $h) {
                $slug_hits[$h['id']] = $h;
            }
        }
        $norm_title = strtolower(trim(preg_replace('/\s+/', ' ', (string)$src_p->post_title)));
        $title_hits = [];
        if (empty($slug_hits) && $norm_title !== '') {
            foreach (($by_type_lang_title[$ti['pt'] . ':' . $dl . ':' . $norm_title] ?? []) as $h) {
                $title_hits[$h['id']] = $h;
            }
        }
        $hits = !empty($slug_hits) ? array_values($slug_hits) : array_values($title_hits);
        if (count($hits) === 1) {
            $relink_existing[$ck] = ['src_id' => $tid, 'target_id' => $hits[0]['id'], 'old_trid' => $hits[0]['trid'], 'pt' => $ti['pt'], 'trid' => (int)$ti['trid'], 'src_lang' => $ti['lang'], 'doc_lang' => $doc_lang, 'match_reason' => !empty($slug_hits) ? 'slug_match' : 'title_match'];
            return;
        }
        if (count($hits) > 1) {
            $ambiguous_existing[$ck] = ['src_id' => $tid, 'pt' => $ti['pt'], 'trid' => (int)$ti['trid'], 'doc_lang' => $doc_lang, 'candidate_ids' => array_map(fn($x) => $x['id'], $hits)];
            return;
        }
    }
    $needed[$ck] = ['src_id' => $tid, 'pt' => $ti['pt'], 'trid' => (int)$ti['trid'], 'src_lang' => $ti['lang'], 'doc_lang' => $doc_lang];
};

$walk = function($arr, $doc_lang) use (&$walk, $ref_keys, $check_val) {
    if (!is_array($arr)) return;
    foreach ($arr as $k => $v) {
        if (in_array((string)$k, $ref_keys, true)) {
            if (is_array($v)) {
                foreach ($v as $sv) $check_val($sv, $doc_lang);
            } else {
                $check_val($v, $doc_lang);
            }
        } elseif (is_array($v)) {
            $walk($v, $doc_lang);
        }
    }
};

foreach ($rows as $r) {
    $ed = json_decode((string)$r->edata, true);
    if (is_array($ed)) $walk($ed, (string)$r->doc_lang);
}

$skip_meta = ['_elementor_css', '_elementor_element_cache', '_edit_lock', '_edit_last', '_wp_old_slug'];
$created = [];
$errors = [];

if ($apply && !empty($needed)) {
    foreach ($needed as $ck => $item) {
        $src = get_post($item['src_id']);
        if (!$src) { $errors[] = ['ck' => $ck, 'err' => 'src_not_found']; continue; }
        $title = trim((string)$src->post_title) !== '' ? $src->post_title : ('Template ' . $src->ID);
        $now = current_time('mysql');
        $now_gmt = current_time('mysql', 1);
        $ins_ok = $wpdb->insert($wpdb->posts, [
            'post_author' => $src->post_author,
            'post_date' => $now,
            'post_date_gmt' => $now_gmt,
            'post_content' => $src->post_content,
            'post_title' => $title,
            'post_excerpt' => $src->post_excerpt,
            'post_status' => 'publish',
            'comment_status' => $src->comment_status,
            'ping_status' => $src->ping_status,
            'post_name' => wp_unique_post_slug($src->post_name . '-' . $item['doc_lang'], 0, 'publish', $src->post_type, 0),
            'post_modified' => $now,
            'post_modified_gmt' => $now_gmt,
            'post_parent' => $src->post_parent,
            'menu_order' => $src->menu_order,
            'post_type' => $src->post_type,
            'post_mime_type' => $src->post_mime_type,
        ]);
        $new_id = $ins_ok ? (int)$wpdb->insert_id : 0;
        if (is_wp_error($new_id) || !$new_id) {
            $errors[] = ['ck' => $ck, 'err' => is_wp_error($new_id) ? $new_id->get_error_message() : 'insert_failed'];
            continue;
        }
        $meta_rows = $wpdb->get_results($wpdb->prepare("SELECT meta_key, meta_value FROM {$wpdb->postmeta} WHERE post_id = %d", $item['src_id']), ARRAY_A);
        $meta_cnt = 0;
        foreach ($meta_rows as $mr) {
            if (in_array($mr['meta_key'], $skip_meta, true)) continue;
            $wpdb->insert($wpdb->postmeta, [
                'post_id' => $new_id,
                'meta_key' => $mr['meta_key'],
                'meta_value' => $mr['meta_value'],
            ]);
            $meta_cnt++;
        }
        $taxes = get_object_taxonomies($src->post_type);
        foreach ($taxes as $tax) {
            $terms = wp_get_object_terms($item['src_id'], $tax, ['fields' => 'ids']);
            if (!is_wp_error($terms) && !empty($terms)) {
                wp_set_object_terms($new_id, $terms, $tax);
            }
        }
        // Remove any auto-created icl_translations row for $new_id and bind exact trid
        $etype = 'post_' . $src->post_type;
        $wpdb->delete($icl, ['element_id' => $new_id, 'element_type' => $etype]);
        $ok = $wpdb->insert($icl, [
            'element_type' => $etype,
            'element_id' => $new_id,
            'trid' => $item['trid'],
            'language_code' => $item['doc_lang'],
            'source_language_code' => $item['src_lang'],
        ]);
        if (!$ok) {
            $errors[] = ['ck' => $ck, 'new_id' => $new_id, 'err' => 'icl_insert_failed: ' . $wpdb->last_error];
            continue;
        }
        do_action('wpml_set_element_language_details', [
            'element_id' => $new_id,
            'element_type' => $etype,
            'trid' => (int)$item['trid'],
            'language_code' => $item['doc_lang'],
            'source_language_code' => $item['src_lang'],
        ]);
        do_action('wpml_tm_save_post', $new_id, get_post($new_id), false);
        $created[] = [
            'new_id' => (int)$new_id,
            'src_id' => (int)$item['src_id'],
            'post_type' => $src->post_type,
            'trid' => (int)$item['trid'],
            'src_lang' => $item['src_lang'],
            'lang' => $item['doc_lang'],
            'meta_copied' => $meta_cnt,
        ];
    }
    if (!empty($created)) {
        if (class_exists('\Elementor\Plugin') && isset(\Elementor\Plugin::$instance->files_manager)) {
            \Elementor\Plugin::$instance->files_manager->clear_cache();
        }
        if (function_exists('wp_cache_flush')) wp_cache_flush();
    }
}

echo 'CLONE_JSON=' . json_encode([
    'apply' => $apply,
    'needed_count' => count($needed),
    'created_count' => count($created),
    'skipped_nonpublish_count' => count($skipped_nonpublish),
    'relink_existing_count' => count($relink_existing),
    'ambiguous_existing_count' => count($ambiguous_existing),
    'relink_existing' => array_values($relink_existing),
    'ambiguous_existing' => array_values($ambiguous_existing),
    'skipped_language_neutral_count' => count($skipped_language_neutral),
    'errors_count' => count($errors),
    'errors' => $errors,
    'created' => $apply ? $created : [],
    'sample_needed' => $apply ? [] : array_slice(array_values($needed), 0, 10),
], JSON_UNESCAPED_UNICODE) . "\n";
"""

def run_site(site: dict, apply: bool, manifest_dir: pathlib.Path) -> dict:
    flag = "1" if apply else "0"
    wp_root = site.get("wp_root") or "/var/www/html"
    payload = f"<?php\n$GLOBALS['__CLONE_APPLY'] = '{flag}';\ndefine('WP_USE_THEMES', false);\nrequire '{wp_root}/wp-load.php';\n" + PHP_BODY
    if site["transport"] == "docker":
        cmd = ["docker", "exec", "-u", "0", "-i", site["container"], "php"]
    else:
        cmd = [
            "ssh", "-i", site["ssh_key"],
            "-o", f"UserKnownHostsFile={site['known_hosts']}",
            "-o", "StrictHostKeyChecking=yes", "-o", "BatchMode=yes",
            "-o", "ConnectTimeout=20",
            "-p", str(site.get("ssh_port", 65002)),
            f"{site['ssh_user']}@{site['ssh_host']}", "php",
        ]
    r = subprocess.run(cmd, input=payload, capture_output=True, text=True, timeout=180)
    if r.returncode != 0 or "CLONE_JSON=" not in r.stdout:
        return {"key": site["key"], "error": (r.stderr + r.stdout)[-500:]}
    res = json.loads(r.stdout.split("CLONE_JSON=", 1)[1].splitlines()[0])
    res["key"] = site["key"]
    res["domain"] = site["domain"]
    if apply and res.get("created"):
        manifest_dir.mkdir(parents=True, exist_ok=True)
        ts = datetime.datetime.now(datetime.timezone.utc).strftime("%Y%m%dT%H%M%SZ")
        mf = manifest_dir / f"{site['key']}-wpml-clone-manifest-{ts}.json"
        mf.write_text(json.dumps(res["created"], indent=2, ensure_ascii=False), encoding="utf-8")
        res["manifest_file"] = str(mf)
        res["created"] = f"({len(res['created'])} saved to {mf})"
    return res

def main():
    ap = argparse.ArgumentParser(description=__doc__)
    ap.add_argument("--site", action="append", required=True)
    ap.add_argument("--apply", action="store_true")
    ap.add_argument("--manifest-dir", default="/tmp/mad4b-wpml-clone-manifests")
    args = ap.parse_args()
    sites = {s["key"]: s for s in json.loads(REGISTRY.read_text()).get("sites", []) if s.get("enabled", True)}
    out = []
    for k in args.site:
        if k not in sites:
            out.append({"key": k, "error": "not_in_registry"})
            continue
        out.append(run_site(sites[k], args.apply, pathlib.Path(args.manifest_dir)))
    print(json.dumps(out, indent=2, ensure_ascii=False))
    sys.exit(2 if any("error" in x or x.get("errors_count", 0) > 0 for x in out) else 0)

if __name__ == "__main__":
    main()
