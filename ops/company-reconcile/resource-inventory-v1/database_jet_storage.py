"""Observe native configuration-to-physical-table links; not migration authority."""
import argparse,json,collections,re,subprocess
from pathlib import Path
import live_inventory as live
from database_native_declarations import _collect_fixed
from database_schema_census import CensusDeferred
from compare import digest

def validate(r,identity):
    if (r.get('contract')!='mad4b.database.jet-storage-observation.v1'
        or any(r.get(k)!=identity.get(k) for k in ('site_uuid','origin','environment'))
        or r.get('enrolled') is not True or r.get('read_only') is not True
        or r.get('authorizing') is not False or r.get('mutation_performed') is not False
        or not isinstance(r.get('definitions'),list)):
        raise ValueError('JET_STORAGE_OBSERVATION_INVALID')
    if r['definitions'] and (r.get('reviewed_source_rules_match') is not True or r.get('plugin_active') is not True):
        raise ValueError('JET_STORAGE_RULES_UNVERIFIED')
    return r

def index(r):
    out=collections.defaultdict(list)
    for row in r['definitions']:
        for table in row['physical_tables']:
            if table not in row['tables']:raise ValueError('UNDECLARED_PHYSICAL_TABLE')
            out[table].append({'family':row['family'],'local_definition_id':row['local_definition_id'],
                'identity_kind':row['identity_kind'],'definition_sha256':row['definition_sha256'],
                'shared_storage':row.get('shared_storage',False)})
    return out

def runtime_index(snapshot):
    out=collections.defaultdict(list)
    runtime=snapshot.get('runtime_observation',{})
    if runtime.get('state')!='REGISTERED_OBJECTS_OBSERVED':
        return out
    if snapshot.get('reviewed_source_rules_match') is not True or snapshot.get('plugin_active') is not True:
        raise ValueError('RUNTIME_STORAGE_RULES_UNVERIFIED')
    seen=set()
    for row in runtime.get('relation_storage',[]):
        ident=row['local_definition_id']
        if type(ident) is not int or ident<1 or ident in seen or row.get('observation_kind')!='registered_relation_db_object':
            raise ValueError('RUNTIME_RELATION_IDENTITY_INVALID')
        seen.add(ident)
        pair=row['tables']
        if len(pair)!=2 or {x['role'] for x in pair}!={'db','meta_db'}:
            raise ValueError('RUNTIME_RELATION_PAIR_INVALID')
        for x in pair:
            if not re.fullmatch(r'jet_rel_[A-Za-z0-9_]+',x['table']) or type(x['physical_table_observed']) is not bool:
                raise ValueError('RUNTIME_TABLE_IDENTITY_INVALID')
            if x['physical_table_observed']:
                out[x['table']].append({'family':'relation','local_definition_id':ident,'role':x['role'],
                                         'observation_kind':row['observation_kind']})
    for row in runtime.get('custom_meta_storage',[]):
        if (row.get('observation_kind')!='registered_metadata_callback_object'
            or not re.fullmatch(r'[A-Za-z0-9_]+',row['table'])
            or type(row['physical_table_observed']) is not bool):
            raise ValueError('RUNTIME_META_STORAGE_INVALID')
        if row['physical_table_observed']:
            out[row['table']].append({'family':'custom_meta','object_type':row['object_type'],
                                     'object_slug':row['object_slug'],'observation_kind':row['observation_kind']})
    return out

def custom_meta_owner_review(snapshot):
    # Existing runtime observations only. Restrict this diagnostic to post
    # custom metadata; no new probe, storage access or field routing decision.
    runtime=snapshot.get('runtime_observation',{})
    if runtime.get('state')!='REGISTERED_OBJECTS_OBSERVED' or not isinstance(runtime.get('custom_meta_storage'),list):
        return {'state':'NOT_OBSERVED','contexts':[]}
    groups=collections.defaultdict(list)
    for row in runtime['custom_meta_storage']:
        if row.get('object_type')!='post':
            continue
        slug=row.get('object_slug')
        if not isinstance(slug,str) or not slug:
            return {'state':'INVALID_OBSERVATION','contexts':[]}
        groups[slug].append(row)
    contexts=[]
    for slug,rows in sorted(groups.items()):
        tables=sorted({r['table'] for r in rows})
        unobserved=sorted({r['table'] for r in rows if not r['physical_table_observed']})
        state=('MULTIPLE_STORAGE_OBJECTS_REVIEW' if len(rows)>1 else
               'PHYSICAL_TABLE_UNOBSERVED' if unobserved else 'SINGLE_STORAGE_OBJECT_OBSERVED')
        contexts.append({'object_type':'post','object_slug':slug,'state':state,
                         'tables':tables,'unobserved_tables':unobserved,'observation_count':len(rows),
                         'field_mapping_verified':False,'authorizing':False})
    return {'state':'OBSERVED','contexts':contexts}


def relation_storage_drift(snapshot, runtime):
    """Compare local declarations against already observed physical runtime links."""
    configured=collections.defaultdict(list)
    for row in snapshot['definitions']:
        if row['family']=='relation':
            configured[row['local_definition_id']].append(set(row['tables']))
    observed=collections.defaultdict(set)
    for table,links in runtime.items():
        for link in links:
            if link['family']=='relation':
                observed[link['local_definition_id']].add(table)
    conflicts=[]
    for ident,tables in sorted(observed.items()):
        declarations=configured.get(ident,[])
        if len(declarations)==1 and not tables<=declarations[0]:
            conflicts.append({'local_definition_id':ident,
                'declared_tables':sorted(declarations[0]),'runtime_physical_tables':sorted(tables),
                'state':'LOCAL_RELATION_STORAGE_CONTRACT_DRIFT'})
    return conflicts

def review(c,s,t):
    if (c.get('contract')!='mad4b.database.structural-census-comparison.v1'
        or c.get('authorizing') is not False or c.get('mutation_performed') is not False
        or c['source_site_uuid']!=s['site_uuid'] or any(c['target_'+k]!=t[k] for k in ('site_uuid','origin','environment'))):
        raise ValueError('CENSUS_IDENTITY_MISMATCH')
    a,b=index(s),index(t);ra,rb=runtime_index(s),runtime_index(t);rows=[]
    custom={'source':custom_meta_owner_review(s),'target':custom_meta_owner_review(t)}
    ambiguous_tables={table for side in custom.values() for row in side['contexts']
                      if row['state']=='MULTIPLE_STORAGE_OBJECTS_REVIEW' for table in row['tables']}
    drift={'source':relation_storage_drift(s,ra),'target':relation_storage_drift(t,rb)}
    drift_tables={table for conflicts in drift.values() for row in conflicts
                  for table in row['declared_tables']+row['runtime_physical_tables']}
    # A table name observed on one site cannot cover a physical link on
    # the other site. Derive membership from the existing census states.
    census_by_side={'source':set(),'target':set()}
    for x in c['tables']:
        state=x.get('state')
        if state not in ('SOURCE_ONLY_PROVIDER_REVIEW','PRESERVE_TARGET_ONLY',
                         'METADATA_DIFFERENCE_REVIEW','OBSERVED_METADATA_MATCH'):
            raise ValueError('CENSUS_TABLE_STATE_INVALID')
        if state!='PRESERVE_TARGET_ONLY':
            census_by_side['source'].add(x['table'])
        if state!='SOURCE_ONLY_PROVIDER_REVIEW':
            census_by_side['target'].add(x['table'])
    contexts_by_side={side:collections.defaultdict(list) for side in custom}
    for side,observation in custom.items():
        for context in observation['contexts']:
            for table in context['tables']:
                contexts_by_side[side][table].append(context)
    for x in c['tables']:
        name=x['table'];left=a.get(name,[]);right=b.get(name,[])
        contexts={side:by_table.get(name,[]) for side,by_table in contexts_by_side.items()}
        disagreement=sorted(side for side,items in contexts.items() if
            name in census_by_side[side] and any(name in item['unobserved_tables'] for item in items))
        # Shared tables are not proof of a defect, but independent post
        # contexts on the same site require a field ownership review.
        shared_contexts={}
        for side,items in contexts.items():
            slugs=sorted({item['object_slug'] for item in items})
            shared_contexts[side]=slugs if len(slugs)>1 else []
        rl,rr=ra.get(name,[]),rb.get(name,[])
        if not left and not right and not rl and not rr and not any(contexts.values()) and name not in drift_tables:continue
        # Shared relation tables intentionally have multiple local definitions.
        ambiguous=name in ambiguous_tables or any(len(v)>1 and not all(q['shared_storage'] for q in v) for v in (left,right)) or any(shared_contexts.values())
        rows.append({'table':name,'source_links':left,'target_links':right,'source_runtime_links':rl,'target_runtime_links':rr,
            'census_coverage':{side:name in names for side,names in census_by_side.items()},
            'custom_meta_contexts':contexts,'custom_meta_census_disagreement':disagreement,
            'shared_post_context_review':shared_contexts,
            'state':'PRESERVE_TARGET_ONLY' if x['state']=='PRESERVE_TARGET_ONLY' else
                    'LOCAL_RELATION_STORAGE_CONTRACT_DRIFT' if name in drift_tables else
                    'AMBIGUOUS_LOCAL_STORAGE_REVIEW' if ambiguous else
                    'LOCAL_STORAGE_OBSERVATION_DISAGREEMENT' if disagreement else 'LOCAL_STORAGE_LINK_OBSERVED',
            'runtime_binding_observed':bool(rl or rr),
            'cross_site_relation_identity_verified':False,'migration_eligible':False})
    return {'contract':'mad4b.database.jet-storage-review.v1','source_sha256':digest(s),
            'target_sha256':digest(t),'census_sha256':digest(c),'tables':rows,
            'runtime_tables_outside_census':{'source':sorted(set(ra)-census_by_side['source']),'target':sorted(set(rb)-census_by_side['target'])},
            'configuration_tables_outside_census':{'source':sorted(set(a)-census_by_side['source']),'target':sorted(set(b)-census_by_side['target'])},
            'local_relation_storage_drift':drift,
            'custom_meta_owner_review':custom,
            'authorizing':False,'mutation_performed':False}

def main():
    p=argparse.ArgumentParser();p.add_argument('--company',required=True);p.add_argument('--environment',required=True,choices=('staging','production'));p.add_argument('--census',required=True,type=Path);a=p.parse_args()
    try:
        r=live.registered_environments()
    except subprocess.CalledProcessError as exc:
        if exc.returncode!=75:raise
        print(json.dumps({'state':'DEFERRED','reason':'CENTRAL_REGISTRY_READER_BUSY','authorizing':False,'mutation_performed':False}));return 75
    m,policy=live.host_reader();bindings=live.local_bindings(m);k=a.company+':'+a.environment;source='tours-central:staging'
    if k==source or k not in r:raise ValueError('DISTINCT_REGISTERED_TARGET_REQUIRED')
    try:
        s,t=[validate(_collect_fixed(r[x],policy,bindings.get(x),'jet_storage'),r[x]) for x in (source,k)]
    except CensusDeferred:
        print(json.dumps({'state':'DEFERRED','authorizing':False,'mutation_performed':False}));return 75
    print(json.dumps({'source':s,'target':t,'review':review(json.loads(a.census.read_text()),s,t)},indent=2));return 0
if __name__=='__main__':raise SystemExit(main())
