"""Read reviewed provider declarations via original local identity checks."""
import argparse,json
from pathlib import Path
import live_inventory as live
from database_schema_census import CensusDeferred
from compare import digest
HERE=Path(__file__).resolve().parent
CONTRACT='mad4b.database.native-declarations.v1'

def validate(snapshot,identity):
    if (not isinstance(snapshot,dict) or snapshot.get('contract')!=CONTRACT
        or snapshot.get('enrolled') is not True or snapshot.get('read_only') is not True
        or snapshot.get('authorizing') is not False
        or any(snapshot.get(k)!=identity.get(k) for k in ('site_uuid','origin','environment'))
        or not isinstance(snapshot.get('providers'),list)):
        raise ValueError('NATIVE_DECLARATION_IDENTITY_MISMATCH')
    seen=set()
    for p in snapshot['providers']:
        if (not isinstance(p,dict) or not isinstance(p.get('provider'),str)
            or p['provider'] in seen or p.get('migration_executed') is not False
            or not isinstance(p.get('tables'),list)
            or any(not isinstance(t,str) or not t for t in p['tables'])
            or len(set(p['tables']))!=len(p['tables'])
            or not isinstance(p.get('plugin_entries'),list)
            or type(p.get('declaration_observed')) is not bool
            or (not p['declaration_observed'] and p['tables'])):
            raise ValueError('INVALID_PROVIDER_DECLARATION')
        seen.add(p['provider'])
    return snapshot

def connection_profile_payload():
    resolver=HERE.parents[2]/'wp-content/plugins/mad4b-platform/modules/authority/dynamic313/class-mad4b-original313-database-endpoint-resolver.php'
    source=resolver.read_text().removeprefix('<?php')
    return source+'\n'+(HERE/'database-established-peer.php').read_text().removeprefix('<?php')+'\n'+(HERE/'database-connection-profile-read.php').read_text().removeprefix('<?php')

def _collect_fixed(identity,policy,binding,kind):
    files={"native":"database-provider-read.php","jet_storage":"database-jet-table-read.php","components":"database-component-read.php","option_storage":"database-option-storage-read.php","database_endpoint":"database-endpoint-read.php","database_connection_profile":"database-connection-profile-read.php"}
    if kind not in files:raise ValueError("UNKNOWN_FIXED_OBSERVATION")
    scope=policy['scopes'].get(identity['company']+':'+identity['environment'])
    if (live.reader_selection(identity,scope,binding) not in ('CENTRAL_SOURCE','ORIGINAL_LOCAL_WPCLI_READ')
        or not isinstance(scope,dict) or scope.get('allow_operator') is not True
        or not isinstance(binding,dict) or binding.get('transport_kind')
        or binding.get('site_uuid')!=identity['site_uuid'] or binding.get('canonical_origin')!=identity['origin']
        or any(scope.get(k) not in (None,'',identity[v]) for k,v in
               (('site_uuid','site_uuid'),('canonical_origin','origin')))):
        raise ValueError('EXACT_LOCAL_DECLARATION_READER_REQUIRED')
    payload=(HERE/files[kind]).read_text().removeprefix('<?php')
    if kind=='database_connection_profile':
        payload=connection_profile_payload()
    m=live.local_operator()
    row={'site_uuid':identity['site_uuid'],'canonical_origin':identity['origin'],'environment':identity['environment']}
    try:
        container,before=m.exact_container(row)
        r=m.wp(container,['eval',payload],75)
        after=m.origin_proof(container)
    except m.Deferred as exc:raise CensusDeferred('NATIVE_DECLARATION_READER_DEFERRED') from exc
    except m.Blocked as exc:raise ValueError('NATIVE_DECLARATION_READER_BLOCKED') from exc
    if before!=after:raise ValueError('NATIVE_DECLARATION_PROFILE_CHANGED')
    return r

def collect(identity,policy,binding):
    return validate(_collect_fixed(identity,policy,binding,"native"),identity)

def review(census,source,target):
    if (census.get('contract')!='mad4b.database.structural-census-comparison.v1'
        or census.get('authorizing') is not False or census.get('mutation_performed') is not False
        or census.get('source_site_uuid')!=source.get('site_uuid')
        or any(census.get('target_'+k)!=target.get(k) for k in ('site_uuid','origin','environment'))):
        raise ValueError('CENSUS_DECLARATION_IDENTITY_MISMATCH')
    def index(snapshot):
        out={}
        for p in snapshot['providers']:
            if p['declaration_observed'] is True:
                for name in p['tables']:out.setdefault(name,[]).append(p)
        return out
    a,b=index(source),index(target);rows=[]
    for t in census['tables']:
        name=t['table'];left,right=a.get(name,[]),b.get(name,[])
        exact_pair=len(left)==len(right)==1 and left[0]['provider']==right[0]['provider']
        ah=left[0].get('declaration_sha256') if exact_pair else None
        bh=right[0].get('declaration_sha256') if exact_pair else None
        declaration_identity=('EXACT_STATIC_DECLARATION_MATCH' if ah and ah==bh else
                              'STATIC_DECLARATION_DIFFERS' if ah and bh else
                              'PROVIDER_NAME_ONLY_MATCH' if exact_pair else 'NOT_COMPARABLE')
        state=('PRESERVE_TARGET_ONLY' if t['state']=='PRESERVE_TARGET_ONLY' else
               'DECLARATION_CONFLICT_REVIEW' if len(left)>1 or len(right)>1 else
               'NATIVE_DECLARATION_MATCH' if exact_pair and declaration_identity!='STATIC_DECLARATION_DIFFERS' else
               'NATIVE_DECLARATION_DIFFERENCE_REVIEW' if left or right else 'NATIVE_DECLARATION_UNOBSERVED')
        rows.append({'table':name,'schema_state':t['state'],'state':state,
                     'source_providers':[x['provider'] for x in left],'target_providers':[x['provider'] for x in right],
                     'target_activation_observations':[x['plugin_entries'] for x in right],
                     'declaration_identity_state':declaration_identity,
                     'full_provider_source_parity_verified':False,
                     'migration_eligible':False,'owner_verified':False})
    return {'contract':'mad4b.database.native-declaration-review.v1','source_sha256':digest(source),
            'target_sha256':digest(target),'census_sha256':digest(census),'tables':rows,
            'authorizing':False,'mutation_performed':False}

def main():
    p=argparse.ArgumentParser();p.add_argument('--company',required=True);p.add_argument('--environment',required=True,choices=('staging','production'));p.add_argument('--census',required=True,type=Path);a=p.parse_args()
    registry=live.registered_environments();m,policy=live.host_reader();bindings=live.local_bindings(m)
    key=a.company+':'+a.environment;source='tours-central:staging'
    if key==source or key not in registry:raise ValueError('EXACT_DISTINCT_TARGET_REQUIRED')
    try:
        x=collect(registry[source],policy,bindings.get(source));y=collect(registry[key],policy,bindings.get(key))
    except CensusDeferred:
        print(json.dumps({'state':'DEFERRED','authorizing':False,'mutation_performed':False}));return 75
    print(json.dumps({'source':x,'target':y,'review':review(json.loads(a.census.read_text()),x,y)},indent=2));return 0

if __name__=='__main__':raise SystemExit(main())
