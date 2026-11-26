"""Non-authorizing exact-scope transactional backup plan review.
No row reads, live fence, provider installation, or dispatch.
"""
import math,re
from compare import digest
from database_fence_session_review import instance_binding

CONTRACT='mad4b.database.transactional-backup-plan.v1'
HASH=re.compile(r'[a-f0-9]{64}')

def plan(identity,target,readiness,selected,hold_budget_seconds):
    instance=instance_binding(identity,target)
    if (identity.get('environment')!='staging'
        or readiness.get('contract')!='mad4b.database.transactional-readiness-review.v1'
        or readiness.get('target')!=identity or readiness.get('authorizing') is not False
        or readiness.get('live_rows_captured') is not False
        or readiness.get('mutation_performed') is not False
        or not HASH.fullmatch(str(readiness.get('snapshot_sha256','')))):
        raise ValueError('BACKUP_PLAN_OBSERVATION_INVALID')
    if (type(hold_budget_seconds) not in (int,float) or not math.isfinite(hold_budget_seconds)
        or hold_budget_seconds<=0):
        raise ValueError('BACKUP_PLAN_BUDGET_INVALID')
    if (not isinstance(selected,list) or not selected or
        any(not isinstance(n,str) or not re.fullmatch('[A-Za-z0-9_]{1,64}',n) for n in selected)
        or len(set(selected))!=len(selected)):
        raise ValueError('BACKUP_PLAN_EXACT_SCOPE_REQUIRED')
    rows=readiness.get('tables')
    if not isinstance(rows,list) or any(not isinstance(r,dict) or not isinstance(r.get('table'),str) for r in rows):
        raise ValueError('BACKUP_PLAN_INVENTORY_INVALID')
    by={r['table']:r for r in rows}
    if len(by)!=len(rows) or readiness.get('observed_tables')!=len(by):
        raise ValueError('BACKUP_PLAN_INVENTORY_INVALID')
    names=set(selected);out={}
    for name in sorted(names):
        r=by.get(name,{})
        refs=r.get('declared_references')
        if (r.get('state')!='INNODB_SNAPSHOT_CANDIDATE'
            or str(r.get('engine','')).lower()!='innodb'
            or r.get('row_capture_authorized') is not False
            or not isinstance(refs,list) or any(not isinstance(v,str) for v in refs)
            or not set(refs)<=names
            or not HASH.fullmatch(str(r.get('metadata_sha256','')))):
            raise ValueError('BACKUP_PLAN_SCOPE_NOT_QUALIFIED')
        out[name]=r['metadata_sha256']
    return {'contract':CONTRACT,'target':identity,'instance_key':instance['instance_key'],
            'target_sha256':instance['target_sha256'],'snapshot_sha256':readiness['snapshot_sha256'],
            'readiness_sha256':digest(readiness),'tables':out,'table_count':len(out),
            'hold_budget_seconds':hold_budget_seconds,'instance_wide_fence_required':True,
            'single_transaction_required':True,'independent_restore_required':True,
            'instance_impact_verified':False,'application_dependencies_verified':False,
            'live_preimage_reverified':False,'provider_enrolled':False,
            'execution_authorized':False,'authorizing':False,'mutation_performed':False}

def candidate(p,source_sha256):
    if (p.get('contract')!=CONTRACT or p.get('authorizing') is not False
        or p.get('execution_authorized') is not False or not HASH.fullmatch(str(source_sha256))):
        raise ValueError('BACKUP_PLAN_DESCRIPTOR_INVALID')
    return {'contract':'mad4b.native-resource-provider-candidate.v1',
            'operation_id':'database.backup.capture','resource_kind':'database_backup',
            'target_scope':'database','plan_contract':CONTRACT,'payload_sha256':digest(p),
            'context_sha256':p['target_sha256'],'source_sha256':source_sha256,
            'execution_enabled':False}
