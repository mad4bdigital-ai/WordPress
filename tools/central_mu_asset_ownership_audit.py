#!/usr/bin/env python3
"""Audit legacy MU vs Native asset handles and browser delivery without modifying sites.

Static source matches are risk signals, not runtime ownership proof. The audit
requires browser execution evidence before a release can be qualified.
"""
import argparse
import json
import re
from pathlib import Path

CALL = re.compile(r"\bwp_(?:enqueue|register)_(script|style)\s*\(\s*(['\"])([^'\"\s]+)\2")


def inventory(root):
    root = Path(root)
    owners = {}
    sources = (('mu', root / 'wp-content/mu-plugins'),
               ('native', root / 'wp-content/plugins/mad4b-experience'))
    for owner, folder in sources:
        if not folder.is_dir():
            raise ValueError('MISSING_ASSET_SOURCE:' + str(folder))
        for path in folder.rglob('*.php'):
            if owner == 'mu' and 'assets' in path.parts:
                continue
            try:
                source = path.read_text(encoding='utf-8')
            except (OSError, UnicodeError):
                continue
            for match in CALL.finditer(source):
                kind, handle = match.group(1), match.group(3)
                owners.setdefault(kind + ':' + handle, {}).setdefault(owner, []).append(str(path.relative_to(root)))
    return owners


def audit(reference, variant, browser):
    ref, var = inventory(reference), inventory(variant)
    overlaps = {}
    for handle in sorted(set(ref) | set(var)):
        if all('mu' in owners.get(handle, {}) and 'native' in owners.get(handle, {}) for owners in (ref, var)):
            overlaps[handle] = {'reference': ref[handle], 'variant': var[handle],
                                'risk': 'shared_static_handle_requires_runtime_proof'}
    checks = {}
    for mode in ('reference', 'variant'):
        state = browser.get(mode, {}).get('market_script_state', {})
        roots = state.get('roots', [])
        checks[mode + ':header_script_loaded'] = any(
            'header-context-controls.js' in url for url in state.get('scriptTags', []))
        checks[mode + ':header_initialized'] = bool(roots) and all(
            x.get('init') == '1' for x in roots)
        checks[mode + ':header_routes'] = state.get('routes') == 'object'
    blockers = [name for name, passed in checks.items() if not passed]
    return {'schema': 'central-mu-asset-ownership-audit.v1', 'static_overlap_count': len(overlaps),
            'static_overlaps': overlaps, 'static_detection_limitations': ['Computed PHP handles and dynamic wp_enqueue calls are not covered by literal source scanning; zero overlaps is not proof of no conflict'], 'runtime_checks': checks,
            'blockers': blockers, 'header_runtime_qualified': not blockers,
            'all_handles_runtime_qualified': False, 'release_authorized': False,
            'mutations': 'none'}


def main():
    p = argparse.ArgumentParser()
    for key in ('reference', 'variant', 'browser', 'output'):
        p.add_argument('--' + key, type=Path, required=True)
    a = p.parse_args()
    report = audit(a.reference, a.variant, json.loads(a.browser.read_text()))
    a.output.parent.mkdir(parents=True, exist_ok=True)
    a.output.write_text(json.dumps(report, indent=2) + '\n')
    print(json.dumps({'static_overlaps': report['static_overlap_count'],
                      'header_runtime_qualified': report['header_runtime_qualified'],
                      'blockers': report['blockers'], 'release_authorized': False}))


if __name__ == '__main__':
    main()
