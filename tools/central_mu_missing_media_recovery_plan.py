#!/usr/bin/env python3
"""Create an exact-source recovery manifest for missing isolation media.

Never download substitute images or copy from unrelated sites. All writes are to
an explicitly chosen JSON output, not WordPress or source media directories.
"""
import argparse
import json
from pathlib import Path


def build(report, *, source_root=None):
    source = Path(source_root) if source_root else None
    tasks = []
    for url in report.get('missing', []):
        if not url.startswith('/wp-content/uploads/') or '..' in Path(url).parts:
            raise ValueError('INVALID_MEDIA_PATH')
        entry = {'url_path': url, 'relative_path': url.lstrip('/'),
                 'required_destinations': ['reference', 'variant'],
                 'status': 'source_not_found', 'safe_to_restore': False}
        if source is not None:
            candidate = source / url.lstrip('/')
            if candidate.is_file():
                entry.update(status='exact_source_available', source_path=str(candidate), safe_to_restore=True)
        tasks.append(entry)
    return {'schema': 'central-mu-missing-media-recovery-plan.v1',
            'missing': len(tasks), 'exact_source_available': sum(t['safe_to_restore'] for t in tasks),
            'items': tasks, 'mutations': 'none', 'synthetic_media_allowed': False,
            'release_authorized': False}


def main():
    p = argparse.ArgumentParser()
    p.add_argument('--media-report', type=Path, required=True)
    p.add_argument('--source-root', type=Path)
    p.add_argument('--output', type=Path, required=True)
    a = p.parse_args()
    report = build(json.loads(a.media_report.read_text()), source_root=a.source_root)
    a.output.write_text(json.dumps(report, indent=2) + '\n')
    print(json.dumps({'missing': report['missing'], 'exact_source_available': report['exact_source_available']}))


if __name__ == '__main__':
    main()
