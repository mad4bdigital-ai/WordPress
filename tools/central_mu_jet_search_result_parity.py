#!/usr/bin/env python3
"""Compare observed Jet Search result identity without volatile browser host/port."""
import argparse
import hashlib
import json
import re
from pathlib import Path
from urllib.parse import urlsplit


def signature(payload):
    if payload.get('success') is not True or not isinstance(payload.get('data'), dict):
        raise ValueError('unsuccessful Jet Search response')
    data = payload['data']
    if data.get('error') not in (False, None):
        raise ValueError('Jet Search returned error')
    items = data.get('listing_items')
    count = data.get('post_count')
    if not isinstance(items, list) or not items or type(count) is not int or count != len(items):
        raise ValueError('missing, empty, or inconsistent search results')
    links = []
    for item in items:
        if not isinstance(item, str):
            raise ValueError('invalid result item')
        urls = re.findall(r'href=["\']([^"\']+)', item)
        paths = sorted(set((urlsplit(url).path or '/') + ('?' + urlsplit(url).query if urlsplit(url).query else '') for url in urls))
        if not paths or not any('/tours-and-activities/' in path for path in paths):
            raise ValueError('result item lacks tour destination')
        links.append(paths)
    digest = hashlib.sha256(json.dumps(links, sort_keys=True).encode()).hexdigest()
    return {'post_count': count, 'items': len(items), 'normalized_link_digest': digest}


def main():
    p = argparse.ArgumentParser()
    p.add_argument('--reference', type=Path, required=True)
    p.add_argument('--variant', type=Path, required=True)
    p.add_argument('--output', type=Path, required=True)
    a = p.parse_args()
    try:
        ref = signature(json.loads(a.reference.read_text()))
        var = signature(json.loads(a.variant.read_text()))
        match = ref == var
        result = {'schema': 'mad4b.jet-search-result-parity.v1', 'status': 'PASS' if match else 'HOLD', 'reference': ref, 'variant': var, 'result_identity_parity': match, 'full_html_parity': False, 'release_authorized': False}
    except (ValueError, KeyError, TypeError, json.JSONDecodeError) as e:
        result = {'schema': 'mad4b.jet-search-result-parity.v1', 'status': 'HOLD', 'error': str(e), 'release_authorized': False}
    a.output.write_text(json.dumps(result, indent=2) + '\n')
    print(json.dumps(result))
    raise SystemExit(0 if result['status'] == 'PASS' else 2)


if __name__ == '__main__':
    main()
