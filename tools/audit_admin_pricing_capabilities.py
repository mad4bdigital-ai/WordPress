#!/usr/bin/env python3
"""Read-only CI contract & fleet-audit helper for ALL MAD4B/Commerce admin menu caps.

Scans every add_menu_page / add_submenu_page call under wp-content/plugins/ and
wp-content/mu-plugins/ for custom `mad4b_*` / `commerce_*` capabilities, verifies
each is registered in MAD4B_Lifecycle_Access::all(), and preserves User Role Editor
as the sole owner of persisted role grants (no auto-grant on boot).
"""
import argparse
import json
import re
import sys
from pathlib import Path

LIFECYCLE_FILE = 'wp-content/plugins/mad4b-platform/modules/authority/003-mad4b-lifecycle-access.php'
REQUIRED_ADMIN_CAPS = (
    'commerce_manage_pricing',
    'commerce_review_requests',
    'mad4b_manage_company_operations',
    'mad4b_work_company_tasks',
)
MENU_PAT = re.compile(r'add_(?:menu|submenu)_page\s*\(([^;]{0,500})', re.S)
CAP_PAT = re.compile(r"['\"]((?:mad4b|commerce)_[a-z0-9_]+)['\"]")


def discover_custom_menu_caps(repo_root: Path) -> dict[str, set[str]]:
    found: dict[str, set[str]] = {}
    for base in ('wp-content/plugins', 'wp-content/mu-plugins'):
        root = repo_root / base
        if not root.is_dir():
            continue
        for php in sorted(root.rglob('*.php')):
            rel = str(php.relative_to(repo_root))
            if '/tests/' in rel or '/vendor/' in rel:
                continue
            text = php.read_text(encoding='utf-8', errors='ignore')
            for m in MENU_PAT.finditer(text):
                for cap in CAP_PAT.findall(m.group(1)):
                    found.setdefault(cap, set()).add(rel)
    return found


def check_static(repo_root: Path) -> list[str]:
    errors: list[str] = []
    lc_path = repo_root / LIFECYCLE_FILE
    if not lc_path.is_file():
        return [f'missing_file:lifecycle:{LIFECYCLE_FILE}']
    lc_text = lc_path.read_text(encoding='utf-8')
    if 'roleReconciliationReview' not in lc_text:
        errors.append('missing_role_reconciliation_review')
    if "'automatic_grants'=>false" not in lc_text.replace(' ', '').replace('"', "'"):
        errors.append('missing_ure_no_autogrant_guard')
    declared = set(CAP_PAT.findall(lc_text))
    discovered = discover_custom_menu_caps(repo_root)
    if not discovered:
        errors.append('no_custom_menu_caps_discovered')
    for cap in sorted(set(discovered) | set(REQUIRED_ADMIN_CAPS)):
        if cap not in declared:
            sample = ','.join(sorted(discovered.get(cap, set()))[:2])
            errors.append(f'undeclared_menu_cap:{cap} ({sample})')
    return errors


def check_fleet_report(report: dict) -> list[str]:
    errors: list[str] = []
    sites = report.get('sites')
    if not isinstance(sites, list) or not sites:
        return ['fleet_report_empty']
    for entry in sites:
        name = str(entry.get('site', 'unknown'))
        caps = entry.get('administrator_caps')
        if isinstance(caps, dict):
            for cap in REQUIRED_ADMIN_CAPS:
                state = str(caps.get(cap, 'missing'))
                if state != 'granted':
                    errors.append(f'site_cap_drift:{name}:{cap}={state}')
        else:
            state = str(entry.get('administrator_commerce_manage_pricing', 'missing'))
            if state != 'granted':
                errors.append(f'site_cap_drift:{name}:commerce_manage_pricing={state}')
    return errors


def main() -> int:
    ap = argparse.ArgumentParser()
    ap.add_argument('--mode', choices=('static', 'fleet'), default='static')
    ap.add_argument('--repo-root', default='.')
    ap.add_argument('--report', default='')
    args = ap.parse_args()
    errs = check_static(Path(args.repo_root)) if args.mode == 'static' else check_fleet_report(json.loads(Path(args.report).read_text(encoding='utf-8')))
    if errs:
        for e in errs:
            print(f'FAIL: {e}', file=sys.stderr)
        return 1
    print(f'PASS: admin capability audit ({args.mode})')
    return 0


if __name__ == '__main__':
    raise SystemExit(main())
