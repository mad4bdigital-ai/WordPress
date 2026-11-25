"""Source-only CREATE lifecycle contract for review by the original publisher.

Not registered for execution, no signed authority or production executor.
The original publisher may expose read-only preflight.
The plan cannot be consumed as an original v1 replacement plan.
"""
from pathlib import Path
import native_host_source_ownership as owner
import host_source_lifecycle_review as review

CONTRACT='mad4b.native-host-source-create-candidate.v2'
REQUEST='mad4b.native-host-source-create-review-request.v2'
FORMATS={'.py':0o600}

def create_candidate(catalog,commit,owner_id,files):
    owner.catalog_data_validate(catalog)
    entry=catalog['owners'].get(owner_id)
    if not entry:
        raise ValueError('OWNER_NOT_ENROLLED')
    root=Path(entry['target_root'])
    result=review.review(catalog,commit,str(root),files)
    rows=[]
    for row in result['files']:
        if row['owner_id']!=owner_id or row['action']!='CREATE':
            raise ValueError('EXACT_CLAIM_AND_ABSENCE_REQUIRED')
        ext=Path(row['target']).suffix
        if ext not in FORMATS or Path(row['source']).suffix!=ext:
            raise ValueError('CREATE_FORMAT_NOT_QUALIFIED')
        rows.append({'source':row['source'],'target':row['target'],
                     'source_sha256':row['source_sha256'],
                     'expected_before':{'state':'ABSENT'},
                     'mode':FORMATS[ext]})
    plan={'contract':CONTRACT,'owner_id':owner_id,'scope':entry['scope'],
          'owner_catalog_sha256':owner.digest(owner.canon(catalog)),
          'git_commit':commit,'target_root':str(root),
          'original_lock_paths':sorted(entry['locks']),
          'files':rows,'publication_authorized':False,
          'execution_enabled':False}
    plan['plan_sha256']=owner.digest(owner.canon(plan))
    return plan

def verify_candidate(plan,catalog):
    if not isinstance(plan,dict) or plan.get('contract')!=CONTRACT:
        raise ValueError('CREATE_CONTRACT_INVALID')
    rows=[{k:r[k] for k in ('source','target')}|{'sha256':r['source_sha256']} for r in plan['files']]
    if create_candidate(catalog,plan['git_commit'],plan['owner_id'],rows)!=plan:
        raise ValueError('CREATE_PLAN_DRIFT')

def plan_request(request,catalog):
    if (not isinstance(request,dict) or
        set(request)!={'contract','git_commit','owner_id','files'} or
        request['contract']!=REQUEST or not isinstance(request['owner_id'],str)):
        raise ValueError('CREATE_REVIEW_REQUEST_INVALID')
    return create_candidate(catalog,request['git_commit'],request['owner_id'],request['files'])
