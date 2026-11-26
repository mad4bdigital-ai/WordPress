"""Compose original code, resource and schema observations; never apply changes."""
import argparse, collections, json, re, subprocess, sys, time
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

def attach_schema_catalog(row,evidence,head):
    """Reuse original exact-census evidence, never infer provider ownership."""
    from database_resource_catalog import catalog
    census=row.get('schema_review')
    if census is None:
        raise ValueError('SCHEMA_COMPARISON_REQUIRED')
    if 'references' in evidence and evidence['references'].get('source_commit')!=head:
        raise ValueError('SOURCE_REFERENCE_GENERATION_MISMATCH')
    result=catalog(census,evidence)
    result['source_commit']=head
    result['schema_state_breakdown']={}
    for table in result['tables']:
        counts=result['schema_state_breakdown'].setdefault(table['schema_state'],{})
        counts[table['state']]=counts.get(table['state'],0)+1
    row['database_resource_catalog']=result
    return row


def enrich_archive(document,key,evidence,option_bundle=None,policy=None):
    """Recompose exact archived evidence only; never claim a fresh joint snapshot."""
    from copy import deepcopy
    if (document.get('contract')!=CONTRACT or document.get('read_only') is not True
        or any(document.get(k) is not False for k in ('authorizing','mutation_performed','complete_reconciliation_verified','single_cross_resource_snapshot_verified'))
        or not isinstance(document.get('source_commit'),str) or not re.fullmatch('[a-f0-9]{40}',document['source_commit'])):
        raise ValueError('ARCHIVED_UNIFIED_REVIEW_REQUIRED')
    body=dict(document);original=body.pop('review_sha256',None)
    if original!=digest(body):raise ValueError('ARCHIVE_DIGEST_MISMATCH')
    out=deepcopy(body);row=out['environments'][key];source=out['source_identity'];target=row['target']
    if key==SOURCE or key!=target['company']+':'+target['environment']:
        raise ValueError('ARCHIVE_TARGET_SCOPE_MISMATCH')
    review_target(target,source,row.get('resource_review'),row.get('schema_review'),row.get('database_metadata'))
    attach_schema_catalog(row,evidence,out['source_commit'])
    if option_bundle is not None:
        from database_option_storage import validate,review
        resource=row.get('resource_review')
        if not resource or policy is None or digest(policy)!=resource.get('policy_sha256'):
            raise ValueError('ARCHIVE_OPTION_POLICY_MISMATCH')
        left=validate(option_bundle['source'],source);right=validate(option_bundle['target'],target)
        observed=review(left,right,policy)
        if observed!=option_bundle['review']:raise ValueError('ARCHIVE_OPTION_REVIEW_MISMATCH')
        row['option_storage_review']=observed
        row['option_storage_evidence_binding']={'source_sha256':digest(left),'target_sha256':digest(right),
            'same_collection_generation_verified':False,'values_compared':False,'authorizing':False}
    out['archived_evidence_recomposition']={'original_review_sha256':original,
        'target':key,'evidence_channels':sorted(evidence),'option_presence_review_attached':option_bundle is not None,
        'fresh_live_observation':False,'same_collection_generation_verified':False,'authorizing':False}
    out['historical_observation_reused']=True
    return {**out,'review_sha256':digest(out)}

def fleet_coverage(registry):
    """Original registered reader coverage; discovery alone is not admission."""
    reader,policy=live.host_reader()
    bindings=live.local_bindings(reader)
    rows={}
    for key,identity in sorted(registry.items()):
        scope=policy['scopes'].get(key)
        rows[key]={'target':identity,
                   'resource_reader_state':live.reader_selection(identity,scope,bindings.get(key)),
                   'local_database_binding_observed':db.local_binding_matches(identity,scope,bindings.get(key)),
                   'authorizing':False}
    return rows


def observe_fleet(registry,selected=None):
    """One central resource reference; report every target and every failure."""
    keys=sorted(set(registry)-{SOURCE}) if selected is None else sorted(set(selected))
    if not set(keys)<=set(registry)-{SOURCE}:raise ValueError('UNREGISTERED_FLEET_TARGET')
    coverage=fleet_coverage(registry)
    source=live.source_snapshot()
    central=registry[SOURCE]
    if source.get('enrolled') is not True or any(source.get(k)!=central[k] for k in ('site_uuid','origin','environment')):
        raise ValueError('CENTRAL_SOURCE_IDENTITY_MISMATCH')
    reports={}
    for key in keys:
        try:reports[key]=observe_target(registry[key],registry,source=source)
        except ERRORS as exc:
            row=review_target(registry[key],central)
            row['errors']={'observation':error_code(exc)}
            reports[key]=row
        reports[key]['reader_coverage']=coverage[key]
    if live.registered_environments()!=registry:raise ValueError('REGISTERED_ENVIRONMENTS_CHANGED')
    return reports,coverage


def observe_target(identity,registry,source=None):
    central=registry[SOURCE]
    if identity==central:raise ValueError('DISTINCT_TARGET_REQUIRED')
    resources=census=metadata=option_review=None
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
    if census is not None:
        try:
            from database_option_storage import collect as collect_options,review as review_options
            left=collect_options(central,policy,bindings.get(SOURCE))
            right=collect_options(identity,policy,bindings.get(key))
            original_policy=json.loads((live.ROOT/'wp-content/plugins/mad4b-platform/legacy-mu-tree/company-start-reconcile/policy.json').read_text())
            option_review=review_options(left,right,original_policy)
            if resources is not None and option_review['policy_sha256']!=resources['policy_sha256']:
                raise ValueError('OPTION_STORAGE_POLICY_CHANGED')
        except ERRORS as exc:
            option_review=None
            errors['option_storage']=error_code(exc)
    # For other targets use the original registered metadata operation only;
    # it does not return a schema comparison.
    if census is None:
        try:metadata=db.observe(identity['company'],identity['environment'],time.monotonic()+90)
        except ERRORS as exc:errors['database_metadata']=error_code(exc)
    if live.registered_environments()!=registry:raise ValueError('REGISTERED_ENVIRONMENTS_CHANGED')
    result=review_target(identity,central,resources,census,metadata)
    result['option_storage_review']=option_review
    result['errors']=errors
    return result

def combine(head,registry,reports,code=None,coverage=None):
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
    if coverage is not None:
        if set(coverage)!=set(registry) or any(coverage[k]['target']!=registry[k] for k in registry):
            raise ValueError('FLEET_COVERAGE_SCOPE_MISMATCH')
        for key,row in rows.items():row['reader_coverage']=coverage[key]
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
    parser.add_argument('--preflight',type=Path)
    parser.add_argument('--archive',type=Path)
    parser.add_argument('--schema-evidence',action='append',default=[],metavar='KIND=FILE')
    parser.add_argument('--option-bundle',type=Path)
    parser.add_argument('--option-policy',type=Path)
    selector=parser.add_mutually_exclusive_group(required=True)
    selector.add_argument('--company')
    selector.add_argument('--all-environments',action='store_true')
    parser.add_argument('--environment',choices=('staging','production'))
    args=parser.parse_args()
    if args.archive:
        if args.preflight or args.all_environments or not args.company or not args.environment:
            parser.error('archive mode requires exact company/environment only')
        if bool(args.option_bundle)!=bool(args.option_policy):
            parser.error('option bundle and policy must be supplied together')
        from database_resource_catalog import CONTRACTS
        evidence={}
        for spec in args.schema_evidence:
            kind,sep,path=spec.partition('=')
            if not sep or kind not in CONTRACTS or kind in evidence:parser.error('invalid schema evidence selection')
            value=json.loads(Path(path).read_text());evidence[kind]=value.get('review',value)
        if not evidence:parser.error('at least one original schema evidence channel required')
        def load(path):return json.loads(path.read_text()) if path else None
        print(json.dumps(enrich_archive(load(args.archive),args.company+':'+args.environment,evidence,
            load(args.option_bundle),load(args.option_policy)),sort_keys=True))
        return
    if not args.preflight or args.schema_evidence or args.option_bundle or args.option_policy:
        parser.error('live review requires preflight; archived evidence is only valid in archive mode')
    # Original report is advisory; bind to actual central source generation.
    sys.path.insert(0,str(Path(__file__).resolve().parents[2]/'central-execution-coordinator'))
    from unified_source_inventory import source_observation
    from guard_baseline_review import trusted_control
    before=source_observation()
    code=json.loads(trusted_control(args.preflight))
    if code.get('source',{}).get('immutable_git_sha')!=before['development_head']:
        raise ValueError('CODE_PREFLIGHT_GENERATION_MISMATCH')
    registry=live.registered_environments()
    if args.all_environments:
        if args.environment:parser.error('--environment requires --company')
        reports,coverage=observe_fleet(registry)
    else:
        if not args.environment:parser.error('--company requires --environment')
        key=args.company+':'+args.environment
        if key not in registry or key==SOURCE:raise ValueError('EXACT_REGISTERED_TARGET_REQUIRED')
        reports,coverage=observe_fleet(registry,[key])
    if source_observation()!=before:raise ValueError('SOURCE_CHANGED_DURING_RESOURCE_REVIEW')
    print(json.dumps(combine(before['development_head'],registry,reports,code,coverage),sort_keys=True))
if __name__=='__main__':main()
