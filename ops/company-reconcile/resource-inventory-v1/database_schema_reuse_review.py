"""Review table-level historical evidence against a fresh structural observation."""
import argparse,collections,gzip,hashlib,json,re,subprocess,time,os,io
from pathlib import Path
from compare import digest
from database_schema_census import validate,CensusDeferred
from database_schema_capture import combined_observation,available_read,check_scope,physical_name
from database_schema_batch_plan import plan
from database_schema_batch_progress import observed_key,read_bundle
from database_historical_backup import open_private,stamp
import live_inventory as live

def read_restore_evidence(bundle,lab):
    receipt,artifact=read_bundle(bundle)
    with open_private(bundle/'schema.sql.gz',1024*1024) as f:
        before=stamp(os.fstat(f.fileno()))
        data=f.read()
        if stamp(os.fstat(f.fileno()))!=before:raise ValueError('ARTIFACT_CHANGED')
    if hashlib.sha256(data).hexdigest()!=artifact['artifact_sha256']:
        raise ValueError('ARTIFACT_CHANGED')
    with gzip.GzipFile(fileobj=io.BytesIO(data)) as stream:
        raw=stream.read(1024*1024+1)
    if not 0<len(raw)<=1024*1024:raise ValueError("SCHEMA_ARTIFACT_SIZE_INVALID")
    with open_private(lab,65536) as f:
        before=stamp(os.fstat(f.fileno()))
        log=f.read()
        if stamp(os.fstat(f.fileno()))!=before:raise ValueError('RESTORE_LOG_CHANGED')
    fields={}
    for line in log.decode('ascii').splitlines():
        key,sep,value=line.partition('=')
        if not sep or key in fields:raise ValueError('RESTORE_LOG_INVALID')
        fields[key]=value
    if (set(fields)!={'RESTORED_TABLE_COUNT','RESTORED_ROW_COUNT','REDUMP_SHA256','EXACT_SCHEMA_REDUMP_MATCH'}
        or fields['RESTORED_TABLE_COUNT']!=str(len(receipt['tables']))
        or fields['RESTORED_ROW_COUNT']!='0'
        or fields['EXACT_SCHEMA_REDUMP_MATCH']!='true'
        or fields['REDUMP_SHA256']!=hashlib.sha256(raw).hexdigest()):
        raise ValueError('RESTORE_LOG_ARTIFACT_MISMATCH')
    return receipt,artifact,hashlib.sha256(log).hexdigest()

def review(identity,snapshot,prefix,metadata_budget,evidence):
    validate(snapshot,identity)
    matches=collections.defaultdict(list);unmatched=[]
    for receipt,artifact,lab_digest in evidence:
        observed_key(identity,receipt,artifact)
        if not re.fullmatch('[a-f0-9]{64}',lab_digest):raise ValueError('RESTORE_LOG_DIGEST_INVALID')
        if receipt.get('physical_tables')!=[prefix+t for t in receipt['tables']]:
            raise ValueError('CAPTURE_PREFIX_MISMATCH')
        for name,sha in receipt['observed_schema_sha256_by_table'].items():
            record={'table':name,'artifact_sha256':artifact['artifact_sha256'],
                    'receipt_sha256':digest(receipt),'restore_log_sha256':lab_digest}
            row=snapshot['tables'].get(name)
            if row is None or row['table'].get('TABLE_TYPE')!='BASE TABLE' or digest(row)!=sha:
                unmatched.append(record);continue
            physical_name(prefix,name,snapshot)
            matches[name].append(record)
    candidates={n:rows[0] for n,rows in matches.items() if len(rows)==1}
    ambiguous=[{'table':n,'evidence':rows} for n,rows in sorted(matches.items()) if len(rows)>1]
    remaining=dict(snapshot,tables={n:r for n,r in snapshot['tables'].items() if n not in candidates})
    remainder=plan(identity,remaining,prefix,metadata_budget)
    if len(candidates)+remainder['observed_tables']!=len(snapshot['tables']):
        raise ValueError('REUSE_COVERAGE_MISMATCH')
    return {'contract':'mad4b.database.schema-table-reuse-review.v1','target':identity,
            'snapshot_sha256':digest(snapshot),'observed_tables':len(snapshot['tables']),
            'matching_historical_schema_candidates':len(candidates),
            'candidate_evidence':[candidates[n] for n in sorted(candidates)],
            'ambiguous_evidence':ambiguous,'unmatched_evidence':unmatched,
            'remaining_review_plan':remainder,
            'current_observed_metadata_matches':bool(candidates),'signed_restore_provenance_verified':False,
            'current_native_target_reverified':False,'complete_schema_verified':False,
            'skip_capture_authorized':False,'authorizing':False,'mutation_performed':False}

def main():
    p=argparse.ArgumentParser()
    p.add_argument('--company',required=True);p.add_argument('--metadata-budget-bytes',type=int,required=True)
    p.add_argument('--bundle',required=True,type=Path);p.add_argument('--restore-log',required=True,type=Path)
    a=p.parse_args();deadline=time.monotonic()+120
    evidence=[read_restore_evidence(a.bundle,a.restore_log)]
    try:
        identity=available_read(live.registered_environments,deadline)[a.company+':staging']
        m,policy=live.host_reader();binding=live.local_bindings(m).get(a.company+':staging')
        check_scope(identity,policy)
        wp,snapshot=available_read(lambda:combined_observation(identity,policy,binding),deadline)
    except (CensusDeferred,subprocess.CalledProcessError) as exc:
        if isinstance(exc,subprocess.CalledProcessError) and exc.returncode!=75:raise
        print(json.dumps({'state':'DEFERRED','authorizing':False,'mutation_performed':False}));return 75
    print(json.dumps(review(identity,snapshot,wp['table_prefix'],a.metadata_budget_bytes,evidence),indent=2))
    return 0
if __name__=='__main__':raise SystemExit(main())
