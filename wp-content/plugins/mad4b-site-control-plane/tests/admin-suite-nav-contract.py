#!/usr/bin/env python3
"""Static contract verifying all 5 unified MAD4B admin suite navigation bars (58 views)."""
import pathlib
import re
import sys

ROOT = pathlib.Path(__file__).resolve().parents[4]
PLUGINS = ROOT / "wp-content" / "plugins"

SUITES = [
    ("mad4b-site-control-plane/includes/class-mad4b-scp-dynamic-enrichment-rules.php", "suite_nav_groups", "render_suite_nav", 20),
    ("mad4b-site-control-plane/includes/class-mad4b-scp-admin-experience.php", "infra_nav_groups", "render_infra_nav", 11),
    ("mad4b-content-hub/mad4b-content-hub.php", "hub_nav_groups", "render_hub_nav", 9),
    ("mad4b-company-portfolio-manager/includes/class-mad4b-company-brand-readiness-hub.php", "company_nav_groups", "render_company_nav", 10),
    ("mad4b-jetengine/core/class-mad4b-jetengine-core.php", "jetengine_nav_groups", "render_jetengine_nav", 8),
]

errors = []
total_views = 0

for rel, groups_fn, render_fn, expected_count in SUITES:
    path = PLUGINS / rel
    if not path.exists():
        errors.append(f"MISSING suite owner file: {rel}")
        continue
    src = path.read_text(encoding="utf-8")
    if f"function {groups_fn}(" not in src:
        errors.append(f"MISSING {groups_fn}() in {rel}")
        continue
    if f"function {render_fn}(" not in src:
        errors.append(f"MISSING {render_fn}() in {rel}")
        continue
    # Extract items between groups_fn and render_fn
    m = re.search(rf"function {groups_fn}\(.*?(?=function {render_fn}\()", src, re.DOTALL)
    if not m:
        errors.append(f"CANNOT parse {groups_fn}() body in {rel}")
        continue
    body = m.group(0)
    keys = re.findall(r"^\s*'([a-z0-9-]+)'\s*=>\s*array\(\s*'label'\s*=>[^\n]*'url'\s*=>", body, re.MULTILINE)
    if len(keys) != len(set(keys)):
        errors.append(f"DUPLICATE slug keys in {groups_fn}(): {keys}")
    if len(keys) != expected_count:
        errors.append(f"COUNT MISMATCH in {groups_fn}(): got {len(keys)}, expected {expected_count} ({keys})")
    if 'role="navigation"' not in src or 'aria-current="page"' not in src or "nav-tab-active" not in src:
        errors.append(f"ACCESSIBILITY attrs missing in {render_fn}() ({rel})")
    total_views += len(keys)

# Verify every cross-file call to render_*_nav( is guarded with class_exists(
RENDER_CALL = re.compile(r"(MAD4B_[A-Za-z0-9_]+)::(render_(?:suite|infra|hub|company|jetengine)_nav)\(")
for php_file in sorted(PLUGINS.glob("mad4b-*/**/*.php")):
    rel = str(php_file.relative_to(PLUGINS))
    src = php_file.read_text(encoding="utf-8", errors="ignore")
    for line_no, line in enumerate(src.splitlines(), 1):
        if "function render_" in line or "self::render_" in line:
            continue
        m = RENDER_CALL.search(line)
        if m and "class_exists(" not in line:
            # Check previous line too for multi-line guard
            prev = src.splitlines()[line_no - 2] if line_no >= 2 else ""
            if "class_exists(" not in prev:
                errors.append(f"UNGUARDED nav call in {rel}:{line_no}: {line.strip()}")

# Verify DB-driven quality track regression guard
gp = PLUGINS / "mad4b-site-control-plane/includes/class-mad4b-scp-dynamic-enrichment-gate-policies.php"
if gp.exists():
    gp_src = gp.read_text(encoding="utf-8")
    for forbidden in ("$tid === 'seo'", "$tid === 'wpml'", "'seo' === $tid", "'wpml' === $tid"):
        if forbidden in gp_src:
            errors.append(f"REGRESSION hardcoded quality track branch in gate-policies: {forbidden}")

if errors:
    for e in errors:
        print("FAIL:", e, file=sys.stderr)
    sys.exit(1)

print(f"OK: admin-suite-nav-contract passed (5 suites, {total_views} views, all cross-plugin calls guarded)")
