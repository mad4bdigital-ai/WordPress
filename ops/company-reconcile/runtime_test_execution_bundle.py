#!/usr/bin/env python3
"""Validate a unified, unsigned test observation envelope.

Integrity and internally consistent observations are not runner attestation.
No test execution, result reuse, or release authorization is performed here.
"""
import hashlib
from runtime_source_inventory import canonical_sha256
from runtime_test_module_observation import compare
from runtime_test_receipt_review import review

CONTRACT='mad4b.runtime-test-execution-bundle.v1'

def assemble(receipt,environment,before,after,output):
    evidence={'receipt':receipt,'environment':environment,'modules_before':before,
              'modules_after':after}
    return {'contract':CONTRACT,'evidence':evidence,
            'evidence_sha256':{name:canonical_sha256(value) for name,value in evidence.items()},
            'output_sha256':hashlib.sha256(output).hexdigest(),
            'runner_authenticated':False,'result_reuse_authorized':False,
            'production_authorized':False}

def validate(bundle,observation,output):
    if bundle.get('contract')!=CONTRACT:raise ValueError('EXECUTION_BUNDLE_CONTRACT_MISMATCH')
    evidence=bundle['evidence']
    names={'receipt','environment','modules_before','modules_after'}
    if set(evidence)!=names or set(bundle['evidence_sha256'])!=names:
        raise ValueError('EXECUTION_BUNDLE_MEMBERS_MISMATCH')
    if any(bundle.get(k) is not False for k in ('runner_authenticated','result_reuse_authorized','production_authorized')):
        raise ValueError('EXECUTION_BUNDLE_AUTHORITY_INVALID')
    reasons=[]
    for name in sorted(names):
        if canonical_sha256(evidence[name])!=bundle['evidence_sha256'][name]:
            reasons.append('EVIDENCE_DIGEST_MISMATCH:'+name)
    if hashlib.sha256(output).hexdigest()!=bundle['output_sha256']:
        reasons.append('BUNDLE_OUTPUT_DIGEST_MISMATCH')
    receipt=evidence['receipt'];environment=evidence['environment']
    if environment.get('contract')!='mad4b.observed-test-environment.v1':
        reasons.append('ENVIRONMENT_CONTRACT_MISMATCH')
    if environment.get('source_inputs')!=receipt.get('input_files'):
        reasons.append('ENVIRONMENT_SOURCE_INPUT_MISMATCH')
    if environment!=receipt.get('environment_observation'):
        reasons.append('RECEIPT_ENVIRONMENT_MISMATCH')
    if any(environment.get(k) is not False for k in ('environment_complete','runner_identity_authenticated','result_reuse_authorized')):
        reasons.append('ENVIRONMENT_AUTHORITY_OR_COMPLETENESS_INVALID')
    for key in ('modules_before','modules_after'):
        if any(evidence[key].get(k) is not False for k in ('snapshot_complete','runner_authenticated','result_reuse_authorized')):
            reasons.append('MODULE_OBSERVATION_AUTHORITY_INVALID:'+key)
    module_review=compare(evidence['modules_before'],evidence['modules_after'],receipt['input_files'])
    if not module_review['observed_input_matches']:
        reasons.append('LOADED_FIXTURE_INPUT_MISMATCH')
    if module_review['changed_module_origins']:
        reasons.append('LOADED_MODULE_ORIGIN_CHANGED')
    if module_review['removed_modules']:
        reasons.append('LOADED_MODULE_REMOVED')
    receipt_review=review(receipt,observation,environment,output)
    if receipt_review['retest_indicated_count']:
        reasons.append('RECEIPT_REVIEW_RETEST_INDICATED')
    return {'contract':'mad4b.runtime-test-execution-bundle-review.v1',
            'bundle_sha256':canonical_sha256(bundle),
            'state':'OBSERVATIONS_CONSISTENT' if not reasons else 'REVIEW_REQUIRED',
            'reasons':reasons,'receipt_review':receipt_review,'module_review':module_review,
            'runner_authenticated':False,'environment_complete':False,
            'dependency_coverage_complete':False,'full_regression_required':True,
            'result_reuse_authorized':False,'production_authorized':False}
