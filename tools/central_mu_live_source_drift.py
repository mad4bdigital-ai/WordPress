#!/usr/bin/env python3
"""Compare live MU hashes to source and native owners without granting retirement."""
import argparse
import hashlib
import json
import re
from pathlib import Path


def digest(path):
    return hashlib.sha256(path.read_bytes()).hexdigest()


def declared_version(path):
    if not path or not path.is_file():
        return None
    match = re.search(r'(?mi)^\s*\*?\s*Version:\s*([^\r\n]+)', path.read_text(errors='replace'))
    return match.group(1).strip() if match else None


def classify(live_hashes, mu_dir, native_dirs, live_dir=None, live_native_dir=None):
    source = {p.name: digest(p) for p in mu_dir.glob('*.php') if p.is_file() and not p.is_symlink()}
    native = {}
    for directory in native_dirs:
        if not directory.exists():
            continue
        for path in directory.rglob('*.php'):
            if path.is_file() and not path.is_symlink() and not any(part in ('tests', 'vendor', 'backup', 'legacy-mu-tree') for part in path.parts):
                native.setdefault(digest(path), []).append(str(path))
    live_native = {}
    if live_native_dir is not None:
        for path in live_native_dir.glob('*.php'):
            if path.is_file() and not path.is_symlink():
                live_native[path.name] = digest(path)
    rows = []
    for name, sha in sorted(live_hashes.items()):
        if not name.endswith('.php') or '/' in name or len(sha) != 64 or any(c not in '0123456789abcdef' for c in sha):
            raise ValueError('INVALID_LIVE_HASH_ROW')
        match = sorted(native.get(sha, []))
        state = ('native_exact_candidate' if match else 'source_same' if source.get(name) == sha
                 else 'source_changed' if name in source else 'live_only')
        live_path = live_dir / name if live_dir is not None else None
        if live_dir is not None and (not live_path.is_file() or digest(live_path) != sha):
            raise ValueError('LIVE_SNAPSHOT_HASH_DRIFT:' + name)
        live_version = declared_version(live_path)
        source_version = declared_version(mu_dir / name)
        version_relation = ('unavailable' if not live_version or not source_version else
                            'same' if live_version == source_version else 'different')
        live_native_match = name in live_native and live_native[name] == sha
        rows.append({'file': name, 'sha256': sha, 'state': state, 'native_exact_candidates': match,
                     'live_native_exact_match': live_native_match,
                     'live_native_same_name': name in live_native,
                     'live_version': live_version, 'source_version': source_version,
                     'version_relation': version_relation,
                     'review_priority': 'protected' if name == '003-mad4b-lifecycle-access.php' else
                         'source_conflict' if state == 'source_changed' else 'ownership_review',
                     'source_same_name': name in source, 'source_sha256': source.get(name),
                     'native_owner_verified': False, 'retirement_authorized': False})
    return {'schema': 'central-mu-live-source-drift.v1', 'live_total': len(rows),
            'source_total': len(source), 'live_native_total': len(live_native), 'source_only': sorted(set(source)-set(live_hashes)),
            'rows': rows, 'mutations': 'none', 'retirement_authorized': 0}


def main():
    parser = argparse.ArgumentParser()
    parser.add_argument('--live-sha256', type=Path, required=True)
    parser.add_argument('--wp-content', type=Path, required=True)
    parser.add_argument('--output', type=Path, required=True)
    parser.add_argument('--live-snapshot', type=Path)
    parser.add_argument('--live-native-snapshot', type=Path)
    args = parser.parse_args()
    hashes = {}
    for line in args.live_sha256.read_text().splitlines():
        sha, name = line.split(maxsplit=1)
        name = Path(name).name
        if name in hashes:
            raise ValueError('DUPLICATE_LIVE_FILE:' + name)
        hashes[name] = sha
    root = args.wp_content
    result = classify(hashes, root/'mu-plugins', [root/'plugins/mad4b-platform', root/'plugins/mad4b-experience'], args.live_snapshot, args.live_native_snapshot)
    args.output.write_text(json.dumps(result, indent=2) + '\n')
    from collections import Counter
    print(json.dumps({'live': result['live_total'], 'source': result['source_total'],
                      'states': dict(Counter(x['state'] for x in result['rows'])),
                      'source_only': len(result['source_only']), 'live_native': result['live_native_total'],
                      'live_native_exact': sum(x['live_native_exact_match'] for x in result['rows'])}))


if __name__ == '__main__':
    main()
