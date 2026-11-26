"""Compare private isolated fixture capture and restore evidence; never live authority."""
import hashlib,re
from database_historical_backup import inspect_artifact

HASH=re.compile(r'[a-f0-9]{64}')
COMMON={'schema_sha256','rows_sha256','parent_rows','child_rows','foreign_keys','table_count','artifact_sha256'}
SESSIONS={'capture_session','post_session','release_session'}

def parse(raw,capture):
    if not isinstance(raw,bytes) or not 0<len(raw)<=65536:
        raise ValueError('FIXTURE_LOG_INVALID')
    rows={}
    for line in raw.decode('ascii').splitlines():
        k,sep,v=line.partition('=')
        if not sep or k in rows:raise ValueError('FIXTURE_LOG_INVALID')
        rows[k]=v
    expected=COMMON|{'RESULT'}|(SESSIONS if capture else set())
    if set(rows)!=expected or rows['RESULT']!=('FIXTURE_CAPTURE_COMPLETE' if capture else 'FIXTURE_RESTORE_COMPLETE'):
        raise ValueError('FIXTURE_LOG_INCOMPLETE')
    for k in ('schema_sha256','rows_sha256','artifact_sha256'):
        if not HASH.fullmatch(rows[k]):raise ValueError('FIXTURE_DIGEST_INVALID')
    for k in expected-{'RESULT','schema_sha256','rows_sha256','artifact_sha256'}:
        if not re.fullmatch('[0-9]{1,12}',rows[k]):raise ValueError('FIXTURE_COUNT_INVALID')
        rows[k]=int(rows[k])
    if any(rows[k]<=0 for k in ('parent_rows','child_rows')) or rows['table_count']!=2 or rows['foreign_keys']!=1:
        raise ValueError('FIXTURE_SCOPE_INVALID')
    if capture and (rows['capture_session']<=0 or len({rows[k] for k in SESSIONS})!=1):
        raise ValueError('FIXTURE_SESSION_CHANGED')
    return rows

def review(capture_log,restore_log,source_id,restore_id,artifact):
    if not all(isinstance(x,str) and HASH.fullmatch(x) for x in (source_id,restore_id)) or source_id==restore_id:
        raise ValueError('DISTINCT_FIXTURE_CONTAINERS_REQUIRED')
    c,r=parse(capture_log,True),parse(restore_log,False)
    if any(c[k]!=r[k] for k in COMMON):raise ValueError('FIXTURE_RESTORE_MISMATCH')
    if (artifact.get('gzip_stream_verified') is not True or artifact.get('artifact_sha256')!=c['artifact_sha256']):
        raise ValueError('FIXTURE_ARTIFACT_MISMATCH')
    return {'contract':'mad4b.database.independent-fixture-restore-review.v1',
            'state':'ISOLATED_RESTORE_EVIDENCE_CONSISTENT','capture_log_sha256':hashlib.sha256(capture_log).hexdigest(),
            'restore_log_sha256':hashlib.sha256(restore_log).hexdigest(),'source_container_id':source_id,
            'restore_container_id':restore_id,'artifact_sha256':c['artifact_sha256'],
            'schema_sha256':c['schema_sha256'],'rows_sha256':c['rows_sha256'],
            'restored_rows':c['parent_rows']+c['child_rows'],'restored_tables':c['table_count'],
            'foreign_keys':c['foreign_keys'],'synthetic_only':True,'container_identity_independently_verified':False,
            'signed_provenance_verified':False,'live_restore_verified':False,'migration_eligible':False,
            'authorizing':False,'mutation_performed':False}

def review_file(capture_log,restore_log,source_id,restore_id,path):
    return review(capture_log,restore_log,source_id,restore_id,inspect_artifact(path))
