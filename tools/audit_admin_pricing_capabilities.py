#!/usr/bin/env python3
"""Read-only CI contract & fleet-audit helper for Pricing Workspace capabilities.

Does NOT modify WordPress roles or bypass User Role Editor ownership rules.
"""
import argparse
import json
import sys
from pathlib import Path

REQUIRED_ADMIN_CAP = 'commerce_manage_pricing'
EXPECTED_FILES = {
    'lifecycle': 'wp-content/plugins/mad4b-platform/modules/authority/003-mad4b-lifecycle-access.php',
    'workspace': 'wp-content/plugins/mad4b-jetengine/modules/functional-modes/class-pricing-workspace.php',
    'controls': 'wp-content/plugins/mad4b-jetengine/modules/functional-modes/class-pricing-controls-access.php',
}


def check_static(repo_root: Path) -> list[str]:
    errors: list[str] = []
    for label, rel in EXPECTED_FILES.items():
        path = repo_root / rel
        if not path.is_file():
            errors.append(f'missing_file:{label}:{rel}')
            continue
        text = path.read_text(encoding='utf-8')
        if REQUIRED_ADMIN_CAP not in text:
            errors.append(f'missing_cap_reference:{label}:{REQUIRED_ADMIN_CAP}')
        if label == 'lifecycle':
            if 'roleReconciliationReview' not in text:
                errors.append('missing_role_reconciliation_review')
            if "'automatic_grants'=>false" not in text.replace(' ', '').replace('"', "'"):
                errors.append('missing_ure_no_autogrant_guard')
    return errors


def check_fleet_report(report: dict) -> list[str]:
    errors: list[str] = []
    sites = report.get('sites')
    if not isinstance(sites, list) or not sites:
        return ['fleet_report_empty']
    for entry in sites:
        name = str(entry.get('site', 'unknown'))
        state = str(entry.get('administrator_commerce_manage_pricing', 'missing'))
        if state != 'granted':
            errors.append(f'site_cap_drift:{name}:{REQUIRED_ADMIN_CAP}={state}')
    return errors


def main() -> int:
    ap = argparse.ArgumentParser()
    ap.add_argument('--mode', choices=('static', 'fleet'), default='static')
    ap.add_argument('--repo-root', default='.')
    ap.add_argument('--report', default='')
    args = ap.parse_args()

    if args.mode == 'static':
        errs = check_static(Path(args.repo_root))
    else:
        data = json.loads(Path(args.report).read_text(encoding='utf-8'))
        errs = check_fleet_report(data)

    if errs:
        for e in errs:
            print(f'FAIL: {e}', file=sys.stderr)
        return 1
    print(f'PASS: pricing capability audit ({args.mode})')
    return 0


if __name__ == '__main__':
    raise SystemExit(main())
