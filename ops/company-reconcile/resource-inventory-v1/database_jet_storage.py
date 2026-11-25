"""Observe native configuration-to-physical-table links; not migration authority."""
import argparse,json,collections,re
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

def review(c,s,t):
    if (c.get('contract')!='mad4b.database.structural-census-comparison.v1'
        or c.get('authorizing') is not False or c.get('mutation_performed') is not False
        or c['source_site_uuid']!=s['site_uuid'] or any(c['target_'+k]!=t[k] for k in ('site_uuid','origin','environment'))):
        raise ValueError('CENSUS_IDENTITY_MISMATCH')
    a,b=index(s),index(t);rows=[]
    for x in c['tables']:
        name=x['table'];left=a.get(name,[]);right=b.get(name,[])
        if not left and not right:continue
        # Shared relation tables intentionally have multiple local definitions.
        ambiguous=any(len(v)>1 and not all(q['shared_storage'] for q in v) for v in (left,right))
        rows.append({'table':name,'source_links':left,'target_links':right,
            'state':'PRESERVE_TARGET_ONLY' if x['state']=='PRESERVE_TARGET_ONLY' else
                    'AMBIGUOUS_LOCAL_STORAGE_REVIEW' if ambiguous else 'LOCAL_STORAGE_LINK_OBSERVED',
            'cross_site_relation_identity_verified':False,'migration_eligible':False})
    return {'contract':'mad4b.database.jet-storage-review.v1','source_sha256':digest(s),
            'target_sha256':digest(t),'census_sha256':digest(c),'tables':rows,
            'authorizing':False,'mutation_performed':False}

def main():
    p=argparse.ArgumentParser();p.add_argument('--company',required=True);p.add_argument('--environment',required=True,choices=('staging','production'));p.add_argument('--census',required=True,type=Path);a=p.parse_args()
    r=live.registered_environments();m,policy=live.host_reader();bindings=live.local_bindings(m);k=a.company+':'+a.environment;source='tours-central:staging'
    if k==source or k not in r:raise ValueError('DISTINCT_REGISTERED_TARGET_REQUIRED')
    try:
        s,t=[validate(_collect_fixed(r[x],policy,bindings.get(x),'jet_storage'),r[x]) for x in (source,k)]
    except CensusDeferred:
        print(json.dumps({'state':'DEFERRED','authorizing':False,'mutation_performed':False}));return 75
    print(json.dumps({'source':s,'target':t,'review':review(json.loads(a.census.read_text()),s,t)},indent=2));return 0
if __name__=='__main__':raise SystemExit(main())
