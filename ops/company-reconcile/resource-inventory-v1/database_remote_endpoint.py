"""Read remote WordPress effective DB endpoint and metadata via original pinned reader.
A remote symbolic runtime is not a Docker target or an executable backup plan.
"""
import time
from compare import digest
import live_inventory as live
from database_schema_capture import combined_probe,available_read
from database_endpoint_review import validate_wp
from database_schema_census import validate
from database_transactional_readiness import review

def observe(company,environment,deadline):
    if environment!='staging' or deadline<=time.monotonic():
        raise ValueError('REMOTE_DATABASE_READER_ENVIRONMENT_NOT_QUALIFIED')
    key=company+':'+environment
    identity=available_read(live.registered_environments,deadline).get(key)
    if not isinstance(identity,dict) or identity.get('company')!=company or identity.get('environment')!=environment:
        raise ValueError('EXACT_REMOTE_COMPANY_REQUIRED')
    reader,policy=live.host_reader()
    scope=policy.get('scopes',{}).get(key)
    if (not isinstance(scope,dict) or scope.get('allow_operator') is not True
        or scope.get('allow_pinned_wpcli_read') is not True
        or live.reader_selection(identity,scope)!='PINNED_STAGING_READ'):
        raise ValueError('ORIGINAL_REMOTE_DATABASE_READ_SCOPE_REQUIRED')
    result,runtime=available_read(lambda:reader.remote_wordpress_read(
        scope,company,environment,combined_probe()),deadline)
    if not isinstance(result,dict) or set(result)!={'endpoint','schema'}:
        raise ValueError('REMOTE_DATABASE_OBSERVATION_INVALID')
    wp=validate_wp(result['endpoint'],identity)
    snapshot=validate(result['schema'],identity)
    if not isinstance(runtime,str) or not runtime.endswith('-external-wpcli'):
        raise ValueError('REMOTE_RUNTIME_BINDING_INVALID')
    _,after=live.host_reader()
    if (after.get('scopes',{}).get(key)!=scope
        or available_read(live.registered_environments,deadline).get(key)!=identity
        or time.monotonic()>deadline):
        raise ValueError('REMOTE_DATABASE_SCOPE_CHANGED')
    readiness=review(identity,snapshot)
    return {'contract':'mad4b.database.remote-endpoint-observation.v1',
            'state':'REMOTE_WORDPRESS_ENDPOINT_OBSERVED','target':identity,
            'runtime_binding_sha256':digest({'scope':scope['registry_binding'],'runtime':runtime}),
            'endpoint_sha256':wp['endpoint_sha256'],'snapshot_sha256':digest(snapshot),
            'table_count':readiness['observed_tables'],'readiness_sha256':digest(readiness),
            'reader':'original_pinned_wpcli','database_container_required':False,
            'native_sql_endpoint_verified':False,'backup_execution_ready':False,
            'read_only':True,'authorizing':False,'mutation_performed':False}
