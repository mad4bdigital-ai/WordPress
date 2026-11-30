"""Review exact batch evidence without scheduling or authorizing execution."""
import collections
from compare import digest
from database_historical_backup import inspect_artifact,read_receipt
from database_schema_batch_plan import PROVIDER_MAX_TABLES

def index(plan):
    if (plan.get('contract')!='mad4b.database.schema-batch-plan.v1'
        or plan.get('authorizing') is not False or plan.get('mutation_performed') is not False
        or plan.get('all_resources_accounted_for') is not True):
        raise ValueError('EXACT_ADVISORY_PLAN_REQUIRED')
    batches={};names=set()
    for b in plan['batches']:
        ts=b['tables'];key=b['batch_sha256']
        if (not 0<len(ts)<=PROVIDER_MAX_TABLES or len(set(ts))!=len(ts)
            or names.intersection(ts) or key in batches):
            raise ValueError('PLAN_BATCH_SCOPE_CONFLICT')
        names.update(ts);batches[key]=b
    pending=[r['table'] for r in plan['pending_review']]
    if (len(set(pending))!=len(pending) or names.intersection(pending)
        or len(names)!=plan['planned_tables'] or len(pending)!=plan['pending_review_tables']
        or len(names)+len(pending)!=plan['observed_tables']):
        raise ValueError('PLAN_COVERAGE_MISMATCH')
    return batches

def observed_key(identity,r,a):
    if (r.get('contract')!='mad4b.database.staging-schema-capture.v2'
        or r.get('state')!='SCHEMA_ARTIFACT_CAPTURED'
        or any(r.get(k)!=identity.get(k) for k in ('site_uuid','origin','environment'))
        or r.get('schema_only') is not True or r.get('table_rows_captured') is not False
        or r.get('endpoint_observations_match') is not True
        or r.get('authorizing') is not False or r.get('mutation_performed') is not False
        or a.get('gzip_stream_verified') is not True
        or a.get('artifact_sha256')!=r.get('artifact_sha256')
        or a.get('compressed_bytes')!=r.get('artifact_bytes')):
        raise ValueError('CAPTURE_EVIDENCE_MISMATCH')
    ts=r.get('tables');hashes=r.get('observed_schema_sha256_by_table')
    if (not isinstance(ts,list) or not isinstance(hashes,dict) or len(set(ts))!=len(ts)
        or not 0<len(ts)<=PROVIDER_MAX_TABLES or set(ts)!=set(hashes)):
        raise ValueError('CAPTURE_SCOPE_MISMATCH')
    return digest({'identity':identity,'tables':hashes})

def review(plan,evidence):
    batches=index(plan);identity=plan['target'];matches=collections.defaultdict(list);unassigned=[]
    for receipt,artifact in evidence:
        key=observed_key(identity,receipt,artifact)
        row={'receipt_sha256':digest(receipt),'artifact_sha256':artifact['artifact_sha256'],
             'tables':receipt['tables']}
        if key not in batches or sorted(batches[key]['tables'])!=sorted(row['tables']):
            unassigned.append(row)
        else:matches[key].append(row)
    rows=[]
    for key,b in batches.items():
        found=matches[key]
        state=('PENDING_CAPTURE' if not found else 'CAPTURE_EVIDENCE_CONSISTENT' if len(found)==1
               else 'MULTIPLE_CAPTURE_EVIDENCE_REVIEW')
        rows.append({'batch_sha256':key,'tables':b['tables'],'state':state,'evidence':found})
    counts=collections.Counter(x['state'] for x in rows)
    observed=sum(len(x['tables']) for x in rows if x['state']=='CAPTURE_EVIDENCE_CONSISTENT')
    return {'contract':'mad4b.database.schema-batch-progress-review.v1','plan_sha256':digest(plan),
            'target':identity,'batch_state_counts':dict(counts),'batches':rows,
            'unassigned_capture_evidence':unassigned,'pending_review':plan['pending_review'],
            'tables_with_matching_capture_evidence':observed,
            'tables_without_matching_capture_evidence':plan['observed_tables']-observed,
            'current_schema_reverified':False,'restore_verified':False,
            'resume_execution_authorized':False,'authorizing':False,'mutation_performed':False}

def read_bundle(path):
    return read_receipt(path/'receipt.json'),inspect_artifact(path/'schema.sql.gz')

def capacity_review(progress,observation):
    if progress.get('contract')!='mad4b.database.schema-batch-progress-review.v1' or progress.get('authorizing') is not False:
        raise ValueError('ADVISORY_PROGRESS_REQUIRED')
    maximum=observation.get('maximum');effective=observation.get('effective')
    valid=(observation.get('contract')=='mad4b.hub.adaptive-concurrency.v1'
           and observation.get('global_scope')=='site_all_batches_all_executors'
           and observation.get('never_preempts_running_tasks') is True
           and type(maximum) is int and type(effective) is int and 0<=effective<=maximum
           and isinstance(observation.get('reason'),str))
    pending=progress['batch_state_counts'].get('PENDING_CAPTURE',0)
    return {'contract':'mad4b.database.batch-capacity-observation.v1',
            'progress_sha256':digest(progress),'capacity_observation_sha256':digest(observation),
            'state':('ORIGINAL_CAPACITY_OBSERVED' if valid else 'ORIGINAL_CAPACITY_UNAVAILABLE'),
            'observed_global_maximum':maximum if valid else None,
            'observed_global_effective':effective if valid else None,
            'reason':observation.get('reason') if valid else 'UNVERIFIED_CAPACITY_OBSERVATION',
            'pending_batches':pending,
            'available_worker_slots_verified':False,'worker_reservation_created':False,
            'execution_admitted':False,'authorizing':False,'mutation_performed':False}
