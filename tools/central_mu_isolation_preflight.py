#!/usr/bin/env python3
"""Generate a fail-closed isolated-bootstrap experiment plan; never mutate WordPress."""
import argparse
import json
from pathlib import Path

PROTECTED = '003-mad4b-lifecycle-access.php'

def build(admission, names, *, max_files=20):
    by_name = {x['file']: x for x in admission['files']}
    if len(by_name) != admission['summary']['files']:
        raise ValueError('DUPLICATE_ADMISSION_FILES')
    if not names or len(names) > max_files or len(names) != len(set(names)):
        raise ValueError('INVALID_BATCH_SIZE_OR_DUPLICATES')
    if set(names) - set(by_name):
        raise ValueError('UNKNOWN_LIVE_FILE')
    experiments = []
    for name in names:
        row = by_name[name]
        if name == PROTECTED or row['review_tier'] == 'protected':
            raise ValueError('PROTECTED_EARLY_MU')
        experiments.append({'file': name, 'expected_sha256': row['sha256'],
                            'baseline': 'isolated_clone_all_mu',
                            'variant': 'isolated_clone_excluding_selected_mu',
                            'compare': ['wp_boot', 'callback_identity', 'rest_routes',
                                        'shortcodes', 'cron_schedules', 'public_http'],
                            'native_candidate_packages': row['candidate_native_packages'],
                            'behavioral_parity_verified': False})
    return {'schema': 'central-mu-isolation-preflight.v1',
            'mode': 'plan_only', 'isolation_required': True,
            'live_mutation_allowed': False, 'retirement_authorized': False,
            'source_hash_check_required': True, 'experiments': experiments}

def main():
    p = argparse.ArgumentParser()
    p.add_argument('--admission', required=True, type=Path)
    p.add_argument('--output', required=True, type=Path)
    p.add_argument('--files', required=True, nargs='+')
    args = p.parse_args()
    result = build(json.loads(args.admission.read_text()), args.files)
    args.output.write_text(json.dumps(result, indent=2) + '\n')
    print(json.dumps({'planned': len(result['experiments']),
                      'live_mutation_allowed': result['live_mutation_allowed'],
                      'retirement_authorized': result['retirement_authorized']}))

if __name__ == '__main__':
    main()
