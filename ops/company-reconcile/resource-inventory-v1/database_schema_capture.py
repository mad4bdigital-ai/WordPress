"""Staging-only, selected-table, schema-only capture using original host authority."""
import argparse,gzip,hashlib,importlib.util,json,os,re,stat,subprocess,sys,time,math
from pathlib import Path
import live_inventory as live
from compare import digest
from database_endpoint_review import SQL,validate_wp
from database_native_declarations import HERE
from database_schema_census import validate,CensusDeferred

ORIGINAL=Path('/opt/mad4b-company-transport/native-operator-v1')
ID_KEYS=('company_id','environment','site_uuid','canonical_origin','coolify_service_uuid','target_container_id','database_container_id')
NAME=re.compile(r'[A-Za-z0-9_]{1,64}')

def check_scope(identity,policy):
    s=policy.get('scopes',{}).get(identity['company']+':'+identity['environment'],{})
    if (identity['environment']!='staging' or policy.get('revoked') is not False
        or policy.get('allow_raw_sql') is not True or s.get('allow_operator') is not True
        or s.get('allow_sql') is not True
        or any(s.get(k) not in (None,'',identity[v]) for k,v in
            (('site_uuid','site_uuid'),('canonical_origin','origin')))):
        raise ValueError('EXACT_STAGING_SQL_READ_SCOPE_REQUIRED')

def physical_name(prefix,table,snapshot):
    if (not isinstance(prefix,str) or not isinstance(table,str) or not NAME.fullmatch(prefix)
        or not NAME.fullmatch(table) or not NAME.fullmatch(prefix+table)
        or table not in snapshot['tables']
        or snapshot['tables'][table]['table'].get('TABLE_TYPE')!='BASE TABLE'):
        raise ValueError('EXACT_EXISTING_BASE_TABLE_REQUIRED')
    return prefix+table

def target_key(target,identity):
    if (target.get('company_id')!=identity['company'] or target.get('environment')!=identity['environment']
        or target.get('site_uuid')!=identity['site_uuid'] or target.get('canonical_origin')!=identity['origin']
        or target.get('contract')!='mad4b.faore.native-operator-dynamic-target.v1'
        or target.get('authorization_created') is not False
        or not all(re.fullmatch('[a-f0-9]{64}',str(target.get(k,''))) for k in ('target_container_id','database_container_id'))
        or not re.fullmatch('[a-z0-9]{20,64}',str(target.get('coolify_service_uuid','')))):
        raise ValueError('EXACT_NATIVE_TARGET_REQUIRED')
    return {k:target[k] for k in ID_KEYS}

def verify_endpoint(op,target,wp):
    r=op.sql_exec(target['database_container_id'],SQL,15,True)
    if r.returncode!=0 or r.stdout!=(wp['endpoint_sha256']+'\n').encode():
        raise ValueError('DATABASE_ENDPOINT_MISMATCH')

def table_scope(tables):
    if isinstance(tables,str):tables=[tables]
    if (not isinstance(tables,(list,tuple)) or not 1<=len(tables)<=32
        or any(not isinstance(t,str) or not NAME.fullmatch(t) for t in tables)
        or len(set(tables))!=len(tables)):
        raise ValueError('EXACT_UNIQUE_TABLE_SCOPE_REQUIRED')
    return sorted(tables)

def dump_schema(target,table):
    tables=table_scope(table)
    if not re.fullmatch('[a-f0-9]{64}',target['database_container_id']):
        raise ValueError('INVALID_CAPTURE_ARGUMENT')
    # Credentials stay within the same DB container, as in original sql_exec.
    script='MYSQL_PWD="$MARIADB_ROOT_PASSWORD" exec mariadb-dump --no-defaults -uroot --no-data --skip-triggers --skip-lock-tables --skip-add-locks --skip-add-drop-table --skip-comments "$MARIADB_DATABASE" "$@"'
    r=subprocess.run(['/usr/bin/docker','exec',target['database_container_id'],'/bin/sh','-c',script,'schema-capture',*tables],
                     capture_output=True,timeout=30,check=False)
    if r.returncode!=0 or not 0<len(r.stdout)<=1024*1024:
        raise ValueError('SCHEMA_DUMP_FAILED_OR_OVERSIZE')
    declared=re.findall(rb'(?m)^CREATE TABLE `([A-Za-z0-9_]+)` \(',r.stdout)
    if sorted(x.decode('ascii') for x in declared)!=tables:
        raise ValueError('SCHEMA_DUMP_TABLE_SCOPE_MISMATCH')
    return r.stdout

def write_private(path,data):
    with os.fdopen(os.open(path,os.O_WRONLY|os.O_CREAT|os.O_EXCL|os.O_NOFOLLOW,0o600),'wb') as f:
        f.write(data);f.flush();os.fsync(f.fileno())

def combined_probe():
    # Compose the two existing fixed source-owned readers in one WP bootstrap.
    # Each remains independently validated; no caller PHP is accepted.
    endpoint=(HERE/'database-endpoint-read.php').read_text().removeprefix('<?php')
    schema=(HERE/'database-schema-read.php').read_text().removeprefix('<?php')
    php=('ob_start(); (static function(){'+endpoint+'})(); '
         '$endpoint=json_decode(ob_get_clean(),true); '
         'ob_start(); (static function(){'+schema+'})(); '
         '$schema=json_decode(ob_get_clean(),true); '
         'echo wp_json_encode(["endpoint"=>$endpoint,"schema"=>$schema]);')
    return php

def combined_observation(identity,policy,binding):
    scope=policy['scopes'].get(identity['company']+':'+identity['environment'])
    if (live.reader_selection(identity,scope,binding) not in ('CENTRAL_SOURCE','ORIGINAL_LOCAL_WPCLI_READ')
        or not isinstance(scope,dict) or scope.get('allow_operator') is not True
        or not isinstance(binding,dict) or binding.get('transport_kind')
        or binding.get('site_uuid')!=identity['site_uuid'] or binding.get('canonical_origin')!=identity['origin']
        or any(scope.get(k) not in (None,'',identity[v]) for k,v in
               (('site_uuid','site_uuid'),('canonical_origin','origin')))):
        raise ValueError('EXACT_LOCAL_SCHEMA_READER_REQUIRED')
    php=combined_probe()
    m=live.local_operator()
    row={'site_uuid':identity['site_uuid'],'canonical_origin':identity['origin'],'environment':identity['environment']}
    try:
        container,before=m.exact_container(row)
        result=m.wp(container,['eval',php],75)
        after=m.origin_proof(container)
    except m.Deferred as exc:raise CensusDeferred('COMBINED_SCHEMA_READER_DEFERRED') from exc
    except m.Blocked as exc:raise ValueError('COMBINED_SCHEMA_READER_BLOCKED') from exc
    if before!=after:raise ValueError('SCHEMA_PROFILE_CHANGED_DURING_READ')
    if not isinstance(result,dict) or set(result)!= {'endpoint','schema'}:
        raise ValueError('COMBINED_SCHEMA_OBSERVATION_INVALID')
    return validate_wp(result['endpoint'],identity),validate(result['schema'],identity)

def available_read(reader,deadline,*,clock=time.monotonic,sleep=time.sleep):
    """Retry only explicit reader contention, within the caller's time budget."""
    delay=0.5
    while True:
        try:
            return reader()
        except (CensusDeferred,subprocess.CalledProcessError) as exc:
            if isinstance(exc,subprocess.CalledProcessError) and exc.returncode!=75:raise
            remaining=deadline-clock()
            if remaining<=0:raise CensusDeferred('ORIGINAL_READER_TIME_BUDGET_EXHAUSTED') from exc
            sleep(min(delay,remaining))
            if clock()>=deadline:raise CensusDeferred('ORIGINAL_READER_TIME_BUDGET_EXHAUSTED') from exc
            delay=min(delay*2,8.0)

def batch_digest(identity,snapshot,tables):
    names=table_scope(tables)
    if any(n not in snapshot['tables'] for n in names):
        raise ValueError('PLANNED_TABLE_MISSING')
    return digest({'identity':identity,'tables':{n:digest(snapshot['tables'][n]) for n in names}})

def capture(identity,op,policy,binding,table,destination,reader_deadline=None,expected_batch_sha256=None):
    tables=table_scope(table)
    if expected_batch_sha256 is not None and not re.fullmatch('[a-f0-9]{64}',expected_batch_sha256):
        raise ValueError('EXPECTED_BATCH_DIGEST_INVALID')
    check_scope(identity,policy)
    op.root_session()
    check_scope(identity,op.authority())
    target=op.scoped_sql_runtime(identity['company'],identity['environment'])
    key=target_key(target,identity)
    observe=lambda:combined_observation(identity,policy,binding)
    wp,before=observe() if reader_deadline is None else available_read(observe,reader_deadline)
    physical=[physical_name(wp.get('table_prefix'),t,before) for t in tables]
    observed_batch_sha256=batch_digest(identity,before,tables)
    if expected_batch_sha256 is not None and expected_batch_sha256!=observed_batch_sha256:
        raise ValueError('PLANNED_BATCH_PREIMAGE_CHANGED')
    verify_endpoint(op,target,wp)
    data=dump_schema(target,physical)
    wp_after,after=observe() if reader_deadline is None else available_read(observe,reader_deadline)
    target_after=op.scoped_sql_runtime(identity['company'],identity['environment'])
    check_scope(identity,op.authority())
    if (target_key(target_after,identity)!=key or wp_after!=wp
        or any(after['tables'].get(t)!=before['tables'][t] for t in tables)):
        raise ValueError('TARGET_OR_SCHEMA_CHANGED_DURING_CAPTURE')
    verify_endpoint(op,target_after,wp_after)
    compressed=gzip.compress(data,mtime=0)
    write_private(destination/'schema.sql.gz',compressed)
    receipt={'contract':'mad4b.database.staging-schema-capture.v2','state':'SCHEMA_ARTIFACT_CAPTURED',
             'target_sha256':digest(key),'site_uuid':identity['site_uuid'],'origin':identity['origin'],
             'environment':identity['environment'],'tables':tables,
             'physical_tables':physical,
             'observed_batch_sha256':observed_batch_sha256,'expected_batch_sha256':expected_batch_sha256,
             'planned_batch_preimage_matched':expected_batch_sha256 is not None,
             'observed_schema_sha256_by_table':{t:digest(before['tables'][t]) for t in tables},
             'observed_schema_sha256':digest({t:before['tables'][t] for t in tables}),
             'endpoint_observations_match':True,'artifact_sha256':hashlib.sha256(compressed).hexdigest(),
             'artifact_bytes':len(compressed),'schema_only':True,'table_rows_captured':False,
             'triggers_captured':False,'restore_verified':False,'atomic_cas_verified':False,
             'migration_eligible':False,'authorizing':False,'mutation_performed':False}
    write_private(destination/'receipt.json',json.dumps(receipt,indent=2).encode())
    return receipt

def main():
    p=argparse.ArgumentParser()
    p.add_argument('--company',required=True);p.add_argument('--table',action='append',required=True)
    p.add_argument('--destination',type=Path,required=True)
    p.add_argument('--expected-batch-sha256')
    p.add_argument('--reader-budget-seconds',type=float,default=120.0);a=p.parse_args()
    if not math.isfinite(a.reader_budget_seconds) or a.reader_budget_seconds<0:raise ValueError('READER_BUDGET_INVALID')
    deadline=time.monotonic()+a.reader_budget_seconds
    path=a.destination
    st=path.lstat()
    if (not stat.S_ISDIR(st.st_mode) or st.st_uid!=0 or st.st_mode&0o077
        or not path.is_absolute() or not path.resolve().is_relative_to(Path('/opt/mad4b-company-provisioning/reports'))
        or any(path.iterdir())):
        raise ValueError('EMPTY_PRIVATE_REPORT_DIRECTORY_REQUIRED')
    sys.path.insert(0,str(ORIGINAL))
    spec=importlib.util.spec_from_file_location('original_native_operator',ORIGINAL/'vps-native-operator.py')
    op=importlib.util.module_from_spec(spec);spec.loader.exec_module(op)
    op.root_session()
    try:
        registry=available_read(live.registered_environments,deadline)
        identity=registry[a.company+':staging']
        m,policy=live.host_reader();binding=live.local_bindings(m).get(a.company+':staging')
        result=capture(identity,op,policy,binding,a.table,path,deadline,a.expected_batch_sha256)
    except (CensusDeferred,subprocess.CalledProcessError) as exc:
        if isinstance(exc,subprocess.CalledProcessError) and exc.returncode!=75:raise
        print(json.dumps({'contract':'mad4b.database.staging-schema-capture.v2','state':'DEFERRED',
                          'reason':'ORIGINAL_READER_UNAVAILABLE','authorizing':False,
                          'mutation_performed':False,'backup_capture_verified':False}))
        return 75
    print(json.dumps(result,indent=2))
    return 0
if __name__=='__main__':raise SystemExit(main())
