"""Plan complete schema capture coverage, not capture or execution authority."""
import argparse,collections,json,re,subprocess,time
from pathlib import Path
import live_inventory as live
from compare import digest
from database_schema_census import validate,CensusDeferred
from database_schema_capture import combined_observation,available_read,physical_name,check_scope

# Existing capture provider's actual per-call contract, not a fleet limit.
PROVIDER_MAX_TABLES=32
PROVIDER_MAX_DUMP_BYTES=1024*1024

def plan(identity,snapshot,prefix,metadata_budget):
    validate(snapshot,identity)
    if type(metadata_budget) is not int or not 0<metadata_budget<=PROVIDER_MAX_DUMP_BYTES:
        raise ValueError('INVALID_METADATA_PLANNING_BUDGET')
    batches=[];pending=[];weights={};refs={};current=[];weight=0
    def flush():
        nonlocal current,weight
        if current:
            batches.append({'tables':current,'estimated_metadata_bytes':weight,
                            'state':'PENDING_CAPTURE','capture_verified':False})
        current=[];weight=0
    for name,row in sorted(snapshot['tables'].items()):
        if row['table'].get('TABLE_TYPE')!='BASE TABLE':
            pending.append({'table':name,'state':'UNSUPPORTED_TABLE_TYPE'});continue
        try:physical_name(prefix,name,snapshot)
        except ValueError:
            pending.append({'table':name,'state':'UNSUPPORTED_PHYSICAL_NAME'});continue
        size=len(json.dumps(row,sort_keys=True,ensure_ascii=False,separators=(',',':')).encode())
        weights[name]=size
        refs[name]=sorted({k['reference_table'] for k in row['keys']
            if k.get('reference_scope')=='same_site_prefix' and isinstance(k.get('reference_table'),str)})
        if size>metadata_budget:
            pending.append({'table':name,'state':'EXCEEDS_METADATA_BUDGET','estimated_metadata_bytes':size});continue
        if len(current)==PROVIDER_MAX_TABLES or weight+size>metadata_budget:flush()
        current.append(name);weight+=size
    flush()
    by_table={name:i for i,b in enumerate(batches) for name in b['tables']}
    for i,b in enumerate(batches):
        names=b['tables']
        b['batch_sha256']=digest({'identity':identity,'tables':{n:digest(snapshot['tables'][n]) for n in names}})
        b['reference_tables_outside_batch']=sorted({r for n in names for r in refs[n] if by_table.get(r)!=i})
        b['external_or_unresolved_reference_observed']=any(
            k.get('reference_scope')=='external_or_unresolved' for n in names for k in snapshot['tables'][n]['keys'])
    covered=[n for b in batches for n in b['tables']]+[r['table'] for r in pending]
    if len(covered)!=len(set(covered)) or set(covered)!=set(snapshot['tables']):
        raise ValueError('PLAN_COVERAGE_MISMATCH')
    return {'contract':'mad4b.database.schema-batch-plan.v1','target':identity,
            'snapshot_sha256':digest(snapshot),'metadata_budget_bytes':metadata_budget,
            'provider_max_tables_per_bundle':PROVIDER_MAX_TABLES,
            'provider_max_dump_bytes':PROVIDER_MAX_DUMP_BYTES,
            'observed_tables':len(covered),'planned_tables':len(by_table),
            'pending_review_tables':len(pending),'batches':batches,'pending_review':pending,
            'capture_verified_tables':0,'all_resources_accounted_for':True,
            'metadata_weight_is_dump_size_proof':False,'dependency_closure_verified':False,
            'capacity_admission_verified':False,'authorizing':False,'mutation_performed':False}

def main():
    p=argparse.ArgumentParser()
    p.add_argument('--company',required=True)
    p.add_argument('--metadata-budget-bytes',type=int,required=True)
    a=p.parse_args()
    deadline=time.monotonic()+120
    try:
        identity=available_read(live.registered_environments,deadline)[a.company+':staging']
        m,policy=live.host_reader();binding=live.local_bindings(m).get(a.company+':staging')
        check_scope(identity,policy)
        wp,snapshot=available_read(lambda:combined_observation(identity,policy,binding),deadline)
    except (CensusDeferred,subprocess.CalledProcessError) as exc:
        if isinstance(exc,subprocess.CalledProcessError) and exc.returncode!=75:raise
        print(json.dumps({'state':'DEFERRED','authorizing':False,'mutation_performed':False}));return 75
    print(json.dumps(plan(identity,snapshot,wp['table_prefix'],a.metadata_budget_bytes),indent=2))
    return 0
if __name__=='__main__':raise SystemExit(main())
