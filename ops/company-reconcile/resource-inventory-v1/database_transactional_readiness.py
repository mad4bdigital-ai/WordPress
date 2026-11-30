"""Review engine and declared dependency coverage; never capture live rows."""
import argparse,collections,json,time,subprocess
import live_inventory as live
from compare import digest
from database_schema_census import validate,CensusDeferred
from database_schema_capture import available_read,combined_observation,check_scope

def review(identity,snapshot):
    validate(snapshot,identity)
    rows=[];engines=collections.Counter();states=collections.Counter()
    for name,row in sorted(snapshot['tables'].items()):
        t=row['table'];engine=t.get('ENGINE')
        label=engine if isinstance(engine,str) and engine else 'UNKNOWN'
        engines[label]+=1
        refs=sorted({k['reference_table'] for k in row['keys']
                     if k.get('reference_scope')=='same_site_prefix' and isinstance(k.get('reference_table'),str)})
        unresolved=any(k.get('reference_scope')=='external_or_unresolved' or
                       (k.get('reference_scope')=='same_site_prefix' and k.get('reference_table') not in snapshot['tables'])
                       for k in row['keys'])
        if t.get('TABLE_TYPE')!='BASE TABLE':state='NON_BASE_TABLE_REVIEW'
        elif not isinstance(engine,str) or engine.lower()!='innodb':state='ENGINE_CONSISTENCY_REVIEW'
        elif unresolved:state='UNRESOLVED_REFERENCE_REVIEW'
        else:state='INNODB_SNAPSHOT_CANDIDATE'
        states[state]+=1
        rows.append({'table':name,'engine':label,'state':state,'declared_references':refs,
                     'metadata_sha256':digest(row),'row_capture_authorized':False})
    return {'contract':'mad4b.database.transactional-readiness-review.v1','target':identity,
            'snapshot_sha256':digest(snapshot),'observed_tables':len(rows),
            'engine_counts':dict(engines),'state_counts':dict(states),'tables':rows,
            'all_observed_innodb_candidates':bool(rows) and states['INNODB_SNAPSHOT_CANDIDATE']==len(rows),
            'transaction_snapshot_verified':False,'application_dependency_closure_verified':False,
            'live_rows_captured':False,'authorizing':False,'mutation_performed':False}

def main():
    p=argparse.ArgumentParser();p.add_argument('--company',required=True);a=p.parse_args()
    deadline=time.monotonic()+120
    try:
        i=available_read(live.registered_environments,deadline)[a.company+':staging']
        m,policy=live.host_reader();binding=live.local_bindings(m).get(a.company+':staging')
        check_scope(i,policy)
        _,snapshot=available_read(lambda:combined_observation(i,policy,binding),deadline)
    except (CensusDeferred,subprocess.CalledProcessError) as exc:
        if isinstance(exc,subprocess.CalledProcessError) and exc.returncode!=75:raise
        print(json.dumps({'state':'DEFERRED','authorizing':False,'mutation_performed':False}));return 75
    print(json.dumps(review(i,snapshot),indent=2));return 0
if __name__=='__main__':raise SystemExit(main())
