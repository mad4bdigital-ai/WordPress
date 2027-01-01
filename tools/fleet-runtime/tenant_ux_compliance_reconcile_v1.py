#!/usr/bin/env python3
"""Tenant UX, Compliance & Runtime Closure Auditor/Reconciler (v1).

Covers the 6 cross-tenant drift classes identified during Central/ETG/ARE staging closure:
  1. MU-plugin package + companion assets closure (PHP + assets/*.json|css|js).
  2. Legacy bridge / asset shadowing detection (e.g. mad4b-footer-bridge/assets/*).
  3. Elementor critical widget-setting parity (live snapshots OR projected candidate JSON plans).
  4. Tenant Legal, Cookie Consent & Media Rights (6-language WPML + CCT schema + [mad4b_footer_legal]).
  5. Payment marks & WooCommerce card-gateway compliance gate (blocks production if marks shown without gateway).
  6. Unified post-reconcile cache closure (WP Object Cache + LiteSpeed + Elementor CSS/Element cache).

Fail-closed and read-only by default. Mutations require explicit `--apply` (or `--flush-cache`).
Never mutates files inside `runs/elementor-projected-document-identity-v1-20261217-1751/candidate/`.
"""
from __future__ import annotations
import os

import argparse
import hashlib
import io
import json
import shlex
import subprocess
import sys
import tarfile
from datetime import datetime, timezone
from pathlib import Path
from typing import Any
from reconciliation_post_apply_guards import HTACCESS_WPML_GUARD_PHP, audit_foreign_central_urls, audit_reviews_section_contract

RUNTIME_DIR = Path(__file__).resolve().parent
if str(RUNTIME_DIR) not in sys.path:
    sys.path.insert(0, str(RUNTIME_DIR))

from environment_target import resolve_target
from mutation_guard import atomic_json
from wpml_census import census, load

TRANSPORT_ROOT = Path("/opt/mad4b-company-transport")
CENTRAL_ORIGIN = os.environ.get("MAD4B_CENTRAL_ORIGIN", "https://tours.dev.mad4b.com").rstrip("/")
EXPECTED_LANGUAGES = ("en", "fr", "de", "es", "it", "ar")

# 1. Declarative MU-plugin package manifest: PHP entrypoint -> required companion assets
MU_PACKAGE_MANIFEST: dict[str, tuple[str, ...]] = {
    "mad4b-company-legal-documents.php": (
        "assets/mad4b-company-legal-copy.json",
        "assets/mad4b-company-legal.css",
    ),
    "mad4b-consent-gateway.php": (
        "assets/mad4b-consent-gateway-head.js",
        "assets/mad4b-consent-gateway.css",
        "assets/mad4b-consent-gateway.js",
    ),
    "mad4b-consent-receipts.php": (),
    "mad4b-consent-settings.php": (),
    "mad4b-gtm-consent-governance.php": (),
    "mad4b-media-attribution-registry.php": (),
}

# 2. Canonical plugin assets vs known legacy MU-bridge shadow paths
LEGACY_SHADOW_PAIRS: tuple[dict[str, str], ...] = (
    {
        "id": "footer_css",
        "canonical": "wp-content/plugins/mad4b-experience/src/presentation/assets/mad4b-footer.css",
        "shadow": "wp-content/mu-plugins/mad4b-footer-bridge/assets/mad4b-footer.css",
    },
    {
        "id": "footer_js",
        "canonical": "wp-content/plugins/mad4b-experience/src/presentation/assets/mad4b-footer-interactions.js",
        "shadow": "wp-content/mu-plugins/mad4b-footer-bridge/assets/mad4b-footer-interactions.js",
    },
    {
        "id": "passport_country_css",
        "canonical": "wp-content/plugins/mad4b-platform/legacy-mu-tree/assets/mad4b-passport-country-ajax-v1.css",
        "shadow": "wp-content/mu-plugins/assets/mad4b-passport-country-ajax-v1.css",
    },
    {
        "id": "passport_country_js",
        "canonical": "wp-content/plugins/mad4b-platform/legacy-mu-tree/assets/mad4b-passport-country-ajax-v1.js",
        "shadow": "wp-content/mu-plugins/assets/mad4b-passport-country-ajax-v1.js",
    },
)

CARD_GATEWAY_KEYWORDS = (
    "stripe",
    "paymob",
    "paytabs",
    "fawry",
    "tap",
    "checkout",
    "authorize",
    "braintree",
    "square",
    "adyen",
    "card",
    "credit",
    "woocommerce_payments",
    "ppcp",
    "paypal",
    "2checkout",
    "nbe",
    "geidea",
    "kashier",
)


# ---------------------------------------------------------------------------
# Pure, deterministic evaluation helpers (100% unit-testable without network)
# ---------------------------------------------------------------------------

def expected_mu_relative_paths(manifest: dict[str, tuple[str, ...]] | None = None) -> list[str]:
    m = manifest if manifest is not None else MU_PACKAGE_MANIFEST
    paths: list[str] = []
    for php_file, assets in m.items():
        paths.append(php_file)
        for asset in assets:
            paths.append(asset)
    return list(dict.fromkeys(paths))


def evaluate_mu_bundle_parity(
    source_digests: dict[str, str | None],
    target_digests: dict[str, str | None],
    manifest: dict[str, tuple[str, ...]] | None = None,
) -> dict[str, Any]:
    paths = expected_mu_relative_paths(manifest)
    missing_in_source: list[str] = []
    missing_in_target: list[str] = []
    drifted: list[dict[str, Any]] = []
    matched: list[str] = []

    for rel in paths:
        s_sha = source_digests.get(rel)
        t_sha = target_digests.get(rel)
        if not s_sha:
            missing_in_source.append(rel)
        elif not t_sha:
            missing_in_target.append(rel)
        elif s_sha != t_sha:
            drifted.append({"path": rel, "source_sha256": s_sha, "target_sha256": t_sha})
        else:
            matched.append(rel)

    status = "PASS" if (not missing_in_source and not missing_in_target and not drifted) else "DRIFT"
    return {
        "check": "mu_bundle_asset_closure",
        "status": status,
        "total_expected": len(paths),
        "matched_count": len(matched),
        "missing_in_source": missing_in_source,
        "missing_in_target": missing_in_target,
        "drifted": drifted,
    }


def evaluate_legacy_bridge_shadowing(
    file_digests: dict[str, str | None],
    pairs: tuple[dict[str, str], ...] = LEGACY_SHADOW_PAIRS,
) -> dict[str, Any]:
    findings: list[dict[str, Any]] = []
    has_drift = False
    for pair in pairs:
        c_path = pair["canonical"]
        s_path = pair["shadow"]
        c_sha = file_digests.get(c_path)
        s_sha = file_digests.get(s_path)
        if s_sha is None:
            state = "CLEAN_NO_SHADOW"
        elif c_sha is None:
            state = "SHADOW_ONLY_NO_CANONICAL"
        elif s_sha == c_sha:
            state = "SHADOW_ACTIVE_PARITY"
        else:
            state = "SHADOW_DRIFT"
            has_drift = True
        findings.append(
            {
                "id": pair["id"],
                "state": state,
                "canonical": c_path,
                "shadow": s_path,
                "canonical_sha256": c_sha,
                "shadow_sha256": s_sha,
            }
        )
    return {
        "check": "legacy_bridge_shadowing",
        "status": "DRIFT" if has_drift else "PASS",
        "findings": findings,
    }


def _iter_elementor_elements(nodes: Any):
    if isinstance(nodes, list):
        for node in nodes:
            yield from _iter_elementor_elements(node)
    elif isinstance(nodes, dict):
        yield nodes
        children = nodes.get("elements")
        if isinstance(children, list):
            yield from _iter_elementor_elements(children)


def audit_elementor_tree_widget_settings(
    post_id: int | str,
    title: str,
    template_type: str,
    language: str | None,
    elements: Any,
    site_origin: str | None = None,
) -> list[dict[str, Any]]:
    """Inspect a single Elementor document tree for known critical widget-setting regressions."""
    issues: list[dict[str, Any]] = []
    for el in _iter_elementor_elements(elements):
        widget_type = el.get("widgetType")
        settings = el.get("settings") if isinstance(el.get("settings"), dict) else {}
        el_id = el.get("id")

        # Regression 1: WPML language switcher pinned to legacy `"style": "footer"`
        if widget_type == "wpml-language-switcher" and settings.get("style") == "footer":
            issues.append(
                {
                    "code": "WPML_SWITCHER_LEGACY_FOOTER_STYLE",
                    "severity": "ERROR",
                    "post_id": str(post_id),
                    "title": title,
                    "template_type": template_type,
                    "language": language,
                    "element_id": el_id,
                    "widget_type": widget_type,
                    "offending_setting": {"style": "footer"},
                    "expected": "omit 'style' or use floating dropdown style",
                }
            )

    # Regression 2: mad4b-role-reviews-section layout/visibility contract drift
    reviews_drifts = audit_reviews_section_contract(elements)
    if reviews_drifts:
        issues.append(
            {
                "code": "REVIEWS_SECTION_CONTRACT_DRIFT",
                "severity": "ERROR",
                "post_id": str(post_id),
                "title": title,
                "template_type": template_type,
                "language": language,
                "drifts": reviews_drifts,
            }
        )

    # Regression 3: Leaked Central (tours.dev.mad4b.com) URLs on tenant sites
    if site_origin and "tours.dev.mad4b.com" not in site_origin:
        leaked = audit_foreign_central_urls(elements, site_origin=site_origin)
        if leaked:
            issues.append(
                {
                    "code": "FOREIGN_CENTRAL_URL_LEAK",
                    "severity": "ERROR",
                    "post_id": str(post_id),
                    "title": title,
                    "template_type": template_type,
                    "language": language,
                    "urls": leaked,
                }
            )

    return issues


def extract_documents_from_projected_plan(plan_doc: dict[str, Any]) -> list[dict[str, Any]]:
    """Read-only adapter for candidate projected-document-identity JSON files
    (e.g. runs/elementor-projected-document-identity-v1-20261217-1751/candidate/*-full-plan.*.json).
    """
    docs: list[dict[str, Any]] = []
    # Support both `rows` dict (snapshot format) and `documents`/`plans` lists
    if isinstance(plan_doc.get("rows"), dict):
        for post_id, row in plan_doc["rows"].items():
            if isinstance(row, dict) and isinstance(row.get("data"), list):
                docs.append(
                    {
                        "post_id": str(post_id),
                        "title": str(row.get("title") or row.get("slug") or post_id),
                        "template_type": str(row.get("template_type") or row.get("kind") or "unknown"),
                        "language": row.get("language"),
                        "data": row["data"],
                    }
                )
    for list_key in ("documents", "plans", "items"):
        entries = plan_doc.get(list_key)
        if isinstance(entries, list):
            for entry in entries:
                if not isinstance(entry, dict):
                    continue
                data = entry.get("data") or entry.get("target_data") or entry.get("projected_data")
                if isinstance(data, list):
                    docs.append(
                        {
                            "post_id": str(entry.get("target_id") or entry.get("post_id") or entry.get("id") or "unknown"),
                            "title": str(entry.get("title") or entry.get("slug") or "unknown"),
                            "template_type": str(entry.get("template_type") or entry.get("kind") or "unknown"),
                            "language": entry.get("language"),
                            "data": data,
                        }
                    )
    return docs


def evaluate_elementor_widget_parity(documents: list[dict[str, Any]]) -> dict[str, Any]:
    issues: list[dict[str, Any]] = []
    for doc in documents:
        issues.extend(
            audit_elementor_tree_widget_settings(
                post_id=doc.get("post_id", "unknown"),
                title=doc.get("title", ""),
                template_type=doc.get("template_type", "unknown"),
                language=doc.get("language"),
                elements=doc.get("data", []),
            )
        )
    return {
        "check": "elementor_widget_settings_parity",
        "status": "DRIFT" if issues else "PASS",
        "documents_scanned": len(documents),
        "issues": issues,
    }


def evaluate_tenant_compliance_closure(
    state: dict[str, Any],
    expected_languages: tuple[str, ...] = EXPECTED_LANGUAGES,
) -> dict[str, Any]:
    """Verify 6-language WPML Legal + Image Attribution pages, media_rights CCT schema, and footer shortcode."""
    expected_set = set(expected_languages)
    issues: list[dict[str, Any]] = []

    for key in ("privacy_policy", "terms_conditions", "image_attribution"):
        group = state.get(key) or {}
        langs = set(group.get("published_languages") or [])
        missing_langs = sorted(expected_set - langs)
        if not group.get("option_bound", True):
            issues.append({"code": f"{key.upper()}_OPTION_UNBOUND", "missing_languages": missing_langs})
        if missing_langs:
            issues.append({"code": f"{key.upper()}_MISSING_LANGUAGES", "missing_languages": missing_langs})

    cct = state.get("media_rights_cct") or {}
    if not cct.get("table_exists"):
        issues.append({"code": "MEDIA_RIGHTS_TABLE_MISSING"})
    if not cct.get("cct_registered"):
        issues.append({"code": "MEDIA_RIGHTS_CCT_UNREGISTERED"})
    if cct.get("central_demo_rows_detected"):
        issues.append({"code": "MEDIA_RIGHTS_CENTRAL_DEMO_ROWS_LEAKED", "count": cct.get("central_demo_rows_detected")})

    footer = state.get("footer_legal_shortcode") or {}
    required_links = ("privacy", "terms", "cookie_settings", "image_credits")
    missing_links = [k for k in required_links if not footer.get(k)]
    if missing_links:
        issues.append({"code": "FOOTER_LEGAL_SHORTCODE_INCOMPLETE", "missing_links": missing_links})

    return {
        "check": "tenant_legal_consent_media_rights_closure",
        "status": "DRIFT" if issues else "PASS",
        "issues": issues,
        "summary": {
            "privacy_langs": sorted(set((state.get("privacy_policy") or {}).get("published_languages") or [])),
            "terms_langs": sorted(set((state.get("terms_conditions") or {}).get("published_languages") or [])),
            "image_attribution_langs": sorted(set((state.get("image_attribution") or {}).get("published_languages") or [])),
            "media_rights_table": bool(cct.get("table_exists")),
            "media_rights_cct": bool(cct.get("cct_registered")),
            "footer_links_present": [k for k in required_links if footer.get(k)],
        },
    }


def evaluate_payment_compliance_gate(state: dict[str, Any]) -> dict[str, Any]:
    """Enforce Visa/Mastercard acceptance-mark policy:
    - Marks must be present as valid assets.
    - On `production`, showing card marks while zero card gateways are enabled is a HARD FAIL (`BLOCKED_FOR_PRODUCTION`).
    - On `staging`/`development`, emit a non-blocking warning (`STAGING_WARNING_GATEWAY_INACTIVE`).
    """
    env = str(state.get("environment") or "production").lower()
    marks_visible = bool(state.get("card_marks_visible"))
    visa_ok = bool(state.get("visa_asset_present"))
    mc_ok = bool(state.get("mastercard_asset_present"))
    enabled_gateways = [str(g) for g in (state.get("enabled_gateways") or [])]

    card_gateways = [
        g for g in enabled_gateways
        if any(kw in g.lower() for kw in CARD_GATEWAY_KEYWORDS)
    ]

    issues: list[str] = []
    if marks_visible and not visa_ok:
        issues.append("VISA_ASSET_MISSING")
    if marks_visible and not mc_ok:
        issues.append("MASTERCARD_ASSET_MISSING")

    if marks_visible and not card_gateways:
        if env == "production":
            status = "BLOCKED_FOR_PRODUCTION"
            issues.append("CARD_MARKS_SHOWN_WITHOUT_ACTIVE_CARD_GATEWAY")
        else:
            status = "STAGING_WARNING_GATEWAY_INACTIVE"
    elif issues:
        status = "DRIFT"
    else:
        status = "PASS"

    return {
        "check": "payment_marks_compliance_gate",
        "status": status,
        "environment": env,
        "card_marks_visible": marks_visible,
        "visa_asset_present": visa_ok,
        "mastercard_asset_present": mc_ok,
        "enabled_gateways": enabled_gateways,
        "active_card_gateways": card_gateways,
        "issues": issues,
    }


# ---------------------------------------------------------------------------
# Live transport helpers (Central Docker container + enrolled SSH targets)
# ---------------------------------------------------------------------------

def _find_central_container(origin: str = CENTRAL_ORIGIN) -> str:
    ps = subprocess.run(
        ["docker", "ps", "--format", "{{.Names}}"],
        capture_output=True,
        text=True,
        check=True,
        timeout=20,
    ).stdout.splitlines()
    matches: list[str] = []
    for name in ps:
        if not name.startswith("php-"):
            continue
        cp = subprocess.run(
            ["docker", "exec", name, "wp", "--path=/var/www/html", "--skip-plugins", "--skip-themes", "option", "get", "home"],
            capture_output=True,
            text=True,
            timeout=20,
        )
        if cp.returncode == 0 and cp.stdout.strip().rstrip("/") == origin.rstrip("/"):
            matches.append(name)
    if len(matches) != 1:
        raise RuntimeError(f"CENTRAL_CONTAINER_RESOLUTION_FAILED:{matches}")
    return matches[0]


def _read_central_mu_bytes(paths: list[str]) -> tuple[dict[str, bytes], dict[str, str | None]]:
    container = _find_central_container()
    raw: dict[str, bytes] = {}
    digests: dict[str, str | None] = {}
    for rel in paths:
        cp = subprocess.run(
            ["docker", "exec", container, "cat", f"/var/www/html/wp-content/mu-plugins/{rel}"],
            capture_output=True,
            timeout=30,
        )
        if cp.returncode == 0:
            raw[rel] = cp.stdout
            digests[rel] = hashlib.sha256(cp.stdout).hexdigest()
        else:
            digests[rel] = None
    return raw, digests


def _collect_target_snapshot(site: str, mu_paths: list[str]) -> dict[str, Any]:
    shadow_paths = []
    for pair in LEGACY_SHADOW_PAIRS:
        shadow_paths.append(pair["canonical"])
        shadow_paths.append(pair["shadow"])
    shadow_paths = list(dict.fromkeys(shadow_paths))

    php = r"""
global $wpdb;
$mu_paths = __MU_PATHS__;
$shadow_paths = __SHADOW_PATHS__;

$mu_digests = [];
foreach ($mu_paths as $rel) {
    $p = WPMU_PLUGIN_DIR . '/' . $rel;
    $mu_digests[$rel] = is_file($p) ? hash_file('sha256', $p) : null;
}

$shadow_digests = [];
foreach ($shadow_paths as $rel) {
    $p = ABSPATH . ltrim($rel, '/');
    $shadow_digests[$rel] = is_file($p) ? hash_file('sha256', $p) : null;
}

// Elementor footer & single-tour templates
$tpl_rows = $wpdb->get_results("
    SELECT p.ID, p.post_title, tm.meta_value AS tpl_type, ed.meta_value AS edata, icl.language_code
    FROM {$wpdb->posts} p
    INNER JOIN {$wpdb->postmeta} ed ON ed.post_id = p.ID AND ed.meta_key = '_elementor_data'
    LEFT JOIN {$wpdb->postmeta} tm ON tm.post_id = p.ID AND tm.meta_key = '_elementor_template_type'
    LEFT JOIN {$wpdb->prefix}icl_translations icl ON icl.element_id = p.ID AND icl.element_type = CONCAT('post_', p.post_type)
    WHERE p.post_type = 'elementor_library' AND p.post_status = 'publish'
      AND (tm.meta_value IN ('footer', 'single-post', 'single') OR LOWER(p.post_title) LIKE '%footer%')
", ARRAY_A);
$elementor_docs = [];
foreach ($tpl_rows as $r) {
    $decoded = json_decode((string)$r['edata'], true);
    if (is_array($decoded)) {
        $elementor_docs[] = [
            'post_id' => (string)$r['ID'],
            'title' => (string)$r['post_title'],
            'template_type' => (string)($r['tpl_type'] ?: 'unknown'),
            'language' => $r['language_code'] ?: null,
            'data' => $decoded,
        ];
    }
}

// Helper: published WPML languages for a page ID
$wpml_langs_for = function($post_id) use ($wpdb) {
    $post_id = (int)$post_id;
    if ($post_id <= 0) return [];
    $trid = $wpdb->get_var($wpdb->prepare(
        "SELECT trid FROM {$wpdb->prefix}icl_translations WHERE element_id=%d AND element_type='post_page'",
        $post_id
    ));
    if (!$trid) {
        $p = get_post($post_id);
        return ($p && $p->post_status === 'publish') ? ['en'] : [];
    }
    $rows = $wpdb->get_col($wpdb->prepare(
        "SELECT icl.language_code FROM {$wpdb->prefix}icl_translations icl
         INNER JOIN {$wpdb->posts} p ON p.ID = icl.element_id
         WHERE icl.trid=%d AND icl.element_type='post_page' AND p.post_status='publish'",
        $trid
    ));
    return array_values(array_unique(array_filter($rows)));
};

$privacy_id = (int)get_option('wp_page_for_privacy_policy', 0);
$terms_id = (int)get_option('woocommerce_terms_page_id', 0);
$img_attr_id = (int)$wpdb->get_var("
    SELECT ID FROM {$wpdb->posts}
    WHERE post_type='page' AND post_status='publish'
      AND (post_name='image-attribution' OR post_content LIKE '%[mad4b_media_credits%')
    ORDER BY ID ASC LIMIT 1
");

// JetEngine media_rights CCT
$cct_table = $wpdb->prefix . 'jet_cct_media_rights';
$table_exists = ($wpdb->get_var($wpdb->prepare("SHOW TABLES LIKE %s", $cct_table)) === $cct_table);
$cct_registered = false;
if (class_exists('Jet_Engine\\Modules\\Custom_Content_Types\\Module', false)) {
    $mgr = \Jet_Engine\Modules\Custom_Content_Types\Module::instance()->manager;
    $cct_registered = $mgr ? (bool)$mgr->get_content_types('media_rights') : false;
}
$demo_rows = 0;
if ($table_exists) {
    $demo_rows = (int)$wpdb->get_var("SELECT COUNT(*) FROM `{$cct_table}` WHERE CAST(source_url AS CHAR) LIKE '%tours.dev.mad4b.com%'");
}

// Render [mad4b_footer_legal]
$footer_html = shortcode_exists('mad4b_footer_legal') ? do_shortcode('[mad4b_footer_legal]') : '';
$footer_lc = strtolower($footer_html);

// Payment marks + WooCommerce gateways
$uploads = wp_get_upload_dir();
$basedir = rtrim((string)($uploads['basedir'] ?? ''), '/');
$visa_asset = is_file(WP_PLUGIN_DIR . '/woocommerce/assets/images/icons/credit-cards/visa.png')
    || is_file(WP_PLUGIN_DIR . '/woocommerce/assets/images/icons/credit-cards/visa.svg')
    || (bool)glob($basedir . '/*/*/*visa*.png')
    || (bool)glob($basedir . '/*/*visa*.png')
    || (bool)glob($basedir . '/mad4b-payment-icons/*visa*.png');
$mc_asset = is_file(WP_PLUGIN_DIR . '/woocommerce/assets/images/icons/credit-cards/mastercard.png')
    || is_file(WP_PLUGIN_DIR . '/woocommerce/assets/images/icons/credit-cards/mastercard.svg')
    || (bool)glob($basedir . '/*/*/*mastercard*.png')
    || (bool)glob($basedir . '/*/*mastercard*.png')
    || (bool)glob($basedir . '/mad4b-payment-icons/*mastercard*.png');

$enabled_gateways = [];
if (function_exists('WC') && WC() && WC()->payment_gateways()) {
    foreach (WC()->payment_gateways()->get_available_payment_gateways() as $gid => $gw) {
        $enabled_gateways[] = (string)$gid;
    }
}

$footer_has_payment_marks = (bool)$wpdb->get_var("
    SELECT COUNT(*) FROM {$wpdb->posts} p
    INNER JOIN {$wpdb->postmeta} ed ON ed.post_id = p.ID AND ed.meta_key = '_elementor_data'
    LEFT JOIN {$wpdb->postmeta} tm ON tm.post_id = p.ID AND tm.meta_key = '_elementor_template_type'
    WHERE p.post_type='elementor_library' AND p.post_status='publish'
      AND (tm.meta_value='footer' OR LOWER(p.post_title) LIKE '%footer%')
      AND (LOWER(ed.meta_value) LIKE '%visa%' OR LOWER(ed.meta_value) LIKE '%mastercard%' OR LOWER(ed.meta_value) LIKE '%mad4b_footer_payment%')
");

echo 'MAD4B_UX_COMPLIANCE:' . wp_json_encode([
    'site' => home_url('/'),
    'environment' => wp_get_environment_type(),
    'mu_digests' => $mu_digests,
    'shadow_digests' => $shadow_digests,
    'elementor_docs' => $elementor_docs,
    'compliance' => [
        'privacy_policy' => ['option_bound' => $privacy_id > 0, 'page_id' => $privacy_id, 'published_languages' => $wpml_langs_for($privacy_id)],
        'terms_conditions' => ['option_bound' => $terms_id > 0, 'page_id' => $terms_id, 'published_languages' => $wpml_langs_for($terms_id)],
        'image_attribution' => ['option_bound' => $img_attr_id > 0, 'page_id' => $img_attr_id, 'published_languages' => $wpml_langs_for($img_attr_id)],
        'media_rights_cct' => [
            'table_exists' => $table_exists,
            'cct_registered' => $cct_registered,
            'central_demo_rows_detected' => $demo_rows,
        ],
        'footer_legal_shortcode' => [
            'registered' => shortcode_exists('mad4b_footer_legal'),
            'privacy' => (strpos($footer_lc, 'privacy') !== false),
            'terms' => (strpos($footer_lc, 'terms') !== false),
            'cookie_settings' => (strpos($footer_lc, 'cookie') !== false || strpos($footer_lc, 'mad4b-consent') !== false),
            'image_credits' => (strpos($footer_lc, 'image') !== false || strpos($footer_lc, 'credit') !== false || strpos($footer_lc, 'attribution') !== false),
        ],
    ],
    'payment' => [
        'environment' => wp_get_environment_type(),
        'card_marks_visible' => $footer_has_payment_marks,
        'visa_asset_present' => $visa_asset,
        'mastercard_asset_present' => $mc_asset,
        'enabled_gateways' => $enabled_gateways,
    ],
]);
"""
    php = php.replace("__MU_PATHS__", json.dumps(mu_paths)).replace("__SHADOW_PATHS__", json.dumps(shadow_paths))
    return census(site, php, "MAD4B_UX_COMPLIANCE:")


def sync_mu_bundle(site: str, missing_or_drifted: list[str], source_bytes: dict[str, bytes]) -> dict[str, Any]:
    """Explicit `--apply` helper: atomically stage, lint PHP/JSON, install, and SHA-256 verify MU bundle files."""
    if not missing_or_drifted:
        return {"site": site, "synced": [], "status": "NO_OP"}
    resolved = resolve_target(site)
    if resolved.environment == "production":
        raise RuntimeError(f"REFUSE_PRODUCTION_MUTATION:{site}")
    remote = load(TRANSPORT_ROOT / "registry-remote-v1/registry_remote.py")
    ssh, host, _, _ = remote.ssh_base(resolved.transport)
    target_mu = resolved.root.rstrip("/") + "/wp-content/mu-plugins"

    with io.BytesIO() as buf:
        with tarfile.open(fileobj=buf, mode="w:gz") as tar:
            for rel in missing_or_drifted:
                content = source_bytes[rel]
                info = tarfile.TarInfo(rel)
                info.size = len(content)
                info.mode = 0o644
                tar.addfile(info, io.BytesIO(content))
        payload = buf.getvalue()

    quoted_files = " ".join(shlex.quote(f) for f in missing_or_drifted)
    script = (
        f"set -eu; test -d {shlex.quote(target_mu)}; "
        f"stage=$(mktemp -d {shlex.quote(resolved.root.rstrip('/') + '/wp-content')}/.mad4b-mu-bundle.XXXXXX); "
        f"trap 'rm -rf \"$stage\"' EXIT; "
        f"tar -xz -C \"$stage\"; "
        f"for f in {quoted_files}; do "
        f"  case \"$f\" in *.php) php -l \"$stage/$f\" >/dev/null ;; *.json) python3 -m json.tool \"$stage/$f\" >/dev/null ;; esac; "
        f"done; "
        f"for f in {quoted_files}; do "
        f"  mkdir -p {shlex.quote(target_mu)}/\"$(dirname \"$f\")\"; "
        f"  cp \"$stage/$f\" {shlex.quote(target_mu)}/\"$f\"; "
        f"  cmp -s \"$stage/$f\" {shlex.quote(target_mu)}/\"$f\"; "
        f"done; printf 'SYNCED_OK\\n'"
    )
    cp = subprocess.run(ssh + [host, script], input=payload, capture_output=True, timeout=120)
    if cp.returncode != 0:
        raise RuntimeError(f"MU_BUNDLE_SYNC_FAILED:{site}:{cp.stderr.decode(errors='replace')[-400:]}")
    return {"site": site, "synced": missing_or_drifted, "status": "SYNCED_OK"}


def flush_site_caches(site: str) -> dict[str, Any]:
    """Unified post-reconcile cache closure: WP Object Cache + LiteSpeed + Elementor CSS/Element cache."""
    resolved = resolve_target(site)
    if resolved.environment == "production":
        raise RuntimeError(f"REFUSE_PRODUCTION_CACHE_FLUSH:{site}")
    php = r"""
$out = ['site' => home_url('/'), 'wp_object_cache' => false, 'litespeed' => false, 'elementor_files' => false];
if (function_exists('wp_cache_flush')) {
    $out['wp_object_cache'] = (bool)wp_cache_flush();
}
if (has_action('litespeed_purge_all') || defined('LSCWP_V')) {
    do_action('litespeed_purge_all');
    $out['litespeed'] = true;
}
$ht_path = rtrim(ABSPATH, '/') . '/.htaccess';
$out['htaccess_guard'] = 'missing';
if (is_file($ht_path) && is_readable($ht_path)) {
    $ht_orig = (string)file_get_contents($ht_path);
    $ht_fixed = str_replace(['RewriteBase /es/', 'RewriteRule . /es/index.php [L]'], ['RewriteBase /', 'RewriteRule . /index.php [L]'], $ht_orig);
    if ($ht_fixed !== $ht_orig && is_writable($ht_path)) {
        file_put_contents($ht_path, $ht_fixed, LOCK_EX);
        $out['htaccess_guard'] = 'repaired';
    } else {
        $out['htaccess_guard'] = ($ht_fixed === $ht_orig) ? 'clean' : 'unwritable_dirty';
    }
}
if (class_exists('\\Elementor\\Plugin') && isset(\Elementor\Plugin::$instance->files_manager)) {
    \Elementor\Plugin::$instance->files_manager->clear_cache();
    $out['elementor_files'] = true;
}
echo 'MAD4B_CACHE_CLOSURE:' . wp_json_encode($out);
"""
    return census(site, php, "MAD4B_CACHE_CLOSURE:")


def run_audit(
    targets: list[str],
    *,
    projected_plan_paths: list[str] | None = None,
    apply_mu_sync: bool = False,
    flush_cache: bool = False,
) -> dict[str, Any]:
    mu_paths = expected_mu_relative_paths()
    source_bytes, source_digests = _read_central_mu_bytes(mu_paths)

    plan_reports: list[dict[str, Any]] = []
    for p in (projected_plan_paths or []):
        plan_path = Path(p)
        plan_doc = json.loads(plan_path.read_text(encoding="utf-8"))
        docs = extract_documents_from_projected_plan(plan_doc)
        plan_reports.append(
            {
                "plan_path": str(plan_path),
                "result": evaluate_elementor_widget_parity(docs),
            }
        )

    site_reports: list[dict[str, Any]] = []
    for site in targets:
        snap = _collect_target_snapshot(site, mu_paths)
        mu_res = evaluate_mu_bundle_parity(source_digests, snap["mu_digests"])
        shadow_res = evaluate_legacy_bridge_shadowing(snap["shadow_digests"])
        elementor_res = evaluate_elementor_widget_parity(snap["elementor_docs"])
        compliance_res = evaluate_tenant_compliance_closure(snap["compliance"])
        payment_res = evaluate_payment_compliance_gate(snap["payment"])

        actions: list[dict[str, Any]] = []
        if apply_mu_sync and mu_res["status"] != "PASS":
            to_sync = list(mu_res["missing_in_target"]) + [d["path"] for d in mu_res["drifted"]]
            if to_sync:
                actions.append(sync_mu_bundle(site, to_sync, source_bytes))
                # Re-verify after sync
                snap = _collect_target_snapshot(site, mu_paths)
                mu_res = evaluate_mu_bundle_parity(source_digests, snap["mu_digests"])

        if flush_cache:
            actions.append({"action": "cache_closure", "receipt": flush_site_caches(site)})

        checks = [mu_res, shadow_res, elementor_res, compliance_res, payment_res]
        blocking = [c["check"] for c in checks if c["status"] in ("DRIFT", "BLOCKED_FOR_PRODUCTION")]
        warnings = [c["check"] for c in checks if c["status"] == "STAGING_WARNING_GATEWAY_INACTIVE"]

        site_reports.append(
            {
                "target": site,
                "site": snap["site"],
                "environment": snap["environment"],
                "overall_status": "PASS" if not blocking else "DRIFT",
                "blocking_checks": blocking,
                "warning_checks": warnings,
                "checks": {c["check"]: c for c in checks},
                "actions": actions,
            }
        )

    return {
        "contract": "mad4b.tenant-ux-compliance-reconcile.v1",
        "generated_at": datetime.now(timezone.utc).isoformat(),
        "source_origin": CENTRAL_ORIGIN,
        "mutation_performed": bool(apply_mu_sync or flush_cache),
        "projected_plans": plan_reports,
        "targets": site_reports,
    }


def main(argv: list[str] | None = None) -> int:
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument(
        "--target",
        action="append",
        dest="targets",
        help="Enrolled target identifier (repeatable), e.g. all-royal-egypt:staging",
    )
    parser.add_argument(
        "--projected-plan",
        action="append",
        default=[],
        help="Optional candidate projected-document-identity JSON plan to audit read-only",
    )
    parser.add_argument(
        "--apply-mu-sync",
        action="store_true",
        help="Explicitly sync missing/drifted MU bundle files + companion assets to non-production targets",
    )
    parser.add_argument(
        "--flush-cache",
        action="store_true",
        help="Explicitly flush WP Object Cache + LiteSpeed + Elementor CSS/Element cache on non-production targets",
    )
    parser.add_argument("--report", help="Write JSON report atomically to this path")
    args = parser.parse_args(argv)

    targets = args.targets or ["all-royal-egypt:staging", "egypt-tour-gates:staging"]
    report = run_audit(
        targets,
        projected_plan_paths=args.projected_plan,
        apply_mu_sync=args.apply_mu_sync,
        flush_cache=args.flush_cache,
    )
    if args.report:
        atomic_json(Path(args.report), report)
    print(json.dumps(report, ensure_ascii=False, indent=2))
    has_blocking = any(t["blocking_checks"] for t in report["targets"]) or any(
        p["result"]["status"] != "PASS" for p in report["projected_plans"]
    )
    return 2 if has_blocking else 0


if __name__ == "__main__":
    raise SystemExit(main())
