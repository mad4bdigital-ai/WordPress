"""Read-only instance-level metadata inventory; no row reads or backup locks."""
import argparse,collections,importlib.util,json,re,sys,time
from pathlib import Path
from compare import digest
import live_inventory as live
from database_schema_capture import ORIGINAL,available_read,check_scope,combined_observation,target_key,verify_endpoint

# Fixed SQL, no schema names or table contents returned. Storage bytes are
# estimates and are not compressed dump size, duration, or capacity evidence.
SQL=b"""SELECT SHA2(TABLE_SCHEMA,256),
CASE WHEN TABLE_SCHEMA=DATABASE() THEN 'TARGET'
WHEN TABLE_SCHEMA IN ('information_schema','performance_schema','mysql','sys') THEN 'SYSTEM'
ELSE 'OTHER' END,
COALESCE(ENGINE,'NONE'),TABLE_TYPE,COUNT(*),
COALESCE(SUM(DATA_LENGTH),0),COALESCE(SUM(INDEX_LENGTH),0),
SUM(CASE WHEN DATA_LENGTH IS NULL OR INDEX_LENGTH IS NULL THEN 1 ELSE 0 END)
FROM information_schema.TABLES
GROUP BY 1,2,3,4 ORDER BY 1,2,3,4;"""
HASH=re.compile(r'[a-f0-9]{64}')
LABEL=re.compile(r'[A-Za-z0-9_ ]{1,64}')

def parse(raw):
    rows=[];seen=set();kinds={}
    for line in raw.decode('ascii').splitlines():
        cols=line.split('\t')
        if len(cols)!=8:raise ValueError('INSTANCE_METADATA_SHAPE_INVALID')
        sha,scope,engine,typ,*nums=cols
        key=(sha,scope,engine,typ)
        if (not HASH.fullmatch(sha) or scope not in ('TARGET','SYSTEM','OTHER')
            or not LABEL.fullmatch(engine) or not LABEL.fullmatch(typ)
            or any(not re.fullmatch(r'[0-9]+',n) for n in nums)
            or key in seen or (sha in kinds and kinds[sha]!=scope)):
            raise ValueError('INSTANCE_METADATA_ROW_INVALID')
        count,data,index,unknown=map(int,nums)
        if count<=0 or unknown>count:raise ValueError('INSTANCE_METADATA_COUNT_INVALID')
        kinds[sha]=scope;seen.add(key)
        rows.append(dict(schema_sha256=sha,scope=scope,engine=engine,table_type=typ,
                         table_count=count,data_bytes_estimate=data,index_bytes_estimate=index,
                         unknown_size_tables=unknown))
    if len([k for k,v in kinds.items() if v=='TARGET'])!=1:
        raise ValueError('INSTANCE_TARGET_SCHEMA_UNRESOLVED')
    return sorted(rows,key=lambda x:(x['schema_sha256'],x['engine'],x['table_type']))

def review(identity,target,wp,snapshot,raw):
    key=target_key(target,identity);rows=parse(raw)
    scopes={}
    for scope in ('TARGET','SYSTEM','OTHER'):
        subset=[x for x in rows if x['scope']==scope]
        scopes[scope]={'schema_count':len({x['schema_sha256'] for x in subset}),
                       'table_count':sum(x['table_count'] for x in subset),
                       'base_table_count':sum(x['table_count'] for x in subset if x['table_type']=='BASE TABLE'),
                       'engine_counts':dict(collections.Counter({engine:sum(x['table_count'] for x in subset if x['engine']==engine) for engine in sorted({x['engine'] for x in subset})})),
                       'data_bytes_estimate':sum(x['data_bytes_estimate'] for x in subset),
                       'index_bytes_estimate':sum(x['index_bytes_estimate'] for x in subset),
                       'unknown_size_tables':sum(x['unknown_size_tables'] for x in subset)}
    if scopes['TARGET']['table_count']<len(snapshot['tables']):
        raise ValueError('INSTANCE_TARGET_TABLE_COVERAGE_CONFLICT')
    return {'contract':'mad4b.database.instance-impact-review.v1','target':identity,
            'native_target_sha256':digest(key),'endpoint_sha256':wp['endpoint_sha256'],
            'snapshot_sha256':digest(snapshot),'rows':rows,'scopes':scopes,
            'wordpress_prefix_tables_observed':len(snapshot['tables']),
            'target_tables_outside_observed_prefix':scopes['TARGET']['table_count']-len(snapshot['tables']),
            'instance_wide_impact':True,'storage_size_is_estimate':True,
            'instance_impact_verified':False,'capacity_admitted':False,
            'live_rows_captured':False,'live_lock_acquired':False,'authorizing':False,'mutation_performed':False}

def main():
    p=argparse.ArgumentParser();p.add_argument('--company',required=True);a=p.parse_args()
    deadline=time.monotonic()+120
    sys.path.insert(0,str(ORIGINAL))
    spec=importlib.util.spec_from_file_location('original_native_operator',ORIGINAL/'vps-native-operator.py')
    op=importlib.util.module_from_spec(spec);spec.loader.exec_module(op);op.root_session()
    i=available_read(live.registered_environments,deadline)[a.company+':staging']
    m,policy=live.host_reader();binding=live.local_bindings(m).get(a.company+':staging')
    check_scope(i,policy);check_scope(i,op.authority())
    t=op.scoped_sql_runtime(i['company'],i['environment'])
    wp,snapshot=available_read(lambda:combined_observation(i,policy,binding),deadline)
    verify_endpoint(op,t,wp)
    result=op.sql_exec(t['database_container_id'],SQL,20,True)
    if result.returncode!=0:raise ValueError('INSTANCE_METADATA_READ_FAILED')
    t_after=op.scoped_sql_runtime(i['company'],i['environment'])
    check_scope(i,op.authority())
    if target_key(t,i)!=target_key(t_after,i):raise ValueError('INSTANCE_CHANGED_DURING_READ')
    verify_endpoint(op,t_after,wp)
    print(json.dumps(review(i,t,wp,snapshot,result.stdout),indent=2))
    return 0
if __name__=='__main__':raise SystemExit(main())
