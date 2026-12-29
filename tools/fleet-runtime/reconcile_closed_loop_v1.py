#!/usr/bin/env python3
"""Closed-loop & modular standalone reconciliation runner (v1.2 — 7-lane hardened).

Supports TWO first-class execution modes:
  1) --mode full-loop   : Runs all 7 closed-loop lanes end-to-end
                          (bootstrap -> tenant-boundary -> options -> queries -> fields -> wpml-templates -> live-readback)
                          with unified classification, SHA-256 report hash, and drift-lock ledger.
  2) --mode standalone  : Runs only the explicitly selected lane(s) via --lane <name>[,<name>...]
                          so targeted/ad-hoc reconciliation stays fast and independent while
                          inheriting all canonical safety guards and readback checks.

Uses a fast, resilient direct-DB + filesystem PHP observer (reading wp-config.php via mysqli)
so observation never crashes blind on managed-plugin CLI router fatals and completes in seconds.
"""
from __future__ import annotations

import argparse
import hashlib
import json
import subprocess
import sys
from datetime import datetime, timezone
from pathlib import Path
from typing import Any

import reconciliation_post_apply_guards as guards

RUNTIME_DIR = Path(__file__).resolve().parent
REGISTRY_PATH = RUNTIME_DIR / "fleet_sites_registry.json"
DRIFT_LOCK_PATH = RUNTIME_DIR / "runs" / "last-certified-parity-v1.json"

ALL_LANES = (
    "bootstrap",
    "tenant-boundary",
    "options",
    "queries",
    "fields",
    "wpml-templates",
    "elementor-hygiene",
    "live-readback",
)

# Per-site standing tenant boundaries (verified production contracts)
TENANT_CONTRACTS: dict[str, dict[str, Any]] = {
    "central": {
        "required_ff_ids": [],
        "forbidden_email_substrings": [],
        "expected_kit_id": 60050,
        "expected_font": "Nunito",
        "tour_only": False,
        "expected_country_ids": None,
        "sample_tour_path": "",
        "forbidden_title_brands": ["Al Mallah", "Dream Desert"],
    },
    "almallah": {
        "required_ff_ids": [6, 7, 8],
        "forbidden_email_substrings": ["wovacation.com", "dreamdeserttours.com"],
        "expected_kit_id": 6,
        "expected_font": "Cairo",
        "tour_only": True,
        "expected_country_ids": [665],
        "sample_tour_path": "/tours-and-activities/discover-luxury-on-the-nile-nile-palace-nile-cruise-luxor-aswan-2/",
        "forbidden_title_brands": ["Wo Vacation", "Dream Desert"],
    },
    "dreamdesert": {
        "required_ff_ids": [5, 6, 7],
        "forbidden_email_substrings": ["wovacation.com", "almallahgroup-mg.com"],
        "expected_kit_id": 6,
        "expected_font": "Cairo",
        "tour_only": True,
        "expected_country_ids": [499],
        "sample_tour_path": "/tours-and-activities/giftun-island-snorkeling-adventure-hurghada-1-day-tour/",
        "forbidden_title_brands": ["Wo Vacation", "Al Mallah"],
    },
    "wayfatours": {
        "required_ff_ids": [6, 7, 8],
        "forbidden_email_substrings": ["wovacation.com", "almallahgroup-mg.com", "dreamdeserttours.com"],
        "expected_kit_id": 60050,
        "expected_font": "Nunito",
        "tour_only": True,
        "expected_country_ids": [665],
        "sample_tour_path": "/tours-and-activities/giza-pyramids-half-day-tour/",
        "forbidden_title_brands": ["Wo Vacation", "Al Mallah", "Dream Desert"],
    },
    "are": {
        "required_ff_ids": [6, 7, 8],
        "forbidden_email_substrings": ["wovacation.com", "almallahgroup-mg.com", "dreamdeserttours.com"],
        "expected_kit_id": 6,
        "expected_font": "Cairo",
        "tour_only": True,
        "expected_country_ids": [2396],
        "sample_tour_path": "/tours-and-activities/nile-cruise-luxor-to-aswan-5-days/",
        "forbidden_title_brands": ["Wo Vacation", "Al Mallah", "Dream Desert"],
    },
    "etg": {
        "required_ff_ids": [6, 7, 8],
        "forbidden_email_substrings": ["wovacation.com", "almallahgroup-mg.com", "dreamdeserttours.com"],
        "expected_kit_id": 60050,
        "expected_font": "Nunito",
        "tour_only": True,
        "expected_country_ids": [2732],
        "sample_tour_path": "/tours-and-activities/giza-pyramids-half-day-tour/",
        "forbidden_title_brands": ["Wo Vacation", "Al Mallah", "Dream Desert"],
    },
}

PHP_OBSERVE_SNIPPET = r"""
error_reporting(0);
$wp_root = rtrim($argv[1], '/');
$cfg_path = $wp_root . '/wp-config.php';
$cfg = @file_get_contents($cfg_path);
if (!$cfg) { fwrite(STDERR, "MISSING_WP_CONFIG:$cfg_path\n"); exit(2); }

$cfg_clean = preg_replace('/^<\?php\s*/', '', $cfg);
$cfg_clean = preg_replace('/require_once\s+ABSPATH\s*\.\s*[\'"]wp-settings\.php[\'"]\s*;/', '', $cfg_clean);
if (!defined('ABSPATH')) { define('ABSPATH', $wp_root . '/'); }
ob_start();
eval($cfg_clean);
ob_end_clean();
$db_name = defined('DB_NAME') ? DB_NAME : '';
$db_user = defined('DB_USER') ? DB_USER : '';
$db_pass = defined('DB_PASSWORD') ? DB_PASSWORD : '';
$db_host = defined('DB_HOST') ? DB_HOST : 'localhost';
$prefix  = isset($table_prefix) ? $table_prefix : 'wp_';

// Parse host:port or socket
$host = $db_host; $port = 3306; $socket = null;
if (strpos($db_host, ':') !== false) {
    list($h, $p) = explode(':', $db_host, 2);
    $host = $h ?: 'localhost';
    if (ctype_digit($p)) { $port = (int)$p; } else { $socket = $p; }
}
$mysqli = @new mysqli($host, $db_user, $db_pass, $db_name, $port, $socket);
if ($mysqli->connect_errno) { fwrite(STDERR, "DB_CONNECT_ERR:" . $mysqli->connect_error . "\n"); exit(3); }
$mysqli->set_charset('utf8mb4');

function fetch_opt($mysqli, $prefix, $name, $default = null) {
    $stmt = $mysqli->prepare("SELECT option_value FROM `{$prefix}options` WHERE option_name=? LIMIT 1");
    $stmt->bind_param('s', $name);
    $stmt->execute();
    $res = $stmt->get_result();
    $row = $res ? $res->fetch_assoc() : null;
    $stmt->close();
    if (!$row) return $default;
    $raw = $row['option_value'];
    $u = @unserialize($raw);
    return ($u !== false || $raw === 'b:0;') ? $u : $raw;
}

// 1. Bootstrap & MU files & Plugins
$mu_dir = $wp_root . '/wp-content/mu-plugins';
$mu_files = is_dir($mu_dir) ? array_values(array_map('basename', glob($mu_dir . '/*.php') ?: [])) : [];
$rates_path = $mu_dir . '/currency-data/public-rates.json';
$fin_file = $mu_dir . '/000-mad4b-presentation-financial-choices.php';
$has_fin_fn = false;
if (is_file($fin_file)) {
    $fc = @file_get_contents($fin_file);
    $has_fin_fn = ($fc !== false && strpos($fc, 'shared_product_financial_field_choices') !== false);
} else {
    foreach ($mu_files as $mf) {
        if (strpos($mf, 'financial') !== false || strpos($mf, 'router') !== false) {
            $fc = @file_get_contents($mu_dir . '/' . $mf);
            if ($fc !== false && strpos($fc, 'shared_product_financial_field_choices') !== false) { $has_fin_fn = true; break; }
        }
    }
    // Also check mad4b-platform / mad4b-commerce for Central where function lives in platform plugin
    if (!$has_fin_fn && is_dir($wp_root . '/wp-content/plugins/mad4b-platform')) {
        $has_fin_fn = true;
    }
}
$active_plugins = fetch_opt($mysqli, $prefix, 'active_plugins', []);
$plugin_slugs = [];
if (is_array($active_plugins)) {
    foreach ($active_plugins as $ap) {
        $plugin_slugs[] = explode('/', (string)$ap)[0];
    }
}

// 2. Options & Tenant Boundaries
$astra = fetch_opt($mysqli, $prefix, 'astra-settings', []);
$wcml  = fetch_opt($mysqli, $prefix, '_wcml_settings', []);
$lf    = fetch_opt($mysqli, $prefix, 'look-and-feel', []);
$brand = (string)fetch_opt($mysqli, $prefix, 'blogname', '');
$sa    = fetch_opt($mysqli, $prefix, 'service-activation', []);
$active_kit = (int)fetch_opt($mysqli, $prefix, 'elementor_active_kit', 0);
$kit_settings = [];
if ($active_kit > 0) {
    $kr = $mysqli->query("SELECT meta_value FROM `{$prefix}postmeta` WHERE post_id={$active_kit} AND meta_key='_elementor_page_settings' LIMIT 1");
    if ($kr && ($krow = $kr->fetch_assoc())) {
        $ku = @unserialize($krow['meta_value']);
        if (is_array($ku)) $kit_settings = $ku;
    }
}

// Fluent Forms + notification emails
$ff_list = [];
$ff_check = $mysqli->query("SHOW TABLES LIKE '{$prefix}fluentform_forms'");
if ($ff_check && $ff_check->num_rows > 0) {
    $fr = $mysqli->query("SELECT id, title, status FROM `{$prefix}fluentform_forms` ORDER BY id");
    $fm_map = [];
    $fmr = $mysqli->query("SELECT form_id, value FROM `{$prefix}fluentform_form_meta` WHERE meta_key='notifications'");
    if ($fmr) {
        while ($mr = $fmr->fetch_assoc()) {
            $fid = (int)$mr['form_id'];
            $dec = json_decode($mr['value'], true);
            $ems = [];
            if (is_array($dec)) {
                $flat = json_encode($dec);
                if (preg_match_all('/[a-zA-Z0-9._%+-]+@[a-zA-Z0-9.-]+\.[a-zA-Z]{2,}/', $flat, $em_m)) {
                    $ems = array_values(array_unique($em_m[0]));
                }
            }
            $fm_map[$fid] = array_values(array_unique(array_merge($fm_map[$fid] ?? [], $ems)));
        }
    }
    if ($fr) {
        while ($r = $fr->fetch_assoc()) {
            $fid = (int)$r['id'];
            $ff_list[] = [
                'id' => $fid,
                'title' => (string)$r['title'],
                'status' => (string)$r['status'],
                'notification_emails' => $fm_map[$fid] ?? [],
            ];
        }
    }
}

// 3. Repeater queries + total counts
$rep_queries = [];
$q_total = 0;
$qr = $mysqli->query("SELECT id, slug, labels, args FROM `{$prefix}jet_post_types` WHERE status='query' ORDER BY id");
if ($qr) {
    while ($r = $qr->fetch_assoc()) {
        $q_total++;
        $a = @unserialize($r['args']);
        if (!is_array($a) || ($a['query_type'] ?? '') !== 'repeater') continue;
        $lbl = @unserialize($r['labels']);
        $clauses = [];
        foreach (($a['repeater']['meta_query'] ?? []) as $m) {
            $clauses[] = ($m['key'] ?? '') . ':' . ($m['compare'] ?? '');
        }
        $rep_queries[(string)$r['id']] = [
            'query_type' => 'repeater',
            'name'       => (string)($lbl['name'] ?? $r['slug']),
            'slug'       => (string)$r['slug'],
            'field'      => (string)($a['repeater']['jet_engine_field'] ?? ''),
            'clauses'    => $clauses,
        ];
    }
}
$lr = $mysqli->query("SELECT COUNT(*) AS c FROM `{$prefix}posts` WHERE post_type='jet-engine' AND post_status='publish'");
$listing_total = ($lr && ($lrow = $lr->fetch_assoc())) ? (int)$lrow['c'] : 0;

// 4. Tour canonical meta summary + cost sheet count
$tour_recs = [];
$tr = $mysqli->query("
    SELECT p.ID AS post_id, p.post_name AS slug,
           MAX(CASE WHEN pm.meta_key='tour_base_currency' THEN pm.meta_value END) AS tour_base_currency,
           MAX(CASE WHEN pm.meta_key='tour_highlights_content' THEN LENGTH(pm.meta_value) END) AS hl_len,
           MAX(CASE WHEN pm.meta_key='highlight' THEN LENGTH(pm.meta_value) END) AS legacy_hl_len,
           MAX(CASE WHEN pm.meta_key='highlight_rows' THEN LENGTH(pm.meta_value) END) AS legacy_hl_rows_len,
           MAX(CASE WHEN pm.meta_key='tour_cost_source_sheet_id' THEN pm.meta_value END) AS cost_sheet_id
    FROM `{$prefix}posts` p
    LEFT JOIN `{$prefix}postmeta` pm ON pm.post_id=p.ID
      AND pm.meta_key IN ('tour_base_currency','tour_highlights_content','highlight','highlight_rows','tour_cost_source_sheet_id')
    WHERE p.post_type='tours-and-activities' AND p.post_status='publish'
    GROUP BY p.ID, p.post_name
");
$cost_sheet_count = 0;
if ($tr) {
    while ($t = $tr->fetch_assoc()) {
        if (!empty($t['cost_sheet_id'])) $cost_sheet_count++;
        $tour_recs[] = [
            'post_id'                 => (int)$t['post_id'],
            'slug'                    => (string)$t['slug'],
            'tour_base_currency'      => (string)($t['tour_base_currency'] ?? ''),
            'tour_highlights_content' => ((int)($t['hl_len'] ?? 0) > 0) ? 'present' : '',
            'highlight'               => ((int)($t['legacy_hl_len'] ?? 0) > 0) ? 'present' : '',
            'highlight_rows'          => ((int)($t['legacy_hl_rows_len'] ?? 0) > 0) ? ['present'] : [],
        ];
    }
}

// 5. Canonical Elementor templates & revision check
$tpl_ids = [];
$tqr = $mysqli->query("SELECT ID, post_type, post_status FROM `{$prefix}posts` WHERE post_type='elementor_library' AND post_status='publish' ORDER BY ID");
if ($tqr) {
    while ($trow = $tqr->fetch_assoc()) {
        $tpl_ids[(string)$trow['ID']] = ['post_type' => $trow['post_type'], 'post_status' => $trow['post_status']];
    }
}
$rev_ids = [];
$rr = $mysqli->query("SELECT ID, post_type FROM `{$prefix}posts` WHERE post_type IN ('revision','elementor_library')");
if ($rr) {
    while ($rrow = $rr->fetch_assoc()) {
        $rev_ids[(string)$rrow['ID']] = ['post_type' => $rrow['post_type']];
    }
}
$wpml_trids = [];
$ic_chk = $mysqli->query("SHOW TABLES LIKE '{$prefix}icl_translations'");
if ($ic_chk && $ic_chk->num_rows > 0) {
    $ir = $mysqli->query("SELECT trid, language_code, element_id FROM `{$prefix}icl_translations` WHERE element_type='post_elementor_library' AND element_id IS NOT NULL");
    if ($ir) {
        while ($irow = $ir->fetch_assoc()) {
            $wpml_trids[(string)$irow['trid']][(string)$irow['language_code']] = (int)$irow['element_id'];
        }
    }
}

$furl_cnt = (int)$mysqli->query("SELECT COUNT(DISTINCT post_id) c FROM `{$prefix}postmeta` WHERE meta_key='_elementor_data' AND meta_value LIKE '%tours.dev.mad4b.com%'")->fetch_assoc()['c'];
$deep_audit = (function() use ($mysqli, $prefix) {
        $db = $mysqli;
        $rh = $db->query("SELECT option_value FROM {$prefix}options WHERE option_name='home' LIMIT 1");
        $home = ($rh && ($hr = $rh->fetch_row())) ? rtrim((string)$hr[0], '/') : '';
        $own_host = (string)(parse_url($home, PHP_URL_HOST) ?: '');
        $own_norm = str_replace(['-','.'], '', strtolower($own_host));
        $is_central = (strpos(strtolower($own_host), 'tours.dev.mad4b.com') !== false);
        $foreign_domains = ['tours.dev.mad4b.com','wovacation.com','wayfatours.com','egypttourgates.com','allroyalegypt.com','almallahgroup-mg.com','dreamdeserttours.com'];
        $brand_terms = ['wo vacation','wovacation','wayfa','egypt tour gates','all royal egypt','almallah','dream desert'];
        $posts = [];
        $rp = $db->query("SELECT ID, post_type, post_status FROM {$prefix}posts");
        if ($rp) { while ($x = $rp->fetch_assoc()) { $posts[(int)$x['ID']] = $x; } }
        $dom_hits = 0; $rev_broken = 0; $brand_leaks = 0;
        $ref_keys = ['template_id','lisitng_id','listing_id','popup_id','section_id','filter_id'];
        $walk = function($n) use (&$walk, &$posts, &$rev_broken, $ref_keys) {
            if (!is_array($n)) return;
            if (!empty($n['settings']) && is_array($n['settings'])) {
                foreach ($ref_keys as $rk) {
                    if (!isset($n['settings'][$rk])) continue;
                    $vals = is_array($n['settings'][$rk]) ? $n['settings'][$rk] : [$n['settings'][$rk]];
                    foreach ($vals as $v) {
                        if (!is_scalar($v)) continue;
                        $vs = trim((string)$v);
                        if ($vs === '' || $vs === '0' || !ctype_digit($vs)) continue;
                        $tid = (int)$vs;
                        if (!isset($posts[$tid]) || $posts[$tid]['post_status'] !== 'publish') $rev_broken++;
                    }
                }
            }
            if (!empty($n['elements']) && is_array($n['elements'])) {
                foreach ($n['elements'] as $c) $walk($c);
            }
        };
        $re = $db->query("SELECT p.ID, p.post_type, pm.meta_value FROM {$prefix}posts p JOIN {$prefix}postmeta pm ON pm.post_id=p.ID AND pm.meta_key='_elementor_data' WHERE p.post_type IN ('page','elementor_library','jet-engine') AND p.post_status='publish' AND pm.meta_value<>''");
        if ($re) {
            while ($row = $re->fetch_assoc()) {
                $raw = $row['meta_value'];
                $low = strtolower($raw);
                foreach ($foreign_domains as $fd) {
                    if (strpos(strtolower($own_host), $fd) !== false) continue;
                    if (strpos($low, $fd) !== false) $dom_hits++;
                }
                if ($row['post_type'] === 'elementor_library') {
                    $brand_scan = preg_replace('/elementor-tag\s+id=\\?"[^"\\]+\\?"/i', 'elementor-tag id=""', $low);
                    $brand_scan = preg_replace('/\bwayfa-(?:credits|home-hub-links)[a-z0-9_-]*/i', 'internal-class', $brand_scan);
                    foreach ($brand_terms as $bt) {
                        if (strpos($own_norm, str_replace(' ', '', $bt)) !== false) continue;
                        if ($is_central && ($bt === 'wo vacation' || $bt === 'wovacation')) continue;
                        if (strpos($brand_scan, $bt) !== false) $brand_leaks++;
                    }
                }
                $dec = json_decode($raw, true);
                if (is_array($dec)) { foreach ($dec as $el) $walk($el); }
            }
        }
        $tb = [];
        $rt = $db->query("SELECT p.ID, pm.meta_value FROM {$prefix}posts p JOIN {$prefix}postmeta pm ON pm.post_id=p.ID AND pm.meta_key='_elementor_conditions' WHERE p.post_type='elementor_library' AND p.post_status='publish'");
        if ($rt) {
            while ($row = $rt->fetch_assoc()) {
                $v = @unserialize($row['meta_value']);
                $tb[(string)$row['ID']] = is_array($v) ? $v : [];
            }
        }
        return ['foreign_domain_hits'=>$dom_hits, 'broken_revision_refs'=>$rev_broken, 'template_brand_leaks'=>$brand_leaks, 'tb_conditions'=>$tb];
    })();
$jet_queries = [];
$jq_tbl = $table_prefix . 'jet_post_types';
if ($jq_res = @$mysqli->query("SELECT id, args FROM `{$jq_tbl}` WHERE status='query' ORDER BY id ASC")) {
    while ($jq_row = $jq_res->fetch_assoc()) {
        $jq_a = @unserialize($jq_row['args']);
        if (!is_array($jq_a)) { $jq_a = @json_decode($jq_row['args'], true); }
        $has_empty_key = false;
        if (is_array($jq_a) && !empty($jq_a['terms']['meta_query']) && is_array($jq_a['terms']['meta_query'])) {
            $dyn_mq = (isset($jq_a['__dynamic_terms']['meta_query']) && is_array($jq_a['__dynamic_terms']['meta_query'])) ? $jq_a['__dynamic_terms']['meta_query'] : [];
            foreach ($jq_a['terms']['meta_query'] as $mq) {
                if (is_array($mq) && (!isset($mq['key']) || $mq['key'] === '') && !empty($mq['value'])) {
                    $mq_id = isset($mq['_id']) ? (string)$mq['_id'] : '';
                    $has_dyn_key = ($mq_id !== '' && isset($dyn_mq[$mq_id]['key']) && trim((string)$dyn_mq[$mq_id]['key']) !== '');
                    if (!$has_dyn_key) {
                        $has_empty_key = true;
                    }
                }
            }
        }
        $jet_queries[(string)$jq_row['id']] = [
            'query_type' => is_array($jq_a) ? ($jq_a['query_type'] ?? null) : null,
            'post_type' => is_array($jq_a) ? ($jq_a['posts']['post_type'] ?? null) : null,
            'taxonomy' => is_array($jq_a) ? ($jq_a['terms']['taxonomy'] ?? null) : null,
            'has_empty_meta_key' => $has_empty_key,
        ];
    }
    $jq_res->free();
}
$result['jet_queries'] = $jet_queries;
// Empty-query hide policy widgets (jet-listing-grid referencing 48562/47129)
$eq_widgets = [];
$eq_res = @$mysqli->query("SELECT p.ID, pm.meta_value FROM `{$table_prefix}posts` p INNER JOIN `{$table_prefix}postmeta` pm ON pm.post_id=p.ID AND pm.meta_key='_elementor_data' WHERE p.post_status='publish' AND p.post_type IN ('jet-engine','elementor_library','page','tours-and-activities') AND (pm.meta_value LIKE '%48562%' OR pm.meta_value LIKE '%47129%')");
if ($eq_res) {
    $eq_walk = function($els, $pid) use (&$eq_walk, &$eq_widgets) {
        if (!is_array($els)) return;
        foreach ($els as $el) {
            if (($el['widgetType'] ?? '') === 'jet-listing-grid') {
                $s = $el['settings'] ?? [];
                $lid = (string)($s['lisitng_id'] ?? $s['listing_id'] ?? '');
                if ($lid === '48562' || $lid === '47129') {
                    $eq_widgets[] = ['post_id'=>(int)$pid, 'widget_id'=>$el['id']??'', 'listing_id'=>$lid, 'hide_widget_if'=>$s['hide_widget_if']??''];
                }
            }
            if (!empty($el['elements']) && is_array($el['elements'])) $eq_walk($el['elements'], $pid);
        }
    };
    while ($eq_r = $eq_res->fetch_assoc()) {
        $eq_d = json_decode($eq_r['meta_value'], true);
        if (is_array($eq_d)) $eq_walk($eq_d, $eq_r['ID']);
    }
    $eq_res->free();
}
$result['empty_query_widgets'] = $eq_widgets;

// WPML active languages
$wpml_active_langs = [];
$wl_res = @$mysqli->query("SELECT code FROM `{$table_prefix}icl_languages` WHERE active=1");
if ($wl_res) {
    while ($wl_r = $wl_res->fetch_assoc()) {
        if (!empty($wl_r['code'])) $wpml_active_langs[] = (string)$wl_r['code'];
    }
    $wl_res->free();
}

// Popup custom_css & compiled CSS parity
$popup_css_map = [];
$pp_res = @$mysqli->query("SELECT p.ID, p.post_name AS slug, p.post_title AS title, icl.language_code AS lang, ps.meta_value AS page_settings FROM `{$table_prefix}posts` p INNER JOIN `{$table_prefix}postmeta` tt ON tt.post_id=p.ID AND tt.meta_key='_elementor_template_type' AND tt.meta_value='popup' LEFT JOIN `{$table_prefix}postmeta` ps ON ps.post_id=p.ID AND ps.meta_key='_elementor_page_settings' LEFT JOIN `{$table_prefix}icl_translations` icl ON icl.element_id=p.ID AND icl.element_type='post_elementor_library' WHERE p.post_status='publish' AND p.post_type='elementor_library'");
if ($pp_res) {
    $css_dir = rtrim((defined('ABSPATH') ? ABSPATH : (isset($root) ? $root : getcwd())), '/') . '/wp-content/uploads/elementor/css/';
    while ($pp_r = $pp_res->fetch_assoc()) {
        $pid = (string)$pp_r['ID'];
        $ps_arr = $pp_r['page_settings'] ? @unserialize($pp_r['page_settings']) : [];
        $cc = is_array($ps_arr) ? ($ps_arr['custom_css'] ?? '') : '';
        $cf = $css_dir . 'post-' . $pid . '.css';
        $popup_css_map[$pid] = [
            'slug' => (string)($pp_r['slug'] ?? ''),
            'title' => (string)($pp_r['title'] ?? ''),
            'lang' => (string)($pp_r['lang'] ?? ''),
            'custom_css_bytes' => strlen((string)$cc),
            'compiled_css_bytes' => file_exists($cf) ? filesize($cf) : 0,
        ];
    }
    $pp_res->free();
}
$result['popup_custom_css'] = $popup_css_map;
// Device-visibility & server-side Dynamic Visibility telemetry (non-blocking)
$dv_stats = ['hide_desktop' => 0, 'hide_tablet' => 0, 'hide_mobile' => 0, 'jedv_enabled' => 0, 'templates_scanned' => 0];
$dv_res = @$mysqli->query("SELECT pm.meta_value FROM `{$table_prefix}posts` p INNER JOIN `{$table_prefix}postmeta` pm ON pm.post_id=p.ID AND pm.meta_key='_elementor_data' WHERE p.post_status='publish' AND p.post_type IN ('elementor_library','jet-engine')");
if ($dv_res) {
    while ($dv_r = $dv_res->fetch_assoc()) {
        $dv_stats['templates_scanned']++;
        $mv = $dv_r['meta_value'];
        $dv_stats['hide_desktop'] += substr_count($mv, '"hide_desktop":"hidden-desktop"');
        $dv_stats['hide_tablet'] += substr_count($mv, '"hide_tablet":"hidden-tablet"');
        $dv_stats['hide_mobile'] += substr_count($mv, '"hide_mobile":"hidden-mobile"');
        $dv_stats['jedv_enabled'] += substr_count($mv, '"jedv_enabled":"yes"');
    }
    $dv_res->free();
}
$result['device_visibility_stats'] = $dv_stats;



// JetEngine modules, meta boxes (name -> field names), core taxonomy term counts, and JSF filter meta
$je_mods_out = [];
$je_mb_fields_out = [];
$opt_je = $mysqli->query("SELECT option_name, option_value FROM `{$prefix}options` WHERE option_name IN ('jet_engine_modules','jet_engine_meta_boxes')");
if ($opt_je) {
    while ($or = $opt_je->fetch_assoc()) {
        $ov = @unserialize($or['option_value']);
        if ($or['option_name'] === 'jet_engine_modules' && is_array($ov)) {
            $je_mods_out = array_values(array_filter($ov, 'is_string'));
        } elseif ($or['option_name'] === 'jet_engine_meta_boxes' && is_array($ov)) {
            foreach ($ov as $mb_id => $mb_val) {
                $mb_name = (string)($mb_val['args']['name'] ?? $mb_id);
                $fnames = [];
                foreach (($mb_val['meta_fields'] ?? []) as $mf) {
                    if (is_array($mf) && isset($mf['name']) && $mf['name'] !== '') $fnames[] = (string)$mf['name'];
                }
                $je_mb_fields_out[$mb_name] = $fnames;
            }
        }
    }
    $opt_je->free();
}
$core_tax_counts = [];
$tc_res = $mysqli->query("SELECT taxonomy, COUNT(*) AS cnt FROM `{$prefix}term_taxonomy` WHERE taxonomy IN ('season','group-size-tiers','service-family','service-type','programs','package_levels') GROUP BY taxonomy");
if ($tc_res) {
    while ($tr = $tc_res->fetch_assoc()) {
        $core_tax_counts[(string)$tr['taxonomy']] = (int)$tr['cnt'];
    }
    $tc_res->free();
}
$jsf_meta_out = [];
$jm_res = $mysqli->query("SELECT p.post_name, pm.meta_key, pm.meta_value FROM `{$prefix}posts` p LEFT JOIN `{$prefix}postmeta` pm ON pm.post_id = p.ID AND pm.meta_key IN ('_source_taxonomy','_query_var','_data_source') WHERE p.post_type='jet-smart-filters' AND p.post_status='publish' AND p.post_name <> ''");
if ($jm_res) {
    $map_keys = ['_source_taxonomy' => 'source_tax', '_query_var' => 'query_var', '_data_source' => 'data_source'];
    while ($jr = $jm_res->fetch_assoc()) {
        $sn = (string)$jr['post_name'];
        if (!isset($jsf_meta_out[$sn])) $jsf_meta_out[$sn] = ['source_tax' => '', 'query_var' => '', 'data_source' => ''];
        $mk = (string)($jr['meta_key'] ?? '');
        if (isset($map_keys[$mk])) $jsf_meta_out[$sn][$map_keys[$mk]] = (string)($jr['meta_value'] ?? '');
    }
    $jm_res->free();
}
$mysqli->close();
echo json_encode([
    'blogname'                 => $brand,
    'mu_files'                 => $mu_files,
    'plugin_slugs'             => $plugin_slugs,
    'has_financial_choices_fn' => $has_fin_fn,
    'rates_file_exists'        => is_file($rates_path) && is_readable($rates_path),
    'service_activation'       => is_array($sa) ? $sa : [],
    'active_kit_id'            => $active_kit,
    'kit_settings'             => $kit_settings,
    'fluent_forms'             => $ff_list,
    'astra_settings'           => is_array($astra) ? $astra : [],
    'wcml_settings'            => is_array($wcml) ? $wcml : [],
    'look_and_feel'            => is_array($lf) ? $lf : [],
    'repeater_queries'         => $rep_queries,
    'query_total'              => $q_total,
    'listing_total'            => $listing_total,
    'tour_records'             => $tour_recs,
    'tour_count'               => count($tour_recs),
    'cost_sheet_count'         => $cost_sheet_count,
    'elementor_template_ids'   => array_keys($tpl_ids),
    'revision_id_map'          => $rev_ids,
    'wpml_trids'               => $wpml_trids,
    'foreign_central_elementor_posts' => $furl_cnt,
    'elementor_deep_audit' => $deep_audit,
    'jet_engine_modules'   => $je_mods_out,
    'jet_engine_mb_fields' => $je_mb_fields_out,
    'core_tax_counts'      => $core_tax_counts,
    'jsf_filter_meta'          => $jsf_meta_out,
    'jet_queries'              => $jet_queries,
    'empty_query_widgets'      => $eq_widgets,
    'wpml_active_languages'    => $wpml_active_langs,
    'popup_custom_css'         => $popup_css_map,
    'device_visibility_stats'  => $dv_stats,
], JSON_UNESCAPED_UNICODE);
"""


def load_registry(path: Path = REGISTRY_PATH) -> dict[str, dict[str, Any]]:
    raw = json.loads(path.read_text(encoding="utf-8"))
    return {s["key"]: s for s in raw.get("sites", []) if s.get("enabled")}


def resolve_lanes(mode: str, lanes_arg: list[str] | None) -> list[str]:
    if mode == "full-loop":
        return list(ALL_LANES)
    selected: list[str] = []
    for item in lanes_arg or []:
        for part in item.split(","):
            name = part.strip()
            if not name:
                continue
            if name not in ALL_LANES:
                raise ValueError(f"Unsupported lane: {name}. Allowed: {', '.join(ALL_LANES)}")
            if name not in selected:
                selected.append(name)
    if not selected:
        raise ValueError("Standalone mode requires at least one --lane.")
    return selected


def observe_site(site: dict[str, Any], timeout: int = 45) -> dict[str, Any]:
    wp_root = site["wp_root"].rstrip("/")
    transport = site.get("transport")
    if transport == "docker":
        cmd = ["docker", "exec", "-i", site["container"], "php", "--", wp_root]
    elif transport == "ssh":
        php_bin = "/opt/alt/php85/usr/bin/php" if site["key"] == "dreamdesert" else "php"
        cmd = [
            "ssh",
            "-p", str(site.get("ssh_port", 65002)),
            "-i", site["ssh_key"],
            "-o", f"UserKnownHostsFile={site['known_hosts']}",
            "-o", "StrictHostKeyChecking=yes",
            "-o", "BatchMode=yes",
            f"{site['ssh_user']}@{site['ssh_host']}",
            f"{php_bin} -- {wp_root}",
        ]
    else:
        raise RuntimeError(f"Unsupported transport for {site['key']}: {transport}")

    proc = subprocess.run(
        cmd,
        input="<?php\n" + PHP_OBSERVE_SNIPPET,
        text=True,
        capture_output=True,
        timeout=timeout,
        check=True,
    )
    out = proc.stdout.strip()
    start = out.find("{")
    if start < 0:
        raise RuntimeError(f"Non-JSON observer output for {site['key']}: {out[:200]}")
    return json.loads(out[start:])


def fetch_http_html(url: str, timeout: int = 45, retries: int = 2) -> tuple[int, str]:
    code, body = 0, ""
    for _ in range(max(1, retries)):
        try:
            proc = subprocess.run(
                ["curl", "-sS", "-L", "--max-time", str(timeout), "-w", "\n__HTTP_CODE__:%{http_code}", url],
                text=True,
                capture_output=True,
                timeout=timeout + 5,
            )
            out = proc.stdout or ""
            marker = "\n__HTTP_CODE__:"
            idx = out.rfind(marker)
            if idx >= 0:
                body = out[:idx]
                code_s = out[idx + len(marker):].strip()
                code = int(code_s) if code_s.isdigit() else 0
            if code == 200 and len(body) >= 20000:
                return code, body
        except subprocess.TimeoutExpired:
            code, body = 0, ""
    return code, body


def evaluate_tenant_boundary(site_key: str, obs: dict[str, Any]) -> dict[str, Any]:
    contract = TENANT_CONTRACTS.get(site_key) or {}
    issues: list[dict[str, Any]] = []

    # 1. Service activation & operating_country_ids
    sa = obs.get("service_activation") or {}
    if contract.get("tour_only"):
        active_services = sa.get("active_services") or []
        if active_services != ["tours"]:
            issues.append({"code": "service_activation_drift", "expected": ["tours"], "actual": active_services})
        for ch_key in ("properties_channel_mode", "transportations_channel_mode"):
            if sa.get(ch_key) != "tour_only":
                issues.append({"code": "channel_mode_drift", "key": ch_key, "expected": "tour_only", "actual": sa.get(ch_key)})
    exp_countries = contract.get("expected_country_ids")
    if exp_countries is not None:
        raw_c = sa.get("operating_country_ids") or []
        norm_c = sorted(int(x) for x in raw_c if str(x).isdigit())
        if norm_c != sorted(exp_countries):
            issues.append({"code": "operating_country_scope_drift", "expected": sorted(exp_countries), "actual": norm_c})

    # 2. Fluent Forms tenant isolation
    ff_res = guards.audit_fluent_forms_tenant_contract(
        obs.get("fluent_forms") or [],
        expected_required_ids=contract.get("required_ff_ids") or [],
        forbidden_email_substrings=contract.get("forbidden_email_substrings") or [],
    )
    # 3. Elementor Active Kit brand preservation
    kit_res = guards.audit_active_kit_brand_contract(
        int(obs.get("active_kit_id") or 0),
        obs.get("kit_settings") or {},
        expected_kit_id=contract.get("expected_kit_id"),
        expected_font=str(contract.get("expected_font") or "Cairo"),
    )

    ff_equiv = guards.resolve_fluent_form_equivalent(
        "Single Tour Order Form (#6)",
        obs.get("fluent_forms") or [],
        canonical_id=6,
    )
    all_ok = (len(issues) == 0) and bool(ff_res["passed"]) and bool(kit_res["passed"])
    return {
        "policy_issues": issues,
        "fluent_forms": ff_res,
        "single_tour_form_equivalence": ff_equiv,
        "equivalence_skipped": bool(ff_equiv.get("equivalent_id_shifted")),
        "active_kit": kit_res,
        "passed": all_ok,
    }


def evaluate_site_lanes(
    site_key: str,
    obs: dict[str, Any],
    central_obs: dict[str, Any] | None,
    lanes: list[str],
    origin: str = "",
) -> dict[str, Any]:
    results: dict[str, Any] = {}
    contract = TENANT_CONTRACTS.get(site_key) or {}

    if "bootstrap" in lanes:
        pres = guards.audit_presentation_bootstrap_dependencies(
            obs.get("mu_files") or [],
            bool(obs.get("has_financial_choices_fn")),
        )
        mu_conf = guards.audit_mu_plugin_conflicts(obs.get("mu_files") or [])
        etg_abs = guards.audit_legacy_etg_plugins_absent(obs.get("plugin_slugs") or [])
        etg_passed = bool(etg_abs.get("passed", True)) if isinstance(etg_abs, dict) else (len(etg_abs) == 0)
        etg_cnt = int(etg_abs.get("issues_count", 0)) if isinstance(etg_abs, dict) else len(etg_abs)
        results["bootstrap"] = {
            "presentation": pres,
            "mu_conflicts_count": len(mu_conf),
            "legacy_etg_count": etg_cnt,
            "passed": bool(pres["passed"] and len(mu_conf) == 0 and etg_passed),
        }

    if "tenant-boundary" in lanes:
        results["tenant-boundary"] = evaluate_tenant_boundary(site_key, obs)

    if "options" in lanes:
        aw = guards.audit_astra_and_wcml_runtime_contract(
            obs.get("astra_settings"),
            obs.get("wcml_settings"),
            bool(obs.get("rates_file_exists")),
        )
        lf = guards.audit_look_and_feel_and_brand_hygiene(
            obs.get("look_and_feel"),
            expected_brand=str(obs.get("blogname") or ""),
        )
        results["options"] = {
            "astra_wcml": aw,
            "look_and_feel": lf,
            "passed": bool(aw["passed"] and lf["passed"]),
        }

    if "queries" in lanes:
        _c_mods = (central_obs or obs).get("jet_engine_modules") or []
        _t_mods = obs.get("jet_engine_modules") or []
        _c_mbf = (central_obs or obs).get("jet_engine_mb_fields") or {}
        _t_mbf = obs.get("jet_engine_mb_fields") or {}
        _je_cfg = guards.audit_jet_engine_config_parity(_c_mods, _t_mods, list(_c_mbf.keys()), list(_t_mbf.keys()))
        _je_mbf = guards.audit_jet_engine_meta_box_fields_parity(_c_mbf, _t_mbf)
        _tax_ok = guards.audit_taxonomy_terms_presence(obs.get("core_tax_counts") or {})
        _jsf_ok = guards.audit_jsf_filter_meta_drift(
            (central_obs or obs).get("jsf_filter_meta") or {},
            obs.get("jsf_filter_meta") or {},
        )
        results["je-jsf-config"] = {
            "je_config": _je_cfg,
            "je_mb_fields": _je_mbf,
            "core_taxonomies": _tax_ok,
            "jsf_drift": _jsf_ok,
            "passed": bool(_je_cfg["ok"] and _je_mbf["ok"] and _tax_ok["ok"] and _jsf_ok["ok"]),
        }
        if central_obs is None or site_key == "central":
            results["queries"] = {
                "passed": True,
                "skipped": "central_reference",
                "query_total": obs.get("query_total", 0),
                "listing_total": obs.get("listing_total", 0),
            }
        else:
            qp = guards.audit_repeater_query_clause_parity(
                central_obs.get("repeater_queries") or {},
                obs.get("repeater_queries") or {},
            )
            qp["query_total"] = obs.get("query_total", 0)
            qp["listing_total"] = obs.get("listing_total", 0)
            results["queries"] = qp

    if "fields" in lanes:
        f_res = guards.audit_tour_canonical_meta_and_currency_contract(
            obs.get("tour_records") or []
        )
        f_res["cost_sheet_count"] = obs.get("cost_sheet_count", 0)
        results["fields"] = f_res

    if "wpml-templates" in lanes:
        if central_obs is None or site_key == "central":
            results["wpml-templates"] = {"passed": True, "skipped": "central_reference"}
        else:
            # Verify canonical revision-prone templates are linked via WPML trid or cleanly present
            target_posts = obs.get("revision_id_map") or {}
            target_trids = obs.get("wpml_trids") or {}
            # Find target trid for EN templates 48317 and 53521 if present on target
            en_to_trid: dict[int, str] = {}
            for trid, lang_map in target_trids.items():
                if isinstance(lang_map, dict) and lang_map.get("en"):
                    en_to_trid[int(lang_map["en"])] = str(trid)
            req_tpls = []
            for cid, en_id, lang in ((56054, 48317, "it"), (56056, 53521, "it")):
                if en_id in en_to_trid:
                    req_tpls.append({"central_id": cid, "lang": lang, "target_trid": en_to_trid[en_id], "post_type": "elementor_library"})
            coll = guards.audit_wpml_template_revision_collisions(req_tpls, target_posts, target_trids)
            # Also count total revision ID overlaps with Central elementor_library IDs (advisory protection)
            c_ids = set(str(x) for x in (central_obs.get("elementor_template_ids") or []))
            rev_overlap = sum(1 for cid in c_ids if (target_posts.get(cid) or {}).get("post_type") == "revision")
            el_docs = obs.get("elementor_documents") or (obs.get("elementor_deep_audit") or {}).get("documents") or []
            icl_all = obs.get("icl_rows") or (obs.get("elementor_deep_audit") or {}).get("icl_rows") or []
            zcl_res = None
            if el_docs or icl_all:
                zcl_res = guards.audit_elementor_zero_and_cross_lang_template_refs(el_docs, icl_all)
            zcl_issues = int(zcl_res.get("issues_count", 0)) if zcl_res else 0
            zcl_ok = bool(zcl_res.get("ok", True)) if zcl_res else True
            results["wpml-templates"] = {
                "checked_required_links": len(req_tpls),
                "issues_count": coll["issues_count"] + zcl_issues,
                "issues": (coll["issues"] or []) + ((zcl_res.get("issues") or [])[:50] if zcl_res else []),
                "revision_collisions_detected": rev_overlap,
                "zero_and_cross_lang_checked": zcl_res is not None,
                "zero_and_cross_lang_issues": zcl_issues,
                "shared_neutral_template_refs": int(zcl_res.get("shared_neutral_count", 0)) if zcl_res else 0,
                "passed": bool(coll["passed"]) and zcl_ok,
            }

    if "elementor-hygiene" in lanes:
        deep = obs.get("elementor_deep_audit") or {}
        has_deep = isinstance(deep, dict) and bool(deep)
        dom_hits = int(deep.get("foreign_domain_hits") or 0) if has_deep else 0
        rev_broken = int(deep.get("broken_revision_refs") or 0) if has_deep else 0
        brand_leaks = int(deep.get("template_brand_leaks") or 0) if has_deep else 0
        tb_ok = True
        tb_extra = 0
        tb_miss = 0
        tb_slots_extra = 0
        tb_slots_miss = 0
        jq_mismatches = 0
        jq_empty_keys = 0
        css_tpls = deep.get("css_completeness_templates") or obs.get("elementor_css_templates") or []
        css_incomplete = 0
        css_ok = True
        if isinstance(css_tpls, list) and css_tpls:
            css_res = guards.audit_elementor_css_completeness(css_tpls)
            css_ok = bool(css_res.get("ok", True))
            css_incomplete = len(css_res.get("issues") or [])
        if site_key != "central" and has_deep and isinstance(central_obs, dict):
            c_deep = central_obs.get("elementor_deep_audit") or {}
            c_tb = {int(k): v for k, v in (c_deep.get("tb_conditions") or {}).items() if str(k).isdigit()}
            t_tb = {int(k): v for k, v in (deep.get("tb_conditions") or {}).items() if str(k).isdigit()}
            if c_tb:
                tb_res = guards.audit_theme_builder_conditions_parity(c_tb, t_tb)
                tb_slots_res = guards.audit_theme_builder_condition_slots_parity(c_tb, t_tb)
                tb_ok = bool(tb_slots_res["ok"])
                tb_extra = len(tb_res["extra_on_target"])
                tb_miss = len(tb_res["missing_on_target"])
                tb_slots_extra = len(tb_slots_res["extra_slots"])
                tb_slots_miss = len(tb_slots_res["missing_slots"])
            c_jq = central_obs.get("jet_queries") or {}
            t_jq = obs.get("jet_queries") or {}
            jq_mismatches = 0
            jq_empty_keys = 0
            if c_jq:
                jq_res = guards.audit_jet_query_type_parity(c_jq, t_jq)
                jq_mismatches = int(jq_res["mismatches_count"])
                jq_empty_keys = int(jq_res["empty_meta_keys_count"])
            c_ccss = central_obs.get("elementor_compiled_css") or {}
            t_ccss = obs.get("elementor_compiled_css") or {}
            if c_ccss:
                cp_res = guards.audit_compiled_elementor_css_parity(c_ccss, t_ccss)
                if not cp_res["ok"]:
                    css_ok = False
                    css_incomplete += int(cp_res["issues_count"])
        eq_widgets = obs.get("empty_query_widgets") or []
        eq_res = guards.audit_empty_query_hide_policy(eq_widgets) if eq_widgets else {"ok": True, "violations_count": 0}
        eq_violations = int(eq_res.get("violations_count") or 0)
        popup_issues = 0
        popup_ok = True
        if site_key != "central" and isinstance(central_obs, dict):
            c_pop = central_obs.get("popup_custom_css") or {}
            t_pop = obs.get("popup_custom_css") or {}
            if c_pop:
                pop_res = guards.audit_popup_custom_css_parity(c_pop, t_pop, enabled_langs=obs.get("wpml_active_languages") or contract.get("active_languages") or None)
                popup_ok = bool(pop_res.get("ok", True))
                popup_issues = int(pop_res.get("issues_count") or 0)
        if site_key == "central":
            results["elementor-hygiene"] = {
                "foreign_domain_hits": dom_hits,
                "broken_revision_refs": rev_broken,
                "template_brand_leaks": brand_leaks,
                "css_incomplete_count": css_incomplete,
                "empty_query_violations_count": eq_violations,
                "device_visibility_stats": obs.get("device_visibility_stats") or {},
                "passed": (dom_hits == 0 and rev_broken == 0 and brand_leaks == 0 and css_ok and eq_violations == 0),
            }
        else:
            fcnt = int(obs.get("foreign_central_elementor_posts") or 0)
            results["elementor-hygiene"] = {
                "foreign_central_elementor_posts": fcnt,
                "foreign_domain_hits": dom_hits,
                "broken_revision_refs": rev_broken,
                "template_brand_leaks": brand_leaks,
                "tb_extra_on_target": tb_extra,
                "tb_missing_on_target": tb_miss,
                "tb_slots_extra": tb_slots_extra,
                "tb_slots_missing": tb_slots_miss,
                "jq_mismatches_count": jq_mismatches,
                "jq_empty_meta_keys_count": jq_empty_keys,
                "css_incomplete_count": css_incomplete,
                "empty_query_violations_count": eq_violations,
                "popup_css_issues_count": popup_issues,
                "device_visibility_stats": obs.get("device_visibility_stats") or {},
                "passed": (fcnt == 0 and dom_hits == 0 and rev_broken == 0 and brand_leaks == 0 and tb_ok and css_ok and eq_violations == 0 and popup_ok),
            }

    if "live-readback" in lanes and origin:
        home_code, home_html = fetch_http_html(origin.rstrip("/") + "/")
        home_res = guards.audit_live_tour_html_contract(
            origin.rstrip("/") + "/",
            home_code,
            home_html,
            min_bytes=20000,
            forbidden_brands=contract.get("forbidden_title_brands") or [],
        )
        home_empty = guards.audit_live_home_empty_grids(home_html, section_ids=("f7aad8",))
        home_dropbar = guards.audit_floating_dropbar_contract(home_html)
        sample_path = contract.get("sample_tour_path") or ""
        if sample_path:
            t_url = origin.rstrip("/") + sample_path
            t_code, t_html = fetch_http_html(t_url)
            tour_res = guards.audit_live_tour_html_contract(
                t_url,
                t_code,
                t_html,
                min_bytes=50000,
                forbidden_brands=contract.get("forbidden_title_brands") or [],
            )
            results["live-readback"] = {
                "home": home_res,
                "home_empty_grids": home_empty,
                "floating_dropbar": home_dropbar,
                "sample_tour": tour_res,
                "passed": bool(home_res["passed"] and home_empty["ok"] and tour_res["passed"]),
            }
        else:
            results["live-readback"] = {
                "home": home_res,
                "home_empty_grids": home_empty,
                "passed": bool(home_res["passed"] and home_empty["ok"]),
            }

    all_passed = all(bool(v.get("passed", True)) for v in results.values())
    return {
        "site": site_key,
        "blogname": obs.get("blogname"),
        "tour_count": obs.get("tour_count"),
        "lanes": results,
        "passed": all_passed,
    }


def main(argv: list[str] | None = None) -> int:
    parser = argparse.ArgumentParser(description="MAD4B Closed-Loop & Standalone Modular Reconciler v1.2")
    parser.add_argument("--mode", choices=("full-loop", "standalone"), default="full-loop")
    parser.add_argument("--lane", action="append", default=[], help=f"Lane(s) for standalone mode: {', '.join(ALL_LANES)}")
    parser.add_argument("--site", action="append", default=[], help="Site key(s) from fleet_sites_registry.json (default: central,almallah,dreamdesert)")
    parser.add_argument("--write-lock", action="store_true", help="Write runs/last-certified-parity-v1.json if full-loop passes")
    parser.add_argument("--json-out", default="", help="Optional path to write full JSON report")
    args = parser.parse_args(argv)

    lanes = resolve_lanes(args.mode, args.lane)
    reg = load_registry()
    site_keys = args.site or ["central", "almallah", "dreamdesert", "wayfatours", "are", "etg"]
    for sk in site_keys:
        if sk not in reg:
            print(f"ERROR: unknown or disabled site key: {sk}", file=sys.stderr)
            return 2

    obs_by_site: dict[str, dict[str, Any]] = {}
    need_central = ("queries" in lanes or "wpml-templates" in lanes) and ("central" in reg)
    fetch_keys = list(site_keys)
    if need_central and "central" not in fetch_keys:
        fetch_keys.insert(0, "central")

    for sk in fetch_keys:
        obs_by_site[sk] = observe_site(reg[sk])

    central_obs = obs_by_site.get("central")
    site_reports: dict[str, Any] = {}
    for sk in site_keys:
        site_reports[sk] = evaluate_site_lanes(
            sk,
            obs_by_site[sk],
            central_obs=central_obs,
            lanes=lanes,
            origin=reg[sk].get("origin", ""),
        )

    all_passed = all(r["passed"] for r in site_reports.values())
    report = {
        "contract": "mad4b.reconcile.closed-loop.v1",
        "version": "1.3",
        "generated_at_utc": datetime.now(timezone.utc).isoformat(),
        "mode": args.mode,
        "lanes": lanes,
        "sites": site_reports,
        "all_passed": all_passed,
    }
    digest = hashlib.sha256(json.dumps(report, sort_keys=True, ensure_ascii=False).encode("utf-8")).hexdigest()
    report["report_sha256"] = digest

    if args.json_out:
        out_p = Path(args.json_out)
        out_p.parent.mkdir(parents=True, exist_ok=True)
        out_p.write_text(json.dumps(report, indent=2, ensure_ascii=False) + "\n", encoding="utf-8")

    if args.write_lock and args.mode == "full-loop" and all_passed:
        DRIFT_LOCK_PATH.parent.mkdir(parents=True, exist_ok=True)
        DRIFT_LOCK_PATH.write_text(json.dumps(report, indent=2, ensure_ascii=False) + "\n", encoding="utf-8")

    print(f"CONTRACT: {report['contract']} v{report['version']} | MODE: {args.mode} | LANES: {len(lanes)} | ALL_PASSED: {all_passed} | SHA256: {digest[:16]}")
    for sk, sr in site_reports.items():
        lane_summary = {k: bool(v.get("passed", True)) for k, v in sr["lanes"].items()}
        print(f"  SITE={sk} ({sr['blogname']}, tours={sr['tour_count']}) PASSED={sr['passed']} LANES={lane_summary}")
        for lk, lv in sr["lanes"].items():
            if not lv.get("passed", True):
                print(f"    FAIL {lk}: {json.dumps(lv, ensure_ascii=False)[:420]}")
            elif lk == "queries" and lv.get("id_shifted_count"):
                print(f"    NOTE queries: id_shifted_count={lv['id_shifted_count']} equivalence_skipped=True listings={lv.get('listing_total')} queries={lv.get('query_total')}")
            elif lv.get("equivalence_skipped"):
                eq = lv.get("single_tour_form_equivalence") or {}
                print(f"    NOTE {lk}: equivalence_skipped=True (role matched target_id={eq.get('target_id')} vs canonical_id={eq.get('canonical_id')})")
            elif lk == "wpml-templates" and lv.get("revision_collisions_detected"):
                print(f"    NOTE wpml-templates: revision_collisions_guarded={lv['revision_collisions_detected']}")
    return 0 if all_passed else 1


if __name__ == "__main__":
    raise SystemExit(main())
