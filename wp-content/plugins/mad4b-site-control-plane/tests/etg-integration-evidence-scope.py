#!/usr/bin/env python3
"""Admit bounded non-authorizing reviews, exact-base metadata and source fingerprints."""
import argparse
import copy
import hashlib
import json
from pathlib import Path
import subprocess

G9_BOOTSTRAP_ARCHIVE = "736d2e098e3f0b9a1a28160c5b3bad60ea2dd8a4"
G9_BOOTSTRAP_SHA256 = "112451f6580d6b9fcfec20b14c8a51b35008caa355863894f0ebff1a66fed91b"
G9_BOOTSTRAP_BYTES = 69699

ROOT = Path(__file__).resolve().parents[4]
COVERAGE = 'governance/production-readiness/capability-coverage.json'
FEATURE = 'specs/007-content-intelligence-workflow-platform/feature.json'
BOOT = 'wp-content/plugins/mad4b-site-control-plane/mad4b-site-control-plane.php'
DELIVERIES = {f'specs/007-content-intelligence-workflow-platform/extensions/competitive-experience/g{i}-delivery.json' for i in range(2, 10)}

def require(value, reason):
    if not value:
        raise ValueError(reason)

def reviews_only(old, new):
    before, after = copy.deepcopy(old), copy.deepcopy(new)
    for field, keys in [('reviewed_capabilities', ('id',)), ('reviewed_changes', ('path', 'source_blob_sha'))]:
        a, b = before.pop(field), after.pop(field)
        prior = {tuple(x[k] for k in keys): x for x in a}
        current = {tuple(x[k] for k in keys): x for x in b}
        if len(current) != len(b):
            seen = set()
            duplicates = []
            for row in b:
                key = tuple(row[k] for k in keys)
                if key in seen and key not in duplicates:
                    duplicates.append(key)
                seen.add(key)
            raise ValueError('duplicate_review_key:' + field + ':' + repr(duplicates[:8]))
        for key, previous in prior.items():
            require(key in current, 'historical_review_missing:' + field + ':' + repr(key))
            require(current[key] == previous, 'historical_review_changed:' + field + ':' + repr(key))
        for row in b:
            require(row.get('status') == 'reviewed_for_ci_only' and row.get('production_authorized') is False
                    and row.get('live_evidence_required') is True and row.get('owner_role')
                    and row.get('regression_tests') and row.get('control_ids'), 'authorizing_or_incomplete_review')
    require(before == after and new.get('authorizing') is False and new.get('production_promotion_from_ci') is False,
            'coverage_policy_change_forbidden')

def fingerprints_only(old, new, source, historical_bootstrap=None, reviewed_successor=None):
    before, after = copy.deepcopy(old), copy.deepcopy(new)
    for group in ('code_paths', 'test_paths', 'spec_paths', 'workflow_paths', 'evidence_integrity'):
        a, b = before.get(group, []), after.get(group, [])
        require(len(a) == len(b), 'delivery_inventory_changed')
        for left, right in zip(a, b):
            if left == right:
                continue
            require(isinstance(left, dict) and isinstance(right, dict) and left.get('path') == right.get('path') and isinstance(left.get('path'), str) and left['path'] in (BOOT, '.github/workflows/feature-007-spec-ci.yml', 'wp-content/plugins/mad4b-site-control-plane/tests/g9-resilience-gates-runtime.php'),
                    'unexpected_delivery_binding_change')
            raw = source(left['path'])
            if (left['path'] == BOOT and historical_bootstrap is not None
                    and right.get('sha256') == G9_BOOTSTRAP_SHA256
                    and right.get('bytes') == G9_BOOTSTRAP_BYTES):
                archived = historical_bootstrap()
                require(hashlib.sha256(archived).hexdigest() == G9_BOOTSTRAP_SHA256
                        and len(archived) == G9_BOOTSTRAP_BYTES, 'g9_archive_not_exact')
                require(reviewed_successor is not None and reviewed_successor(BOOT, raw),
                        'g9_successor_not_exactly_reviewed')
            else:
                require(right.get('sha256') == hashlib.sha256(raw).hexdigest(), 'delivery_hash_not_source_derived')
                if 'bytes' in right:
                    require(right['bytes'] == len(raw), 'delivery_size_not_source_derived')
            for field in ('sha256', 'bytes'):
                left.pop(field, None)
                right.pop(field, None)
    require(before == after, 'delivery_metadata_or_acceptance_changed')

def baseline_only(old, new, base):
    before, after = copy.deepcopy(old), copy.deepcopy(new)
    require(after.pop('last_reviewed_master_parent_sha') == base, 'reviewed_base_not_exact')
    before.pop('last_reviewed_master_parent_sha')
    require(after.pop('baseline_checked_at') == before.pop('baseline_checked_at'), 'review_date_not_exact')
    require(before == after, 'feature_policy_or_acceptance_changed')

def self_test():
    row = dict(id='fixture', status='reviewed_for_ci_only', production_authorized=False,
               live_evidence_required=True, owner_role='CI reviewer', regression_tests=['test'], control_ids=['control'])
    old = dict(authorizing=False, production_promotion_from_ci=False, guarantees={'strict': True}, reviewed_capabilities=[], reviewed_changes=[])
    new = copy.deepcopy(old); new['reviewed_capabilities'].append(row); reviews_only(old, new)
    def denied(callback):
        try:
            callback()
        except ValueError:
            return
        raise AssertionError('unsafe evidence scope accepted')
    bad = copy.deepcopy(new); bad['guarantees']['strict'] = False; denied(lambda: reviews_only(old, bad))
    bad = copy.deepcopy(new); bad['reviewed_capabilities'][0]['production_authorized'] = True; denied(lambda: reviews_only(old, bad))
    denied(lambda: reviews_only(new, old))
    a = {'accepted': False, 'code_paths': [{'path': BOOT, 'sha256': 'old', 'bytes': 3}]}
    b = copy.deepcopy(a); b['code_paths'][0].update(sha256=hashlib.sha256(b'new').hexdigest(), bytes=3)
    fingerprints_only(a, b, lambda path: b'new')
    archived = b'archived'
    historical = copy.deepcopy(a)
    historical['code_paths'][0].update(sha256=G9_BOOTSTRAP_SHA256, bytes=G9_BOOTSTRAP_BYTES)
    denied(lambda: fingerprints_only(a, historical, lambda path: b'new', lambda: archived, lambda path, raw: True))
    denied(lambda: fingerprints_only(a, historical, lambda path: b'new', lambda: b'x' * G9_BOOTSTRAP_BYTES, lambda path, raw: True))
    bad = copy.deepcopy(b); bad['accepted'] = True; denied(lambda: fingerprints_only(a, bad, lambda path: b'new'))
    bad = copy.deepcopy(b); bad['code_paths'][0]['sha256'] = 'forged'; denied(lambda: fingerprints_only(a, bad, lambda path: b'new'))
    bad = copy.deepcopy(b); bad['code_paths'][0]['path'] = 'unreviewed.php'; denied(lambda: fingerprints_only(a, bad, lambda path: b'new'))
    a = {'last_reviewed_master_parent_sha': 'old', 'baseline_checked_at': 'old', 'merge_authorized': False}
    b = dict(a, last_reviewed_master_parent_sha='base')
    baseline_only(a, b, 'base')
    bad = dict(b, merge_authorized=True); denied(lambda: baseline_only(a, bad, 'base'))
    denied(lambda: baseline_only(a, b, 'other'))
    print('PASS evidence scope rejects policy/approval/history/acceptance/hash forgery')

def main():
    parser = argparse.ArgumentParser()
    parser.add_argument('--base'); parser.add_argument('--head'); parser.add_argument('--self-test', action='store_true')
    args = parser.parse_args()
    if args.self_test:
        self_test(); return
    require(args.base and args.head, 'exact_refs_required')
    def raw(ref, path):
        return subprocess.check_output(['git', 'show', ref + ':' + path], cwd=ROOT)
    paths = subprocess.check_output(['git', 'diff', '--name-only', args.base, args.head], cwd=ROOT).decode().splitlines()
    for path in paths:
        if path == COVERAGE:
            reviews_only(json.loads(raw(args.base, path)), json.loads(raw(args.head, path)))
        elif path == FEATURE:
            baseline_only(json.loads(raw(args.base, path)), json.loads(raw(args.head, path)), args.base)
        elif path in DELIVERIES:
            from historical_source_successor import is_exact_reviewed_successor
            fingerprints_only(
                json.loads(raw(args.base, path)), json.loads(raw(args.head, path)),
                lambda source: raw(args.head, source),
                historical_bootstrap=lambda: raw(G9_BOOTSTRAP_ARCHIVE, BOOT),
                reviewed_successor=lambda source, contents: is_exact_reviewed_successor(ROOT, source, contents),
            )
    print('PASS narrow ETG integration evidence scope; no grants, policy changes or acceptance promotion')

if __name__ == '__main__':
    main()
