"""Shared post-apply safety guards & contract audits for MAD4B company reconciliation runtime."""
from __future__ import annotations

import json
import re
import subprocess
from pathlib import Path
from typing import Any

HTACCESS_WPML_GUARD_PHP = r"""
$htaccess_guard = 'missing';
$ht_path = rtrim(ABSPATH, '/') . '/.htaccess';
if (is_file($ht_path) && is_readable($ht_path)) {
    $ht_orig = file_get_contents($ht_path);
    $ht_fixed = str_replace(
        ['RewriteBase /es/', 'RewriteRule . /es/index.php [L]'],
        ['RewriteBase /', 'RewriteRule . /index.php [L]'],
        (string)$ht_orig
    );
    if ($ht_fixed !== $ht_orig && is_writable($ht_path)) {
        file_put_contents($ht_path, $ht_fixed, LOCK_EX);
        $htaccess_guard = 'repaired';
    } else {
        $htaccess_guard = ($ht_fixed === $ht_orig) ? 'clean' : 'unwritable_dirty';
    }
}
"""

def htaccess_wpml_guard_shell(wp_root: str) -> str:
    """Return a safe shell snippet repairing WPML /es/ .htaccess corruption after LiteSpeed purge."""
    ht = wp_root.rstrip("/") + "/.htaccess"
    return (
        f"if [ -f {ht!r} ]; then "
        f"sed -i 's|RewriteBase /es/|RewriteBase /|g; s|RewriteRule \\. /es/index\\.php \\[L\\]|RewriteRule . /index.php [L]|g' {ht!r}; "
        f"fi"
    )

CAS_POSTMETA_FALLBACK_PHP = r"""
function mad4b_cas_update_elementor_data(int $pid, string $new_raw): string {
    global $wpdb;
    $row = $wpdb->get_row($wpdb->prepare(
        "SELECT meta_id, meta_value FROM {$wpdb->postmeta} WHERE post_id=%d AND meta_key='_elementor_data' ORDER BY meta_id ASC LIMIT 1",
        $pid
    ), ARRAY_A);
    update_post_meta($pid, '_elementor_data', wp_slash($new_raw));
    $rb = (string)get_post_meta($pid, '_elementor_data', true);
    if ($rb === $new_raw) {
        delete_post_meta($pid, '_elementor_css');
        return 'update_post_meta';
    }
    if (!$row) {
        return 'missing_row';
    }
    $cas = $wpdb->query($wpdb->prepare(
        "UPDATE {$wpdb->postmeta} SET meta_value=%s WHERE meta_id=%d AND BINARY meta_value=BINARY %s",
        $new_raw, (int)$row['meta_id'], $row['meta_value']
    ));
    clean_post_cache($pid);
    delete_post_meta($pid, '_elementor_css');
    return ($cas === 1) ? 'direct_cas_fallback' : 'cas_failed';
}
"""

CAS_PUBLISH_ELEMENTOR_POST_PHP = r"""
function mad4b_publish_elementor_draft(int $pid): bool {
    global $wpdb;
    if (get_post_status($pid) === 'publish') {
        return true;
    }
    $r = wp_update_post(['ID' => $pid, 'post_status' => 'publish'], true);
    if (!is_wp_error($r) && get_post_status($pid) === 'publish') {
        return true;
    }
    // Fallback for Elementor-only templates where post_title/content/excerpt are empty
    $wpdb->query($wpdb->prepare("UPDATE {$wpdb->posts} SET post_status='publish' WHERE ID=%d AND post_status='draft'", $pid));
    clean_post_cache($pid);
    return get_post_status($pid) === 'publish';
}
"""

RESPONSIVE_SUFFIXES = (
    "_mobile", "_tablet", "_widescreen", "_laptop", "_mobile_extra", "_tablet_extra",
)
REF_KEYS = ("template_id", "item_template_id", "listing_id", "lisitng_id", "filter_id", "popup_id")
CENTRAL_URL_RE = re.compile(r"https?://tours\.dev\.mad4b\.com/[^\s\"'<>\\,]+")


def _iter_nodes(nodes: Any):
    if not isinstance(nodes, list):
        return
    for el in nodes:
        if not isinstance(el, dict):
            continue
        yield el
        children = el.get("elements")
        if isinstance(children, list):
            yield from _iter_nodes(children)


def audit_reviews_section_contract(elements: Any) -> list[str]:
    """Return contract drift codes if the document contains mad4b-role-reviews-section."""
    has_reviews_root = False
    drifts: list[str] = []
    for el in _iter_nodes(elements):
        s = el.get("settings") if isinstance(el.get("settings"), dict) else {}
        cls = str(s.get("css_classes") or "")
        if "mad4b-role-reviews-section" in cls:
            has_reviews_root = True
            if s.get("flex_direction") != "column":
                drifts.append("flex_direction_not_column")
        if "mad4b-role-reviews-gallery-container" in cls:
            if s.get("jedv_enabled") != "yes":
                drifts.append("gallery_jedv_disabled")
        children = el.get("elements") if isinstance(el.get("elements"), list) else []
        if any(isinstance(c, dict) and c.get("widgetType") == "nested-tabs" for c in children):
            if s.get("jedv_enabled") != "yes":
                drifts.append("tabs_jedv_disabled")
            if s.get("jedv_relation") != "OR":
                drifts.append("tabs_jedv_relation_not_OR")
            conds = s.get("jedv_conditions") if isinstance(s.get("jedv_conditions"), list) else []
            has_qid = any(
                isinstance(c, dict)
                and c.get("jedv_condition") == "query-has-items"
                and str(c.get("query_id") or "").strip() != ""
                for c in conds
            )
            if not has_qid:
                drifts.append("tabs_missing_query_id")
    return sorted(set(drifts)) if has_reviews_root else []


def audit_foreign_central_urls(elements: Any, site_origin: str | None = None) -> list[str]:
    """Detect leaked tours.dev.mad4b.com URLs inside Elementor JSON on non-Central sites."""
    if site_origin and "tours.dev.mad4b.com" in site_origin:
        return []
    raw = json.dumps(elements, ensure_ascii=False).replace("\\/", "/")
    return sorted(set(CENTRAL_URL_RE.findall(raw)))


def audit_elementor_breakpoints_parity(en_elements: Any, translated_elements: Any) -> list[dict[str, Any]]:
    """Compare responsive breakpoint keys on matching Elementor element IDs (EN vs translated)."""
    en_map = {str(el.get("id")): (el.get("settings") or {}) for el in _iter_nodes(en_elements) if el.get("id")}
    drifts: list[dict[str, Any]] = []
    for el in _iter_nodes(translated_elements):
        eid = str(el.get("id") or "")
        if not eid or eid not in en_map:
            continue
        en_s = en_map[eid]
        tr_s = el.get("settings") if isinstance(el.get("settings"), dict) else {}
        if not isinstance(en_s, dict):
            continue
        for k, v in en_s.items():
            if any(k.endswith(suf) for suf in RESPONSIVE_SUFFIXES):
                if tr_s.get(k) != v:
                    drifts.append({"element_id": eid, "key": k, "en": v, "translated": tr_s.get(k)})
    return drifts


def audit_elementor_tree_broken_refs(
    elements: Any,
    existing_ids: set[int],
    published_ids: set[int] | None = None,
) -> list[dict[str, Any]]:
    """Detect missing or unpublished template/listing/lisitng/popup ID references."""
    broken: list[dict[str, Any]] = []
    for el in _iter_nodes(elements):
        s = el.get("settings") if isinstance(el.get("settings"), dict) else {}
        eid = str(el.get("id") or "")
        for key in REF_KEYS:
            val = s.get(key)
            if val is None or val == "":
                continue
            try:
                ref_id = int(val)
            except (TypeError, ValueError):
                continue
            if ref_id <= 0:
                continue
            if ref_id not in existing_ids:
                broken.append({"element_id": eid, "key": key, "ref_id": ref_id, "reason": "missing"})
            elif published_ids is not None and ref_id not in published_ids:
                broken.append({"element_id": eid, "key": key, "ref_id": ref_id, "reason": "not_published"})
    return broken


def run_four_site_elementor_integrity_gate(
    audit_script: str = "/opt/hostinger-shell-mcp/reconciliation-work/elementor_template_integrity_audit.py",
    timeout_seconds: int = 180,
) -> dict[str, Any]:
    """Run the 4-site Elementor integrity & breakpoint auditor and return structured closure."""
    script_path = Path(audit_script)
    if not script_path.is_file():
        return {"ok": False, "error": f"AUDIT_SCRIPT_MISSING:{audit_script}", "sites": []}
    proc = subprocess.run(
        ["python3", str(script_path)],
        text=True,
        capture_output=True,
        timeout=timeout_seconds,
    )
    sites = json.loads(proc.stdout) if proc.stdout.strip().startswith("[") else []
    return {
        "ok": proc.returncode == 0,
        "exit_code": proc.returncode,
        "sites": sites,
        "stderr_tail": proc.stderr[-500:] if proc.stderr else "",
    }


MCTDA01_ALLOWED_SLUG_HINTS = ("combined-tours", "multi-country", "multi_country")
MCTDA01_FORBIDDEN_SLUG_HINTS = ("half-day", "day-tours", "discover-the-nile", "nile-cruise")
RETIRED_SHADOWING_MU_PLUGINS = ("mad4b-homepage-featured-policy.php",)
REQUIRED_MU_PLUGINS = ("mad4b-jsf-destination-activation-v1.php",)


def audit_tax_query_terms_contract(
    elements: Any,
    valid_terms_by_tax: dict[str, dict[int, str | None]],
    doc_lang: str | None = None,
) -> list[dict[str, Any]]:
    """Verify every jet-listing-grid posts_query tax_query_terms ID exists locally and matches doc_lang."""
    drifts: list[dict[str, Any]] = []
    for el in _iter_nodes(elements):
        if el.get("widgetType") != "jet-listing-grid":
            continue
        s = el.get("settings") if isinstance(el.get("settings"), dict) else {}
        if s.get("custom_query") == "yes":
            continue
        pq = s.get("posts_query")
        if not isinstance(pq, list):
            continue
        eid = str(el.get("id") or "")
        for row in pq:
            if not isinstance(row, dict) or row.get("type") != "tax_query":
                continue
            tax = str(row.get("tax_query_taxonomy") or "").strip()
            raw_terms = row.get("tax_query_terms")
            if not tax or raw_terms in (None, "", []):
                continue
            tokens = (
                [str(x).strip() for x in raw_terms if str(x).strip()]
                if isinstance(raw_terms, list)
                else [t.strip() for t in str(raw_terms).split(",") if t.strip()]
            )
            tax_map = valid_terms_by_tax.get(tax, {})
            for tok in tokens:
                if not tok.isdigit():
                    continue
                tid = int(tok)
                if tid not in tax_map:
                    drifts.append({
                        "element_id": eid,
                        "taxonomy": tax,
                        "term_id": tid,
                        "doc_lang": doc_lang,
                        "reason": "missing_term_id",
                    })
                elif doc_lang and tax_map[tid] and tax_map[tid] != doc_lang:
                    drifts.append({
                        "element_id": eid,
                        "taxonomy": tax,
                        "term_id": tid,
                        "term_lang": tax_map[tid],
                        "doc_lang": doc_lang,
                        "reason": "wpml_lang_mismatch",
                    })
    return drifts


def audit_multi_country_visibility_scope(
    elements: Any,
    doc_title: str = "",
    doc_slug: str = "",
    doc_post_type: str = "elementor_library",
    is_allowed_family: bool = False,
) -> list[dict[str, Any]]:
    """Detect unintended mctda01 (active_countries > 1) visibility rules on non-Combined-Tours templates."""
    if is_allowed_family:
        return []
    low = f"{doc_title} {doc_slug}".lower()
    is_combined = any(h in low for h in MCTDA01_ALLOWED_SLUG_HINTS)
    is_home_page = (doc_post_type == "page" and (doc_title.strip().lower() == "home" or doc_slug.strip().lower().startswith("home")))
    if is_combined or is_home_page:
        return []
    leaks: list[dict[str, Any]] = []
    for el in _iter_nodes(elements):
        s = el.get("settings") if isinstance(el.get("settings"), dict) else {}
        conds = s.get("jedv_conditions")
        if not isinstance(conds, list):
            continue
        for c in conds:
            if not isinstance(c, dict):
                continue
            if str(c.get("_id") or "") == "mctda01":
                leaks.append({
                    "element_id": str(el.get("id") or ""),
                    "condition_id": "mctda01",
                    "query_id": str(c.get("query_id") or ""),
                    "doc_title": doc_title,
                    "doc_slug": doc_slug,
                    "reason": "unintended_mctda01_on_non_combined_template",
                })
    return leaks


def audit_jsf_destination_query_vars(filters: list[dict[str, Any]]) -> list[dict[str, Any]]:
    """Verify published JetSmartFilters destination taxonomy filters use _query_var='destinations'."""
    drifts: list[dict[str, Any]] = []
    for f in filters:
        if f.get("post_status", "publish") != "publish":
            continue
        if f.get("_data_source") == "taxonomies" and f.get("_source_taxonomy") == "destinations":
            qv = str(f.get("_query_var") or "").strip()
            if qv != "destinations":
                drifts.append({
                    "filter_id": f.get("ID"),
                    "title": f.get("post_title", ""),
                    "actual_query_var": qv,
                    "expected_query_var": "destinations",
                    "reason": "jsf_destination_query_var_mismatch",
                })
    return drifts


def audit_mu_plugin_conflicts(active_mu_files: list[str]) -> list[dict[str, Any]]:
    """Detect retired shadowing MU-plugins or missing required destination-activation MU-plugins."""
    names = {Path(x).name for x in active_mu_files}
    issues: list[dict[str, Any]] = []
    for bad in RETIRED_SHADOWING_MU_PLUGINS:
        if bad in names:
            issues.append({"file": bad, "reason": "retired_shadowing_mu_plugin_active"})
    for req in REQUIRED_MU_PLUGINS:
        if req not in names:
            issues.append({"file": req, "reason": "required_mu_plugin_missing"})
    return issues


def audit_sticky_containers_missing_parent(elements: Any) -> list[dict[str, Any]]:
    """Detect Elementor containers with sticky='top' missing sticky_parent='yes'."""
    issues: list[dict[str, Any]] = []
    for el in _iter_nodes(elements):
        if el.get("elType") != "container":
            continue
        s = el.get("settings") if isinstance(el.get("settings"), dict) else {}
        if s.get("sticky") == "top" and s.get("sticky_parent") != "yes":
            issues.append({"element_id": str(el.get("id") or ""), "sticky": "top", "sticky_parent": s.get("sticky_parent") or ""})
    return issues

VALID_SERVICE_VISIBILITY_KEYS = ("tours", "properties", "transportations", "visas")
SEARCH_SURFACE_CSS_MARKER = "MAD4B-SEARCH-SURFACE-V1"


def audit_search_box_modern_contract(elements: Any) -> list[dict[str, Any]]:
    """Detect legacy search boxes lacking jet-ajax-search or mobile responsive settings."""
    issues: list[dict[str, Any]] = []
    has_ajax_search = False
    legacy_select_ids: list[str] = []
    for el in _iter_nodes(elements):
        wt = str(el.get("widgetType") or "")
        eid = str(el.get("id") or "")
        s = el.get("settings") if isinstance(el.get("settings"), dict) else {}
        if wt == "jet-smart-filters-select":
            legacy_select_ids.append(eid)
        if wt == "jet-ajax-search":
            has_ajax_search = True
            if s.get("search_form_responsive_on_mobile") != "yes":
                issues.append({
                    "element_id": eid,
                    "reason": "missing_search_form_responsive_on_mobile",
                    "actual": s.get("search_form_responsive_on_mobile") or "",
                })
        if el.get("elType") == "container" and eid in ("5e7a882", "bc4136e"):
            if not s.get("border_radius_mobile"):
                issues.append({
                    "element_id": eid,
                    "reason": "missing_search_container_border_radius_mobile",
                })
    if legacy_select_ids and not has_ajax_search:
        issues.append({
            "element_id": legacy_select_ids[0],
            "reason": "legacy_search_box_without_jet_ajax_search",
            "legacy_select_ids": legacy_select_ids,
        })
    return issues


def audit_search_taxonomy_sources(
    elements: Any,
    existing_taxonomies: set[str],
) -> list[dict[str, Any]]:
    """Validate every jet-ajax-search search_in_taxonomy_source entry against live taxonomies."""
    issues: list[dict[str, Any]] = []
    for el in _iter_nodes(elements):
        if el.get("widgetType") != "jet-ajax-search":
            continue
        s = el.get("settings") if isinstance(el.get("settings"), dict) else {}
        srcs = s.get("search_in_taxonomy_source")
        if not isinstance(srcs, list):
            continue
        eid = str(el.get("id") or "")
        for tax in srcs:
            slug = str(tax or "").strip()
            if not slug:
                continue
            if slug not in existing_taxonomies:
                issues.append({
                    "element_id": eid,
                    "taxonomy": slug,
                    "reason": "nonexistent_search_taxonomy_source",
                })
    return issues


def audit_service_visibility_policy_contract(
    elements: Any,
    service_activation: dict[str, Any] | None = None,
    required_element_keys: dict[str, str] | None = None,
) -> list[dict[str, Any]]:
    """Validate service_visibility_key values and required bindings against service-activation policy."""
    issues: list[dict[str, Any]] = []
    sa = service_activation if isinstance(service_activation, dict) else {}
    required = required_element_keys or {}
    seen_required: dict[str, str] = {}

    for el in _iter_nodes(elements):
        eid = str(el.get("id") or "")
        s = el.get("settings") if isinstance(el.get("settings"), dict) else {}
        svk = str(s.get("service_visibility_key") or "").strip()
        if eid in required:
            seen_required[eid] = svk
        if svk and svk not in VALID_SERVICE_VISIBILITY_KEYS:
            issues.append({
                "element_id": eid,
                "service_visibility_key": svk,
                "reason": "invalid_service_visibility_key",
            })
        if el.get("widgetType") == "nested-tabs" and isinstance(s.get("tabs"), list):
            for idx, tab in enumerate(s["tabs"]):
                if not isinstance(tab, dict):
                    continue
                tsvk = str(tab.get("service_visibility_key") or "").strip()
                if tsvk and tsvk not in VALID_SERVICE_VISIBILITY_KEYS:
                    issues.append({
                        "element_id": eid,
                        "tab_index": idx,
                        "service_visibility_key": tsvk,
                        "reason": "invalid_tab_service_visibility_key",
                    })
    for req_id, expected_key in required.items():
        actual = seen_required.get(req_id, "")
        if actual != expected_key:
            issues.append({
                "element_id": req_id,
                "expected_key": expected_key,
                "actual_key": actual,
                "reason": "missing_or_mismatched_required_service_visibility_key",
            })
    # Flag conflicting standalone activation vs channel_mode if both are explicitly present
    active_list = sa.get("active_services") if isinstance(sa.get("active_services"), list) else []
    for svc in VALID_SERVICE_VISIBILITY_KEYS:
        mode = str(sa.get(f"{svc}_channel_mode") or "").strip()
        if mode == "disabled" and svc in active_list:
            issues.append({
                "service": svc,
                "channel_mode": mode,
                "reason": "service_active_but_channel_disabled",
            })
    return issues


def audit_additional_css_search_surface(additional_css: str | None) -> bool:
    """Return True if Additional CSS carries the non-native MAD4B-SEARCH-SURFACE-V1 overlay."""
    return SEARCH_SURFACE_CSS_MARKER in (additional_css or "")


FEATURE009_CANONICAL_PHP_SHA256 = "88839d0b0934d1eb997970278c4457e65cf1df9b802ee59deafe09cb1a71b6f8"
FEATURE009_CANONICAL_CSS_SHA256 = "811cf84f51713f76838411813eba7321aedf09b7daf54cc76c18c30c0c0c9a81"
FEATURE009_CANONICAL_JS_SHA256 = "ac33a645c5528abc293ed2b8b5cc7cd7b81f4a8bd34283b95f4aa3f93040e266"


def audit_feature009_mobile_filters_contract(feature009_state: dict[str, Any] | None) -> list[dict[str, Any]]:
    """Validate feature009 mobile archive filter assets and PHP popup-suppression parity."""
    st = feature009_state if isinstance(feature009_state, dict) else {}
    issues: list[dict[str, Any]] = []

    if not bool(st.get("php_exists")):
        issues.append({"component": "feature009_php", "reason": "missing_feature009_php_module"})
    elif bool(st.get("has_native_popup_suppression")) and str(st.get("php_sha256") or "").strip().lower() != FEATURE009_CANONICAL_PHP_SHA256:
        issues.append({"component": "feature009_php", "reason": "feature009_native_popup_suppression_enabled"})

    if not bool(st.get("css_exists")):
        issues.append({"component": "feature009_css", "reason": "missing_feature009_css_asset"})
    if not bool(st.get("js_exists")):
        issues.append({"component": "feature009_js", "reason": "missing_feature009_js_asset"})

    checks = (
        ("feature009_php", "php_sha256", FEATURE009_CANONICAL_PHP_SHA256, "feature009_php_sha256_mismatch"),
        ("feature009_css", "css_sha256", FEATURE009_CANONICAL_CSS_SHA256, "feature009_css_sha256_mismatch"),
        ("feature009_js", "js_sha256", FEATURE009_CANONICAL_JS_SHA256, "feature009_js_sha256_mismatch"),
    )
    for comp, key, expected, reason in checks:
        actual = str(st.get(key) or "").strip().lower()
        if actual and actual != expected:
            issues.append({
                "component": comp,
                "expected_sha256": expected,
                "actual_sha256": actual,
                "reason": reason,
            })

    return issues

# === MEDIA_PERMS_MIME_WRONG_HOST_AND_NOTIFICATION_GUARDS_V1 ===
import hashlib
from urllib.parse import urlparse

TOUR_MEDIA_META_KEYS = (
    "image_vertical",
    "gallery",
    "grid_image_1_middle_upper",
    "grid_image_2",
    "grid_image_3_middle_bottom",
    "grid_image_4_",
)

TERM_MEDIA_META_KEYS: dict[str, tuple[str, ...]] = {
    "tour-types": ("tour_types_image",),
    "destinations": ("featured_image", "thumbnail_id"),
}

EXPECTED_MIME_BY_EXT: dict[str, set[str]] = {
    "jpg": {"image/jpeg"},
    "jpeg": {"image/jpeg"},
    "png": {"image/png"},
    "webp": {"image/webp"},
    "gif": {"image/gif"},
    "avif": {"image/avif"},
    "svg": {"image/svg+xml"},
}

FLEET_KNOWN_HOSTS: tuple[str, ...] = (
    "tours.dev.mad4b.com",
    "staging.allroyalegypt.com",
    "allroyalegypt.com",
    "staging.egypttourgates.com",
    "egypttourgates.com",
    "wayfatours.com",
)

UPLOAD_URL_RE = re.compile(r"https?://([a-zA-Z0-9.-]+)/wp-content/uploads/[^\s\"'<>\\,]+")


def audit_media_permissions_and_mime_contract(
    records: list[dict[str, Any]],
) -> list[dict[str, Any]]:
    """Detect missing files, non-world-readable permissions (HTTP 403 risk), and MIME-vs-extension mismatches (e.g. AVIF in .png/.jpg)."""
    drifts: list[dict[str, Any]] = []
    for rec in records:
        if not isinstance(rec, dict):
            continue
        post_id = rec.get("post_id") or rec.get("term_id") or rec.get("object_id")
        att_id = rec.get("attachment_id")
        path = str(rec.get("file") or rec.get("path") or "")
        exists = rec.get("exists", True)
        if not exists or not path:
            drifts.append({
                "object_id": post_id,
                "attachment_id": att_id,
                "path": path,
                "issue": "missing_file",
                "severity": "high",
            })
            continue

        mode = rec.get("mode")
        world_readable = rec.get("world_readable")
        if world_readable is False or (isinstance(mode, int) and (mode & 0o004) == 0):
            drifts.append({
                "object_id": post_id,
                "attachment_id": att_id,
                "path": path,
                "mode_octal": oct(mode & 0o777) if isinstance(mode, int) else None,
                "issue": "unreadable_permissions_403_risk",
                "severity": "critical",
            })

        ext = path.rsplit(".", 1)[-1].lower() if "." in path else ""
        detected_mime = str(rec.get("detected_mime") or "").strip().lower()
        if ext in EXPECTED_MIME_BY_EXT and detected_mime:
            if detected_mime not in EXPECTED_MIME_BY_EXT[ext]:
                gallery_candidates = [
                    c for c in (rec.get("clean_gallery_candidates") or [])
                    if isinstance(c, dict) and c.get("attachment_id")
                ]
                drifts.append({
                    "object_id": post_id,
                    "attachment_id": att_id,
                    "path": path,
                    "ext": ext,
                    "detected_mime": detected_mime,
                    "issue": "mime_extension_mismatch",
                    "severity": "high",
                    "recommended_action": "fallback_to_clean_gallery_image" if gallery_candidates else "reencode_or_replace_image",
                    "clean_gallery_fallback_count": len(gallery_candidates),
                })
    return drifts


def audit_cross_site_media_urls(
    records: list[dict[str, Any]],
    expected_host: str,
    known_hosts: tuple[str, ...] = FLEET_KNOWN_HOSTS,
) -> list[dict[str, Any]]:
    """Detect foreign fleet host URLs in postmeta/termmeta/Elementor media fields."""
    norm_expected = expected_host.strip().lower().removeprefix("https://").removeprefix("http://").split("/")[0]
    known_set = {h.lower() for h in known_hosts}
    drifts: list[dict[str, Any]] = []
    for rec in records:
        if not isinstance(rec, dict):
            continue
        raw = str(rec.get("value") or "")
        if not raw:
            continue
        unescaped = raw.replace(r"\/", "/")
        for m in UPLOAD_URL_RE.finditer(unescaped):
            host = m.group(1).lower()
            if host != norm_expected and (not known_set or host in known_set):
                drifts.append({
                    "object_id": rec.get("object_id") or rec.get("post_id") or rec.get("term_id"),
                    "meta_key": rec.get("meta_key", ""),
                    "foreign_host": host,
                    "expected_host": norm_expected,
                    "url": m.group(0),
                    "issue": "cross_site_wrong_host_media_url",
                    "severity": "high",
                })
    return drifts


def audit_tour_six_field_and_term_media_contract(
    tour_records: list[dict[str, Any]],
    term_records: list[dict[str, Any]],
) -> dict[str, Any]:
    """Audit published tour 6-field JetEngine media completeness (and WPML trid sibling gaps) plus termmeta featured images."""
    tour_missing: list[dict[str, Any]] = []
    trid_populated: dict[tuple[Any, str], bool] = {}
    for rec in tour_records:
        trid = rec.get("trid")
        fields = rec.get("fields") or {}
        if trid is not None:
            for mk in TOUR_MEDIA_META_KEYS:
                if fields.get(mk):
                    trid_populated[(trid, mk)] = True

    for rec in tour_records:
        post_id = rec.get("post_id")
        lang = rec.get("lang")
        trid = rec.get("trid")
        fields = rec.get("fields") or {}
        for mk in TOUR_MEDIA_META_KEYS:
            val = fields.get(mk)
            if not val:
                tour_missing.append({
                    "post_id": post_id,
                    "lang": lang,
                    "trid": trid,
                    "meta_key": mk,
                    "sibling_has_value": bool(trid is not None and trid_populated.get((trid, mk))),
                    "issue": "tour_media_field_missing",
                })

    term_missing: list[dict[str, Any]] = []
    for rec in term_records:
        tax = str(rec.get("taxonomy") or "")
        req_keys = TERM_MEDIA_META_KEYS.get(tax, ())
        if not req_keys:
            continue
        fields = rec.get("fields") or {}
        has_any = any(bool(fields.get(k)) for k in req_keys)
        if not has_any:
            term_missing.append({
                "term_id": rec.get("term_id"),
                "taxonomy": tax,
                "lang": rec.get("lang"),
                "slug": rec.get("slug"),
                "expected_keys": list(req_keys),
                "issue": "term_featured_image_missing",
            })

    return {
        "ok": len(tour_missing) == 0 and len(term_missing) == 0,
        "tour_missing_count": len(tour_missing),
        "tour_missing": tour_missing[:50],
        "term_missing_count": len(term_missing),
        "term_missing": term_missing[:50],
    }


def _notif_fingerprint(site: str, code: str) -> str:
    return hashlib.sha256(f"{site}|{code}".encode("utf-8")).hexdigest()[:32]


def build_reconciliation_notifications(report: dict[str, Any]) -> list[dict[str, Any]]:
    """Transform a fleet health / runtime contracts report into deduplicated Control Plane MCP notification payloads."""
    notifications: list[dict[str, Any]] = []
    ts = str(report.get("timestamp_utc") or "")

    rc = (report.get("runtime_contracts") or {}).get("sites") or {}
    for site_key, sdata in rc.items():
        if not isinstance(sdata, dict) or sdata.get("skipped"):
            continue
        checks = [
            ("media_permissions_drifts_count", "media_permission_403_risk", "critical",
             "Upload file permissions drift (HTTP 403 risk)", "media_permissions_drifts"),
            ("media_mime_drifts_count", "media_mime_extension_mismatch", "high",
             "Media MIME-vs-extension mismatch (blank card risk)", "media_mime_drifts"),
            ("wrong_host_media_drifts_count", "media_wrong_host_url", "high",
             "Cross-site wrong-host media URL leakage", "wrong_host_media_drifts"),
            ("broken_tour_thumbnails_count", "tour_thumbnail_broken", "high",
             "Broken or missing tour featured image (_thumbnail_id)", "broken_tour_thumbnails"),
            ("tour_six_field_missing_count", "tour_media_field_missing", "medium",
             "Missing JetEngine 6-field media on published tours", "tour_six_field_missing"),
            ("term_media_missing_count", "term_featured_image_missing", "medium",
             "Missing taxonomy term featured image (tour-types/destinations)", "term_media_missing"),
            ("tax_query_drifts_count", "elementor_tax_query_drift", "high",
             "Elementor tax_query_terms drift", "tax_query_drifts"),
            ("feature009_drifts_count", "feature009_mobile_filters_drift", "medium",
             "Feature 009 mobile filters contract drift", "feature009_drifts"),
            ("mu_plugin_issues_count", "mu_plugin_conflict", "high",
             "MU-plugin conflict or missing required guard", "mu_plugin_issues"),
            ("duplicate_tour_thumbnails_count", "tour_thumbnail_duplicate_across_trids", "high",
             "Duplicate tour featured image across distinct trids", "duplicate_tour_thumbnails"),
            ("deep_tb_broken_refs_count", "theme_builder_deep_broken_ref", "critical",
             "Broken or revision-colliding Theme Builder deep dependency ref", "deep_tb_broken_refs"),
            ("floating_bar_mod342_drifts_count", "archive_floating_bar_or_mod342_drift", "high",
             "Archive floating bar layout or module 342 Start From price drift", "floating_bar_mod342_drifts"),
            ("query_collision_drifts_count", "jet_query_semantic_collision", "critical",
             "JetEngine query ID collision or missing target", "query_collision_drifts"),
            ("blog_category_drifts_count", "blog_category_slug_collision", "high",
             "JetBlog category_ids slug mismatch", "blog_category_drifts"),
            ("filter_listing_drifts_count", "filter_or_listing_ref_drift", "high",
             "Filter/Listing non-publish, missing, or locale mismatch", "filter_listing_drifts"),
        ]
        for count_key, code, severity, title, sample_key in checks:
            cnt = int(sdata.get(count_key) or 0)
            if cnt > 0:
                notifications.append({
                    "contract": "mad4b.control_plane.notification.v1",
                    "fingerprint": _notif_fingerprint(site_key, code),
                    "source": "reconciliation-runtime-v1",
                    "site": site_key,
                    "domain": str(sdata.get("domain") or ""),
                    "code": code,
                    "severity": severity,
                    "title": f"[{site_key}] {title} ({cnt})",
                    "count": cnt,
                    "observed_at": ts,
                    "samples": (sdata.get(sample_key) or [])[:10],
                })

    smoke = (report.get("http_smoke") or {}).get("sites") or {}
    for site_key, sdata in smoke.items():
        if isinstance(sdata, dict) and sdata.get("ok") is False:
            notifications.append({
                "contract": "mad4b.control_plane.notification.v1",
                "fingerprint": _notif_fingerprint(site_key, "http_smoke_failure"),
                "source": "reconciliation-runtime-v1",
                "site": site_key,
                "domain": str(sdata.get("domain") or ""),
                "code": "http_smoke_failure",
                "severity": "critical",
                "title": f"[{site_key}] HTTP smoke check failed",
                "count": 1,
                "observed_at": ts,
                "samples": [sdata],
            })

    ig = report.get("integrity_gate") or {}
    if isinstance(ig, dict) and ig.get("ok") is False:
        notifications.append({
            "contract": "mad4b.control_plane.notification.v1",
            "fingerprint": _notif_fingerprint("fleet", "elementor_integrity_drift"),
            "source": "reconciliation-runtime-v1",
            "site": "fleet",
            "domain": "",
            "code": "elementor_integrity_drift",
            "severity": "high",
            "title": "[fleet] Elementor integrity gate failed",
            "count": 1,
            "observed_at": ts,
            "samples": [ig.get("summary") or ig.get("error") or "integrity_gate_failed"],
        })

    return notifications



def audit_duplicate_tour_thumbnails_contract(tours_by_trid: dict) -> dict:
    """Detect distinct published tour families (trid) sharing the same _thumbnail_id or basename."""
    by_thumb: dict[int, list[dict]] = {}
    by_base: dict[str, list[dict]] = {}
    for trid, row in (tours_by_trid or {}).items():
        if not isinstance(row, dict):
            continue
        tid = int(row.get("thumb_id") or 0)
        attached = str(row.get("attached_file") or "")
        base = attached.rsplit("/", 1)[-1] if attached else ""
        entry = {"trid": str(trid), "post_id": row.get("post_id"), "title": row.get("title", ""), "thumb_id": tid, "attached_file": attached}
        if tid > 0:
            by_thumb.setdefault(tid, []).append(entry)
        if base:
            by_base.setdefault(base, []).append(entry)
    dup_thumb_groups = {str(k): v for k, v in by_thumb.items() if len(v) > 1}
    dup_base_groups = {}
    for b, items in by_base.items():
        if len(items) > 1 and len({i["thumb_id"] for i in items}) > 1:
            dup_base_groups[b] = items
    return {
        "duplicate_thumb_groups_count": len(dup_thumb_groups),
        "duplicate_base_groups_count": len(dup_base_groups),
        "duplicate_thumb_groups": dup_thumb_groups,
        "duplicate_base_groups": dup_base_groups,
        "passed": len(dup_thumb_groups) == 0 and len(dup_base_groups) == 0,
    }


def _extract_template_refs_deep(raw: str) -> list[dict[str, Any]]:
    import re
    refs: list[dict[str, Any]] = []
    if not raw:
        return refs
    for pat, kind in (
        (r'\[elementor-template\s+id=\\?"?(\d+)\\?"?', "shortcode"),
        (r'"popup"\s*:\s*"?(\d+)"?', "popup"),
        (r'%22popup%22%3A%22(\d+)%22', "dyn_popup"),
        (r'"(?:lisitng_id|listing_id|template_id)"\s*:\s*"?(\d+)"?', "listing_or_tpl"),
    ):
        for m in re.finditer(pat, raw):
            rid = int(m.group(1))
            if rid > 0:
                refs.append({"kind": kind, "id": rid})
    return refs


def audit_deep_theme_builder_dependency_tree(
    templates_by_id: dict[int, dict[str, Any]],
    tb_roots: list[int],
) -> dict[str, Any]:
    """Cycle-safe unlimited-depth audit of Elementor Theme Builder and JetEngine refs.

    Distinguishes missing IDs from non-publish ID collisions (e.g. revision/inherit)
    and suggests local published equivalents by normalized title before any import.
    """
    title_index: dict[str, list[int]] = {}
    for tid, meta in templates_by_id.items():
        if meta.get("status") == "publish":
            key = str(meta.get("title") or "").strip().lower()
            if key:
                title_index.setdefault(key, []).append(int(tid))

    broken_refs: list[dict[str, Any]] = []
    visited: set[int] = set()
    stack: list[tuple[int, int]] = [(int(r), 0) for r in tb_roots if int(r) in templates_by_id]
    max_depth = 0
    # Also scan every published template even if unreachable from tb_roots
    scan_ids = set(templates_by_id.keys())

    while stack:
        cur, depth = stack.pop()
        if cur in visited:
            continue
        visited.add(cur)
        if depth > max_depth:
            max_depth = depth
        raw = str(templates_by_id.get(cur, {}).get("elementor_data") or "")
        for ref in _extract_template_refs_deep(raw):
            nxt = int(ref["id"])
            if nxt in templates_by_id and templates_by_id[nxt].get("status") == "publish" and nxt not in visited:
                stack.append((nxt, depth + 1))

    for tid in sorted(scan_ids):
        meta = templates_by_id[tid]
        if meta.get("status") != "publish":
            continue
        raw = str(meta.get("elementor_data") or "")
        for ref in _extract_template_refs_deep(raw):
            rid = int(ref["id"])
            target = templates_by_id.get(rid)
            if target and target.get("status") == "publish":
                continue
            issue_type = "non_publish_collision" if target else "missing"
            expected_title = str(ref.get("expected_title") or meta.get("expected_titles", {}).get(str(rid), "")).strip().lower()
            local_equiv = title_index.get(expected_title, []) if expected_title else []
            broken_refs.append({
                "from_id": tid,
                "from_title": meta.get("title", ""),
                "kind": ref["kind"],
                "target_id": rid,
                "target_status": target.get("status") if target else "missing",
                "target_post_type": target.get("post_type") if target else "",
                "issue_type": issue_type,
                "local_equivalent_ids": local_equiv,
            })

    return {
        "tb_roots_count": len(tb_roots),
        "reachable_count": len(visited),
        "max_depth": max_depth,
        "broken_refs_count": len(broken_refs),
        "collisions_count": sum(1 for x in broken_refs if x["issue_type"] == "non_publish_collision"),
        "broken_refs": broken_refs,
        "passed": len(broken_refs) == 0,
    }


def audit_archive_floating_bar_and_module342_contract(
    module342_state: dict[str, Any],
    floating_bar_templates: list[dict[str, Any]],
) -> dict[str, Any]:
    """Guard against Start From: 0$ leaks, bloated mobile bar height, and z-index overlaps."""
    issues: list[dict[str, Any]] = []
    if not module342_state.get("scope_342"):
        issues.append({
            "code": "module_342_scope_inactive",
            "detail": "MAD4B_Archive_Hero_Price_V1::scope() is false; archive Start From price may leak 0$.",
        })
    for tpl in floating_bar_templates:
        tid = tpl.get("id")
        nodes = tpl.get("nodes") or []
        for node in _iter_nodes(nodes):
            nid = node.get("id")
            s = node.get("settings") or {}
            if nid == "5194c112":
                sticky_on = s.get("sticky_on") or []
                if "mobile" not in sticky_on:
                    issues.append({"code": "floating_bar_missing_mobile_sticky", "template_id": tid, "element_id": nid})
                if int(s.get("z_index") or 0) < 50:
                    issues.append({"code": "floating_bar_low_z_index", "template_id": tid, "element_id": nid, "value": s.get("z_index")})
            elif nid == "5f71a5d5":
                mhm = (s.get("min_height_mobile") or {}).get("size")
                if isinstance(mhm, (int, float)) and mhm > 0:
                    issues.append({"code": "floating_bar_bloated_min_height_mobile", "template_id": tid, "element_id": nid, "value": mhm})
            elif nid == "b512fea":
                for cond in s.get("jedv_conditions") or []:
                    if cond.get("jedv_condition") == "exists" and "start_price" in str(cond.get("__dynamic__", {})):
                        issues.append({"code": "floating_bar_unsafe_exists_price_condition", "template_id": tid, "element_id": nid})
    return {
        "issues_count": len(issues),
        "issues": issues,
        "passed": len(issues) == 0,
    }


MOBILE_DOCK_CANONICAL_JS_SHA256 = "0bd3e1a3a8836dbcad8397e1984d5f89b07fa23ddbf187a164b208643236c50f"
MOBILE_DOCK_CANONICAL_428_PHP_SHA256 = "c4ff803ee0b9c3f1c46504b95e3c920f7a6f13a8f5832a84eb39d1462040f370"
ARCHIVE_PRICE_DFSB_CANONICAL_JS_SHA256 = "7670ec7e185a8e8b5f62d25c4f785f460172a55c7afc2c9c4b358953d2d54736"


def audit_mobile_dock_and_dfsb_price_contract(dock_state: dict[str, Any] | None) -> list[dict[str, Any]]:
    """Verify canonical mobile dock origin-return JS, 428 CSS visibility policy,
    DFSB-compatible min-price JS, and absence of shadowed MU 344/428 files."""
    if not isinstance(dock_state, dict):
        return []
    findings: list[dict[str, Any]] = []
    checks = [
        ("viewport_v2_js_sha256", MOBILE_DOCK_CANONICAL_JS_SHA256, "mobile_dock_viewport_v2_js_sha256_mismatch"),
        ("legacy_js_sha256", MOBILE_DOCK_CANONICAL_JS_SHA256, "mobile_dock_legacy_js_sha256_mismatch"),
        ("module_428_php_sha256", MOBILE_DOCK_CANONICAL_428_PHP_SHA256, "mobile_dock_428_php_sha256_mismatch"),
        ("compact_price_js_sha256", ARCHIVE_PRICE_DFSB_CANONICAL_JS_SHA256, "archive_price_dfsb_js_sha256_mismatch"),
    ]
    for key, expected, code in checks:
        actual = str(dock_state.get(key) or "").strip().lower()
        if actual and actual != expected:
            findings.append({
                "code": code,
                "severity": "critical",
                "expected": expected,
                "actual": actual,
            })
    shadowed = dock_state.get("shadowed_mu_files") or []
    if shadowed:
        findings.append({
            "code": "mobile_dock_shadowed_mu_files_present",
            "severity": "critical",
            "files": list(shadowed),
        })
    return findings


def _norm_semantic_label(value: Any) -> str:
    return " ".join(str(value or "").strip().lower().split())


def _extract_jet_query_refs(elements: Any) -> list[dict[str, str]]:
    """Extract custom_query_id and query-has-items JEDV query references per widget."""
    refs: list[dict[str, str]] = []
    for node in _iter_nodes(elements):
        wid = str(node.get("id") or "")
        settings = node.get("settings") or {}
        if not isinstance(settings, dict):
            continue
        cqid = str(settings.get("custom_query_id") or "").strip()
        if cqid:
            refs.append({"element_id": wid, "ref_kind": "custom_query_id", "query_id": cqid})
        for cond in settings.get("jedv_conditions") or []:
            if not isinstance(cond, dict):
                continue
            if cond.get("jedv_condition") == "query-has-items":
                qid = str(cond.get("query_id") or cond.get("jedv_query_id") or "").strip()
                if qid:
                    refs.append({"element_id": wid, "ref_kind": "jedv_query_has_items", "query_id": qid})
    return refs


def audit_jet_query_semantic_collisions(
    elements: Any,
    local_queries: dict[str, str],
    central_elements: Any = None,
    central_queries: dict[str, str] | None = None,
    template_id: int | str | None = None,
) -> dict[str, Any]:
    """Detect dangling JetEngine query IDs and same-number semantic label collisions vs Central.

    Uses set-based comparison per (element_id, ref_kind) so widgets with multiple
    query-has-items conditions never trigger false positives.
    """
    local_map = {str(k).strip(): str(v or "").strip() for k, v in (local_queries or {}).items()}
    central_map = {str(k).strip(): str(v or "").strip() for k, v in (central_queries or {}).items()} if central_queries is not None else None

    label_to_local_ids: dict[str, list[str]] = {}
    for qid, label in local_map.items():
        norm = _norm_semantic_label(label)
        if norm:
            label_to_local_ids.setdefault(norm, []).append(qid)

    central_expected_labels: dict[tuple[str, str], set[str]] = {}
    central_dangling_ids: dict[tuple[str, str], set[str]] = {}
    if central_elements is not None and central_map is not None:
        for ref in _extract_jet_query_refs(central_elements):
            key = (ref["element_id"], ref["ref_kind"])
            clabel = central_map.get(ref["query_id"], "")
            cnorm = _norm_semantic_label(clabel)
            if cnorm:
                central_expected_labels.setdefault(key, set()).add(cnorm)
            else:
                central_dangling_ids.setdefault(key, set()).add(ref["query_id"])

    issues: list[dict[str, Any]] = []
    warnings: list[dict[str, Any]] = []
    for ref in _extract_jet_query_refs(elements):
        wid = ref["element_id"]
        kind = ref["ref_kind"]
        qid = ref["query_id"]
        key = (wid, kind)
        if qid not in local_map:
            if central_map is not None and qid in central_dangling_ids.get(key, set()):
                warnings.append({
                    "code": "upstream_dangling_query_ref",
                    "template_id": template_id,
                    "element_id": wid,
                    "ref_kind": kind,
                    "query_id": qid,
                })
            else:
                issues.append({
                    "code": "missing_query_target",
                    "template_id": template_id,
                    "element_id": wid,
                    "ref_kind": kind,
                    "query_id": qid,
                })
            continue
        expected_set = central_expected_labels.get(key)
        if expected_set:
            local_label = local_map[qid]
            local_norm = _norm_semantic_label(local_label)
            if local_norm not in expected_set:
                candidates: list[str] = []
                for exp_norm in sorted(expected_set):
                    candidates.extend(label_to_local_ids.get(exp_norm, []))
                issues.append({
                    "code": "query_id_semantic_collision",
                    "template_id": template_id,
                    "element_id": wid,
                    "ref_kind": kind,
                    "query_id": qid,
                    "local_label": local_label,
                    "expected_labels": sorted(expected_set),
                    "local_candidate_ids": sorted(set(candidates)),
                })

    return {
        "template_id": template_id,
        "issues_count": len(issues),
        "warnings_count": len(warnings),
        "issues": issues,
        "warnings": warnings,
        "passed": len(issues) == 0,
    }


def _extract_jet_blog_category_refs(elements: Any) -> dict[str, list[str]]:
    """Extract category_ids lists keyed by element_id for jet-blog-smart-listing widgets."""
    out: dict[str, list[str]] = {}
    for node in _iter_nodes(elements):
        if node.get("widgetType") != "jet-blog-smart-listing":
            continue
        wid = str(node.get("id") or "")
        settings = node.get("settings") or {}
        if not isinstance(settings, dict):
            continue
        raw_ids = settings.get("category_ids") or []
        if isinstance(raw_ids, str):
            raw_ids = [x.strip() for x in raw_ids.split(",") if x.strip()]
        ids = [str(x).strip() for x in raw_ids if str(x).strip()]
        if ids:
            out[wid] = ids
    return out


def audit_blog_category_ids_slug_parity(
    elements: Any,
    local_terms: dict[str, str],
    central_elements: Any = None,
    central_terms: dict[str, str] | None = None,
    template_id: int | str | None = None,
) -> dict[str, Any]:
    """Detect missing or slug-mismatched category_ids on jet-blog-smart-listing widgets vs Central."""
    local_map = {str(k).strip(): _norm_semantic_label(v) for k, v in (local_terms or {}).items()}
    central_map = {str(k).strip(): _norm_semantic_label(v) for k, v in (central_terms or {}).items()} if central_terms is not None else None

    slug_to_local_ids: dict[str, list[str]] = {}
    for tid, slug in local_map.items():
        if slug:
            slug_to_local_ids.setdefault(slug, []).append(tid)

    central_expected: dict[str, set[str]] = {}
    if central_elements is not None and central_map is not None:
        for wid, cids in _extract_jet_blog_category_refs(central_elements).items():
            slugs = {central_map[cid] for cid in cids if cid in central_map and central_map[cid]}
            if slugs:
                central_expected[wid] = slugs

    issues: list[dict[str, Any]] = []
    for wid, tids in _extract_jet_blog_category_refs(elements).items():
        expected_slugs = central_expected.get(wid)
        for tid in tids:
            if tid not in local_map:
                issues.append({
                    "code": "missing_blog_category_id",
                    "template_id": template_id,
                    "element_id": wid,
                    "term_id": tid,
                })
                continue
            local_slug = local_map[tid]
            if expected_slugs and local_slug not in expected_slugs:
                candidates: list[str] = []
                for eslug in sorted(expected_slugs):
                    candidates.extend(slug_to_local_ids.get(eslug, []))
                issues.append({
                    "code": "blog_category_slug_collision",
                    "template_id": template_id,
                    "element_id": wid,
                    "term_id": tid,
                    "local_slug": local_slug,
                    "expected_slugs": sorted(expected_slugs),
                    "local_candidate_ids": sorted(set(candidates)),
                })

    return {
        "template_id": template_id,
        "issues_count": len(issues),
        "issues": issues,
        "passed": len(issues) == 0,
    }


def _iter_setting_ref_values(obj: Any, target_key: str) -> list[str]:
    """Recursively collect scalar or list reference IDs under target_key inside Elementor settings."""
    out: list[str] = []
    if isinstance(obj, dict):
        for k, v in obj.items():
            if k == target_key:
                vals = v if isinstance(v, list) else [v]
                for fv in vals:
                    fv_s = str(fv or "").strip()
                    if fv_s:
                        out.append(fv_s)
            elif isinstance(v, (dict, list)):
                out.extend(_iter_setting_ref_values(v, target_key))
    elif isinstance(obj, list):
        for item in obj:
            if isinstance(item, (dict, list)):
                out.extend(_iter_setting_ref_values(item, target_key))
    return out


def audit_filter_and_listing_reference_collisions(
    elements: Any,
    local_targets: dict[str, dict[str, Any]],
    doc_lang: str | None = None,
    template_id: int | str | None = None,
    central_missing_keys: set[tuple[str, str, str]] | None = None,
    neutral_target_ids: set[str] | None = None,
) -> dict[str, Any]:
    """Detect missing, non-publish (draft/trash), locale-mismatched, and missing-translation refs across filter_id, lisitng_id, template_id, and item_template_id (skipping language-neutral targets in default language)."""
    issues: list[dict[str, Any]] = []
    warnings: list[dict[str, Any]] = []
    dlang = str(doc_lang or "").strip().lower()
    # Map (trid, lang) -> published target id for locale suggestions
    by_trid_lang: dict[tuple[str, str], str] = {}
    for tid, meta in (local_targets or {}).items():
        if not isinstance(meta, dict):
            continue
        if meta.get("status") == "publish" and meta.get("trid") and meta.get("lang"):
            by_trid_lang[(str(meta["trid"]), str(meta["lang"]).strip().lower())] = str(tid)

    for node in _iter_nodes(elements):
        wid = str(node.get("id") or "")
        settings = node.get("settings") or {}
        if not isinstance(settings, dict):
            continue
        checks: list[tuple[str, str]] = []
        for ref_key in ("lisitng_id", "filter_id", "template_id", "item_template_id"):
            for ref_val in _iter_setting_ref_values(settings, ref_key):
                checks.append((ref_key, ref_val))
        for kind, tid in checks:
            meta = (local_targets or {}).get(tid)
            if not meta:
                if central_missing_keys and (wid, kind, tid) in central_missing_keys:
                    warnings.append({
                        "code": "upstream_dangling_ref",
                        "template_id": template_id,
                        "element_id": wid,
                        "ref_kind": kind,
                        "target_id": tid,
                    })
                else:
                    issues.append({
                        "code": f"missing_{kind}_target",
                        "template_id": template_id,
                        "element_id": wid,
                        "ref_kind": kind,
                        "target_id": tid,
                    })
                continue
            status = str(meta.get("status") or "")
            if status != "publish":
                issues.append({
                    "code": f"non_publish_{kind}_target",
                    "template_id": template_id,
                    "element_id": wid,
                    "ref_kind": kind,
                    "target_id": tid,
                    "status": status,
                    "title": str(meta.get("title") or ""),
                })
                continue
            if kind == "item_template_id":
                ttype = str(meta.get("type") or "").strip().lower()
                if ttype and ttype != "elementor_library":
                    issues.append({
                        "code": "item_template_id_wrong_post_type",
                        "template_id": template_id,
                        "element_id": wid,
                        "ref_kind": kind,
                        "target_id": tid,
                        "actual_post_type": ttype,
                        "expected_post_type": "elementor_library",
                        "title": str(meta.get("title") or ""),
                    })
                    continue
            if dlang:
                tlang = str(meta.get("lang") or "").strip().lower()
                trid = str(meta.get("trid") or "")
                if tlang and tlang != dlang:
                    cand = by_trid_lang.get((trid, dlang)) if trid else None
                    if cand and cand != tid:
                        issues.append({
                            "code": f"{kind}_locale_mismatch",
                            "template_id": template_id,
                            "element_id": wid,
                            "ref_kind": kind,
                            "target_id": tid,
                            "doc_lang": dlang,
                            "target_lang": tlang,
                            "local_candidate_id": cand,
                        })
                    elif neutral_target_ids and str(tid) in neutral_target_ids:
                        continue
                    else:
                        issues.append({
                            "code": f"{kind}_missing_translation",
                            "template_id": template_id,
                            "element_id": wid,
                            "ref_kind": kind,
                            "target_id": tid,
                            "doc_lang": dlang,
                            "target_lang": tlang,
                            "trid": trid,
                            "title": str(meta.get("title") or ""),
                        })
    return {
        "template_id": template_id,
        "issues_count": len(issues),
        "warnings_count": len(warnings),
        "issues": issues,
        "warnings": warnings,
        "passed": len(issues) == 0,
    }



FORBIDDEN_LEGACY_ETG_PLUGINS = (
    "etg-dynamic-filter-seo-bridge",
    "etg-traveller-nationality-switcher",
    "etg-destinations-compat",
    "etg-staging-js-order-guard",
)


def audit_legacy_etg_plugins_absent(plugin_slugs):
    """Flag superseded legacy etg-* plugins if present or active."""
    seen = sorted({str(s).split("/", 1)[0].strip() for s in (plugin_slugs or []) if str(s).strip()})
    found = [s for s in seen if s in FORBIDDEN_LEGACY_ETG_PLUGINS]
    return {
        "passed": len(found) == 0,
        "found_legacy_plugins": found,
        "issues_count": len(found),
    }


def audit_dfsb_neutral_tags_contract(elementor_json_str):
    """Flag legacy name="etg-*" DFSB dynamic tags remaining in Elementor JSON."""
    text = str(elementor_json_str or "").replace('\\"', '"')
    matches = sorted(set(re.findall(r'name="(etg-[a-z0-9_-]+)"', text)))
    return {
        "passed": len(matches) == 0,
        "legacy_tags": matches,
        "issues_count": len(matches),
    }


def audit_hero_fallback_contract(elements):
    """Ensure dfsb-filter-image/etg-filter-image containers keep native fallback_image and no static mobile override."""
    import json as _json
    from urllib.parse import unquote as _unquote

    issues = []

    def _walk(nodes):
        for el in nodes or []:
            if not isinstance(el, dict):
                continue
            eid = str(el.get("id") or "")
            settings = el.get("settings") or {}
            dyn = settings.get("__dynamic__") if isinstance(settings, dict) else {}
            if isinstance(dyn, dict):
                bg = str(dyn.get("background_image") or "")
                mob = str(dyn.get("background_image_mobile") or "")
                if 'name="dfsb-filter-image"' in bg or 'name="etg-filter-image"' in bg:
                    m = re.search(r'settings="([^"]*)"', bg)
                    fb_ok = False
                    if m:
                        try:
                            cfg = _json.loads(_unquote(m.group(1)))
                            fb = cfg.get("fallback_image") if isinstance(cfg, dict) else None
                            if isinstance(fb, dict) and (int(fb.get("id") or 0) > 0 or str(fb.get("url") or "").strip()):
                                fb_ok = True
                        except Exception:
                            fb_ok = False
                    if not fb_ok:
                        issues.append({"code": "missing_native_fallback_image", "element_id": eid})
                    if mob.strip():
                        issues.append({"code": "static_background_image_mobile_override", "element_id": eid})
            children = el.get("elements")
            if isinstance(children, list):
                _walk(children)

    _walk(elements if isinstance(elements, list) else [])
    return {
        "passed": len(issues) == 0,
        "issues_count": len(issues),
        "issues": issues,
    }


def audit_heading_paragraph_missing_typography(
    elements: Any,
    template_id: int | str | None = None,
) -> dict[str, Any]:
    """Flag Elementor heading widgets rendered as p/span/div without explicit or global font-size (avoids bloated default heading styles)."""
    issues: list[dict[str, Any]] = []
    for node in _iter_nodes(elements):
        if str(node.get("widgetType") or "") != "heading":
            continue
        settings = node.get("settings") or {}
        if not isinstance(settings, dict):
            continue
        tag = str(settings.get("header_size") or "h2").strip().lower()
        if tag not in ("p", "span", "div"):
            continue
        fs = settings.get("typography_font_size")
        has_fs = isinstance(fs, dict) and fs.get("size") not in (None, "")
        globs = settings.get("__globals__") or {}
        has_glob = isinstance(globs, dict) and bool(globs.get("typography_typography"))
        if not has_fs and not has_glob:
            issues.append({
                "code": "heading_paragraph_missing_typography",
                "template_id": template_id,
                "element_id": str(node.get("id") or ""),
                "html_tag": tag,
                "title_preview": str(settings.get("title") or "")[:80],
            })
    return {
        "template_id": template_id,
        "issues_count": len(issues),
        "issues": issues,
        "passed": len(issues) == 0,
    }


BRAND_CSS_PREFIX_RE = re.compile(r"\b(wayfa|etg|are|almallah|dreamdesert)-[a-z0-9_-]+", re.IGNORECASE)
_ASSET_EXT_RE = re.compile(r"\.(png|jpe?g|webp|svg|gif|avif|woff2?|ttf|mp4|webm)$", re.IGNORECASE)
_NATIVE_CSS_MARKER_RE = re.compile(r"/\*\s*([a-z0-9_-]+-(?:native|cover))\s*\*/", re.IGNORECASE)


def audit_brand_specific_css_classes(
    elements: Any,
    template_id: int | str = "",
    allowed_asset_paths: bool = True,
) -> dict[str, Any]:
    """Flag brand-prefixed CSS classes/tokens inside Elementor settings, HTML, or custom_css.

    Media asset URLs/filenames (e.g. /pattern-library/wayfa-pattern-orbit-ivory.png)
    are skipped when allowed_asset_paths=True to avoid false positives.
    """
    issues: list[dict[str, Any]] = []
    seen: set[tuple[str, str]] = set()
    for node in _iter_nodes(elements):
        eid = str(node.get("id") or "")
        settings = node.get("settings") or {}
        if not isinstance(settings, dict):
            continue
        for key in ("_css_classes", "css_classes", "custom_css", "html", "editor"):
            val = settings.get(key)
            if not isinstance(val, str) or not val:
                continue
            for m in BRAND_CSS_PREFIX_RE.finditer(val):
                tok = m.group(0)
                if allowed_asset_paths:
                    if _ASSET_EXT_RE.search(tok):
                        continue
                    if f"/{tok}" in val:
                        continue
                sig = (eid, tok.lower())
                if sig in seen:
                    continue
                seen.add(sig)
                issues.append({
                    "code": "brand_specific_css_class",
                    "template_id": template_id,
                    "element_id": eid,
                    "field": key,
                    "token": tok,
                })
    return {
        "template_id": template_id,
        "issues_count": len(issues),
        "issues": issues,
        "passed": len(issues) == 0,
    }


def audit_hero_video_native_cover_contract(
    elements: Any,
    template_id: int | str = "",
    required_marker: str = "mad4b-hero-video-cover",
) -> dict[str, Any]:
    """Ensure Elementor video-background containers use native overflow:hidden and cover custom_css."""
    issues: list[dict[str, Any]] = []
    for node in _iter_nodes(elements):
        settings = node.get("settings") or {}
        if not isinstance(settings, dict):
            continue
        if str(settings.get("background_background") or "").lower() != "video":
            continue
        eid = str(node.get("id") or "")
        ovf = str(settings.get("overflow") or "").strip().lower()
        css = str(settings.get("custom_css") or "")
        missing: list[str] = []
        if ovf != "hidden":
            missing.append("overflow:hidden")
        if required_marker not in css:
            missing.append(f"custom_css:{required_marker}")
        if missing:
            issues.append({
                "code": "hero_video_missing_native_cover",
                "template_id": template_id,
                "element_id": eid,
                "missing": missing,
            })
    return {
        "template_id": template_id,
        "issues_count": len(issues),
        "issues": issues,
        "passed": len(issues) == 0,
    }


def audit_translated_custom_css_parity(
    en_elements: Any,
    translated_elements: Any,
    template_id: int | str = "",
) -> dict[str, Any]:
    """Flag translated nodes missing native custom_css markers present on the EN source node."""
    en_markers: dict[str, set[str]] = {}
    for node in _iter_nodes(en_elements):
        eid = str(node.get("id") or "")
        css = str((node.get("settings") or {}).get("custom_css") or "")
        found = {m.group(1).lower() for m in _NATIVE_CSS_MARKER_RE.finditer(css)}
        if eid and found:
            en_markers[eid] = found

    tr_markers: dict[str, set[str]] = {}
    for node in _iter_nodes(translated_elements):
        eid = str(node.get("id") or "")
        css = str((node.get("settings") or {}).get("custom_css") or "")
        found = {m.group(1).lower() for m in _NATIVE_CSS_MARKER_RE.finditer(css)}
        if eid:
            tr_markers[eid] = found

    issues: list[dict[str, Any]] = []
    for eid, req in sorted(en_markers.items()):
        if eid not in tr_markers:
            continue
        missing = sorted(req - tr_markers[eid])
        if missing:
            issues.append({
                "code": "translated_custom_css_marker_missing",
                "template_id": template_id,
                "element_id": eid,
                "missing_markers": missing,
            })
    return {
        "template_id": template_id,
        "issues_count": len(issues),
        "issues": issues,
        "passed": len(issues) == 0,
    }


def audit_excessive_mobile_section_gap(
    elements: Any,
    template_id: int | str = "",
    max_top_px: float = 60.0,
) -> dict[str, Any]:
    """Flag Elementor containers with excessive mobile top padding (>= max_top_px px)."""
    issues: list[dict[str, Any]] = []
    for node in _iter_nodes(elements):
        if str(node.get("elType") or "") != "container":
            continue
        settings = node.get("settings") or {}
        if not isinstance(settings, dict):
            continue
        pm = settings.get("padding_mobile")
        if not isinstance(pm, dict):
            continue
        unit = str(pm.get("unit") or "px").lower()
        top = pm.get("top")
        if unit != "px" or top in (None, ""):
            continue
        try:
            top_val = float(top)
        except (TypeError, ValueError):
            continue
        if top_val >= max_top_px:
            issues.append({
                "code": "excessive_mobile_section_gap",
                "template_id": template_id,
                "element_id": str(node.get("id") or ""),
                "top_px": top_val,
                "threshold_px": max_top_px,
            })
    return {
        "template_id": template_id,
        "issues_count": len(issues),
        "issues": issues,
        "passed": len(issues) == 0,
    }


ISO_4217_TOUR_CURRENCIES = frozenset({"USD", "EUR", "EGP", "GBP", "SAR", "AED", "CAD", "AUD", "CHF"})
DEFAULT_FOREIGN_BRANDS = ("wo vacation", "all royal egypt", "all royal")


def audit_repeater_query_clause_parity(
    central_queries: dict[int | str, dict[str, Any]],
    target_queries: dict[int | str, dict[str, Any]],
) -> dict[str, Any]:
    """Compare repeater JetEngine query meta_query clauses semantically.

    Catches extra restrictive clauses (e.g. legacy `image:EXISTS` zeroing out
    itinerary accordions) while flagging ID-shifted queries for semantic review
    instead of blind ID overwrite.
    """
    issues: list[dict[str, Any]] = []
    id_shifted: list[dict[str, Any]] = []

    c_norm = {str(k): v for k, v in (central_queries or {}).items()}
    t_norm = {str(k): v for k, v in (target_queries or {}).items()}

    for qid, tq in t_norm.items():
        if str(tq.get("query_type") or "") != "repeater":
            continue
        cq = c_norm.get(qid)
        t_name = _norm_semantic_label(tq.get("name") or tq.get("slug"))
        t_field = str(tq.get("field") or "").strip()
        t_clauses = sorted(str(x) for x in (tq.get("clauses") or []))

        if not cq:
            id_shifted.append({
                "code": "repeater_query_unmapped_id",
                "query_id": qid,
                "name": str(tq.get("name") or ""),
                "field": t_field,
            })
            continue

        c_name = _norm_semantic_label(cq.get("name") or cq.get("slug"))
        c_field = str(cq.get("field") or "").strip()
        c_clauses = sorted(str(x) for x in (cq.get("clauses") or []))

        if c_field != t_field or (c_name and t_name and c_name != t_name):
            id_shifted.append({
                "code": "repeater_query_id_collision",
                "query_id": qid,
                "target_name": str(tq.get("name") or ""),
                "central_name": str(cq.get("name") or ""),
                "target_field": t_field,
                "central_field": c_field,
            })
            continue

        extra = sorted(set(t_clauses) - set(c_clauses))
        missing = sorted(set(c_clauses) - set(t_clauses))
        if extra or missing:
            issues.append({
                "code": "repeater_query_clause_drift",
                "query_id": qid,
                "name": str(tq.get("name") or ""),
                "field": t_field,
                "extra_clauses": extra,
                "missing_clauses": missing,
            })

    return {
        "issues_count": len(issues),
        "issues": issues,
        "id_shifted_count": len(id_shifted),
        "id_shifted": id_shifted,
        "passed": len(issues) == 0,
    }


def audit_astra_and_wcml_runtime_contract(
    astra_settings: dict[str, Any] | None,
    wcml_settings: dict[str, Any] | None,
    rates_file_exists: bool,
    required_currencies: tuple[str, ...] = ("USD", "EUR", "EGP", "GBP"),
    min_astra_keys: int = 50,
) -> dict[str, Any]:
    """Verify Astra unboxed full-width layout and WCML multi-currency runtime."""
    issues: list[dict[str, Any]] = []
    astra = astra_settings if isinstance(astra_settings, dict) else {}
    wcml = wcml_settings if isinstance(wcml_settings, dict) else {}

    if len(astra) < min_astra_keys:
        issues.append({
            "code": "astra_settings_incomplete",
            "keys_count": len(astra),
            "min_expected": min_astra_keys,
        })

    expected_layout = {
        "ast-site-content-layout": "full-width-container",
        "site-content-style": "unboxed",
        "site-sidebar-layout": "no-sidebar",
    }
    for k, exp in expected_layout.items():
        actual = str(astra.get(k) or "")
        if actual != exp:
            issues.append({
                "code": "astra_layout_drift",
                "key": k,
                "expected": exp,
                "actual": actual,
            })

    if int(wcml.get("enable_multi_currency") or 0) != 2:
        issues.append({
            "code": "wcml_multi_currency_disabled",
            "actual": wcml.get("enable_multi_currency"),
        })

    curr_opts = wcml.get("currency_options") or {}
    if isinstance(curr_opts, dict):
        missing_curr = [c for c in required_currencies if c not in curr_opts]
    else:
        missing_curr = list(required_currencies)
    if missing_curr:
        issues.append({
            "code": "wcml_missing_currencies",
            "missing": missing_curr,
        })

    if not rates_file_exists:
        issues.append({"code": "currency_public_rates_missing"})

    return {
        "issues_count": len(issues),
        "issues": issues,
        "passed": len(issues) == 0,
    }


def audit_look_and_feel_and_brand_hygiene(
    lf_option: dict[str, Any] | None,
    expected_brand: str,
    required_keys: tuple[str, ...] = ("newsletter_signup_image",),
    min_keys: int = 150,
    forbidden_brands: tuple[str, ...] = DEFAULT_FOREIGN_BRANDS,
) -> dict[str, Any]:
    """Verify look-and-feel completeness and zero foreign brand leakage."""
    issues: list[dict[str, Any]] = []
    lf = lf_option if isinstance(lf_option, dict) else {}
    exp_lower = (expected_brand or "").strip().lower()

    if len(lf) < min_keys:
        issues.append({
            "code": "look_and_feel_incomplete",
            "keys_count": len(lf),
            "min_expected": min_keys,
        })

    for rk in required_keys:
        val = lf.get(rk)
        if val in (None, "", []):
            issues.append({"code": "look_and_feel_missing_key", "key": rk})

    active_forbidden = [b for b in forbidden_brands if b and b not in exp_lower]

    def _walk(node: Any, path: str) -> None:
        if isinstance(node, str):
            low = node.lower()
            for fb in active_forbidden:
                if fb in low:
                    issues.append({
                        "code": "look_and_feel_foreign_brand",
                        "key": path,
                        "matched_brand": fb,
                        "expected_brand": expected_brand,
                    })
                    break
        elif isinstance(node, dict):
            for k, v in node.items():
                _walk(v, f"{path}.{k}" if path else str(k))
        elif isinstance(node, list):
            for idx, v in enumerate(node):
                _walk(v, f"{path}[{idx}]")

    _walk(lf, "")
    return {
        "issues_count": len(issues),
        "issues": issues,
        "passed": len(issues) == 0,
    }


def audit_tour_canonical_meta_and_currency_contract(
    tour_records: list[dict[str, Any]],
    allowed_currencies: frozenset[str] = ISO_4217_TOUR_CURRENCIES,
) -> dict[str, Any]:
    """Audit tour-level currency codes (blocks typos like ERU) and legacy highlight drift."""
    issues: list[dict[str, Any]] = []
    for rec in tour_records or []:
        pid = rec.get("post_id")
        slug = str(rec.get("slug") or "")
        curr = str(rec.get("tour_base_currency") or "").strip().upper()
        if curr and curr not in allowed_currencies:
            issues.append({
                "code": "invalid_tour_base_currency",
                "post_id": pid,
                "slug": slug,
                "actual": curr,
            })
        has_canonical_hl = bool(str(rec.get("tour_highlights_content") or "").strip())
        has_legacy_hl = bool(str(rec.get("highlight") or "").strip()) or bool(rec.get("highlight_rows"))
        if not has_canonical_hl and has_legacy_hl:
            issues.append({
                "code": "unmigrated_legacy_highlights",
                "post_id": pid,
                "slug": slug,
            })
    return {
        "issues_count": len(issues),
        "issues": issues,
        "passed": len(issues) == 0,
    }


def audit_presentation_bootstrap_dependencies(
    active_mu_files: list[str],
    has_financial_choices_fn: bool,
) -> dict[str, Any]:
    """Ensure read-only financial choices loader is active before presentation renders."""
    issues: list[dict[str, Any]] = []
    names = {str(f).split("/")[-1] for f in (active_mu_files or [])}
    if not has_financial_choices_fn:
        issues.append({
            "code": "missing_shared_product_financial_field_choices",
            "expected_mu": "000-mad4b-presentation-financial-choices.php",
            "mu_present": "000-mad4b-presentation-financial-choices.php" in names,
        })
    return {
        "issues_count": len(issues),
        "issues": issues,
        "passed": len(issues) == 0,
    }


def audit_wpml_template_revision_collisions(
    required_central_templates: list[dict[str, Any]],
    target_posts_by_id: dict[int | str, dict[str, Any]],
    target_translations_by_trid: dict[int | str, dict[str, int]],
) -> dict[str, Any]:
    """Detect when a Central template ID collides with a revision/other post on tenant."""
    issues: list[dict[str, Any]] = []
    posts_norm = {str(k): v for k, v in (target_posts_by_id or {}).items()}
    trids_norm = {str(k): v for k, v in (target_translations_by_trid or {}).items()}

    for tpl in required_central_templates or []:
        cid = str(tpl.get("central_id") or "")
        lang = str(tpl.get("lang") or "")
        en_trid = str(tpl.get("target_trid") or "")
        expected_pt = str(tpl.get("post_type") or "elementor_library")

        # Already satisfied via WPML translation link on target
        if en_trid and lang and lang in (trids_norm.get(en_trid) or {}):
            continue

        occ = posts_norm.get(cid)
        if occ and str(occ.get("post_type") or "") != expected_pt:
            issues.append({
                "code": "template_id_occupied_by_other_post_type",
                "central_id": cid,
                "lang": lang,
                "occupied_by_post_type": str(occ.get("post_type") or ""),
                "action": "allocate_fresh_id_and_link_wpml_trid",
            })
        elif not occ:
            issues.append({
                "code": "missing_wpml_template_translation",
                "central_id": cid,
                "lang": lang,
                "target_trid": en_trid,
            })

    return {
        "issues_count": len(issues),
        "issues": issues,
        "passed": len(issues) == 0,
    }


def audit_fluent_forms_tenant_contract(
    forms: list[dict[str, Any]],
    expected_required_ids: list[int] | None = None,
    forbidden_email_substrings: list[str] | None = None,
) -> dict[str, Any]:
    """Verify per-site Fluent Forms IDs exist and notification emails never leak another tenant/Central."""
    issues: list[dict[str, Any]] = []
    by_id: dict[int, dict[str, Any]] = {}
    for f in forms or []:
        if isinstance(f, dict) and f.get("id") is not None:
            by_id[int(f["id"])] = f
    for req_id in expected_required_ids or []:
        if int(req_id) not in by_id:
            issues.append({"code": "missing_required_fluent_form", "form_id": int(req_id)})
    forbidden = [s.lower() for s in (forbidden_email_substrings or []) if s]
    for fid, f in sorted(by_id.items()):
        emails = f.get("notification_emails") or []
        for em in emails:
            em_l = str(em or "").lower()
            for bad in forbidden:
                if bad and bad in em_l:
                    issues.append({
                        "code": "leaked_foreign_fluent_form_email",
                        "form_id": fid,
                        "email": str(em),
                        "matched": bad,
                    })
    return {"issues_count": len(issues), "issues": issues, "passed": len(issues) == 0}


def audit_active_kit_brand_contract(
    active_kit_id: int,
    kit_settings: dict[str, Any] | None,
    expected_kit_id: int | None = None,
    expected_font: str = "Cairo",
) -> dict[str, Any]:
    """Verify Elementor active_kit preserves tenant brand typography and kit identity."""
    issues: list[dict[str, Any]] = []
    if not active_kit_id or int(active_kit_id) <= 0:
        issues.append({"code": "missing_active_kit", "actual": active_kit_id})
    elif expected_kit_id is not None and int(active_kit_id) != int(expected_kit_id):
        issues.append({"code": "active_kit_id_drift", "expected": int(expected_kit_id), "actual": int(active_kit_id)})
    ks = kit_settings if isinstance(kit_settings, dict) else {}
    fonts_found: set[str] = set()
    for k in ("body_typography_font_family", "h1_typography_font_family", "h2_typography_font_family"):
        if ks.get(k):
            fonts_found.add(str(ks[k]))
    for item in (ks.get("system_typography") or []):
        if isinstance(item, dict) and item.get("typography_font_family"):
            fonts_found.add(str(item["typography_font_family"]))
    if expected_font and fonts_found and expected_font not in fonts_found:
        issues.append({
            "code": "active_kit_brand_font_drift",
            "expected_font": expected_font,
            "actual_fonts": sorted(fonts_found),
        })
    return {"issues_count": len(issues), "issues": issues, "passed": len(issues) == 0}


def audit_live_tour_html_contract(
    url: str,
    http_code: int,
    html_body: str,
    min_bytes: int = 20000,
    forbidden_brands: list[str] | None = None,
) -> dict[str, Any]:
    """Verify live rendered HTML returns HTTP 200, non-trivial payload, zero PHP fatals, and no foreign brand leak."""
    issues: list[dict[str, Any]] = []
    body = html_body or ""
    if int(http_code) != 200:
        issues.append({"code": "http_non_200", "url": url, "http_code": int(http_code)})
    if len(body.encode("utf-8", errors="ignore")) < min_bytes:
        issues.append({"code": "html_payload_too_small", "url": url, "bytes": len(body.encode("utf-8", errors="ignore")), "min_bytes": min_bytes})
    low = body.lower()
    for fatal_sig in ("fatal error", "there has been a critical error on this website", "uncaught runtimeexception"):
        if fatal_sig in low:
            issues.append({"code": "php_fatal_in_html", "url": url, "signature": fatal_sig})
    # Check <title> for foreign brand leaks
    t_start = low.find("<title>")
    t_end = low.find("</title>", t_start + 7) if t_start >= 0 else -1
    title_txt = low[t_start + 7:t_end] if (t_start >= 0 and t_end > t_start) else ""
    for fb in forbidden_brands or []:
        fb_l = str(fb or "").strip().lower()
        if fb_l and fb_l in title_txt:
            issues.append({"code": "foreign_brand_in_title", "url": url, "brand": fb})
    return {"url": url, "http_code": int(http_code), "bytes": len(body.encode("utf-8", errors="ignore")), "issues_count": len(issues), "issues": issues, "passed": len(issues) == 0}

DEFAULT_FLEET_FOREIGN_DOMAINS: tuple[str, ...] = (
    "tours.dev.mad4b.com",
    "wovacation.com",
    "wayfatours.com",
    "egypttourgates.com",
    "allroyalegypt.com",
    "almallahgroup-mg.com",
    "dreamdeserttours.com",
)


def audit_all_foreign_domains_in_elementor_data(
    own_host: str,
    elementor_docs: list[dict[str, Any]],
    foreign_domains: tuple[str, ...] = DEFAULT_FLEET_FOREIGN_DOMAINS,
) -> dict[str, Any]:
    """Flag any foreign fleet domain URL remaining inside published _elementor_data payloads."""
    own_low = (own_host or "").strip().lower()
    hits: list[dict[str, Any]] = []
    for doc in elementor_docs:
        raw = str(doc.get("elementor_data") or "")
        if not raw:
            continue
        low = raw.lower()
        for domain in foreign_domains:
            d_low = domain.lower()
            if d_low in own_low:
                continue
            count = low.count(d_low)
            if count > 0:
                hits.append({
                    "id": doc.get("id"),
                    "post_type": doc.get("post_type"),
                    "slug": doc.get("slug"),
                    "domain": domain,
                    "count": count,
                })
    return {
        "ok": len(hits) == 0,
        "own_host": own_host,
        "hits_count": len(hits),
        "hits": hits,
    }


def audit_template_revision_refs(
    posts_by_id: dict[int, dict[str, Any]],
    elementor_docs: list[dict[str, Any]],
    ref_keys: tuple[str, ...] = ("template_id", "lisitng_id", "listing_id", "popup_id", "section_id", "filter_id"),
) -> dict[str, Any]:
    """Flag published pages/templates/listings whose _elementor_data points to missing or non-publish post IDs (e.g. inherit:revision)."""
    import json as _json

    broken: list[dict[str, Any]] = []

    def _walk(node: Any, ctx: dict[str, Any]) -> None:
        if not isinstance(node, dict):
            return
        settings = node.get("settings")
        if isinstance(settings, dict):
            for rk in ref_keys:
                if rk not in settings:
                    continue
                val = settings.get(rk)
                vals = val if isinstance(val, list) else [val]
                for item in vals:
                    if isinstance(item, (dict, list)) or item is None:
                        continue
                    sval = str(item).strip()
                    if not sval or sval == "0" or not sval.isdigit():
                        continue
                    tid = int(sval)
                    target = posts_by_id.get(tid)
                    if target is None:
                        broken.append({
                            "source_id": ctx.get("id"),
                            "source_slug": ctx.get("slug"),
                            "widget": node.get("widgetType") or node.get("elType") or "",
                            "key": rk,
                            "target_id": tid,
                            "reason": "missing_post",
                        })
                    elif str(target.get("post_status") or "") != "publish":
                        broken.append({
                            "source_id": ctx.get("id"),
                            "source_slug": ctx.get("slug"),
                            "widget": node.get("widgetType") or node.get("elType") or "",
                            "key": rk,
                            "target_id": tid,
                            "reason": f"non_publish:{target.get('post_status')}:{target.get('post_type')}",
                        })
        for child in node.get("elements") or []:
            _walk(child, ctx)

    for doc in elementor_docs:
        raw = doc.get("elementor_data")
        if isinstance(raw, str):
            try:
                parsed = _json.loads(raw)
            except Exception:
                continue
        else:
            parsed = raw
        if isinstance(parsed, list):
            for el in parsed:
                _walk(el, doc)

    return {
        "ok": len(broken) == 0,
        "broken_count": len(broken),
        "broken_refs": broken,
    }


def audit_template_brand_leaks(
    own_host: str,
    templates: list[dict[str, Any]],
    brand_terms: tuple[str, ...] = (
        "wo vacation",
        "wovacation",
        "wayfa",
        "egypt tour gates",
        "all royal egypt",
        "almallah",
        "dream desert",
    ),
) -> dict[str, Any]:
    """Flag foreign brand strings inside published elementor_library templates (404, image rights, headers, etc.)."""
    own_norm = (own_host or "").lower().replace("-", "").replace(".", "")
    is_central = "tours.dev.mad4b.com" in (own_host or "").lower()
    leaks: list[dict[str, Any]] = []
    for tpl in templates:
        raw = str(tpl.get("elementor_data") or "")
        if not raw:
            continue
        low = raw.lower()
        for term in brand_terms:
            t_norm = term.replace(" ", "")
            if t_norm in own_norm:
                continue
            if is_central and term in ("wo vacation", "wovacation"):
                continue
            cnt = low.count(term)
            if cnt > 0:
                leaks.append({
                    "id": tpl.get("id"),
                    "slug": tpl.get("slug"),
                    "term": term,
                    "count": cnt,
                })
    return {
        "ok": len(leaks) == 0,
        "own_host": own_host,
        "leaks_count": len(leaks),
        "leaks": leaks,
    }


def audit_theme_builder_conditions_parity(
    central_conditions: dict[int, list[str]],
    target_conditions: dict[int, list[str]],
) -> dict[str, Any]:
    """Compare published Theme Builder _elementor_conditions between central and a target site."""
    extra_on_target: list[dict[str, Any]] = []
    missing_on_target: list[dict[str, Any]] = []
    mismatched: list[dict[str, Any]] = []

    for tid, t_conds in sorted(target_conditions.items()):
        if tid not in central_conditions:
            extra_on_target.append({"template_id": tid, "target_conditions": t_conds})
        elif sorted(central_conditions[tid]) != sorted(t_conds):
            mismatched.append({
                "template_id": tid,
                "central_conditions": central_conditions[tid],
                "target_conditions": t_conds,
            })

    for tid, c_conds in sorted(central_conditions.items()):
        if tid not in target_conditions:
            missing_on_target.append({"template_id": tid, "central_conditions": c_conds})

    return {
        "ok": len(extra_on_target) == 0 and len(missing_on_target) == 0 and len(mismatched) == 0,
        "extra_on_target": extra_on_target,
        "missing_on_target": missing_on_target,
        "mismatched": mismatched,
    }


def audit_jet_query_type_parity(
    central_queries: dict[str, dict[str, Any]],
    target_queries: dict[str, dict[str, Any]],
) -> dict[str, Any]:
    """Flag wp_jet_post_types query rows whose query_type, taxonomy, or post_type drifts from central."""
    mismatches: list[dict[str, Any]] = []
    missing_on_target: list[str] = []
    empty_meta_keys: list[dict[str, Any]] = []

    for qid, cv in sorted(central_queries.items()):
        if qid not in target_queries:
            missing_on_target.append(qid)
            continue
        tv = target_queries[qid]
        if (
            tv.get("query_type") != cv.get("query_type")
            or tv.get("taxonomy") != cv.get("taxonomy")
            or tv.get("post_type") != cv.get("post_type")
        ):
            mismatches.append({
                "query_id": qid,
                "central_query_type": cv.get("query_type"),
                "target_query_type": tv.get("query_type"),
                "central_taxonomy": cv.get("taxonomy"),
                "target_taxonomy": tv.get("taxonomy"),
                "central_post_type": cv.get("post_type"),
                "target_post_type": tv.get("post_type"),
            })
        if tv.get("has_empty_meta_key"):
            empty_meta_keys.append({"query_id": qid, "site": "target"})
        if cv.get("has_empty_meta_key"):
            empty_meta_keys.append({"query_id": qid, "site": "central"})

    return {
        "ok": len(mismatches) == 0 and len(empty_meta_keys) == 0,
        "missing_count": len(missing_on_target),
        "missing_on_target": missing_on_target,
        "mismatches_count": len(mismatches),
        "mismatches": mismatches,
        "empty_meta_keys_count": len(empty_meta_keys),
        "empty_meta_keys": empty_meta_keys,
    }


def audit_elementor_css_completeness(
    templates: list[dict[str, Any]],
    min_css_bytes: int = 200,
) -> dict[str, Any]:
    """Detect missing or truncated Elementor post-<id>.css files missing child element IDs."""
    issues: list[dict[str, Any]] = []
    for tpl in templates:
        tid = tpl.get("id")
        css_bytes = int(tpl.get("css_bytes") or 0)
        expected_ids = [str(x) for x in (tpl.get("expected_child_ids") or []) if x]
        present_css = str(tpl.get("css_text") or "")
        if css_bytes <= 0:
            issues.append({"template_id": tid, "reason": "missing_css_file", "css_bytes": css_bytes})
            continue
        if css_bytes < min_css_bytes and expected_ids:
            issues.append({"template_id": tid, "reason": "css_below_min_bytes", "css_bytes": css_bytes})
            continue
        missing_ids = [eid for eid in expected_ids if f"elementor-element-{eid}" not in present_css]
        if missing_ids:
            issues.append({
                "template_id": tid,
                "reason": "missing_child_selectors",
                "css_bytes": css_bytes,
                "missing_ids": missing_ids,
            })
    return {
        "ok": len(issues) == 0,
        "checked_count": len(templates),
        "issues_count": len(issues),
        "issues": issues,
    }


def audit_nav_menu_items_parity(
    canonical_items: list[dict[str, Any]],
    target_items: list[dict[str, Any]],
    menu_slug: str = "single-tour-page-menu",
) -> dict[str, Any]:
    """Detect missing nav menu items (e.g. Highlights #mad4b-tour-section-d90c3d1) compared to canonical."""
    canonical_urls = [str(it.get("url") or "").strip() for it in canonical_items if str(it.get("url") or "").strip()]
    target_urls = {str(it.get("url") or "").strip() for it in target_items if str(it.get("url") or "").strip()}
    missing = [
        {"title": it.get("title"), "url": str(it.get("url") or "").strip()}
        for it in canonical_items
        if str(it.get("url") or "").strip() and str(it.get("url") or "").strip() not in target_urls
    ]
    return {
        "ok": len(missing) == 0,
        "menu_slug": menu_slug,
        "canonical_count": len(canonical_urls),
        "target_count": len(target_urls),
        "missing": missing,
    }


def audit_template_canonical_hygiene(
    elements: Any,
    template_id: Any = None,
) -> dict[str, Any]:
    """Detect leftover (Associated) widgets, 'Tour Tour Cities' suffix drift, and sticky containers missing z_index."""
    issues: list[dict[str, Any]] = []
    for node in _iter_nodes(elements):
        if not isinstance(node, dict):
            continue
        nid = str(node.get("id") or "")
        wtype = str(node.get("widgetType") or "")
        settings = node.get("settings") or {}
        if not isinstance(settings, dict):
            continue
        if wtype == "text-editor":
            raw_ed = str(settings.get("editor") or "")
            if "(associated)" in raw_ed.lower():
                issues.append({"template_id": template_id, "element_id": nid, "reason": "leftover_associated_widget"})
        if wtype == "heading":
            dyn_title = str((settings.get("__dynamic__") or {}).get("title") or "")
            if "%20Tour%20Cities" in dyn_title or " Tour Cities" in dyn_title:
                issues.append({"template_id": template_id, "element_id": nid, "reason": "duplicate_tour_cities_suffix"})
        if settings.get("sticky") == "top" and settings.get("z_index") in (None, "", 0, "0"):
            issues.append({"template_id": template_id, "element_id": nid, "reason": "sticky_missing_z_index"})
    return {
        "ok": len(issues) == 0,
        "template_id": template_id,
        "issues_count": len(issues),
        "issues": issues,
    }


def audit_elementor_nav_menu_refs(
    elements: Any,
    existing_menu_slugs: set[str] | list[str],
    template_id: Any = None,
) -> dict[str, Any]:
    """Ensure every Elementor nav-menu widget references an existing WP nav_menu slug (prevents fallback to main-menu)."""
    valid_slugs = {str(s).strip() for s in existing_menu_slugs if str(s).strip()}
    issues: list[dict[str, Any]] = []
    checked = 0
    for node in _iter_nodes(elements):
        if not isinstance(node, dict):
            continue
        if str(node.get("widgetType") or "") != "nav-menu":
            continue
        checked += 1
        nid = str(node.get("id") or "")
        menu_slug = str((node.get("settings") or {}).get("menu") or "").strip()
        if not menu_slug or menu_slug not in valid_slugs:
            issues.append({
                "template_id": template_id,
                "element_id": nid,
                "menu_slug": menu_slug,
                "reason": "missing_or_empty_nav_menu_slug",
            })
    return {
        "ok": len(issues) == 0,
        "template_id": template_id,
        "checked_count": checked,
        "issues_count": len(issues),
        "issues": issues,
    }


def audit_jet_query_args_parity(
    central_queries: dict[str, dict[str, Any]],
    target_queries: dict[str, dict[str, Any]],
    *,
    require_hide_empty_taxonomies: tuple[str, ...] = ("destinations",),
) -> dict[str, Any]:
    """Generalized JetEngine query-args parity guard across all query rows.

    Flags drift in query_type, taxonomy, post_type, child_of, hide_empty,
    hierarchical, and empty meta_query[].key (generalizes q158/q254/q288 fixes).
    """
    mismatches: list[dict[str, Any]] = []
    empty_meta_keys: list[dict[str, Any]] = []
    hide_empty_warnings: list[dict[str, Any]] = []
    tracked_fields = ("query_type", "taxonomy", "post_type", "child_of", "hide_empty", "hierarchical")

    for qid, cv in sorted(central_queries.items()):
        c_mq = cv.get("meta_query") or []
        for idx, mq in enumerate(c_mq):
            if isinstance(mq, dict) and not str(mq.get("key") or "").strip():
                empty_meta_keys.append({"query_id": qid, "site": "central", "meta_idx": idx})

        if qid not in target_queries:
            continue
        tv = target_queries[qid]
        t_mq = tv.get("meta_query") or []
        for idx, mq in enumerate(t_mq):
            if isinstance(mq, dict) and not str(mq.get("key") or "").strip():
                empty_meta_keys.append({"query_id": qid, "site": "target", "meta_idx": idx})

        for field in tracked_fields:
            if tv.get(field) != cv.get(field):
                mismatches.append({
                    "query_id": qid,
                    "field": field,
                    "central": cv.get(field),
                    "target": tv.get(field),
                })

        tax = tv.get("taxonomy") or []
        if isinstance(tax, str):
            tax = [tax]
        if (
            tv.get("query_type") == "terms"
            and tv.get("hide_empty") is False
            and any(t in require_hide_empty_taxonomies for t in tax)
        ):
            hide_empty_warnings.append({"query_id": qid, "taxonomy": list(tax)})

    return {
        "ok": len(mismatches) == 0 and len(empty_meta_keys) == 0,
        "mismatches_count": len(mismatches),
        "mismatches": mismatches,
        "empty_meta_keys_count": len(empty_meta_keys),
        "empty_meta_keys": empty_meta_keys,
        "hide_empty_warnings_count": len(hide_empty_warnings),
        "hide_empty_warnings": hide_empty_warnings,
    }


def audit_kit_global_color_refs(
    elements: Any,
    kit_color_ids: set[str] | list[str],
    *,
    central_kit_color_ids: set[str] | list[str] | None = None,
    template_id: Any = None,
) -> dict[str, Any]:
    """Verify every globals/colors?id=<id> reference and canonical central color ID exists in the active kit."""
    target_ids = {str(x).strip() for x in kit_color_ids if str(x).strip()}
    missing_refs: list[dict[str, Any]] = []

    for node in _iter_nodes(elements):
        if not isinstance(node, dict):
            continue
        nid = str(node.get("id") or "")
        globs = (node.get("settings") or {}).get("__globals__") or {}
        if not isinstance(globs, dict):
            continue
        for prop, val in globs.items():
            sval = str(val or "")
            if "colors?id=" in sval:
                cid = sval.split("colors?id=", 1)[1].split("&", 1)[0].strip()
                if cid and cid not in target_ids:
                    missing_refs.append({
                        "template_id": template_id,
                        "element_id": nid,
                        "property": prop,
                        "color_id": cid,
                    })

    missing_from_central: list[str] = []
    if central_kit_color_ids is not None:
        canonical_ids = {str(x).strip() for x in central_kit_color_ids if str(x).strip()}
        missing_from_central = sorted(canonical_ids - target_ids)

    return {
        "ok": len(missing_refs) == 0 and len(missing_from_central) == 0,
        "template_id": template_id,
        "missing_refs_count": len(missing_refs),
        "missing_refs": missing_refs,
        "missing_from_central": missing_from_central,
    }


def audit_elementor_css_entities(
    templates: list[dict[str, Any]],
) -> dict[str, Any]:
    """Flag HTML-escaped entities (&gt;, &lt;, &amp;) in generated Elementor post-<id>.css files or missing CSS."""
    issues: list[dict[str, Any]] = []
    entities = ("&gt;", "&lt;", "&amp;")
    for tpl in templates:
        tid = tpl.get("id")
        css_bytes = int(tpl.get("css_bytes") or 0)
        css_text = str(tpl.get("css_text") or "")
        if css_bytes <= 0:
            issues.append({"template_id": tid, "reason": "missing_css_file"})
            continue
        found = {ent: css_text.count(ent) for ent in entities if ent in css_text}
        if found:
            issues.append({"template_id": tid, "reason": "html_escaped_css_entity", "entities": found})
    return {
        "ok": len(issues) == 0,
        "checked_count": len(templates),
        "issues_count": len(issues),
        "issues": issues,
    }


def audit_static_asset_permissions(
    entries: list[dict[str, Any]],
) -> dict[str, Any]:
    """Flag non-world-traversable dirs (mode & 0o005 != 0o005) or unreadable static assets (mode & 0o004 == 0)."""
    issues: list[dict[str, Any]] = []
    for entry in entries:
        path = str(entry.get("path") or "")
        kind = str(entry.get("kind") or "file")
        mode = int(entry.get("mode") or 0)
        if kind == "dir":
            if (mode & 0o005) != 0o005:
                issues.append({"path": path, "kind": kind, "mode": oct(mode), "reason": "dir_not_world_traversable"})
        else:
            if (mode & 0o004) == 0:
                issues.append({"path": path, "kind": kind, "mode": oct(mode), "reason": "asset_not_world_readable"})
    return {
        "ok": len(issues) == 0,
        "checked_count": len(entries),
        "issues_count": len(issues),
        "issues": issues,
    }


def resolve_equivalent_entity_id(
    entity_type: str,
    canonical_id: str | int,
    bindings: dict[str, dict[str, Any]] | None,
) -> tuple[str, bool]:
    """Resolve a canonical central ID to a locally bound equivalent ID when present.

    Supports queries, filters, listings, templates, kits, and menus.
    Returns (resolved_id, is_bound_equivalent).
    """
    cid = str(canonical_id).strip()
    if not bindings or not isinstance(bindings, dict):
        return cid, False
    bucket = bindings.get(entity_type) or {}
    if not isinstance(bucket, dict):
        return cid, False
    entry = bucket.get(cid)
    if isinstance(entry, dict):
        local_id = str(entry.get("local_id") or "").strip()
        if local_id:
            return local_id, True
    elif isinstance(entry, (str, int)) and str(entry).strip():
        return str(entry).strip(), True
    return cid, False


def audit_equivalence_aware_parity(
    entity_type: str,
    central_items: dict[str, dict[str, Any]],
    target_items: dict[str, dict[str, Any]],
    bindings: dict[str, dict[str, Any]] | None = None,
    *,
    compare_fields: tuple[str, ...] = ("semantic_key", "content_hash"),
) -> dict[str, Any]:
    """Idempotent parity audit that honors local functional-equivalence bindings.

    Prevents re-reconciling already-bound equivalent entities (queries, filters,
    listings, templates, kits, menus) while still catching dangling bindings,
    field drift behind valid bindings, and truly missing canonical items.
    """
    already_reconciled: list[dict[str, str]] = []
    drifted: list[dict[str, Any]] = []
    dangling_bindings: list[dict[str, str]] = []
    missing_on_target: list[str] = []

    for raw_cid, cval in sorted(central_items.items()):
        cid = str(raw_cid)
        resolved_id, is_bound = resolve_equivalent_entity_id(entity_type, cid, bindings)
        if resolved_id not in target_items:
            if is_bound:
                dangling_bindings.append({"canonical_id": cid, "local_id": resolved_id})
            else:
                missing_on_target.append(cid)
            continue

        tval = target_items[resolved_id]
        field_diffs: dict[str, dict[str, Any]] = {}
        for field in compare_fields:
            if field in cval or field in tval:
                if cval.get(field) != tval.get(field):
                    field_diffs[field] = {"central": cval.get(field), "target": tval.get(field)}

        if field_diffs:
            drifted.append({
                "canonical_id": cid,
                "local_id": resolved_id,
                "bound_equivalent": is_bound,
                "diffs": field_diffs,
            })
        else:
            already_reconciled.append({
                "canonical_id": cid,
                "local_id": resolved_id,
                "status": "equivalent_bound" if is_bound else "exact_id_match",
            })

    has_gaps = bool(drifted or dangling_bindings or missing_on_target)
    return {
        "ok": not has_gaps,
        "entity_type": entity_type,
        "already_reconciled_count": len(already_reconciled),
        "already_reconciled": already_reconciled,
        "drifted_count": len(drifted),
        "drifted": drifted,
        "dangling_bindings_count": len(dangling_bindings),
        "dangling_bindings": dangling_bindings,
        "missing_on_target_count": len(missing_on_target),
        "missing_on_target": missing_on_target,
    }


def audit_listing_query_compatibility(
    elements: Any,
    queries_by_id: dict[str, dict[str, Any]],
    listings_by_id: dict[str, dict[str, Any]],
) -> dict[str, Any]:
    """Detect jet-listing-grid widgets where an active custom query contradicts the listing card source.

    Catches bugs like feeding a `terms` query (`tour-types`) into a `posts` listing card
    (`tours-and-activities`), incompatible `post_type`/`taxonomy` sets, or overriding a
    widget's native `posts_query` with a non-`posts` custom query.
    """
    issues: list[dict[str, Any]] = []
    checked = 0
    for node in _iter_nodes(elements):
        if node.get("widgetType") != "jet-listing-grid":
            continue
        settings = node.get("settings") or {}
        if not isinstance(settings, dict):
            continue
        cq_flag = str(settings.get("custom_query") or "").strip().lower()
        cqid = str(settings.get("custom_query_id") or "").strip()
        lid = str(settings.get("lisitng_id") or settings.get("listing_id") or "").strip()
        wid = str(node.get("id") or "")
        if cq_flag != "yes" or not cqid or not lid:
            continue
        checked += 1
        q = queries_by_id.get(cqid)
        lst = listings_by_id.get(lid)
        if not q or not lst:
            continue
        q_type = str(q.get("query_type") or "").strip().lower()
        l_source = str(lst.get("source") or "").strip().lower()
        if q_type and l_source and q_type != l_source:
            issues.append({
                "code": "query_listing_source_mismatch",
                "widget_id": wid,
                "custom_query_id": cqid,
                "query_type": q_type,
                "listing_id": lid,
                "listing_source": l_source,
            })
            continue
        if q_type == "posts" and l_source == "posts":
            q_pts = {str(x).strip() for x in (q.get("post_type") or []) if str(x).strip()}
            l_pt = str(lst.get("post_type") or "").strip()
            if q_pts and l_pt and l_pt not in q_pts:
                issues.append({
                    "code": "query_listing_entity_mismatch",
                    "widget_id": wid,
                    "custom_query_id": cqid,
                    "query_post_types": sorted(q_pts),
                    "listing_id": lid,
                    "listing_post_type": l_pt,
                })
        elif q_type == "terms" and l_source == "terms":
            q_taxes = {str(x).strip() for x in (q.get("taxonomy") or []) if str(x).strip()}
            l_tax = str(lst.get("taxonomy") or "").strip()
            if q_taxes and l_tax and l_tax not in q_taxes:
                issues.append({
                    "code": "query_listing_entity_mismatch",
                    "widget_id": wid,
                    "custom_query_id": cqid,
                    "query_taxonomies": sorted(q_taxes),
                    "listing_id": lid,
                    "listing_taxonomy": l_tax,
                })
        native_pq = settings.get("posts_query") or []
        if q_type and q_type != "posts" and isinstance(native_pq, list) and len(native_pq) > 0:
            issues.append({
                "code": "custom_query_overrides_native_posts_query",
                "widget_id": wid,
                "custom_query_id": cqid,
                "query_type": q_type,
                "native_posts_query_clauses": len(native_pq),
            })

    return {
        "ok": len(issues) == 0,
        "checked_grids": checked,
        "issues_count": len(issues),
        "issues": issues,
    }


def audit_listing_card_role_parity(
    central_grids: dict[str, str],
    target_grids: dict[str, str],
    listings_central: dict[str, dict[str, Any]],
    listings_target: dict[str, dict[str, Any]],
) -> dict[str, Any]:
    """Compare bound listing cards by semantic role rather than raw ID existence.

    Catches swaps like binding a Countries section to a `Destination/Zone Terms Listing`
    (`45929`) instead of `Destination/Country Terms Listing` (`45928`) even when both
    listing templates exist and are published.
    """
    mismatches: list[dict[str, Any]] = []
    matched = 0
    for grid_key, c_lid in sorted(central_grids.items()):
        t_lid = target_grids.get(grid_key)
        if not t_lid:
            continue
        c_meta = listings_central.get(str(c_lid)) or {}
        t_meta = listings_target.get(str(t_lid)) or {}
        c_role = (
            _norm_semantic_label(c_meta.get("title")),
            str(c_meta.get("source") or "").strip().lower(),
            str(c_meta.get("post_type") or c_meta.get("taxonomy") or "").strip().lower(),
        )
        t_role = (
            _norm_semantic_label(t_meta.get("title")),
            str(t_meta.get("source") or "").strip().lower(),
            str(t_meta.get("post_type") or t_meta.get("taxonomy") or "").strip().lower(),
        )
        if c_role != t_role:
            mismatches.append({
                "code": "listing_card_role_mismatch",
                "grid_key": grid_key,
                "central_listing_id": str(c_lid),
                "central_role": list(c_role),
                "target_listing_id": str(t_lid),
                "target_role": list(t_role),
            })
        else:
            matched += 1
    return {
        "ok": len(mismatches) == 0,
        "matched_count": matched,
        "mismatches_count": len(mismatches),
        "mismatches": mismatches,
    }


def audit_nginx_fastcgi_cache_persistence(site_config: dict[str, Any]) -> dict[str, Any]:
    """Verify Dockerized Nginx fastcgi_cache is safely configured and mounted persistently."""
    issues: list[str] = []
    conf_text = str(site_config.get("nginx_conf") or "")
    if "fastcgi_cache_path" not in conf_text:
        issues.append("missing_fastcgi_cache_path")
    if not site_config.get("conf_mounted_ro", False):
        issues.append("nginx_conf_not_mounted_persistently")
    for marker in ("wp-admin", "wordpress_logged_in", "woocommerce_items_in_cart"):
        if marker not in conf_text:
            issues.append(f"missing_bypass_marker:{marker}")
    return {
        "ok": len(issues) == 0,
        "site": str(site_config.get("site") or ""),
        "issues_count": len(issues),
        "issues": issues,
    }


def audit_elementor_shortcode_consumers(
    elements: Any,
    registered_shortcodes: set[str] | list[str] | tuple[str, ...],
    *,
    ignore_tags: tuple[str, ...] = ("elementor-tag",),
) -> dict[str, Any]:
    """Detect raw Elementor shortcode consumers whose handler is missing at runtime.

    Prevents regressions like printing literal `[global_offer_template slot=badge]` on
    tour cards when a reconciled template is rendered on a site missing the handler.
    """
    import re as _re

    registered = {str(t).strip() for t in registered_shortcodes if str(t).strip()}
    ignored = {str(t).strip() for t in ignore_tags}
    missing: dict[str, int] = {}
    scanned = 0
    for node in _iter_nodes(elements):
        settings = node.get("settings") or {}
        if not isinstance(settings, dict):
            continue
        sc = settings.get("shortcode")
        if not isinstance(sc, str) or "[" not in sc:
            continue
        scanned += 1
        for tag in _re.findall(r"\[([a-zA-Z0-9_-]+)", sc):
            if tag in ignored:
                continue
            if tag not in registered:
                missing[tag] = missing.get(tag, 0) + 1
    return {
        "ok": len(missing) == 0,
        "scanned_widgets": scanned,
        "missing_count": sum(missing.values()),
        "missing_shortcodes": missing,
    }


def audit_mu_plugin_runtime_dependencies(
    defined_functions: set[str] | list[str] | tuple[str, ...],
    required_functions: set[str] | list[str] | tuple[str, ...] = (
        "shared_presentation_public_tour_query_args_v1",
    ),
) -> dict[str, Any]:
    """Detect missing PHP runtime helper functions required by MU-plugins.

    Prevents silent empty-grid failures such as `041-mad4b-company-home-sections-v1.php:234`
    setting `$args['post__in'] = [0]` when `shared_presentation_public_tour_query_args_v1`
    is absent.
    """
    defined = {str(f).strip() for f in defined_functions if str(f).strip()}
    required = [str(f).strip() for f in required_functions if str(f).strip()]
    missing = [f for f in required if f not in defined]
    return {
        "ok": len(missing) == 0,
        "required_count": len(required),
        "missing_count": len(missing),
        "missing_functions": missing,
    }


def audit_live_home_empty_grids(
    html: str,
    *,
    section_ids: tuple[str, ...] | list[str] = ("f7aad8",),
    empty_markers: tuple[str, ...] = ("jet-listing-not-found",),
) -> dict[str, Any]:
    """Detect rendered empty-grid DOM nodes in live homepage HTML after cache/CDN.

    Matches only real `<div class="...jet-listing-not-found...">` elements and ignores
    JetEngine config JSON attributes such as `not_found_message: "No data was found"`.
    """
    import re as _re

    text = html or ""
    dom_hits: list[dict[str, Any]] = []
    for m in _re.finditer(r'<[^>]*class="[^"]*jet-listing-not-found[^"]*"[^>]*>', text, _re.S):
        tag = m.group(0)
        qid = _re.search(r'data-query-id="([^"]*)"', tag)
        lid = _re.search(r'data-listing-id="([^"]*)"', tag)
        ids = _re.findall(r'data-id="([^"]+)"', text[max(0, m.start() - 1200):m.start()])
        dom_hits.append({
            "widget_data_id": ids[-1] if ids else None,
            "query_id": qid.group(1) if qid else None,
            "listing_id": lid.group(1) if lid else None,
        })
    section_set = {str(s) for s in section_ids}
    section_hits = [h for h in dom_hits if h.get("widget_data_id") in section_set]
    return {
        "ok": len(dom_hits) == 0,
        "empty_grid_count": len(dom_hits),
        "empty_grids": dom_hits,
        "section_hits": section_hits,
    }


def audit_jet_query_meta_query_ui_schema(
    queries: list[dict[str, Any]],
) -> dict[str, Any]:
    """Detect JetEngine Query Builder meta_query shapes that break Vue repeater expand/collapse.

    Flags:
    - `'relation'` key nested inside `meta_query` (should be sibling `meta_query_relation`)
    - non-sequential/non-numeric clause keys
    - clauses missing `_id`
    - raw PHP array `value` instead of scalar/comma string expected by the UI
    """
    issues: list[dict[str, Any]] = []
    for q in queries or []:
        qid = q.get("id")
        slug = str(q.get("query_id") or q.get("slug") or "")
        args = q.get("args") or {}
        if not isinstance(args, dict):
            continue
        for section in ("terms", "posts", "users", "repeater"):
            sec = args.get(section)
            if not isinstance(sec, dict):
                continue
            mq = sec.get("meta_query")
            if not isinstance(mq, dict) and not isinstance(mq, list):
                continue
            q_issues: list[str] = []
            if isinstance(mq, dict):
                if "relation" in mq:
                    q_issues.append("relation_inside_meta_query")
                items = [(k, v) for k, v in mq.items() if k != "relation"]
                expected_keys = [str(i) for i in range(len(items))]
                actual_keys = [str(k) for k, _ in items]
                if actual_keys != expected_keys:
                    q_issues.append("non_sequential_keys")
            else:
                items = list(enumerate(mq))
            rel = sec.get("meta_query_relation")
            if isinstance(rel, str) and rel != "" and rel != rel.lower():
                q_issues.append("uppercase_meta_query_relation")
            if len(items) > 1 and (rel is None or str(rel).strip() == ""):
                q_issues.append("missing_meta_query_relation")
            dyn_key = f"__dynamic_{section}"
            if section == "terms" and not isinstance(args.get(dyn_key), dict):
                q_issues.append("missing_dynamic_terms")
            for _, clause in items:
                if not isinstance(clause, dict):
                    q_issues.append("non_dict_clause")
                    continue
                if not clause.get("_id"):
                    q_issues.append("missing_clause_id")
                if isinstance(clause.get("value"), (list, dict)):
                    q_issues.append("array_clause_value")
                if not clause.get("type"):
                    q_issues.append("missing_clause_type")
            if q_issues:
                issues.append({
                    "id": qid,
                    "slug": slug,
                    "section": section,
                    "issues": sorted(set(q_issues)),
                })
    return {
        "ok": len(issues) == 0,
        "scanned_queries": len(queries or []),
        "issue_count": len(issues),
        "issues": issues,
    }


def audit_unified_travel_date_contract(
    *,
    option_enabled: str,
    home_html: str = "",
    require_flatpickr_in_html: bool = True,
) -> dict[str, Any]:
    """Ensure the unified TRAVEL DATES picker is enabled and loads flatpickr assets.

    Prevents silent regressions where `481-mad4b-travel-date-presentation.php` and JS/CSS
    files exist on disk, yet `mad4b_unified_date_enabled_v1` is unset/off so the homepage
    search bar renders without the Travel Dates picker or flatpickr assets.
    """
    issues: list[str] = []
    if str(option_enabled or "").strip().lower() != "on":
        issues.append("mad4b_unified_date_enabled_v1_not_on")
    has_flatpickr = "flatpickr" in (home_html or "").lower()
    if require_flatpickr_in_html and home_html and not has_flatpickr:
        issues.append("flatpickr_missing_in_live_html")
    return {
        "ok": len(issues) == 0,
        "option_enabled": str(option_enabled or ""),
        "has_flatpickr_in_html": has_flatpickr,
        "issues": issues,
    }


def audit_template_page_settings_custom_css_parity(
    canonical_css_len: int,
    target_templates: dict[str, int],
    *,
    min_ratio: float = 0.8,
) -> dict[str, Any]:
    """Detect missing `_elementor_page_settings['custom_css']` on synced templates.

    Prevents silent hover/layout regressions such as Header `#26212` and its WPML
    translations having `0` bytes of page-level custom_css while `central` has `5,715` bytes.
    """
    threshold = int(canonical_css_len * min_ratio)
    missing: list[dict[str, Any]] = []
    for tid, tlen in (target_templates or {}).items():
        if int(tlen or 0) < threshold:
            missing.append({
                "template_id": str(tid),
                "target_css_len": int(tlen or 0),
                "canonical_css_len": int(canonical_css_len),
            })
    return {
        "ok": len(missing) == 0,
        "canonical_css_len": int(canonical_css_len),
        "threshold": threshold,
        "missing_count": len(missing),
        "missing_templates": missing,
    }


def audit_floating_dropbar_contract(html: str) -> dict[str, Any]:
    """Ensure WPML dropdowns behave as floating Dropbars with zero layout shift.

    Checks that:
    - `mad4b-dropdown-ux-parity-css` is present in rendered HTML.
    - `.wpml-ls-sub-menu` is strictly `position: absolute` (never `position: static`).
    - Upward footer/viewport flip (`bottom: 100%` + `mad4b-drop-up`) is present.
    - Dynamic JS handler (`mad4b-dropdown-ux-parity-js` + `getBoundingClientRect`) is loaded.
    """
    src = html or ""
    low = src.lower()
    issues: list[str] = []
    has_css = 'id="mad4b-dropdown-ux-parity-css"' in low or "id='mad4b-dropdown-ux-parity-css'" in low
    if not has_css:
        issues.append("missing_dropdown_parity_css")
    if has_css:
        if "position: absolute !important" not in low and "position:absolute!important" not in low:
            issues.append("submenu_not_position_absolute")
        if "bottom: 100% !important" not in low and "bottom:100%!important" not in low:
            issues.append("missing_drop_up_rule")
    has_js = 'id="mad4b-dropdown-ux-parity-js"' in low or "id='mad4b-dropdown-ux-parity-js'" in low
    if not has_js:
        issues.append("missing_dropdown_parity_js")
    elif "getboundingclientrect" not in low or "mad4b-drop-up" not in low:
        issues.append("missing_viewport_direction_flip")
    return {
        "ok": len(issues) == 0,
        "has_css": has_css,
        "has_js": has_js,
        "issues": issues,
    }


def resolve_fluent_form_equivalent(
    canonical_title: str,
    target_forms: list[dict[str, Any]],
    *,
    canonical_id: int | str = 6,
) -> dict[str, Any]:
    """Resolve Fluent Form equivalence by normalized title/role rather than rigid ID.

    Prevents false positives and unnecessary re-reconciliation when a target site holds
    the same functional form under a shifted numeric ID (e.g., `dreamdesert` `id=5`
    for `Single Tour Order Form (#6)`).
    """
    def _norm(val: Any) -> str:
        return " ".join(str(val or "").strip().lower().split())

    want = _norm(canonical_title)
    canon_id_s = str(canonical_id)
    for row in target_forms or []:
        tid = str(row.get("id", ""))
        ttitle = _norm(row.get("title", ""))
        if ttitle == want:
            shifted = tid != canon_id_s
            return {
                "ok": True,
                "matched": True,
                "equivalent_id_shifted": shifted,
                "skip_reconcile": True,
                "canonical_id": canon_id_s,
                "target_id": tid,
                "target_title": str(row.get("title", "")),
                "status": "equivalent_id_shifted" if shifted else "exact_match",
            }
    return {
        "ok": False,
        "matched": False,
        "equivalent_id_shifted": False,
        "skip_reconcile": False,
        "canonical_id": canon_id_s,
        "target_id": None,
        "target_title": None,
        "status": "missing_by_role",
    }


def _normalize_mb_name(name: str) -> str:
    s = " ".join(str(name or "").strip().lower().split())
    for prefix in ("etg ", "mad4b — ", "mad4b · ", "mad4b "):
        if s.startswith(prefix):
            s = s[len(prefix):].strip()
    return s


def audit_jet_engine_config_parity(
    canonical_modules: list[str],
    target_modules: list[str],
    canonical_meta_boxes: list[str],
    target_meta_boxes: list[str],
) -> dict[str, Any]:
    """Verify JetEngine modules and brand-neutral semantic meta box coverage.

    Normalizes brand prefixes (`ETG`, `MAD4B`) so equivalent meta boxes (such as
    `ETG Tour Season Calendar` vs `Tour Season Calendar`) are not flagged or
    re-reconciled unnecessarily.
    """
    cm = {str(x) for x in (canonical_modules or []) if x}
    tm = {str(x) for x in (target_modules or []) if x}
    missing_modules = sorted(cm - tm)

    cmb = {_normalize_mb_name(x) for x in (canonical_meta_boxes or []) if x}
    tmb = {_normalize_mb_name(x) for x in (target_meta_boxes or []) if x}
    missing_meta_boxes = sorted(cmb - tmb)

    return {
        "ok": len(missing_modules) == 0 and len(missing_meta_boxes) == 0,
        "missing_modules": missing_modules,
        "missing_meta_boxes": missing_meta_boxes,
    }


def audit_taxonomy_terms_presence(
    term_counts: dict[str, int],
    *,
    required_taxonomies: tuple[str, ...] = (
        "season",
        "group-size-tiers",
        "service-family",
        "service-type",
        "programs",
        "package_levels",
    ),
) -> dict[str, Any]:
    """Flag core tour/pricing taxonomies that exist with zero terms."""
    empty_taxes = [
        tx for tx in required_taxonomies
        if int((term_counts or {}).get(tx, 0) or 0) <= 0
    ]
    return {
        "ok": len(empty_taxes) == 0,
        "empty_taxonomies": empty_taxes,
        "checked": list(required_taxonomies),
    }


def audit_jsf_filter_meta_drift(
    canonical_filters: dict[str, dict[str, Any]],
    target_filters: dict[str, dict[str, Any]],
    *,
    fields: tuple[str, ...] = ("source_tax", "query_var", "data_source"),
) -> dict[str, Any]:
    """Detect JetSmartFilters meta drift for shared published filter slugs."""
    drifted: list[dict[str, Any]] = []
    for slug, cmeta in (canonical_filters or {}).items():
        if not slug or slug not in (target_filters or {}):
            continue
        tmeta = target_filters[slug] or {}
        diffs = {}
        for f in fields:
            cv = str(cmeta.get(f, "") or "")
            tv = str(tmeta.get(f, "") or "")
            if cv != tv:
                diffs[f] = {"canonical": cv, "target": tv}
        if diffs:
            drifted.append({"slug": slug, "diffs": diffs})
    return {
        "ok": len(drifted) == 0,
        "drift_count": len(drifted),
        "drifted": drifted,
    }


def audit_jet_engine_meta_box_fields_parity(
    canonical_mb_fields: dict[str, list[str]],
    target_mb_fields: dict[str, list[str]],
) -> dict[str, Any]:
    """Catch missing fields inside *existing* JetEngine meta boxes.

    Prevents silent gaps where a meta box exists by ID/name on the target site
    (e.g. `almallah` `meta-1` missing `phone`, or `mad4b_tour_layout_page_options`
    missing 4 canonical tour-rate fields) while box-count checks pass.
    """
    missing_by_box: dict[str, list[str]] = {}
    for box_name, cfields in (canonical_mb_fields or {}).items():
        norm_key = _normalize_mb_name(box_name)
        tfields = None
        for tk, tv in (target_mb_fields or {}).items():
            if _normalize_mb_name(tk) == norm_key:
                tfields = {str(x) for x in (tv or []) if x}
                break
        if tfields is None:
            missing_by_box[box_name] = sorted({str(x) for x in (cfields or []) if x})
            continue
        diff = sorted({str(x) for x in (cfields or []) if x} - tfields)
        if diff:
            missing_by_box[box_name] = diff
    return {
        "ok": len(missing_by_box) == 0,
        "missing_by_box": missing_by_box,
    }


def audit_compiled_elementor_css_parity(
    canonical_css_map: dict[str, dict[str, Any]],
    target_css_map: dict[str, dict[str, Any]],
    *,
    min_ratio: float = 0.75,
    token_markers: tuple[str, ...] = (":hover", "/* End custom CSS */", "bmenhov", "bmenmut"),
) -> dict[str, Any]:
    """Compare compiled Elementor CSS files against canonical templates.

    Closes two silent parity gaps:
    1. Missing `_elementor_page_settings.custom_css` causing truncated popup CSS
       (e.g. `post-15284.css` 3,149 B vs canonical 8,906 B missing `/* End custom CSS */`).
    2. Stale compiled listing CSS missing `:hover` or global color tokens
       (e.g. `post-67125.css` missing `bmenhov`/`bmenmut`/`:hover`).
    """
    issues: list[dict[str, Any]] = []
    for key, cinfo in (canonical_css_map or {}).items():
        cbytes = int((cinfo or {}).get("css_bytes") or 0)
        ctext = str((cinfo or {}).get("css_text") or "")
        if cbytes <= 0:
            continue
        tinfo = (target_css_map or {}).get(key)
        if not isinstance(tinfo, dict):
            issues.append({"key": key, "reason": "missing_target_css_entry", "canonical_bytes": cbytes, "target_bytes": 0})
            continue
        tbytes = int(tinfo.get("css_bytes") or 0)
        ttext = str(tinfo.get("css_text") or "")
        if tbytes <= 0:
            issues.append({"key": key, "reason": "missing_compiled_css", "canonical_bytes": cbytes, "target_bytes": tbytes})
            continue
        if tbytes < int(cbytes * min_ratio):
            issues.append({
                "key": key,
                "reason": "compiled_css_truncated",
                "canonical_bytes": cbytes,
                "target_bytes": tbytes,
            })
        missing_markers = [
            m for m in token_markers
            if (m in ctext or bool((cinfo or {}).get(f"has_{m}")))
            and m not in ttext
        ]
        if ctext and missing_markers:
            issues.append({
                "key": key,
                "reason": "missing_compiled_css_markers",
                "missing_markers": missing_markers,
                "canonical_bytes": cbytes,
                "target_bytes": tbytes,
            })
    return {
        "ok": len(issues) == 0,
        "checked_count": len(canonical_css_map or {}),
        "issues_count": len(issues),
        "issues": issues,
    }


def _normalize_tb_condition_slot(cond: str) -> str:
    """Normalize tenant-specific numeric post/page IDs in Theme Builder conditions."""
    import re as _re
    parts = [p for p in str(cond or "").strip().split("/") if p]
    if not parts:
        return ""
    if len(parts) >= 4 and parts[0] in ("include", "exclude") and parts[1] == "singular" and parts[2] == "page" and parts[3].isdigit():
        return "/".join(parts[:3])
    return "/".join(parts)


def audit_theme_builder_condition_slots_parity(
    central_conditions: dict[int, list[str]],
    target_conditions: dict[int, list[str]],
) -> dict[str, Any]:
    """Compare Theme Builder condition slots across tenants without failing on localized template IDs."""
    c_slots: set[str] = set()
    for conds in central_conditions.values():
        for c in (conds or []):
            s = _normalize_tb_condition_slot(c)
            if s:
                c_slots.add(s)
    t_slots: set[str] = set()
    for conds in target_conditions.values():
        for c in (conds or []):
            s = _normalize_tb_condition_slot(c)
            if s:
                t_slots.add(s)
    missing_slots = sorted(c_slots - t_slots)
    extra_slots = sorted(t_slots - c_slots)
    return {
        "ok": len(missing_slots) == 0,
        "central_slots_count": len(c_slots),
        "target_slots_count": len(t_slots),
        "missing_slots": missing_slots,
        "extra_slots": extra_slots,
    }


def audit_empty_query_hide_policy(
    widgets: list[dict[str, Any]],
    *,
    require_empty_query_hide_listings: tuple[str, ...] = ("48562", "47129"),
) -> dict[str, Any]:
    """Ensure context-dependent jet-listing-grid widgets set native hide_widget_if='empty_query'."""
    req_set = {str(x) for x in require_empty_query_hide_listings}
    violations: list[dict[str, Any]] = []
    for w in widgets or []:
        lid = str(w.get("listing_id") or "")
        if lid in req_set and str(w.get("hide_widget_if") or "") != "empty_query":
            violations.append({
                "post_id": w.get("post_id"),
                "widget_id": w.get("widget_id"),
                "listing_id": lid,
                "hide_widget_if": w.get("hide_widget_if") or "",
            })
    return {
        "ok": len(violations) == 0,
        "checked_count": len(widgets or []),
        "violations_count": len(violations),
        "violations": violations,
    }


def audit_popup_custom_css_parity(
    central_popups: dict[str, dict[str, Any]],
    target_popups: dict[str, dict[str, Any]],
    *,
    min_ratio: float = 0.85,
    enabled_langs: set[str] | list[str] | tuple[str, ...] | None = None,
) -> dict[str, Any]:
    """Catch Elementor popup templates whose custom_css or compiled CSS regresses below central.

    Resolves target popups by exact popup_id first, then falls back to (slug, lang)
    or (title, lang) to handle legitimately shifted local post IDs. When enabled_langs
    is provided, central popups whose lang is non-empty and not enabled are skipped.
    """
    issues: list[dict[str, Any]] = []
    allowed_langs = {str(l).strip().lower() for l in enabled_langs if str(l).strip()} if enabled_langs else None

    by_slug_lang: dict[tuple[str, str], dict[str, Any]] = {}
    by_title_lang: dict[tuple[str, str], dict[str, Any]] = {}
    by_slug: dict[str, dict[str, Any]] = {}
    by_title: dict[str, dict[str, Any]] = {}
    for _tid, info in (target_popups or {}).items():
        if not isinstance(info, dict):
            continue
        sl = str(info.get("slug") or "").strip().lower()
        ti = str(info.get("title") or "").strip().lower()
        lg = str(info.get("lang") or "").strip().lower()
        if sl:
            by_slug_lang.setdefault((sl, lg), info)
            by_slug.setdefault(sl, info)
        if ti:
            by_title_lang.setdefault((ti, lg), info)
            by_title.setdefault(ti, info)

    for pid, c_info in sorted((central_popups or {}).items()):
        c_ccss = int(c_info.get("custom_css_bytes") or 0)
        c_file = int(c_info.get("compiled_css_bytes") or 0)
        if c_ccss == 0 and c_file == 0:
            continue
        c_lang = str(c_info.get("lang") or "").strip().lower()
        if allowed_langs is not None and c_lang and c_lang not in allowed_langs:
            continue
        c_slug = str(c_info.get("slug") or "").strip().lower()
        c_title = str(c_info.get("title") or "").strip().lower()
        t_info = None
        if c_slug and (c_slug, c_lang) in by_slug_lang:
            t_info = by_slug_lang[(c_slug, c_lang)]
        elif c_title and (c_title, c_lang) in by_title_lang:
            t_info = by_title_lang[(c_title, c_lang)]
        elif c_slug and not c_lang and c_slug in by_slug:
            t_info = by_slug[c_slug]
        elif c_title and not c_lang and c_title in by_title:
            t_info = by_title[c_title]
        if not isinstance(t_info, dict):
            cand = (target_popups or {}).get(pid)
            if isinstance(cand, dict):
                cand_slug = str(cand.get("slug") or "").strip().lower()
                if not c_slug or not cand_slug or cand_slug == c_slug:
                    t_info = cand
        if not isinstance(t_info, dict):
            issues.append({"popup_id": pid, "reason": "missing_popup_template"})
            continue
        t_ccss = int(t_info.get("custom_css_bytes") or 0)
        t_file = int(t_info.get("compiled_css_bytes") or 0)
        if c_ccss > 0 and t_ccss < int(c_ccss * min_ratio):
            issues.append({"popup_id": pid, "reason": "custom_css_truncated", "central_bytes": c_ccss, "target_bytes": t_ccss})
        if c_file > 0 and t_file < int(c_file * min_ratio):
            issues.append({"popup_id": pid, "reason": "compiled_css_truncated", "central_bytes": c_file, "target_bytes": t_file})
    return {
        "ok": len(issues) == 0,
        "issues_count": len(issues),
        "issues": issues,
    }


def audit_taxonomy_wpml_linkage(
    terms: list[dict[str, Any]],
    *,
    taxonomy: str = "season",
    wpml_sync_enabled: bool = True,
) -> dict[str, Any]:
    """Verify WPML translation linkage for a filter-bound taxonomy (e.g. season).

    Prevents translated terms (e.g. summer-de, summer-es, summer-fr, summer-it)
    from leaking into the English archive filter when icl_translations rows or
    taxonomies_sync_option flags are missing.
    """
    issues: list[dict[str, Any]] = []
    if not wpml_sync_enabled:
        issues.append({"taxonomy": taxonomy, "reason": "wpml_tax_sync_disabled"})
    base_trids: dict[str, Any] = {}
    import re as _re
    for t in terms or []:
        slug = str(t.get("slug") or "").strip().lower()
        lang = t.get("language_code")
        trid = t.get("trid")
        if not lang:
            issues.append({"taxonomy": taxonomy, "slug": slug, "reason": "unlinked_term_language"})
        if not trid:
            issues.append({"taxonomy": taxonomy, "slug": slug, "reason": "missing_trid_linkage"})
        m = _re.match(r"^(summer|winter)(?:-(ar|de|es|fr|it))?$", slug)
        if m:
            base, suffix_lang = m.group(1), (m.group(2) or "en")
            if suffix_lang == "en" and trid:
                base_trids[base] = trid
            elif lang and lang != suffix_lang:
                issues.append({"taxonomy": taxonomy, "slug": slug, "reason": "slug_lang_mismatch", "expected_lang": suffix_lang, "actual_lang": lang})
    for t in terms or []:
        slug = str(t.get("slug") or "").strip().lower()
        trid = t.get("trid")
        m = _re.match(r"^(summer|winter)-(ar|de|es|fr|it)$", slug)
        if m and m.group(1) in base_trids and trid and str(trid) != str(base_trids[m.group(1)]):
            issues.append({"taxonomy": taxonomy, "slug": slug, "reason": "trid_family_mismatch", "expected_trid": base_trids[m.group(1)], "actual_trid": trid})
    return {
        "ok": len(issues) == 0,
        "taxonomy": taxonomy,
        "scanned_terms": len(terms or []),
        "issue_count": len(issues),
        "issues": issues,
    }


def audit_tour_story_gallery_contract(
    *,
    has_story_php: bool,
    has_story_css: bool,
    css_mode_octal: str,
    php_has_numeric_id_host_fix: bool,
    css_has_button_specificity: bool,
    uael_tour_gallery_mode: str,
    sample_held_for_review: int = 0,
    has_photo_quality_php: bool = True,
    has_watermark_guard_php: bool = True,
    has_lineage_class: bool = True,
    has_resolution_engine_class: bool = True,
    sample_raw_gallery_count: int = 0,
    sample_story_image_count: int | None = None,
) -> dict[str, Any]:
    """Verify tour story gallery popup readiness across a WordPress site.

    Catches all regressions observed on almallah, dreamdesert, central, are, and etg:
      1. Missing mu-plugin PHP or CSS assets (mad4b-tour-story-gallery.*).
      2. Missing required dependency mu-plugins/classes (mad4b-tour-photo-quality.php,
         mad4b-tour-watermark-guard.php, MAD4B_Media_Visual_Lineage_V1,
         MAD4B_Gallery_Resolution_Engine_V1) which caused local_photo() to return
         null and drop all tour images into unverified_candidates on are/etg.
      3. Unreadable asset permissions such as 0600 (e.g. central).
      4. Missing numeric attachment-ID host resolution (dropped local IDs into
         foreign_tour_gallery_records_held_for_review on dreamdesert).
      5. Low-specificity pill tab CSS overridden by global theme button rules.
      6. mad4b_uael_tour_gallery_mode='active' suppressing story gallery enqueue.
      7. Silent mismatch where raw gallery postmeta has images > 0 but build()
         returns image_count == 0.
    """
    issues: list[str] = []
    if not has_story_php:
        issues.append("missing_story_gallery_php")
    if not has_story_css:
        issues.append("missing_story_gallery_css")
    if not has_photo_quality_php:
        issues.append("missing_photo_quality_php")
    if not has_watermark_guard_php:
        issues.append("missing_watermark_guard_php")
    if not has_lineage_class:
        issues.append("missing_visual_lineage_class")
    if not has_resolution_engine_class:
        issues.append("missing_gallery_resolution_engine_class")
    if has_story_css and css_mode_octal:
        try:
            mode_val = int(str(css_mode_octal).strip().lstrip("0") or "0", 8)
            if (mode_val & 0o004) == 0:
                issues.append("story_gallery_css_not_world_readable")
        except ValueError:
            issues.append("invalid_css_mode_octal")
    if has_story_php and not php_has_numeric_id_host_fix:
        issues.append("missing_numeric_id_host_resolution")
    if has_story_css and not css_has_button_specificity:
        issues.append("low_specificity_tab_button_css")
    if str(uael_tour_gallery_mode or "").strip().lower() == "active":
        issues.append("uael_addon_suppresses_story_gallery")
    if int(sample_held_for_review or 0) > 0:
        issues.append("local_tour_gallery_ids_held_for_review")
    if int(sample_raw_gallery_count or 0) > 0 and sample_story_image_count is not None and int(sample_story_image_count) == 0:
        issues.append("gallery_raw_nonzero_but_story_zero")
    return {
        "ok": len(issues) == 0,
        "issue_count": len(issues),
        "issues": issues,
    }


def verify_elementor_image_dynamic_tag_subclass(php_source: str) -> dict[str, Any]:
    """Ensure Elementor IMAGE_CATEGORY dynamic tag classes extend Data_Tag, not Tag.

    Elementor calls get_value() only on Data_Tag subclasses for IMAGE_CATEGORY tags.
    Extending Core\DynamicTags\Tag causes get_settings_for_display('image') to
    return an empty string and renders zero bytes on the frontend (seen across 5
    Mad4b sites in mu-plugins/brand-options-tags/elementor-tags.php).
    """
    import re as _re

    issues: list[str] = []
    class_blocks = list(
        _re.finditer(
            r"class\s+([A-Za-z0-9_]+)\s+extends\s+([^\{]+)\{",
            php_source or "",
        )
    )
    checked = 0
    for idx, match in enumerate(class_blocks):
        cls_name = match.group(1)
        parent = match.group(2).strip()
        start = match.end()
        end = class_blocks[idx + 1].start() if idx + 1 < len(class_blocks) else len(php_source)
        body = php_source[start:end]
        if "IMAGE_CATEGORY" not in body:
            continue
        checked += 1
        if not parent.endswith("Data_Tag"):
            issues.append(f"image_dynamic_tag_must_extend_data_tag:{cls_name}:{parent}")
    return {
        "ok": len(issues) == 0,
        "checked_image_tag_classes": checked,
        "issue_count": len(issues),
        "issues": issues,
    }


def verify_brand_why_us_integrity(
    site_key: str,
    *,
    why_icon_ids: list[Any] | None = None,
    active_langs: list[str] | None = None,
    lookfeel_options: dict[str, Any] | None = None,
    template_widget_count: int = 13,
    template_dynamic_count: int = 13,
    template_raw_text: str = "",
    has_brand_context_profile: bool = True,
) -> dict[str, Any]:
    """Audit Home Why Us Section dynamic binding, icons, and brand-context parity.

    Catches regressions observed across the 6-site Mad4b fleet:
      1. Empty mad4b_ux_why_{1..6}_icon option values (e.g. wayfatours, are, etg).
      2. Empty mad4b_ux_why_* copy options for active languages (wayfatours).
      3. Hardcoded/unbound widgets in Home Why Us templates (wayfatours, are).
      4. Cross-brand tag or headline leakage (e.g. wayfademo25921 on are).
      5. Legacy dead brand-feature-icon border CSS/HTML residue (wayfatours).
      6. Missing brand context profile while serving central demo copy (almallah, dreamdesert).
    """
    issues: list[str] = []
    opts = lookfeel_options or {}
    norm_site = str(site_key or "").strip().lower()

    if why_icon_ids is not None:
        empty_icons = [i + 1 for i, v in enumerate(why_icon_ids) if not str(v or "").strip() or str(v).strip() == "0"]
        if empty_icons:
            issues.append(f"empty_why_icon_options:{','.join(str(x) for x in empty_icons)}")

    langs = [str(l).strip().lower() for l in (active_langs or []) if str(l).strip()]
    for lang in langs:
        missing_copy = 0
        for idx in range(1, 7):
            if not str(opts.get(f"mad4b_ux_why_{idx}_title_{lang}") or "").strip():
                missing_copy += 1
            if not str(opts.get(f"mad4b_ux_why_{idx}_desc_{lang}") or "").strip():
                missing_copy += 1
        if missing_copy > 0:
            issues.append(f"missing_why_copy_options:{lang}:{missing_copy}")

    if int(template_widget_count or 0) > 0 and int(template_dynamic_count or 0) < int(template_widget_count):
        issues.append(f"unbound_why_us_widgets:{int(template_widget_count) - int(template_dynamic_count)}")

    raw = str(template_raw_text or "")
    if "brand-feature-icon" in raw:
        issues.append("legacy_brand_feature_icon_residue")

    is_wayfa = "wayfa" in norm_site
    if not is_wayfa:
        if "wayfademo25921" in raw or "From the Places on Your Mind to Tours You Can Choose" in raw:
            issues.append("cross_brand_wayfa_leakage")

    if not has_brand_context_profile:
        demo_marker = "Demo, Clearly Marked"
        has_demo = demo_marker in raw or any(
            demo_marker in str(opts.get(f"mad4b_ux_why_6_title_{l}") or "") for l in (langs or ["en"])
        )
        if has_demo:
            issues.append("missing_brand_context_profile_with_demo_copy")

    return {
        "ok": len(issues) == 0,
        "issue_count": len(issues),
        "issues": issues,
    }


def audit_fleet_cache_coherence_contract(site_state: dict[str, Any]) -> dict[str, Any]:
    """Audit live cache coherence, plugin/server alignment, TTL bounds, headers, and file permissions.

    Expected keys in ``site_state`` (all optional except site):
      - site: str
      - server_software: str (e.g. "nginx/1.28.3" or "LiteSpeed")
      - active_plugins: list[str]
      - litespeed_file_present: bool
      - ttl_pub: int | str | None
      - ttl_frontpage: int | str | None
      - wp_cache_enabled: bool
      - object_cache_enabled: bool
      - object_cache_dropin_present: bool
      - edge_isolation_verified: bool
      - response_headers: list[tuple[str, str]] | dict[str, str | list[str]]
      - unreadable_plugin_php_count: int
    """
    site = str(site_state.get("site") or "unknown")
    sw = str(site_state.get("server_software") or "").lower()
    is_nginx = "nginx" in sw and "litespeed" not in sw
    is_litespeed = "litespeed" in sw

    active = {str(p) for p in (site_state.get("active_plugins") or [])}
    ls_slug = "litespeed-cache/litespeed-cache.php"
    ls_active = ls_slug in active
    ls_present = bool(site_state.get("litespeed_file_present", False))

    findings: list[dict[str, Any]] = []

    if ls_active and is_nginx:
        findings.append({
            "site": site,
            "code": "cache_litespeed_active_on_nginx",
            "severity": "warning",
            "detail": "litespeed-cache is active on an Nginx origin (causes private Cache-Control and redundant X-LiteSpeed-* headers).",
        })

    if (not ls_active) and ls_present and is_litespeed:
        findings.append({
            "site": site,
            "code": "cache_litespeed_inactive_on_litespeed",
            "severity": "critical",
            "detail": "litespeed-cache is installed but inactive on a LiteSpeed origin (causes 10-20s uncached TTFB).",
        })

    for key in ("ttl_pub", "ttl_frontpage"):
        val = site_state.get(key)
        if val is not None and str(val).strip() != "":
            try:
                ttl = int(str(val).strip())
            except ValueError:
                ttl = -1
            if ttl > 2592000 or (0 <= ttl < 60):
                findings.append({
                    "site": site,
                    "code": "cache_ttl_out_of_bounds",
                    "severity": "warning",
                    "detail": f"{key}={val} is outside safe bounds (60..2592000s).",
                })

    if bool(site_state.get("wp_cache_enabled")) and bool(site_state.get("object_cache_enabled")) and not bool(site_state.get("object_cache_dropin_present")):
        findings.append({
            "site": site,
            "code": "cache_object_dropin_missing",
            "severity": "warning",
            "detail": "WP_CACHE and object cache are enabled, but wp-content/object-cache.php is missing.",
        })

    if ls_active and is_litespeed and site_state.get("edge_isolation_verified") is not True:
        findings.append({
            "site": site,
            "code": "cache_edge_isolation_unverified",
            "severity": "info",
            "detail": "LiteSpeed origin cache is active while CDN edge isolation remains intentionally unverified (private, max-age=0).",
        })

    headers = site_state.get("response_headers") or []
    vary_tokens: list[str] = []
    if isinstance(headers, dict):
        items = []
        for k, v in headers.items():
            if isinstance(v, list):
                items.extend((str(k), str(x)) for x in v)
            else:
                items.append((str(k), str(v)))
    else:
        items = [(str(k), str(v)) for k, v in headers]
    for k, v in items:
        if k.lower() == "vary":
            for tok in v.split(","):
                t = tok.strip().lower()
                if t:
                    vary_tokens.append(t)
    seen_vary: set[str] = set()
    dup_vary: list[str] = []
    for t in vary_tokens:
        if t in seen_vary and t not in dup_vary:
            dup_vary.append(t)
        seen_vary.add(t)
    if dup_vary:
        findings.append({
            "site": site,
            "code": "cache_duplicate_vary_header",
            "severity": "warning",
            "detail": f"Duplicate Vary header token(s): {', '.join(dup_vary)}.",
        })

    unreadable = int(site_state.get("unreadable_plugin_php_count") or 0)
    if unreadable > 0:
        findings.append({
            "site": site,
            "code": "cache_unreadable_plugin_php",
            "severity": "critical",
            "detail": f"{unreadable} plugin PHP file(s) are unreadable by www-data (e.g. root:root 0600).",
        })

    blocking = [f for f in findings if f["severity"] in ("critical", "warning")]
    return {
        "ok": len(blocking) == 0,
        "site": site,
        "finding_count": len(findings),
        "blocking_count": len(blocking),
        "findings": findings,
    }


def audit_css_unification_contract(page_state: dict) -> dict:
    """Validate CSS unification & Elementor ownership invariants for a rendered site."""
    site = str(page_state.get("site") or "unknown")
    findings: list[dict] = []

    duplicate_hrefs = list(page_state.get("duplicate_stylesheet_hrefs") or [])
    if duplicate_hrefs:
        findings.append({
            "site": site,
            "code": "css_duplicate_stylesheet_href",
            "severity": "critical",
            "detail": f"{len(duplicate_hrefs)} duplicate stylesheet href(s) loaded on page.",
        })

    stale_hfe = list(page_state.get("stale_hfe_override_handles") or [])
    if stale_hfe:
        findings.append({
            "site": site,
            "code": "css_stale_hfe_elementor_override",
            "severity": "critical",
            "detail": f"Stale HFE Elementor override handle(s) present: {', '.join(stale_hfe)}.",
        })

    je_dupes = int(page_state.get("duplicate_inline_dynamic_style_count") or 0)
    if je_dupes > 0:
        findings.append({
            "site": site,
            "code": "css_duplicate_inline_dynamic_style",
            "severity": "warning",
            "detail": f"{je_dupes} duplicate inline JetEngine dynamic <style> block(s) detected.",
        })

    kit_bytes = int(page_state.get("elementor_kit_css_bytes") or 0)
    elementor_active = bool(page_state.get("elementor_active", True))
    if elementor_active and kit_bytes <= 0:
        findings.append({
            "site": site,
            "code": "css_elementor_kit_missing_or_empty",
            "severity": "critical",
            "detail": "Active Elementor Kit CSS file is missing or empty.",
        })

    policy_configured = bool(page_state.get("css_unification_policy_configured", True))
    if not policy_configured:
        findings.append({
            "site": site,
            "code": "css_unification_policy_unconfigured",
            "severity": "warning",
            "detail": "Brand option mad4b_css_unification_policy_v1 is not configured.",
        })

    blocking = [f for f in findings if f["severity"] in ("critical", "warning")]
    return {
        "ok": len(blocking) == 0,
        "site": site,
        "finding_count": len(findings),
        "blocking_count": len(blocking),
        "findings": findings,
    }


def audit_mu_plugin_enqueued_asset_integrity(asset_state: dict) -> dict:
    """Catch missing/404 or unreadable MU-plugin CSS/JS assets before rollout."""
    site = str(asset_state.get("site") or "unknown")
    findings: list[dict] = []

    missing_assets = list(asset_state.get("missing_assets") or [])
    for item in missing_assets:
        findings.append({
            "site": site,
            "code": "mu_plugin_missing_css_asset_404",
            "severity": "critical",
            "detail": f"Enqueued MU-plugin asset missing on disk (404): {item}.",
        })

    unreadable_assets = list(asset_state.get("unreadable_assets") or [])
    for item in unreadable_assets:
        findings.append({
            "site": site,
            "code": "mu_plugin_asset_unreadable_mode",
            "severity": "warning",
            "detail": f"MU-plugin asset has non-world-readable permissions (e.g. 0600): {item}.",
        })

    blocking = [f for f in findings if f["severity"] in ("critical", "warning")]
    return {
        "ok": len(blocking) == 0,
        "site": site,
        "finding_count": len(findings),
        "blocking_count": len(blocking),
        "findings": findings,
    }


def audit_elementor_css_element_completeness(document_state: dict) -> dict:
    """Detect truncated or incomplete Elementor post-<id>.css compilation.

    Catches regressions such as listing 45928 where 7/8 elements in
    _elementor_data were omitted from compiled post-45928.css, collapsing
    rendered cards into unstyled rectangles.
    """
    post_id = document_state.get("post_id")
    element_ids = [str(eid) for eid in (document_state.get("element_ids") or []) if eid]
    css_text = str(document_state.get("css_text") or "")
    min_elements = int(document_state.get("min_elements", 3))
    issues = []

    missing_ids = [eid for eid in element_ids if eid not in css_text]
    if len(element_ids) >= min_elements and missing_ids:
        issues.append({
            "code": "ELEMENTOR_CSS_TRUNCATED_MISSING_ELEMENTS",
            "post_id": post_id,
            "total_elements": len(element_ids),
            "missing_count": len(missing_ids),
            "missing_ids": missing_ids[:20],
            "remediation": (
                f"Fix custom_css syntax errors on post {post_id} and regenerate "
                f"post-{post_id}.css via Elementor\Core\Files\CSS\Post::create({post_id})->update()."
            ),
        })

    if "!importamt" in css_text or "; !important" in css_text:
        issues.append({
            "code": "ELEMENTOR_CSS_SYNTAX_TYPO",
            "post_id": post_id,
            "remediation": f"Fix malformed !important declarations inside custom_css on post {post_id}.",
        })

    return {
        "ok": len(issues) == 0,
        "post_id": post_id,
        "total_elements": len(element_ids),
        "missing_count": len(missing_ids),
        "issues": issues,
    }


def audit_termmeta_foreign_media_urls(termmeta_state: dict) -> dict:
    """Detect foreign staging/source media URLs left in wp_termmeta.featured_image."""
    expected_host = str(termmeta_state.get("expected_host") or "").lower().strip()
    rows = list(termmeta_state.get("rows") or [])
    foreign_hosts = [str(h).lower().strip() for h in (termmeta_state.get("foreign_hosts") or ["staging.egypttourgates.com"])]
    issues = []

    for row in rows:
        val = str(row.get("meta_value") or "")
        low = val.lower()
        if not low.startswith(("http://", "https://")):
            continue
        is_foreign = any(fh and fh in low for fh in foreign_hosts)
        if not is_foreign and expected_host and expected_host not in low:
            is_foreign = True
        if is_foreign:
            issues.append({
                "code": "TERMMETA_FOREIGN_MEDIA_URL",
                "term_id": row.get("term_id"),
                "meta_key": row.get("meta_key", "featured_image"),
                "meta_value": val[:160],
                "has_local_thumb": bool(row.get("local_thumb_url")),
                "remediation": "Replace foreign media URL with the verified local wp_get_attachment_url(thumbnail_id).",
            })

    return {
        "ok": len(issues) == 0,
        "checked": len(rows),
        "foreign_count": len(issues),
        "issues": issues,
    }


def audit_atf_elementor_css_promotion(html_text: str) -> dict:
    """Verify front-page HTML promotes ATF Elementor CSS into <head> without duplicate body links."""
    import re
    lower = html_text.lower()
    body_idx = lower.find("<body")
    head_html = html_text[:body_idx] if body_idx != -1 else html_text
    body_html = html_text[body_idx:] if body_idx != -1 else ""
    m = re.search(
        r'<style\s+[^>]*id=["\']mad4b-(?:home-)?atf-elementor-css-v1["\'][^>]*data-post-ids=["\']([0-9,]+)["\'][^>]*>',
        head_html,
        re.IGNORECASE,
    )
    if not m:
        return {
            "ok": False,
            "code": "atf_elementor_css_missing_head_promotion",
            "promoted_ids": [],
            "duplicate_body_ids": [],
        }
    promoted = [int(x) for x in m.group(1).split(",") if x.strip().isdigit()]
    dups = []
    for pid in promoted:
        if re.search(rf'id=["\']elementor-post-{pid}-css["\']', body_html, re.IGNORECASE):
            dups.append(pid)
    return {
        "ok": len(dups) == 0 and len(promoted) > 0,
        "code": "ok" if not dups else "atf_elementor_css_duplicate_body_link",
        "promoted_ids": promoted,
        "duplicate_body_ids": dups,
    }


def audit_scenic_card_look_and_feel_alignment(look_and_feel: dict, listing_css_map: dict) -> dict:
    """Detect conflicts between JetEngine look-and-feel card shape and native Elementor listing CSS."""
    city_shape = str((look_and_feel or {}).get("mad4b_city_card_shape_v1", "circle")).strip()
    top_shape = str((look_and_feel or {}).get("top_cities_card_shape", "")).strip()
    conflicts = []
    if city_shape in ("landscape", "wide") and top_shape != "circle_center":
        for lid, css_text in (listing_css_map or {}).items():
            txt = str(css_text or "")
            if "elementor-element-95d1c9c" in txt and (
                "aspect-ratio: 1 / 1 !important" in txt or "border-radius: 50% !important" in txt
            ):
                conflicts.append(int(lid))
    return {
        "ok": len(conflicts) == 0,
        "code": "ok" if not conflicts else "scenic_card_look_and_feel_conflict",
        "conflict_listing_ids": sorted(conflicts),
    }

def audit_vary_header_hygiene(header_lines):
    """Detect duplicate Vary header tokens (e.g., duplicate Vary: Cookie)."""
    seen = {}
    duplicates = []
    for raw in header_lines or []:
        line = str(raw).strip()
        if not line.lower().startswith("vary:"):
            continue
        value = line.split(":", 1)[1]
        for token in value.split(","):
            tok = token.strip().lower()
            if not tok:
                continue
            seen[tok] = seen.get(tok, 0) + 1
    for tok, count in sorted(seen.items()):
        if count > 1:
            duplicates.append({"token": tok, "count": count})
    return {
        "ok": len(duplicates) == 0,
        "code": "ok" if not duplicates else "vary_header_duplicate",
        "duplicates": duplicates,
        "vary_counts": seen,
    }


def audit_mobile_cache_readiness(header_lines):
    """Verify public mobile homepage emits cache proof and is not vetoed to no-store."""
    cc = ""
    origin_cache = ""
    has_proof = False
    for raw in header_lines or []:
        line = str(raw).strip()
        low = line.lower()
        if low.startswith("cache-control:"):
            cc = line.split(":", 1)[1].strip().lower()
        elif low.startswith("x-wayfa-origin-cache:"):
            origin_cache = line.split(":", 1)[1].strip().upper()
        elif low.startswith("x-mad4b-mobile-css-ready:") or low.startswith("x-mad4b-mobile-css-native-complete:"):
            if line.split(":", 1)[1].strip() == "1":
                has_proof = True
    vetoed = ("no-store" in cc) or ("private" in cc) or (origin_cache == "MISS" and not has_proof)
    ok = (not vetoed) and has_proof
    return {
        "ok": ok,
        "code": "ok" if ok else "mobile_home_cache_vetoed",
        "cache_control": cc,
        "origin_cache": origin_cache,
        "has_mobile_css_proof": has_proof,
    }


def audit_invisible_listing_grids(html_text):
    """Flag listing grids or headings still rendered with elementor-invisible."""
    import re
    hits = []
    for m in re.finditer(r'class="([^"]*elementor-invisible[^"]*)"', str(html_text or "")):
        cls = m.group(1)
        if any(k in cls for k in ("jet-listing-grid", "loop-grid", "elementor-widget-posts")):
            hits.append(cls[:120])
    return {
        "ok": len(hits) == 0,
        "code": "ok" if not hits else "invisible_listing_grid",
        "count": len(hits),
        "samples": hits[:5],
    }



def audit_atf_inline_css_budget(html: str, max_bytes: int = 260000) -> dict:
    """Verify inline mad4b-atf-elementor-css-v1 stays within mobile Style & Layout budget."""
    import re
    m = re.search(r'<style[^>]*id=["\']mad4b-atf-elementor-css-v1["\'][^>]*>(.*?)</style>', html or "", re.S | re.I)
    size = len(m.group(1)) if m else 0
    return {"ok": size <= max_bytes, "bytes": size, "max_bytes": max_bytes}


def audit_carousel_aria_contract(html: str) -> dict:
    """Verify carousel ARIA normalizer strips invalid roles on <ul>/<li> (no role=region/presentation on <ul>)."""
    import re
    bad_ul = bool(re.search(r'<ul[^>]*jet-listing-grid__items[^>]*role=["\'](region|presentation)["\']', html or "", re.I))
    has_script = "mad4b-carousel-aria-v1" in (html or "")
    strips_roles = "removeAttribute('role')" in (html or "")
    ok = (not bad_ul) and (not has_script or strips_roles)
    return {"ok": ok, "bad_ul_role": bad_ul, "has_script": has_script, "strips_roles": strips_roles}


def audit_cls_sensitive_css_not_deferred(
    html: str,
    handles: tuple = ("uael-frontend-css", "woocommerce-layout-css", "woocommerce-general-css", "jet-search-css"),
) -> dict:
    """Prevent CLS regressions from async-deferring above-the-fold layout stylesheets."""
    import re
    deferred = []
    for h in handles:
        m = re.search(r'<link[^>]+id=["\']' + re.escape(h) + r'["\'][^>]*>', html or "", re.I)
        if m and "onload=" in m.group(0).lower():
            deferred.append(h)
    return {"ok": len(deferred) == 0, "deferred_cls_handles": deferred}


def audit_footer_dropbar_clipping_guard(php_source: str, html: str = "") -> dict:
    """Verify footer dropdown UX parity disables content-visibility:auto paint containment when open."""
    src = str(php_source or "")
    has_override = ("content-visibility: visible" in src) or ("content-visibility:visible" in src)
    has_contain_none = ("contain: none" in src) or ("contain:none" in src)
    has_live = (not html) or ("content-visibility: visible" in html) or ("content-visibility:visible" in html)
    ok = has_override and has_live
    return {
        "ok": ok,
        "code": "ok" if ok else "footer_dropbar_clipping_risk",
        "has_visibility_override": has_override,
        "has_contain_none": has_contain_none,
        "has_live_rule": has_live,
    }


def audit_tour_gallery_popup_hydration_contract(php_source: str, options: dict | None = None) -> dict:
    """Verify tour gallery popup layout keeps min-height + hydrate hook and gallery options active."""
    src = str(php_source or "")
    has_min_height = "min-height:" in src and "50dvh" in src
    has_hydrate = "mad4b-tour-gallery-popup-hydrate" in src and "elementor/popup/show" in src
    opts = options or {}
    inactive_opts = [
        k for k in ("mad4b_uael_tour_gallery_mode", "mad4b_uael_server_defer_mode")
        if k in opts and str(opts[k]).strip().lower() != "active"
    ]
    ok = has_min_height and has_hydrate and not inactive_opts
    return {
        "ok": ok,
        "code": "ok" if ok else "tour_gallery_popup_hydration_gap",
        "has_min_height": has_min_height,
        "has_hydrate_hook": has_hydrate,
        "inactive_options": inactive_opts,
    }


def audit_header_market_preferences_deps(php_source: str) -> dict:
    """Ensure mad4b-browser-journey-v1 is treated as optional in header-market-preferences.php."""
    src = str(php_source or "")
    hard_dep = "'mad4b-browser-journey-v1'" in src or '"mad4b-browser-journey-v1"' in src
    guarded = ("wp_script_is(" in src and "mad4b-browser-journey-v1" in src) or not hard_dep
    return {
        "ok": guarded,
        "code": "ok" if guarded else "header_market_hard_dep_risk",
        "references_journey": hard_dep,
        "is_optional_or_guarded": guarded,
    }


def audit_presentation_runtime_gate(php_source: str, runtime_mode: str = "presentation") -> dict:
    """Ensure shared-extra-display-mode.php respects MAD4B_PRESENTATION_RUNTIME_ENABLED."""
    if str(runtime_mode or "").lower() != "presentation":
        return {"ok": True, "code": "ok", "runtime_mode": runtime_mode, "has_gate": None}
    src = str(php_source or "")
    has_gate = "MAD4B_PRESENTATION_RUNTIME_ENABLED" in src
    return {
        "ok": has_gate,
        "code": "ok" if has_gate else "missing_presentation_runtime_gate",
        "runtime_mode": runtime_mode,
        "has_gate": has_gate,
    }


def audit_redeclaration_guard(
    php_source: str,
    function_name: str = "shared_presentation_public_tour_query_args_v1",
) -> dict:
    """Ensure shared adapter functions are wrapped in if (!function_exists(...))."""
    import re
    src = str(php_source or "")
    defines_fn = bool(re.search(r"function\s+" + re.escape(function_name) + r"\s*\(", src))
    has_guard = bool(re.search(r"function_exists\s*\(\s*[\x27\"]" + re.escape(function_name) + r"[\x27\"]\s*\)", src))
    ok = (not defines_fn) or has_guard
    return {
        "ok": ok,
        "code": "ok" if ok else "unguarded_function_redeclaration_risk",
        "function_name": function_name,
        "defines_function": defines_fn,
        "has_function_exists_guard": has_guard,
    }


def audit_wpml_cross_locale_linkage_hygiene(state: dict) -> dict:
    """Detect orphaned non-default WPML rows, foreign-locale term links, and stale zero counts."""
    unlinked_non_default = list(state.get("unlinked_non_default_rows") or [])
    foreign_term_links = list(state.get("foreign_term_links") or [])
    stale_zero_counts = [
        r for r in (state.get("taxonomy_counts") or [])
        if int(r.get("stored_cnt", 0)) == 0 and int(r.get("pub_cnt", 0)) > 0
    ]
    issues = []
    if unlinked_non_default:
        issues.append({"code": "WPML_UNLINKED_NON_DEFAULT_ROWS", "count": len(unlinked_non_default)})
    if foreign_term_links:
        issues.append({"code": "WPML_FOREIGN_TERM_LINKS", "count": len(foreign_term_links)})
    if stale_zero_counts:
        issues.append({"code": "TERM_TAXONOMY_STALE_ZERO_COUNT", "count": len(stale_zero_counts)})
    return {
        "ok": len(issues) == 0,
        "issues": issues,
        "unlinked_count": len(unlinked_non_default),
        "foreign_term_link_count": len(foreign_term_links),
        "stale_zero_count": len(stale_zero_counts),
    }


def audit_wpml_trid_language_collisions(
    rows: list[dict[str, Any]],
    default_lang: str = "en",
) -> dict[str, Any]:
    """Detect WPML icl_translations trid/language collisions across newly added or existing items.

    Catches the exact corruption pattern observed on taxonomy terms where distinct
    default-language child terms were bound as fr/de/es translations under a parent trid:
      - Missing icl_translations row (trid is None/0 or empty language_code)
      - Duplicate language_code inside the same (element_type, trid)
      - Root/child hierarchy mismatch inside the same (element_type, trid)
      - Self-referencing or default-language source_language_code anomalies
    """
    from collections import defaultdict

    default_lang = str(default_lang or "en").strip().lower()
    issues: list[dict[str, Any]] = []
    by_trid: dict[tuple[str, int], list[dict[str, Any]]] = defaultdict(list)

    for raw in rows or []:
        if not isinstance(raw, dict):
            continue
        el_type = str(raw.get("element_type") or "").strip()
        el_id = int(raw.get("element_id") or 0)
        trid_val = raw.get("trid")
        lang = str(raw.get("language_code") or "").strip().lower()
        src = raw.get("source_language_code")
        src_lang = str(src).strip().lower() if src not in (None, "", "NULL") else ""

        if not trid_val or int(trid_val) <= 0 or not lang:
            issues.append({
                "code": "WPML_MISSING_ICL_BINDING",
                "element_type": el_type,
                "element_id": el_id,
                "trid": trid_val,
                "language_code": lang,
            })
            continue

        trid = int(trid_val)
        if src_lang and src_lang == lang:
            issues.append({
                "code": "WPML_SOURCE_LANG_SELF_REF",
                "element_type": el_type,
                "element_id": el_id,
                "trid": trid,
                "language_code": lang,
            })
        elif lang == default_lang and src_lang:
            issues.append({
                "code": "WPML_DEFAULT_LANG_HAS_SOURCE",
                "element_type": el_type,
                "element_id": el_id,
                "trid": trid,
                "language_code": lang,
                "source_language_code": src_lang,
            })

        by_trid[(el_type, trid)].append(raw)

    for (el_type, trid), group in sorted(by_trid.items()):
        lang_counts: dict[str, list[int]] = defaultdict(list)
        has_root = False
        has_child = False
        for r in group:
            lang = str(r.get("language_code") or "").strip().lower()
            el_id = int(r.get("element_id") or 0)
            lang_counts[lang].append(el_id)
            if "parent_element_id" in r and r.get("parent_element_id") is not None:
                if int(r.get("parent_element_id") or 0) > 0:
                    has_child = True
                else:
                    has_root = True

        for lang, ids in sorted(lang_counts.items()):
            if len(ids) > 1:
                issues.append({
                    "code": "WPML_DUPLICATE_LANG_IN_TRID",
                    "element_type": el_type,
                    "trid": trid,
                    "language_code": lang,
                    "element_ids": ids,
                })

        if el_type.startswith("tax_") and has_root and has_child:
            issues.append({
                "code": "WPML_TRID_ROOT_CHILD_COLLISION",
                "element_type": el_type,
                "trid": trid,
                "element_ids": [int(r.get("element_id") or 0) for r in group],
            })

    return {
        "ok": len(issues) == 0,
        "issues_count": len(issues),
        "issues": issues,
        "trids_checked": len(by_trid),
    }


def audit_agentic_browsing_contract(
    ard_payload: dict[str, Any] | None,
    llms_status: int = 200,
    html: str = "",
    expected_host: str = "",
) -> dict[str, Any]:
    """Validate ARD v0.91 ard.json, /llms.txt status, select aria-label, img dims, and host hygiene."""
    issues: list[dict[str, Any]] = []

    if not isinstance(ard_payload, dict):
        issues.append({"code": "ARD_INVALID_JSON"})
    else:
        if not str(ard_payload.get("specVersion") or "").strip():
            issues.append({"code": "ARD_MISSING_SPEC_VERSION"})
        entries = ard_payload.get("entries")
        if not isinstance(entries, list) or len(entries) == 0:
            issues.append({"code": "ARD_EMPTY_ENTRIES"})
        else:
            for idx, entry in enumerate(entries):
                if not isinstance(entry, dict):
                    issues.append({"code": "ARD_INVALID_ENTRY", "index": idx})
                    continue
                eid = str(entry.get("id") or "")
                if not eid.startswith("urn:air:"):
                    issues.append({"code": "ARD_INVALID_ENTRY_URN", "index": idx, "id": eid})
                reps = entry.get("representativeQueries")
                if not isinstance(reps, list) or len(reps) == 0:
                    issues.append({"code": "ARD_MISSING_REP_QUERIES", "index": idx, "id": eid})

    if int(llms_status or 0) != 200:
        issues.append({"code": "LLMS_TXT_NON_200", "status": int(llms_status or 0)})

    if html:
        for m in re.finditer(r"<select\b[^>]*data-placeholder=[^>]*>", html, re.IGNORECASE):
            tag = m.group(0)
            if not re.search(r"\baria-(?:label|labelledby)\s*=", tag, re.IGNORECASE):
                issues.append({"code": "SELECT_PLACEHOLDER_MISSING_ARIA_LABEL", "tag": tag[:120]})

        for m in re.finditer(r"<img\b[^>]*>", html, re.IGNORECASE):
            tag = m.group(0)
            has_w = bool(re.search(r"\bwidth\s*=", tag, re.IGNORECASE))
            has_h = bool(re.search(r"\bheight\s*=", tag, re.IGNORECASE))
            if not (has_w and has_h):
                issues.append({"code": "IMG_MISSING_WIDTH_HEIGHT", "tag": tag[:120]})

        if expected_host:
            norm_host = expected_host.strip().lower().removeprefix("https://").removeprefix("http://").strip("/")
            if norm_host and norm_host != "tours.dev.mad4b.com" and "tours.dev.mad4b.com" in html.lower():
                issues.append({"code": "HARDCODED_TOURS_DEV_HOST", "expected_host": norm_host})

    return {
        "ok": len(issues) == 0,
        "issues_count": len(issues),
        "issues": issues,
    }


def audit_hero_mobile_min_height_contract(elements: Any) -> dict[str, Any]:
    """Ensure active (non-hidden-on-mobile) hero video containers have positive min_height_mobile or min_height.

    Intentionally preserves hide_mobile flags on desktop/duplicate widgets.
    """
    issues: list[dict[str, Any]] = []
    for node in _iter_nodes(elements):
        settings = node.get("settings") or {}
        if not isinstance(settings, dict):
            continue
        if str(settings.get("background_background") or "") != "video":
            continue
        if str(settings.get("hide_mobile") or "") == "hidden-mobile":
            continue
        m_min = settings.get("min_height_mobile")
        d_min = settings.get("min_height")
        m_sz = float(m_min.get("size") or 0) if isinstance(m_min, dict) and str(m_min.get("size") or "") != "" else 0.0
        d_sz = float(d_min.get("size") or 0) if isinstance(d_min, dict) and str(d_min.get("size") or "") != "" else 0.0
        if m_sz <= 0 and d_sz <= 0:
            issues.append({
                "code": "HERO_VIDEO_MISSING_MOBILE_MIN_HEIGHT",
                "element_id": str(node.get("id") or ""),
            })
    return {
        "ok": len(issues) == 0,
        "issues_count": len(issues),
        "issues": issues,
    }


def audit_combined_tours_operating_scope(
    rows: list[dict[str, Any]],
    operating_country_ids: list[int],
) -> dict[str, Any]:
    """Validate published combined-tours against operating territory scope.

    Catches the exact two failure modes that trigger HTTP 404 under
    020-mad4b-company-country-operating-scope-v1.php:
      - Missing/empty _mad4b_required_country_ids_v1 (HOLD_COUNTRY_EVIDENCE_MISSING)
      - Required country ID absent from service-activation.operating_country_ids (HOLD_COUNTRY_NOT_ENABLED)
    """
    op_set = {int(c) for c in (operating_country_ids or []) if int(c) > 0}
    issues: list[dict[str, Any]] = []
    checked = 0
    for raw in rows or []:
        if not isinstance(raw, dict):
            continue
        checked += 1
        post_id = int(raw.get("id") or 0)
        slug = str(raw.get("slug") or "")
        req_raw = raw.get("required_country_ids")
        req_ids = sorted({int(c) for c in (req_raw if isinstance(req_raw, list) else []) if int(c) > 0})
        if not req_ids:
            issues.append({
                "code": "HOLD_COUNTRY_EVIDENCE_MISSING",
                "id": post_id,
                "slug": slug,
            })
            continue
        if op_set:
            excluded = [cid for cid in req_ids if cid not in op_set]
            if excluded:
                issues.append({
                    "code": "HOLD_COUNTRY_NOT_ENABLED",
                    "id": post_id,
                    "slug": slug,
                    "excluded_country_ids": excluded,
                })
    return {
        "ok": len(issues) == 0,
        "checked": checked,
        "issues_count": len(issues),
        "issues": issues,
    }


def audit_runtime_invariants_contract(audit: dict[str, Any]) -> dict[str, Any]:
    """Validate MAD4B_SCP_Perf_Parity_Audit::audit_runtime_invariants() payload.

    Covers all runtime parity checks added for sitewide lazy grids (445 v1.3.0),
    Tour Highlights / Journey Discovery SSR protection, head-LCP CSS trimming,
    unified astra-child theme, and combined-tours operating scope readiness.
    """
    payload = audit if isinstance(audit, dict) else {}
    required_true_flags = (
        "agentic_readable",
        "signed_362_loaded",
        "guard_allows_nav_lazy",
        "pnd_requires_362",
        "currency_hydrated",
        "lazy445_sitewide",
        "lazy445_protects_journey_ssr",
        "highlights_group_api_ready",
        "lazy445_class_loaded",
        "head_lcp_css_trim_active",
        "theme_is_astra_child",
        "combined_tours_scope_ready",
    )
    issues: list[dict[str, Any]] = []
    for flag in required_true_flags:
        if payload.get(flag) is not True:
            issues.append({"code": f"INVARIANT_FALSE_{flag.upper()}", "field": flag, "value": payload.get(flag)})
    pnd_sites = int(payload.get("pnd_lazy_sites") or 0)
    if pnd_sites < 3:
        issues.append({"code": "INVARIANT_PND_LAZY_SITES_LOW", "value": pnd_sites})
    missing_ev = int(payload.get("combined_tours_missing_evidence") or 0)
    if missing_ev > 0:
        issues.append({"code": "COMBINED_TOURS_MISSING_EVIDENCE", "count": missing_ev})
    out_of_scope = int(payload.get("combined_tours_out_of_scope") or 0)
    if out_of_scope > 0:
        issues.append({"code": "COMBINED_TOURS_OUT_OF_SCOPE", "count": out_of_scope})
    return {
        "ok": len(issues) == 0,
        "issues_count": len(issues),
        "issues": issues,
    }


PR1352_REQUIRED_POLICY_KEYS = (
    "hero-lcp-preload",
    "device-render-prune",
    "head-defer-handles",
    "head-defer-css-handles",
    "perf-inline-bg-webp",
    "perf-atf-media-ccss",
    "perf-defer-below-fold-post-css",
    "perf-defer-jet-search-css",
    "perf-lcp-probe",
)

CROSS_SITE_PERF_MIN_VERSIONS = {
    "mad4b-head-lcp-and-render-optimizer-v1.php": (1, 37, 0),
    "mad4b-atf-elementor-css-v1.php": (1, 3, 3),
    "secondary-listing-lazy.php": (1, 0, 16),
    "native-listing-background-lazy.php": (1, 1, 0),
}

_FORBIDDEN_HOST_RE = re.compile(
    r"wayfatours\.com|allroyalegypt\.com|dreamdeserttours\.com|egypttourgates\.com|almallahgroup-mg\.com"
)


def _parse_semver_tuple(raw: str) -> tuple[int, int, int] | None:
    m = re.search(r"(\d+)\.(\d+)\.(\d+)", str(raw or ""))
    if not m:
        return None
    return (int(m.group(1)), int(m.group(2)), int(m.group(3)))


def _read_text_if_exists(path: Path) -> str:
    return path.read_text(encoding="utf-8", errors="replace") if path.is_file() else ""


def audit_pr1352_perf_parity_guards(plugins_root: str | Path) -> dict[str, Any]:
    """Mirror PR #1352 tools/audit_perf_parity_guards.py against a live/staged wp-content/plugins tree.

    Purely read-only. Verifies all 7 contracts and all 9 DOMAIN_POLICIES keys:
      1. mad4b-device-aware-render-guard-v1.php >= 1.2.0 + pre_option_elementor_element_cache_ttl = 'disable'
      2. Independent loader in mad4b-platform.php
      3. mad4b-head-lcp-and-render-optimizer-v1.php: suppress_faint_overlay_bg_on_mobile, CSS comment strip,
         data-mad4b-hero-poster/data-mad4b-static-lcp, wpml-browser-redirect in defer_handles
      4. SCP perf-parity audit: /perf-parity, 'mad4b perf-parity', 'mad4b/perf-parity-audit'
      5. SCP optimization planner: /optimization-plan, /optimization-plan/apply, CLI, Abilities,
         no flushall, no litespeed_purge_all, no hardcoded site hostnames
      6. SCP bootstrap wiring in mad4b-site-control-plane.php
      7. All 9 DOMAIN_POLICIES keys in class-mad4b-scp-site-policy-operations.php
    """
    root = Path(plugins_root)
    issues: list[dict[str, Any]] = []

    def add_issue(code: str, detail: str) -> None:
        issues.append({"code": code, "detail": detail})

    # 1. device-aware-render-guard
    guard_rel = "mad4b-platform/modules/presentation/mad4b-device-aware-render-guard-v1.php"
    guard = _read_text_if_exists(root / guard_rel)
    if not guard:
        add_issue("MISSING_FILE", guard_rel)
    else:
        mv = re.search(r"const\s+VERSION\s*=\s*'(\d+)\.(\d+)\.(\d+)'", guard)
        if not mv or tuple(int(x) for x in mv.groups()) < (1, 2, 0):
            add_issue("DEVICE_RENDER_GUARD_VERSION_LOW", "expected >= 1.2.0")
        if "pre_option_elementor_element_cache_ttl" not in guard:
            add_issue("DEVICE_RENDER_GUARD_MISSING_TTL_HOOK", guard_rel)
        if not re.search(r"['\"]disable['\"]", guard):
            add_issue("DEVICE_RENDER_GUARD_MISSING_DISABLE", guard_rel)

    # 2. independent loader in mad4b-platform.php
    plat_rel = "mad4b-platform/mad4b-platform.php"
    plat = _read_text_if_exists(root / plat_rel)
    if not plat:
        add_issue("MISSING_FILE", plat_rel)
    elif not re.search(
        r"if\s*\(\s*file_exists\(\s*__DIR__\s*\.\s*'/modules/presentation/mad4b-device-aware-render-guard-v1\.php'\s*\)\s*\)\s*\{\s*require_once\s+__DIR__\s*\.\s*'/modules/presentation/mad4b-device-aware-render-guard-v1\.php';\s*\}",
        plat,
        re.S,
    ):
        add_issue("PLATFORM_MISSING_INDEPENDENT_RENDER_GUARD_LOADER", plat_rel)

    # 3. head-lcp-and-render-optimizer-v1.php
    lcp_rel = "mad4b-platform/modules/presentation/mad4b-head-lcp-and-render-optimizer-v1.php"
    lcp = _read_text_if_exists(root / lcp_rel)
    if not lcp:
        add_issue("MISSING_FILE", lcp_rel)
    else:
        for pat, code in (
            (r"function\s+suppress_faint_overlay_bg_on_mobile\s*\(", "HEAD_LCP_MISSING_SUPPRESS_FAINT_OVERLAY"),
            (r"preg_replace\s*\(\s*'#/\\\*.*?\\\*/#s'", "HEAD_LCP_MISSING_CSS_COMMENT_STRIP"),
            (r"data-mad4b-hero-poster", "HEAD_LCP_MISSING_HERO_POSTER_GUARD"),
            (r"data-mad4b-static-lcp", "HEAD_LCP_MISSING_STATIC_LCP_GUARD"),
            (r"'wpml-browser-redirect'", "HEAD_LCP_MISSING_WPML_BROWSER_REDIRECT_DEFER"),
        ):
            if not re.search(pat, lcp, re.S):
                add_issue(code, lcp_rel)

    # 4. SCP perf-parity audit
    audit_rel = "mad4b-site-control-plane/includes/class-mad4b-scp-perf-parity-audit.php"
    audit = _read_text_if_exists(root / audit_rel)
    if not audit:
        add_issue("MISSING_FILE", audit_rel)
    else:
        for needle, code in (
            ("'/perf-parity'", "SCP_PERF_PARITY_MISSING_REST"),
            ("'mad4b perf-parity'", "SCP_PERF_PARITY_MISSING_CLI"),
            ("'mad4b/perf-parity-audit'", "SCP_PERF_PARITY_MISSING_ABILITY"),
        ):
            if needle not in audit:
                add_issue(code, audit_rel)

    # 5. SCP site optimization planner
    planner_rel = "mad4b-site-control-plane/includes/class-mad4b-scp-site-optimization-planner.php"
    planner = _read_text_if_exists(root / planner_rel)
    if not planner:
        add_issue("MISSING_FILE", planner_rel)
    else:
        for needle, code in (
            ("'/optimization-plan'", "SCP_PLANNER_MISSING_REST_PLAN"),
            ("'/optimization-plan/apply'", "SCP_PLANNER_MISSING_REST_APPLY"),
            ("'mad4b optimization-plan'", "SCP_PLANNER_MISSING_CLI"),
            ("'mad4b/site-optimization-plan'", "SCP_PLANNER_MISSING_ABILITY_PLAN"),
            ("'mad4b/site-optimization-apply'", "SCP_PLANNER_MISSING_ABILITY_APPLY"),
        ):
            if needle not in planner:
                add_issue(code, planner_rel)
        if re.search(r"\bflushall\b", planner):
            add_issue("SCP_PLANNER_FORBIDDEN_FLUSHALL", planner_rel)
        if "litespeed_purge_all" in planner:
            add_issue("SCP_PLANNER_FORBIDDEN_PURGE_ALL", planner_rel)
        if _FORBIDDEN_HOST_RE.search(planner):
            add_issue("SCP_PLANNER_FORBIDDEN_HARDCODED_HOST", planner_rel)

    # 6. SCP bootstrap wiring
    scp_rel = "mad4b-site-control-plane/mad4b-site-control-plane.php"
    scp = _read_text_if_exists(root / scp_rel)
    if not scp:
        add_issue("MISSING_FILE", scp_rel)
    else:
        if "class-mad4b-scp-perf-parity-audit.php" not in scp:
            add_issue("SCP_BOOTSTRAP_MISSING_PERF_PARITY", scp_rel)
        if "class-mad4b-scp-site-optimization-planner.php" not in scp:
            add_issue("SCP_BOOTSTRAP_MISSING_PLANNER", scp_rel)

    # 7. DOMAIN_POLICIES 9 keys
    pol_rel = "mad4b-site-control-plane/includes/class-mad4b-scp-site-policy-operations.php"
    pol = _read_text_if_exists(root / pol_rel)
    if not pol:
        add_issue("MISSING_FILE", pol_rel)
    else:
        for key in PR1352_REQUIRED_POLICY_KEYS:
            if not re.search(rf"'{re.escape(key)}'\s*=>", pol):
                add_issue("DOMAIN_POLICIES_MISSING_KEY", key)

    return {
        "ok": len(issues) == 0,
        "checks": 7,
        "policy_keys_checked": len(PR1352_REQUIRED_POLICY_KEYS),
        "issues_count": len(issues),
        "issues": issues,
    }


def audit_cross_site_perf_feature_parity(
    plugins_root: str | Path,
    mu_plugins_root: str | Path | None = None,
) -> dict[str, Any]:
    """Mirror SCP check #13 (cross_site_perf_feature_parity), content-visibility:auto,
    and check #14 (mobile sticky-bottom CTA dock integrity) from PR #1351/#1352.
    """
    p_root = Path(plugins_root)
    search_dirs = [
        p_root / "mad4b-platform" / "modules" / "presentation",
        p_root / "mad4b-platform" / "modules" / "presentation" / "mu-batch",
        p_root / "mad4b-platform" / "mu-batch",
    ]
    if mu_plugins_root:
        mu_root = Path(mu_plugins_root)
        search_dirs.extend([mu_root / "portable-modules", mu_root])

    issues: list[dict[str, Any]] = []
    modules: dict[str, dict[str, Any]] = {}
    cv_all_templates = False
    cv_dock_safe = False

    for fname, min_ver in CROSS_SITE_PERF_MIN_VERSIONS.items():
        found: Path | None = None
        for d in search_dirs:
            cand = d / fname
            if cand.is_file():
                found = cand
                break
        if found is None:
            modules[fname] = {"version": "missing", "min_version": ".".join(map(str, min_ver)), "ok": False}
            issues.append({"code": "PERF_MODULE_MISSING", "module": fname})
            continue
        text = _read_text_if_exists(found)
        head = text[:2000]
        vm = re.search(r"(?:\*\s*Version:\s*|const\s+VERSION\s*=\s*['\"])([0-9][0-9a-zA-Z.\-]*)", head)
        ver_str = vm.group(1) if vm else ""
        ver_t = _parse_semver_tuple(ver_str)
        ok = ver_t is not None and ver_t >= min_ver
        modules[fname] = {"version": ver_str or "unknown", "min_version": ".".join(map(str, min_ver)), "ok": ok}
        if not ok:
            issues.append({
                "code": "PERF_MODULE_VERSION_DRIFT",
                "module": fname,
                "version": ver_str or "unknown",
                "min_version": ".".join(map(str, min_ver)),
            })
        if fname == "mad4b-head-lcp-and-render-optimizer-v1.php":
            cv_all_templates = '[data-elementor-type="single-post"]' in text and '[data-elementor-type="archive"]' in text
            cv_dock_safe = ":not(:has(.mad4b-mobile-cta-dock))" in text
            if not cv_all_templates:
                issues.append({"code": "CONTENT_VISIBILITY_MISSING_ALL_TEMPLATES", "module": fname})
            if not cv_dock_safe:
                issues.append({"code": "CONTENT_VISIBILITY_MISSING_DOCK_GUARD", "module": fname})

    dock_ok = False
    dock_missing = []
    for d in search_dirs:
        cand = d / "428-mad4b-mobile-bottom-action-nav-visibility.php"
        if cand.is_file():
            dock_src = _read_text_if_exists(cand)
            if "contain:style!important" not in dock_src:
                dock_missing.append("contain:style!important")
            if "z-index:auto!important" not in dock_src:
                dock_missing.append("z-index:auto!important")
            if "safe-area-inset-bottom" not in dock_src:
                dock_missing.append("safe-area-inset-bottom")
            dock_ok = len(dock_missing) == 0
            if not dock_ok:
                issues.append({"code": "MOBILE_CTA_DOCK_INTEGRITY_FAIL", "missing": dock_missing})
            break
    else:
        issues.append({"code": "MOBILE_CTA_DOCK_MODULE_MISSING", "module": "428-mad4b-mobile-bottom-action-nav-visibility.php"})

    return {
        "ok": len(issues) == 0,
        "cv_all_templates": cv_all_templates,
        "cv_dock_safe": cv_dock_safe,
        "mobile_cta_dock_ok": dock_ok,
        "modules": modules,
        "issues_count": len(issues),
        "issues": issues,
    }


def audit_hidden_runtime_gates_summary(report: dict[str, Any]) -> dict[str, Any]:
    """Validate summary payload produced by tools/audit_hidden_runtime_gates.py (PR #1351)."""
    data = report if isinstance(report, dict) else {}
    issues: list[dict[str, Any]] = []
    untracked = data.get("new_unowned_keys") or data.get("regressions") or []
    if isinstance(untracked, list) and len(untracked) > 0:
        issues.append({"code": "HIDDEN_RUNTIME_GATES_REGRESSION", "count": len(untracked), "sample": untracked[:10]})
    ok_flag = data.get("ok")
    if ok_flag is False and not issues:
        issues.append({"code": "HIDDEN_RUNTIME_GATES_FAILED"})
    return {
        "ok": len(issues) == 0,
        "issues_count": len(issues),
        "issues": issues,
    }


DESTINATION_VISIBILITY_META_KEYS: tuple[str, ...] = (
    "destination_public_status",
    "is_public",
)

DESTINATION_TERMMETA_PARITY_KEYS: tuple[str, ...] = (
    "destination_public_status",
    "is_public",
    "is_featured",
    "destination_type",
    "featured_image",
    "google_location",
    "google_place_id",
    "image_gellery",
    "sympol",
    "thumbnail_id",
    "video_url",
    "rank_math_robots",
)

DEFAULT_REQUIRED_JETENGINE_TAXONOMIES: tuple[str, ...] = (
    "durations",
)

DEFAULT_RETIRED_JETENGINE_TAXONOMIES: tuple[str, ...] = (
    "st_tour_type",
)


def _is_non_empty_meta_value(value: Any) -> bool:
    if value is None:
        return False
    if isinstance(value, str):
        return value.strip() != ""
    if isinstance(value, (list, dict, tuple, set)):
        return len(value) > 0
    return True


def audit_wpml_taxonomy_relationship_language_parity(
    relationships: list[dict[str, Any]],
    *,
    default_lang: str = "en",
) -> dict[str, Any]:
    """Detect wrong-language WPML taxonomy relationships on translated posts.

    Each item in ``relationships`` should contain:
      - ``post_id``: int
      - ``post_lang``: str
      - ``taxonomy``: str
      - ``term_id``: int (or ``term_taxonomy_id``)
      - ``term_lang``: str
      - ``term_trid``: int | str | None
      - ``has_target_translation``: bool (optional; True when a term with the
        same ``trid`` exists in ``post_lang``)
      - ``target_term_id``: int | None (optional)

    Distinguishes ``translatable_by_trid`` (can be remapped directly) from
    ``missing_translation`` (requires creating the target-language term first).
    """
    issues: list[dict[str, Any]] = []
    by_taxonomy: dict[str, dict[str, int]] = {}
    by_lang: dict[str, int] = {}
    translatable_count = 0
    missing_translation_count = 0
    default_norm = str(default_lang or "en").strip().lower()

    for rel in relationships or []:
        post_lang = str(rel.get("post_lang") or "").strip().lower()
        term_lang = str(rel.get("term_lang") or "").strip().lower()
        taxonomy = str(rel.get("taxonomy") or "").strip()
        if not post_lang or not term_lang or post_lang == term_lang:
            continue

        has_target = bool(rel.get("has_target_translation") or rel.get("target_term_id"))
        classification = "translatable_by_trid" if has_target else "missing_translation"
        if has_target:
            translatable_count += 1
        else:
            missing_translation_count += 1

        tax_bucket = by_taxonomy.setdefault(
            taxonomy or "unknown",
            {"wrong_lang": 0, "translatable_by_trid": 0, "missing_translation": 0},
        )
        tax_bucket["wrong_lang"] += 1
        tax_bucket[classification] += 1
        by_lang[post_lang] = by_lang.get(post_lang, 0) + 1

        code = (
            "WPML_TAX_REL_WRONG_LANG_REMAP_REQUIRED"
            if has_target
            else "WPML_TAX_REL_MISSING_TRANSLATION"
        )
        issues.append({
            "code": code,
            "classification": classification,
            "post_id": rel.get("post_id"),
            "post_lang": post_lang,
            "taxonomy": taxonomy,
            "term_id": rel.get("term_id"),
            "term_lang": term_lang,
            "term_trid": rel.get("term_trid"),
            "target_term_id": rel.get("target_term_id"),
            "is_default_term_on_translated_post": (
                term_lang == default_norm and post_lang != default_norm
            ),
        })

    wrong_lang_total = len(issues)
    return {
        "ok": wrong_lang_total == 0,
        "scanned_relationships": len(relationships or []),
        "wrong_lang_total": wrong_lang_total,
        "translatable_count": translatable_count,
        "missing_translation_count": missing_translation_count,
        "by_taxonomy": by_taxonomy,
        "by_post_lang": by_lang,
        "issues_count": wrong_lang_total,
        "issues": issues,
    }


def audit_destination_termmeta_parity(
    term_families: list[dict[str, Any]],
    *,
    required_keys: tuple[str, ...] = DESTINATION_TERMMETA_PARITY_KEYS,
    extra_keys: tuple[str, ...] = (),
    default_lang: str = "en",
) -> dict[str, Any]:
    """Check translated taxonomy terms against their default-language ``trid`` source.

    Detects missing structural, visibility, and media ``termmeta`` keys that
    cause frontend cards to render ``0 مدينة`` / ``0+ بلد`` / ``لم يتم العثور على أي بيانات``.

    Each element in ``term_families`` is a dict with:
      - ``trid``: int | str
      - ``taxonomy``: str (default ``destinations``)
      - ``terms``: dict[lang_code, dict] where each value has ``term_id`` and ``meta`` (dict)
    """
    keys_to_check = list(dict.fromkeys([*required_keys, *extra_keys]))
    visibility_set = set(DESTINATION_VISIBILITY_META_KEYS)
    default_norm = str(default_lang or "en").strip().lower()
    issues: list[dict[str, Any]] = []
    missing_by_key: dict[str, int] = {}
    visibility_critical_gaps = 0
    translated_terms_checked = 0

    for family in term_families or []:
        trid = family.get("trid")
        taxonomy = str(family.get("taxonomy") or "destinations").strip()
        terms_by_lang = family.get("terms") or {}
        source = terms_by_lang.get(default_norm)
        if not isinstance(source, dict):
            continue
        source_meta = source.get("meta") or {}
        populated_keys = [
            k for k in keys_to_check if _is_non_empty_meta_value(source_meta.get(k))
        ]
        if not populated_keys:
            continue

        for lang, tdata in terms_by_lang.items():
            lang_norm = str(lang or "").strip().lower()
            if not lang_norm or lang_norm == default_norm or not isinstance(tdata, dict):
                continue
            translated_terms_checked += 1
            t_meta = tdata.get("meta") or {}
            missing_keys = [
                k for k in populated_keys if not _is_non_empty_meta_value(t_meta.get(k))
            ]
            if not missing_keys:
                continue
            crit_missing = [k for k in missing_keys if k in visibility_set]
            visibility_critical_gaps += len(crit_missing)
            for k in missing_keys:
                missing_by_key[k] = missing_by_key.get(k, 0) + 1
            issues.append({
                "code": (
                    "DEST_TERMMETA_VISIBILITY_GAP"
                    if crit_missing
                    else "DEST_TERMMETA_PARITY_GAP"
                ),
                "taxonomy": taxonomy,
                "trid": trid,
                "source_term_id": source.get("term_id"),
                "target_lang": lang_norm,
                "target_term_id": tdata.get("term_id"),
                "missing_keys": missing_keys,
                "visibility_critical_missing": crit_missing,
            })

    return {
        "ok": len(issues) == 0,
        "families_scanned": len(term_families or []),
        "translated_terms_checked": translated_terms_checked,
        "visibility_critical_gaps": visibility_critical_gaps,
        "missing_by_key": missing_by_key,
        "issues_count": len(issues),
        "issues": issues,
    }


def audit_jetengine_taxonomy_registry_parity(
    site_taxonomies: dict[str, Any],
    *,
    required_slugs: tuple[str, ...] = DEFAULT_REQUIRED_JETENGINE_TAXONOMIES,
    retired_slugs: tuple[str, ...] = DEFAULT_RETIRED_JETENGINE_TAXONOMIES,
) -> dict[str, Any]:
    """Verify exact JetEngine taxonomy registry parity across sites.

    Checks that:
      - all sites share the exact same set of registered taxonomy slugs,
      - every slug in ``required_slugs`` (e.g. ``durations``) is present on every site,
      - no slug in ``retired_slugs`` (e.g. ``st_tour_type``) remains on any site.
    """
    normalized: dict[str, set[str]] = {
        str(site): {str(s).strip() for s in (slugs or []) if str(s).strip()}
        for site, slugs in (site_taxonomies or {}).items()
    }
    counts_by_site = {site: len(s) for site, s in normalized.items()}
    union_slugs: set[str] = set().union(*normalized.values()) if normalized else set()
    common_slugs: set[str] = (
        set.intersection(*normalized.values()) if normalized else set()
    )

    missing_by_site: dict[str, list[str]] = {}
    extra_by_site: dict[str, list[str]] = {}
    required_missing: dict[str, list[str]] = {}
    retired_present: dict[str, list[str]] = {}
    issues: list[dict[str, Any]] = []

    req_set = {str(s).strip() for s in (required_slugs or ()) if str(s).strip()}
    ret_set = {str(s).strip() for s in (retired_slugs or ()) if str(s).strip()}

    for site, slugs in sorted(normalized.items()):
        miss = sorted(union_slugs - slugs)
        extra = sorted(slugs - common_slugs)
        if miss:
            missing_by_site[site] = miss
            issues.append({"code": "JETENGINE_TAX_MISSING_ON_SITE", "site": site, "slugs": miss})
        if extra and len(normalized) > 1:
            extra_by_site[site] = extra
        req_miss = sorted(req_set - slugs)
        if req_miss:
            required_missing[site] = req_miss
            issues.append({"code": "JETENGINE_TAX_REQUIRED_MISSING", "site": site, "slugs": req_miss})
        ret_hit = sorted(ret_set & slugs)
        if ret_hit:
            retired_present[site] = ret_hit
            issues.append({"code": "JETENGINE_TAX_RETIRED_PRESENT", "site": site, "slugs": ret_hit})

    return {
        "ok": len(issues) == 0,
        "sites_checked": len(normalized),
        "counts_by_site": counts_by_site,
        "union_count": len(union_slugs),
        "common_count": len(common_slugs),
        "missing_by_site": missing_by_site,
        "extra_by_site": extra_by_site,
        "required_missing": required_missing,
        "retired_present": retired_present,
        "issues_count": len(issues),
        "issues": issues,
    }


def audit_wpml_post_language_binding(
    posts: list[dict[str, Any]],
    *,
    default_lang: str = "en",
) -> dict[str, Any]:
    """Catch posts whose ``wp_icl_translations`` binding drifted after ``wp_insert_post``.

    Each record in ``posts`` accepts:
      - ``post_id``: int
      - ``expected_lang``: str
      - ``actual_lang``: str | None (from ``wp_icl_translations.language_code``)
      - ``expected_trid``: int | str | None (optional)
      - ``actual_trid``: int | str | None
      - ``source_language_code``: str | None (optional)
    """
    default_norm = str(default_lang or "en").strip().lower()
    issues: list[dict[str, Any]] = []

    for row in posts or []:
        post_id = row.get("post_id")
        expected_lang = str(row.get("expected_lang") or "").strip().lower()
        actual_lang_raw = row.get("actual_lang")
        actual_lang = str(actual_lang_raw or "").strip().lower()
        expected_trid = row.get("expected_trid")
        actual_trid = row.get("actual_trid")

        if not actual_lang:
            issues.append({
                "code": "WPML_POST_MISSING_ICL_ROW",
                "post_id": post_id,
                "expected_lang": expected_lang,
            })
            continue
        if expected_lang and actual_lang != expected_lang:
            code = (
                "WPML_POST_LEFT_ON_DEFAULT_LANG"
                if (actual_lang == default_norm and expected_lang != default_norm)
                else "WPML_POST_LANG_MISMATCH"
            )
            issues.append({
                "code": code,
                "post_id": post_id,
                "expected_lang": expected_lang,
                "actual_lang": actual_lang,
            })
        if actual_trid in (None, "", 0, "0"):
            issues.append({
                "code": "WPML_POST_MISSING_TRID",
                "post_id": post_id,
                "expected_lang": expected_lang,
            })
        elif expected_trid not in (None, "") and str(actual_trid) != str(expected_trid):
            issues.append({
                "code": "WPML_POST_TRID_MISMATCH",
                "post_id": post_id,
                "expected_trid": expected_trid,
                "actual_trid": actual_trid,
            })

    return {
        "ok": len(issues) == 0,
        "posts_checked": len(posts or []),
        "issues_count": len(issues),
        "issues": issues,
    }


def audit_abilities_api_notice_guard(
    cli_stdout: str,
    *,
    command_used: str = "",
    has_category_guard: bool | None = None,
    fallback_mu_plugin_present: bool | None = None,
    expected_command: str = "wp mad4b-property-cost audit-policy",
) -> dict[str, Any]:
    """Verify WP Abilities API notice hygiene and ``audit-policy`` pure-JSON contract."""
    issues: list[dict[str, Any]] = []
    raw = cli_stdout if isinstance(cli_stdout, str) else ""
    stripped = raw.strip()

    if command_used and "mad4b-commerce audit-policy" in command_used:
        issues.append({
            "code": "AUDIT_POLICY_LEGACY_COMMAND",
            "command_used": command_used,
            "expected_command": expected_command,
        })

    if has_category_guard is False:
        issues.append({"code": "ABILITIES_API_MISSING_CATEGORY_GUARD"})
    if fallback_mu_plugin_present is False:
        issues.append({"code": "ABILITIES_API_MISSING_FALLBACK_MU_PLUGIN"})

    notice_hits = re.findall(
        r"(?im)^\s*(?:PHP\s+)?(?:Notice|Warning|Deprecated|Fatal error)\s*:",
        raw,
    )
    if notice_hits:
        issues.append({
            "code": "CLI_OUTPUT_CONTAINS_PHP_NOTICE",
            "count": len(notice_hits),
        })

    pure_json = False
    parsed_payload: Any = None
    if stripped:
        try:
            parsed_payload = json.loads(stripped)
            pure_json = True
        except Exception:
            issues.append({"code": "CLI_OUTPUT_NOT_PURE_JSON"})
    else:
        issues.append({"code": "CLI_OUTPUT_EMPTY"})

    return {
        "ok": len(issues) == 0,
        "pure_json": pure_json,
        "notice_count": len(notice_hits),
        "parsed_type": type(parsed_payload).__name__ if pure_json else None,
        "issues_count": len(issues),
        "issues": issues,
    }


def audit_jetengine_query_id_remapping(
    element_refs: list[dict[str, Any]],
    local_queries: dict[str, str],
    central_queries: dict[str, str] | None = None,
) -> dict[str, Any]:
    """Detect literal Central JetEngine query IDs left unremapped after migration/sync.

    Flags two defect classes:
      1. ``QUERY_ID_MISSING_LOCALLY``: an Elementor widget or JetEngine listing
         references a ``custom_query_id`` / ``query_id`` that does not exist in
         the local ``wp_jet_post_types`` (``status='query'``) table.
      2. ``QUERY_ID_COLLISION_UNREMAPPED``: the ID exists locally, **but** its
         normalized query name does not match the Central query name for that
         same ID (for example ``182`` is ``query of single Tour Government`` on
         Central vs ``query of property related units`` locally). When a unique
         local query matches the Central name, ``suggested_local_id`` is returned.
    """
    norm_local: dict[str, str] = {
        str(qid): re.sub(r"\s+", " ", str(name or "").strip().lower())
        for qid, name in (local_queries or {}).items()
    }
    norm_central: dict[str, str] = {
        str(qid): re.sub(r"\s+", " ", str(name or "").strip().lower())
        for qid, name in (central_queries or {}).items()
    }
    local_by_name: dict[str, list[str]] = {}
    for qid, nm in norm_local.items():
        if nm:
            local_by_name.setdefault(nm, []).append(qid)

    issues: list[dict[str, Any]] = []
    missing_count = 0
    collision_count = 0

    for ref in element_refs or []:
        qid = str(ref.get("query_id") or ref.get("custom_query_id") or "").strip()
        if not qid or not qid.isdigit():
            continue
        post_id = ref.get("post_id")
        title = ref.get("title")
        expected_name = re.sub(
            r"\s+",
            " ",
            str(ref.get("expected_query_name") or norm_central.get(qid) or "").strip().lower(),
        )

        if qid not in norm_local:
            missing_count += 1
            cands = local_by_name.get(expected_name, []) if expected_name else []
            issues.append({
                "code": "QUERY_ID_MISSING_LOCALLY",
                "post_id": post_id,
                "title": title,
                "query_id": qid,
                "expected_name": expected_name or None,
                "suggested_local_id": cands[0] if len(cands) == 1 else None,
            })
            continue

        actual_name = norm_local[qid]
        if expected_name and actual_name and actual_name != expected_name:
            collision_count += 1
            cands = local_by_name.get(expected_name, [])
            issues.append({
                "code": "QUERY_ID_COLLISION_UNREMAPPED",
                "post_id": post_id,
                "title": title,
                "query_id": qid,
                "expected_name": expected_name,
                "actual_local_name": actual_name,
                "suggested_local_id": cands[0] if len(cands) == 1 else None,
            })

    return {
        "ok": len(issues) == 0,
        "refs_checked": len(element_refs or []),
        "missing_count": missing_count,
        "collision_count": collision_count,
        "issues_count": len(issues),
        "issues": issues,
    }


DEFAULT_JETENGINE_QUERY_REF_KEYS: tuple[str, ...] = (
    "custom_query_id",
    "query_id",
    "je_query_id",
    "data_source_query_id",
    "filter_query_id",
)

QUERY_REF_KEY_PATTERN = re.compile(r"(?:^|_)query_id$|_query_ref$", re.IGNORECASE)
RELATION_DYNAMIC_TAG_PATTERN = re.compile(r"%rel_get_items\|(\d+)\|")
INTERNAL_TERMMETA_EXCLUDE_PREFIXES: tuple[str, ...] = ("_edit_", "_wp_old_", "_transient_")


def discover_runtime_query_ref_keys(
    payload: Any,
    *,
    registered_keys: list[str] | tuple[str, ...] | set[str] | None = None,
) -> list[str]:
    """Dynamically discover all query-reference keys present in a runtime widget/config tree.

    Combines any live provider-registered keys with pattern-based discovery
    (keys matching ``(?:^|_)query_id$|_query_ref$``) so newly added JetEngine,
    JetSmartFilters, JetSearch, or custom provider widgets are caught without
    hardcoding static key lists.
    """
    found: set[str] = set()
    if registered_keys:
        found.update(str(k).strip() for k in registered_keys if str(k).strip())

    def _scan(node: Any) -> None:
        if isinstance(node, list):
            for item in node:
                _scan(item)
        elif isinstance(node, dict):
            for k, v in node.items():
                ks = str(k)
                if QUERY_REF_KEY_PATTERN.search(ks):
                    found.add(ks)
                if isinstance(v, (dict, list)):
                    _scan(v)

    if isinstance(payload, str):
        for m in re.finditer(r'"([a-zA-Z0-9_]*(?:query_id|query_ref))"\s*:', payload, re.IGNORECASE):
            found.add(m.group(1))
        stripped = payload.strip()
        if stripped.startswith(("[", "{")):
            try:
                _scan(json.loads(stripped))
            except Exception:
                pass
    else:
        _scan(payload)
    return sorted(found)


def discover_termmeta_keys_from_families(
    term_families: list[dict[str, Any]],
    *,
    default_lang: str = "en",
    exclude_prefixes: tuple[str, ...] = INTERNAL_TERMMETA_EXCLUDE_PREFIXES,
) -> list[str]:
    """Dynamically discover all populated non-internal ``termmeta`` keys from source terms."""
    default_norm = str(default_lang or "en").strip().lower()
    keys: set[str] = set()
    for fam in term_families or []:
        src_term = (fam.get("terms") or {}).get(default_norm)
        if not isinstance(src_term, dict):
            continue
        for k, v in (src_term.get("meta") or {}).items():
            ks = str(k or "").strip()
            if not ks or any(ks.startswith(pfx) for pfx in exclude_prefixes):
                continue
            if _is_non_empty_meta_value(v):
                keys.add(ks)
    return sorted(keys)


def extract_jetengine_query_id_refs(
    payload: Any,
    *,
    post_id: int | str | None = None,
    title: str | None = None,
    ref_keys: tuple[str, ...] | list[str] | None = None,
    dynamic_key_discovery: bool = True,
    include_relation_tags: bool = True,
) -> list[dict[str, Any]]:
    """Recursively extract numeric JetEngine query ID and relation-tag references across ANY widget tree.

    By default, discovers reference keys **dynamically** via ``QUERY_REF_KEY_PATTERN``
    (matching any ``query_id`` / ``*_query_id`` / ``*_query_ref`` key) instead of
    relying on a hardcoded widget/key list, and also extracts ``%rel_get_items|<id>|...%``
    dependency links when ``include_relation_tags=True``.
    """
    refs: list[dict[str, Any]] = []
    explicit_keys = set(str(k).strip() for k in (ref_keys or ()) if str(k).strip())

    def _is_ref_key(k: str) -> bool:
        if k in explicit_keys:
            return True
        if dynamic_key_discovery and QUERY_REF_KEY_PATTERN.search(k):
            return True
        return False

    if isinstance(payload, str):
        stripped = payload.strip()
        parsed: Any = None
        if stripped.startswith(("[", "{")):
            try:
                parsed = json.loads(stripped)
            except Exception:
                parsed = None
        if parsed is not None:
            return extract_jetengine_query_id_refs(
                parsed,
                post_id=post_id,
                title=title,
                ref_keys=ref_keys,
                dynamic_key_discovery=dynamic_key_discovery,
                include_relation_tags=include_relation_tags,
            )
        pattern = (
            r'"([a-zA-Z0-9_]*(?:query_id|query_ref))"\s*:\s*"?(\d+)"?'
            if dynamic_key_discovery
            else None
        )
        if pattern:
            for m in re.finditer(pattern, payload, re.IGNORECASE):
                refs.append({
                    "post_id": post_id,
                    "title": title,
                    "widget_type": None,
                    "ref_key": m.group(1),
                    "ref_kind": "query",
                    "query_id": m.group(2),
                })
        else:
            for k in explicit_keys:
                for m in re.finditer(rf'"{re.escape(k)}"\s*:\s*"?(\d+)"?', payload):
                    refs.append({
                        "post_id": post_id,
                        "title": title,
                        "widget_type": None,
                        "ref_key": k,
                        "ref_kind": "query",
                        "query_id": m.group(1),
                    })
        if include_relation_tags:
            for m in RELATION_DYNAMIC_TAG_PATTERN.finditer(payload):
                refs.append({
                    "post_id": post_id,
                    "title": title,
                    "widget_type": None,
                    "ref_key": "rel_get_items",
                    "ref_kind": "relation",
                    "query_id": m.group(1),
                })
        return refs

    def _walk(node: Any, widget_type: str | None = None) -> None:
        if isinstance(node, list):
            for item in node:
                _walk(item, widget_type)
        elif isinstance(node, dict):
            wt = node.get("widgetType") or widget_type
            for k, v in node.items():
                ks = str(k)
                if _is_ref_key(ks) and isinstance(v, (int, str)) and str(v).strip().isdigit():
                    refs.append({
                        "post_id": post_id,
                        "title": title,
                        "widget_type": wt,
                        "ref_key": ks,
                        "ref_kind": "query",
                        "query_id": str(v).strip(),
                    })
                elif include_relation_tags and isinstance(v, str) and "%rel_get_items|" in v:
                    for m in RELATION_DYNAMIC_TAG_PATTERN.finditer(v):
                        refs.append({
                            "post_id": post_id,
                            "title": title,
                            "widget_type": wt,
                            "ref_key": ks,
                            "ref_kind": "relation",
                            "query_id": m.group(1),
                        })
                elif isinstance(v, (dict, list)):
                    _walk(v, wt)

    _walk(payload)
    return refs


def discover_wpml_translation_field_policy(icl_settings: dict[str, Any]) -> dict[str, dict[str, int]]:
    """Extract live WPML field translation modes directly from ``icl_sitepress_settings``.

    Returns normalized integer-mode maps for:
      - ``custom_fields_translation`` (postmeta)
      - ``custom_term_fields_translation`` (termmeta)
      - ``taxonomies_sync_option``
      - ``custom_posts_sync_option``
    Modes in WPML: ``0`` = ignore, ``1`` = copy, ``2`` = translate, ``3`` = copy-once.
    """
    tm = (icl_settings or {}).get("translation-management") or {}
    if not isinstance(tm, dict):
        tm = {}
    out: dict[str, dict[str, int]] = {}
    for bucket in ("custom_fields_translation", "custom_term_fields_translation"):
        raw = tm.get(bucket) or {}
        out[bucket] = {
            str(k): int(v) for k, v in raw.items()
            if isinstance(v, (int, str)) and str(v).isdigit()
        } if isinstance(raw, dict) else {}
    for bucket in ("taxonomies_sync_option", "custom_posts_sync_option"):
        raw = (icl_settings or {}).get(bucket) or {}
        out[bucket] = {
            str(k): int(v) for k, v in raw.items()
            if isinstance(v, (int, str)) and str(v).isdigit()
        } if isinstance(raw, dict) else {}
    return out


def audit_wpml_field_translation_settings(
    site_icl_settings: dict[str, dict[str, Any]],
    *,
    reference_site: str | None = None,
) -> dict[str, Any]:
    """Compare live WPML translation-field policies across sites against a reference site."""
    policies = {
        str(site): discover_wpml_translation_field_policy(cfg)
        for site, cfg in (site_icl_settings or {}).items()
    }
    if not policies:
        return {"ok": True, "sites_checked": 0, "drift_count": 0, "drifts": []}

    ref_name = str(reference_site) if (reference_site and str(reference_site) in policies) else next(iter(policies))
    ref_pol = policies[ref_name]
    drifts: list[dict[str, Any]] = []

    for site, pol in sorted(policies.items()):
        if site == ref_name:
            continue
        for bucket, ref_map in ref_pol.items():
            cur_map = pol.get(bucket) or {}
            for key, ref_mode in ref_map.items():
                cur_mode = cur_map.get(key)
                if cur_mode != ref_mode:
                    drifts.append({
                        "code": "WPML_FIELD_TRANSLATION_MODE_DRIFT",
                        "site": site,
                        "bucket": bucket,
                        "field": key,
                        "reference_mode": ref_mode,
                        "actual_mode": cur_mode,
                    })

    return {
        "ok": len(drifts) == 0,
        "reference_site": ref_name,
        "sites_checked": len(policies),
        "drift_count": len(drifts),
        "drifts": drifts[:200],
    }


def audit_template_post_type_collision_guard(
    post_id: int,
    post_type: str,
    icl_element_type: str | None = None,
    expected_post_type: str = "elementor_library",
) -> dict[str, Any]:
    """Block Elementor template writes when a post ID belongs to a different post_type."""
    issues: list[str] = []
    if post_type != expected_post_type:
        issues.append(f"post_type_mismatch:{post_type}!={expected_post_type}")
    expected_icl = f"post_{expected_post_type}"
    if icl_element_type is not None and icl_element_type != expected_icl:
        issues.append(f"icl_element_type_mismatch:{icl_element_type}!={expected_icl}")
    return {
        "ok": len(issues) == 0,
        "post_id": int(post_id),
        "post_type": post_type,
        "expected_post_type": expected_post_type,
        "icl_element_type": icl_element_type,
        "issues": issues,
    }


def audit_translated_hero_template_parity(
    default_lang_hero: dict[str, Any],
    translated_heroes: dict[str, dict[str, Any]],
    legacy_template_ids: set[int] | None = None,
) -> dict[str, Any]:
    """Detect WPML-translated homepage hero templates that drift from the default language.

    Checks for missing/zero template IDs, legacy template IDs, post_type collisions,
    trid mismatch, and nested-tabs/ajax-search widget parity.
    """
    legacy_ids = set(legacy_template_ids or ())
    ref_trid = default_lang_hero.get("trid")
    ref_nested = bool(default_lang_hero.get("has_nested_tabs"))
    ref_search = bool(default_lang_hero.get("has_ajax_search"))
    drifts: list[dict[str, Any]] = []
    for lang, info in sorted(translated_heroes.items()):
        reasons: list[str] = []
        tid = int(info.get("template_id") or 0)
        if tid <= 0:
            reasons.append("missing_or_zero_template_id")
        elif tid in legacy_ids:
            reasons.append(f"legacy_template_id:{tid}")
        pt = info.get("post_type")
        if pt is not None and pt != "elementor_library":
            reasons.append(f"post_type_collision:{pt}")
        trid = info.get("trid")
        if ref_trid is not None and trid is not None and int(trid) != int(ref_trid):
            reasons.append(f"trid_mismatch:{trid}!={ref_trid}")
        if ref_nested and not bool(info.get("has_nested_tabs")):
            reasons.append("missing_nested_tabs_widget")
        if ref_search and not bool(info.get("has_ajax_search")):
            reasons.append("missing_ajax_search_widget")
        if reasons:
            drifts.append({"lang": lang, "template_id": tid, "reasons": reasons})
    return {
        "ok": len(drifts) == 0,
        "reference_trid": ref_trid,
        "drift_count": len(drifts),
        "drifts": drifts,
    }


def audit_hero_container_negative_margin_clip(
    container_overflow: str,
    custom_css: str,
    child_margin_bottom_px: int,
) -> dict[str, Any]:
    """Flag hero outer containers that clip negative-margin search/tabs containers."""
    has_css_hidden = "overflow: hidden" in (custom_css or "").lower() or "overflow:hidden" in (custom_css or "").lower()
    # Only consider the container selector rule clipping if it does not restrict to video container only
    selector_hidden = False
    for block in (custom_css or "").split("}"):
        if "overflow" in block.lower() and "hidden" in block.lower():
            if "background-video-container" not in block.lower():
                selector_hidden = True
                break
    overflow_clips = (container_overflow or "").strip().lower() == "hidden" or selector_hidden
    clips_child = overflow_clips and int(child_margin_bottom_px) < 0
    return {
        "ok": not clips_child,
        "clips_negative_margin_child": clips_child,
        "overflow_clips": overflow_clips,
        "has_css_hidden": has_css_hidden,
        "child_margin_bottom_px": int(child_margin_bottom_px),
    }


def audit_jet_listing_term_card_parity(
    templates: dict[str, dict[str, Any]],
    expected_taxonomy: str | None = None,
) -> dict[str, Any]:
    """Detect JetEngine taxonomy-term listing cards that lose clickable links or counters.

    Checks across all locales/templates:
      1. heading widgets using jet-object-property title must not use post-url as link
         (they should use jet-term-field with term_field=term_url).
      2. query_var counter jet-listing-dynamic-field widgets must retain both
         filter_callback and dynamic_field_post_object.
      3. optional query_id parity between jedv_conditions and field_fallback.
    """
    drifts: list[dict[str, Any]] = []
    for key, info in sorted(templates.items()):
        reasons: list[str] = []
        title_tag = str(info.get("heading_title_tag") or "")
        link_tag = str(info.get("heading_link_tag") or "")
        link_tax = str(info.get("heading_link_taxonomy") or "")
        if "jet-object-property" in title_tag and "post-url" in link_tag:
            reasons.append("term_heading_uses_post_url_link")
        if "jet-object-property" in title_tag and not link_tag:
            reasons.append("term_heading_missing_link_tag")
        if expected_taxonomy and link_tax and link_tax != expected_taxonomy:
            reasons.append(f"term_link_taxonomy_mismatch:{link_tax}!={expected_taxonomy}")
        if info.get("counter_source") == "query_var":
            if not str(info.get("counter_filter_callback") or "").strip():
                reasons.append("counter_missing_filter_callback")
            if not str(info.get("counter_post_object") or "").strip():
                reasons.append("counter_missing_post_object")
        jedv_qid = str(info.get("jedv_query_id") or "").strip()
        fb_qid = str(info.get("fallback_query_id") or "").strip()
        if jedv_qid and fb_qid and jedv_qid != fb_qid:
            reasons.append(f"counter_query_id_mismatch:{jedv_qid}!={fb_qid}")
        if reasons:
            drifts.append({"template": key, "reasons": reasons})
    return {
        "ok": len(drifts) == 0,
        "drift_count": len(drifts),
        "drifts": drifts,
    }


def audit_nested_template_duplicate_element_ids(
    outer_template_id: int,
    outer_element_ids: set[str],
    embedded_templates: dict[int, set[str]],
    ignored_ids: set[str] | None = None,
) -> dict[str, Any]:
    """Detect outer Elementor templates embedding child templates with overlapping element IDs.

    Prevents duplicate section wrappers, stacked headings, and CSS/layout overlap
    (e.g. Business Reviews Section embedding full legacy TrustIndex section with shared
    dcae8b6/b4a71b4/511c907 IDs).
    """
    ignored = set(ignored_ids or ())
    outer_ids = {eid for eid in outer_element_ids if eid and eid not in ignored}
    collisions: list[dict[str, Any]] = []
    for child_id, child_ids in sorted(embedded_templates.items()):
        overlap = sorted(outer_ids.intersection(cid for cid in child_ids if cid and cid not in ignored))
        if overlap:
            collisions.append({
                "outer_template_id": int(outer_template_id),
                "child_template_id": int(child_id),
                "overlapping_element_ids": overlap,
                "overlap_count": len(overlap),
            })
    return {
        "ok": len(collisions) == 0,
        "outer_template_id": int(outer_template_id),
        "collision_count": len(collisions),
        "collisions": collisions,
    }


def audit_wpml_translation_freshness_drift(
    source_template: dict[str, Any],
    translations: dict[str, dict[str, Any]],
    max_len_delta_bytes: int = 250,
) -> dict[str, Any]:
    """Detect WPML sibling templates that lag behind an updated source template."""
    src_len = int(source_template.get("data_len") or 0)
    src_mod = str(source_template.get("post_modified") or "")
    drifts: list[dict[str, Any]] = []
    for lang, info in sorted(translations.items()):
        t_len = int(info.get("data_len") or 0)
        t_mod = str(info.get("post_modified") or "")
        reasons: list[str] = []
        if src_mod and t_mod and t_mod < src_mod:
            reasons.append(f"stale_modified:{t_mod}<{src_mod}")
        if src_len > 0 and abs(t_len - src_len) > max_len_delta_bytes:
            reasons.append(f"elementor_data_len_drift:{t_len}!={src_len}")
        if reasons:
            drifts.append({"lang": lang, "post_id": info.get("post_id"), "reasons": reasons})
    return {
        "ok": len(drifts) == 0,
        "source_post_id": source_template.get("post_id"),
        "drift_count": len(drifts),
        "drifts": drifts,
    }


def audit_wpml_string_review_and_mo_drift(
    string_rows: list[dict[str, Any]],
    compiled_mo_keys: dict[str, set[str]] | None = None,
) -> dict[str, Any]:
    """Classify WPML string translations stuck in review and detect stale compiled .l10n.php/.mo maps."""
    safe_to_promote: list[dict[str, Any]] = []
    blocked_unsafe: list[dict[str, Any]] = []
    stale_mo: list[dict[str, Any]] = []
    compiled_mo_keys = compiled_mo_keys or {}

    for row in string_rows:
        status = int(row.get("status", 0) or 0)
        name = str(row.get("name") or "")
        value = str(row.get("value") or "").strip()
        src = str(row.get("source_value") or "").strip()
        context = str(row.get("context") or "")
        lang = str(row.get("language") or "")

        lower_name = name.lower()
        lower_val = value.lower()
        is_unsafe = (
            "shortcode" in lower_name
            or "link>" in lower_name
            or "[elementor-template" in lower_val
            or value.startswith("/")
            or lower_val.startswith("http")
        )
        if status == 3 and value:
            entry = {"string_id": row.get("string_id"), "context": context, "name": name, "language": lang}
            if is_unsafe:
                blocked_unsafe.append({**entry, "alert": "wpml_unsafe_review_string_blocked"})
            else:
                safe_to_promote.append(entry)

        if not is_unsafe and src and context and lang:
            key = f"{context}:{lang}"
            if key in compiled_mo_keys and src not in compiled_mo_keys[key]:
                stale_mo.append({"context": context, "language": lang, "missing_source_key": src})

    alerts: list[dict[str, Any]] = []
    jobs: list[dict[str, Any]] = []
    if safe_to_promote:
        jobs.append({"kind": "configuration_job", "action": "promote_safe_wpml_review_strings", "count": len(safe_to_promote)})
    if blocked_unsafe:
        alerts.append({"code": "wpml_unsafe_review_string_blocked", "severity": "high", "count": len(blocked_unsafe)})
    if stale_mo:
        alerts.append({"code": "wpml_compiled_mo_stale", "severity": "high", "count": len(stale_mo)})
        jobs.append({"kind": "configuration_job", "action": "rebuild_wpml_mo_files", "count": len(stale_mo)})

    return {
        "ok": not (safe_to_promote or blocked_unsafe or stale_mo),
        "safe_to_promote": safe_to_promote,
        "blocked_unsafe": blocked_unsafe,
        "stale_mo": stale_mo,
        "alerts": alerts,
        "jobs": jobs,
    }


def audit_homepage_section_template_trid_drift(
    source_slots: dict[str, dict[str, Any]],
    translated_slots_by_lang: dict[str, dict[str, dict[str, Any]]],
) -> dict[str, Any]:
    """Detect missing or mismatched-TRID Elementor template sections across translated homepages."""
    mismatches: list[dict[str, Any]] = []
    missing: list[dict[str, Any]] = []

    for lang, t_slots in translated_slots_by_lang.items():
        # Index translated widgets by TRID so renamed widget IDs with matching TRID are not falsely flagged.
        trid_index = {
            str(info.get("trid")): wid
            for wid, info in t_slots.items()
            if info.get("trid") not in (None, "", 0, "0")
        }
        for widget_id, src_info in source_slots.items():
            src_trid = str(src_info.get("trid") or "")
            if widget_id in t_slots:
                tgt_trid = str(t_slots[widget_id].get("trid") or "")
                if src_trid and tgt_trid != src_trid:
                    mismatches.append({
                        "language": lang,
                        "widget_id": widget_id,
                        "source_template_id": src_info.get("template_id"),
                        "source_trid": src_trid,
                        "target_template_id": t_slots[widget_id].get("template_id"),
                        "target_trid": tgt_trid,
                    })
            elif src_trid and src_trid in trid_index:
                continue
            else:
                missing.append({
                    "language": lang,
                    "widget_id": widget_id,
                    "source_template_id": src_info.get("template_id"),
                    "source_trid": src_trid,
                })

    alerts: list[dict[str, Any]] = []
    jobs: list[dict[str, Any]] = []
    if mismatches:
        alerts.append({"code": "homepage_template_trid_mismatch", "severity": "high", "count": len(mismatches)})
        jobs.append({"kind": "configuration_job", "action": "sync_wpml_template_slot", "count": len(mismatches)})
    if missing:
        alerts.append({"code": "homepage_template_section_missing", "severity": "medium", "count": len(missing)})
        jobs.append({"kind": "content_job", "action": "translate_missing_section_template", "count": len(missing)})

    return {
        "ok": not (mismatches or missing),
        "mismatches": mismatches,
        "missing": missing,
        "alerts": alerts,
        "jobs": jobs,
    }


def audit_query_taxonomy_translation_coverage(
    source_counts: dict[str, int],
    translated_counts_by_lang: dict[str, dict[str, int]],
    min_ratio: float = 0.5,
) -> dict[str, Any]:
    """Flag under-translated taxonomies/meta buckets used by hide_empty JetEngine queries as content jobs."""
    gaps: list[dict[str, Any]] = []
    for lang, counts in translated_counts_by_lang.items():
        for bucket, src_total in source_counts.items():
            if src_total <= 0:
                continue
            tgt_total = int(counts.get(bucket, 0) or 0)
            ratio = round(tgt_total / float(src_total), 3)
            if ratio < min_ratio:
                gaps.append({
                    "language": lang,
                    "bucket": bucket,
                    "source_count": int(src_total),
                    "target_count": tgt_total,
                    "coverage_ratio": ratio,
                })

    alerts: list[dict[str, Any]] = []
    jobs: list[dict[str, Any]] = []
    if gaps:
        alerts.append({"code": "query_taxonomy_translation_gap", "severity": "medium", "count": len(gaps)})
        jobs.append({"kind": "content_job", "action": "translate_taxonomy_terms", "count": len(gaps)})

    return {
        "ok": not gaps,
        "gaps": gaps,
        "alerts": alerts,
        "jobs": jobs,
    }


def audit_elementor_theme_builder_wpml_parity(
    templates: list[dict[str, Any]],
    required_langs: list[str],
) -> dict[str, Any]:
    """Audit Elementor Theme Builder templates with dependency, status, CPT-volume, and condition-scope awareness.

    Empty `_elementor_conditions` on WPML-translated child templates is intentionally NOT flagged
    (Elementor Pro + WPML routes conditions from the source template via `trid`).
    """
    missing_translations: list[dict[str, Any]] = []
    draft_translations: list[dict[str, Any]] = []
    dependency_gaps: list[dict[str, Any]] = []
    css_missing_ids: list[Any] = []
    skipped_empty_cpt: list[Any] = []
    high_impact_types = {"header", "footer", "single", "single-page", "single-post", "archive", "error-404"}

    for tpl in templates:
        tpl_id = tpl.get("template_id")
        tpl_type = str(tpl.get("template_type") or "")
        trid = str(tpl.get("trid") or "")
        translated_langs = {str(x) for x in (tpl.get("translated_langs") or [])}
        conditions = tpl.get("conditions") or []
        cpt_count = tpl.get("cpt_publish_count")
        is_empty_cpt = isinstance(cpt_count, int) and cpt_count == 0

        # Resolve effective required languages for post-ID-scoped conditions (e.g. include/singular/page/<id>).
        target_langs_raw = tpl.get("condition_target_langs")
        if isinstance(target_langs_raw, (list, tuple, set)):
            allowed = {str(x) for x in target_langs_raw}
            eff_langs = [lg for lg in required_langs if lg in allowed]
        else:
            eff_langs = list(required_langs)

        # Detect draft/unpublished translations without falsely treating them as complete.
        statuses = tpl.get("translation_statuses") or {}
        if isinstance(statuses, dict):
            bad_status = {
                str(lg): str(st)
                for lg, st in statuses.items()
                if str(st).lower() not in {"publish", ""}
            }
            if bad_status:
                draft_translations.append({
                    "template_id": tpl_id,
                    "template_type": tpl_type,
                    "bad_statuses": bad_status,
                })

        if tpl.get("css_exists") is False and not is_empty_cpt:
            css_missing_ids.append(tpl_id)

        # Inspect embedded sub-template dependencies (e.g. template_id inside _elementor_data).
        embedded = tpl.get("embedded_templates") or {}
        if isinstance(embedded, dict) and not is_empty_cpt:
            for sub_id, sub_langs in embedded.items():
                sub_set = {str(x) for x in (sub_langs or [])}
                sub_miss = [lg for lg in eff_langs if lg not in sub_set]
                if sub_miss:
                    dependency_gaps.append({
                        "parent_template_id": tpl_id,
                        "embedded_template_id": sub_id,
                        "missing_langs": sub_miss,
                    })

        if is_empty_cpt:
            skipped_empty_cpt.append(tpl_id)
            continue

        missing = [lg for lg in eff_langs if lg not in translated_langs]
        if missing or not trid:
            severity = "high" if (tpl_type in high_impact_types and conditions) else "medium"
            missing_translations.append({
                "template_id": tpl_id,
                "template_type": tpl_type,
                "trid": trid or "NONE",
                "missing_langs": missing,
                "has_conditions": bool(conditions),
                "has_tax_query": bool(tpl.get("has_tax_query")),
                "severity": severity,
            })

    alerts: list[dict[str, Any]] = []
    jobs: list[dict[str, Any]] = []
    if missing_translations:
        has_high = any(item["severity"] == "high" for item in missing_translations)
        alerts.append({
            "code": "elementor_theme_builder_wpml_missing",
            "severity": "high" if has_high else "medium",
            "count": len(missing_translations),
        })
        jobs.append({
            "kind": "content_job",
            "action": "clone_and_translate_theme_builder_templates",
            "count": len(missing_translations),
        })
    if draft_translations:
        alerts.append({
            "code": "elementor_theme_builder_translation_unpublished",
            "severity": "medium",
            "count": len(draft_translations),
        })
    if dependency_gaps:
        alerts.append({
            "code": "elementor_theme_builder_embedded_dep_missing",
            "severity": "high",
            "count": len(dependency_gaps),
        })
        jobs.append({
            "kind": "content_job",
            "action": "clone_embedded_subtemplates_before_parent",
            "count": len(dependency_gaps),
        })
    if css_missing_ids:
        alerts.append({
            "code": "elementor_theme_builder_css_missing",
            "severity": "low",
            "count": len(css_missing_ids),
        })

    ok = not (missing_translations or draft_translations or dependency_gaps)
    return {
        "ok": ok,
        "missing_translations": missing_translations,
        "draft_translations": draft_translations,
        "dependency_gaps": dependency_gaps,
        "css_missing_ids": css_missing_ids,
        "skipped_empty_cpt": skipped_empty_cpt,
        "alerts": alerts,
        "jobs": jobs,
    }


def _normalize_int_id_list(values: Any) -> list[int]:
    if not isinstance(values, (list, tuple, set)):
        return []
    out: set[int] = set()
    for raw in values:
        try:
            iv = int(raw)
        except (TypeError, ValueError):
            continue
        if iv > 0:
            out.add(iv)
    return sorted(out)



def resolve_company_active_destinations(
    destination_activation: dict[str, Any] | None,
    service_activation: dict[str, Any] | None = None,
) -> dict[str, Any]:
    """Normalize a company's active destination scope across continent/country/governorate."""
    dest = destination_activation if isinstance(destination_activation, dict) else {}
    svc = service_activation if isinstance(service_activation, dict) else {}
    continents = _normalize_int_id_list(dest.get("active_continents"))
    countries = _normalize_int_id_list(dest.get("active_countries"))
    governorates = _normalize_int_id_list(dest.get("active_governorates"))
    operating_countries = _normalize_int_id_list(svc.get("operating_country_ids"))
    active_term_ids = sorted(set(continents) | set(countries) | set(governorates))
    issues: list[dict[str, Any]] = []
    if not countries:
        issues.append({"code": "ACTIVE_COUNTRIES_MISSING"})
    if operating_countries and countries and operating_countries != countries:
        issues.append({
            "code": "OPERATING_COUNTRY_IDS_DRIFT",
            "active_countries": countries,
            "operating_country_ids": operating_countries,
        })
    elif countries and not operating_countries:
        issues.append({
            "code": "OPERATING_COUNTRY_IDS_MISSING",
            "active_countries": countries,
        })
    return {
        "ok": len(issues) == 0,
        "active_continents": continents,
        "active_countries": countries,
        "active_governorates": governorates,
        "operating_country_ids": operating_countries,
        "active_term_ids": active_term_ids,
        "issues": issues,
    }



def resolve_company_service_policy(
    service_activation: dict[str, Any] | None,
) -> dict[str, Any]:
    """Resolve effective service channel modes and detect missing/conflicting policy keys."""
    svc = service_activation if isinstance(service_activation, dict) else {}
    active_raw = svc.get("active_services")
    active_set = {str(x).strip() for x in (active_raw if isinstance(active_raw, list) else []) if str(x).strip()}
    legacy_map = svc.get("service_channel_modes") if isinstance(svc.get("service_channel_modes"), dict) else {}

    service_ids = list(CANONICAL_SERVICES)
    for k in sorted(active_set):
        if k not in service_ids:
            service_ids.append(k)
    for k in sorted(str(x) for x in legacy_map.keys()):
        if k not in service_ids:
            service_ids.append(k)

    services: dict[str, dict[str, Any]] = {}
    issues: list[dict[str, Any]] = []

    for sid in service_ids:
        direct_key = f"{sid}_channel_mode"
        direct_raw = svc.get(direct_key)
        direct_mode = str(direct_raw).strip() if isinstance(direct_raw, str) and str(direct_raw).strip() else None
        legacy_raw = legacy_map.get(sid)
        legacy_mode = str(legacy_raw).strip() if isinstance(legacy_raw, str) and str(legacy_raw).strip() else None

        if direct_mode is not None and legacy_mode is not None and direct_mode != legacy_mode:
            issues.append({
                "code": "SERVICE_MODE_CONFLICT",
                "service": sid,
                "direct_mode": direct_mode,
                "legacy_mode": legacy_mode,
            })

        if direct_mode is not None:
            mode = direct_mode
            source = direct_key
        elif legacy_mode is not None:
            mode = legacy_mode
            source = "service_channel_modes"
        elif sid == "tours":
            mode = "standalone_and_tour"
            source = "default_tours"
            issues.append({"code": "EXPLICIT_CHANNEL_MODE_MISSING", "service": sid, "expected_key": direct_key})
        elif sid in active_set:
            mode = "standalone_and_tour"
            source = "active_services"
            issues.append({"code": "EXPLICIT_CHANNEL_MODE_MISSING", "service": sid, "expected_key": direct_key})
        else:
            mode = "disabled"
            source = "default_inactive"
            if sid in ("properties", "transportations", "visas"):
                issues.append({"code": "EXPLICIT_CHANNEL_MODE_MISSING", "service": sid, "expected_key": direct_key})

        valid = mode in SERVICE_CHANNEL_MODES
        if not valid:
            issues.append({"code": "INVALID_SERVICE_CHANNEL_MODE", "service": sid, "mode": mode})
        channels = list(SERVICE_CHANNELS_MAP[mode]) if valid else []
        services[sid] = {
            "id": sid,
            "mode": mode if valid else None,
            "source": source,
            "valid": valid,
            "channels": channels,
            "active_standalone": sid in active_set,
            "content_transfer_eligible": valid and mode in ("standalone_and_tour", "tour_only"),
            "requires_standalone_surface": valid and mode == "standalone_and_tour",
        }

    # Check discovery surface consistency against effective modes
    surfaces = [str(x) for x in (svc.get("discovery_surfaces") or [])] if isinstance(svc.get("discovery_surfaces"), list) else []
    prop_targets = svc.get("discovery_property_targets") if isinstance(svc.get("discovery_property_targets"), list) else []
    trans_targets = svc.get("discovery_transportation_targets") if isinstance(svc.get("discovery_transportation_targets"), list) else []
    prop_mode = (services.get("properties") or {}).get("mode")
    trans_mode = (services.get("transportations") or {}).get("mode")

    if prop_mode == "tour_only" and ("property" in surfaces or len(prop_targets) > 0):
        issues.append({
            "code": "DISCOVERY_SURFACE_DRIFT_TOUR_ONLY",
            "service": "properties",
            "surface_present": "property" in surfaces,
            "targets_count": len(prop_targets),
        })
    if trans_mode == "tour_only" and ("transportation" in surfaces or len(trans_targets) > 0):
        issues.append({
            "code": "DISCOVERY_SURFACE_DRIFT_TOUR_ONLY",
            "service": "transportations",
            "surface_present": "transportation" in surfaces,
            "targets_count": len(trans_targets),
        })

    return {
        "ok": len(issues) == 0,
        "services": services,
        "active_services": sorted(active_set),
        "discovery_surfaces": surfaces,
        "issues": issues,
    }



def classify_post_reconciliation_eligibility(
    post: dict[str, Any],
    destination_policy: dict[str, Any],
    service_policy: dict[str, Any],
    post_type_service_map: dict[str, str] | None = None,
) -> dict[str, Any]:
    """Decide if a post MUST be transferred/reconciled based on active destinations,
    active services, AND offer mode (standalone vs tour_component).

    Key invariant: a post whose service is `tour_only` (tour component) MUST NOT be
    skipped when it is linked to an active destination or referenced by an active tour.
    """
    mapping = dict(DEFAULT_POST_TYPE_SERVICE_MAP)
    if post_type_service_map:
        mapping.update(post_type_service_map)

    post_id = int(post.get("id") or 0)
    post_type = str(post.get("post_type") or "")
    service = str(post.get("service") or mapping.get(post_type) or "shared")
    active_dests = set(_normalize_int_id_list(destination_policy.get("active_term_ids")))
    post_dests = _normalize_int_id_list(post.get("destination_term_ids"))
    matched_dests = sorted(active_dests.intersection(post_dests))
    ref_by_active_tour = bool(post.get("referenced_by_active_tour"))
    require_dest_for_service = bool(post.get("require_destination_match", True))

    if service == "shared":
        return {
            "id": post_id,
            "post_type": post_type,
            "service": "shared",
            "service_mode": "shared",
            "offer_mode": "shared",
            "eligible": True,
            "reason": "ELIGIBLE_SHARED_CONTENT",
            "matched_destination_ids": matched_dests,
        }

    svc_entry = (service_policy.get("services") or {}).get(service) or {}
    svc_mode = svc_entry.get("mode") or "disabled"
    if not svc_entry.get("content_transfer_eligible", False):
        return {
            "id": post_id,
            "post_type": post_type,
            "service": service,
            "service_mode": svc_mode,
            "offer_mode": "disabled",
            "eligible": False,
            "reason": "SKIP_SERVICE_DISABLED",
            "matched_destination_ids": matched_dests,
        }

    offer_mode = "standalone" if svc_mode == "standalone_and_tour" else "tour_component"

    if matched_dests:
        reason = (
            "ELIGIBLE_ACTIVE_DESTINATION_STANDALONE"
            if offer_mode == "standalone"
            else "ELIGIBLE_ACTIVE_DESTINATION_TOUR_COMPONENT"
        )
        return {
            "id": post_id,
            "post_type": post_type,
            "service": service,
            "service_mode": svc_mode,
            "offer_mode": offer_mode,
            "eligible": True,
            "reason": reason,
            "matched_destination_ids": matched_dests,
        }

    if ref_by_active_tour:
        return {
            "id": post_id,
            "post_type": post_type,
            "service": service,
            "service_mode": svc_mode,
            "offer_mode": "tour_component",
            "eligible": True,
            "reason": "ELIGIBLE_REFERENCED_TOUR_COMPONENT",
            "matched_destination_ids": [],
        }

    if not post_dests and require_dest_for_service:
        return {
            "id": post_id,
            "post_type": post_type,
            "service": service,
            "service_mode": svc_mode,
            "offer_mode": offer_mode,
            "eligible": False,
            "reason": "SKIP_DESTINATION_EVIDENCE_MISSING",
            "matched_destination_ids": [],
        }

    return {
        "id": post_id,
        "post_type": post_type,
        "service": service,
        "service_mode": svc_mode,
        "offer_mode": offer_mode,
        "eligible": False,
        "reason": "SKIP_DESTINATION_INACTIVE",
        "matched_destination_ids": [],
    }



def audit_create_or_update_policy_enforcement(
    *,
    operation: str,
    destination_activation: dict[str, Any] | None,
    service_activation: dict[str, Any] | None,
    posts: list[dict[str, Any]],
    applied_post_ids: list[int] | set[int] | None = None,
    wpml_bound_post_ids: list[int] | set[int] | None = None,
    wrong_language_tax_links: dict[int, int] | None = None,
) -> dict[str, Any]:
    """Verify policy and option enforcement on first-time CREATE or UPDATE execution."""
    op = str(operation or "").strip().lower()
    if op not in ("create", "update"):
        raise ValueError("OPERATION_MUST_BE_CREATE_OR_UPDATE")

    dest_pol = resolve_company_active_destinations(destination_activation, service_activation)
    svc_pol = resolve_company_service_policy(service_activation)
    applied_set = {int(x) for x in (applied_post_ids or [])}
    bound_set = {int(x) for x in (wpml_bound_post_ids or [])}
    wrong_tax_map = {int(k): int(v) for k, v in (wrong_language_tax_links or {}).items()}

    decisions = [classify_post_reconciliation_eligibility(p, dest_pol, svc_pol) for p in (posts or [])]
    eligible = [d for d in decisions if d["eligible"]]
    skipped = [d for d in decisions if not d["eligible"]]

    skip_reasons: dict[str, int] = {}
    for d in skipped:
        r = d["reason"]
        skip_reasons[r] = skip_reasons.get(r, 0) + 1

    enforcement_issues: list[dict[str, Any]] = []
    if applied_post_ids is not None:
        for d in eligible:
            pid = d["id"]
            if pid not in applied_set:
                enforcement_issues.append({
                    "code": "ELIGIBLE_POST_SKIPPED_ON_" + op.upper(),
                    "id": pid,
                    "post_type": d["post_type"],
                    "service": d["service"],
                    "offer_mode": d["offer_mode"],
                    "reason": d["reason"],
                })
    if wpml_bound_post_ids is not None:
        for d in eligible:
            pid = d["id"]
            if pid in applied_set and pid not in bound_set:
                enforcement_issues.append({
                    "code": "WPML_BINDING_MISSING_ON_" + op.upper(),
                    "id": pid,
                    "post_type": d["post_type"],
                })
    if wrong_language_tax_links is not None:
        for d in eligible:
            pid = d["id"]
            wt = wrong_tax_map.get(pid, 0)
            if wt > 0:
                enforcement_issues.append({
                    "code": "WRONG_LANG_TAX_LINK_ON_" + op.upper(),
                    "id": pid,
                    "post_type": d["post_type"],
                    "count": wt,
                })

    all_ok = dest_pol["ok"] and svc_pol["ok"] and len(enforcement_issues) == 0
    return {
        "ok": all_ok,
        "operation": op,
        "eligible_count": len(eligible),
        "skipped_count": len(skipped),
        "skip_reasons": skip_reasons,
        "destination_policy": dest_pol,
        "service_policy": svc_pol,
        "enforcement_issues_count": len(enforcement_issues),
        "enforcement_issues": enforcement_issues[:200],
    }



def audit_static_page_translation_template_parity(
    pages: list[dict[str, Any]],
    templates_by_id: dict[int, dict[str, Any]],
    *,
    source_language: str = "en",
) -> dict[str, Any]:
    """Verify static pages (especially homepage & translations) are properly bound
    in WPML and reference same-language published Elementor templates after
    CREATE/UPDATE reconciliation.
    """
    by_trid_lang: dict[tuple[int, str], int] = {}
    for tid_raw, info in (templates_by_id or {}).items():
        if not isinstance(info, dict):
            continue
        tid = int(tid_raw)
        trid = int(info.get("trid") or 0)
        lang = str(info.get("language_code") or "").strip()
        status = str(info.get("status") or "")
        if trid > 0 and lang and status == "publish":
            by_trid_lang[(trid, lang)] = tid

    issues: list[dict[str, Any]] = []
    rebind_plan: list[dict[str, Any]] = []
    checked_refs = 0

    for page in pages or []:
        if not isinstance(page, dict):
            continue
        pid = int(page.get("id") or 0)
        plang = str(page.get("language_code") or "").strip()
        psrc = page.get("source_language_code")
        if not plang:
            issues.append({"code": "STATIC_PAGE_WPML_UNBOUND", "page_id": pid})
            continue
        if plang != source_language and psrc != source_language:
            issues.append({
                "code": "STATIC_PAGE_BAD_SOURCE_LANGUAGE",
                "page_id": pid,
                "language_code": plang,
                "source_language_code": psrc,
                "expected_source_language": source_language,
            })

        raw_ed = str(page.get("elementor_data") or "")
        for m in _SHORTCODE_TEMPLATE_RE.finditer(raw_ed):
            checked_refs += 1
            tid = int(m.group(1))
            tinfo = templates_by_id.get(tid)
            if not isinstance(tinfo, dict) or str(tinfo.get("status") or "") != "publish":
                issues.append({
                    "code": "STATIC_PAGE_TEMPLATE_MISSING_OR_UNPUBLISHED",
                    "page_id": pid,
                    "language_code": plang,
                    "template_id": tid,
                })
                continue
            tlang = str(tinfo.get("language_code") or "").strip()
            ttrid = int(tinfo.get("trid") or 0)
            if tlang != plang:
                replacement = by_trid_lang.get((ttrid, plang)) if ttrid > 0 else None
                issues.append({
                    "code": "STATIC_PAGE_TEMPLATE_LANGUAGE_MISMATCH",
                    "page_id": pid,
                    "language_code": plang,
                    "template_id": tid,
                    "template_language": tlang,
                    "template_trid": ttrid,
                    "replacement_template_id": replacement,
                })
                if replacement:
                    rebind_plan.append({
                        "page_id": pid,
                        "language_code": plang,
                        "from_template_id": tid,
                        "to_template_id": replacement,
                        "trid": ttrid,
                    })

    return {
        "ok": len(issues) == 0,
        "pages_checked": len(pages or []),
        "refs_checked": checked_refs,
        "issues_count": len(issues),
        "issues": issues[:200],
        "rebind_plan": rebind_plan[:200],
    }



def audit_filter_taxonomy_translation_completeness(
    terms: list[dict[str, Any]],
    active_languages: list[str],
    *,
    source_language: str = "en",
    ignore_name_prefixes: tuple[str, ...] = ("QA ONLY",),
) -> dict[str, Any]:
    """Detect filter taxonomy terms missing translations in any active WPML language
    (which causes English labels to leak onto translated homepages/filters).
    """
    langs = [str(l).strip() for l in (active_languages or []) if str(l).strip()]
    families: dict[tuple[str, int], dict[str, dict[str, Any]]] = {}
    for row in terms or []:
        if not isinstance(row, dict):
            continue
        tax = str(row.get("taxonomy") or "").strip()
        trid = int(row.get("trid") or 0)
        lang = str(row.get("language_code") or "").strip()
        if not tax or trid <= 0 or not lang:
            continue
        families.setdefault((tax, trid), {})[lang] = row

    gaps: list[dict[str, Any]] = []
    for (tax, trid), by_lang in sorted(families.items()):
        src = by_lang.get(source_language)
        if not src:
            continue
        src_name = str(src.get("name") or "").strip()
        if any(src_name.startswith(p) for p in ignore_name_prefixes):
            continue
        missing_langs = [l for l in langs if l not in by_lang]
        if missing_langs:
            gaps.append({
                "code": "FILTER_TERM_TRANSLATION_MISSING",
                "taxonomy": tax,
                "trid": trid,
                "source_term_taxonomy_id": int(src.get("term_taxonomy_id") or 0),
                "source_name": src_name,
                "missing_languages": missing_langs,
            })

    return {
        "ok": len(gaps) == 0,
        "families_checked": len(families),
        "gaps_count": len(gaps),
        "gaps": gaps[:200],
    }



def audit_jet_ajax_search_and_hero_visibility(
    documents: list[dict[str, Any]],
) -> dict[str, Any]:
    """Detect broken jet-ajax-search configs and Hero CSS clipping across Elementor docs:
      - Legacy `_jet` taxonomy sources (`location_jet`, `tour-types_jet`)
      - Missing/disabled `mad4b_travel_date_enabled` on Hero search widgets
      - `overflow: hidden` in custom_css on containers wrapping a search widget
    """
    issues: list[dict[str, Any]] = []

    def _contains_search(node: dict[str, Any]) -> bool:
        if node.get("widgetType") == "jet-ajax-search":
            return True
        for child in (node.get("elements") or []):
            if isinstance(child, dict) and _contains_search(child):
                return True
        return False

    def _walk(doc_id: int, doc_title: str, nodes: list[Any]) -> None:
        for node in nodes:
            if not isinstance(node, dict):
                continue
            nid = str(node.get("id") or "")
            settings = node.get("settings") if isinstance(node.get("settings"), dict) else {}
            wtype = node.get("widgetType")

            if wtype == "jet-ajax-search":
                src = settings.get("search_in_taxonomy_source")
                if isinstance(src, list):
                    legacy = [str(s) for s in src if str(s) in LEGACY_JET_TAXONOMY_SOURCE_MAP]
                    if legacy:
                        issues.append({
                            "code": "LEGACY_JET_TAXONOMY_SOURCE",
                            "doc_id": doc_id,
                            "doc_title": doc_title,
                            "widget_id": nid,
                            "legacy_sources": legacy,
                            "suggested_sources": [LEGACY_JET_TAXONOMY_SOURCE_MAP.get(str(s), str(s)) for s in src],
                        })
                if "hero" in doc_title.lower() and settings.get("mad4b_travel_date_enabled") != "yes":
                    issues.append({
                        "code": "HERO_TRAVEL_DATE_DISABLED",
                        "doc_id": doc_id,
                        "doc_title": doc_title,
                        "widget_id": nid,
                        "actual_value": settings.get("mad4b_travel_date_enabled"),
                    })

            if node.get("elType") in ("container", "section"):
                css = str(settings.get("custom_css") or "")
                if re.search(r"overflow\s*:\s*hidden", css, re.IGNORECASE) and _contains_search(node):
                    issues.append({
                        "code": "HERO_CONTAINER_OVERFLOW_HIDDEN_WITH_SEARCH",
                        "doc_id": doc_id,
                        "doc_title": doc_title,
                        "container_id": nid,
                    })

            children = node.get("elements")
            if isinstance(children, list):
                _walk(doc_id, doc_title, children)

    for doc in documents or []:
        if not isinstance(doc, dict):
            continue
        doc_id = int(doc.get("id") or 0)
        doc_title = str(doc.get("title") or "")
        raw_nodes = doc.get("elements")
        if isinstance(raw_nodes, str):
            try:
                raw_nodes = json.loads(raw_nodes)
            except Exception:
                issues.append({"code": "INVALID_ELEMENTOR_JSON", "doc_id": doc_id, "doc_title": doc_title})
                continue
        if isinstance(raw_nodes, list):
            _walk(doc_id, doc_title, raw_nodes)

    return {
        "ok": len(issues) == 0,
        "documents_checked": len(documents or []),
        "issues_count": len(issues),
        "issues": issues[:200],
    }



def _strip_html_tags(text: str) -> str:
    return re.sub(r"<[^>]+>", " ", text or "").strip()



def _has_static_translatable_text(elements: Any) -> bool:
    """Return True if Elementor elements contain static human-readable text requiring translation."""
    if isinstance(elements, str):
        try:
            elements = json.loads(elements)
        except Exception:
            return False
    if not isinstance(elements, list):
        return False
    for node in _iter_nodes(elements):
        wtype = str(node.get("widgetType") or "").strip().lower()
        settings = node.get("settings") if isinstance(node.get("settings"), dict) else {}
        for key in _STATIC_TEXT_SETTING_KEYS:
            if key not in settings:
                continue
            raw_val = settings.get(key)
            if not isinstance(raw_val, str):
                continue
            val = _strip_html_tags(raw_val).strip()
            if not val:
                continue
            if re.fullmatch(r"(\[[^\]]+\]|#[0-9a-fA-F]{3,8}|https?://\S+|\d+[%a-zA-Z]*)", val):
                continue
            if wtype == "uael-social-share" and key == "text" and val.lower() in _NON_TRANSLATABLE_SLUGS:
                continue
            if any(ch.isalpha() for ch in val):
                return True
        for list_val in settings.values():
            if not isinstance(list_val, list):
                continue
            for item in list_val:
                if not isinstance(item, dict):
                    continue
                for key in _STATIC_TEXT_SETTING_KEYS:
                    if key not in item:
                        continue
                    raw_val = item.get(key)
                    if not isinstance(raw_val, str):
                        continue
                    val = _strip_html_tags(raw_val).strip()
                    if not val:
                        continue
                    if re.fullmatch(r"(\[[^\]]+\]|#[0-9a-fA-F]{3,8}|https?://\S+|\d+[%a-zA-Z]*)", val):
                        continue
                    if wtype == "uael-social-share" and key == "text" and val.lower() in _NON_TRANSLATABLE_SLUGS:
                        continue
                    if any(ch.isalpha() for ch in val):
                        return True
                dyn = item.get("__dynamic__")
                if isinstance(dyn, dict):
                    for dval in dyn.values():
                        if not isinstance(dval, str):
                            continue
                        for m in re.findall(r'settings="([^"]+)"', dval):
                            try:
                                cfg = json.loads(urllib.parse.unquote(m))
                            except Exception:
                                continue
                            if isinstance(cfg, dict):
                                for dk in ("before", "after", "fallback"):
                                    dv = str(cfg.get(dk) or "").strip()
                                    if dv and any(ch.isalpha() for ch in dv):
                                        return True
    return False



def audit_elementor_zero_and_cross_lang_template_refs(
    documents: list[dict[str, Any]],
    icl_rows: list[dict[str, Any]],
    *,
    ref_keys: tuple[str, ...] = ("template_id", "item_template_id", "listing_id", "lisitng_id", "popup_id", "filter_id"),
    classify_language_neutral: bool = True,
) -> dict[str, Any]:
    """Detect zero/invalid widget template refs, actionable cross-language template_id drift, and corrupted icl_translations rows.

    Classifies cross-language references into:
      - `SHARED_LANGUAGE_NEUTRAL_TEMPLATE_REF` (info/waived): target template is present in `documents` and has zero static
        human-readable text (e.g. `jet-listing-grid`, `shortcode`, `uael-social-share` network slugs), so no translation copy is needed.
      - `CROSS_LANGUAGE_TEMPLATE_REF` (issue): target template contains static translatable text (or its elements are absent from
        `documents`), with `resolution_action` set to `REBIND_EXISTING_TRANSLATION` or `CREATE_TRANSLATION_SIBLING`.
    """
    issues: list[dict[str, Any]] = []
    shared_neutral_refs: list[dict[str, Any]] = []
    by_element_id: dict[int, dict[str, Any]] = {}
    by_trid_lang: dict[tuple[str, str], int] = {}
    doc_has_static_text: dict[int, bool] = {}

    for row in icl_rows or []:
        if not isinstance(row, dict):
            continue
        raw_eid = row.get("element_id")
        trid = str(row.get("trid") or "").strip()
        lang = str(row.get("language_code") or "").strip().lower()
        etype = str(row.get("element_type") or "").strip()
        if raw_eid is None or str(raw_eid).strip() == "":
            issues.append({
                "code": "CORRUPTED_ICL_NULL_ELEMENT_ID",
                "translation_id": row.get("translation_id"),
                "element_type": etype,
                "trid": trid,
                "language_code": lang,
            })
            continue
        try:
            eid = int(raw_eid)
        except (TypeError, ValueError):
            issues.append({
                "code": "CORRUPTED_ICL_NULL_ELEMENT_ID",
                "translation_id": row.get("translation_id"),
                "element_type": etype,
                "trid": trid,
                "language_code": lang,
                "raw_element_id": raw_eid,
            })
            continue
        if eid > 0:
            by_element_id[eid] = {"trid": trid, "language_code": lang, "element_type": etype}
            if trid and lang:
                by_trid_lang[(trid, lang)] = eid

    parsed_docs: list[tuple[int, str, list[Any]]] = []
    for doc in documents or []:
        if not isinstance(doc, dict):
            continue
        doc_id = int(doc.get("id") or 0)
        doc_lang = str(doc.get("language_code") or "").strip().lower()
        if not doc_lang and doc_id in by_element_id:
            doc_lang = by_element_id[doc_id]["language_code"]
        raw_nodes = doc.get("elements")
        if isinstance(raw_nodes, str):
            try:
                raw_nodes = json.loads(raw_nodes)
            except Exception:
                issues.append({"code": "INVALID_ELEMENTOR_JSON", "doc_id": doc_id})
                continue
        if not isinstance(raw_nodes, list):
            continue
        if doc_id > 0:
            doc_has_static_text[doc_id] = _has_static_translatable_text(raw_nodes)
        parsed_docs.append((doc_id, doc_lang, raw_nodes))

    for doc_id, doc_lang, raw_nodes in parsed_docs:
        for node in _iter_nodes(raw_nodes):
            wid = str(node.get("id") or "")
            wtype = str(node.get("widgetType") or "")
            settings = node.get("settings") if isinstance(node.get("settings"), dict) else {}
            for key in ref_keys:
                if key not in settings:
                    continue
                val = settings.get(key)
                if val is None or (isinstance(val, str) and val.strip() == ""):
                    if key == "template_id" and wtype == "template":
                        issues.append({
                            "code": "ZERO_OR_INVALID_TEMPLATE_REF",
                            "doc_id": doc_id,
                            "doc_lang": doc_lang,
                            "widget_id": wid,
                            "key": key,
                            "actual_value": val,
                        })
                    continue
                try:
                    ref_id = int(val)
                except (TypeError, ValueError):
                    continue
                if ref_id <= 0:
                    issues.append({
                        "code": "ZERO_OR_INVALID_TEMPLATE_REF",
                        "doc_id": doc_id,
                        "doc_lang": doc_lang,
                        "widget_id": wid,
                        "key": key,
                        "actual_value": val,
                    })
                    continue
                if doc_lang and ref_id in by_element_id:
                    target = by_element_id[ref_id]
                    tlang = target["language_code"]
                    if tlang and tlang != doc_lang:
                        suggested = by_trid_lang.get((target["trid"], doc_lang)) if target["trid"] else None
                        has_static = doc_has_static_text.get(ref_id)
                        if classify_language_neutral and has_static is False:
                            shared_neutral_refs.append({
                                "code": "SHARED_LANGUAGE_NEUTRAL_TEMPLATE_REF",
                                "doc_id": doc_id,
                                "doc_lang": doc_lang,
                                "widget_id": wid,
                                "key": key,
                                "ref_id": ref_id,
                                "target_lang": tlang,
                                "trid": target["trid"],
                                "has_static_text": False,
                                "requires_translation": False,
                            })
                            continue
                        issues.append({
                            "code": "CROSS_LANGUAGE_TEMPLATE_REF",
                            "doc_id": doc_id,
                            "doc_lang": doc_lang,
                            "widget_id": wid,
                            "key": key,
                            "ref_id": ref_id,
                            "target_lang": tlang,
                            "trid": target["trid"],
                            "has_static_text": has_static,
                            "suggested_target_id": suggested,
                            "resolution_action": "REBIND_EXISTING_TRANSLATION" if suggested else "CREATE_TRANSLATION_SIBLING",
                        })

    return {
        "ok": len(issues) == 0,
        "documents_checked": len(documents or []),
        "icl_rows_checked": len(icl_rows or []),
        "issues_count": len(issues),
        "issues": issues[:200],
        "shared_neutral_count": len(shared_neutral_refs),
        "shared_neutral_refs": shared_neutral_refs[:200],
    }



def classify_wpml_template_control_plane_alerts(
    audit_result: dict[str, Any],
    site_key: str,
    *,
    default_lang: str = "en",
) -> list[dict[str, Any]]:
    """Convert `audit_elementor_zero_and_cross_lang_template_refs` output into structured MAD4B Control Plane alerts.

    Separates:
      - Configuration Jobs / Critical blockers (`ZERO_OR_INVALID_TEMPLATE_REF`, `CORRUPTED_ICL_NULL_ELEMENT_ID` on content/templates, `UNMAPPED_CENTRAL_REFERENCE`)
      - Content Jobs / Actionable localization (`CROSS_LANGUAGE_TEMPLATE_REF` with static text -> rebind or create from local default lang)
      - Non-blocking informational records (`SHARED_LANGUAGE_NEUTRAL_TEMPLATE_REF`, `package_fluent-forms` NULL slots, orphan `post_attachment` rows)
    """
    alerts: list[dict[str, Any]] = []
    for item in (audit_result.get("issues") or []):
        code = str(item.get("code") or "")
        if code == "ZERO_OR_INVALID_TEMPLATE_REF":
            alerts.append({
                "site_key": site_key,
                "severity": "critical",
                "job_class": "configuration",
                "code": code,
                "remediation": "FAIL_CLOSED_RESTORE_OR_REBIND",
                "detail": item,
            })
        elif code == "CORRUPTED_ICL_NULL_ELEMENT_ID":
            etype = str(item.get("element_type") or "")
            if etype == "package_fluent-forms":
                alerts.append({
                    "site_key": site_key,
                    "severity": "warning",
                    "job_class": "configuration",
                    "code": "WPML_FLUENT_FORMS_PENDING_PACKAGE",
                    "remediation": "REVIEW_FLUENT_FORMS_TRANSLATION_JOB_DO_NOT_DELETE",
                    "detail": item,
                })
            elif etype == "post_attachment":
                alerts.append({
                    "site_key": site_key,
                    "severity": "info",
                    "job_class": "configuration",
                    "code": "WPML_ORPHAN_ATTACHMENT_NULL_ROW",
                    "remediation": "SAFE_PRUNE_WITH_BACKUP_IF_NO_SIBLINGS",
                    "detail": item,
                })
            else:
                alerts.append({
                    "site_key": site_key,
                    "severity": "critical",
                    "job_class": "configuration",
                    "code": code,
                    "remediation": "REPAIR_OR_DELETE_NULL_ICL_ROW_BEFORE_SYNC",
                    "detail": item,
                })
        elif code == "CROSS_LANGUAGE_TEMPLATE_REF":
            action = item.get("resolution_action") or (
                "REBIND_EXISTING_TRANSLATION" if item.get("suggested_target_id") else "CREATE_TRANSLATION_SIBLING_FROM_DEFAULT"
            )
            alerts.append({
                "site_key": site_key,
                "severity": "warning",
                "job_class": "content",
                "code": code,
                "default_lang": default_lang,
                "remediation": action,
                "detail": item,
            })
        elif code == "UNMAPPED_CENTRAL_REFERENCE":
            alerts.append({
                "site_key": site_key,
                "severity": "critical",
                "job_class": "configuration",
                "code": code,
                "remediation": "ABORT_WRITE_AND_MAP_CENTRAL_IDENTITY",
                "detail": item,
            })
    for neut in (audit_result.get("shared_neutral_refs") or []):
        alerts.append({
            "site_key": site_key,
            "severity": "info",
            "job_class": "content",
            "code": "SHARED_LANGUAGE_NEUTRAL_TEMPLATE_REF",
            "remediation": "NO_ACTION_SHARED_UTILITY_TEMPLATE",
            "detail": neut,
        })
    return alerts



def extract_elementor_structural_signature(el_data: Any, template_type: str = "") -> Dict[str, Any]:
    """Extract normalized structural tokens from Elementor JSON for partial content matching."""
    parsed: Any = []
    if isinstance(el_data, (list, dict)):
        parsed = el_data
    elif isinstance(el_data, str) and el_data.strip():
        try:
            parsed = json.loads(el_data)
        except Exception:
            parsed = []

    tokens = set()
    widget_types = set()
    element_ids = set()

    def _walk(node: Any) -> None:
        if isinstance(node, list):
            for item in node:
                _walk(item)
            return
        if not isinstance(node, dict):
            return
        el_type = str(node.get("elType") or "").strip().lower()
        w_type = str(node.get("widgetType") or "").strip().lower()
        el_id = str(node.get("id") or "").strip().lower()
        if el_type:
            tokens.add(f"el:{el_type}")
        if w_type:
            widget_types.add(w_type)
            tokens.add(f"w:{w_type}")
        if el_id:
            element_ids.add(el_id)
            tokens.add(f"id:{el_id}")
        settings = node.get("settings")
        if isinstance(settings, dict):
            for k in ("_element_id", "css_classes", "layout_id", "query_id"):
                val = str(settings.get(k) or "").strip().lower()
                if val:
                    tokens.add(f"{k}:{val}")
        elements = node.get("elements")
        if isinstance(elements, list):
            _walk(elements)

    _walk(parsed)
    norm_tpl_type = str(template_type or "").strip().lower()
    if norm_tpl_type:
        tokens.add(f"tpl:{norm_tpl_type}")

    return {
        "tokens": tokens,
        "widget_types": widget_types,
        "element_ids": element_ids,
        "template_type": norm_tpl_type,
    }



def _jaccard_similarity(a: set, b: set) -> float:
    if not a and not b:
        return 0.0
    union = a | b
    if not union:
        return 0.0
    return round(len(a & b) / len(union), 4)



def resolve_target_template_match(
    central_row: Dict[str, Any],
    target_candidates: List[Dict[str, Any]],
    *,
    explicit_id_map: Optional[Dict[int, int]] = None,
    trid_sibling_map: Optional[Dict[Tuple[int, str], int]] = None,
    sim_threshold: float = 0.75,
    ambig_threshold: float = 0.65,
    min_margin: float = 0.15,
) -> Dict[str, Any]:
    """Deterministically resolve an existing target template to update in place instead of duplicating.

    Priority order:
      1. explicit_map
      2. trid_sibling
      3. exact_id_verified (same ID + post_type + language_code)
      4. slug_and_type (unique post_name + post_type + language_code)
      5. title_and_type (unique normalized post_title + post_type + language_code)
      6. structural_content_similarity (unique Elementor fingerprint winner >= sim_threshold)
    Ambiguous ties fail closed (action='hold_ambiguous'). No match returns action='create_new'.
    """
    c_id = int(central_row.get("ID") or central_row.get("id") or 0)
    c_type = str(central_row.get("post_type") or "elementor_library").strip().lower()
    c_lang = str(central_row.get("language_code") or central_row.get("lang") or "en").strip().lower()
    c_slug = str(central_row.get("post_name") or "").strip().lower()
    c_title = re.sub(r"\s+", " ", str(central_row.get("post_title") or "").strip().lower())
    c_trid = int(central_row.get("trid") or 0)
    c_el_type = str(central_row.get("el_type") or central_row.get("_elementor_template_type") or "").strip().lower()

    by_id = {
        int(r.get("ID") or r.get("id") or 0): r
        for r in target_candidates
        if int(r.get("ID") or r.get("id") or 0) > 0
    }

    def _break_tie_by_active_refs(cands: List[int]) -> Optional[int]:
        pos = [cid for cid in cands if int((by_id.get(cid) or {}).get("active_refs_count") or 0) > 0]
        if len(pos) == 1:
            return pos[0]
        return None

    def _result(action: str, reason: str, target_id: Optional[int] = None, confidence: float = 1.0, candidates: Optional[List[int]] = None) -> Dict[str, Any]:
        return {
            "central_id": c_id,
            "lang": c_lang,
            "post_type": c_type,
            "action": action,
            "match_reason": reason,
            "matched_target_id": target_id,
            "confidence": confidence,
            "candidate_ids": candidates or ([] if target_id is None else [target_id]),
        }

    # 1. Explicit ID map
    if explicit_id_map and c_id in explicit_id_map:
        tid = int(explicit_id_map[c_id])
        if tid > 0:
            return _result("update_in_place", "explicit_map", tid, 1.0)

    # 2. WPML TRID sibling relationship
    if trid_sibling_map and c_trid > 0 and (c_trid, c_lang) in trid_sibling_map:
        tid = int(trid_sibling_map[(c_trid, c_lang)])
        if tid > 0:
            return _result("update_in_place", "trid_sibling", tid, 0.99)

    same_type_lang = [
        r for r in target_candidates
        if str(r.get("post_type") or "elementor_library").strip().lower() == c_type
        and str(r.get("language_code") or r.get("lang") or "en").strip().lower() == c_lang
        and int(r.get("ID") or r.get("id") or 0) > 0
    ]

    # 3. Exact ID verified on target (must match post_type + language_code)
    exact_row = by_id.get(c_id)
    if exact_row is not None:
        t_type = str(exact_row.get("post_type") or "elementor_library").strip().lower()
        t_lang = str(exact_row.get("language_code") or exact_row.get("lang") or "en").strip().lower()
        if t_type == c_type and t_lang == c_lang:
            return _result("update_in_place", "exact_id_verified", c_id, 0.98)

    # 4. Exact slug (or language-suffixed slug variant) + post_type + language_code
    if c_slug:
        slug_hits = [
            int(r.get("ID") or r.get("id"))
            for r in same_type_lang
            if str(r.get("post_name") or "").strip().lower() == c_slug
        ]
        if len(slug_hits) == 1:
            return _result("update_in_place", "slug_and_type", slug_hits[0], 0.95)
        if len(slug_hits) > 1:
            winner = _break_tie_by_active_refs(slug_hits)
            if winner is not None:
                return _result("update_in_place", "slug_and_type_active_ref_winner", winner, 0.94, sorted(slug_hits))
            return _result("hold_ambiguous", "slug_and_type_ambiguous", None, 0.5, sorted(slug_hits))
        base_slug = re.sub(rf"-{re.escape(c_lang)}(?:-\d+)?$", "", c_slug)
        lang_variants = {f"{base_slug}-{c_lang}", f"{c_slug}-{c_lang}", base_slug}
        var_hits = [
            int(r.get("ID") or r.get("id"))
            for r in same_type_lang
            if str(r.get("post_name") or "").strip().lower() in lang_variants
        ]
        if len(var_hits) == 1:
            return _result("update_in_place", "slug_lang_variant", var_hits[0], 0.92)
        if len(var_hits) > 1:
            winner = _break_tie_by_active_refs(var_hits)
            if winner is not None:
                return _result("update_in_place", "slug_lang_variant_active_ref_winner", winner, 0.91, sorted(var_hits))
            return _result("hold_ambiguous", "slug_lang_variant_ambiguous", None, 0.48, sorted(var_hits))

    # 5. Exact normalized title + post_type + language_code
    if c_title:
        title_hits = [
            int(r.get("ID") or r.get("id"))
            for r in same_type_lang
            if re.sub(r"\s+", " ", str(r.get("post_title") or "").strip().lower()) == c_title
        ]
        if len(title_hits) == 1:
            return _result("update_in_place", "title_and_type", title_hits[0], 0.88)
        if len(title_hits) > 1:
            winner = _break_tie_by_active_refs(title_hits)
            if winner is not None:
                return _result("update_in_place", "title_and_type_active_ref_winner", winner, 0.86, sorted(title_hits))
            return _result("hold_ambiguous", "title_and_type_ambiguous", None, 0.45, sorted(title_hits))

    # 6. Structural / partial Elementor content fingerprint similarity
    c_sig = extract_elementor_structural_signature(central_row.get("el_data"), c_el_type)
    if len(c_sig["tokens"]) >= 2:
        scored: List[Tuple[float, int]] = []
        for r in same_type_lang:
            t_el_type = str(r.get("el_type") or r.get("_elementor_template_type") or "").strip().lower()
            if c_el_type and t_el_type and c_el_type != t_el_type:
                continue
            t_sig = extract_elementor_structural_signature(r.get("el_data"), t_el_type)
            if not t_sig["tokens"]:
                continue
            sim = _jaccard_similarity(c_sig["tokens"], t_sig["tokens"])
            if sim >= ambig_threshold:
                scored.append((sim, int(r.get("ID") or r.get("id"))))
        scored.sort(key=lambda x: (-x[0], x[1]))
        if scored:
            top_sim, top_id = scored[0]
            runner_sim = scored[1][0] if len(scored) > 1 else 0.0
            if top_sim >= sim_threshold and (len(scored) == 1 or (top_sim - runner_sim) >= min_margin):
                return _result("update_in_place", "structural_content_similarity", top_id, top_sim, [s[1] for s in scored])
            cand_ids = [s[1] for s in scored]
            winner = _break_tie_by_active_refs(cand_ids)
            if winner is not None:
                return _result("update_in_place", "structural_content_similarity_active_ref_winner", winner, top_sim, cand_ids)
            return _result("hold_ambiguous", "structural_content_similarity_ambiguous", None, top_sim, cand_ids)

    return _result("create_new", "no_match", None, 0.0, [])



def build_smart_central_to_target_map(
    central_rows: List[Dict[str, Any]],
    target_rows: List[Dict[str, Any]],
    *,
    explicit_id_map: Optional[Dict[int, int]] = None,
) -> Dict[str, Any]:
    """Two-pass smart resolver mapping Central templates to existing target templates without duplication."""
    t_by_trid: Dict[int, Dict[str, int]] = {}
    t_id_to_trid: Dict[int, int] = {}
    for r in target_rows:
        tid = int(r.get("ID") or r.get("id") or 0)
        ttrid = int(r.get("trid") or 0)
        tlang = str(r.get("language_code") or r.get("lang") or "en").strip().lower()
        if tid > 0 and ttrid > 0:
            t_by_trid.setdefault(ttrid, {})[tlang] = tid
            t_id_to_trid[tid] = ttrid

    c_to_t_id: Dict[int, int] = {}
    trid_sibling_map: Dict[Tuple[int, str], int] = {}
    decisions_by_cid: Dict[int, Dict[str, Any]] = {}

    # Seed explicit map and propagate target TRIDs
    for c_raw, t_raw in (explicit_id_map or {}).items():
        cid, tid = int(c_raw), int(t_raw)
        if cid > 0 and tid > 0:
            c_to_t_id[cid] = tid

    # Pass 1: direct matching (explicit / exact ID / slug / title / structural similarity)
    for c_row in central_rows:
        cid = int(c_row.get("ID") or c_row.get("id") or 0)
        ctrid = int(c_row.get("trid") or 0)
        dec = resolve_target_template_match(
            c_row,
            target_rows,
            explicit_id_map=c_to_t_id,
            trid_sibling_map=trid_sibling_map,
        )
        decisions_by_cid[cid] = dec
        if dec["action"] == "update_in_place" and dec["matched_target_id"]:
            tid = int(dec["matched_target_id"])
            c_to_t_id[cid] = tid
            ttrid = t_id_to_trid.get(tid, 0)
            if ctrid > 0 and ttrid > 0:
                for sib_lang, sib_tid in t_by_trid.get(ttrid, {}).items():
                    trid_sibling_map.setdefault((ctrid, sib_lang), sib_tid)

    # Pass 2: propagate newly discovered TRID sibling links to unresolved Central rows
    for c_row in central_rows:
        cid = int(c_row.get("ID") or c_row.get("id") or 0)
        prev = decisions_by_cid.get(cid)
        if prev and prev["action"] == "update_in_place":
            continue
        dec2 = resolve_target_template_match(
            c_row,
            target_rows,
            explicit_id_map=c_to_t_id,
            trid_sibling_map=trid_sibling_map,
        )
        if dec2["action"] == "update_in_place" and dec2["matched_target_id"]:
            decisions_by_cid[cid] = dec2
            c_to_t_id[cid] = int(dec2["matched_target_id"])

    # Pass 3: Detect TRID alignment drift and source_language_code drift across matched siblings
    t_row_by_id = {int(r.get("ID") or r.get("id") or 0): r for r in target_rows if int(r.get("ID") or r.get("id") or 0) > 0}
    anchor_t_trid_by_ctrid: Dict[int, int] = {}
    anchor_lang_by_ctrid: Dict[int, str] = {}
    for c_row in central_rows:
        cid = int(c_row.get("ID") or c_row.get("id") or 0)
        ctrid = int(c_row.get("trid") or 0)
        clang = str(c_row.get("language_code") or c_row.get("lang") or "en").strip().lower()
        csrc_lang = str(c_row.get("source_language_code") or "").strip().lower()
        if ctrid > 0 and cid in c_to_t_id:
            ttrid = t_id_to_trid.get(c_to_t_id[cid], 0)
            if ttrid > 0 and (not csrc_lang or clang == "en" or ctrid not in anchor_t_trid_by_ctrid):
                anchor_t_trid_by_ctrid[ctrid] = ttrid
                anchor_lang_by_ctrid[ctrid] = clang

    trid_alignment_actions: List[Dict[str, Any]] = []
    for c_row in central_rows:
        cid = int(c_row.get("ID") or c_row.get("id") or 0)
        ctrid = int(c_row.get("trid") or 0)
        clang = str(c_row.get("language_code") or c_row.get("lang") or "en").strip().lower()
        if cid not in c_to_t_id or ctrid <= 0 or ctrid not in anchor_t_trid_by_ctrid:
            continue
        tid = c_to_t_id[cid]
        t_row = t_row_by_id.get(tid, {})
        expected_trid = anchor_t_trid_by_ctrid[ctrid]
        current_trid = int(t_row.get("trid") or t_id_to_trid.get(tid, 0) or 0)
        anchor_lang = anchor_lang_by_ctrid.get(ctrid, "en")
        expected_src_lang = None if clang == anchor_lang else anchor_lang
        current_src_lang = (str(t_row.get("source_language_code") or "").strip().lower() or None)
        trid_mismatch = current_trid != expected_trid
        src_lang_mismatch = (expected_src_lang is not None and current_src_lang != expected_src_lang)
        if trid_mismatch or src_lang_mismatch:
            trid_alignment_actions.append({
                "central_id": cid,
                "target_id": tid,
                "lang": clang,
                "post_type": str(c_row.get("post_type") or t_row.get("post_type") or "elementor_library"),
                "current_trid": current_trid,
                "expected_trid": expected_trid,
                "current_source_language_code": current_src_lang,
                "expected_source_language_code": expected_src_lang,
                "action": "relink_trid" if trid_mismatch else "repair_source_language_code",
            })

    decisions = list(decisions_by_cid.values())
    return {
        "c_to_t_id": c_to_t_id,
        "decisions": decisions,
        "matched_update": [d for d in decisions if d["action"] == "update_in_place"],
        "ambiguous": [d for d in decisions if d["action"] == "hold_ambiguous"],
        "create_new": [d for d in decisions if d["action"] == "create_new"],
        "trid_alignment_actions": trid_alignment_actions,
    }


def audit_jet_listing_tax_query_wpml_term_parity(
    widgets: list[dict[str, Any]],
) -> dict[str, Any]:
    """Detect stale or unmapped tax_query_terms IDs on translated JetEngine listing grids."""
    drifted: list[dict[str, Any]] = []
    for w in widgets:
        current = [str(x).strip() for x in (w.get("current_term_ids") or []) if str(x).strip()]
        expected = [str(x).strip() for x in (w.get("expected_wpml_term_ids") or []) if str(x).strip()]
        if expected and set(current) != set(expected):
            drifted.append({
                "template_id": w.get("template_id"),
                "widget_id": w.get("widget_id"),
                "language": w.get("language"),
                "taxonomy": w.get("taxonomy"),
                "current_term_ids": current,
                "expected_wpml_term_ids": expected,
            })

    alerts: list[dict[str, Any]] = []
    jobs: list[dict[str, Any]] = []
    if drifted:
        alerts.append({"code": "jet_listing_tax_query_term_drift", "severity": "high", "count": len(drifted)})
        jobs.append({"kind": "configuration_job", "action": "remap_jet_listing_tax_query_terms", "count": len(drifted)})

    return {
        "ok": not drifted,
        "drifted": drifted,
        "alerts": alerts,
        "jobs": jobs,
    }


def _index_elementor_template_widgets(elements: Any) -> list[dict[str, Any]]:
    """Index all template widgets in an Elementor tree with parent and anchor context."""
    indexed: list[dict[str, Any]] = []

    def _walk(nodes: Any, parent_id: str | None) -> None:
        if not isinstance(nodes, list):
            return
        prev_id: str | None = None
        for idx, node in enumerate(nodes):
            if not isinstance(node, dict):
                continue
            nid = str(node.get("id") or "")
            if node.get("widgetType") == "template":
                settings = node.get("settings") or {}
                tid = str(settings.get("template_id") or "").strip()
                indexed.append({
                    "widget_id": nid,
                    "template_id": tid,
                    "parent_id": parent_id,
                    "after_widget_id": prev_id,
                    "index": idx,
                    "node": node,
                })
            children = node.get("elements")
            if isinstance(children, list) and children:
                _walk(children, nid or parent_id)
            if nid:
                prev_id = nid

    _walk(elements, None)
    return indexed


def audit_and_plan_homepage_template_parity(
    source_elements: Any,
    target_elements_by_lang: dict[str, Any],
    sibling_template_map: dict[tuple[str, str], str | int],
    *,
    target_page_ids: dict[str, int] | None = None,
    css_status_by_id: dict[int | str, bool] | None = None,
) -> dict[str, Any]:
    """Audit template_id parity between source Home and WPML translations, planning sync & CSS regen."""
    import copy

    src_widgets = _index_elementor_template_widgets(source_elements)
    src_by_wid = {w["widget_id"]: w for w in src_widgets if w["widget_id"]}

    missing_by_lang: dict[str, list[dict[str, Any]]] = {}
    extra_by_lang: dict[str, list[dict[str, Any]]] = {}
    unresolved_missing: list[dict[str, Any]] = []
    sync_actions: dict[str, list[dict[str, Any]]] = {}
    css_regen_ids: set[int] = set()
    missing_css_ids: list[int] = []

    def _needs_css(post_id: int | str | None) -> bool:
        if css_status_by_id is None or post_id is None:
            return False
        s_id = str(post_id).strip()
        if not s_id.isdigit():
            return False
        if int(s_id) in css_status_by_id:
            return not bool(css_status_by_id[int(s_id)])
        if s_id in css_status_by_id:
            return not bool(css_status_by_id[s_id])
        return False

    for lang, t_elements in sorted(target_elements_by_lang.items()):
        t_widgets = _index_elementor_template_widgets(t_elements)
        t_by_wid = {w["widget_id"]: w for w in t_widgets if w["widget_id"]}
        page_id = (target_page_ids or {}).get(lang)

        lang_missing: list[dict[str, Any]] = []
        lang_actions: list[dict[str, Any]] = []
        lang_extra = [
            {"widget_id": w["widget_id"], "template_id": w["template_id"]}
            for w in t_widgets
            if w["widget_id"] and w["widget_id"] not in src_by_wid
        ]
        if lang_extra:
            extra_by_lang[lang] = lang_extra

        for w in src_widgets:
            wid = w["widget_id"]
            if not wid or wid in t_by_wid:
                continue
            src_tid = w["template_id"]
            sib = sibling_template_map.get((src_tid, lang))
            if sib is None or str(sib).strip() == "":
                rec = {
                    "language": lang,
                    "widget_id": wid,
                    "source_template_id": src_tid,
                    "parent_id": w["parent_id"],
                }
                unresolved_missing.append(rec)
                lang_missing.append({**rec, "mapped_template_id": None})
                continue

            sib_str = str(sib).strip()
            node_copy = copy.deepcopy(w["node"])
            node_copy.setdefault("settings", {})["template_id"] = sib_str
            action = {
                "action": "insert_template_widget",
                "language": lang,
                "widget_id": wid,
                "source_template_id": src_tid,
                "template_id": sib_str,
                "parent_id": w["parent_id"],
                "after_widget_id": w["after_widget_id"],
                "index": w["index"],
                "widget_node": node_copy,
            }
            lang_actions.append(action)
            lang_missing.append({
                "widget_id": wid,
                "source_template_id": src_tid,
                "mapped_template_id": sib_str,
                "parent_id": w["parent_id"],
            })
            if sib_str.isdigit():
                css_regen_ids.add(int(sib_str))
            if page_id is not None:
                css_regen_ids.add(int(page_id))

        if lang_missing:
            missing_by_lang[lang] = lang_missing
        if lang_actions:
            sync_actions[lang] = lang_actions

        for tw in t_widgets:
            if _needs_css(tw["template_id"]):
                pid = int(tw["template_id"])
                missing_css_ids.append(pid)
                css_regen_ids.add(pid)
        if page_id is not None and _needs_css(page_id):
            missing_css_ids.append(int(page_id))
            css_regen_ids.add(int(page_id))

    for (_, _lang), sib in sibling_template_map.items():
        if _needs_css(sib):
            pid = int(str(sib).strip())
            missing_css_ids.append(pid)
            css_regen_ids.add(pid)

    missing_css_ids = sorted(set(missing_css_ids))
    sorted_regen = sorted(css_regen_ids)

    alerts: list[dict[str, Any]] = []
    jobs: list[dict[str, Any]] = []
    if missing_by_lang:
        alerts.append({
            "code": "homepage_translation_template_parity_drift",
            "severity": "high",
            "languages": sorted(missing_by_lang.keys()),
            "missing_count": sum(len(v) for v in missing_by_lang.values()),
        })
        jobs.append({
            "kind": "template_sync_job",
            "action": "insert_missing_homepage_template_widgets",
            "languages": sorted(sync_actions.keys()),
        })
    if unresolved_missing:
        alerts.append({
            "code": "homepage_missing_wpml_template_sibling",
            "severity": "high",
            "count": len(unresolved_missing),
        })
    if missing_css_ids:
        alerts.append({
            "code": "homepage_translated_template_css_missing",
            "severity": "medium",
            "count": len(missing_css_ids),
        })
    if sorted_regen:
        jobs.append({
            "kind": "cache_job",
            "action": "regenerate_elementor_post_css",
            "post_ids": sorted_regen,
        })

    return {
        "ok": not missing_by_lang and not unresolved_missing and not missing_css_ids,
        "missing_by_lang": missing_by_lang,
        "extra_by_lang": extra_by_lang,
        "unresolved_missing": unresolved_missing,
        "missing_css_ids": missing_css_ids,
        "sync_actions": sync_actions,
        "css_regen_ids": sorted_regen,
        "alerts": alerts,
        "jobs": jobs,
    }


def apply_homepage_template_parity_sync(
    target_elements: Any,
    sync_actions: list[dict[str, Any]],
) -> dict[str, Any]:
    """Idempotently insert missing template widgets into a translated Home Elementor tree."""
    import copy

    tree = copy.deepcopy(target_elements if isinstance(target_elements, list) else [])
    inserted_ids: list[str] = []

    def _collect_ids(nodes: Any, out: set[str]) -> None:
        if not isinstance(nodes, list):
            return
        for node in nodes:
            if not isinstance(node, dict):
                continue
            nid = str(node.get("id") or "")
            if nid:
                out.add(nid)
            _collect_ids(node.get("elements"), out)

    def _find_children_list(nodes: list[Any], parent_id: str | None) -> list[Any] | None:
        if parent_id is None:
            return nodes
        for node in nodes:
            if not isinstance(node, dict):
                continue
            if str(node.get("id") or "") == parent_id:
                ch = node.setdefault("elements", [])
                return ch if isinstance(ch, list) else None
            sub = node.get("elements")
            if isinstance(sub, list):
                found = _find_children_list(sub, parent_id)
                if found is not None:
                    return found
        return None

    existing_ids: set[str] = set()
    _collect_ids(tree, existing_ids)

    for act in sync_actions:
        wid = str(act.get("widget_id") or "")
        if not wid or wid in existing_ids:
            continue
        parent_list = _find_children_list(tree, act.get("parent_id"))
        if parent_list is None:
            continue
        after_id = act.get("after_widget_id")
        insert_pos = len(parent_list)
        if after_id:
            for idx, item in enumerate(parent_list):
                if isinstance(item, dict) and str(item.get("id") or "") == str(after_id):
                    insert_pos = idx + 1
                    break
        elif isinstance(act.get("index"), int):
            insert_pos = max(0, min(act["index"], len(parent_list)))
        parent_list.insert(insert_pos, copy.deepcopy(act["widget_node"]))
        existing_ids.add(wid)
        inserted_ids.append(wid)

    return {
        "elements": tree,
        "inserted_count": len(inserted_ids),
        "inserted_widget_ids": inserted_ids,
    }


def audit_jet_listing_custom_query_flag_parity(
    source_elements: Any,
    translated_elements: Any,
    *,
    template_id: int | str | None = None,
    language: str | None = None,
) -> dict[str, Any]:
    """Detect translated jet-listing-grid widgets missing explicit custom_query flag from source."""
    def _index_grids(nodes: Any, out: dict[str, dict[str, Any]]) -> None:
        if not isinstance(nodes, list):
            return
        for node in nodes:
            if not isinstance(node, dict):
                continue
            if node.get("widgetType") == "jet-listing-grid" and node.get("id"):
                out[str(node["id"])] = node.get("settings") or {}
            _index_grids(node.get("elements"), out)

    src_grids: dict[str, dict[str, Any]] = {}
    tgt_grids: dict[str, dict[str, Any]] = {}
    _index_grids(source_elements, src_grids)
    _index_grids(translated_elements, tgt_grids)

    drifted: list[dict[str, Any]] = []
    for wid, src_s in src_grids.items():
        tgt_s = tgt_grids.get(wid)
        if tgt_s is None:
            continue
        if "custom_query" in src_s and "custom_query" not in tgt_s:
            drifted.append({
                "template_id": template_id,
                "language": language,
                "widget_id": wid,
                "missing_key": "custom_query",
                "expected_value": src_s.get("custom_query"),
                "custom_query_id": tgt_s.get("custom_query_id"),
            })

    alerts: list[dict[str, Any]] = []
    if drifted:
        alerts.append({
            "code": "jet_listing_custom_query_flag_missing",
            "severity": "high",
            "count": len(drifted),
        })

    return {
        "ok": not drifted,
        "drifted": drifted,
        "alerts": alerts,
    }


def audit_and_plan_taxonomy_hierarchy_wpml_parity(
    terms: list[dict[str, Any]],
    *,
    taxonomy: str = "destinations",
    source_lang: str = "en",
    target_langs: list[str] | None = None,
    target_term_ids: list[int] | None = None,
    target_trids: list[int] | None = None,
) -> dict[str, Any]:
    """Audit and plan taxonomy parent/child & WPML sibling parity with automatic translation expansion.

    When target_term_ids or target_trids are supplied to scope a partial run,
    the function automatically expands the scope to ALL WPML translation siblings
    sharing those TRIDs (plus their parent TRIDs' siblings) so translations are
    never left stale or unlinked.
    """
    by_tid: dict[int, dict[str, Any]] = {}
    by_trid: dict[int, dict[str, dict[str, Any]]] = {}
    no_wpml_rows: list[dict[str, Any]] = []
    all_langs: set[str] = set()

    for row in terms:
        tid = int(row["term_id"])
        by_tid[tid] = row
        trid = row.get("trid")
        lang = str(row.get("language_code") or "").strip()
        if lang:
            all_langs.add(lang)
        if trid is None or int(trid) <= 0 or not lang:
            no_wpml_rows.append({"term_id": tid, "slug": row.get("slug"), "parent": int(row.get("parent") or 0)})
            continue
        by_trid.setdefault(int(trid), {})[lang] = row

    expected_langs = sorted(set(target_langs) if target_langs else all_langs)

    # Expand targeted scope to include ALL translation siblings + parent TRIDs
    seed_trids: set[int] = set(int(t) for t in (target_trids or []) if int(t) > 0)
    for raw_tid in (target_term_ids or []):
        row = by_tid.get(int(raw_tid))
        if row and row.get("trid") and int(row["trid"]) > 0:
            seed_trids.add(int(row["trid"]))

    if target_term_ids or target_trids:
        expanded_trids = set(seed_trids)
        queue = list(seed_trids)
        while queue:
            cur_trid = queue.pop()
            for row in by_trid.get(cur_trid, {}).values():
                pid = int(row.get("parent") or 0)
                if pid > 0 and pid in by_tid:
                    p_trid = by_tid[pid].get("trid")
                    if p_trid and int(p_trid) > 0 and int(p_trid) not in expanded_trids:
                        expanded_trids.add(int(p_trid))
                        queue.append(int(p_trid))
        scope_trids = sorted(expanded_trids)
    else:
        scope_trids = sorted(by_trid.keys())

    expanded_term_ids = sorted(
        int(row["term_id"])
        for trid in scope_trids
        for row in by_trid.get(trid, {}).values()
    )

    cross_lang_parents: list[dict[str, Any]] = []
    parent_repair_actions: list[dict[str, Any]] = []
    missing_translation_actions: list[dict[str, Any]] = []

    for trid in scope_trids:
        langs_map = by_trid.get(trid, {})
        src = langs_map.get(source_lang)
        if not src:
            continue
        src_parent = int(src.get("parent") or 0)
        src_parent_trid = 0
        if src_parent > 0 and src_parent in by_tid:
            src_parent_trid = int(by_tid[src_parent].get("trid") or 0)

        for lang in expected_langs:
            if lang == source_lang:
                continue
            row = langs_map.get(lang)
            if row is None:
                missing_translation_actions.append({
                    "action": "create_missing_term_translation",
                    "taxonomy": taxonomy,
                    "trid": trid,
                    "language": lang,
                    "source_term_id": int(src["term_id"]),
                    "source_slug": src.get("slug"),
                    "source_parent_trid": src_parent_trid,
                })
                continue

            cur_parent = int(row.get("parent") or 0)
            if cur_parent > 0 and cur_parent in by_tid:
                p_lang = str(by_tid[cur_parent].get("language_code") or "")
                if p_lang and p_lang != lang:
                    cross_lang_parents.append({
                        "trid": trid,
                        "language": lang,
                        "term_id": int(row["term_id"]),
                        "slug": row.get("slug"),
                        "current_parent": cur_parent,
                        "current_parent_language": p_lang,
                    })

            expected_parent = 0
            if src_parent_trid > 0:
                p_sib = by_trid.get(src_parent_trid, {}).get(lang)
                if p_sib is not None:
                    expected_parent = int(p_sib["term_id"])

            if cur_parent != expected_parent:
                parent_repair_actions.append({
                    "action": "update_term_parent",
                    "taxonomy": taxonomy,
                    "trid": trid,
                    "language": lang,
                    "term_id": int(row["term_id"]),
                    "slug": row.get("slug"),
                    "current_parent": cur_parent,
                    "expected_parent": expected_parent,
                    "source_parent_id": src_parent,
                    "source_parent_trid": src_parent_trid,
                })

    alerts: list[dict[str, Any]] = []
    jobs: list[dict[str, Any]] = []
    if no_wpml_rows:
        alerts.append({"code": "taxonomy_missing_wpml_binding", "severity": "high", "count": len(no_wpml_rows)})
    if cross_lang_parents:
        alerts.append({"code": "taxonomy_cross_language_parent", "severity": "high", "count": len(cross_lang_parents)})
    if parent_repair_actions:
        alerts.append({"code": "taxonomy_parent_trid_mismatch", "severity": "high", "count": len(parent_repair_actions)})
        jobs.append({"kind": "taxonomy_job", "action": "repair_translated_term_parents", "count": len(parent_repair_actions)})
    if missing_translation_actions:
        alerts.append({"code": "taxonomy_missing_wpml_translation", "severity": "medium", "count": len(missing_translation_actions)})
        jobs.append({"kind": "taxonomy_job", "action": "create_missing_taxonomy_translations", "count": len(missing_translation_actions)})

    return {
        "ok": not (no_wpml_rows or cross_lang_parents or parent_repair_actions or missing_translation_actions),
        "taxonomy": taxonomy,
        "expanded_scope_trids": scope_trids,
        "expanded_scope_term_ids": expanded_term_ids,
        "no_wpml_rows": no_wpml_rows,
        "cross_lang_parents": cross_lang_parents,
        "parent_repair_actions": parent_repair_actions,
        "missing_translation_actions": missing_translation_actions,
        "alerts": alerts,
        "jobs": jobs,
    }


JET_SMART_FILTER_HIERARCHY_META_KEYS = (
    "_group_by_parent",
    "_group_collapsible",
    "_is_custom_query_var",
    "_custom_query_var",
    "_terms_relational_operator",
)


def audit_and_plan_jet_smart_filters_meta_parity(
    source_filters: list[dict[str, Any]],
    target_filters: list[dict[str, Any]],
    *,
    meta_keys: tuple[str, ...] = JET_SMART_FILTER_HIERARCHY_META_KEYS,
    target_filter_ids: list[int] | None = None,
) -> dict[str, Any]:
    """Compare JetSmartFilters meta keys against Central source across all WPML siblings.

    Each row expects: {post_id, trid, language, query_var, meta: {key: value}}.
    If target_filter_ids is supplied, scope automatically expands to every sibling
    sharing the same WPML trid as any targeted filter.
    """
    src_by_trid: dict[int, dict[str, Any]] = {}
    for row in source_filters:
        trid = int(row.get("trid") or 0)
        if trid > 0 and trid not in src_by_trid:
            src_by_trid[trid] = row
        elif trid > 0 and row.get("language") == "en":
            src_by_trid[trid] = row

    scope_trids: set[int] = set()
    if target_filter_ids is not None:
        id_set = {int(x) for x in target_filter_ids}
        for row in target_filters:
            if int(row.get("post_id") or 0) in id_set and int(row.get("trid") or 0) > 0:
                scope_trids.add(int(row["trid"]))
    else:
        for row in target_filters:
            if int(row.get("trid") or 0) > 0:
                scope_trids.add(int(row["trid"]))

    repair_actions: list[dict[str, Any]] = []
    expanded_filter_ids: list[int] = []
    for row in target_filters:
        trid = int(row.get("trid") or 0)
        if scope_trids and trid not in scope_trids:
            continue
        pid = int(row.get("post_id") or 0)
        expanded_filter_ids.append(pid)
        src = src_by_trid.get(trid)
        if not src:
            continue
        src_meta = src.get("meta") or {}
        tgt_meta = row.get("meta") or {}
        updates: dict[str, Any] = {}
        for k in meta_keys:
            if k in src_meta and str(tgt_meta.get(k, "")) != str(src_meta.get(k, "")):
                updates[k] = src_meta[k]
        if updates:
            repair_actions.append({
                "action": "update_jet_smart_filter_meta",
                "post_id": pid,
                "trid": trid,
                "language": row.get("language"),
                "query_var": row.get("query_var"),
                "updates": updates,
                "previous": {k: tgt_meta.get(k, "") for k in updates},
            })

    alerts: list[dict[str, Any]] = []
    if repair_actions:
        alerts.append({
            "code": "jet_smart_filter_meta_mismatch",
            "severity": "high",
            "count": len(repair_actions),
        })

    return {
        "ok": not repair_actions,
        "expanded_scope_trids": sorted(scope_trids),
        "expanded_scope_filter_ids": sorted(set(expanded_filter_ids)),
        "repair_actions": repair_actions,
        "alerts": alerts,
    }


def _normalize_form_title(title: str) -> str:
    import re as _re
    return _re.sub(r"[^a-z0-9]+", " ", (title or "").lower()).strip()


def audit_and_plan_fluentform_widget_id_parity(
    source_forms: list[dict[str, Any]],
    target_forms: list[dict[str, Any]],
    target_templates: list[dict[str, Any]],
    *,
    target_template_ids: list[int] | None = None,
) -> dict[str, Any]:
    """Detect missing Fluent Form IDs inside Elementor fluent-form-widget settings.

    Maps each broken target form_list ID via normalized source->target form title
    and automatically expands checks to every WPML sibling sharing the same trid.
    Each form row expects: {id, title}.
    Each template row expects: {post_id, trid, language, elements: list}.
    """
    src_title_by_id = {str(f["id"]): _normalize_form_title(str(f.get("title") or "")) for f in source_forms}
    tgt_ids = {str(f["id"]) for f in target_forms}
    tgt_id_by_title: dict[str, str] = {}
    for f in target_forms:
        nt = _normalize_form_title(str(f.get("title") or ""))
        if nt and nt not in tgt_id_by_title:
            tgt_id_by_title[nt] = str(f["id"])

    scope_trids: set[int] = set()
    if target_template_ids is not None:
        id_set = {int(x) for x in target_template_ids}
        for t in target_templates:
            if int(t.get("post_id") or 0) in id_set and int(t.get("trid") or 0) > 0:
                scope_trids.add(int(t["trid"]))
    else:
        for t in target_templates:
            if int(t.get("trid") or 0) > 0:
                scope_trids.add(int(t["trid"]))

    def _collect_form_refs(els: list[dict[str, Any]], out: list[str]) -> None:
        for el in els or []:
            if not isinstance(el, dict):
                continue
            if el.get("widgetType") == "fluent-form-widget":
                fid = str((el.get("settings") or {}).get("form_list") or "")
                if fid:
                    out.append(fid)
            children = el.get("elements")
            if isinstance(children, list):
                _collect_form_refs(children, out)

    repair_actions: list[dict[str, Any]] = []
    unresolved_refs: list[dict[str, Any]] = []
    expanded_template_ids: list[int] = []
    for t in target_templates:
        trid = int(t.get("trid") or 0)
        if scope_trids and trid not in scope_trids:
            continue
        pid = int(t.get("post_id") or 0)
        expanded_template_ids.append(pid)
        refs: list[str] = []
        _collect_form_refs(t.get("elements") or [], refs)
        for fid in refs:
            if fid in tgt_ids:
                continue
            nt = src_title_by_id.get(fid, "")
            mapped = tgt_id_by_title.get(nt)
            if mapped:
                repair_actions.append({
                    "action": "remap_fluentform_widget_id",
                    "post_id": pid,
                    "trid": trid,
                    "language": t.get("language"),
                    "from_form_id": fid,
                    "to_form_id": mapped,
                    "matched_title": nt,
                })
            else:
                unresolved_refs.append({
                    "post_id": pid,
                    "trid": trid,
                    "language": t.get("language"),
                    "missing_form_id": fid,
                    "source_title": nt,
                })

    alerts: list[dict[str, Any]] = []
    if repair_actions:
        alerts.append({
            "code": "fluentform_widget_id_remapped",
            "severity": "high",
            "count": len(repair_actions),
        })
    if unresolved_refs:
        alerts.append({
            "code": "fluentform_widget_id_unresolved",
            "severity": "high",
            "count": len(unresolved_refs),
        })

    return {
        "ok": not (repair_actions or unresolved_refs),
        "expanded_scope_trids": sorted(scope_trids),
        "expanded_scope_template_ids": sorted(set(expanded_template_ids)),
        "repair_actions": repair_actions,
        "unresolved_refs": unresolved_refs,
        "alerts": alerts,
    }


def audit_and_plan_central_taxonomy_parent_trid_parity(
    source_terms: list[dict[str, Any]],
    target_terms: list[dict[str, Any]],
    *,
    taxonomy: str = "destinations",
    source_lang: str = "en",
    target_term_ids: list[int] | None = None,
) -> dict[str, Any]:
    """Compare target taxonomy parent links directly against Central source parent TRID.

    Unlike internal WPML-only checks, this catches cases where ALL translated
    siblings on a target share the same wrong parent (e.g. pointing to Egypt
    instead of Red Sea on Central). Automatically expands scope across all
    WPML siblings sharing the same trid.
    """
    src_by_id: dict[int, dict[str, Any]] = {int(r["term_id"]): r for r in source_terms if int(r.get("term_id") or 0) > 0}
    src_parent_trid_by_trid: dict[int, int] = {}
    src_parent_trid_by_slug: dict[str, int] = {}
    for r in source_terms:
        trid = int(r.get("trid") or 0)
        pid = int(r.get("parent") or 0)
        p_trid = int(src_by_id[pid]["trid"]) if pid in src_by_id and int(src_by_id[pid].get("trid") or 0) > 0 else 0
        lang = str(r.get("language") or "")
        if trid > 0 and (trid not in src_parent_trid_by_trid or lang == source_lang):
            src_parent_trid_by_trid[trid] = p_trid
        slug = str(r.get("slug") or "")
        if slug and lang == source_lang:
            src_parent_trid_by_slug[slug] = p_trid

    tgt_by_trid_lang: dict[tuple[int, str], dict[str, Any]] = {}
    for r in target_terms:
        trid = int(r.get("trid") or 0)
        lang = str(r.get("language") or "")
        if trid > 0 and lang:
            tgt_by_trid_lang[(trid, lang)] = r

    scope_trids: set[int] = set()
    if target_term_ids is not None:
        id_set = {int(x) for x in target_term_ids}
        for r in target_terms:
            if int(r.get("term_id") or 0) in id_set and int(r.get("trid") or 0) > 0:
                scope_trids.add(int(r["trid"]))

    repair_actions: list[dict[str, Any]] = []
    missing_parent_siblings: list[dict[str, Any]] = []
    for r in target_terms:
        trid = int(r.get("trid") or 0)
        lang = str(r.get("language") or "")
        if scope_trids and trid not in scope_trids:
            continue
        expected_p_trid = src_parent_trid_by_trid.get(trid)
        if expected_p_trid is None:
            expected_p_trid = src_parent_trid_by_slug.get(str(r.get("slug") or ""))
        if expected_p_trid is None:
            continue
        if expected_p_trid == 0:
            expected_parent_id = 0
        else:
            p_sib = tgt_by_trid_lang.get((expected_p_trid, lang))
            if not p_sib:
                missing_parent_siblings.append({
                    "term_id": int(r["term_id"]),
                    "trid": trid,
                    "language": lang,
                    "expected_parent_trid": expected_p_trid,
                })
                continue
            expected_parent_id = int(p_sib["term_id"])
        cur_parent = int(r.get("parent") or 0)
        if cur_parent != expected_parent_id:
            repair_actions.append({
                "action": "update_term_parent_to_match_central",
                "taxonomy": taxonomy,
                "term_id": int(r["term_id"]),
                "trid": trid,
                "language": lang,
                "slug": r.get("slug"),
                "current_parent": cur_parent,
                "expected_parent": expected_parent_id,
                "expected_parent_trid": expected_p_trid,
            })

    alerts: list[dict[str, Any]] = []
    if repair_actions:
        alerts.append({"code": "central_taxonomy_parent_trid_drift", "severity": "high", "count": len(repair_actions)})
    if missing_parent_siblings:
        alerts.append({"code": "central_taxonomy_missing_parent_sibling", "severity": "high", "count": len(missing_parent_siblings)})

    return {
        "ok": not (repair_actions or missing_parent_siblings),
        "taxonomy": taxonomy,
        "expanded_scope_trids": sorted(scope_trids),
        "repair_actions": repair_actions,
        "missing_parent_siblings": missing_parent_siblings,
        "alerts": alerts,
    }


def expand_scope_to_wpml_siblings(
    rows: list[dict[str, Any]],
    target_ids: list[int] | set[int] | None,
    *,
    id_key: str = "post_id",
    trid_key: str = "trid",
) -> dict[str, Any]:
    """Expand any targeted ID list to all rows sharing the same WPML trid.

    Prevents partial fixes that update only the English/source-locale item
    while leaving translated siblings out of sync.
    """
    if target_ids is None:
        all_ids = sorted({int(r[id_key]) for r in rows if int(r.get(id_key) or 0) > 0})
        all_trids = sorted({int(r[trid_key]) for r in rows if int(r.get(trid_key) or 0) > 0})
        return {"expanded_trids": all_trids, "expanded_ids": all_ids, "rows": list(rows)}

    id_set = {int(x) for x in target_ids}
    seed_trids = {
        int(r[trid_key])
        for r in rows
        if int(r.get(id_key) or 0) in id_set and int(r.get(trid_key) or 0) > 0
    }
    expanded_rows = [
        r for r in rows
        if int(r.get(id_key) or 0) in id_set
        or (seed_trids and int(r.get(trid_key) or 0) in seed_trids)
    ]
    expanded_ids = sorted({int(r[id_key]) for r in expanded_rows if int(r.get(id_key) or 0) > 0})
    return {
        "expanded_trids": sorted(seed_trids),
        "expanded_ids": expanded_ids,
        "rows": expanded_rows,
    }


def build_post_apply_invalidation_plan(
    *,
    taxonomies: list[str] | tuple[str, ...] = (),
    elementor_post_ids: list[int] | tuple[int, ...] = (),
    page_urls: list[str] | tuple[str, ...] = (),
    clear_elementor_css: bool = False,
    purge_litespeed: bool = True,
) -> dict[str, Any]:
    """Build a standardized post-apply cache/CSS/hierarchy invalidation contract.

    Covers the real stale-cache failure modes observed in production:
    1) WP taxonomy hierarchy option cache (`{taxonomy}_children`).
    2) Elementor per-post `_elementor_css` meta & global CSS file cache.
    3) LiteSpeed on-disk/server cache (CLI purge + HTTP PURGE + live bare-URL check).
    """
    steps: list[dict[str, Any]] = []
    for tax in sorted({str(t).strip() for t in taxonomies if str(t).strip()}):
        steps.append({
            "kind": "taxonomy_hierarchy_cache",
            "taxonomy": tax,
            "actions": [f"delete_option('{tax}_children')", f"clean_term_cache(ids, '{tax}')", f"_get_term_hierarchy('{tax}')"],
        })
    el_ids = sorted({int(x) for x in elementor_post_ids if int(x) > 0})
    if el_ids:
        steps.append({
            "kind": "elementor_post_css",
            "post_ids": el_ids,
            "actions": ["delete_post_meta(id, '_elementor_css')"],
        })
    if clear_elementor_css or el_ids:
        steps.append({
            "kind": "elementor_global_css_cache",
            "actions": ["Elementor\Plugin::$instance->files_manager->clear_cache()"],
        })
    if purge_litespeed:
        urls = sorted({str(u).strip() for u in page_urls if str(u).strip()})
        steps.append({
            "kind": "litespeed_cache_purge",
            "urls": urls,
            "actions": ["wp litespeed-purge all", "http_purge_urls", "verify_bare_url_cache_miss_or_fresh_dom"],
            "require_bare_url_readback": True,
        })
    return {
        "has_invalidation_steps": bool(steps),
        "taxonomies": sorted({str(t).strip() for t in taxonomies if str(t).strip()}),
        "elementor_post_ids": el_ids,
        "page_urls": sorted({str(u).strip() for u in page_urls if str(u).strip()}),
        "steps": steps,
    }


def audit_reconciliation_family_contract_gaps(
    guard_descriptors: list[dict[str, Any]],
) -> dict[str, Any]:
    """Audit guard families for the 3 systemic blind spots found across incidents.

    Descriptor keys: {name, checks_central_source: bool, expands_wpml_trid: bool,
    emits_invalidation_plan: bool, mutates_or_plans_wp_state: bool}.
    """
    missing_central_source: list[str] = []
    missing_wpml_expansion: list[str] = []
    missing_invalidation: list[str] = []
    for d in guard_descriptors:
        name = str(d.get("name") or "")
        if not name:
            continue
        if not d.get("checks_central_source", False):
            missing_central_source.append(name)
        if not d.get("expands_wpml_trid", False):
            missing_wpml_expansion.append(name)
        if d.get("mutates_or_plans_wp_state", False) and not d.get("emits_invalidation_plan", False):
            missing_invalidation.append(name)
    return {
        "ok": not (missing_central_source or missing_wpml_expansion or missing_invalidation),
        "missing_central_source": sorted(missing_central_source),
        "missing_wpml_expansion": sorted(missing_wpml_expansion),
        "missing_invalidation": sorted(missing_invalidation),
    }


EPHEMERAL_TRANSFER_META_KEYS = (
    "_edit_lock",
    "_edit_last",
    "_elementor_css",
    "_elementor_element_cache",
    "_wp_old_slug",
    "_wp_old_date",
)


def plan_missing_dependency_insert_and_relink(
    dependency_kind: str,
    missing_source_id: str | int,
    central_registry: dict[str, dict[str, Any]],
    target_registry: dict[str, dict[str, Any]],
    consumers: list[dict[str, Any]],
    *,
    target_consumer_ids: list[int] | None = None,
) -> dict[str, Any]:
    """Default Graph flow: insert missing dependency from Central, then re-link all WPML consumers.

    - If the dependency exists on target (by normalized title/slug/trid), plan `relink_existing`.
    - Else if it exists on Central, plan `insert_from_central_then_relink`.
    - Else (missing even on Central, e.g. Fluent Form #9), fail closed as `missing_in_central_source`
      rather than silently substituting an unrelated item.
    """
    src_key = str(missing_source_id)
    expanded = expand_scope_to_wpml_siblings(consumers, target_consumer_ids, id_key="post_id")
    scoped_consumers = expanded["rows"]

    src_item = central_registry.get(src_key)
    if not src_item:
        return {
            "ok": False,
            "status": "missing_in_central_source",
            "dependency_kind": dependency_kind,
            "missing_source_id": src_key,
            "expanded_consumer_ids": expanded["expanded_ids"],
            "expanded_consumer_trids": expanded["expanded_trids"],
            "plan": [],
            "alerts": [{
                "code": f"{dependency_kind}_missing_in_central_source",
                "severity": "high",
                "missing_source_id": src_key,
            }],
        }

    src_norm = _normalize_form_title(str(src_item.get("title") or src_item.get("slug") or ""))
    matched_target_id: str | None = None
    for tid, titem in target_registry.items():
        t_norm = _normalize_form_title(str(titem.get("title") or titem.get("slug") or ""))
        if src_norm and t_norm == src_norm:
            matched_target_id = str(tid)
            break

    plan: list[dict[str, Any]] = []
    if matched_target_id:
        status = "relink_existing"
        for c in scoped_consumers:
            plan.append({
                "action": "relink_dependency",
                "dependency_kind": dependency_kind,
                "consumer_post_id": int(c["post_id"]),
                "consumer_trid": int(c.get("trid") or 0),
                "from_id": src_key,
                "to_id": matched_target_id,
            })
    else:
        status = "insert_from_central_then_relink"
        plan.append({
            "action": "insert_from_central",
            "dependency_kind": dependency_kind,
            "source_id": src_key,
            "title": src_item.get("title"),
            "slug": src_item.get("slug"),
        })
        for c in scoped_consumers:
            plan.append({
                "action": "relink_dependency_after_insert",
                "dependency_kind": dependency_kind,
                "consumer_post_id": int(c["post_id"]),
                "consumer_trid": int(c.get("trid") or 0),
                "from_id": src_key,
                "to_id": f"$inserted:{dependency_kind}:{src_key}",
            })

    invalidation = build_post_apply_invalidation_plan(
        elementor_post_ids=expanded["expanded_ids"],
        clear_elementor_css=True,
        purge_litespeed=True,
    )
    return {
        "ok": True,
        "status": status,
        "dependency_kind": dependency_kind,
        "missing_source_id": src_key,
        "matched_target_id": matched_target_id,
        "expanded_consumer_ids": expanded["expanded_ids"],
        "expanded_consumer_trids": expanded["expanded_trids"],
        "plan": plan,
        "invalidation_plan": invalidation,
        "alerts": [],
    }


def audit_and_plan_transferred_entity_meta_parity(
    source_entities: list[dict[str, Any]],
    target_entities: list[dict[str, Any]],
    *,
    entity_type: str = "generic",
    ignore_meta_keys: tuple[str, ...] = EPHEMERAL_TRANSFER_META_KEYS,
    target_entity_ids: list[int] | None = None,
) -> dict[str, Any]:
    """Compare all non-ephemeral meta/settings fields of transferred entities across WPML siblings.

    Each entity row expects: {post_id, trid, language, meta: {key: value}}.
    Automatically expands scope to all WPML siblings sharing the same trid and attaches
    a standardized post-apply invalidation plan.
    """
    ignore = set(ignore_meta_keys)
    src_by_trid: dict[int, dict[str, Any]] = {}
    for row in source_entities:
        trid = int(row.get("trid") or 0)
        if trid > 0 and (trid not in src_by_trid or row.get("language") == "en"):
            src_by_trid[trid] = row

    expanded = expand_scope_to_wpml_siblings(target_entities, target_entity_ids, id_key="post_id")
    repair_actions: list[dict[str, Any]] = []
    affected_ids: list[int] = []
    for row in expanded["rows"]:
        trid = int(row.get("trid") or 0)
        src = src_by_trid.get(trid)
        if not src:
            continue
        src_meta = src.get("meta") or {}
        tgt_meta = row.get("meta") or {}
        updates: dict[str, Any] = {}
        previous: dict[str, Any] = {}
        for k, sv in src_meta.items():
            if k in ignore:
                continue
            tv = tgt_meta.get(k)
            if k not in tgt_meta or str(tv) != str(sv):
                updates[k] = sv
                previous[k] = tv
        if updates:
            pid = int(row["post_id"])
            affected_ids.append(pid)
            repair_actions.append({
                "action": "sync_entity_meta_from_central",
                "entity_type": entity_type,
                "post_id": pid,
                "trid": trid,
                "language": row.get("language"),
                "updates": updates,
                "previous": previous,
            })

    invalidation = build_post_apply_invalidation_plan(
        elementor_post_ids=affected_ids if entity_type in ("elementor_library", "post", "page") else (),
        clear_elementor_css=bool(affected_ids and entity_type in ("elementor_library", "post", "page")),
        purge_litespeed=bool(affected_ids),
    )
    alerts = [{
        "code": "transferred_entity_meta_drift",
        "entity_type": entity_type,
        "severity": "high",
        "count": len(repair_actions),
    }] if repair_actions else []

    return {
        "ok": not repair_actions,
        "entity_type": entity_type,
        "expanded_scope_trids": expanded["expanded_trids"],
        "expanded_scope_entity_ids": expanded["expanded_ids"],
        "repair_actions": repair_actions,
        "invalidation_plan": invalidation,
        "alerts": alerts,
    }


PRICING_POLICY_REQUIRED_OPTIONS: tuple[str, ...] = (
    "commerce_company_policy_registry_v1",
    "mad4b_cost_source_registry_v1",
    "mad4b_dynamic_dimension_markup_v1",
    "mad4b_tour_cost_composition_v1",
    "mad4b_sheet_sync_config_v1",
    "mad4b_tour_card_price_source_fingerprint_v1",
)

SITE_SCOPED_POLICY_OPTIONS: frozenset[str] = frozenset({
    "commerce_company_policy_registry_v1",
    "mad4b_sheet_sync_config_v1",
    "mad4b_tour_card_price_source_fingerprint_v1",
})


def _parse_numeric_price(value: Any) -> float | None:
    if value is None or isinstance(value, bool):
        return None
    raw = str(value).strip().replace(",", "")
    if not raw:
        return None
    try:
        return float(raw)
    except ValueError:
        return None


def _is_positive_price(value: Any) -> bool:
    num = _parse_numeric_price(value)
    return num is not None and num > 0.0


def _is_dirty_price_format(value: Any) -> bool:
    if value is None or isinstance(value, bool):
        return False
    raw = str(value).strip()
    if not raw:
        return False
    return _parse_numeric_price(raw) is None and any(ch.isdigit() for ch in raw)


def audit_and_plan_pricing_policy_options_parity(
    source_options: dict[str, Any],
    target_options: dict[str, Any],
    *,
    required_options: tuple[str, ...] = PRICING_POLICY_REQUIRED_OPTIONS,
    site_scoped_options: frozenset[str] = SITE_SCOPED_POLICY_OPTIONS,
    source_code_hashes: dict[str, str] | None = None,
    target_code_hashes: dict[str, str] | None = None,
) -> dict[str, Any]:
    """Compare pricing/policy wp_options AND optional PHP code hashes between Central and target.

    Detects:
      - missing_pricing_policy_option (present on Central, missing/empty on target)
      - partial_pricing_policy_registry (fewer entries in dict option vs Central)
      - unverified_cost_source_role (entry with role == 'unverified_cost_reference')
      - pricing_policy_value_drift (non-site-scoped option value differs from Central)
      - missing_pricing_code_file / pricing_code_sha_drift (when code hashes provided)
    """
    src = source_options or {}
    tgt = target_options or {}
    keys = list(dict.fromkeys(list(required_options) + [
        k for k in src.keys()
        if str(k).startswith("etg-dynamic-pricing-controls_shared_price_source_")
    ]))
    gaps: list[dict[str, Any]] = []
    repair_actions: list[dict[str, Any]] = []

    for key in keys:
        if key not in src or src.get(key) in (None, "", "__MISSING__"):
            continue
        sv = src.get(key)
        tv = tgt.get(key, "__MISSING__")
        site_scoped = key in site_scoped_options
        if tv in (None, "", "__MISSING__"):
            gaps.append({
                "code": "missing_pricing_policy_option",
                "option_name": key,
                "severity": "high",
                "requires_site_scoping": site_scoped,
            })
            repair_actions.append({
                "action": "review_and_provision_option" if site_scoped else "sync_option_from_central",
                "option_name": key,
                "requires_site_scoping": site_scoped,
                "source_present": True,
            })
            continue
        if isinstance(sv, dict) and isinstance(tv, dict):
            missing_entries = sorted(set(sv.keys()) - set(tv.keys()))
            if missing_entries:
                gaps.append({
                    "code": "partial_pricing_policy_registry",
                    "option_name": key,
                    "severity": "medium",
                    "source_count": len(sv),
                    "target_count": len(tv),
                    "missing_keys": missing_entries,
                    "requires_site_scoping": site_scoped,
                })
                repair_actions.append({
                    "action": "merge_missing_registry_entries",
                    "option_name": key,
                    "missing_keys": missing_entries,
                    "requires_site_scoping": site_scoped,
                })
            if key == "mad4b_cost_source_registry_v1":
                unverified = sorted(
                    ek for ek, ev in tv.items()
                    if isinstance(ev, dict) and str(ev.get("role") or "") == "unverified_cost_reference"
                )
                if unverified:
                    gaps.append({
                        "code": "unverified_cost_source_role",
                        "option_name": key,
                        "severity": "high",
                        "unverified_keys": unverified,
                        "requires_site_scoping": True,
                    })
            elif not site_scoped and sv != tv:
                gaps.append({
                    "code": "pricing_policy_value_drift",
                    "option_name": key,
                    "severity": "medium",
                    "requires_site_scoping": False,
                })
                repair_actions.append({
                    "action": "review_and_sync_option_drift",
                    "option_name": key,
                    "requires_site_scoping": False,
                })
        elif not site_scoped and str(sv) != str(tv):
            gaps.append({
                "code": "pricing_policy_value_drift",
                "option_name": key,
                "severity": "medium",
                "requires_site_scoping": False,
            })
            repair_actions.append({
                "action": "review_and_sync_option_drift",
                "option_name": key,
                "requires_site_scoping": False,
            })

    code_gaps: list[dict[str, Any]] = []
    if source_code_hashes is not None and target_code_hashes is not None:
        for rel_path, s_sha in sorted(source_code_hashes.items()):
            t_sha = target_code_hashes.get(rel_path)
            if not t_sha:
                code_gaps.append({
                    "code": "missing_pricing_code_file",
                    "path": rel_path,
                    "severity": "high",
                    "source_sha": s_sha,
                })
                repair_actions.append({
                    "action": "sync_pricing_code_file_from_central",
                    "path": rel_path,
                    "source_sha": s_sha,
                })
            elif t_sha != s_sha:
                code_gaps.append({
                    "code": "pricing_code_sha_drift",
                    "path": rel_path,
                    "severity": "high",
                    "source_sha": s_sha,
                    "target_sha": t_sha,
                })
                repair_actions.append({
                    "action": "review_pricing_code_sha_drift",
                    "path": rel_path,
                    "source_sha": s_sha,
                    "target_sha": t_sha,
                })
        gaps.extend(code_gaps)

    return {
        "ok": not gaps,
        "checked_options": len(keys),
        "gaps_count": len(gaps),
        "gaps": gaps,
        "code_gaps": code_gaps,
        "repair_actions": repair_actions,
    }


def audit_and_plan_tour_pricing_fallback_reconciliation(
    tours: list[dict[str, Any]],
    *,
    default_lang: str = "en",
    allowed_currencies: frozenset[str] = ISO_4217_TOUR_CURRENCIES,
    metadata_write_guards_active: bool = False,
    sync_diverged_siblings: bool = True,
) -> dict[str, Any]:
    """Audit & plan per-post pricing fallback meta repair across all WPML siblings.

    Covers:
      - Missing tour_base_currency / tour_price_unit / start_price backfill
      - Dirty price format detection (e.g. "$70" / "70 USD")
      - WPML sibling divergence on start_price / currency / unit vs canonical lang
      - Orphan posts with trid <= 0 (cannot propagate from canonical sibling)
      - Invalid ISO-4217 currencies and tour_cost_sync_status == 'error'
      - Post-meta cache invalidation hint for direct DB writes
    """
    canonical_by_trid: dict[int, dict[str, Any]] = {}
    for row in tours or []:
        if str(row.get("status") or "publish") != "publish":
            continue
        trid = int(row.get("trid") or 0)
        if trid <= 0:
            continue
        lang = str(row.get("language") or "").strip().lower()
        if trid not in canonical_by_trid or lang == default_lang.lower():
            canonical_by_trid[trid] = row

    repair_actions: list[dict[str, Any]] = []
    unresolved_posts: list[dict[str, Any]] = []
    alerts: list[dict[str, Any]] = []
    sync_error_ids: list[int] = []
    invalid_currency_ids: list[int] = []
    orphan_trid_ids: list[int] = []
    diverged_sibling_ids: list[int] = []
    dirty_format_ids: list[int] = []
    affected_ids: list[int] = []
    total_publish = 0

    for row in tours or []:
        if str(row.get("status") or "publish") != "publish":
            continue
        total_publish += 1
        pid = int(row["post_id"])
        trid = int(row.get("trid") or 0)
        lang = str(row.get("language") or "").strip().lower()
        meta = row.get("meta") or {}
        canon_row = canonical_by_trid.get(trid) or {}
        canon_meta = canon_row.get("meta") or {}
        is_canonical = trid > 0 and int(canon_row.get("post_id") or 0) == pid

        if trid <= 0:
            orphan_trid_ids.append(pid)

        sync_status = str(meta.get("tour_cost_sync_status") or "").strip().lower()
        if sync_status == "error":
            sync_error_ids.append(pid)

        updates: dict[str, Any] = {}
        previous: dict[str, Any] = {}
        missing_reasons: list[str] = []

        # 1. tour_base_currency
        cur = str(meta.get("tour_base_currency") or "").strip().upper()
        canon_cur = str(canon_meta.get("tour_base_currency") or canon_meta.get("tour_cost_currency") or "").strip().upper()
        if cur and cur not in allowed_currencies:
            invalid_currency_ids.append(pid)
            missing_reasons.append(f"invalid_tour_base_currency:{cur}")
        elif not cur:
            candidate_cur = ""
            for src_val in (
                meta.get("tour_cost_currency"),
                canon_meta.get("tour_base_currency"),
                canon_meta.get("tour_cost_currency"),
            ):
                c = str(src_val or "").strip().upper()
                if c and c in allowed_currencies:
                    candidate_cur = c
                    break
            if candidate_cur:
                updates["tour_base_currency"] = candidate_cur
                previous["tour_base_currency"] = meta.get("tour_base_currency")
            else:
                missing_reasons.append("missing_tour_base_currency")
        elif sync_diverged_siblings and not is_canonical and canon_cur and canon_cur in allowed_currencies and cur != canon_cur:
            diverged_sibling_ids.append(pid)
            updates["tour_base_currency"] = canon_cur
            previous["tour_base_currency"] = meta.get("tour_base_currency")

        # 2. tour_price_unit
        unit = str(meta.get("tour_price_unit") or "").strip()
        canon_unit = str(canon_meta.get("tour_price_unit") or canon_meta.get("tour_cost_basis") or "").strip()
        if not unit:
            candidate_unit = ""
            for src_val in (
                meta.get("tour_cost_basis"),
                canon_meta.get("tour_price_unit"),
                canon_meta.get("tour_cost_basis"),
            ):
                u = str(src_val or "").strip()
                if u:
                    candidate_unit = u
                    break
            if candidate_unit:
                updates["tour_price_unit"] = candidate_unit
                previous["tour_price_unit"] = meta.get("tour_price_unit")
            else:
                missing_reasons.append("missing_tour_price_unit")
        elif sync_diverged_siblings and not is_canonical and canon_unit and unit != canon_unit:
            if pid not in diverged_sibling_ids:
                diverged_sibling_ids.append(pid)
            updates["tour_price_unit"] = canon_unit
            previous["tour_price_unit"] = meta.get("tour_price_unit")

        # 3. start_price
        sp = meta.get("start_price")
        canon_sp = canon_meta.get("start_price")
        if _is_dirty_price_format(sp):
            dirty_format_ids.append(pid)
            missing_reasons.append(f"dirty_price_format:{str(sp).strip()}")
        elif not _is_positive_price(sp):
            if _is_positive_price(canon_sp):
                updates["start_price"] = str(canon_sp).strip()
                previous["start_price"] = sp
            else:
                missing_reasons.append("missing_start_price")
        elif sync_diverged_siblings and not is_canonical and _is_positive_price(canon_sp):
            sp_num = _parse_numeric_price(sp)
            canon_num = _parse_numeric_price(canon_sp)
            if sp_num is not None and canon_num is not None and abs(sp_num - canon_num) > 1e-6:
                if pid not in diverged_sibling_ids:
                    diverged_sibling_ids.append(pid)
                updates["start_price"] = str(canon_sp).strip()
                previous["start_price"] = sp

        if updates:
            affected_ids.append(pid)
            repair_actions.append({
                "action": "reconcile_tour_pricing_fallback_meta",
                "post_id": pid,
                "trid": trid,
                "language": lang,
                "updates": updates,
                "previous": previous,
                "write_strategy": "direct_wpdb_cas_with_cache_delete" if metadata_write_guards_active else "wp_meta_api_with_readback",
            })
        if missing_reasons:
            unresolved_posts.append({
                "post_id": pid,
                "trid": trid,
                "language": lang,
                "reasons": missing_reasons,
            })

    if repair_actions:
        alerts.append({
            "code": "tour_pricing_fallback_meta_missing_or_diverged",
            "severity": "high",
            "count": len(repair_actions),
        })
    if sync_error_ids:
        alerts.append({
            "code": "tour_cost_sync_error",
            "severity": "high",
            "count": len(sync_error_ids),
            "post_ids": sorted(sync_error_ids),
        })
    if invalid_currency_ids:
        alerts.append({
            "code": "invalid_tour_base_currency",
            "severity": "high",
            "count": len(invalid_currency_ids),
            "post_ids": sorted(invalid_currency_ids),
        })
    if orphan_trid_ids:
        alerts.append({
            "code": "missing_wpml_trid",
            "severity": "medium",
            "count": len(orphan_trid_ids),
            "post_ids": sorted(orphan_trid_ids),
        })
    if dirty_format_ids:
        alerts.append({
            "code": "dirty_price_format",
            "severity": "high",
            "count": len(dirty_format_ids),
            "post_ids": sorted(dirty_format_ids),
        })
    if diverged_sibling_ids:
        alerts.append({
            "code": "wpml_sibling_price_divergence",
            "severity": "high",
            "count": len(diverged_sibling_ids),
            "post_ids": sorted(diverged_sibling_ids),
        })

    invalidation = build_post_apply_invalidation_plan(
        elementor_post_ids=(),
        clear_elementor_css=False,
        purge_litespeed=bool(affected_ids),
    )
    if metadata_write_guards_active and affected_ids:
        invalidation["post_meta_cache_delete_ids"] = sorted(affected_ids)
        invalidation["steps"].append({
            "kind": "wp_cache_delete_post_meta",
            "post_ids": sorted(affected_ids),
            "actions": ["wp_cache_delete($post_id, 'post_meta')"],
        })

    ok = (
        not repair_actions
        and not unresolved_posts
        and not sync_error_ids
        and not invalid_currency_ids
        and not orphan_trid_ids
        and not dirty_format_ids
    )
    return {
        "ok": ok,
        "total_publish_posts": total_publish,
        "repair_actions_count": len(repair_actions),
        "repair_actions": repair_actions,
        "unresolved_posts": unresolved_posts,
        "sync_error_post_ids": sorted(sync_error_ids),
        "invalid_currency_post_ids": sorted(invalid_currency_ids),
        "orphan_trid_post_ids": sorted(orphan_trid_ids),
        "dirty_format_post_ids": sorted(dirty_format_ids),
        "diverged_sibling_post_ids": sorted(diverged_sibling_ids),
        "alerts": alerts,
        "invalidation_plan": invalidation,
    }


def audit_pricing_widget_consumer_parity(
    templates: list[dict[str, Any]],
    *,
    default_lang: str = "en",
) -> dict[str, Any]:
    """Audit Elementor/JetEngine listing widgets that display tour prices across WPML siblings.

    Each template expects: {post_id, trid, language, elements}.
    Flags:
      - raw_start_price_consumer: jet-listing-dynamic-field directly reading start_price
      - sibling_dynamic_field_drift: inconsistent dynamic_field_post_meta across WPML siblings
    """
    findings: list[dict[str, Any]] = []
    by_trid: dict[int, list[dict[str, Any]]] = {}

    for tpl in templates or []:
        pid = int(tpl["post_id"])
        trid = int(tpl.get("trid") or 0)
        lang = str(tpl.get("language") or "").strip().lower()
        widgets_meta: dict[str, str] = {}
        for node in _iter_nodes(tpl.get("elements")):
            if str(node.get("widgetType") or "") != "jet-listing-dynamic-field":
                continue
            settings = node.get("settings") or {}
            wid = str(node.get("id") or "")
            mk = str(settings.get("dynamic_field_post_meta") or "").strip()
            widgets_meta[wid] = mk
            if mk == "start_price":
                findings.append({
                    "code": "raw_start_price_consumer",
                    "post_id": pid,
                    "trid": trid,
                    "language": lang,
                    "widget_id": wid,
                    "meta_key": mk,
                    "severity": "high",
                })
        if trid > 0:
            by_trid.setdefault(trid, []).append({
                "post_id": pid,
                "language": lang,
                "widgets_meta": widgets_meta,
            })

    for trid, siblings in by_trid.items():
        all_wids: set[str] = set()
        for s in siblings:
            all_wids.update(s["widgets_meta"].keys())
        for wid in sorted(all_wids):
            vals = {s["language"]: s["widgets_meta"].get(wid, "") for s in siblings if wid in s["widgets_meta"]}
            if len(set(vals.values())) > 1:
                findings.append({
                    "code": "sibling_dynamic_field_drift",
                    "trid": trid,
                    "widget_id": wid,
                    "values_by_lang": vals,
                    "severity": "high",
                })

    return {
        "ok": not findings,
        "findings_count": len(findings),
        "findings": findings,
    }


def audit_and_plan_nested_listing_wpml_relink(
    consumer_templates: list[dict[str, Any]],
    listing_trid_map: dict[int, dict[str, int]],
    *,
    default_lang: str = "en",
) -> dict[str, Any]:
    """Audit nested jet-listing-grid widgets inside WPML-translated templates and plan self-healing relinks.

    consumer_templates: [{post_id, trid, language, elements}]
    listing_trid_map:   {listing_trid: {lang: listing_post_id}}

    Detects:
      - nested_listing_missing_locale: target language has no translated listing post in that trid
        -> plans clone_and_link_listing_translation + rebind_nested_listing_id
      - nested_listing_cross_lang_ref: target language already has a translated listing post in that trid,
        but the widget still points to another language's listing ID (e.g. EN)
        -> plans rebind_nested_listing_id
    """
    id_to_trid_lang: dict[int, tuple[int, str]] = {}
    for ltrid, by_lang in (listing_trid_map or {}).items():
        for lang, lid in (by_lang or {}).items():
            id_to_trid_lang[int(lid)] = (int(ltrid), str(lang).strip().lower())

    findings: list[dict[str, Any]] = []
    repair_actions: list[dict[str, Any]] = []
    affected_consumer_ids: set[int] = set()

    for tpl in consumer_templates or []:
        cid = int(tpl["post_id"])
        clang = str(tpl.get("language") or "").strip().lower()
        if not clang:
            continue
        for node in _iter_nodes(tpl.get("elements")):
            if str(node.get("widgetType") or "") != "jet-listing-grid":
                continue
            settings = node.get("settings") or {}
            raw_lid = settings.get("lisitng_id") or settings.get("listing_id") or ""
            try:
                lid = int(str(raw_lid).strip())
            except (TypeError, ValueError):
                continue
            if lid not in id_to_trid_lang:
                continue
            ltrid, llang = id_to_trid_lang[lid]
            if llang == clang:
                continue
            siblings = listing_trid_map.get(ltrid) or {}
            wid = str(node.get("id") or "")
            affected_consumer_ids.add(cid)
            if clang in siblings:
                target_lid = int(siblings[clang])
                findings.append({
                    "code": "nested_listing_cross_lang_ref",
                    "consumer_post_id": cid,
                    "language": clang,
                    "widget_id": wid,
                    "listing_trid": ltrid,
                    "current_listing_id": lid,
                    "current_listing_lang": llang,
                    "expected_listing_id": target_lid,
                    "severity": "high",
                })
                repair_actions.append({
                    "action": "rebind_nested_listing_id",
                    "consumer_post_id": cid,
                    "widget_id": wid,
                    "language": clang,
                    "from_listing_id": lid,
                    "to_listing_id": target_lid,
                })
            else:
                src_lid = int(siblings.get(default_lang.lower()) or lid)
                findings.append({
                    "code": "nested_listing_missing_locale",
                    "consumer_post_id": cid,
                    "language": clang,
                    "widget_id": wid,
                    "listing_trid": ltrid,
                    "source_listing_id": src_lid,
                    "current_listing_id": lid,
                    "severity": "high",
                })
                repair_actions.append({
                    "action": "clone_and_rebind_nested_listing",
                    "consumer_post_id": cid,
                    "widget_id": wid,
                    "language": clang,
                    "listing_trid": ltrid,
                    "source_listing_id": src_lid,
                })

    invalidation = build_post_apply_invalidation_plan(
        elementor_post_ids=sorted(affected_consumer_ids),
        clear_elementor_css=bool(affected_consumer_ids),
        purge_litespeed=bool(affected_consumer_ids),
    )

    return {
        "ok": not findings,
        "findings_count": len(findings),
        "findings": findings,
        "repair_actions": repair_actions,
        "invalidation_plan": invalidation,
    }


def audit_live_nested_listing_dom_closure(
    html: str,
    *,
    expected_lang_listing_ids: set[int] | None = None,
    forbidden_listing_ids: set[int] | None = None,
    widget_element_id: str | None = None,
) -> dict[str, Any]:
    """Verify final rendered DOM for nested JetEngine listing grids (no unclosed lazy-load spinners, loader blocks, or wrong-lang IDs)."""
    import re
    text = html or ""
    blocks: list[str] = []
    if widget_element_id:
        marker = f'id="{widget_element_id}"'
        pos = 0
        while True:
            idx = text.find(marker, pos)
            if idx == -1:
                break
            next_idx = text.find(marker, idx + len(marker))
            end = min(next_idx if next_idx != -1 else len(text), idx + 2500)
            blocks.append(text[idx:end])
            pos = idx + len(marker)
        scope_html = "\n".join(blocks)
    else:
        scope_html = text

    lazy_spinners = len(re.findall(r"jet-listing-grid--lazy-load", scope_html))
    loader_elements = len(re.findall(r"jet-listing-grid__loader", scope_html))
    loader_blocks = sum(1 for b in blocks if "jet-listing-grid__loader" in b) if blocks else 0
    eager_ok_blocks = len(blocks) - loader_blocks if blocks else 0
    rendered_ids = [int(x) for x in re.findall(r'(?:data-listing-id="|jet-listing-grid--)(\d+)', scope_html)]
    wrong_lang_ids = sorted(set(rendered_ids) & set(forbidden_listing_ids or ()))
    expected_hits = sorted(set(rendered_ids) & set(expected_lang_listing_ids or ()))

    issues: list[dict[str, Any]] = []
    if lazy_spinners > 0:
        issues.append({
            "code": "unresolved_lazy_load_listing_spinner",
            "count": lazy_spinners,
            "severity": "medium",
        })
    if loader_elements > 0:
        issues.append({
            "code": "nested_listing_collapsed_to_loader",
            "loader_element_count": loader_elements,
            "loader_block_count": loader_blocks,
            "widget_element_id": widget_element_id or "",
            "severity": "high",
        })
    if wrong_lang_ids:
        issues.append({
            "code": "wrong_language_listing_in_dom",
            "listing_ids": wrong_lang_ids,
            "severity": "high",
        })
    if expected_lang_listing_ids and not expected_hits and lazy_spinners == 0 and loader_elements == 0:
        issues.append({
            "code": "expected_listing_missing_from_dom",
            "expected_ids": sorted(expected_lang_listing_ids),
            "severity": "high",
        })

    return {
        "ok": not issues,
        "widget_block_count": len(blocks),
        "eager_ok_block_count": eager_ok_blocks,
        "loader_block_count": loader_blocks,
        "loader_element_count": loader_elements,
        "lazy_load_spinner_count": lazy_spinners,
        "rendered_listing_ids": sorted(set(rendered_ids)),
        "expected_hits": expected_hits,
        "wrong_lang_ids": wrong_lang_ids,
        "issues": issues,
    }


def audit_live_wpml_language_switcher_integrity(
    html: str,
    *,
    current_lang: str,
    default_lang: str = "en",
) -> dict[str, Any]:
    """Verify WPML language switcher links do not leak the current language prefix onto default_lang or diverge from hreflang."""
    import re
    from urllib.parse import urlsplit, urlunsplit

    def _norm(url: str) -> str:
        p = urlsplit(url.strip())
        return urlunsplit((p.scheme.lower(), p.netloc.lower(), p.path, "", ""))

    text = html or ""
    cur = (current_lang or "").strip().lower()
    dflt = (default_lang or "en").strip().lower()

    hreflangs: dict[str, str] = {}
    for lang, href in re.findall(r'<link[^>]+rel="alternate"[^>]+hreflang="([a-zA-Z-]+)"[^>]+href="([^"]+)"', text):
        hreflangs[lang.lower()] = _norm(href)

    switcher_links: dict[str, list[str]] = {}
    for lang, href in re.findall(r'wpml-ls-item-([a-z]{2})\b[^>]*>\s*<a[^>]+href="([^"]+)"', text, flags=re.S):
        if href.strip() == "#":
            continue
        switcher_links.setdefault(lang.lower(), []).append(_norm(href))

    issues: list[dict[str, Any]] = []
    if cur and cur != dflt and switcher_links:
        dflt_urls = switcher_links.get(dflt, [])
        if not dflt_urls:
            issues.append({
                "code": "wpml_ls_missing_default_language_link",
                "current_lang": cur,
                "default_lang": dflt,
                "severity": "medium",
            })
        for u in dflt_urls:
            path = urlsplit(u).path
            if path == f"/{cur}" or path.startswith(f"/{cur}/"):
                issues.append({
                    "code": "wpml_ls_default_lang_prefix_leak",
                    "current_lang": cur,
                    "default_lang": dflt,
                    "bad_url": u,
                    "severity": "high",
                })
        for lang, urls in sorted(switcher_links.items()):
            expected = hreflangs.get(lang)
            if not expected:
                continue
            for u in set(urls):
                if u != expected:
                    issues.append({
                        "code": "wpml_ls_switcher_hreflang_mismatch",
                        "lang": lang,
                        "switcher_url": u,
                        "hreflang_url": expected,
                        "severity": "high",
                    })

    return {
        "ok": not issues,
        "current_lang": cur,
        "default_lang": dflt,
        "switcher_links": {k: sorted(set(v)) for k, v in switcher_links.items()},
        "hreflang_links": hreflangs,
        "issues": issues,
    }


INTERACTIVE_PRICING_PARITY_FILES: tuple[str, ...] = (
    "mad4b-commerce/legacy-mu-tree/shared-product-core/pricing/price-presenter.php",
    "mad4b-commerce/legacy-mu-tree/shared-product-core/assets/presentation-selection-state-v1.js",
    "mad4b-commerce/legacy-mu-tree/shared-product-core/assets/presentation-fluent-quote-v1.js",
    "mad4b-commerce/legacy-mu-tree/shared-product-core/adapters/rate-selection-actions.php",
    "mad4b-platform/legacy-mu-tree/assets/mad4b-source-rate-actions-20261106.js",
)


def audit_interactive_pricing_asset_parity(
    central_shas: dict[str, str],
    target_shas: dict[str, str],
    *,
    required_files: tuple[str, ...] = INTERACTIVE_PRICING_PARITY_FILES,
) -> dict[str, Any]:
    """Detect SHA-256 drift or missing files across interactive pricing/selection assets."""
    drifted: list[dict[str, str]] = []
    missing: list[str] = []
    for rel in required_files:
        c_sha = str(central_shas.get(rel) or "").strip().lower()
        t_sha = str(target_shas.get(rel) or "").strip().lower()
        if not t_sha:
            missing.append(rel)
        elif c_sha and t_sha != c_sha:
            drifted.append({"file": rel, "central_sha256": c_sha, "target_sha256": t_sha})
    issues: list[dict[str, Any]] = []
    if missing:
        issues.append({"code": "interactive_pricing_asset_missing", "files": missing, "severity": "high"})
    if drifted:
        issues.append({"code": "interactive_pricing_asset_drift", "files": drifted, "severity": "high"})
    return {"ok": not issues, "checked_count": len(required_files), "missing": missing, "drifted": drifted, "issues": issues}


def audit_localized_tour_origin_address_parity(
    rows: list[dict[str, Any]],
    wpml_custom_fields_translation: dict[str, Any] | None = None,
) -> dict[str, Any]:
    """Flag English tour_origin_address leaks on non-EN tours, duplicate placeholders (EGYPT, EGYPT), and WPML copy-mode drift."""
    import re
    en_markers = ("cairo, egypt", "giza, egypt", "hurghada, egypt", "luxor, egypt", "aswan, egypt", "marsa alam, egypt", "philae temple")
    unlocalized: list[dict[str, Any]] = []
    placeholders: list[dict[str, Any]] = []
    for r in rows or []:
        lang = str(r.get("language_code") or "").strip().lower()
        val = str(r.get("meta_value") or "").strip()
        if not val:
            continue
        low = val.lower()
        if re.fullmatch(r"([a-z\s]+),\s*\1", low):
            placeholders.append({"post_id": r.get("post_id"), "language_code": lang, "meta_value": val})
        elif lang and lang != "en" and low in en_markers:
            unlocalized.append({"post_id": r.get("post_id"), "language_code": lang, "meta_value": val})
    mode = None
    if isinstance(wpml_custom_fields_translation, dict):
        raw_mode = wpml_custom_fields_translation.get("tour_origin_address")
        mode = None if raw_mode is None else str(raw_mode)
    issues: list[dict[str, Any]] = []
    if placeholders:
        issues.append({"code": "tour_origin_address_placeholder", "count": len(placeholders), "severity": "medium"})
    if unlocalized:
        issues.append({"code": "tour_origin_address_unlocalized", "count": len(unlocalized), "severity": "high"})
    if wpml_custom_fields_translation is not None and mode != "2":
        issues.append({"code": "wpml_tour_origin_address_mode_drift", "current_mode": mode, "expected_mode": "2", "severity": "high"})
    return {
        "ok": not issues,
        "wpml_mode": mode,
        "placeholder_count": len(placeholders),
        "unlocalized_count": len(unlocalized),
        "placeholders": placeholders[:20],
        "unlocalized": unlocalized[:20],
        "issues": issues,
    }


def audit_extra_tour_listing_interactivity(
    elementor_data: str,
    *,
    listing_id: int | None = None,
    has_optional_extras: bool = True,
) -> dict[str, Any]:
    """Verify Extra Tour listing templates contain interactive selection action hooks and price tags."""
    import re
    text = elementor_data or ""
    action_hits = len(re.findall(r"extra_select|rate_select|shared-extra|data-extra|optional_tour|add_extra", text, flags=re.I))
    price_hits = len(re.findall(r"start_price|pricing_price|tour_price|extra_tour_price", text, flags=re.I))
    issues: list[dict[str, Any]] = []
    if has_optional_extras and action_hits == 0:
        issues.append({"code": "extra_listing_missing_interactive_action", "listing_id": listing_id, "severity": "high"})
    if price_hits == 0:
        issues.append({"code": "extra_listing_missing_price_tag", "listing_id": listing_id, "severity": "medium"})
    return {"ok": not issues, "listing_id": listing_id, "action_hits": action_hits, "price_hits": price_hits, "issues": issues}


def audit_live_tour_single_interactive_assets(
    html: str,
    *,
    has_optional_extras: bool = False,
    language_code: str = "",
    require_extra_style_css: bool = False,
    check_price_widget_output: bool = True,
) -> dict[str, Any]:
    """Verify live single-tour HTML loads required interactive JS/CSS and renders non-empty price widgets."""
    import re
    text = html or ""
    has_sel = ("presentation-selection-state" in text) or ("extra-selection-ui" in text)
    has_quote = "presentation-fluent-quote" in text
    has_rate_ui = "mad4b-source-rate-actions" in text
    has_extra_css = ("mad4b-extra-form6/style.css" in text) or ("mad4b-extra-form6-style" in text) or ("mad4b-extra-form6-bridge-js" in text)
    shared_actions_count = len(re.findall(r"\bshared-extra-actions\b", text))
    has_carousel_wrapper = "shared-extra-feature-carousel" in text

    empty_price_widget_ids: list[str] = []
    if check_price_widget_output:
        for m in re.finditer(
            r'<div[^>]*class="[^"]*\betg-price-migrated\b[^"]*"[^>]*data-id="([^"]+)"[^>]*>\s*<div\s+class="elementor-shortcode">\s*</div>',
            text,
            flags=re.I | re.S,
        ):
            empty_price_widget_ids.append(m.group(1))
        if not empty_price_widget_ids:
            # Fallback if data-id precedes class attribute
            for m in re.finditer(
                r'<div[^>]*data-id="([^"]+)"[^>]*class="[^"]*\betg-price-migrated\b[^"]*"[^>]*>\s*<div\s+class="elementor-shortcode">\s*</div>',
                text,
                flags=re.I | re.S,
            ):
                empty_price_widget_ids.append(m.group(1))

    issues: list[dict[str, Any]] = []
    if has_optional_extras and not has_sel:
        issues.append({"code": "tour_single_missing_selection_state_js", "severity": "high"})
    if not has_quote:
        issues.append({"code": "tour_single_missing_fluent_quote_js", "severity": "high"})
    if not has_rate_ui:
        issues.append({"code": "tour_single_missing_rate_actions_js", "severity": "medium"})
    if (require_extra_style_css or shared_actions_count > 0) and not has_extra_css:
        issues.append({"code": "tour_single_missing_extra_form6_style_css", "severity": "high"})
    if shared_actions_count > 0 and not has_carousel_wrapper:
        issues.append({
            "code": "extra_actions_outside_styled_carousel",
            "shared_extra_actions_count": shared_actions_count,
            "severity": "high",
        })
    if empty_price_widget_ids:
        issues.append({
            "code": "tour_single_empty_price_widget_output",
            "language_code": language_code or None,
            "widget_ids": sorted(set(empty_price_widget_ids)),
            "severity": "high",
        })
    return {
        "ok": not issues,
        "language_code": language_code or None,
        "has_selection_state_js": has_sel,
        "has_fluent_quote_js": has_quote,
        "has_source_rate_actions_js": has_rate_ui,
        "has_extra_form6_style_css": has_extra_css,
        "shared_extra_actions_count": shared_actions_count,
        "has_carousel_wrapper": has_carousel_wrapper,
        "empty_price_widget_ids": sorted(set(empty_price_widget_ids)),
        "issues": issues,
    }


def audit_trid_price_and_interactivity_parity(
    trid_rows: list[dict[str, Any]],
    *,
    expected_languages: tuple[str, ...] = ("en", "ar", "de", "es", "fr", "it"),
) -> dict[str, Any]:
    """Detect missing translations and price/interactivity widget count drift across WPML TRIDs."""
    grouped: dict[str, dict[str, Any]] = {}
    exp = [str(l).strip().lower() for l in expected_languages if str(l).strip()]
    for r in trid_rows or []:
        trid = str(r.get("trid") or r.get("post_id") or "")
        if not trid:
            continue
        lang = str(r.get("language_code") or "").strip().lower() or "?"
        bucket = grouped.setdefault(trid, {
            "trid": trid,
            "post_type": str(r.get("post_type") or ""),
            "title": str(r.get("title") or ""),
            "langs": {},
        })
        if lang == "en" or not bucket["title"]:
            bucket["title"] = str(r.get("title") or bucket["title"])
        bucket["langs"][lang] = {
            "post_id": r.get("post_id"),
            "title": str(r.get("title") or ""),
            "etg_sc": int(r.get("etg_sc") or 0),
            "start_price": int(r.get("start_price") or 0),
            "price_hits": int(r.get("price_hits") or 0),
            "extra_select_actions": int(r.get("extra_select_actions") or 0),
            "fluentform": int(r.get("fluentform") or 0),
        }

    issues: list[dict[str, Any]] = []
    trid_reports: list[dict[str, Any]] = []
    for trid, info in grouped.items():
        present = set(info["langs"].keys())
        missing = [l for l in exp if l not in present]
        sc_vals = {d["etg_sc"] for d in info["langs"].values()}
        sp_vals = {d["start_price"] for d in info["langs"].values()}
        price_vals = {d["price_hits"] for d in info["langs"].values()}
        ext_vals = {d["extra_select_actions"] for d in info["langs"].values()}
        local_issues: list[str] = []
        if missing:
            local_issues.append("trid_missing_languages")
            issues.append({
                "code": "trid_missing_languages",
                "trid": trid,
                "post_type": info["post_type"],
                "title": info["title"],
                "missing_languages": missing,
                "severity": "high",
            })
        if len(sc_vals) > 1:
            local_issues.append("trid_shortcode_migration_drift")
            issues.append({
                "code": "trid_shortcode_migration_drift",
                "trid": trid,
                "post_type": info["post_type"],
                "title": info["title"],
                "counts_by_lang": {l: d["etg_sc"] for l, d in info["langs"].items()},
                "severity": "high",
            })
        if len(sp_vals) > 1 or len(price_vals) > 1:
            local_issues.append("trid_price_widget_drift")
            issues.append({
                "code": "trid_price_widget_drift",
                "trid": trid,
                "post_type": info["post_type"],
                "title": info["title"],
                "start_price_by_lang": {l: d["start_price"] for l, d in info["langs"].items()},
                "price_hits_by_lang": {l: d["price_hits"] for l, d in info["langs"].items()},
                "severity": "high",
            })
        if len(ext_vals) > 1:
            local_issues.append("trid_extra_action_drift")
            issues.append({
                "code": "trid_extra_action_drift",
                "trid": trid,
                "post_type": info["post_type"],
                "title": info["title"],
                "counts_by_lang": {l: d["extra_select_actions"] for l, d in info["langs"].items()},
                "severity": "high",
            })
        trid_reports.append({
            "trid": trid,
            "post_type": info["post_type"],
            "title": info["title"],
            "missing_languages": missing,
            "issues": local_issues,
            "ok": not local_issues,
        })

    return {
        "ok": not issues,
        "checked_trids": len(grouped),
        "drifted_trids": sum(1 for r in trid_reports if not r["ok"]),
        "trids": trid_reports,
        "issues": issues,
    }


def audit_extra_actions_style_contract(
    elementor_data: str,
    *,
    listing_id: int | None = None,
    listing_title: str = "",
    rendered_in_carousel: bool = False,
    has_global_extra_style_css: bool = False,
) -> dict[str, Any]:
    """Verify listings with extra_select_actions carry or inherit active styling rules."""
    import re
    text = elementor_data or ""
    has_action = bool(re.search(r"extra_select_actions|shared-extra-actions", text, flags=re.I))
    has_inline_css = bool(re.search(r"shared-extra-actions|data-extra-select", text, flags=re.I)) and ("custom_css" in text)
    has_carousel_class = "shared-extra-feature-carousel" in text
    covered = rendered_in_carousel or has_carousel_class or has_inline_css or has_global_extra_style_css
    issues: list[dict[str, Any]] = []
    if has_action and not covered:
        issues.append({
            "code": "extra_actions_missing_style_scope",
            "listing_id": listing_id,
            "listing_title": listing_title,
            "severity": "high",
        })
    return {
        "ok": not issues,
        "listing_id": listing_id,
        "listing_title": listing_title,
        "has_action": has_action,
        "has_inline_css": has_inline_css,
        "has_carousel_class": has_carousel_class,
        "rendered_in_carousel": rendered_in_carousel,
        "has_global_extra_style_css": has_global_extra_style_css,
        "issues": issues,
    }


def audit_plugin_asset_path_resolution(
    checks: list[dict[str, Any]],
) -> dict[str, Any]:
    """Verify plugin asset loaders resolve to readable files on disk (catching __DIR__ vs WPMU_PLUGIN_DIR bugs)."""
    broken: list[dict[str, Any]] = []
    issues: list[dict[str, Any]] = []
    for c in checks or []:
        if not c.get("expected_readable", False):
            entry = {
                "owner_file": str(c.get("owner_file") or ""),
                "expected_path": str(c.get("expected_path") or ""),
                "actual_existing_path": str(c.get("actual_existing_path") or ""),
            }
            broken.append(entry)
            issues.append({
                "code": "plugin_asset_loader_broken_path",
                **entry,
                "severity": "high",
            })
    return {
        "ok": not issues,
        "checked_count": len(checks or []),
        "broken": broken,
        "issues": issues,
    }
