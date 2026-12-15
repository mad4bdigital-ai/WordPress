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
        if version not in (0, 1):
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
            self.db.execute('PRAGMA user_version=1')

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


def main():
    p = argparse.ArgumentParser(description=__doc__)
    p.add_argument('--ledger', type=Path, required=True)
    p.add_argument('--plan', type=Path, required=True)
    args = p.parse_args()
    ledger = Ledger(args.ledger)
    try:
        print(json.dumps(ledger.record(json.loads(args.plan.read_text(encoding='utf-8'))),
                         indent=2, sort_keys=True))
    finally:
        ledger.close()


if __name__ == '__main__':
    main()
