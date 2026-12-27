#!/usr/bin/env python3
"""Hermetic compatibility contract guard for Hostinger/LiteSpeed & VPS Nginx CCSS/CLS runtimes."""
from pathlib import Path
import re
import sys

ROOT = Path(__file__).resolve().parents[4]
C422 = ROOT / "wp-content/mu-plugins/422-mad4b-public-critical-css-runtime.php"
ATF = ROOT / "wp-content/plugins/mad4b-platform/modules/presentation/mad4b-atf-elementor-css-v1.php"
LCP = ROOT / "wp-content/plugins/mad4b-platform/modules/presentation/mad4b-head-lcp-and-render-optimizer-v1.php"

errors: list[str] = []

def require(cond: bool, msg: str) -> None:
    if not cond:
        errors.append(msg)

for p in (C422, ATF, LCP):
    require(p.is_file(), f"missing required file: {p}")

if errors:
    for e in errors:
        print(f"FAIL: {e}", file=sys.stderr)
    sys.exit(1)

c422_src = C422.read_text(encoding="utf-8")
atf_src = ATF.read_text(encoding="utf-8")
lcp_src = LCP.read_text(encoding="utf-8")

# 1. 422 runtime: multi-signal Hostinger/LiteSpeed self-discovery & safe hook registration
for token in (
    "public static function runtime_signals(): array",
    "public static function runtime_mode(): string",
    "mad4b_ccss_runtime_mode_v1",
    "SERVER_SOFTWARE",
    "LITESPEED_SERVER_TYPE",
    "LSAPI_CHILDREN",
    "X-LITESPEED-CACHE",
    "HTTP_X_LITESPEED_CACHE",
    "LITESPEED_SERVER_TYPE",
    "getenv('LITESPEED_SERVER_TYPE')",
    "$override === 'nginx'",
    "php_sapi_name",
    "litespeed.conf.cache",
    "/litespeed/css",
    "nginx-delegated-to-atf",
):
    require(token in c422_src, f"422 missing compatibility token: {token}")

require(
    "self::runtime_mode()!=='disabled'" in c422_src
    or "self::runtime_mode() !== 'disabled'" in c422_src,
    "422 must keep litespeed_buffer_finalize registered unless explicitly disabled (never block Hostinger on masked SERVER_SOFTWARE)",
)
require(
    "add_filter('litespeed_buffer_finalize',[__CLASS__,'transform'],1090,1);" in c422_src,
    "422 must retain litespeed_buffer_finalize filter registration",
)


require(
    "self::runtime_mode()==='litespeed' && get_option('litespeed.conf.optm-css_async','0')==='1'" in c422_src,
    "422 must scope optm-css_async check to litespeed mode so legacy QUIC.cloud flags never block VPS Nginx",
)

# 2. ATF CSS runtime: single native owner, priority < wp_print_styles (8), Theme Builder resolution
require(
    "public static function inlined_ids(): array" in atf_src,
    "ATF runtime must expose inlined_ids() for dynamic deduplication",
)
m_prio = re.search(r"add_action\('wp_head',\s*\[__CLASS__,\s*'print_atf_head_css'\],\s*(\d+)\)", atf_src)
require(
    m_prio is not None and int(m_prio.group(1)) < 8,
    f"ATF print_atf_head_css wp_head priority must be < 8 so style_loader_tag sees inlined_ids(), got: {m_prio.group(1) if m_prio else 'missing'}",
)
require(
    "get_documents_for_location('single')" in atf_src,
    "ATF runtime must resolve Elementor Theme Builder single templates dynamically",
)

# 3. Head LCP & CLS optimizer: global generic guards + conditional WooCommerce front-page defer
for token in (
    "jet-listing-grid__slider.swiper:not(.swiper-initialized){overflow:hidden;}",
    ".elementor-widget-template{contain:layout style;}",
    ".e-n-menu:not([data-layout])>.e-n-menu-toggle[aria-expanded=\"false\"]+.e-n-menu-wrapper",
    "--n-menu-wrapper-display:none",
    "elementor-icon-list--layout-inline .elementor-icon-list-items{flex-wrap:nowrap;}",
    "$is_non_wc_front",
    "is_woocommerce()",
    "is_cart()",
    "is_checkout()",
    "is_account_page()",
):
    require(token in lcp_src, f"LCP optimizer missing generic guard token: {token}")

# 4. Zero hardcoded element/template IDs in runtime guard modules
forbidden_ids = ("3a7e5e04", "52f6802", "29f3807b", "5e52b51", "7c58c5a", "68807", "b372017")
for label, text in (("422", c422_src), ("atf", atf_src), ("lcp", lcp_src)):
    for fid in forbidden_ids:
        require(fid not in text, f"{label} contains forbidden hardcoded ID: {fid}")


# 5. Zero unguarded QUIC.cloud/LSCWP option dependencies across CSS mu-plugins
for rel_path, expected in (
    ("wp-content/mu-plugins/415-mad4b-critical-css-orchestrator.php", "defined('LSCWP_V') && get_option('litespeed.conf.optm-css_async','0') === '1'"),
    ("wp-content/plugins/mad4b-platform/modules/presentation/mad4b-mobile-css-async-inline.php", "!defined('LSCWP_V')"),
    ("wp-content/plugins/mad4b-platform/modules/presentation/mad4b-mobile-external-css-async.php", "defined('LSCWP_V') && ((string)get_option('litespeed.conf.optm-css_async','0') === '1'"),
):
    fp = ROOT / rel_path
    require(fp.is_file(), f"missing CSS mu-plugin: {rel_path}")
    if fp.is_file():
        require(expected in fp.read_text(encoding="utf-8"), f"{rel_path} must guard QUIC/LSCWP optm flags behind LSCWP_V")


# 6. Native VPS Nginx purge bridge in mad4b-cache-control-v1.php (no LiteSpeed/QUIC dependency)
cc_path = ROOT / "wp-content/mu-plugins/mad4b-cache-control-v1.php"
require(cc_path.is_file(), "missing wp-content/mu-plugins/mad4b-cache-control-v1.php")
if cc_path.is_file():
    cc_src = cc_path.read_text(encoding="utf-8")
    for tok in (
        "function queue_compat_purge_url",
        "function queue_compat_purge_post",
        "function flush_compat_purge_queue",
        "if (!defined('LSCWP_V')) {",
        "add_action('litespeed_purge_url',[self::class,'queue_compat_purge_url'],10,1);",
        "add_action('litespeed_purge_post',[self::class,'queue_compat_purge_post'],10,1);",
    ):
        require(tok in cc_src, f"mad4b-cache-control-v1.php missing VPS purge bridge token: {tok}")

if errors:
    for e in errors:
        print(f"FAIL: {e}", file=sys.stderr)
    sys.exit(1)


# 7) Dynamic responsive above-the-fold media & listing/slider CCSS (zero hardcoded IDs)
for tok in (
    "ATF_MEDIA_CCSS_OPTION",
    "parse_responsive_grid_counts",
    "resolve_local_webp_variant",
    "demote_hidden_header_menu_images",
    "discover_and_inject_atf_media_ccss",
    "mad4b-atf-media-ccss-v1",
    "data-mad4b-atf-listing",
    "slidesToShow",
    "grid-col-mobile-",
    "grid-col-tablet-",
    "grid-col-desk-",
    "--overlay-opacity",
):
    assert tok in LCP.read_text(encoding="utf-8"), f"LCP optimizer missing dynamic ATF media CCSS token: {tok}"

# 8) Render-blocking reduction: viewport media scoping + non-ATF defer + in-place micro-CSS inlining
for tok in (
    "MICRO_CSS_OPTION",
    "scope_responsive_viewport_style_tag",
    "inline_critical_micro_css",
    "data-mad4b-micro-css",
    "(min-width: 768px)",
    "(max-width: 767px)",
):
    assert tok in LCP.read_text(encoding="utf-8"), f"LCP optimizer missing Stage 1/2 token: {tok}"

print("PASS: ccss-hostinger-nginx-compat-contract (422 + ATF + LCP optimizer)")
