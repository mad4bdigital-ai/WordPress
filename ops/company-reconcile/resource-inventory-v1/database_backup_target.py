"""Resolve native backup targets using the original registered readers.
No capture, fence acquisition, grant, dispatch or tenant row read.
"""
import importlib.util
import math
import re
import stat
import sys
import time
from compare import digest
import live_inventory as live
from database_schema_capture import (ORIGINAL,available_read,check_scope,
    combined_observation,physical_name)
from database_wordpress_endpoint import verify_selected_endpoint
from database_fence_session_review import instance_binding
from database_transactional_readiness import review as readiness
from database_transactional_backup_plan import plan as backup_plan

def original_operator():
    path=ORIGINAL/'vps-native-operator.py'
    for entry in (path,ORIGINAL):
        info=entry.lstat()
        if info.st_uid!=0 or info.st_mode&0o022 or entry.is_symlink():
            raise ValueError('ORIGINAL_DATABASE_OPERATOR_NOT_TRUSTED')
    if not stat.S_ISREG(path.lstat().st_mode):
        raise ValueError('ORIGINAL_DATABASE_OPERATOR_NOT_TRUSTED')
    spec=importlib.util.spec_from_file_location('original_database_operator',path)
    if spec is None or spec.loader is None:
        raise ValueError('ORIGINAL_DATABASE_OPERATOR_UNAVAILABLE')
    if str(ORIGINAL) not in sys.path:
        sys.path.insert(0,str(ORIGINAL))
    op=importlib.util.module_from_spec(spec);spec.loader.exec_module(op)
    return op

def resolve(company,environment,selected,hold_budget_seconds,deadline,*,expected=None):
    """Resolve anew from the central registry and original SQL/WP readers."""
    if (not isinstance(company,str) or not re.fullmatch(r'[a-z][a-z0-9-]{1,63}',company)
        or environment!='staging' or type(deadline) not in (int,float)
        or not math.isfinite(deadline) or deadline<=time.monotonic()):
        raise ValueError('EXACT_STAGING_BACKUP_TARGET_REQUIRED')
    scope_key=company+':'+environment
    identity=available_read(live.registered_environments,deadline).get(scope_key)
    if (not isinstance(identity,dict) or identity.get('company')!=company
        or identity.get('environment')!=environment
        or not identity.get('site_uuid') or not identity.get('origin')):
        raise ValueError('EXACT_REGISTERED_BACKUP_IDENTITY_REQUIRED')
    reader,policy=live.host_reader()
    binding=live.local_bindings(reader).get(scope_key)
    check_scope(identity,policy)
    op=original_operator()
    op.root_session()
    check_scope(identity,op.authority())
    target=op.scoped_sql_runtime(company,environment)
    instance=instance_binding(identity,target)
    wp,snapshot=available_read(lambda:combined_observation(identity,policy,binding),deadline)
    verify_selected_endpoint(target,wp)
    reviewed=backup_plan(identity,target,readiness(identity,snapshot),selected,hold_budget_seconds)
    physical=[physical_name(wp.get('table_prefix'),name,snapshot)
              for name in reviewed['tables']]
    # Confirm the original resolver and policies still refer to this instance.
    target_after=op.scoped_sql_runtime(company,environment)
    check_scope(identity,op.authority())
    _,policy_after=live.host_reader()
    check_scope(identity,policy_after)
    identity_after=available_read(live.registered_environments,deadline).get(scope_key)
    if (identity_after!=identity or instance_binding(identity,target_after)!=instance):
        raise ValueError('DATABASE_TARGET_CHANGED_DURING_RESOLUTION')
    endpoint_selection=verify_selected_endpoint(target_after,wp)
    if time.monotonic()>deadline:
        raise ValueError('DATABASE_TARGET_RESOLUTION_BUDGET_EXCEEDED')
    context={'contract':'mad4b.database.native-backup-target-context.v1',
             'reviewed_plan':reviewed,'target':target_after,'wordpress':wp,
             'physical_tables':physical,'endpoint_sha256':wp['endpoint_sha256'],
             'endpoint_selection':endpoint_selection}
    if expected is not None:
        if (not isinstance(expected,dict)
            or expected.get('contract')!=context['contract']
            or expected.get('reviewed_plan')!=reviewed
            or expected.get('endpoint_sha256')!=context['endpoint_sha256']
            or expected.get('physical_tables')!=physical
            or expected.get('wordpress')!=wp):
            raise ValueError('DATABASE_BACKUP_PREIMAGE_CHANGED')
    return context

def resolve_for_review(company,environment,selected,hold_budget_seconds,deadline,*,registry,review_directory):
    """Explicit review-only entry point; normal resolver and execution callers
    remain unchanged. Handoff only after original target revalidation.
    """
    context=resolve(company,environment,selected,hold_budget_seconds,deadline)
    from database_backup_review_bundle import prepare_event
    return {'target_observation':observation(context),
            'catalog_handoff':prepare_event(context['reviewed_plan'],registry,review_directory)}


def observation(context):
    """Return a metadata-only summary, not raw target details or execution authority."""
    plan=context['reviewed_plan']
    return {'contract':'mad4b.database.native-backup-target-observation.v1',
            'state':'ORIGINAL_TARGET_AND_ENDPOINT_MATCHED',
            'company':plan['target']['company'],'environment':plan['target']['environment'],
            'plan_sha256':digest(plan),'target_sha256':plan['target_sha256'],
            'instance_key':plan['instance_key'],'snapshot_sha256':plan['snapshot_sha256'],
            'endpoint_sha256':context['endpoint_sha256'],'table_count':plan['table_count'],
            'native_schema_selection_verified':context['endpoint_selection']['native_schema_selection_verified'],
            'physical_scope_sha256':digest(context['physical_tables']),
            'read_only':True,'live_rows_captured':False,'live_lock_acquired':False,
            'execution_authorized':False,'authorizing':False,'mutation_performed':False}
