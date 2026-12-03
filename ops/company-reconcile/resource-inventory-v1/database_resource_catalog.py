"""Join original advisory schema evidence without manufacturing live ownership."""
import argparse,collections,json
from pathlib import Path
from compare import digest

CONTRACTS={
    'references':('mad4b.database.provider-reference-review.v1','schema_observation_sha256','table'),
    'native':('mad4b.database.native-declaration-review.v1','census_sha256','table'),
    'ddl':('mad4b.database.installed-ddl-source-review.v1','census_sha256','table'),
    'jet':('mad4b.database.jet-storage-review.v1','census_sha256','table'),
    'installed_tokens':('mad4b.database.installed-table-token-review.v1','census_sha256','table'),
}

def dependency_review_index(census,side):
    # Project only the existing non-authorizing impact evidence. No
    # dependency traversal, live collection or migration selection here.
    missing=('NOT_OBSERVED',{})
    invalid=('INVALID_OBSERVATION',{})
    if 'dependency_impact' not in census:
        return missing
    all_impact=census['dependency_impact']
    if not isinstance(all_impact,dict):
        return invalid
    impact=all_impact.get(side)
    if not isinstance(impact,dict) or impact.get('scope')!='observed_site_local_column_pairs' or impact.get('authorizing') is not False or impact.get('dependency_closure_verified') is not False:
        return invalid
    local={r['table'] for r in census['tables'] if r.get(side+'_sha256') is not None}
    expected={r['table'] for r in census['tables'] if r['table'] in local and r['state']!='OBSERVED_METADATA_MATCH'}
    seeds=impact.get('seed_tables')
    affected=impact.get('affected_tables')
    if (not isinstance(seeds,list) or any(not isinstance(n,str) for n in seeds)
            or len(seeds)!=len(set(seeds)) or set(seeds)!=expected or not isinstance(affected,list)):
        return invalid
    index={n:0 for n in seeds}
    for row in affected:
        if not isinstance(row,dict):
            return invalid
        name,distance=row.get('table'),row.get('distance')
        if (not isinstance(name,str) or name not in local or name in index
                or type(distance) is not int or not 0<distance<len(local)):
            return invalid
        index[name]=distance
    if type(impact.get('visited_count')) is not int or impact['visited_count']!=len(index):
        return invalid
    return 'OBSERVED',index


def catalog(census,evidence):
    if (census.get('contract')!='mad4b.database.structural-census-comparison.v1'
        or census.get('authorizing') is not False or census.get('mutation_performed') is not False):
        raise ValueError('CENSUS_REQUIRED')
    sha=digest(census)
    names={r['table'] for r in census['tables']}
    if len(names)!=len(census['tables']):raise ValueError('DUPLICATE_CENSUS_TABLE')
    indexes={}
    for kind,doc in evidence.items():
        contract,hash_key,key=CONTRACTS[kind]
        if (doc.get('contract')!=contract or doc.get(hash_key)!=sha
            or doc.get('authorizing') is not False or doc.get('mutation_performed') is not False):
            raise ValueError('EVIDENCE_CENSUS_BINDING_MISMATCH:'+kind)
        for k in ('source_site_uuid','target_site_uuid','target_environment'):
            if k in doc and doc[k]!=census[k]:raise ValueError('EVIDENCE_IDENTITY_MISMATCH:'+kind)
        rows=doc['tables'];index={r[key]:r for r in rows}
        if len(index)!=len(rows) or not set(index)<=names or (kind!='jet' and set(index)!=names):
            raise ValueError('EVIDENCE_TABLE_SET_MISMATCH:'+kind)
        indexes[kind]=index
    impact={side:dependency_review_index(census,side) for side in ('source','target')}
    result=[]
    for base in census['tables']:
        name=base['table'];r={k:v[name] for k,v in indexes.items() if name in v}
        n=r.get('native',{});j=r.get('jet',{});d=r.get('ddl',{});ref=r.get('references',{});tok=r.get('installed_tokens',{})
        # Evidence channels remain separate: lexical DDL is not native ownership.
        signals=[]
        if n.get('source_providers') or n.get('target_providers'):signals.append('NATIVE_DECLARATION')
        if j.get('source_links') or j.get('target_links'):signals.append('CONFIGURATION_STORAGE')
        if j.get('source_runtime_links') or j.get('target_runtime_links'):signals.append('REGISTERED_STORAGE_OBJECT')
        if d.get('source_components') or d.get('target_components'):signals.append('INSTALLED_DDL_CANDIDATE')
        if ref.get('components'):signals.append('SOURCE_REFERENCE')
        if tok.get('source_components') or tok.get('target_components'):signals.append('INSTALLED_TABLE_NAME_TOKEN')
        conflicts=[]
        if n.get('state')=='DECLARATION_CONFLICT_REVIEW' or j.get('state')=='AMBIGUOUS_LOCAL_STORAGE_REVIEW':
            conflicts.append('DECLARATION_OR_STORAGE_AMBIGUITY')
        if j.get('state')=='LOCAL_RELATION_STORAGE_CONTRACT_DRIFT':conflicts.append('LOCAL_RELATION_STORAGE_CONTRACT_DRIFT')
        # Context sharing is a separate advisory observation. A primary
        # state (including target-only preservation) must not mask it.
        shared=j.get('shared_post_context_review')
        if isinstance(shared,dict) and any(isinstance(shared.get(side),list) and
                all(isinstance(slug,str) and slug for slug in shared[side]) and
                len(set(shared[side]))>1 for side in ('source','target')):
            conflicts.append('SHARED_POST_STORAGE_CONTEXT_REVIEW')
        if j.get('state')=='LOCAL_STORAGE_OBSERVATION_DISAGREEMENT' or j.get('custom_meta_census_disagreement'):
            conflicts.append('LOCAL_STORAGE_OBSERVATION_DISAGREEMENT')
        if d.get('state')=='MULTIPLE_COMPONENT_DDL_CANDIDATES':conflicts.append('MULTIPLE_DDL_COMPONENTS')
        if (j.get('source_links') or j.get('source_runtime_links')) and base.get('source_sha256') is None:conflicts.append('SOURCE_PHYSICAL_OBSERVATIONS_DIFFER')
        if (j.get('target_links') or j.get('target_runtime_links')) and base.get('target_sha256') is None:conflicts.append('TARGET_PHYSICAL_OBSERVATIONS_DIFFER')
        state=('PRESERVE_TARGET_ONLY' if base['state']=='PRESERVE_TARGET_ONLY' else
               'EVIDENCE_REVIEW_REQUIRED' if conflicts else
               'NATIVE_OR_CONFIGURATION_EVIDENCE' if any(x in signals for x in ('NATIVE_DECLARATION','CONFIGURATION_STORAGE','REGISTERED_STORAGE_OBJECT')) else
               'STATIC_CANDIDATE_ONLY' if signals else 'PROVIDER_UNOBSERVED')
        dependency={}
        for side,(status,distances) in impact.items():
            distance=distances.get(name)
            dependency[side]={'state':status if status!='OBSERVED' else
                'TABLE_NOT_OBSERVED' if base.get(side+'_sha256') is None else
                'CHANGED_TABLE_SEED' if distance==0 else
                'OBSERVED_DEPENDENT' if distance is not None else 'NO_OBSERVED_IMPACT',
                'distance':distance}
        result.append({'table':name,'schema_state':base['state'],'state':state,'signals':signals,
                       'dependency_review':dependency,
                       'review_reasons':conflicts,'evidence_row_sha256':{k:digest(v) for k,v in r.items()},
                       'owner_verified':False,'migration_eligible':False,'authorizing':False})
    return {'contract':'mad4b.database.resource-catalog.review.v1','census_sha256':sha,
            'source_site_uuid':census['source_site_uuid'],'target_site_uuid':census['target_site_uuid'],
            'target_environment':census['target_environment'],'evidence_sha256':{k:digest(v) for k,v in evidence.items()},
            'missing_evidence_channels':sorted(set(CONTRACTS)-set(evidence)),
            'tables':result,'state_counts':dict(collections.Counter(r['state'] for r in result)),
            'single_live_snapshot_verified':False,'authorizing':False,'mutation_performed':False}

def main():
    p=argparse.ArgumentParser();p.add_argument('--census',required=True,type=Path)
    for key in CONTRACTS:p.add_argument('--'+key,type=Path)
    a=p.parse_args();docs={}
    for key in CONTRACTS:
        path=getattr(a,key)
        if path:
            doc=json.loads(path.read_text())
            docs[key]=doc.get('review',doc)
    print(json.dumps(catalog(json.loads(a.census.read_text()),docs),indent=2))
if __name__=='__main__':main()
