#!/usr/bin/env python3
"""Compare historical test observations to current observed inputs, never certify reuse."""
import argparse
import hashlib
import json
from pathlib import Path
import re
from runtime_source_inventory import canonical_sha256,dependency_graph

RECEIPT_CONTRACT='mad4b.observed-isolated-test-execution.v1'
INVENTORY_CONTRACT='mad4b.reconciliation-runtime-source-observation.v1'

def digest(value):
    return isinstance(value,str) and re.fullmatch(r'[a-f0-9]{64}',value) is not None

def named_files(value):
    if not isinstance(value,list) or not value or any(not isinstance(n,str) or
            not re.fullmatch(r'[A-Za-z0-9_-][A-Za-z0-9_.-]*[.]py',n) for n in value):
        raise ValueError('INVALID_TEST_NAMES')
    if len(set(value))!=len(value):raise ValueError('DUPLICATE_TEST_NAMES')
    return sorted(value)

def review(receipt,observation,environment,output_bytes):
    if receipt.get('contract')!=RECEIPT_CONTRACT or observation.get('contract')!=INVENTORY_CONTRACT:
        raise ValueError('CONTRACT_MISMATCH')
    tests=named_files(receipt.get('tests'))
    old=receipt.get('input_files')
    fingerprints=receipt.get('observed_test_fingerprints')
    historical_environment=receipt.get('environment_observation')
    if not isinstance(old,dict) or not old or any(not isinstance(n,str) or not digest(h) for n,h in old.items()):
        raise ValueError('INVALID_RECEIPT_INPUTS')
    if not isinstance(fingerprints,dict) or set(fingerprints)!=set(tests) or not all(
            isinstance(row,dict) and digest(row.get('observed_input_sha256')) for row in fingerprints.values()):
        raise ValueError('INVALID_RECEIPT_FINGERPRINTS')
    if not isinstance(historical_environment,dict) or not isinstance(environment,dict):
        raise ValueError('INVALID_ENVIRONMENT_OBSERVATION')
    old_env=canonical_sha256(historical_environment)
    new_env=canonical_sha256(environment)
    global_reasons=[]
    if old_env!=receipt.get('environment_observation_sha256'):
        global_reasons.append('HISTORICAL_ENVIRONMENT_DIGEST_MISMATCH')
    if old_env!=new_env:global_reasons.append('ENVIRONMENT_OBSERVATION_CHANGED')
    if hashlib.sha256(output_bytes).hexdigest()!=receipt.get('output_sha256'):
        global_reasons.append('HISTORICAL_OUTPUT_DIGEST_MISMATCH')
    if (receipt.get('state')!='PASS' or type(receipt.get('exit_code')) is not int or
        receipt['exit_code']!=0 or type(receipt.get('expected_test_count')) is not int or
        receipt['expected_test_count']<1):
        global_reasons.append('HISTORICAL_PASS_NOT_RECORDED')
    if receipt.get('source_readback_matches') is not True or receipt.get('fixture_readback_matches') is not True:
        global_reasons.append('HISTORICAL_READBACK_NOT_RECORDED')
    if receipt.get('result_reuse_authorized') is not False or receipt.get('production_authorized') is not False:
        global_reasons.append('RECEIPT_AUTHORITY_FIELDS_INVALID')
    rows=observation['files']
    current={r['file']:r for r in rows}
    if len(current)!=len(rows):raise ValueError('DUPLICATE_CURRENT_INPUT')
    graph=observation['dependency_graph']
    # Derive the observation from the file rows and supplied environment.
    # A digest copied from a report cannot establish that binding by itself.
    derived=dependency_graph(rows,new_env)
    impact=derived['impact'];current_fingerprints=derived['test_input_fingerprints']
    reported_impact=graph['impact']
    reported_fingerprints=graph['test_input_fingerprints']
    union=set()
    results=[]
    for test in tests:
        reasons=list(global_reasons)
        closure={test,*impact.get(test,{}).get('dependencies',[])}
        union.update(closure)
        if test not in current or current[test].get('role')!='test':
            reasons.append('TEST_NOT_OBSERVED')
        missing=sorted(n for n in closure if n not in current or not digest(current[n].get('sha256')))
        added=sorted(closure-old.keys())
        changed=sorted(n for n in closure&old.keys() if n in current and current[n].get('sha256')!=old[n])
        if missing:reasons.append('CURRENT_INPUT_UNOBSERVED')
        if added:reasons.append('INPUT_SET_EXPANDED')
        if changed:reasons.append('INPUT_BYTES_CHANGED')
        fp=current_fingerprints.get(test,{})
        reported_fp=reported_fingerprints.get(test,{})
        if reported_impact.get(test)!=impact.get(test):
            reasons.append('CURRENT_DEPENDENCY_GRAPH_MISMATCH')
        if reported_fp!=fp:
            reasons.append('CURRENT_FINGERPRINT_ENVIRONMENT_BINDING_MISMATCH')
        if fp.get('observed_input_sha256')!=fingerprints[test]['observed_input_sha256']:
            reasons.append('OBSERVED_TEST_FINGERPRINT_CHANGED')
        if reported_fp.get('environment_digest_supplied') is not True:
            reasons.append('CURRENT_ENVIRONMENT_DIGEST_NOT_SUPPLIED')
        results.append({'test':test,'reasons':reasons,'added_inputs':added,'changed_inputs':changed,
                        'unobserved_inputs':missing,'state':'RETEST_INDICATED' if reasons else 'OBSERVED_INPUTS_MATCH',
                        'test_result_reuse_authorized':False})
    removed=sorted(old.keys()-union)
    if removed:
        for row in results:
            row['reasons'].append('HISTORICAL_INPUT_SET_CONTRACTED')
            row['state']='RETEST_INDICATED'
    return {'contract':'mad4b.runtime-test-receipt-review.v1','tests':results,
            'historical_input_count':len(old),'current_observed_input_count':len(union),
            'removed_historical_inputs':removed,
            'matched_observation_count':sum(row['state']=='OBSERVED_INPUTS_MATCH' for row in results),
            'retest_indicated_count':sum(row['state']=='RETEST_INDICATED' for row in results),
            'receipt_origin_authenticated':False,'environment_complete':False,
            'dependency_coverage_complete':False,'full_regression_required':True,
            'result_reuse_authorized':False,'production_authorized':False}

def main():
    parser=argparse.ArgumentParser(description=__doc__)
    for name in ('receipt','observation','environment','output'):
        parser.add_argument('--'+name,type=Path,required=True)
    args=parser.parse_args()
    print(json.dumps(review(json.loads(args.receipt.read_text()),
          json.loads(args.observation.read_text()),json.loads(args.environment.read_text()),
          args.output.read_bytes()),sort_keys=True))

if __name__=='__main__':main()
