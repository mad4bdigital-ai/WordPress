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
        if d.get('state')=='MULTIPLE_COMPONENT_DDL_CANDIDATES':conflicts.append('MULTIPLE_DDL_COMPONENTS')
        if (j.get('source_links') or j.get('source_runtime_links')) and base.get('source_sha256') is None:conflicts.append('SOURCE_PHYSICAL_OBSERVATIONS_DIFFER')
        if (j.get('target_links') or j.get('target_runtime_links')) and base.get('target_sha256') is None:conflicts.append('TARGET_PHYSICAL_OBSERVATIONS_DIFFER')
        state=('PRESERVE_TARGET_ONLY' if base['state']=='PRESERVE_TARGET_ONLY' else
               'EVIDENCE_REVIEW_REQUIRED' if conflicts else
               'NATIVE_OR_CONFIGURATION_EVIDENCE' if any(x in signals for x in ('NATIVE_DECLARATION','CONFIGURATION_STORAGE','REGISTERED_STORAGE_OBJECT')) else
               'STATIC_CANDIDATE_ONLY' if signals else 'PROVIDER_UNOBSERVED')
        result.append({'table':name,'schema_state':base['state'],'state':state,'signals':signals,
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
