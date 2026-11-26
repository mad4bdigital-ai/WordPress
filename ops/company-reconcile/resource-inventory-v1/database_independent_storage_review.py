"""Fixed native metadata review against the effective WordPress options table.
No row values, credentials, trigger bodies, grants, or arbitrary SQL returned.
An observation is not a transaction-bound authorization.
"""
import json,re,subprocess,time
from compare import digest
import live_inventory as live
from database_backup_target import original_operator
from database_schema_capture import target_key,available_read
from database_native_declarations import _collect_fixed
from database_endpoint_review import validate_wp
from database_tls_host_scope import scope_review

HEX=re.compile(r'[a-f0-9]{64}')
TABLE=re.compile(r'[A-Za-z0-9_]{1,64}')
# Use the same source-owned native schema selection as the existing endpoint reader.
PROBE=r'''
set -eu
export MYSQL_PWD="$MARIADB_ROOT_PASSWORD"
query="SELECT SCHEMA_NAME FROM information_schema.SCHEMATA WHERE SHA2(CONCAT_WS(CHAR(31), SCHEMA_NAME, @@hostname, @@port, @@version),256) = '$1';"
name=$(mariadb --no-defaults -uroot --batch --skip-column-names --raw -e "$query")
case "$name" in
  ''|*[!a-zA-Z0-9_.$-]*) exit 20;;
esac
case "$2" in ''|*[!a-zA-Z0-9_]*) exit 21;; esac
sql="SELECT SHA2(CONCAT_WS(CHAR(31), DATABASE(), @@hostname, @@port, @@version),256),
 (SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND BINARY TABLE_NAME=BINARY '$2' AND TABLE_TYPE='BASE TABLE' AND ENGINE='InnoDB'),
 (SELECT COUNT(*) FROM information_schema.TRIGGERS WHERE TRIGGER_SCHEMA=DATABASE() AND BINARY EVENT_OBJECT_TABLE=BINARY '$2'),
 (SELECT COUNT(*) FROM information_schema.USER_PRIVILEGES WHERE BINARY GRANTEE=BINARY CONCAT(QUOTE(SUBSTRING_INDEX(CURRENT_USER(),'@',1)),'@',QUOTE(SUBSTRING_INDEX(CURRENT_USER(),'@',-1))) AND PRIVILEGE_TYPE='TRIGGER'),
 (SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND BINARY TABLE_NAME=BINARY '$2' AND IS_NULLABLE='NO' AND ((COLUMN_NAME='option_name' AND DATA_TYPE='varchar' AND CHARACTER_MAXIMUM_LENGTH>=191) OR (COLUMN_NAME='option_value' AND DATA_TYPE='longtext') OR (COLUMN_NAME='autoload' AND DATA_TYPE='varchar' AND CHARACTER_MAXIMUM_LENGTH>=8))),
 (SELECT COUNT(*) FROM (SELECT INDEX_NAME FROM information_schema.STATISTICS WHERE TABLE_SCHEMA=DATABASE() AND BINARY TABLE_NAME=BINARY '$2' GROUP BY INDEX_NAME HAVING COUNT(*)=1 AND MIN(NON_UNIQUE)=0 AND MIN(SEQ_IN_INDEX)=1 AND MIN(COLUMN_NAME)='option_name' AND COUNT(SUB_PART)=0) AS exact_indexes);"
exec mariadb --no-defaults -uroot --database="$name" --batch --skip-column-names --raw -e "$sql"
'''
def parse(raw,endpoint):
    fields=raw.decode('ascii').rstrip('\n').split('\t')
    if len(fields)!=6 or fields[0]!=endpoint or any(not re.fullmatch('[0-9]{1,9}',x) for x in fields[1:]):
        raise ValueError('NATIVE_STORAGE_OBSERVATION_INVALID')
    table,triggers,grant,columns,index=map(int,fields[1:])
    if table>1 or grant>1 or columns>3:raise ValueError('NATIVE_STORAGE_OBSERVATION_INVALID')
    return {'innodb_base_table':table==1,'visible_trigger_count':triggers,
            'native_global_trigger_grant_observed':grant==1,'column_contract_matched':columns==3,
            'full_unique_name_index':index>0}

def native(target,wp):
    container=target['database_container_id'];endpoint=wp['endpoint_sha256']
    table=wp.get('table_prefix','')+'options'
    if not HEX.fullmatch(container) or not HEX.fullmatch(endpoint) or not TABLE.fullmatch(table):
        raise ValueError('EXACT_NATIVE_STORAGE_SCOPE_REQUIRED')
    p=subprocess.run(['/usr/bin/docker','exec',container,'/bin/sh','-c',PROBE,'native-storage-review',endpoint,table],
                     capture_output=True,timeout=15,check=False)
    if p.returncode!=0:raise ValueError('NATIVE_STORAGE_OBSERVATION_UNAVAILABLE')
    return parse(p.stdout,endpoint)

def review(identity,target,wp,observed):
    key=target_key(target,identity);validate_wp(wp,identity)
    ready=all(observed[k] is True for k in ('innodb_base_table','column_contract_matched','full_unique_name_index'))
    visible=observed['native_global_trigger_grant_observed'] is True
    state=('NATIVE_STORAGE_SHAPE_MISMATCH' if not ready else
           'NATIVE_TRIGGERS_PRESENT' if observed['visible_trigger_count'] else
           'NATIVE_ZERO_TRIGGERS_WITH_GLOBAL_GRANT_OBSERVED' if visible else
           'NATIVE_TRIGGER_VISIBILITY_UNPROVEN')
    return {'contract':'mad4b.database.independent-storage-review.v1','target':identity['company']+':'+identity['environment'],
            'native_target_sha256':digest(key),'endpoint_sha256':wp['endpoint_sha256'],
            'storage_observation':observed,'state':state,'transaction_bound':False,
            'trigger_visibility_complete':False,'trigger_policy_verified':False,
            'operational_transaction_ready':False,'authorizing':False,'mutation_performed':False}

def collect(registry,policy,bindings,key,op):
    identity=registry[key];scope=policy['scopes'].get(key,{})
    if (not scope_review(registry,policy,key,local_bindings=bindings)['host_scope_identity_matched']
        or live.reader_selection(identity,scope,bindings.get(key)) not in ('CENTRAL_SOURCE','ORIGINAL_LOCAL_WPCLI_READ')
        or policy.get('allow_raw_sql') is not True or scope.get('allow_operator') is not True or scope.get('allow_sql') is not True):
        return {'target':key,'state':'NATIVE_STORAGE_READER_NOT_ADMITTED','authorizing':False,'mutation_performed':False}
    if op.authority()!=policy:raise ValueError('ORIGINAL_HOST_POLICY_CHANGED')
    target=op.scoped_sql_runtime(identity['company'],identity['environment'])
    target_key(target,identity)
    wp=validate_wp(_collect_fixed(identity,policy,bindings[key],'database_endpoint'),identity)
    first=native(target,wp)
    after=op.scoped_sql_runtime(identity['company'],identity['environment'])
    if target_key(after,identity)!=target_key(target,identity) or native(after,wp)!=first or op.authority()!=policy:
        raise ValueError('NATIVE_STORAGE_SCOPE_CHANGED')
    return review(identity,target,wp,first)

if __name__=='__main__':
    m,p=live.host_reader()
    registry=available_read(live.registered_environments,time.monotonic()+35);bindings=live.local_bindings(m)
    op=original_operator();op.root_session();out={}
    for key in sorted(registry):
        try:out[key]=collect(registry,p,bindings,key,op)
        except Exception as e:out[key]={'target':key,'state':'NATIVE_STORAGE_READ_FAILED','error_class':type(e).__name__,'authorizing':False,'mutation_performed':False}
    if available_read(live.registered_environments,time.monotonic()+15)!=registry or live.host_reader()[1]!=p or live.local_bindings(m)!=bindings:
        raise ValueError('ORIGINAL_SCOPE_CHANGED_DURING_OBSERVATION')
    print(json.dumps(out,indent=2))
