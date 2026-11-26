"""Advisory company applicability, bound to original policy and evidence digests."""
import argparse,collections,json,subprocess
from pathlib import Path
from compare import digest
import live_inventory as live
from database_native_declarations import _collect_fixed
from database_schema_census import CensusDeferred
from database_resource_catalog import catalog,CONTRACTS

HERE=Path(__file__).resolve().parent
POLICY=HERE.parents[2]/'wp-content/plugins/mad4b-platform/legacy-mu-tree/company-start-reconcile/policy.json'

def validate(r,identity):
    if (r.get('contract')!='mad4b.database.component-observation.v1'
        or any(r.get(k)!=identity.get(k) for k in ('site_uuid','origin','environment'))
        or r.get('enrolled') is not True or r.get('read_only') is not True
        or r.get('authorizing') is not False or r.get('mutation_performed') is not False
        or not isinstance(r.get('plugins'),dict)
        or any(not isinstance(k,str) or not isinstance(v,dict) or type(v.get('active')) is not bool
               for k,v in r['plugins'].items())):
        raise ValueError('COMPONENT_OBSERVATION_INVALID')
    return r

def component_states(snapshot):
    rows=collections.defaultdict(list)
    for file,r in snapshot['plugins'].items():
        component=file.split('/',1)[0]
        rows[component].append(r['active'])
    return {k:'ACTIVE_OBSERVED' if any(v) else 'INACTIVE_OBSERVED' for k,v in rows.items()}

def project(c,evidence,policy,s,t):
    if (policy.get('contract')!='mad4b.company-start-reconcile-completeness.v1'
        or 'provider_definitions' not in policy.get('ownership_rules',{}).get('shareable',[])
        or any(policy.get('field_inheritance',{}).get(k)!='preserve' for k in
               ('company_text','company_option_activation','stored_value'))):
        raise ValueError('ORIGINAL_PRESERVATION_POLICY_REQUIRED')
    validate(s,{'site_uuid':c['source_site_uuid'],'origin':s['origin'],'environment':'staging'})
    validate(t,{'site_uuid':c['target_site_uuid'],'origin':c['target_origin'],'environment':c['target_environment']})
    merged=catalog(c,evidence)
    source,target=component_states(s),component_states(t)
    ddl={r['table']:r for r in evidence.get('ddl',{}).get('tables',[])}
    tokens={r['table']:r for r in evidence.get('installed_tokens',{}).get('tables',[])}
    rows=[]
    for item in merged['tables']:
        name=item['table'];d=ddl.get(name,{})
        components=sorted(set(d.get('source_components',[]))|set(d.get('target_components',[])))
        activation={k:{'source':source.get(k,'NOT_INSTALLED_IN_OBSERVATION'),
                       'target':target.get(k,'NOT_INSTALLED_IN_OBSERVATION')} for k in components}
        tok=tokens.get(name,{})
        token_components=sorted(set(tok.get('source_components',[]))|set(tok.get('target_components',[])))
        token_activation={k:{'source':source.get(k,'NOT_INSTALLED_IN_OBSERVATION'),
                             'target':target.get(k,'NOT_INSTALLED_IN_OBSERVATION')} for k in token_components}
        state=item['schema_state']
        if state=='PRESERVE_TARGET_ONLY':decision='PRESERVE_TARGET_ONLY'
        elif item['review_reasons']:decision='CONFLICT_REVIEW'
        elif state=='OBSERVED_METADATA_MATCH':decision='NO_OBSERVED_SCHEMA_CHANGE'
        elif not components:decision='PROVIDER_APPLICABILITY_UNRESOLVED'
        elif any(v['target']=='ACTIVE_OBSERVED' for v in activation.values()):
            decision='ACTIVE_COMPONENT_SCHEMA_REVIEW'
        elif all(v['target']!='ACTIVE_OBSERVED' for v in activation.values()):
            decision='NO_ACTIVE_DDL_CANDIDATE_OBSERVED'
        else:decision='PROVIDER_APPLICABILITY_UNRESOLVED'
        rows.append({'table':name,'schema_state':state,'decision':decision,
                     'ddl_candidate_activation':activation,'installed_token_candidate_activation':token_activation,'signals':item['signals'],
                     'preserve_local_rows':True,'preserve_company_activation':True,
                     'owner_verified':False,'provider_required_by_company_verified':False,
                     'migration_eligible':False,'authorizing':False})
    return {'contract':'mad4b.database.company-policy-review.v1',
            'catalog_sha256':digest(merged),'original_policy_sha256':digest(policy),
            'source_component_observation_sha256':digest(s),'target_component_observation_sha256':digest(t),
            'target_site_uuid':t['site_uuid'],'target_environment':t['environment'],
            'tables':rows,'decision_counts':dict(collections.Counter(x['decision'] for x in rows)),
            'single_live_snapshot_verified':False,'authorizing':False,'mutation_performed':False}

def main():
    p=argparse.ArgumentParser();p.add_argument('--company',required=True);p.add_argument('--environment',required=True,choices=('staging','production'))
    p.add_argument('--census',required=True,type=Path)
    for key in CONTRACTS:p.add_argument('--'+key,type=Path)
    a=p.parse_args();c=json.loads(a.census.read_text());e={}
    for key in CONTRACTS:
        path=getattr(a,key)
        if path:
            doc=json.loads(path.read_text());e[key]=doc.get('review',doc)
    try:
        r=live.registered_environments()
    except subprocess.CalledProcessError as exc:
        if exc.returncode!=75:raise
        print(json.dumps({'state':'DEFERRED','reason':'CENTRAL_REGISTRY_READER_BUSY','authorizing':False,'mutation_performed':False}));return 75
    m,host=live.host_reader();bindings=live.local_bindings(m)
    k=a.company+':'+a.environment;source='tours-central:staging'
    if k==source or k not in r:raise ValueError('DISTINCT_REGISTERED_TARGET_REQUIRED')
    try:
        s,t=[validate(_collect_fixed(r[x],host,bindings.get(x),'components'),r[x]) for x in (source,k)]
    except CensusDeferred:
        print(json.dumps({'state':'DEFERRED','authorizing':False,'mutation_performed':False}));return 75
    print(json.dumps({'source':s,'target':t,'review':project(c,e,json.loads(POLICY.read_text()),s,t)},indent=2));return 0
if __name__=='__main__':raise SystemExit(main())
