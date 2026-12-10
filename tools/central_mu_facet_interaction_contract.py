#!/usr/bin/env python3
"""Qualify the menu facet interaction mechanism; never waive unrelated AJAX."""
import argparse
import hashlib
import json
import re
from pathlib import Path


def evaluate(php_source, js_source, navigation, destinations):
    php = php_source.read_text()
    js = js_source.read_text()
    routes = destinations.get('routes', {})
    checks = {
        'php:vendor_permalink_generator': 'get_filtered_url(' in php and "'jet-engine'" in php,
        'php:anchor_navigation': 'mad4b-tour-tree-link' in php and 'href=' in php,
        'js:no_network_filter_interception': not re.search(r'\bfetch\s*\(|\bXMLHttpRequest\b|\.ajax\s*\(', js),
        'js:tab_only_prevent_default': bool(re.search(r"if\(tab\)\{ev\.preventDefault\(\);activateTab", js)),
        'navigation:parity': navigation.get('status') == 'PASS' and navigation.get('reference_count', 0) > 0 and navigation.get('reference_count') == navigation.get('variant_count') and navigation.get('reference_digest') == navigation.get('variant_digest'),
        'destinations:parity': bool(routes) and all(v.get('reference', {}).get('http') == '200' and v.get('variant', {}).get('http') == '200' and v.get('reference', {}).get('tour_links', 0) > 0 and v.get('reference', {}).get('link_digest') == v.get('variant', {}).get('link_digest') for v in routes.values()),
    }
    passed = all(checks.values())
    return {'schema': 'mad4b.facet-interaction-contract.v1', 'status': 'PASS' if passed else 'HOLD', 'scope': 'mad4b-tour-query-mega-menu-only', 'mechanism': 'permalink-navigation' if passed else 'unverified', 'checks': checks, 'php_sha256': hashlib.sha256(php.encode()).hexdigest(), 'js_sha256': hashlib.sha256(js.encode()).hexdigest(), 'global_ajax_waived': False, 'release_authorized': False}


def main():
    p = argparse.ArgumentParser()
    for name in ('php-source', 'js-source', 'navigation', 'destinations', 'output'):
        p.add_argument('--' + name, type=Path, required=True)
    a = p.parse_args()
    result = evaluate(a.php_source, a.js_source, json.loads(a.navigation.read_text()), json.loads(a.destinations.read_text()))
    a.output.write_text(json.dumps(result, indent=2) + '\n')
    print(json.dumps({'status': result['status'], 'checks': result['checks']}))
    raise SystemExit(0 if result['status'] == 'PASS' else 2)


if __name__ == '__main__':
    main()
