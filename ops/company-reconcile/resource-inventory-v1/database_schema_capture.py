"""Staging-only, selected-table, schema-only capture using original host authority."""
import argparse,gzip,hashlib,importlib.util,json,os,re,stat,subprocess,sys
from pathlib import Path
import live_inventory as live
from compare import digest
from database_endpoint_review import SQL,validate_wp
from database_native_declarations import _collect_fixed
from database_schema_census import local_snapshot,CensusDeferred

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

def capture(identity,op,policy,binding,table,destination):
    tables=table_scope(table)
    check_scope(identity,policy)
    op.root_session()
    check_scope(identity,op.authority())
    target=op.scoped_sql_runtime(identity['company'],identity['environment'])
    key=target_key(target,identity)
    wp=validate_wp(_collect_fixed(identity,policy,binding,'database_endpoint'),identity)
    before=local_snapshot(identity,policy,binding)
    physical=[physical_name(wp.get('table_prefix'),t,before) for t in tables]
    verify_endpoint(op,target,wp)
    data=dump_schema(target,physical)
    after=local_snapshot(identity,policy,binding)
    wp_after=validate_wp(_collect_fixed(identity,policy,binding,'database_endpoint'),identity)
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
    p.add_argument('--destination',type=Path,required=True);a=p.parse_args()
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
        registry=live.registered_environments()
        identity=registry[a.company+':staging']
        m,policy=live.host_reader();binding=live.local_bindings(m).get(a.company+':staging')
        result=capture(identity,op,policy,binding,a.table,path)
    except (CensusDeferred,subprocess.CalledProcessError) as exc:
        if isinstance(exc,subprocess.CalledProcessError) and exc.returncode!=75:raise
        print(json.dumps({'contract':'mad4b.database.staging-schema-capture.v2','state':'DEFERRED',
                          'reason':'ORIGINAL_READER_UNAVAILABLE','authorizing':False,
                          'mutation_performed':False,'backup_capture_verified':False}))
        return 75
    print(json.dumps(result,indent=2))
    return 0
if __name__=='__main__':raise SystemExit(main())
