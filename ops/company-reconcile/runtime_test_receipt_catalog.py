#!/usr/bin/env python3
"""Read-only catalog of explicitly supplied test evidence bundles.

Matching local bytes do not authenticate a runner, prove freshness, or allow
a required test to be skipped. Never choose an older PASS over a failure.
"""
import argparse
from collections import defaultdict, Counter
import hashlib
import json
from pathlib import Path
from runtime_source_inventory import read_stable, canonical_sha256
from runtime_test_receipt_review import review, named_files, RECEIPT_CONTRACT

def strict_json(data):
    def pairs(items):
        out={}
        for key,value in items:
            if key in out:raise ValueError('DUPLICATE_JSON_KEY')
            out[key]=value
        return out
    value=json.loads(data,object_pairs_hook=pairs)
    if not isinstance(value,dict):raise ValueError('JSON_OBJECT_REQUIRED')
    return value

def inspect_bundle(directory,observation,environment):
    root=Path(directory).absolute()
    if not root.is_dir() or any(p.is_symlink() for p in [root,*root.parents]):
        raise ValueError('UNSAFE_BUNDLE_ROOT')
    receipt_raw=read_stable(root/'receipt.json')
    output=read_stable(root/'test-output.txt')
    receipt=strict_json(receipt_raw)
    if receipt.get('contract')!=RECEIPT_CONTRACT:raise ValueError('RECEIPT_CONTRACT_MISMATCH')
    tests=named_files(receipt.get('tests'))
    result=review(receipt,observation,environment,output)
    receipt_sha=hashlib.sha256(receipt_raw).hexdigest()
    output_sha=hashlib.sha256(output).hexdigest()
    if read_stable(root/'receipt.json')!=receipt_raw or read_stable(root/'test-output.txt')!=output:
        raise ValueError('BUNDLE_CHANGED_DURING_REVIEW')
    return {'receipt_sha256':receipt_sha,'output_sha256':output_sha,
            'bundle_identity':canonical_sha256([receipt_sha,output_sha]),
            'source_observation_head':receipt.get('source_observation_head'),
            'recorded_state':receipt.get('state'),'tests':tests,'review':result,
            'receipt_origin_authenticated':False,'result_reuse_authorized':False}

def catalog(directories,observation,environment):
    bundles={};invalid=[];duplicates=0
    for i,directory in enumerate(directories):
        try:
            row=inspect_bundle(directory,observation,environment)
        except (ValueError,OSError,KeyError,TypeError):
            # Avoid printing content or paths from an invalid receipt.
            invalid.append({'input_index':i,'state':'INVALID_OR_UNOBSERVED_BUNDLE'})
            continue
        identity=row['bundle_identity']
        if identity in bundles:duplicates+=1
        else:bundles[identity]=row
    histories=defaultdict(list)
    receipt_outputs=defaultdict(set)
    for identity,row in sorted(bundles.items()):
        receipt_outputs[row['receipt_sha256']].add(row['output_sha256'])
        for item in row['review']['tests']:
            histories[item['test']].append({'bundle_identity':identity,'state':item['state'],
                'recorded_state':row['recorded_state'],'reasons':item['reasons']})
    conflicts=sorted(k for k,v in receipt_outputs.items() if len(v)>1)
    tests=[]
    for name,history in sorted(histories.items()):
        states={x['state'] for x in history}
        if states=={'OBSERVED_INPUTS_MATCH'} and not invalid and not conflicts:
            state='OBSERVED_MATCHES_ONLY'
        elif 'OBSERVED_INPUTS_MATCH' in states:
            state='MIXED_EVIDENCE_REVIEW_REQUIRED'
        else:state='RETEST_INDICATED'
        tests.append({'test':name,'state':state,'observations':history,
                      'result_reuse_authorized':False})
    return {'contract':'mad4b.runtime-test-receipt-catalog.v1',
            'bundle_count':len(bundles),'duplicate_bundle_count':duplicates,
            'invalid_bundle_count':len(invalid),'invalid_bundles':invalid,
            'receipt_output_conflicts':conflicts,
            'test_count':len(tests),'test_state_counts':dict(Counter(t['state'] for t in tests)),
            'bundles':list(bundles.values()),'tests':tests,
            'catalog_scope':'explicit_input_bundles_only','history_complete':False,
            'receipt_origin_authenticated':False,'environment_complete':False,
            'full_regression_required':True,'result_reuse_authorized':False,
            'production_authorized':False}

def main():
    parser=argparse.ArgumentParser(description=__doc__)
    parser.add_argument('--bundle',type=Path,action='append',required=True)
    parser.add_argument('--observation',type=Path,required=True)
    parser.add_argument('--environment',type=Path,required=True)
    args=parser.parse_args()
    result=catalog(args.bundle,strict_json(read_stable(args.observation)),
                   strict_json(read_stable(args.environment)))
    print(json.dumps(result,sort_keys=True))

if __name__=='__main__':main()
