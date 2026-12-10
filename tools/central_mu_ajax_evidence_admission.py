#!/usr/bin/env python3
"""Qualify real AJAX filter responses, never inferred from rendered HTML.

The input must contain independently captured request/response evidence from
both isolated browsers. Identical error pages or missing requests are HOLD.
"""
import argparse
import json
from pathlib import Path


def evaluate(reference, variant):
    checks = {}
    for mode, items in (('reference', reference), ('variant', variant)):
        checks[mode + ':requests_observed'] = bool(items)
        checks[mode + ':successful_filter_response'] = bool(items) and all(
            item.get('status') == 200 and item.get('filter_request') is True
            and item.get('result_count') is not None and item.get('response_digest')
            for item in items)
    def signatures(items):
        return sorted((x.get('request_key'), x.get('result_count'), x.get('response_digest')) for x in items)
    checks['filter:response_parity'] = bool(reference) and bool(variant) and signatures(reference) == signatures(variant)
    blockers = [key for key, value in checks.items() if not value]
    return {'schema': 'central-mu-ajax-evidence-admission.v1', 'checks': checks,
            'blockers': blockers, 'ajax_filter_result_parity_pass': not blockers,
            'release_authorized': False, 'mutations': 'none'}


def main():
    p = argparse.ArgumentParser()
    p.add_argument('--evidence', type=Path, required=True)
    p.add_argument('--output', type=Path, required=True)
    a = p.parse_args()
    evidence = json.loads(a.evidence.read_text())
    result = evaluate(evidence.get('reference', []), evidence.get('variant', []))
    a.output.write_text(json.dumps(result, indent=2) + '\n')
    print(json.dumps({'status': 'PASS' if not result['blockers'] else 'HOLD', 'blockers': result['blockers']}))
    raise SystemExit(0 if not result['blockers'] else 2)


if __name__ == '__main__':
    main()
