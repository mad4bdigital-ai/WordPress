#!/usr/bin/env python3
"""Join live MU ownership evidence without treating hook overlap as migration proof."""
import argparse
import json
from collections import Counter
from pathlib import Path

PROTECTED = '003-mad4b-lifecycle-access.php'

def build(plan, root_hooks, overlap, hashes):
    by_hook = {x['file']: x for x in root_hooks['files']}
    by_overlap = {x['file']: x for x in overlap['files']}
    live_hashes = hashes['hashes']
    plan_names = {x['file'] for x in plan['files']}
    if plan_names != set(live_hashes) or plan_names != set(by_hook) or plan_names != set(by_overlap):
        raise ValueError('LIVE_EVIDENCE_SCOPE_DRIFT')
    rows = []
    for item in plan['files']:
        name = item['file']
        if item['sha256'] != live_hashes[name]:
            raise ValueError('LIVE_EVIDENCE_HASH_DRIFT: ' + name)
        h = by_hook[name]
        o = by_overlap[name]
        if h['hook_callback_count'] != o['mu_callback_count']:
            raise ValueError('LIVE_EVIDENCE_CALLBACK_DRIFT: ' + name)
        # Ranking is for verification effort, never authorization to retire.
        if name == PROTECTED:
            tier = 'protected'
        elif h['hook_callback_count'] == 0:
            tier = 'bootstrap_or_indirect_behavior_review'
        elif o['shared_hooks_with_mad4b_native']:
            tier = 'native_hook_parity_review'
        else:
            tier = 'missing_native_hook_owner_review'
        rows.append({'file': name, 'sha256': item['sha256'],
                     'review_tier': tier, 'mu_callbacks': h['hook_callback_count'],
                     'native_shared_hooks': o['shared_hooks_with_mad4b_native'],
                     'candidate_native_packages': o['mad4b_candidate_packages'],
                     'blockers': item['batch_blockers'],
                     'native_owner_verified': False, 'behavioral_parity_verified': False,
                     'retirement_authorized': False})
    return {'schema': 'central-mu-runtime-evidence-admission.v1',
            'summary': {'files': len(rows), 'review_tiers': dict(Counter(x['review_tier'] for x in rows)),
                        'retirement_authorized': 0, 'hashes_verified': len(rows)},
            'files': rows, 'mutations': 'none'}

def main():
    p = argparse.ArgumentParser()
    for arg in ('plan', 'root-hooks', 'overlap', 'hashes', 'output'):
        p.add_argument('--' + arg, type=Path, required=True)
    a = p.parse_args()
    def read(path): return json.loads(path.read_text())
    result = build(read(a.plan), read(a.root_hooks), read(a.overlap), read(a.hashes))
    a.output.write_text(json.dumps(result, indent=2) + '\n')
    print(json.dumps(result['summary']))

if __name__ == '__main__':
    main()
