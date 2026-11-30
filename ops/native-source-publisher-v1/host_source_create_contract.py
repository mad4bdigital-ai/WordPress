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


MIXED_REQUEST='mad4b.native-host-source-mixed-review-request.v2'
MIXED_CONTRACT='mad4b.native-host-source-mixed-candidate.v2'


def mixed_candidate(request,catalog):
    # Compose the original independently verified plans, not an executable
    # transaction. A new registered execution contract is still required.
    if (not isinstance(request,dict) or
        set(request)!={'contract','git_commit','owner_id','create_files','replace_files'} or
        request['contract']!=MIXED_REQUEST):
        raise ValueError('MIXED_REVIEW_REQUEST_INVALID')
    creates=request['create_files']
    replaces=request['replace_files']
    if (not isinstance(creates,list) or not isinstance(replaces,list)
        or not creates or not replaces or len(creates)+len(replaces)>owner.MAX_FILES):
        raise ValueError('MIXED_FILE_COUNT_INVALID')
    c=create_candidate(catalog,request['git_commit'],request['owner_id'],creates)
    r=owner.create_host_plan({'contract':owner.REQUEST,
        'owner_id':request['owner_id'],'git_commit':request['git_commit'],
        'files':replaces},catalog)
    if {v['target'] for v in c['files']} & {v['target'] for v in r['files']}:
        raise ValueError('MIXED_TARGET_COLLISION')
    for key in ('owner_id','scope','git_commit','owner_catalog_sha256',
                'target_root','original_lock_paths'):
        if c[key]!=r[key]:
            raise ValueError('MIXED_PLAN_BINDING_DRIFT')
    # Original306, Master review and Original313 all bind these same
    # top-level identity fields. Keep the mixed candidate non-executable.
    binding={k:r[k] for k in ('owner_id','scope','owner_catalog_sha256',
                              'git_commit','git_root','target_root','original_lock_paths')}
    plan={'contract':MIXED_CONTRACT,'create_plan':c,'replace_plan':r,
          **binding,'execution_enabled':False,'publication_authorized':False}
    plan['plan_sha256']=owner.digest(owner.canon(plan))
    return plan


def verify_mixed_candidate_identity(plan,catalog):
    if (not isinstance(plan,dict) or
        set(plan)!={'contract','create_plan','replace_plan','execution_enabled',
                    'publication_authorized','plan_sha256','owner_id','scope',
                    'owner_catalog_sha256','git_commit','git_root','target_root',
                    'original_lock_paths'} or
        plan['contract']!=MIXED_CONTRACT or
        plan['execution_enabled'] is not False or
        plan['publication_authorized'] is not False or
        plan['plan_sha256']!=owner.digest(owner.canon({k:v for k,v in plan.items()
                                                      if k!='plan_sha256'}))):
        raise ValueError('MIXED_PLAN_INVALID')
    c,r=plan['create_plan'],plan['replace_plan']
    owner.verify_host_plan_identity(r)
    owner.catalog_data_validate(catalog)
    entry=catalog['owners'].get(r['owner_id'])
    if (not entry or not isinstance(c,dict) or
        set(c)!={'contract','owner_id','scope','owner_catalog_sha256','git_commit',
                 'target_root','original_lock_paths','files','publication_authorized',
                 'execution_enabled','plan_sha256'} or c['contract']!=CONTRACT or
        c['plan_sha256']!=owner.digest(owner.canon({k:v for k,v in c.items() if k!='plan_sha256'})) or
        c['execution_enabled'] is not False or c['publication_authorized'] is not False):
        raise ValueError('MIXED_CREATE_IDENTITY_INVALID')
    expected={'owner_id':r['owner_id'],'scope':entry['scope'],
              'owner_catalog_sha256':owner.digest(owner.canon(catalog)),
              'git_commit':r['git_commit'],'target_root':entry['target_root'],
              'original_lock_paths':sorted(entry['locks'])}
    if (r['git_root']!=catalog['git_root'] or
        r['authority']!='READ_ONLY_PREFLIGHT' or
        any(r[k] is not False for k in ('publisher_registered','original_312_verified',
            'broker_grant_verified','master_approval_verified','original_313_receipt_signed',
            'publication_authorized')) or
        plan['git_root']!=catalog['git_root'] or
        any(c[k]!=v or r[k]!=v or plan[k]!=v for k,v in expected.items())):
        raise ValueError('MIXED_OWNER_IDENTITY_DRIFT')
    if (not isinstance(c['files'],list) or not isinstance(r['files'],list) or
        not c['files'] or not r['files'] or
        len(c['files'])+len(r['files'])>owner.MAX_FILES):
        raise ValueError('MIXED_FILE_COUNT_INVALID')
    claims={(v['source'],v['target']) for v in entry['file_claims']}
    seen=set()
    for rows,action in ((c['files'],'CREATE'),(r['files'],'REPLACE')):
        for row in rows:
            fields=({'source','target','source_sha256','expected_before','mode'}
                    if action=='CREATE' else
                    {'source','target','source_sha256','expected_before_sha256','changed'})
            if not isinstance(row,dict) or set(row)!=fields:
                raise ValueError('MIXED_ROW_SHAPE_INVALID')
            src,dst=owner.safe_relative(row['source']),owner.safe_relative(row['target'])
            if (src,dst) not in claims or dst in seen:
                raise ValueError('MIXED_TARGET_CLAIM_INVALID')
            seen.add(dst)
            if action=='CREATE':
                ext=Path(dst).suffix
                if (ext not in FORMATS or Path(src).suffix!=ext or
                    row['mode']!=FORMATS[ext] or row['expected_before']!={'state':'ABSENT'}):
                    raise ValueError('MIXED_CREATE_ROW_INVALID')
            elif (not isinstance(row['expected_before_sha256'],str) or
                  not owner.SHA.fullmatch(row['expected_before_sha256']) or
                  type(row['changed']) is not bool or
                  row['changed']!=(row['expected_before_sha256']!=row['source_sha256'])):
                raise ValueError('MIXED_REPLACE_ROW_INVALID')
            data=owner.git_blob(Path(r['git_root']),r['git_commit'],src)
            if owner.digest(data)!=row['source_sha256']:
                raise ValueError('MIXED_SOURCE_DRIFT')
    if not any(v['changed'] for v in r['files']):
        raise ValueError('MIXED_REPLACE_NO_CHANGE')


def verify_mixed_candidate(plan,catalog):
    verify_mixed_candidate_identity(plan,catalog)
    c,r=plan['create_plan'],plan['replace_plan']
    verify_candidate(c,catalog)
    owner.verify_host_plan(r,catalog)
    request={'contract':MIXED_REQUEST,'owner_id':c['owner_id'],
             'git_commit':c['git_commit'],
             'create_files':[{'source':v['source'],'target':v['target'],
                              'sha256':v['source_sha256']} for v in c['files']],
             'replace_files':[{k:v[k] for k in ('source','target',
                                  'expected_before_sha256')} for v in r['files']]}
    if mixed_candidate(request,catalog)!=plan:
        raise ValueError('MIXED_PLAN_DRIFT')
