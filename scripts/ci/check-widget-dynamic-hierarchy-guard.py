#!/usr/bin/env python3
"""Generalized CI guard enforcing dynamic depth/hierarchy styling across MAD4B widgets.

Prevents the class of bugs where nested UI widgets (dropdown trees, filter lists,
accordions, navigation panels) break beyond a hardcoded depth because CSS matches
inline pixel strings (e.g. [style*="24px"]) or JS writes fixed px offsets instead
of semantic data-depth + CSS custom property (--*-depth) + calc().
"""
from __future__ import annotations

import re
import sys
from pathlib import Path

ROOT = Path(__file__).resolve().parents[2]

CSS_PX_STYLE_RE = re.compile(r'\[style\*=["\']?\s*\d+px["\']?\]')
JS_DEPTH_PX_RE = re.compile(
    r'style\.(?:paddingInlineStart|paddingLeft|marginInlineStart|marginLeft)\s*='
    r'[^;\n]*(?:\b(?:depth|lvl|level)\s*\*|\*\s*(?:depth|lvl|level)\b)'
)

# Historical immutable snapshots kept on disk for rollback parity only; never active.
IGNORED_FROZEN_RE = re.compile(
    r'(?:^|/)(?:legacy-mu-tree|vendor|node_modules)/'
    r'|\.bak'
    r'|unified-date-v0\.(?:[0-2]\.\d+|3\.(?:[0-9]|1[0-7])|4\.[0-7])\.(?:css|js)$'
    r'|unified-date-v1\.(?:css|js)$'
)


def is_ignored(rel: str) -> bool:
    return bool(IGNORED_FROZEN_RE.search(rel))


def scan_text(rel: str, text: str) -> list[str]:
    violations: list[str] = []
    if rel.endswith(".css"):
        for lineno, line in enumerate(text.splitlines(), 1):
            if CSS_PX_STYLE_RE.search(line):
                violations.append(
                    f"{rel}:{lineno}: CSS_HARDCODED_PX_STYLE_SELECTOR: "
                    f"use data-depth and a CSS custom property (--*-depth) with calc() "
                    f"instead of matching inline px strings: {line.strip()[:120]}"
                )
    elif rel.endswith(".js"):
        for lineno, line in enumerate(text.splitlines(), 1):
            if JS_DEPTH_PX_RE.search(line):
                violations.append(
                    f"{rel}:{lineno}: JS_HARDCODED_DEPTH_PX_INLINE: "
                    f"set dataset.depth and style.setProperty('--*-depth', ...) "
                    f"instead of writing inline px depth arithmetic: {line.strip()[:120]}"
                )
    return violations


def run_self_test() -> None:
    bad_css = '.x[style*="56px"] { padding-left: 10px; }'
    assert scan_text("demo.css", bad_css), "self-test failed to catch CSS [style*='56px']"
    bad_js = "row.style.paddingInlineStart=(8+depth*16)+'px';"
    assert scan_text("demo.js", bad_js), "self-test failed to catch JS inline px depth"
    good_css = ".x { margin-inline-start: calc(min(var(--ud-depth), 8) * 10px); }"
    assert not scan_text("demo.css", good_css), "self-test false positive on good CSS"
    good_js = "row.dataset.depth=String(d);row.style.setProperty('--ud-depth',String(d));"
    assert not scan_text("demo.js", good_js), "self-test false positive on good JS"


def main() -> int:
    run_self_test()

    violations: list[str] = []
    checked = 0
    for plugin_dir in sorted((ROOT / "wp-content/plugins").glob("mad4b-*")):
        modules_dir = plugin_dir / "modules"
        if not modules_dir.is_dir():
            continue
        for asset in sorted(modules_dir.rglob("*")):
            if asset.suffix not in (".css", ".js") or not asset.is_file():
                continue
            rel = asset.relative_to(ROOT).as_posix()
            if is_ignored(rel):
                continue
            checked += 1
            text = asset.read_text(encoding="utf-8", errors="replace")
            violations.extend(scan_text(rel, text))

    # Positive contract on the active destination dropdown widget assets.
    ud_css = ROOT / "wp-content/plugins/mad4b-commerce/modules/presentation/assets/unified-date-v0.3.18.css"
    ud_js = ROOT / "wp-content/plugins/mad4b-commerce/modules/presentation/assets/unified-date-v0.4.8.js"
    if ud_css.is_file():
        css_txt = ud_css.read_text(encoding="utf-8", errors="replace")
        if "--ud-depth" not in css_txt or "calc(" not in css_txt:
            violations.append(
                "unified-date-v0.3.18.css: MISSING_DYNAMIC_DEPTH_CONTRACT (--ud-depth + calc())"
            )
    if ud_js.is_file():
        js_txt = ud_js.read_text(encoding="utf-8", errors="replace")
        if js_txt.count("--ud-depth") < 2 or js_txt.count("dataset.depth") < 2:
            violations.append(
                "unified-date-v0.4.8.js: MISSING_DYNAMIC_DEPTH_CONTRACT (expected both tree & AJAX paths)"
            )

    if violations:
        print(f"FAIL: widget dynamic hierarchy guard found {len(violations)} violation(s) across {checked} asset(s):")
        for v in violations:
            print(f"  - {v}")
        return 1

    print(f"PASS: widget dynamic hierarchy guard ({checked} active CSS/JS assets checked, 0 violations, self-test=ok)")
    return 0


if __name__ == "__main__":
    sys.exit(main())
