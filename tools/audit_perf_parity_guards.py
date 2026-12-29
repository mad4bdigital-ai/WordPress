#!/usr/bin/env python3
"""Permanent CI guard verifying fleet perf, LCP, device-parity, and SCP optimization invariants."""
from __future__ import annotations

import pathlib
import re
import sys

ROOT = pathlib.Path(__file__).resolve().parent.parent
ERRORS: list[str] = []


def read_rel(rel: str) -> str:
    p = ROOT / rel
    if not p.is_file():
        ERRORS.append(f"MISSING_FILE: {rel}")
        return ""
    return p.read_text(encoding="utf-8")


def require_regex(text: str, pattern: str, label: str) -> None:
    if not text or not re.search(pattern, text, re.S):
        ERRORS.append(f"FAIL: {label}")


def forbid_regex(text: str, pattern: str, label: str) -> None:
    if text and re.search(pattern, text, re.S):
        ERRORS.append(f"FORBIDDEN: {label}")


# 1. mad4b-device-aware-render-guard-v1.php invariants
guard = read_rel("wp-content/plugins/mad4b-platform/modules/presentation/mad4b-device-aware-render-guard-v1.php")
m_ver = re.search(r"const\s+VERSION\s*=\s*'(\d+)\.(\d+)\.(\d+)'", guard)
if not m_ver or tuple(int(x) for x in m_ver.groups()) < (1, 2, 0):
    ERRORS.append("FAIL: device-render-guard VERSION must be >= 1.2.0")
require_regex(guard, r"pre_option_elementor_element_cache_ttl", "device-render-guard must hook pre_option_elementor_element_cache_ttl")
require_regex(guard, r"['\"]disable['\"]", "device-render-guard must force elementor_element_cache_ttl to 'disable'")

# 2. Independent loader in mad4b-platform.php (never nested under adaptive-media-optimizer)
plat = read_rel("wp-content/plugins/mad4b-platform/mad4b-platform.php")
require_regex(
    plat,
    r"if\s*\(\s*file_exists\(\s*__DIR__\s*\.\s*'/modules/presentation/mad4b-device-aware-render-guard-v1\.php'\s*\)\s*\)\s*\{\s*require_once\s+__DIR__\s*\.\s*'/modules/presentation/mad4b-device-aware-render-guard-v1\.php';\s*\}",
    "mad4b-platform.php must load device-aware-render-guard independently via its own file_exists block",
)

# 3. Head LCP & render optimizer invariants
lcp = read_rel("wp-content/plugins/mad4b-platform/modules/presentation/mad4b-head-lcp-and-render-optimizer-v1.php")
require_regex(lcp, r"function\s+suppress_faint_overlay_bg_on_mobile\s*\(", "missing suppress_faint_overlay_bg_on_mobile()")
require_regex(lcp, r"preg_replace\s*\(\s*'#/\\\*.*?\\\*/#s'", "suppress_faint_overlay_bg_on_mobile must strip CSS comments before parsing")
require_regex(lcp, r"data-mad4b-hero-poster", "missing redundant hero-poster preload guard")
require_regex(lcp, r"data-mad4b-static-lcp", "missing static-lcp check for redundant hero-poster guard")
require_regex(lcp, r"'wpml-browser-redirect'", "defer_handles() must include 'wpml-browser-redirect'")

# 4. SCP perf-parity audit invariants
audit = read_rel("wp-content/plugins/mad4b-site-control-plane/includes/class-mad4b-scp-perf-parity-audit.php")
require_regex(audit, r"'/perf-parity'", "perf-parity audit missing REST route /perf-parity")
require_regex(audit, r"'mad4b perf-parity'", "perf-parity audit missing CLI command 'mad4b perf-parity'")
require_regex(audit, r"'mad4b/perf-parity-audit'", "perf-parity audit missing Ability 'mad4b/perf-parity-audit'")

# 5. SCP site optimization planner invariants
planner = read_rel("wp-content/plugins/mad4b-site-control-plane/includes/class-mad4b-scp-site-optimization-planner.php")
require_regex(planner, r"'/optimization-plan'", "planner missing REST route /optimization-plan")
require_regex(planner, r"'/optimization-plan/apply'", "planner missing REST route /optimization-plan/apply")
require_regex(planner, r"'mad4b optimization-plan'", "planner missing CLI command 'mad4b optimization-plan'")
require_regex(planner, r"'mad4b/site-optimization-plan'", "planner missing Ability 'mad4b/site-optimization-plan'")
require_regex(planner, r"'mad4b/site-optimization-apply'", "planner missing Ability 'mad4b/site-optimization-apply'")
forbid_regex(planner, r"\bflushall\b", "planner must never invoke Redis flushall")
forbid_regex(planner, r"litespeed_purge_all", "planner must never invoke litespeed_purge_all")
forbid_regex(
    planner,
    r"wayfatours\.com|allroyalegypt\.com|dreamdeserttours\.com|egypttourgates\.com|almallahgroup-mg\.com",
    "planner must not hardcode site hostnames",
)

# 6. SCP bootstrap wiring
scp = read_rel("wp-content/plugins/mad4b-site-control-plane/mad4b-site-control-plane.php")
require_regex(scp, r"class-mad4b-scp-perf-parity-audit\.php", "SCP must require perf-parity audit")
require_regex(scp, r"class-mad4b-scp-site-optimization-planner\.php", "SCP must require site-optimization planner")

# 7. DOMAIN_POLICIES registration of all 9 perf/parity keys
pol = read_rel("wp-content/plugins/mad4b-site-control-plane/includes/class-mad4b-scp-site-policy-operations.php")
POLICY_KEYS = [
    "hero-lcp-preload",
    "device-render-prune",
    "head-defer-handles",
    "head-defer-css-handles",
    "perf-inline-bg-webp",
    "perf-atf-media-ccss",
    "perf-defer-below-fold-post-css",
    "perf-defer-jet-search-css",
    "perf-lcp-probe",
]
for key in POLICY_KEYS:
    require_regex(pol, rf"'{re.escape(key)}'\s*=>", f"DOMAIN_POLICIES missing key '{key}'")

if ERRORS:
    print("PERF_PARITY_GUARDS: FAIL")
    for err in ERRORS:
        print(f" - {err}")
    sys.exit(1)

print(
    f"PERF_PARITY_GUARDS: PASS | Checks=7 | PolicyKeys={len(POLICY_KEYS)} | "
    f"GuardVer={'.'.join(m_ver.groups())} | Planner=REST+CLI+Abilities"
)
