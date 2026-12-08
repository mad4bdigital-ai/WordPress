#!/usr/bin/env python3
"""Diagnose isolated media gaps, preserving source URL and content parity evidence."""
import argparse
import hashlib
import json
from pathlib import Path
from urllib.parse import unquote, urlsplit


def evaluate(reference_root, variant_root, urls):
    roots = {'reference': Path(reference_root), 'variant': Path(variant_root)}
    rows = {}
    for url in sorted(set(urls)):
        parsed = urlsplit(url)
        path = unquote(parsed.path).lstrip('/')
        if not path.startswith('wp-content/uploads/') or '..' in Path(path).parts:
            continue
        record = {}
        for mode, root in roots.items():
            file = root / path
            record[mode] = {'exists': file.is_file()}
            if file.is_file():
                record[mode]['sha256'] = hashlib.sha256(file.read_bytes()).hexdigest()
        record['parity'] = (record['reference'].get('sha256') == record['variant'].get('sha256')
                            if record['reference']['exists'] and record['variant']['exists'] else False)
        rows[parsed.path] = record
    missing = [path for path, record in rows.items() if not record['reference']['exists'] or not record['variant']['exists']]
    mismatch = [path for path, record in rows.items() if record['reference']['exists'] and record['variant']['exists'] and not record['parity']]
    return {'schema': 'central-mu-media-parity.v1', 'checked': len(rows), 'missing': missing,
            'content_mismatch': mismatch, 'items': rows, 'qualified': not missing and not mismatch,
            'release_authorized': False, 'mutations': 'none'}


def main():
    p = argparse.ArgumentParser()
    for name in ('reference-root', 'variant-root', 'urls', 'output'):
        p.add_argument('--' + name, type=Path, required=True)
    args = p.parse_args()
    data = json.loads(args.urls.read_text())
    report = evaluate(args.reference_root, args.variant_root, data['urls'])
    args.output.write_text(json.dumps(report, indent=2) + '\n')
    print(json.dumps({'checked': report['checked'], 'missing': len(report['missing']),
                      'mismatch': len(report['content_mismatch']), 'qualified': report['qualified']}))
    raise SystemExit(0 if report['qualified'] else 2)


if __name__ == '__main__':
    main()
