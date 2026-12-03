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

def structural_diagnostic_summary(tables):
    # Count existing advisory observations, not live column data or ownership.
    common=('OBSERVED_MATCH','OBSERVED_DIFFERENCES','IDENTITY_UNRESOLVED','TABLE_PAIR_NOT_OBSERVED')
    specs={'columns':('column_review',('OBSERVED_COLUMN_MATCH','OBSERVED_COLUMN_DIFFERENCES',
                                    'COLUMN_IDENTITY_UNRESOLVED','TABLE_PAIR_NOT_OBSERVED')),
           'indexes':('index_review',common),'constraints':('constraint_review',common),
           'keys':('key_review',common)}
    result={}
    for family,(key,states) in specs.items():
        counts=collections.Counter()
        for row in tables:
            if key not in row:
                state='NOT_OBSERVED'
            else:
                observed=row[key]
                state=(observed['state'] if isinstance(observed,dict)
                       and observed.get('state') in states
                       and observed.get('complete_schema_verified') is False else 'INVALID_OBSERVATION')
            counts[state]+=1
        result[family]=dict(counts)
    result['complete_schema_verified']=False
    return result


def field_inventory_summary(report):
    # Use the same scoped evidence interpretation as provider review. A
    # gap linked to two checks is counted in each check, not as two fields.
    from provider_review import field_review_by_check
    checks=[row['check'] for row in report['checks']
            if isinstance(row.get('check'),str)]
    grouped=field_review_by_check(report,checks)
    return {'checks':{name:{'state':entry['state'],'gap_count':len(entry['items']),
                'reason_counts':dict(collections.Counter(x['reason'] for x in entry['items'])),
                'side_counts':dict(collections.Counter(x['side'] for x in entry['items']))}
            for name,entry in grouped.items()},
            'field_mapping_verified':False,'authorizing':False}


def dependency_diagnostic_summary(census):
    from database_resource_catalog import dependency_review_index
    result={}
    for side in ('source','target'):
        state,distances=dependency_review_index(census,side)
        result[side]={'state':state,
            'seed_count':sum(d==0 for d in distances.values()) if state=='OBSERVED' else None,
            'direct_dependent_count':sum(d==1 for d in distances.values()) if state=='OBSERVED' else None,
            'indirect_dependent_count':sum(d>1 for d in distances.values()) if state=='OBSERVED' else None}
    result['dependency_closure_verified']=False
    result['authorizing']=False
    return result


def catalog_conflict_summary(tables):
    # Preserve reported diagnostics even on target-only tables. Absence
    # of a reported conflict is not evidence of complete storage coverage.
    result={'tables_with_reported_conflicts':0,'tables_without_reported_conflicts':0,
            'tables_not_observed':0,'tables_with_invalid_observations':0,
            'preserve_target_only_with_conflicts':0,
            'conflict_coverage_verified':False,'ownership_verified':False,'authorizing':False}
    reasons=collections.Counter()
    for row in tables:
        if 'review_reasons' not in row:
            result['tables_not_observed']+=1
            continue
        values=row['review_reasons']
        if (not isinstance(values,list) or any(not isinstance(x,str) or not re.fullmatch('[A-Z][A-Z_0-9]{0,95}',x) for x in values)
                or len(set(values))!=len(values)):
            result['tables_with_invalid_observations']+=1
            continue
        if not values:
            result['tables_without_reported_conflicts']+=1
            continue
        result['tables_with_reported_conflicts']+=1
        if row.get('schema_state')=='PRESERVE_TARGET_ONLY':
            result['preserve_target_only_with_conflicts']+=1
        reasons.update(values)
    result['reason_counts']=dict(sorted(reasons.items()))
    return result


def evidence_summary(document):
    """Bounded metadata projection of an existing report; no live read or dispatch."""
    if (document.get('contract')!=CONTRACT or document.get('read_only') is not True
        or any(document.get(k) is not False for k in ('authorizing','mutation_performed','complete_reconciliation_verified','single_cross_resource_snapshot_verified'))
        or not re.fullmatch('[a-f0-9]{40}',document.get('source_commit',''))):
        raise ValueError('UNIFIED_REVIEW_REQUIRED')
    body=dict(document);receipt=body.pop('review_sha256',None)
    if receipt!=digest(body):raise ValueError('UNIFIED_REVIEW_DIGEST_MISMATCH')
    source=document['source_identity'];environments=document['environments']
    if environments[SOURCE]['target']!=source or len(environments)!=document['registered_environment_count']:
        raise ValueError('UNIFIED_SOURCE_SCOPE_MISMATCH')
    def identity_view(value):
        fields=('company','environment','site_uuid','origin')
        if not all(isinstance(value.get(k),str) for k in fields):raise ValueError('IDENTITY_SHAPE_INVALID')
        return {k:value[k] for k in fields}
    rows=[]
    for key,entry in sorted(environments.items()):
        target=entry['target']
        if key!=target['company']+':'+target['environment']:
            raise ValueError('ENVIRONMENT_IDENTITY_MISMATCH')
        item={'environment_key':key,'target':identity_view(target),'resource_state':entry['resource_state'],
            'schema_state':entry['schema_state'],'definition_families':[],
            'schema_summary':None,'option_storage_summary':None,'authorizing':False}
        coverage=entry.get('reader_coverage')
        if coverage is not None:
            state=coverage.get('resource_reader_state')
            if (coverage.get('target')!=target or coverage.get('authorizing') is not False
                or coverage.get('host_authority_required_globally') is not False
                or coverage.get('operation_specific_admission_required') is not True
                or type(coverage.get('local_database_binding_observed')) is not bool
                or state not in ('CENTRAL_SOURCE','ORIGINAL_LOCAL_WPCLI_READ','PINNED_STAGING_READ',
                   'ORIGINAL_PINNED_RESOURCE_READ','REGISTERED_IDENTITY_INCOMPLETE',
                   'EXACT_HOST_SCOPE_NOT_REGISTERED','NATIVE_LOCAL_RESOURCE_READER_NOT_QUALIFIED',
                   'NATIVE_ENVIRONMENT_RESOURCE_READER_NOT_QUALIFIED','CENTRAL_AND_HOST_SCOPE_MISMATCH',
                   'ORIGINAL_RESOURCE_READER_OBSERVATION_UNAVAILABLE')):
                raise ValueError('RESOURCE_READER_COVERAGE_INVALID')
            item['reader_coverage_summary']={'operation':'wordpress.resource.inventory.read',
                'state':state,'local_database_binding_observed':coverage['local_database_binding_observed'],
                'coverage_sha256':digest(coverage),'host_authority_required_globally':False,
                'operation_specific_admission_required':True,'authorizing':False}
        if key==SOURCE and (entry['resource_state']!='SOURCE_REFERENCE' or entry['schema_state']!='SOURCE_REFERENCE'):
            raise ValueError('SOURCE_STATE_MISMATCH')
        if key!=SOURCE:
            r=entry.get('resource_review');c=entry.get('schema_review')
            verified=review_target(target,source,r,c,entry.get('database_metadata'))
            if any(verified[k]!=entry[k] for k in ('resource_state','schema_state')):
                raise ValueError('ENVIRONMENT_REVIEW_STATE_MISMATCH')
            if r is not None:
                obs=r['observations']
                families=obs.get('definition_reconciliation_review',{}).get('families',{})
                for family,details in sorted(families.items()):
                    if not isinstance(family,str) or not re.fullmatch('[a-z][a-z0-9_:-]{0,95}',family):
                        raise ValueError('INVALID_OBSERVED_FAMILY')
                    state=details['state']
                    if state not in ('OBSERVED','NOT_OBSERVED'):raise ValueError('INVALID_DEFINITION_STATE')
                    row={'observed_family':family,'state':state,'candidate_count':len(details['candidates']),
                        'identity_kind':details.get('identity_kind'),'catalog_family_binding_verified':False}
                    for k in ('source_only_definition_count','target_only_definition_count','ambiguous_identity_count'):
                        v=details.get(k)
                        if v is not None and (type(v) is not int or v<0):raise ValueError('INVALID_DEFINITION_COUNT')
                        row[k]=v
                    item['definition_families'].append(row)
                projection=obs.get('native_dependency_projection')
                if projection is not None:
                    references=projection.get('option_reference_review')
                    if (projection.get('contract')!='mad4b.native-inventory-dependency-projection.v1'
                        or projection.get('read_only') is not True
                        or any(projection.get(k) is not False for k in
                               ('authorizing','mutation_performed','automatic_projection_complete','effective_option_domains_verified'))
                        or not isinstance(references,dict)
                        or references.get('contract')!='mad4b.native-option-reference-review.v1'
                        or references.get('read_only') is not True
                        or any(references.get(k) is not False for k in ('authorizing','mutation_performed'))):
                        raise ValueError('NATIVE_OPTION_REFERENCE_EVIDENCE_INVALID')
                    rows_ref=references.get('rows')
                    if not isinstance(rows_ref,list) or any(not isinstance(x,dict)
                        or not isinstance(x.get('state'),str) or not re.fullmatch('[A-Z_]{1,96}',x['state'])
                        or x.get('mutation_eligible') is not False
                        or x.get('effective_domain_verified',False) is not False for x in rows_ref):
                        raise ValueError('NATIVE_OPTION_REFERENCE_ROW_INVALID')
                    counts=dict(collections.Counter(x['state'] for x in rows_ref))
                    if counts!=references.get('counts'):
                        raise ValueError('NATIVE_OPTION_REFERENCE_COUNT_MISMATCH')
                    item['native_option_reference_summary']={'reference_count':len(rows_ref),
                        'state_counts':counts,'reference_review_sha256':digest(references),
                        'effective_option_domains_verified':False,'authorizing':False}
                item['field_inventory_summary']=field_inventory_summary(r)
                item['resource_review_sha256']=digest(r)
                item['check_states']=dict(collections.Counter(x['state'] for x in r['checks']))
            metadata=entry.get('database_metadata')
            if metadata is not None:
                hashes=('endpoint_sha256','snapshot_sha256','readiness_sha256','provider_observation_sha256')
                if (metadata.get('operation')!='database.schema.inventory.read'
                    or metadata.get('state')!='WORDPRESS_DATABASE_METADATA_OBSERVED'
                    or metadata.get('reader') not in ('original_local_wpcli','cross_ssh_wpcli','hostinger_pinned_read')
                    or type(metadata.get('table_count')) is not int or metadata['table_count']<0
                    or any(not isinstance(metadata.get(k),str) or not re.fullmatch('[a-f0-9]{64}',metadata[k]) for k in hashes)
                    or any(metadata.get(k) is not False for k in ('native_sql_endpoint_verified','backup_execution_ready','execution_authorized'))):
                    raise ValueError('DATABASE_METADATA_EVIDENCE_INVALID')
                item['database_metadata_summary']={'operation':metadata['operation'],
                    'reader':metadata['reader'],'table_count':metadata['table_count'],
                    'provider_observation_sha256':metadata['provider_observation_sha256'],
                    'observation_sha256':digest(metadata),'native_sql_endpoint_verified':False,
                    'backup_execution_ready':False,'execution_authorized':False}
            catalog=entry.get('database_resource_catalog')
            if catalog is not None:
                if (c is None or catalog.get('contract')!='mad4b.database.resource-catalog.review.v1' or catalog.get('census_sha256')!=digest(c)
                    or catalog.get('source_commit')!=document['source_commit']
                    or any(catalog.get(k)!=c[k] for k in ('source_site_uuid','target_site_uuid','target_environment'))
                    or catalog.get('authorizing') is not False or catalog.get('mutation_performed') is not False):
                    raise ValueError('SCHEMA_CATALOG_BINDING_MISMATCH')
                tables=catalog['tables'];expected={x['table']:x['state'] for x in c['tables']}
                actual={x['table']:x['schema_state'] for x in tables}
                if len(actual)!=len(tables) or expected!=actual or any(x.get('migration_eligible') is not False or x.get('owner_verified') is not False for x in tables):
                    raise ValueError('SCHEMA_CATALOG_SCOPE_MISMATCH')
                counts=dict(collections.Counter(x['state'] for x in tables))
                if counts!=catalog['state_counts']:raise ValueError('SCHEMA_CATALOG_COUNT_MISMATCH')
                item['schema_summary']={'table_count':len(tables),'state_counts':counts,
                    'schema_state_counts':dict(collections.Counter(actual.values())),
                    'structural_diagnostics':structural_diagnostic_summary(c['tables']),
                    'dependency_diagnostics':dependency_diagnostic_summary(c),
                    'conflict_diagnostics':catalog_conflict_summary(tables),
                    'evidence_channels':sorted(catalog['evidence_sha256']),
                    'missing_evidence_channels':catalog['missing_evidence_channels'],
                    'census_sha256':digest(c),'catalog_sha256':digest(catalog),'ownership_verified':False}
            option=entry.get('option_storage_review')
            if option is not None:
                binding=entry.get('option_storage_evidence_binding',{})
                if (r is None or option.get('contract')!='mad4b.database.option-storage-review.v1'
                    or option.get('policy_sha256')!=r.get('policy_sha256')
                    or option.get('source_site_uuid')!=source['site_uuid']
                    or option.get('target_site_uuid')!=target['site_uuid']
                    or option.get('target_environment')!=target['environment']
                    or any(option.get(k) is not False for k in ('values_compared','authorizing','mutation_performed'))
                    or any(option.get(k)!=binding.get(k) for k in ('source_sha256','target_sha256'))
                    or binding.get('same_collection_generation_verified') is not False):
                    raise ValueError('OPTION_STORAGE_BINDING_MISMATCH')
                pages=option['pages']
                item['option_storage_summary']={'page_count':len(pages),
                    'page_states':dict(collections.Counter(x['state'] for x in pages)),
                    'field_states':dict(collections.Counter(f['state'] for x in pages for f in x['fields'])),
                    'source_unresolved_pages':option['source_unresolved_pages'],
                    'target_unresolved_pages':option['target_unresolved_pages'],
                    'option_review_sha256':digest(option),'values_compared':False,
                    'same_collection_generation_verified':False}
        rows.append(item)
    result={'contract':'mad4b.unified-resource-evidence-summary.v1',
        'source_commit':document['source_commit'],'source_identity':identity_view(source),
        'original_review_sha256':receipt,'environments':rows,
        'historical_observation_reused':document.get('historical_observation_reused') is True,
        'fresh_live_observation':False,'single_cross_resource_snapshot_verified':False,
        'complete_reconciliation_verified':False,'read_only':True,'authorizing':False,'mutation_performed':False}
    return {**result,'summary_sha256':digest(result)}

def fleet_coverage(registry):
    """Original registered reader coverage; discovery alone is not admission."""
    reader,policy=live.host_reader()
    bindings=live.local_bindings(reader)
    rows={}
    for key,identity in sorted(registry.items()):
        scope=policy['scopes'].get(key)
        try:
            reader_state=live.resource_reader_selection(identity,scope,bindings.get(key))
        except ERRORS:
            reader_state='ORIGINAL_RESOURCE_READER_OBSERVATION_UNAVAILABLE'
        rows[key]={'target':identity,
                   'resource_reader_state':reader_state,
                   'host_authority_required_globally':False,
                   'operation_specific_admission_required':True,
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

def output_review(result,registry=None,host_observation=False,summary=False):
    """Reuse the completed original review; no additional provider read."""
    if host_observation:
        if summary or registry is None:raise ValueError('EXACT_FLEET_REQUIRED_FOR_HOST_OBSERVATION')
        directory=Path(__file__).resolve().parents[2]/'dynamic-operation-registry-v1'
        sys.path.insert(0,str(directory))
        try:
            from catalog_observation import resource_evidence_event
            return resource_evidence_event(result,registry,result['source_commit'])
        finally:sys.path.remove(str(directory))
    return evidence_summary(result) if summary else result

def main():
    parser=argparse.ArgumentParser(description=__doc__)
    parser.add_argument('--preflight',type=Path)
    parser.add_argument('--archive',type=Path)
    parser.add_argument('--schema-evidence',action='append',default=[],metavar='KIND=FILE')
    parser.add_argument('--option-bundle',type=Path)
    parser.add_argument('--option-policy',type=Path)
    parser.add_argument('--native-dependency-bundle',type=Path,help='Attach a scoped native-owner dependency observation; planning only')
    outputs=parser.add_mutually_exclusive_group()
    outputs.add_argument('--summary',action='store_true',help='Project metadata counts from the resulting unified review; never a live operation catalog')
    outputs.add_argument('--host-observation',action='store_true',help='Prepare host evidence event from the completed live review; no publication')
    selector=parser.add_mutually_exclusive_group(required=True)
    selector.add_argument('--company')
    selector.add_argument('--all-environments',action='store_true')
    parser.add_argument('--environment',choices=('staging','production'))
    args=parser.parse_args()
    if args.native_dependency_bundle and (args.all_environments or args.host_observation or not args.company or not args.environment):
        parser.error('native dependency bundle requires exact company/environment and no publication')
    def with_dependencies(result):
        if not args.native_dependency_bundle:return result
        from dependency_plan import attach_native_dependency_plan
        return attach_native_dependency_plan(result,args.company+':'+args.environment,json.loads(args.native_dependency_bundle.read_text()))
    if args.archive:
        if args.preflight or args.all_environments or args.host_observation or not args.company or not args.environment:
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
        result=enrich_archive(load(args.archive),args.company+':'+args.environment,evidence,load(args.option_bundle),load(args.option_policy))
        result=with_dependencies(result)
        print(json.dumps(evidence_summary(result) if args.summary else result,sort_keys=True))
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
    result=with_dependencies(combine(before['development_head'],registry,reports,code,coverage))
    print(json.dumps(output_review(result,registry,args.host_observation,args.summary),sort_keys=True))
if __name__=='__main__':main()
