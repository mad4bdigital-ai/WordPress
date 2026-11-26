"""Compose original code, resource and schema observations; never apply changes."""
import argparse, json, re, subprocess, sys, time
from pathlib import Path
import live_inventory as live
import database_inventory as db
import database_schema_census as schema
from compare import digest

CONTRACT='mad4b.unified-resource-reconciliation-review.v1'
SOURCE='tours-central:staging'
ERRORS=(ValueError,KeyError,TypeError,RuntimeError,OSError,subprocess.SubprocessError)

def error_code(exc):
    text=str(exc)
    return text if re.fullmatch('[A-Z0-9_]{3,120}',text) else type(exc).__name__


def review_target(identity,source,resources=None,census=None,metadata=None):
    """Require exact cross-document identity; missing evidence is not parity."""
    if not all(identity.get(k) for k in ('company','environment','site_uuid','origin')):
        raise ValueError('REGISTERED_TARGET_IDENTITY_REQUIRED')
    expected={'source_site_uuid':source['site_uuid'],'target_site_uuid':identity['site_uuid'],
              'target_origin':identity['origin'],'target_environment':identity['environment']}
    def valid(doc,contract):
        return (isinstance(doc,dict) and doc.get('contract')==contract
                and doc.get('read_only') is True and doc.get('authorizing') is False
                and doc.get('mutation_performed') is False
                and all(doc.get(k)==v for k,v in expected.items()))
    if resources is not None and (not valid(resources,'mad4b.company.resource.reconcile.observation.v1')
            or resources.get('reconcile_closure_accepted') is not False):
        raise ValueError('RESOURCE_REVIEW_SCOPE_MISMATCH')
    if census is not None and (not valid(census,'mad4b.database.structural-census-comparison.v1')
            or census.get('complete_schema_verified') is not False):
        raise ValueError('SCHEMA_REVIEW_SCOPE_MISMATCH')
    if metadata is not None and (metadata.get('contract')!='mad4b.database.inventory-observation.v1'
            or metadata.get('target')!=identity or metadata.get('read_only') is not True
            or metadata.get('authorizing') is not False or metadata.get('mutation_performed') is not False):
        raise ValueError('DATABASE_METADATA_SCOPE_MISMATCH')
    return {'target':identity,'resource_state':'COMPARED_PARTIAL' if resources is not None else 'NOT_OBSERVED',
            'resource_review':resources,'schema_state':'COMPARED_METADATA_ONLY' if census is not None else
                'TARGET_METADATA_ONLY' if metadata is not None else 'NOT_OBSERVED',
            'schema_review':census,'database_metadata':metadata,
            'tenant_business_rows_compared':False,'complete_schema_verified':False,
            'reconcile_closure_accepted':False,'authorizing':False,'mutation_performed':False}

def observe_target(identity,registry,source=None):
    central=registry[SOURCE]
    if identity==central:raise ValueError('DISTINCT_TARGET_REQUIRED')
    resources=census=metadata=None
    errors={}
    try:
        snapshot=live.source_snapshot() if source is None else source
        if snapshot.get('enrolled') is not True or any(snapshot.get(k)!=central[k] for k in ('site_uuid','origin','environment')):
            raise ValueError('CENTRAL_SOURCE_IDENTITY_MISMATCH')
        resources=live.collect(identity['company'],environment=identity['environment'],source=snapshot,registry=registry)
    except ERRORS as exc:errors['resources']=error_code(exc)
    # Original local census compares full metadata only for qualified local pairs.
    try:
        reader,policy=live.host_reader();bindings=live.local_bindings(reader)
        key=identity['company']+':'+identity['environment']
        if not all(db.local_binding_matches(registry[k],policy['scopes'].get(k),bindings.get(k)) for k in (SOURCE,key)):
            raise ValueError('EXACT_LOCAL_SCHEMA_PAIR_UNAVAILABLE')
        a=schema.local_snapshot(central,policy,bindings.get(SOURCE))
        b=schema.local_snapshot(identity,policy,bindings.get(key))
        census=schema.compare(a,b)
    except ERRORS as exc:errors['schema_comparison']=error_code(exc)
    # For other targets use the original registered metadata operation only;
    # it does not return a schema comparison.
    if census is None:
        try:metadata=db.observe(identity['company'],identity['environment'],time.monotonic()+90)
        except ERRORS as exc:errors['database_metadata']=error_code(exc)
    if live.registered_environments()!=registry:raise ValueError('REGISTERED_ENVIRONMENTS_CHANGED')
    result=review_target(identity,central,resources,census,metadata)
    result['errors']=errors
    return result

def combine(head,registry,reports,code=None):
    if not isinstance(head,str) or not re.fullmatch('[a-f0-9]{40}',head):raise ValueError('EXACT_SOURCE_COMMIT_REQUIRED')
    if SOURCE not in registry or not registry[SOURCE].get('site_uuid'):raise ValueError('CENTRAL_SOURCE_REQUIRED')
    if code is not None and (code.get('contract')!='mad4b.release-source-reconciliation-preflight.v1'
            or code.get('source',{}).get('immutable_git_sha')!=head
            or any(code.get('preflight',{}).get(k) is not False for k in
                ('eligible_for_release_approval','automatic_merge','automatic_deployment','mutations_performed','grants_modified'))):
        raise ValueError('CODE_PREFLIGHT_GENERATION_MISMATCH')
    if not set(reports)<=set(registry)-{SOURCE}:raise ValueError('UNREGISTERED_REPORT')
    rows={}
    for key,identity in sorted(registry.items()):
        if key==SOURCE:
            rows[key]={'target':identity,'resource_state':'SOURCE_REFERENCE','schema_state':'SOURCE_REFERENCE'}
        elif key in reports:
            r=reports[key]
            if r['target']!=identity:raise ValueError('TARGET_REPORT_SCOPE_MISMATCH')
            rows[key]=r
        else:rows[key]={'target':identity,'resource_state':'NOT_OBSERVED','schema_state':'NOT_OBSERVED'}
    body={'contract':CONTRACT,'source_commit':head,'source_identity':registry[SOURCE],
          'code_preflight':code,'code_preflight_sha256':digest(code) if code is not None else None,
          'environments':rows,'registered_environment_count':len(rows),
          'resource_compared_count':sum(r['resource_state']=='COMPARED_PARTIAL' for r in rows.values()),
          'schema_compared_count':sum(r['schema_state']=='COMPARED_METADATA_ONLY' for r in rows.values()),
          'code_target_identity_binding_verified':False,
          'single_cross_resource_snapshot_verified':False,'complete_reconciliation_verified':False,
          'read_only':True,'authorizing':False,'mutation_performed':False}
    return {**body,'review_sha256':digest(body)}

def main():
    parser=argparse.ArgumentParser(description=__doc__)
    parser.add_argument('--preflight',required=True,type=Path)
    parser.add_argument('--company',required=True)
    parser.add_argument('--environment',required=True,choices=('staging','production'))
    args=parser.parse_args()
    # Original report is advisory; bind to actual central source generation.
    sys.path.insert(0,str(Path(__file__).resolve().parents[2]/'central-execution-coordinator'))
    from unified_source_inventory import source_observation
    from guard_baseline_review import trusted_control
    before=source_observation()
    code=json.loads(trusted_control(args.preflight))
    if code.get('source',{}).get('immutable_git_sha')!=before['development_head']:
        raise ValueError('CODE_PREFLIGHT_GENERATION_MISMATCH')
    registry=live.registered_environments()
    key=args.company+':'+args.environment
    if key not in registry or key==SOURCE:raise ValueError('EXACT_REGISTERED_TARGET_REQUIRED')
    result=observe_target(registry[key],registry)
    if source_observation()!=before:raise ValueError('SOURCE_CHANGED_DURING_RESOURCE_REVIEW')
    print(json.dumps(combine(before['development_head'],registry,{key:result},code),sort_keys=True))
if __name__=='__main__':main()
