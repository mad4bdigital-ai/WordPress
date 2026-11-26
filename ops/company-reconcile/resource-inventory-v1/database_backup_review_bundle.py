"""Explicit review handoff from the original backup planner to the catalog.
No live resolver, scheduler, capture, enrollment, or publication is invoked.
"""
import hashlib
from pathlib import Path
import database_transactional_backup_plan as planner

def _review_inputs(reviewed_plan):
    # Reuse original descriptor producer. The archived file is not imported
    # by the catalog consumer and never serves as execution authorization.
    if (reviewed_plan.get('contract')!=planner.CONTRACT
        or any(reviewed_plan.get(k) is not False for k in
               ('provider_enrolled','execution_authorized','authorizing','mutation_performed'))
        or reviewed_plan.get('target',{}).get('environment')!='staging'):
        raise ValueError('BACKUP_REVIEW_PLAN_REQUIRED')
    source=Path(planner.__file__).resolve().read_bytes()
    descriptor=planner.candidate(reviewed_plan,hashlib.sha256(source).hexdigest())
    return descriptor,source


def prepare(reviewed_plan,registry,review_directory):
    descriptor,source=_review_inputs(reviewed_plan)
    from catalog_observation import prepare_review_bundle
    return prepare_review_bundle(registry,review_directory,descriptor,reviewed_plan,source)


def prepare_event(reviewed_plan,registry,review_directory):
    """Repeat delivery of the exact advisory review is idempotent.
    A changed plan is a distinct review, never an automatic replacement.
    """
    descriptor,source=_review_inputs(reviewed_plan)
    from catalog_observation import prepare_review_bundle,reviewed_candidate_source
    try:
        result=prepare_review_bundle(registry,review_directory,descriptor,reviewed_plan,source)
    except FileExistsError:
        expected=registry.qualify_resource_candidate(descriptor)
        observed=reviewed_candidate_source(registry,review_directory)
        matches=[row for row in observed['rows'] if row['operation_id']==descriptor['operation_id']]
        if (observed['state']!='OBSERVED' or len(matches)!=1
            or matches[0]['candidate_sha256']!=expected['candidate_sha256']):
            raise ValueError('BACKUP_REVIEW_EVENT_CONFLICT')
        result={'contract':'mad4b.native-resource-review-bundle.v1','operation_id':descriptor['operation_id'],
            'candidate_sha256':expected['candidate_sha256'],'state':'EXACT_REVIEW_ALREADY_PRESENT',
            'provider_enrolled':False,'published':False,'authorizing':False,'execution_performed':False}
    return result|{'plan_sha256':descriptor['payload_sha256'],'event_delivery':'explicit_advisory_review',
        'scheduler_invoked':False}


def plan_review(identity,target,readiness,selected,hold_budget_seconds,registry,review_directory):
    """Pure original plan construction followed by an isolated review handoff."""
    reviewed=planner.plan(identity,target,readiness,selected,hold_budget_seconds)
    return {'reviewed_plan':reviewed,'catalog_handoff':prepare_event(reviewed,registry,review_directory)}
