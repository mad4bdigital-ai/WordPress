"""Explicit review handoff from the original backup planner to the catalog.
No live resolver, scheduler, capture, enrollment, or publication is invoked.
"""
import hashlib
from pathlib import Path
import database_transactional_backup_plan as planner

def prepare(reviewed_plan,registry,review_directory):
    # Reuse original descriptor producer. The archived file is not imported
    # by the catalog consumer and never serves as execution authorization.
    if (reviewed_plan.get('contract')!=planner.CONTRACT
        or any(reviewed_plan.get(k) is not False for k in
               ('provider_enrolled','execution_authorized','authorizing','mutation_performed'))
        or reviewed_plan.get('target',{}).get('environment')!='staging'):
        raise ValueError('BACKUP_REVIEW_PLAN_REQUIRED')
    source=Path(planner.__file__).resolve().read_bytes()
    descriptor=planner.candidate(reviewed_plan,hashlib.sha256(source).hexdigest())
    from catalog_observation import prepare_review_bundle
    return prepare_review_bundle(registry,review_directory,descriptor,reviewed_plan,source)
