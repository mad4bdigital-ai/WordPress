#!/usr/bin/env python3
"""Generic brand-neutral CI gate for slider CSS containment & async CSS defer safety.

Checks:
1. PHP syntax (php -l) for brand-neutral slider/async MU-plugins.
2. No MU-plugin media="print" / onload CSS deferral allowlist includes critical slider/layout handles.
3. No brand-specific tokens in generic guard MU-plugins.
4. No tracked CSS file wraps a `.swiper{` rule inside an `@media print` block.
"""
import pathlib
import re
import shutil
import subprocess
import sys

FORBIDDEN_DEFER_HANDLES = {"swiper", "e-swiper", "jet-swiper", "elementor-frontend"}
GENERIC_MU_FILES = [
    pathlib.Path("wp-content/plugins/dynamic-filter-seo-bridge/includes/mu-compat/slider-overflow-guard.php"),
    pathlib.Path("wp-content/plugins/dynamic-filter-seo-bridge/includes/mu-compat/litespeed-local-async-css.php"),
]
BRAND_PATTERN = re.compile(r"\b(are-|allroyalegypt|wayfatours|dreamdeserttours|egypttourgates)\b", re.I)

errors = []

# 1. PHP syntax lint
if shutil.which("php"):
    for p in GENERIC_MU_FILES:
        if p.exists():
            proc = subprocess.run(["php", "-l", str(p)], capture_output=True, text=True)
            if proc.returncode != 0:
                errors.append(f"PHP lint failed for {p}: {proc.stderr or proc.stdout}")

# 2. Reject critical slider/layout handles inside media=print defer allowlists
mu_root = pathlib.Path("wp-content/mu-plugins")
if mu_root.exists():
    for path in mu_root.rglob("*.php"):
        text = path.read_text(encoding="utf-8", errors="ignore")
        if 'media="print"' not in text and "media='print'" not in text:
            continue
        for m in re.finditer(r"\$defer_handles\s*=\s*\[(.*?)\];", text, re.S):
            block = m.group(1)
            for h in FORBIDDEN_DEFER_HANDLES:
                if re.search(rf"['\"]{re.escape(h)}['\"]", block):
                    errors.append(f"{path}: forbidden critical handle '{h}' in $defer_handles with media=print swap")

# 3. Brand-neutrality check on generic guard MU-plugins
for p in GENERIC_MU_FILES:
    if p.exists():
        m = BRAND_PATTERN.search(p.read_text(encoding="utf-8", errors="ignore"))
        if m:
            errors.append(f"{p}: found brand-specific token '{m.group(0)}'")

# 4. Reject .swiper rules wrapped inside @media print in tracked CSS
wp_root = pathlib.Path("wp-content")
if wp_root.exists():
    for path in wp_root.rglob("*.css"):
        txt = path.read_text(encoding="utf-8", errors="ignore")
        for m in re.finditer(r"\.swiper\s*\{", txt):
            idx = m.start()
            mp = txt.rfind("@media print", 0, idx)
            if mp != -1:
                seg = txt[mp:idx]
                if seg.count("{") - seg.count("}") > 0:
                    errors.append(f"{path}: '.swiper{{' rule appears inside @media print block at byte {idx}")

if errors:
    print("\n".join(errors), file=sys.stderr)
    sys.exit(1)

print("PASS: slider-css-overflow-guard CI gate")
