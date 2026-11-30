"""Offline consistency checks for declared transactional capture evidence.
No capture, restore, authority creation, or assertion of atomic DDL exclusion.
"""
import re
from compare import digest
from database_schema_census import validate
from database_transactional_readiness import review as readiness
from database_historical_backup import inspect_artifact

CONTRACT='mad4b.database.transactional-capture-evidence.v1'
HASH=re.compile(r'[a-f0-9]{64}')

def review(identity,before,after,receipt,artifact):
    validate(before,identity);validate(after,identity)
    if not isinstance(receipt,dict) or receipt.get('contract')!=CONTRACT or receipt.get('target')!=identity or receipt.get('authorizing') is not False:
        raise ValueError('TRANSACTIONAL_RECEIPT_BINDING_INVALID')
    if receipt.get('before_sha256')!=digest(before) or receipt.get('after_sha256')!=digest(after):
        raise ValueError('TRANSACTIONAL_OBSERVATION_BINDING_INVALID')
    if digest(before)!=digest(after):
        raise ValueError('TRANSACTIONAL_STRUCTURAL_DRIFT')
    names=receipt.get('tables')
    if not isinstance(names,list) or not names or any(not isinstance(n,str) or not re.fullmatch('[A-Za-z0-9_]{1,64}',n) for n in names) or len(set(names))!=len(names):
        raise ValueError('TRANSACTIONAL_EXACT_SCOPE_REQUIRED')
    rows={x['table']:x for x in readiness(identity,before)['tables']}
    for n in names:
        r=rows.get(n)
        if r is None or r['state']!='INNODB_SNAPSHOT_CANDIDATE' or not set(r['declared_references'])<=set(names):
            raise ValueError('TRANSACTIONAL_SCOPE_OR_DEPENDENCY_UNQUALIFIED')
    if receipt.get('single_transaction_declared') is not True or type(receipt.get('dump_exit_code')) is not int or receipt['dump_exit_code']!=0:
        raise ValueError('TRANSACTIONAL_DUMP_NOT_SUCCESSFUL')
    if (not isinstance(artifact,dict) or artifact.get('gzip_stream_verified') is not True
        or not isinstance(artifact.get('artifact_sha256'),str) or not HASH.fullmatch(artifact['artifact_sha256'])
        or artifact['artifact_sha256']!=receipt.get('artifact_sha256')
        or type(artifact.get('compressed_bytes')) is not int or artifact['compressed_bytes']<=0
        or artifact['compressed_bytes']!=receipt.get('artifact_bytes')
        or type(artifact.get('expanded_bytes')) is not int or artifact['expanded_bytes']<=0):
        raise ValueError('TRANSACTIONAL_ARTIFACT_MISMATCH')
    return {'contract':'mad4b.database.transactional-evidence-review.v1',
            'state':'DECLARED_CAPTURE_EVIDENCE_CONSISTENT','target':identity,'table_count':len(names),
            'before_sha256':digest(before),'after_sha256':digest(after),'receipt_sha256':digest(receipt),
            'artifact_sha256':artifact['artifact_sha256'],'observed_structural_drift':False,
            'single_transaction_independently_verified':False,'ddl_exclusion_verified':False,
            'application_dependency_closure_verified':False,'signed_provenance_verified':False,
            'artifact_scope_independently_verified':False,'restore_verified':False,
            'migration_eligible':False,'authorizing':False,'mutation_performed':False}

def review_file(identity,before,after,receipt,path):
    return review(identity,before,after,receipt,inspect_artifact(path))
