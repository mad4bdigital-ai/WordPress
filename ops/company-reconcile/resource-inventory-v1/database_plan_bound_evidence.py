"""Join exact backup plan and declared capture/session evidence, not authority."""
from compare import digest
from database_transactional_backup_plan import plan as build_plan
from database_transactional_readiness import review as readiness
from database_transactional_evidence import review as capture_review
from database_fence_session_review import review as fence_review
from database_historical_backup import inspect_artifact

def review(plan,identity,target,before,after,receipt,artifact,events):
    if not isinstance(plan,dict) or not isinstance(plan.get('tables'),dict):
        raise ValueError('EXACT_BACKUP_PLAN_REQUIRED')
    rebuilt=build_plan(identity,target,readiness(identity,before),
                       list(plan['tables']),plan.get('hold_budget_seconds'))
    if plan!=rebuilt:
        raise ValueError('BACKUP_PLAN_PREIMAGE_OR_TARGET_CHANGED')
    captured=capture_review(identity,before,after,receipt,artifact)
    if set(receipt['tables'])!=set(plan['tables']):
        raise ValueError('BACKUP_PLAN_CAPTURE_SCOPE_MISMATCH')
    fence=fence_review(identity,target,events,plan['hold_budget_seconds'])
    plan_hash=digest(plan)
    receipt_hash=captured['receipt_sha256']
    if receipt.get('plan_sha256')!=plan_hash or receipt.get('instance_key')!=fence['instance_key']:
        raise ValueError('BACKUP_PLAN_RECEIPT_BINDING_MISMATCH')
    for event in events:
        if event.get('plan_sha256')!=plan_hash:
            raise ValueError('BACKUP_PLAN_SESSION_BINDING_MISMATCH')
    completed=events[2]
    if (completed.get('capture_receipt_sha256')!=receipt_hash
        or completed.get('artifact_sha256')!=captured['artifact_sha256']):
        raise ValueError('BACKUP_SESSION_ARTIFACT_BINDING_MISMATCH')
    return {'contract':'mad4b.database.plan-bound-evidence-review.v1',
            'state':'DECLARED_PLAN_CAPTURE_SESSION_EVIDENCE_CONSISTENT',
            'plan_sha256':plan_hash,'target':identity,'target_sha256':fence['target_sha256'],
            'instance_key':fence['instance_key'],'table_count':captured['table_count'],
            'capture_review_sha256':digest(captured),'session_review_sha256':digest(fence),
            'receipt_sha256':receipt_hash,'artifact_sha256':captured['artifact_sha256'],
            'declared_hold_seconds':fence['elapsed_hold_seconds'],
            'signed_provenance_verified':False,'live_preimage_independently_verified':False,
            'artifact_scope_independently_verified':False,'ddl_exclusion_verified':False,
            'restore_verified':False,'provider_enrolled':False,'migration_eligible':False,
            'execution_authorized':False,'authorizing':False,'mutation_performed':False}

def review_file(plan,identity,target,before,after,receipt,path,events):
    return review(plan,identity,target,before,after,receipt,inspect_artifact(path),events)
