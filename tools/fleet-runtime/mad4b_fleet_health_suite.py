#!/usr/bin/env python3
"""Dynamic multi-site fleet health, WPML parity, media sync, HTTP smoke & retention suite."""
from __future__ import annotations

import argparse
from concurrent.futures import ThreadPoolExecutor
import datetime as dt
import json
import shutil
import subprocess
import sys
import urllib.error
import urllib.request
from dataclasses import asdict
from pathlib import Path
from typing import Any

from reconciliation_post_apply_guards import (
    audit_jsf_destination_query_vars,
    audit_mu_plugin_conflicts,
    audit_additional_css_search_surface,
    audit_feature009_mobile_filters_contract,
    audit_multi_country_visibility_scope,
    audit_search_box_modern_contract,
    audit_search_taxonomy_sources,
    audit_service_visibility_policy_contract,
    audit_cross_site_media_urls,
    audit_media_permissions_and_mime_contract,
    audit_tax_query_terms_contract,
    audit_tour_six_field_and_term_media_contract,
    audit_duplicate_tour_thumbnails_contract,
    audit_deep_theme_builder_dependency_tree,
    audit_archive_floating_bar_and_module342_contract,
    audit_blog_category_ids_slug_parity,
    audit_filter_and_listing_reference_collisions,
    audit_jet_query_semantic_collisions,
    build_reconciliation_notifications,
    run_four_site_elementor_integrity_gate,
    audit_listing_query_compatibility,
    audit_listing_card_role_parity,
    audit_nginx_fastcgi_cache_persistence,
    audit_elementor_shortcode_consumers,
    audit_mu_plugin_runtime_dependencies,
    audit_live_home_empty_grids,
    audit_jet_query_meta_query_ui_schema,
    audit_unified_travel_date_contract,
    audit_template_page_settings_custom_css_parity,
    audit_floating_dropbar_contract,
    resolve_fluent_form_equivalent,
    audit_jet_engine_config_parity,
    audit_jet_engine_meta_box_fields_parity,
    audit_taxonomy_terms_presence,
    audit_jsf_filter_meta_drift,
    audit_all_foreign_domains_in_elementor_data,
    audit_template_revision_refs,
    audit_template_brand_leaks,
    audit_jet_query_args_parity,
    audit_kit_global_color_refs,
    audit_elementor_css_entities,
    audit_static_asset_permissions,
    resolve_equivalent_entity_id,
    audit_equivalence_aware_parity,
)
from reconciliation_sites_and_guards import (
    REGISTRY_PATH,
    FleetSite,
    discover_docker_wp_sites,
    load_fleet_sites,
    remove_fleet_site,
    run_wp_php,
    ssh_cmd,
    upsert_fleet_site,
)

STATUS_JSON_PATH = Path("/var/log/mad4b-fleet-health-latest.json")
ALERT_LOG_PATH = Path("/var/log/mad4b-fleet-health.log")
BACKUP_ROOTS = (
    Path("/opt/hostinger-shell-mcp/reconciliation-work"),
    Path("/opt/mad4b-company-transport/reconciliation-runtime-v1"),
)


def resolve_active_wpml_langs(site: FleetSite, timeout: int = 15) -> tuple[list[str], str, str]:
    """Read live active WPML languages and default language; fall back to site.langs if unreachable."""
    fallback = [lg for lg in site.langs if lg]
    if getattr(site, "transport", "") == "http_only":
        return fallback, "en", "registry_fallback"
    php = r"""<?php
global $wpdb;
if (!isset($wpdb)) { echo json_encode(["error"=>"no_wpdb"]); exit; }
$active = $wpdb->get_col("SELECT code FROM {$wpdb->prefix}icl_languages WHERE active=1 ORDER BY code");
$cfg = function_exists("get_option") ? get_option("icl_sitepress_settings") : null;
$default = is_array($cfg) ? ($cfg["default_language"] ?? "en") : "en";
if (!is_array($active) || empty($active)) {
    $active = (is_array($cfg) && is_array($cfg["active_languages"] ?? null)) ? array_values($cfg["active_languages"]) : [];
}
echo json_encode(["active"=>$active, "default"=>$default]);
"""
    try:
        proc = run_wp_php(site, php, timeout=timeout)
        if getattr(proc, "returncode", 1) == 0 and getattr(proc, "stdout", "").strip():
            raw = proc.stdout.strip().splitlines()[-1]
            data = json.loads(raw)
            active = [str(x).strip() for x in (data.get("active") or []) if str(x).strip()]
            default_lang = str(data.get("default") or "en").strip() or "en"
            if active:
                return active, default_lang, "wpml_live"
    except Exception:
        pass
    return fallback, "en", "registry_fallback"


def run_http_smoke_check(sites: list[FleetSite], timeout: int = 20, max_workers: int = 6) -> dict[str, Any]:
    """Check HTTP 200 & redirect health across live active WPML languages per site (parallel across sites)."""
    def _fetch(url: str) -> dict[str, Any]:
        last_err = None
        for attempt in range(2):
            req = urllib.request.Request(url, method="GET", headers={"User-Agent": "Mad4b-Fleet-Smoke/1.0"})
            try:
                with urllib.request.urlopen(req, timeout=timeout) as resp:
                    code = int(resp.status)
                    return {"url": url, "status": code, "final_url": resp.geturl(), "ok": 200 <= code < 400}
            except urllib.error.HTTPError as he:
                return {"url": url, "status": int(he.code), "final_url": str(he.geturl()), "ok": False}
            except Exception as ex:
                last_err = f"{type(ex).__name__}:{ex}"
                if attempt == 0:
                    continue
        return {"url": url, "status": 0, "error": last_err or "unknown", "ok": False}

    def _check_site(site: FleetSite) -> tuple[str, dict[str, Any]]:
        active_langs, default_lang, langs_source = resolve_active_wpml_langs(site)
        paths = [""] + [lg for lg in active_langs if lg and lg != default_lang]
        site_res = []
        for lang in paths:
            url = f"{site.origin}/{lang}/" if lang else f"{site.origin}/"
            site_res.append(_fetch(url))
        return site.key, {
            "domain": site.domain,
            "transport": site.transport,
            "default_lang": default_lang,
            "active_langs": active_langs,
            "langs_source": langs_source,
            "ok": all(r["ok"] for r in site_res),
            "checks": site_res,
        }

    results: dict[str, Any] = {}
    with ThreadPoolExecutor(max_workers=max(1, min(max_workers, len(sites) or 1))) as pool:
        for key, payload in pool.map(_check_site, sites):
            results[key] = payload
    all_ok = all(v["ok"] for v in results.values())
    return {"ok": all_ok, "sites": results}


def audit_wpml_six_lang_parity(sites: list[FleetSite]) -> dict[str, Any]:
    """Check published elementor_library & jet-engine trids for draft/missing WPML siblings."""
    php = r'''<?php
global $wpdb;
$sql = "
  SELECT t.trid, t.element_type,
         GROUP_CONCAT(DISTINCT CONCAT(t.language_code, ':', p.post_status, ':', p.ID) ORDER BY t.language_code SEPARATOR ',') AS members
  FROM {$wpdb->prefix}icl_translations t
  JOIN {$wpdb->posts} p ON p.ID = t.element_id
  WHERE t.element_type IN ('post_elementor_library', 'post_jet-engine')
    AND p.post_status IN ('publish', 'draft', 'private')
  GROUP BY t.trid, t.element_type
";
$rows = $wpdb->get_results($sql, ARRAY_A);
$draft_siblings = [];
$incomplete_trids = [];
$complete_count = 0;
foreach ($rows as $r) {
  $parts = explode(',', (string)$r['members']);
  $pub_langs = [];
  $drafts = [];
  foreach ($parts as $pt) {
    [$lg, $st, $id] = explode(':', $pt);
    if ($st === 'publish') $pub_langs[$lg] = (int)$id;
    elseif ($st === 'draft') $drafts[] = $lg . ':' . $id;
  }
  if ($drafts) {
    $draft_siblings[] = ['trid' => (int)$r['trid'], 'type' => $r['element_type'], 'drafts' => $drafts];
  }
  if (count($pub_langs) >= 6) {
    $complete_count++;
  } elseif (count($pub_langs) > 0) {
    $incomplete_trids[] = ['trid' => (int)$r['trid'], 'type' => $r['element_type'], 'published_count' => count($pub_langs), 'langs' => array_keys($pub_langs)];
  }
}
echo json_encode([
  'total_trids' => count($rows),
  'complete_6lang_trids' => $complete_count,
  'incomplete_trids_count' => count($incomplete_trids),
  'draft_siblings_count' => count($draft_siblings),
  'draft_siblings' => array_slice($draft_siblings, 0, 25),
], JSON_UNESCAPED_UNICODE);
'''
    out: dict[str, Any] = {}
    for site in sites:
        if site.transport == "http_only":
            out[site.key] = {"skipped": "http_only_no_wp_transport"}
            continue
        p = run_wp_php(site, php, timeout=60)
        try:
            out[site.key] = json.loads(p.stdout.strip().splitlines()[-1])
        except Exception:
            out[site.key] = {"error": (p.stderr or p.stdout)[:300]}
    return out


def sync_missing_media_from_central(
    target_site: FleetSite,
    central_site: FleetSite,
    apply: bool = False,
) -> dict[str, Any]:
    """Find missing uploads referenced by Elementor, tour 6-fields, or termmeta on target_site and sync from Central with a+rX permissions."""
    if target_site.role == "central":
        return {"skipped": "central_is_source"}
    if target_site.transport == "http_only":
        return {"skipped": "http_only_no_wp_transport"}
    php_find = r'''<?php
global $wpdb;
$paths = [];
$collect = function($raw) use (&$paths) {
  $u = str_replace('\\/', '/', (string)$raw);
  if (preg_match_all('#https?://[a-zA-Z0-9.-]+/(wp-content/uploads/[^\s"\'<>,\\]+)#', $u, $m)) {
    foreach ($m[1] as $p) {
      $p = ltrim($p, '/');
      if (strpos($p, '..') !== false) continue;
      if (!file_exists(ABSPATH . $p)) $paths[$p] = true;
    }
  }
};
foreach ($wpdb->get_col("SELECT meta_value FROM {$wpdb->postmeta} WHERE meta_key IN ('_elementor_data','image_vertical','gallery','grid_image_1_middle_upper','grid_image_2','grid_image_3_middle_bottom','grid_image_4_') AND meta_value LIKE '%/wp-content/uploads/%'") as $raw) {
  $collect($raw);
}
foreach ($wpdb->get_col("SELECT meta_value FROM {$wpdb->termmeta} WHERE meta_key IN ('tour_types_image','featured_image') AND meta_value LIKE '%/wp-content/uploads/%'") as $raw) {
  $collect($raw);
}
echo json_encode(array_values(array_keys($paths)));
'''
    p_find = run_wp_php(target_site, php_find, timeout=60)
    missing = json.loads(p_find.stdout.strip().splitlines()[-1]) if p_find.stdout.strip().startswith("[") else []
    if not missing or not apply:
        return {"site": target_site.key, "apply": apply, "missing_count": len(missing), "paths": missing[:50]}

    # Check existence safely via stdin (handles spaces and Unicode dashes)
    chk = subprocess.run(
        ["docker", "exec", "-i", central_site.container, "sh", "-c",
         f"cd {central_site.wp_root} && while IFS= read -r f; do [ -f \"$f\" ] && printf '%s\n' \"$f\"; done"],
        input="\n".join(missing) + "\n",
        text=True, capture_output=True, timeout=45,
    )
    available = [x.strip() for x in chk.stdout.splitlines() if x.strip()]
    if not available:
        return {"site": target_site.key, "apply": True, "missing_count": len(missing), "synced_count": 0}

    p1 = subprocess.Popen(
        ["docker", "exec", central_site.container, "tar", "-C", central_site.wp_root, "-cf", "-"] + available,
        stdout=subprocess.PIPE,
    )
    if target_site.transport == "docker":
        p2 = subprocess.Popen(
            ["docker", "exec", "-i", target_site.container, "tar", "-C", target_site.wp_root, "-xf", "-"],
            stdin=p1.stdout, stdout=subprocess.PIPE, stderr=subprocess.PIPE,
        )
    else:
        p2 = subprocess.Popen(
            ssh_cmd(target_site, f"tar -C {target_site.wp_root} -xf -"),
            stdin=p1.stdout, stdout=subprocess.PIPE, stderr=subprocess.PIPE,
        )
    assert p1.stdout is not None
    p1.stdout.close()
    _, err2 = p2.communicate(timeout=120)

    perms_fixed = False
    if p2.returncode == 0:
        # Enforce world-read (a+rX) so LiteSpeed/HCDN never serves HTTP 403
        chmod_cmd = f"cd {target_site.wp_root} && while IFS= read -r f; do [ -e \"$f\" ] && chmod a+r \"$f\" && chmod a+rx \"$(dirname \"$f\")\"; done"
        if target_site.transport == "docker":
            cp_ch = subprocess.run(
                ["docker", "exec", "-i", target_site.container, "sh", "-c", chmod_cmd],
                input="\n".join(available) + "\n", text=True, capture_output=True, timeout=30,
            )
        else:
            cp_ch = subprocess.run(
                ssh_cmd(target_site, chmod_cmd),
                input="\n".join(available) + "\n", text=True, capture_output=True, timeout=30,
            )
        perms_fixed = (cp_ch.returncode == 0)

    return {
        "site": target_site.key,
        "apply": True,
        "missing_count": len(missing),
        "synced_count": len(available) if p2.returncode == 0 else 0,
        "perms_enforced_a_rX": perms_fixed,
        "tar_rc": p2.returncode,
        "stderr": err2.decode(errors="ignore")[:200],
    }

def plan_backup_retention(
    roots: tuple[Path, ...] = BACKUP_ROOTS,
    keep_last: int = 10,
    apply: bool = False,
) -> dict[str, Any]:
    """Keep the newest `keep_last` .bak.* files per script and newest timestamped backup dirs."""
    by_script: dict[str, list[Path]] = {}
    bak_dirs: list[Path] = []
    for root in roots:
        if not root.is_dir():
            continue
        for entry in root.iterdir():
            if entry.is_file() and ".bak." in entry.name:
                base_name = entry.name.split(".bak.", 1)[0]
                by_script.setdefault(str(root / base_name), []).append(entry)
        bdir = root / "backups"
        if bdir.is_dir():
            for sub in bdir.iterdir():
                if sub.is_dir():
                    bak_dirs.append(sub)

    pruned_files: list[str] = []
    kept_files = 0
    for _, items in by_script.items():
        items.sort(key=lambda p: p.stat().st_mtime, reverse=True)
        kept_files += len(items[:keep_last])
        for old in items[keep_last:]:
            pruned_files.append(str(old))
            if apply:
                old.unlink(missing_ok=True)

    bak_dirs.sort(key=lambda p: p.stat().st_mtime, reverse=True)
    pruned_dirs: list[str] = []
    for old_dir in bak_dirs[keep_last:]:
        pruned_dirs.append(str(old_dir))
        if apply:
            shutil.rmtree(old_dir, ignore_errors=True)

    return {
        "apply": apply,
        "keep_last": keep_last,
        "kept_bak_files": kept_files,
        "prune_bak_files_count": len(pruned_files),
        "prune_bak_files": pruned_files[:50],
        "kept_backup_dirs": min(len(bak_dirs), keep_last),
        "prune_backup_dirs_count": len(pruned_dirs),
        "prune_backup_dirs": pruned_dirs[:50],
    }



def audit_runtime_contracts(sites: list[FleetSite]) -> dict[str, Any]:
    """Deep runtime contract gate: tax_query_terms local+WPML match, mctda01 scope, JSF _query_var, MU-plugins, and tour thumbnails."""
    php = r"""<?php
global $wpdb;
$tax_rows = $wpdb->get_results("
    SELECT tt.taxonomy, tt.term_id, tr.language_code
    FROM {$wpdb->term_taxonomy} tt
    LEFT JOIN {$wpdb->prefix}icl_translations tr
      ON tr.element_id = tt.term_taxonomy_id AND tr.element_type = CONCAT('tax_', tt.taxonomy)
    WHERE tt.taxonomy IN ('tour-types', 'destinations')
", ARRAY_A);
$valid_terms = [];
foreach ($tax_rows as $r) {
    $valid_terms[$r['taxonomy']][(string)$r['term_id']] = $r['language_code'] ?: null;
}

$allowed_trids = [];
$front_id = (int)get_option('page_on_front');
if ($front_id > 0) {
    $ftr = $wpdb->get_var($wpdb->prepare("SELECT trid FROM {$wpdb->prefix}icl_translations WHERE element_id=%d AND element_type='post_page' LIMIT 1", $front_id));
    if ($ftr) $allowed_trids['post_page:' . (string)$ftr] = true;
}
foreach ($wpdb->get_results("
    SELECT t.trid FROM {$wpdb->posts} p
    INNER JOIN {$wpdb->prefix}icl_translations t ON t.element_id=p.ID AND t.element_type='post_elementor_library'
    WHERE p.post_type='elementor_library'
      AND (LOWER(p.post_name) LIKE '%combined-tours%' OR LOWER(p.post_name) LIKE '%multi-country%' OR LOWER(p.post_title) LIKE '%combined tours%' OR LOWER(p.post_title) LIKE '%multi-country%')
", ARRAY_A) as $cr) {
    if (!empty($cr['trid'])) $allowed_trids['post_elementor_library:' . (string)$cr['trid']] = true;
}

$docs = $wpdb->get_results("
    SELECT p.ID, p.post_type, p.post_title, p.post_name,
           t.language_code AS lang, t.trid AS trid,
           pm.meta_value AS edata
    FROM {$wpdb->posts} p
    INNER JOIN {$wpdb->postmeta} pm ON pm.post_id = p.ID AND pm.meta_key = '_elementor_data'
    LEFT JOIN {$wpdb->prefix}icl_translations t ON t.element_id=p.ID AND t.element_type=CONCAT('post_', p.post_type)
    WHERE p.post_type IN ('elementor_library', 'jet-engine', 'page')
      AND p.post_status = 'publish'
      AND (pm.meta_value LIKE '%tax_query_terms%' OR pm.meta_value LIKE '%mctda01%' OR pm.meta_value LIKE '%jet-ajax-search%' OR pm.meta_value LIKE '%service_visibility_key%' OR p.ID IN (41727, 41728, 44263, 56086, 41878))
", ARRAY_A);
$doc_items = [];
foreach ($docs as $d) {
    $ed = json_decode((string)$d['edata'], true);
    if (!is_array($ed)) continue;
    $tkey = 'post_' . $d['post_type'] . ':' . (string)($d['trid'] ?? '');
    $doc_items[] = [
        'ID' => (int)$d['ID'],
        'post_type' => (string)$d['post_type'],
        'post_title' => (string)$d['post_title'],
        'post_name' => (string)$d['post_name'],
        'lang' => $d['lang'] ?: null,
        'is_allowed_mctda01_family' => isset($allowed_trids[$tkey]),
        'elements' => $ed,
    ];
}

$filters = $wpdb->get_results("
    SELECT p.ID, p.post_title, p.post_status
    FROM {$wpdb->posts} p
    WHERE p.post_type = 'jet-smart-filters' AND p.post_status = 'publish'
", ARRAY_A);
foreach ($filters as &$f) {
    $fid = (int)$f['ID'];
    $f['_data_source'] = (string)get_post_meta($fid, '_data_source', true);
    $f['_source_taxonomy'] = (string)get_post_meta($fid, '_source_taxonomy', true);
    $f['_query_var'] = (string)get_post_meta($fid, '_query_var', true);
}
unset($f);

$mu_dir = rtrim(WP_CONTENT_DIR, '/') . '/mu-plugins';
$mu_files = [];
if (is_dir($mu_dir)) {
    foreach (glob($mu_dir . '/*.php') ?: [] as $mf) {
        $bn = basename($mf);
        if ($bn === 'mad4b-homepage-featured-policy.php') {
            $src = @file_get_contents($mf) ?: '';
            if (!preg_match('/\badd_(action|filter)\s*\(/i', $src)) continue;
        }
        $mu_files[] = $bn;
    }
}

$tour_rows = $wpdb->get_results("
    SELECT p.ID, tr.language_code AS lang, tr.trid AS trid
    FROM {$wpdb->posts} p
    LEFT JOIN {$wpdb->prefix}icl_translations tr
      ON tr.element_id = p.ID AND tr.element_type = 'post_tours-and-activities'
    WHERE p.post_type = 'tours-and-activities' AND p.post_status = 'publish'
", ARRAY_A);
$tour_ids = array_map(fn($r) => (int)$r['ID'], $tour_rows);
$broken_thumbs = [];
$media_file_checks = [];
$tour_media_records = [];
$wrong_host_records = [];
$site_host = strtolower((string)wp_parse_url(home_url('/'), PHP_URL_HOST));
$finfo = function_exists('finfo_open') ? @finfo_open(FILEINFO_MIME_TYPE) : false;
$six_keys = ['image_vertical', 'gallery', 'grid_image_1_middle_upper', 'grid_image_2', 'grid_image_3_middle_bottom', 'grid_image_4_'];
$file_cache = [];
foreach ($tour_rows as $tr_row) {
    $tid = (int)$tr_row['ID'];
    $att = (int)get_post_meta($tid, '_thumbnail_id', true);
    if ($att <= 0) {
        $broken_thumbs[] = ['post_id' => $tid, 'reason' => 'missing_thumbnail_id'];
    } else {
        $ap = get_post($att);
        $file = get_attached_file($att);
        if (!$ap || $ap->post_type !== 'attachment' || !$file || !is_file($file)) {
            $broken_thumbs[] = ['post_id' => $tid, 'attachment_id' => $att, 'reason' => 'missing_attachment_or_file'];
        } else {
            if (!isset($file_cache[$file])) {
                $perms = @fileperms($file);
                $wr = ($perms !== false) ? (($perms & 0x0004) !== 0) : true;
                $mime = '';
                $gi = @getimagesize($file);
                if (is_array($gi) && !empty($gi['mime'])) {
                    $mime = strtolower((string)$gi['mime']);
                } elseif ($finfo) {
                    $mime = strtolower((string)@finfo_file($finfo, $file));
                }
                $file_cache[$file] = ['mode' => $perms !== false ? ($perms & 0777) : null, 'world_readable' => $wr, 'detected_mime' => $mime];
            }
            $fc = $file_cache[$file];
            if (!$fc['world_readable'] || $fc['detected_mime'] === 'image/avif') {
                $media_file_checks[] = [
                    'post_id' => $tid, 'attachment_id' => $att, 'file' => $file, 'exists' => true,
                    'mode' => $fc['mode'], 'world_readable' => $fc['world_readable'], 'detected_mime' => $fc['detected_mime'],
                ];
            }
        }
    }
    $fields = [];
    foreach ($six_keys as $mk) {
        $val = get_post_meta($tid, $mk, true);
        $has_val = is_array($val) ? !empty($val) : (trim((string)$val) !== '' && trim((string)$val) !== '0');
        $fields[$mk] = $has_val;
        if ($has_val) {
            $raw_s = is_array($val) ? wp_json_encode($val) : (string)$val;
            if (stripos($raw_s, '/wp-content/uploads/') !== false && ($site_host === '' || stripos($raw_s, $site_host) === false)) {
                $wrong_host_records[] = ['post_id' => $tid, 'meta_key' => $mk, 'value' => $raw_s];
            }
        }
    }
    $tour_media_records[] = ['post_id' => $tid, 'lang' => $tr_row['lang'] ?: null, 'trid' => $tr_row['trid'] ?: null, 'fields' => $fields];
}
$term_media_records = [];
$term_rows = $wpdb->get_results("
    SELECT tt.term_id, tt.taxonomy, t.slug, tr.language_code AS lang
    FROM {$wpdb->term_taxonomy} tt
    INNER JOIN {$wpdb->terms} t ON t.term_id = tt.term_id
    LEFT JOIN {$wpdb->prefix}icl_translations tr
      ON tr.element_id = tt.term_taxonomy_id AND tr.element_type = CONCAT('tax_', tt.taxonomy)
    WHERE tt.taxonomy IN ('tour-types', 'destinations') AND tt.count > 0
", ARRAY_A);
foreach ($term_rows as $trow) {
    $term_id = (int)$trow['term_id'];
    $tax = (string)$trow['taxonomy'];
    $keys = ($tax === 'tour-types') ? ['tour_types_image'] : ['featured_image', 'thumbnail_id'];
    $tfields = [];
    foreach ($keys as $tk) {
        $tv = get_term_meta($term_id, $tk, true);
        $has_tv = is_array($tv) ? !empty($tv) : (trim((string)$tv) !== '' && trim((string)$tv) !== '0');
        $tfields[$tk] = $has_tv;
        if ($has_tv && is_string($tv) && stripos($tv, '/wp-content/uploads/') !== false && ($site_host === '' || stripos($tv, $site_host) === false)) {
            $wrong_host_records[] = ['term_id' => $term_id, 'meta_key' => $tk, 'value' => $tv];
        }
    }
    $term_media_records[] = ['term_id' => $term_id, 'taxonomy' => $tax, 'slug' => (string)$trow['slug'], 'lang' => $trow['lang'] ?: null, 'fields' => $tfields];
}
if ($finfo) { @finfo_close($finfo); }

$jq_table = $wpdb->prefix . 'jet_post_types';
$jq_rows = $wpdb->get_results("SELECT id, labels FROM {$jq_table} WHERE status='query'", ARRAY_A);
$jet_queries_map = [];
foreach ((array)$jq_rows as $qr) {
    $ql = @unserialize((string)$qr['labels']);
    $jet_queries_map[(string)$qr['id']] = is_array($ql) ? (string)($ql['name'] ?? '') : '';
}
$blog_terms_rows = $wpdb->get_results("SELECT t.term_id, t.slug FROM {$wpdb->terms} t INNER JOIN {$wpdb->term_taxonomy} tt ON tt.term_id=t.term_id WHERE tt.taxonomy='category'", ARRAY_A);
$blog_categories_map = [];
foreach ((array)$blog_terms_rows as $tr) {
    $blog_categories_map[(string)$tr['term_id']] = (string)$tr['slug'];
}
$ref_targets_rows = $wpdb->get_results("
    SELECT p.ID, p.post_title, p.post_status, p.post_type, tr.language_code AS lang, tr.trid
    FROM {$wpdb->posts} p
    LEFT JOIN {$wpdb->prefix}icl_translations tr ON tr.element_id=p.ID AND tr.element_type=CONCAT('post_', p.post_type)
    WHERE p.post_type IN ('jet-smart-filters','jet-engine','elementor_library')
", ARRAY_A);
$ref_targets_map = [];
foreach ((array)$ref_targets_rows as $rr) {
    $ref_targets_map[(string)$rr['ID']] = [
        'title' => (string)$rr['post_title'],
        'status' => (string)$rr['post_status'],
        'type' => (string)$rr['post_type'],
        'lang' => (string)($rr['lang'] ?? ''),
        'trid' => (string)($rr['trid'] ?? ''),
    ];
}
$collision_docs = $wpdb->get_results("
    SELECT p.ID, p.post_title, p.post_type, tr.language_code AS lang, pm.meta_value AS edata
    FROM {$wpdb->posts} p
    INNER JOIN {$wpdb->postmeta} pm ON pm.post_id=p.ID AND pm.meta_key='_elementor_data'
    LEFT JOIN {$wpdb->prefix}icl_translations tr ON tr.element_id=p.ID AND tr.element_type=CONCAT('post_', p.post_type)
    WHERE p.post_status='publish' AND p.post_type IN ('elementor_library','jet-engine','page')
      AND (pm.meta_value LIKE '%custom_query_id%' OR pm.meta_value LIKE '%query-has-items%' OR pm.meta_value LIKE '%jet-blog-smart-listing%' OR pm.meta_value LIKE '%\"filter_id\"%' OR pm.meta_value LIKE '%\"lisitng_id\"%')
", ARRAY_A);
$collision_doc_items = [];
foreach ((array)$collision_docs as $cd) {
    $ced = json_decode((string)$cd['edata'], true);
    if (!is_array($ced)) continue;
    $collision_doc_items[] = [
        'ID' => (int)$cd['ID'],
        'post_title' => (string)$cd['post_title'],
        'lang' => (string)($cd['lang'] ?? ''),
        'elements' => $ced,
    ];
}
echo 'RUNTIME_CONTRACTS_JSON=' . wp_json_encode([
    'valid_terms' => $valid_terms,
    'jet_queries_map' => $jet_queries_map,
    'blog_categories_map' => $blog_categories_map,
    'ref_targets_map' => $ref_targets_map,
    'collision_docs' => $collision_doc_items,
    'docs' => $doc_items,
    'filters' => $filters,
    'mu_files' => $mu_files,
    'published_tours_count' => count($tour_ids),
    'site_host' => $site_host,
    'broken_tour_thumbnails_count' => count($broken_thumbs),
    'broken_tour_thumbnails' => array_slice($broken_thumbs, 0, 20),
    'media_file_checks' => array_slice($media_file_checks, 0, 100),
    'wrong_host_records' => array_slice($wrong_host_records, 0, 100),
    'tour_media_records' => $tour_media_records,
    'term_media_records' => $term_media_records,
    'existing_taxonomies' => array_values(get_taxonomies([], 'names')),
    'service_activation' => get_option('service-activation', []),
    'tours_by_trid' => (function() use ($wpdb) {
        $pref = $wpdb->prefix;
        $rows = $wpdb->get_results("
            SELECT p.ID, p.post_title, t.trid, t.language_code, pm.meta_value AS thumb_id, am.meta_value AS attached_file
            FROM {$pref}posts p
            LEFT JOIN {$pref}icl_translations t ON t.element_id = p.ID AND t.element_type = 'post_tours-and-activities'
            LEFT JOIN {$pref}postmeta pm ON pm.post_id = p.ID AND pm.meta_key = '_thumbnail_id'
            LEFT JOIN {$pref}postmeta am ON am.post_id = pm.meta_value AND am.meta_key = '_wp_attached_file'
            WHERE p.post_type = 'tours-and-activities' AND p.post_status = 'publish'
            ORDER BY t.trid, p.ID
        ");
        $out = [];
        foreach ($rows as $r) {
            $k = $r->trid ? (string)$r->trid : ('single_' . $r->ID);
            if (!isset($out[$k]) || $r->language_code === 'en') {
                $out[$k] = ['post_id' => (int)$r->ID, 'title' => (string)$r->post_title, 'thumb_id' => (int)$r->thumb_id, 'attached_file' => (string)$r->attached_file];
            }
        }
        return $out;
    })(),
    'module342_state' => [
        'scope_342' => (class_exists('MAD4B_Archive_Hero_Price_V1') && MAD4B_Archive_Hero_Price_V1::scope()),
    ],
    'floating_bar_templates' => (function() use ($wpdb) {
        $ids = array_map('intval', $wpdb->get_col("
            SELECT ID FROM {$wpdb->posts}
            WHERE post_type = 'elementor_library' AND post_status = 'publish'
              AND (ID = 34607 OR post_title LIKE '%Plan Your Trip - Mobile for Archives%' OR post_title LIKE '%Pianifica il tuo viaggio - Mobile%')
        "));
        $out = [];
        foreach ($ids as $tid) {
            $d = json_decode((string)get_post_meta($tid, '_elementor_data', true), true);
            if (is_array($d)) $out[] = ['id' => $tid, 'nodes' => $d];
        }
        return $out;
    })(),
    'tb_audit_input' => (function() use ($wpdb) {
        $conds = get_option('elementor_pro_theme_builder_conditions', []);
        $roots = [];
        if (is_array($conds)) {
            foreach ($conds as $map) {
                if (!is_array($map)) continue;
                foreach (array_keys($map) as $tid) $roots[(int)$tid] = true;
            }
        }
        $rows = $wpdb->get_results("SELECT ID, post_type, post_status, post_title FROM {$wpdb->posts} WHERE post_type IN ('elementor_library','jet-engine') AND post_status = 'publish'");
        $tpls = [];
        $referenced_missing = [];
        foreach ($rows as $r) {
            $id = (int)$r->ID;
            $raw = (string)get_post_meta($id, '_elementor_data', true);
            $refs = [];
            if (preg_match_all('/\[elementor-template\s+id=\\?"?(\d+)\\?"?/', $raw, $m)) { foreach ($m[1] as $x) $refs[] = '[elementor-template id="' . $x . '"]'; }
            if (preg_match_all('/"popup"\s*:\s*"?(\d+)"?/', $raw, $m)) { foreach ($m[1] as $x) $refs[] = '"popup":"' . $x . '"'; }
            if (preg_match_all('/%22popup%22%3A%22(\d+)%22/', $raw, $m)) { foreach ($m[1] as $x) $refs[] = '"popup":"' . $x . '"'; }
            if (preg_match_all('/"(?:lisitng_id|listing_id|template_id)"\s*:\s*"?(\d+)"?/', $raw, $m)) { foreach ($m[1] as $x) $refs[] = '"template_id":"' . $x . '"'; }
            $tpls[(string)$id] = ['status' => 'publish', 'post_type' => (string)$r->post_type, 'title' => (string)$r->post_title, 'elementor_data' => implode(' ', array_unique($refs))];
        }
        return ['roots' => array_keys($roots), 'templates' => $tpls];
    })(),
    'additional_css' => (string)wp_get_custom_css(),
    'feature009' => (function() {
        $f9_dir = rtrim(WP_CONTENT_DIR, '/') . '/mu-plugins/assets/feature009-mobile-filters';
        $f9_css = $f9_dir . '/mad4b-feature009-mobile-filters.css';
        $f9_js  = $f9_dir . '/mad4b-feature009-mobile-filters.js';
        $f9_php = rtrim(WP_CONTENT_DIR, '/') . '/plugins/mad4b-platform/modules/presentation/mu-batch/mad4b-feature009-mobile-filters.php';
        $php_src = is_readable($f9_php) ? (string)@file_get_contents($f9_php) : '';
        return [
            'php_exists' => is_readable($f9_php),
            'php_sha256' => is_readable($f9_php) ? (string)hash_file('sha256', $f9_php) : '',
            'has_native_popup_suppression' => ($php_src !== '' && strpos($php_src, 'mad4b_feature009_archive_uses_native_popup') !== false),
            'css_exists' => is_readable($f9_css),
            'css_sha256' => is_readable($f9_css) ? (string)hash_file('sha256', $f9_css) : '',
            'js_exists' => is_readable($f9_js),
            'js_sha256' => is_readable($f9_js) ? (string)hash_file('sha256', $f9_js) : '',
        ];
    })(),
], JSON_UNESCAPED_UNICODE);
"""
    results: dict[str, Any] = {}
    all_ok = True
    for site in sites:
        if site.transport == "http_only":
            results[site.key] = {"skipped": "http_only_no_wp_transport", "ok": True}
            continue
        p = run_wp_php(site, php, timeout=90)
        if p.returncode != 0 or "RUNTIME_CONTRACTS_JSON=" not in p.stdout:
            all_ok = False
            results[site.key] = {"ok": False, "error": (p.stderr or p.stdout)[-400:]}
            continue
        raw = json.loads(p.stdout.split("RUNTIME_CONTRACTS_JSON=", 1)[1].splitlines()[0])
        valid_terms_by_tax: dict[str, dict[int, str | None]] = {
            tax: {int(tid): lg for tid, lg in tmap.items()}
            for tax, tmap in (raw.get("valid_terms") or {}).items()
            if isinstance(tmap, dict)
        }
        tax_drifts = []
        mctda01_leaks = []
        for doc in raw.get("docs") or []:
            td = audit_tax_query_terms_contract(doc["elements"], valid_terms_by_tax, doc_lang=doc.get("lang"))
            for item in td:
                tax_drifts.append({"post_id": doc["ID"], "title": doc["post_title"], **item})
            ml = audit_multi_country_visibility_scope(
                doc["elements"],
                doc_title=doc.get("post_title", ""),
                doc_slug=doc.get("post_name", ""),
                doc_post_type=doc.get("post_type", "elementor_library"),
                is_allowed_family=bool(doc.get("is_allowed_mctda01_family", False)),
            )
            for item in ml:
                mctda01_leaks.append({"post_id": doc["ID"], **item})
        existing_taxes = {str(x) for x in (raw.get("existing_taxonomies") or [])}
        sa_opt = raw.get("service_activation") if isinstance(raw.get("service_activation"), dict) else {}
        search_tax_drifts = []
        search_box_drifts = []
        svk_drifts = []
        for doc in raw.get("docs") or []:
            for item in audit_search_taxonomy_sources(doc["elements"], existing_taxes):
                search_tax_drifts.append({"post_id": doc["ID"], "title": doc["post_title"], **item})
            if int(doc["ID"]) in (41728, 44263, 56086):
                for item in audit_search_box_modern_contract(doc["elements"]):
                    search_box_drifts.append({"post_id": doc["ID"], "title": doc["post_title"], **item})
            req_keys = {"f976ec7": "tours"} if int(doc["ID"]) == 41878 else None
            for item in audit_service_visibility_policy_contract(doc["elements"], sa_opt, required_element_keys=req_keys):
                svk_drifts.append({"post_id": doc["ID"], "title": doc["post_title"], **item})
        has_search_surface_css = audit_additional_css_search_surface(str(raw.get("additional_css") or ""))
        feature009_drifts = audit_feature009_mobile_filters_contract(raw.get("feature009") or {})
        jsf_drifts = audit_jsf_destination_query_vars(raw.get("filters") or [])
        mu_issues = audit_mu_plugin_conflicts(raw.get("mu_files") or [])
        broken_thumbs_count = int(raw.get("broken_tour_thumbnails_count") or 0)
        media_pm_drifts = audit_media_permissions_and_mime_contract(raw.get("media_file_checks") or [])
        media_perms_drifts = [d for d in media_pm_drifts if d.get("issue") == "unreadable_permissions_403_risk"]
        media_mime_drifts = [d for d in media_pm_drifts if d.get("issue") == "mime_extension_mismatch"]
        wrong_host_drifts = audit_cross_site_media_urls(
            raw.get("wrong_host_records") or [],
            expected_host=str(raw.get("site_host") or site.domain),
        )
        six_and_term = audit_tour_six_field_and_term_media_contract(
            raw.get("tour_media_records") or [],
            raw.get("term_media_records") or [],
        )
        dup_thumbs = audit_duplicate_tour_thumbnails_contract(raw.get("tours_by_trid") or {})
        fb_mod342 = audit_archive_floating_bar_and_module342_contract(
            raw.get("module342_state") or {},
            raw.get("floating_bar_templates") or [],
        )
        tb_in = raw.get("tb_audit_input") or {}
        tb_tpls_int = {int(k): v for k, v in (tb_in.get("templates") or {}).items()}
        deep_tb = audit_deep_theme_builder_dependency_tree(tb_tpls_int, list(tb_in.get("roots") or []))
        q_map = raw.get("jet_queries_map") or {}
        bc_map = raw.get("blog_categories_map") or {}
        rt_map = raw.get("ref_targets_map") or {}
        q_coll_drifts: list[dict[str, Any]] = []
        bc_drifts: list[dict[str, Any]] = []
        fl_drifts: list[dict[str, Any]] = []
        for cdoc in raw.get("collision_docs") or []:
            cels = cdoc.get("elements") or []
            cid = cdoc.get("ID")
            clang = cdoc.get("lang")
            qr = audit_jet_query_semantic_collisions(cels, q_map, template_id=cid)
            q_coll_drifts.extend(qr.get("issues") or [])
            br = audit_blog_category_ids_slug_parity(cels, bc_map, template_id=cid)
            bc_drifts.extend(br.get("issues") or [])
            fr = audit_filter_and_listing_reference_collisions(cels, rt_map, doc_lang=clang, template_id=cid)
            fl_drifts.extend(fr.get("issues") or [])
        site_ok = (
            len(tax_drifts) == 0
            and len(mctda01_leaks) == 0
            and len(jsf_drifts) == 0
            and len(mu_issues) == 0
            and broken_thumbs_count == 0
            and len(media_perms_drifts) == 0
            and len(media_mime_drifts) == 0
            and len(wrong_host_drifts) == 0
            and int(six_and_term["tour_missing_count"]) == 0
            and len(search_tax_drifts) == 0
            and len(search_box_drifts) == 0
            and len(svk_drifts) == 0
            and len(feature009_drifts) == 0
            and int(dup_thumbs["duplicate_thumb_groups_count"]) == 0
            and int(dup_thumbs["duplicate_base_groups_count"]) == 0
            and int(deep_tb["broken_refs_count"]) == 0
            and int(fb_mod342["issues_count"]) == 0
            and len(q_coll_drifts) == 0
            and len(bc_drifts) == 0
            and len(fl_drifts) == 0
        )
        if not site_ok:
            all_ok = False
        results[site.key] = {
            "domain": site.domain,
            "ok": site_ok,
            "tax_query_drifts_count": len(tax_drifts),
            "tax_query_drifts": tax_drifts[:20],
            "mctda01_leaks_count": len(mctda01_leaks),
            "mctda01_leaks": mctda01_leaks[:20],
            "jsf_query_var_drifts_count": len(jsf_drifts),
            "jsf_query_var_drifts": jsf_drifts[:20],
            "mu_plugin_issues_count": len(mu_issues),
            "mu_plugin_issues": mu_issues,
            "published_tours_count": int(raw.get("published_tours_count") or 0),
            "broken_tour_thumbnails_count": broken_thumbs_count,
            "broken_tour_thumbnails": raw.get("broken_tour_thumbnails") or [],
            "search_tax_drifts_count": len(search_tax_drifts),
            "search_tax_drifts": search_tax_drifts[:20],
            "search_box_drifts_count": len(search_box_drifts),
            "search_box_drifts": search_box_drifts[:20],
            "service_visibility_drifts_count": len(svk_drifts),
            "service_visibility_drifts": svk_drifts[:20],
            "has_search_surface_css_overlay": has_search_surface_css,
            "feature009_drifts_count": len(feature009_drifts),
            "feature009_drifts": feature009_drifts,
            "media_permissions_drifts_count": len(media_perms_drifts),
            "media_permissions_drifts": media_perms_drifts[:20],
            "media_mime_drifts_count": len(media_mime_drifts),
            "media_mime_drifts": media_mime_drifts[:20],
            "wrong_host_media_drifts_count": len(wrong_host_drifts),
            "wrong_host_media_drifts": wrong_host_drifts[:20],
            "tour_six_field_missing_count": int(six_and_term["tour_missing_count"]),
            "tour_six_field_missing": six_and_term["tour_missing"][:20],
            "term_media_missing_count": int(six_and_term["term_missing_count"]),
            "term_media_missing": six_and_term["term_missing"][:20],
            "duplicate_tour_thumbnails_count": int(dup_thumbs["duplicate_thumb_groups_count"]) + int(dup_thumbs["duplicate_base_groups_count"]),
            "duplicate_tour_thumbnails": list((dup_thumbs.get("duplicate_thumb_groups") or {}).values())[:10],
            "deep_tb_broken_refs_count": int(deep_tb["broken_refs_count"]),
            "deep_tb_broken_refs": (deep_tb.get("broken_refs") or [])[:20],
            "floating_bar_mod342_drifts_count": int(fb_mod342["issues_count"]),
            "floating_bar_mod342_drifts": (fb_mod342.get("issues") or [])[:20],
            "query_collision_drifts_count": len(q_coll_drifts),
            "query_collision_drifts": q_coll_drifts[:20],
            "blog_category_drifts_count": len(bc_drifts),
            "blog_category_drifts": bc_drifts[:20],
            "filter_listing_drifts_count": len(fl_drifts),
            "filter_listing_drifts": fl_drifts[:20],
        }
    return {"ok": all_ok, "sites": results}

def dispatch_control_plane_notifications(
    report: dict[str, Any],
    central_site: FleetSite | None,
) -> dict[str, Any]:
    """Deliver deduplicated fleet health & media drift notifications to MAD4B Control Plane MCP plugin via WP-CLI."""
    notifications = build_reconciliation_notifications(report)
    payload = {
        "contract": "mad4b.control_plane.notification_batch.v1",
        "source": "reconciliation-runtime-v1",
        "observed_at": report.get("timestamp_utc", ""),
        "sites_evaluated": report.get("sites_evaluated", []),
        "overall_ok": bool(report.get("ok", False)),
        "notifications": notifications,
    }
    if central_site is None or central_site.transport != "docker" or not central_site.container:
        return {"delivered": False, "reason": "central_docker_site_unavailable", "count": len(notifications)}
    cp = subprocess.run(
        ["docker", "exec", "-i", central_site.container, "wp", f"--path={central_site.wp_root}",
         "--allow-root", "mad4b-notify", "ingest", "--stdin"],
        input=json.dumps(payload, ensure_ascii=False),
        text=True, capture_output=True, timeout=45,
    )
    if cp.returncode != 0:
        return {
            "delivered": False,
            "count": len(notifications),
            "rc": cp.returncode,
            "stderr": (cp.stderr or cp.stdout)[-300:],
        }
    try:
        resp = json.loads(cp.stdout.strip().splitlines()[-1])
    except Exception:
        resp = {"raw": cp.stdout.strip()[-200:]}
    return {"delivered": True, "count": len(notifications), "response": resp}


def main(argv: list[str] | None = None) -> int:
    parser = argparse.ArgumentParser(description="MAD4B Dynamic Fleet Health & Automation Suite")
    parser.add_argument("--list-sites", action="store_true", help="List all dynamically registered sites")
    parser.add_argument("--register-site", help="Register/update a site key dynamically in fleet_sites_registry.json")
    parser.add_argument("--remove-site", help="Remove a site key from fleet_sites_registry.json")
    parser.add_argument("--origin", help="Site base URL (e.g. https://tourism.almallahgroup-mg.com)")
    parser.add_argument("--transport", choices=["http_only", "docker", "ssh"], default="http_only")
    parser.add_argument("--role", choices=["tenant", "central"], default="tenant")
    parser.add_argument("--langs", help="Comma-separated languages (default: en,ar,de,es,fr,it)")
    parser.add_argument("--container", default="")
    parser.add_argument("--ssh-host", default="")
    parser.add_argument("--ssh-port", type=int, default=65002)
    parser.add_argument("--ssh-user", default="")
    parser.add_argument("--ssh-key", default="")
    parser.add_argument("--known-hosts", default="")
    parser.add_argument("--wp-root", default="/var/www/html")
    parser.add_argument("--auto-discover-docker", action="store_true", help="Discover running WP docker containers")
    parser.add_argument("--site", action="append", default=[], help="Limit run to specific registered site key(s)")
    parser.add_argument("--integrity-gate", action="store_true", help="Run Elementor integrity & BP gate")
    parser.add_argument("--runtime-contracts", action="store_true", help="Run deep tax_query, mctda01, JSF, MU-plugin & tour thumbnail contracts")
    parser.add_argument("--smoke", action="store_true", help="Run HTTP smoke checks across registered sites")
    parser.add_argument("--wpml-parity", action="store_true", help="Report WPML 6-language completeness")
    parser.add_argument("--sync-media", help="Registered target site key to sync missing Central media to")
    parser.add_argument("--prune-backups", action="store_true", help="Check/prune old .bak.* files and backup dirs")
    parser.add_argument("--keep-last", type=int, default=10)
    parser.add_argument("--apply", action="store_true", help="Actually execute sync/prune/register mutations")
    parser.add_argument("--write-status", action="store_true", help="Write JSON report & log line to /var/log/mad4b-fleet-health*")
    parser.add_argument("--notify-control-plane", action="store_true", help="Deliver structured drift notifications to MAD4B Control Plane MCP plugin")
    args = parser.parse_args(argv)

    if args.register_site:
        if not args.origin:
            parser.error("--origin is required with --register-site")
        langs = [x.strip() for x in args.langs.split(",") if x.strip()] if args.langs else None
        site = upsert_fleet_site(
            args.register_site,
            args.origin,
            transport=args.transport,
            role=args.role,
            langs=langs,
            container=args.container,
            ssh_host=args.ssh_host,
            ssh_port=args.ssh_port,
            ssh_user=args.ssh_user,
            ssh_key=args.ssh_key,
            known_hosts=args.known_hosts,
            wp_root=args.wp_root,
        )
        print(json.dumps({"registered": asdict(site), "registry": str(REGISTRY_PATH)}, indent=2, ensure_ascii=False))
        return 0

    if args.remove_site:
        removed = remove_fleet_site(args.remove_site)
        print(json.dumps({"removed": removed, "key": args.remove_site, "registry": str(REGISTRY_PATH)}, indent=2))
        return 0 if removed else 1

    if args.list_sites:
        all_sites = load_fleet_sites(include_disabled=True)
        print(json.dumps({"registry": str(REGISTRY_PATH), "sites": [asdict(s) for s in all_sites.values()]}, indent=2, ensure_ascii=False))
        return 0

    if args.auto_discover_docker:
        discovered = discover_docker_wp_sites()
        print(json.dumps({"discovered_docker_wp": discovered}, indent=2, ensure_ascii=False))
        return 0

    fleet_map = load_fleet_sites()
    sites = [fleet_map[k] for k in args.site if k in fleet_map] if args.site else list(fleet_map.values())
    central_site = next((s for s in fleet_map.values() if s.role == "central"), fleet_map.get("central"))

    report: dict[str, Any] = {
        "timestamp_utc": dt.datetime.now(dt.timezone.utc).isoformat(),
        "registry": str(REGISTRY_PATH),
        "sites_evaluated": [s.key for s in sites],
        "ok": True,
    }

    if args.integrity_gate:
        ig = run_four_site_elementor_integrity_gate()
        report["integrity_gate"] = ig
        if not ig.get("ok"):
            report["ok"] = False

    if args.runtime_contracts:
        rc = audit_runtime_contracts(sites)
        report["runtime_contracts"] = rc
        if not rc.get("ok"):
            report["ok"] = False

    if args.smoke:
        sm = run_http_smoke_check(sites)
        report["http_smoke"] = sm
        if not sm.get("ok"):
            report["ok"] = False
        try:
            import urllib.request as _ur
            empty_grids: dict[str, Any] = {}
            for _s in sites:
                _url = getattr(_s, "base_url", None) or getattr(_s, "url", None)
                if not _url:
                    continue
                try:
                    _req = _ur.Request(_url.rstrip("/") + "/", headers={"User-Agent": "Mad4bHealthSuite/1.0"})
                    with _ur.urlopen(_req, timeout=15) as _resp:
                        _html = _resp.read().decode("utf-8", errors="ignore")
                    _eg = audit_live_home_empty_grids(_html, section_ids=("f7aad8",))
                    empty_grids[getattr(_s, "name", _url)] = _eg
                    if not _eg.get("ok"):
                        report["ok"] = False
                except Exception as _exc:
                    empty_grids[getattr(_s, "name", _url)] = {"ok": False, "error": str(_exc)}
            report["live_home_empty_grids"] = empty_grids
        except Exception as _outer:
            report["live_home_empty_grids"] = {"error": str(_outer)}

    if args.wpml_parity:
        report["wpml_parity"] = audit_wpml_six_lang_parity(sites)

    if args.sync_media:
        if args.sync_media not in fleet_map or central_site is None:
            report["ok"] = False
            report["media_sync"] = {"error": f"UNKNOWN_SITE:{args.sync_media}"}
        else:
            report["media_sync"] = sync_missing_media_from_central(fleet_map[args.sync_media], central_site, apply=args.apply)

    if args.prune_backups:
        report["backup_retention"] = plan_backup_retention(keep_last=args.keep_last, apply=args.apply)

    if args.notify_control_plane:
        report["control_plane_notifications"] = dispatch_control_plane_notifications(report, central_site)

    if args.write_status:
        STATUS_JSON_PATH.write_text(json.dumps(report, indent=2, ensure_ascii=False))
        status_word = "OK" if report["ok"] else "ALERT"
        with ALERT_LOG_PATH.open("a") as lf:
            lf.write(f"{report['timestamp_utc']} {status_word} sites={','.join(report['sites_evaluated'])} ig={report.get('integrity_gate',{}).get('ok')} rc={report.get('runtime_contracts',{}).get('ok')} smoke={report.get('http_smoke',{}).get('ok')}\n")

    print(json.dumps(report, indent=2, ensure_ascii=False))
    return 0 if report["ok"] else 2


if __name__ == "__main__":
    sys.exit(main())
