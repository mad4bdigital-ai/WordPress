"""Exact per-table restore consistency review; never certifies original authority."""
import re
from compare import digest
from database_plan_bound_evidence import review as capture_review
from database_independent_restore_review import review_file as fixture_review, parse as parse_fixture
from database_historical_backup import inspect_artifact

HASH=re.compile(r'[a-f0-9]{64}')
NAME=re.compile(r'[A-Za-z0-9_]{1,64}')
FIELDS={'schema_sha256','rows_sha256','row_count'}

def hash_valid(v):
    return isinstance(v,str) and HASH.fullmatch(v) is not None

def compare_tables(names,source,restored):
    if (not isinstance(names,(list,tuple)) or not names
        or any(not isinstance(n,str) or not NAME.fullmatch(n) for n in names)
        or len(set(names))!=len(names)):
        raise ValueError('RESTORE_EXACT_SCOPE_REQUIRED')
    for manifest in (source,restored):
        if not isinstance(manifest,dict) or set(manifest)!=set(names):
            raise ValueError('RESTORE_TABLE_SCOPE_MISMATCH')
        for row in manifest.values():
            if (not isinstance(row,dict) or set(row)!=FIELDS
                or not all(hash_valid(row[k]) for k in ('schema_sha256','rows_sha256'))
                or type(row['row_count']) is not int or row['row_count']<0):
                raise ValueError('RESTORE_TABLE_OBSERVATION_INVALID')
    if source!=restored:
        raise ValueError('RESTORE_TABLE_CONTENT_MISMATCH')
    return {'table_count':len(names),'row_count':sum(r['row_count'] for r in source.values()),
            'table_manifest_sha256':digest(source)}

def review(plan,identity,target,before,after,receipt,artifact,events,source,restored,record):
    cap=capture_review(plan,identity,target,before,after,receipt,artifact,events)
    compared=compare_tables(list(plan['tables']),source,restored)
    if receipt.get('table_manifest_sha256')!=compared['table_manifest_sha256']:
        raise ValueError('RESTORE_CAPTURE_MANIFEST_BINDING_MISMATCH')
    required={'contract','plan_sha256','capture_receipt_sha256','artifact_sha256',
              'source_instance_id','restore_instance_id','table_manifest_sha256',
              'authorizing'}
    if (not isinstance(record,dict) or set(record)!=required
        or record.get('contract')!='mad4b.database.declared-restore-record.v1'
        or record.get('authorizing') is not False
        or record.get('plan_sha256')!=cap['plan_sha256']
        or record.get('capture_receipt_sha256')!=cap['receipt_sha256']
        or record.get('artifact_sha256')!=cap['artifact_sha256']
        or record.get('table_manifest_sha256')!=compared['table_manifest_sha256']
        or record.get('source_instance_id')!=target['database_container_id']
        or not hash_valid(record.get('restore_instance_id'))
        or record['restore_instance_id']==record['source_instance_id']):
        raise ValueError('RESTORE_RECORD_BINDING_MISMATCH')
    return {'contract':'mad4b.database.plan-bound-restore-review.v1',
            'state':'DECLARED_RESTORE_SCOPE_EVIDENCE_CONSISTENT',
            **compared,'plan_sha256':cap['plan_sha256'],'capture_review_sha256':digest(cap),
            'restore_record_sha256':digest(record),'artifact_sha256':cap['artifact_sha256'],
            'source_snapshot_row_manifest_independently_verified':False,
            'restore_instance_independently_verified':False,'signed_provenance_verified':False,
            'restore_verified':False,'migration_eligible':False,
            'execution_authorized':False,'authorizing':False,'mutation_performed':False}

def review_file(plan,identity,target,before,after,receipt,path,events,source,restored,record):
    return review(plan,identity,target,before,after,receipt,inspect_artifact(path),events,source,restored,record)

def split_fixture(raw):
    """Only the fixed synthetic lab log format; reject repeated table observations."""
    if not isinstance(raw,bytes) or not 0<len(raw)<=65536:
        raise ValueError('FIXTURE_SCOPE_LOG_INVALID')
    lines=[];tables={}
    for line in raw.decode('ascii').splitlines():
        if line.startswith('TABLE '):
            match=re.fullmatch(r'TABLE ([A-Za-z0-9_]{1,64}) schema=([a-f0-9]{64}) rows=([a-f0-9]{64}) count=([0-9]{1,12})',line)
            if not match or match[1] in tables:raise ValueError('FIXTURE_SCOPE_LOG_INVALID')
            tables[match[1]]={'schema_sha256':match[2],'rows_sha256':match[3],'row_count':int(match[4])}
        else:lines.append(line)
    return ('\n'.join(lines)+'\n').encode(),tables

def review_fixture(capture_log,restore_log,source_id,restore_id,path):
    c,source=split_fixture(capture_log);r,restored=split_fixture(restore_log)
    fixture=fixture_review(c,r,source_id,restore_id,path)
    compared=compare_tables(['parent','child'],source,restored)
    counts=parse_fixture(c,True)
    if (compared['row_count']!=fixture['restored_rows'] or compared['table_count']!=fixture['restored_tables']
        or any(source[n]['row_count']!=counts[n+'_rows'] for n in ('parent','child'))):
        raise ValueError('FIXTURE_SCOPE_TOTAL_MISMATCH')
    return {'contract':'mad4b.database.fixture-restore-scope-review.v1',
            'state':'ISOLATED_TABLE_MANIFESTS_CONSISTENT',**compared,
            'fixture_review_sha256':digest(fixture),'artifact_sha256':fixture['artifact_sha256'],
            'synthetic_only':True,'signed_provenance_verified':False,
            'live_restore_verified':False,'authorizing':False,'mutation_performed':False}
