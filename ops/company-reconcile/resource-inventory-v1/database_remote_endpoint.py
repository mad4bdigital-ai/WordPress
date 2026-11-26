"""One typed remote database observation contract for staging and production.
The original router determines transport from registered capabilities, never
from the environment name. A denied route has no direct SSH fallback.
"""
import time
from compare import digest
import live_inventory as live
from database_schema_capture import available_read
from database_endpoint_review import validate_wp
from database_schema_census import validate
from database_transactional_readiness import review

def observe(company,environment,deadline):
    if environment not in ('staging','production') or deadline<=time.monotonic():
        raise ValueError('REMOTE_DATABASE_READER_ENVIRONMENT_NOT_QUALIFIED')
    key=company+':'+environment
    identity=available_read(live.registered_environments,deadline).get(key)
    if not isinstance(identity,dict) or identity.get('company')!=company or identity.get('environment')!=environment:
        raise ValueError('EXACT_REMOTE_COMPANY_REQUIRED')
    original=live.local_operator().original_router()
    if not all(callable(getattr(original,k,None)) for k in ('database_inventory_status','database_inventory')):
        raise ValueError('ORIGINAL_DATABASE_ROUTER_NOT_INSTALLED')
    status=original.database_inventory_status(key)
    if (status.get('state')!='DATABASE_OPERATION_ADMITTED'
        or status.get('operation')!='database.schema.inventory.read'
        or status.get('target')!=key or status.get('authorizing') is not False
        or any(status.get(k)!=identity[v] for k,v in
               (('site_uuid','site_uuid'),('canonical_origin','origin'),('environment','environment')))):
        raise ValueError('ORIGINAL_DATABASE_OPERATION_NOT_ADMITTED')
    result=original.database_inventory(key)
    if (result.get('contract')!='mad4b.database.remote-router-observation.v1'
        or result.get('target')!=key or result.get('operation')!=status['operation']
        or result.get('provider') not in status['providers']
        or result.get('read_only') is not True or result.get('authorizing') is not False
        or result.get('mutation_performed') is not False):
        raise ValueError('ORIGINAL_DATABASE_ROUTER_OBSERVATION_INVALID')
    doc=result['observation']
    wp=validate_wp(doc['endpoint'],identity)
    snapshot=validate(doc['schema'],identity)
    if (available_read(live.registered_environments,deadline).get(key)!=identity
        or time.monotonic()>deadline):
        raise ValueError('REMOTE_DATABASE_SCOPE_CHANGED')
    readiness=review(identity,snapshot)
    return {'contract':'mad4b.database.remote-endpoint-observation.v1',
            'state':'REMOTE_WORDPRESS_ENDPOINT_OBSERVED','target':identity,
            'endpoint_sha256':wp['endpoint_sha256'],'snapshot_sha256':digest(snapshot),
            'table_count':readiness['observed_tables'],'readiness_sha256':digest(readiness),
            'reader':result['provider'],'router_observation_sha256':digest(result),
            'database_container_required':False,'native_sql_endpoint_verified':False,
            'backup_execution_ready':False,'read_only':True,'authorizing':False,'mutation_performed':False}
