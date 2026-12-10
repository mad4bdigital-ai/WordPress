#!/usr/bin/env python3
"""Compare isolated WP asset registries, with browser evidence for critical handles.

No writes to WordPress. Registry `done` means WP printed the asset, not that JS ran.
"""
import argparse
import hashlib
import json
from pathlib import Path
from urllib.parse import urlsplit

CRITICAL = {'script:company-header-context-controls', 'script:company-header-market-country-search'}


def normalize_src(value):
    value = str(value or '')
    if not value.startswith(('http://', 'https://')):
        return value
    parts = urlsplit(value)
    return parts.path + (('?' + parts.query) if parts.query else '')


def flatten(data):
    return {kind + ':' + handle: {'src': normalize_src(row.get('src')),
                                 'deps': row.get('deps', []),
                                 'queued': row.get('queued') is True,
                                 'done': row.get('done') is True}
            for kind in ('script', 'style') for handle, row in data.get(kind, {}).items()}


def evaluate(reference, variant, browser, roots=None):
    ref, var = flatten(reference), flatten(variant)
    differences = {}
    for handle in sorted(ref.keys() | var.keys()):
        if ref.get(handle) != var.get(handle):
            differences[handle] = {'reference': ref.get(handle), 'variant': var.get(handle)}
    verified_version_only = {}
    if roots is not None:
        for handle, rows in list(differences.items()):
            a, b = rows.get('reference'), rows.get('variant')
            if not a or not b or a['deps'] != b['deps'] or a['queued'] != b['queued'] or a['done'] != b['done']:
                continue
            if a['src'].split('?')[0] != b['src'].split('?')[0]:
                continue
            relative = a['src'].split('?')[0].lstrip('/')
            if not relative.startswith('wp-content/') or '..' in Path(relative).parts:
                continue
            paths = [Path(roots[mode]) / relative for mode in ('reference', 'variant')]
            if all(path.is_file() for path in paths):
                digests = [hashlib.sha256(path.read_bytes()).hexdigest() for path in paths]
                if digests[0] == digests[1]:
                    verified_version_only[handle] = {'sha256': digests[0], 'reason': 'version_query_only_identical_content'}
                    del differences[handle]
    critical = {}
    for handle in sorted(CRITICAL):
        critical[handle] = all(handle in items and items[handle]['queued'] and items[handle]['done']
                               and '/mad4b-experience/' in items[handle]['src']
                               for items in (ref, var))
    for mode in ('reference', 'variant'):
        state = browser.get(mode, {}).get('market_script_state', {})
        roots = state.get('roots', [])
        critical[mode + ':browser_header_initialized'] = bool(roots) and all(x.get('init') == '1' for x in roots)
        critical[mode + ':browser_header_script_loaded'] = any('header-context-controls.js' in x for x in state.get('scriptTags', []))
    blockers = sorted(differences) + [key for key, passed in critical.items() if not passed]
    return {'schema': 'central-mu-runtime-asset-parity.v1', 'reference_assets': len(ref),
            'variant_assets': len(var), 'differences': differences, 'verified_version_only': verified_version_only, 'critical_checks': critical,
            'blockers': blockers, 'runtime_parity_verified': not blockers,
            'release_authorized': False, 'mutations': 'none'}


def main():
    p = argparse.ArgumentParser()
    for key in ('reference', 'variant', 'browser', 'output'):
        p.add_argument('--' + key, type=Path, required=True)
    p.add_argument('--reference-root', type=Path)
    p.add_argument('--variant-root', type=Path)
    a = p.parse_args()
    if bool(a.reference_root) != bool(a.variant_root):
        p.error('both roots required for content-hash qualification')
    def read(path): return json.loads(path.read_text())
    result = evaluate(read(a.reference), read(a.variant), read(a.browser),
                      {'reference': a.reference_root, 'variant': a.variant_root} if a.reference_root else None)
    a.output.write_text(json.dumps(result, indent=2) + '\n')
    print(json.dumps({'assets': result['reference_assets'], 'differences': len(result['differences']),
                      'verified_version_only': len(result['verified_version_only']), 'critical_checks': result['critical_checks'], 'runtime_parity_verified': result['runtime_parity_verified']}))
    raise SystemExit(0 if result['runtime_parity_verified'] else 2)


if __name__ == '__main__':
    main()
