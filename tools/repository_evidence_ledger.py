#!/usr/bin/env python3
"""Persistent repository planning evidence, never an execution or release grant."""
import argparse
import hashlib
import json
import re
import sqlite3
from pathlib import Path

CONTRACT = 'mad4b.incremental-plugin-qualification-plan.v1'
SHA = re.compile(r'[0-9a-f]{40}')
DIGEST = re.compile(r'[0-9a-f]{64}')


def encode(value):
    return json.dumps(value, sort_keys=True, separators=(',', ':'), allow_nan=False)


def digest(value):
    return hashlib.sha256(encode(value).encode()).hexdigest()


def validate(plan):
    if not isinstance(plan, dict) or plan.get('contract') != CONTRACT:
        raise ValueError('unsupported qualification plan')
    for field in ('base', 'head'):
        if not isinstance(plan.get(field), str) or not SHA.fullmatch(plan[field]):
            raise ValueError('exact revision required')
    for field in ('authorizing', 'release_authorized', 'deployment_authorized',
                  'complete_dependency_coverage', 'package_verification_performed'):
        if plan.get(field) is not False:
            raise ValueError('plan must be non-authorizing and incomplete')
    if (plan.get('mandatory_ci_unchanged') is not True or
            plan.get('tests_skipped') != [] or plan.get('tests_passed_by_this_plan') != []):
        raise ValueError('plan must preserve mandatory CI')
    identity = {k: v for k, v in plan.items() if k != 'plan_sha256'}
    if plan.get('plan_sha256') != digest(identity):
        raise ValueError('qualification plan digest mismatch')
    rows = plan.get('components')
    if not isinstance(rows, list):
        raise ValueError('component inventory missing')
    names = set()
    for row in rows:
        if (not isinstance(row, dict) or not isinstance(row.get('plugin'), str)
                or not row['plugin'] or row['plugin'] in names
                or row.get('release_authorized') is not False):
            raise ValueError('invalid component inventory')
        names.add(row['plugin'])
    return plan


def observations(plan):
    # Cross-head matching is intentionally conservative. Dependency and test
    # observations are shared inputs; source-only evidence is not live parity.
    context = {k: plan.get(k) for k in (
        'dependency_observation', 'baseline_dependency_observation_sha256',
        'regression_mapping', 'mapping_gaps', 'unscoped_changed_paths',
        'observed_dependency_issue_components')}
    return {row['plugin']: digest({'component': row, 'context': context})
            for row in plan['components']}


class Ledger:
    def __init__(self, path):
        self.db = sqlite3.connect(str(path), timeout=30)
        self.db.execute('PRAGMA foreign_keys=ON')
        version = self.db.execute('PRAGMA user_version').fetchone()[0]
        if version not in (0, 1, 2):
            self.db.close()
            raise ValueError('unsupported evidence ledger schema')
        with self.db:
            self.db.execute('CREATE TABLE IF NOT EXISTS plans ('
                            'digest TEXT PRIMARY KEY, base TEXT NOT NULL, '
                            'head TEXT NOT NULL, payload TEXT NOT NULL)')
            self.db.execute('CREATE TABLE IF NOT EXISTS observations ('
                            'plan_digest TEXT NOT NULL REFERENCES plans(digest), '
                            'component TEXT NOT NULL, fingerprint TEXT NOT NULL, '
                            'PRIMARY KEY(plan_digest, component))')
            self.db.execute('CREATE INDEX IF NOT EXISTS observation_lookup '
                            'ON observations(component, fingerprint)')
            self.db.execute('CREATE TABLE IF NOT EXISTS regression_receipts ('
                            'digest TEXT PRIMARY KEY, plan_digest TEXT NOT NULL REFERENCES plans(digest), '
                            'payload TEXT NOT NULL)')
            self.db.execute('PRAGMA user_version=2')

    def close(self):
        self.db.close()

    def read(self, key):
        row = self.db.execute('SELECT payload, base, head FROM plans WHERE digest=?',
                              (key,)).fetchone()
        if row is None:
            return None
        plan = validate(json.loads(row[0]))
        if (plan['plan_sha256'], plan['base'], plan['head']) != (key, row[1], row[2]):
            raise ValueError('stored plan identity mismatch')
        return plan

    def record(self, plan):
        validate(plan)
        key = plan['plan_sha256']
        current = observations(plan)
        self.db.execute('BEGIN IMMEDIATE')
        try:
            previous = self.read(key)
            if previous is not None and encode(previous) != encode(plan):
                raise ValueError('stored plan content mismatch')
            matches = []
            for name, fingerprint in sorted(current.items()):
                candidates = []
                for (prior_key,) in self.db.execute(
                        'SELECT plan_digest FROM observations WHERE component=? '
                        'AND fingerprint=? AND plan_digest<>? ORDER BY plan_digest',
                        (name, fingerprint, key)):
                    prior = self.read(prior_key)
                    if prior is None or observations(prior).get(name) != fingerprint:
                        raise ValueError('stored component observation mismatch')
                    candidates.append({'plan_sha256': prior_key, 'head': prior['head'],
                                       'base': prior['base']})
                matches.append({'plugin': name, 'observation_sha256': fingerprint,
                                'historical_matches': candidates,
                                'state': 'HISTORICAL_OBSERVATION_MATCH' if candidates
                                         else 'NEW_OBSERVATION',
                                'execution_reuse_authorized': False})
            if previous is None:
                self.db.execute('INSERT INTO plans VALUES (?, ?, ?, ?)',
                                (key, plan['base'], plan['head'], encode(plan)))
                self.db.executemany('INSERT INTO observations VALUES (?, ?, ?)',
                                    [(key, n, f) for n, f in sorted(current.items())])
            else:
                stored = dict(self.db.execute(
                    'SELECT component, fingerprint FROM observations WHERE plan_digest=?', (key,)))
                if stored != current:
                    raise ValueError('stored observation inventory mismatch')
            count = self.db.execute('SELECT COUNT(*) FROM plans').fetchone()[0]
            self.db.commit()
        except Exception:
            self.db.rollback()
            raise
        return {'contract': 'mad4b.repository-evidence-ledger-receipt.v1',
                'plan_sha256': key, 'base': plan['base'], 'head': plan['head'],
                'state': 'EXACT_PLAN_ALREADY_RECORDED' if previous is not None else 'PLAN_RECORDED',
                'stored_plan_count': count, 'components': matches,
                'evidence_integrity_only': True, 'historical_evidence_is_not_attestation': True,
                'mandatory_ci_unchanged': True, 'operations_skipped': [],
                'live_readback_required': True, 'release_authorized': False,
                'deployment_authorized': False, 'authorizing': False}


    def record_regressions(self, plan_key, receipt):
        """Retain original CI receipts as supplied historical evidence only."""
        self.db.execute('BEGIN IMMEDIATE')
        try:
            plan = self.read(plan_key)
            if plan is None:
                raise ValueError('qualification plan not recorded')
            if (not isinstance(receipt, dict)
                    or receipt.get('contract') != 'mad4b.readiness-executed-regressions.v1'
                    or receipt.get('source') != 'CURRENT_CI_SUBPROCESS_EXECUTION'
                    or receipt.get('exact_head_sha') != plan['head']
                    or receipt.get('authorizing') is not False
                    or receipt.get('live_evidence_verified') is not False
                    or receipt.get('production_authorized') is not False):
                raise ValueError('regression receipt identity or authority mismatch')
            tests = receipt.get('tests')
            if not isinstance(tests, list):
                raise ValueError('regression result inventory missing')
            seen = set()
            passed = 0
            for row in tests:
                if not isinstance(row, dict):
                    raise ValueError('invalid regression result')
                path = row.get('path')
                outcome = row.get('result')
                output = row.get('output_tail_sha256')
                if (not isinstance(path, str) or not path or path.startswith('/')
                        or '..' in path.split('/') or path in seen
                        or outcome not in ('PASS', 'FAIL')
                        or type(row.get('return_code')) is not int
                        or (outcome == 'PASS' and row['return_code'] != 0)
                        or not isinstance(output, str) or not DIGEST.fullmatch(output)):
                    raise ValueError('invalid or duplicate regression result')
                seen.add(path)
                passed += outcome == 'PASS'
            expected = ('NO_NEW_MAPPED_TESTS' if not tests else
                        'PASS_ALL_MAPPED_TESTS' if passed == len(tests) else 'FAIL_MAPPED_TESTS')
            if (type(receipt.get('required_count')) is not int or receipt['required_count'] != len(tests)
                    or type(receipt.get('passed_count')) is not int or receipt['passed_count'] != passed
                    or receipt.get('status') != expected):
                raise ValueError('regression receipt counts or status mismatch')
            key = digest({'plan_sha256': plan_key, 'receipt': receipt})
            prior = self.db.execute('SELECT plan_digest, payload FROM regression_receipts WHERE digest=?',
                                    (key,)).fetchone()
            if prior is not None and prior != (plan_key, encode(receipt)):
                raise ValueError('stored regression receipt mismatch')
            if prior is None:
                self.db.execute('INSERT INTO regression_receipts VALUES (?, ?, ?)',
                                (key, plan_key, encode(receipt)))
            self.db.commit()
        except Exception:
            self.db.rollback()
            raise
        return {'contract': 'mad4b.repository-regression-receipt-observation.v1',
                'receipt_sha256': key, 'plan_sha256': plan_key,
                'exact_head_sha': plan['head'], 'reported_status': expected,
                'reported_passed_count': passed, 'reported_required_count': len(tests),
                'state': 'RECEIPT_ALREADY_RECORDED' if prior is not None else 'RECEIPT_RECORDED',
                'origin_verified': False, 'current_execution_verified': False,
                'mandatory_ci_unchanged': True, 'tests_skipped': [],
                'authorizing': False, 'production_authorized': False}


def main():
    p = argparse.ArgumentParser(description=__doc__)
    p.add_argument('--ledger', type=Path, required=True)
    p.add_argument('--plan', type=Path, required=True)
    p.add_argument('--prior-plan', type=Path, action='append', default=[])
    p.add_argument('--regression-receipt', type=Path, action='append', default=[])
    args = p.parse_args()
    ledger = Ledger(args.ledger)
    try:
        for prior in args.prior_plan:
            ledger.record(json.loads(prior.read_text(encoding='utf-8')))
        result = ledger.record(json.loads(args.plan.read_text(encoding='utf-8')))
        result['regression_receipt_observations'] = [
            ledger.record_regressions(result['plan_sha256'], json.loads(path.read_text(encoding='utf-8')))
            for path in args.regression_receipt]
        print(json.dumps(result, indent=2, sort_keys=True))
    finally:
        ledger.close()


if __name__ == '__main__':
    main()
