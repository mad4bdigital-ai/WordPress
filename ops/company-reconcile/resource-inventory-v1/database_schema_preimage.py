"""Read-only structural preimage comparison, not atomic database CAS."""
import argparse,collections,json,re,subprocess
from pathlib import Path
from compare import digest
from database_schema_census import validate,local_snapshot,CensusDeferred
import live_inventory as live

HASH=re.compile(r'[a-f0-9]{64}')
NAME=re.compile(r'[A-Za-z0-9_]+')

def baseline_index(c,identity):
    if (c.get('contract')!='mad4b.database.structural-census-comparison.v1'
        or c.get('read_only') is not True or c.get('authorizing') is not False
        or c.get('mutation_performed') is not False
        or c.get('complete_schema_verified') is not False
        or any(c.get('target_'+k)!=identity.get(k) for k in ('site_uuid','origin','environment'))
        or not isinstance(c.get('tables'),list)):
        raise ValueError('EXACT_BASELINE_REQUIRED')
    out={}
    for row in c['tables']:
        name=row.get('table');sha=row.get('target_sha256');state=row.get('state')
        if (not isinstance(name,str) or not NAME.fullmatch(name) or name in out
            or 'target_sha256' not in row
            or (sha is None and state!='SOURCE_ONLY_PROVIDER_REVIEW')
            or (sha is not None and (not isinstance(sha,str) or not HASH.fullmatch(sha)
                or state not in ('OBSERVED_METADATA_MATCH','METADATA_DIFFERENCE_REVIEW','PRESERVE_TARGET_ONLY')))):
            raise ValueError('BASELINE_TABLE_INVALID')
        out[name]=sha
    if sum(v is not None for v in out.values())!=c.get('target_count'):
        raise ValueError('BASELINE_TARGET_COUNT_MISMATCH')
    return out

def review(c,snapshot,identity):
    old=baseline_index(c,identity)
    validate(snapshot,identity)
    current={k:digest(v) for k,v in snapshot['tables'].items()}
    rows=[]
    for name in sorted(set(old)|set(current)):
        a,b=old.get(name),current.get(name)
        state=('NEW_TABLE_OUTSIDE_BASELINE' if name not in old else
               'EXPECTED_ABSENCE_UNCHANGED' if a is None and b is None else
               'TABLE_APPEARED' if a is None else
               'TABLE_DISAPPEARED' if b is None else
               'OBSERVED_PREIMAGE_MATCH' if a==b else 'OBSERVED_PREIMAGE_CHANGED')
        rows.append({'table':name,'state':state,'baseline_target_sha256':a,
                     'current_target_sha256':b,'migration_eligible':False})
    counts=dict(collections.Counter(r['state'] for r in rows))
    unchanged={'OBSERVED_PREIMAGE_MATCH','EXPECTED_ABSENCE_UNCHANGED'}
    drift=sum(v for k,v in counts.items() if k not in unchanged)
    return {'contract':'mad4b.database.schema-preimage-review.v1',
            'target_site_uuid':identity['site_uuid'],'target_origin':identity['origin'],
            'target_environment':identity['environment'],'baseline_sha256':digest(c),
            'current_snapshot_sha256':digest(snapshot),'state_counts':counts,'tables':rows,
            'state':'OBSERVED_PREIMAGE_DRIFT' if drift else 'OBSERVED_PREIMAGES_MATCH',
            'complete_schema_verified':False,'atomic_cas_verified':False,
            'database_row_preimage_verified':False,'migration_eligible':False,
            'read_only':True,'authorizing':False,'mutation_performed':False}

def main():
    p=argparse.ArgumentParser()
    p.add_argument('--company',required=True);p.add_argument('--environment',required=True,choices=('staging','production'))
    p.add_argument('--baseline',required=True,type=Path)
    a=p.parse_args();c=json.loads(a.baseline.read_text())
    try:
        registry=live.registered_environments()
        key=a.company+':'+a.environment
        if key not in registry:raise ValueError('EXACT_REGISTERED_TARGET_REQUIRED')
        identity=registry[key]
        baseline_index(c,identity)
        m,policy=live.host_reader();bindings=live.local_bindings(m)
        current=local_snapshot(identity,policy,bindings.get(key))
    except (CensusDeferred,subprocess.CalledProcessError) as exc:
        if isinstance(exc,subprocess.CalledProcessError) and exc.returncode!=75:raise
        print(json.dumps({'contract':'mad4b.database.schema-preimage-review.v1',
              'state':'DEFERRED','read_only':True,'authorizing':False,'mutation_performed':False}));return 75
    print(json.dumps(review(c,current,identity),indent=2));return 0
if __name__=='__main__':raise SystemExit(main())
