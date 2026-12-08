#!/usr/bin/env python3
"""Find exact global declarations in deployed MU and MAD4B plugins; never authorize removal."""
import argparse
import hashlib
import json
from collections import defaultdict
from pathlib import Path
from tools.central_mu_smart_planner import global_declarations


def sha(path):
    return hashlib.sha256(path.read_bytes()).hexdigest()


def build(mu_dir, plugins_dir, expected_hashes=None):
    index = defaultdict(list)
    scanned = 0
    for plugin in sorted(plugins_dir.glob('mad4b-*')):
        if not plugin.is_dir():
            continue
        for path in plugin.rglob('*.php'):
            if path.is_symlink() or any(part in ('vendor', 'tests', 'test', 'node_modules', 'backup', 'legacy-mu-tree') for part in path.parts) or path.stat().st_size > 500000:
                continue
            scanned += 1
            for symbol in global_declarations(path.read_text(errors='replace')):
                index[symbol.lower()].append({'symbol': symbol, 'plugin': plugin.name, 'file': str(path.relative_to(plugins_dir))})
    rows = []
    for path in sorted(mu_dir.glob('*.php')):
        digest = sha(path)
        if expected_hashes is not None and expected_hashes.get(path.name) != digest:
            raise ValueError('LIVE_MU_HASH_DRIFT:' + path.name)
        names = global_declarations(path.read_text(errors='replace'))
        matches = {name: index[name.lower()] for name in names if index.get(name.lower())}
        rows.append({'file': path.name, 'sha256': digest, 'global_symbols': names,
                     'native_declaration_candidates': matches,
                     'candidate_plugins': sorted({v['plugin'] for found in matches.values() for v in found}),
                     'runtime_owner_verified': False, 'retirement_authorized': False})
    if expected_hashes is not None and set(expected_hashes) != {x['file'] for x in rows}:
        raise ValueError('LIVE_MU_SCOPE_DRIFT')
    return {'schema': 'central-mu-native-global-symbol-candidates.v1',
            'scanned_native_php': scanned, 'mu_total': len(rows),
            'mu_with_candidates': sum(bool(r['native_declaration_candidates']) for r in rows),
            'retirement_authorized': 0, 'rows': rows, 'mutations': 'none'}


def main():
    parser = argparse.ArgumentParser()
    parser.add_argument('--mu', type=Path, required=True)
    parser.add_argument('--plugins', type=Path, required=True)
    parser.add_argument('--live-sha256', type=Path, required=True)
    parser.add_argument('--output', type=Path, required=True)
    a = parser.parse_args()
    expected = {}
    for line in a.live_sha256.read_text().splitlines():
        digest, name = line.split(maxsplit=1)
        name = Path(name).name
        if name in expected:
            raise ValueError('DUPLICATE_LIVE_FILE:' + name)
        expected[name] = digest
    result = build(a.mu, a.plugins, expected)
    a.output.write_text(json.dumps(result, indent=2) + '\n')
    print(json.dumps({k: result[k] for k in ('scanned_native_php', 'mu_total', 'mu_with_candidates', 'retirement_authorized')}))


if __name__ == '__main__':
    main()
