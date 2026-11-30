"""Common metadata observation across exact local and remote hosting.
No caller-controlled SQL, new grants, tenant rows or backup dispatch.
"""
import math
import time
from compare import digest
import live_inventory as live
from database_schema_capture import combined_observation,available_read
from database_transactional_readiness import review
import database_remote_endpoint as remote

def local_binding_matches(identity,scope,binding):
    return (isinstance(scope,dict) and scope.get('allow_operator') is True
            and not scope.get('registry_binding')
            and all(scope.get(k) in (None,'',identity[v]) for k,v in
                    (('site_uuid','site_uuid'),('canonical_origin','origin'),
                     ('site_environment','environment')))
            and isinstance(binding,dict) and not binding.get('transport_kind')
            and binding.get('site_uuid')==identity['site_uuid']
            and binding.get('canonical_origin')==identity['origin']
            and isinstance(binding.get('target_container'),str)
            and bool(binding['target_container']))

def observe(company,environment,deadline):
    if (environment not in ('staging','production') or type(deadline) not in (int,float)
        or not math.isfinite(deadline) or deadline<=time.monotonic()):
        raise ValueError('DATABASE_INVENTORY_SCOPE_INVALID')
    key=company+':'+environment
    identity=available_read(live.registered_environments,deadline).get(key)
    if (not isinstance(identity,dict) or identity.get('company')!=company
        or identity.get('environment')!=environment
        or not identity.get('site_uuid') or not identity.get('origin')):
        raise ValueError('DATABASE_INVENTORY_IDENTITY_REQUIRED')
    reader,policy=live.host_reader()
    scope=policy.get('scopes',{}).get(key)
    if not isinstance(scope,dict) or policy.get('revoked') is not False:
        raise ValueError('DATABASE_INVENTORY_ORIGINAL_SCOPE_REQUIRED')
    binding=live.local_bindings(reader).get(key)
    if local_binding_matches(identity,scope,binding):
        wp,snapshot=available_read(lambda:combined_observation(identity,policy,binding),deadline)
        fresh_reader,fresh_policy=live.host_reader()
        fresh_binding=live.local_bindings(fresh_reader).get(key)
        fresh_scope=fresh_policy.get('scopes',{}).get(key)
        if (fresh_policy.get('revoked') is not False or fresh_scope!=scope
            or fresh_binding!=binding or not local_binding_matches(identity,fresh_scope,fresh_binding)
            or available_read(live.registered_environments,deadline).get(key)!=identity
            or time.monotonic()>deadline):
            raise ValueError('LOCAL_DATABASE_INVENTORY_SCOPE_CHANGED')
        ready=review(identity,snapshot)
        evidence={'target':identity,'reader':'original_local_wpcli',
                  'endpoint_sha256':wp['endpoint_sha256'],'snapshot_sha256':digest(snapshot),
                  'readiness_sha256':digest(ready),'table_count':ready['observed_tables']}
        provenance=digest(evidence)
    elif scope.get('registry_binding'):
        result=remote.observe(company,environment,deadline)
        if result.get('target')!=identity:
            raise ValueError('REMOTE_DATABASE_INVENTORY_SCOPE_CHANGED')
        evidence={k:result[k] for k in ('target','reader','endpoint_sha256','snapshot_sha256',
                                       'readiness_sha256','table_count')}
        provenance=result['router_observation_sha256']
    else:
        raise ValueError('EXACT_DATABASE_INVENTORY_PROVIDER_UNAVAILABLE')
    return {'contract':'mad4b.database.inventory-observation.v1',
            'operation':'database.schema.inventory.read','state':'WORDPRESS_DATABASE_METADATA_OBSERVED',
            **evidence,'provider_observation_sha256':provenance,
            'read_only':True,'native_sql_endpoint_verified':False,
            'backup_execution_ready':False,'execution_authorized':False,
            'authorizing':False,'mutation_performed':False}


def main():
    import argparse,json
    p=argparse.ArgumentParser()
    p.add_argument('--company',required=True)
    p.add_argument('--environment',choices=('staging','production'),required=True)
    p.add_argument('--reader-budget-seconds',type=float,default=120.0)
    a=p.parse_args()
    print(json.dumps(observe(a.company,a.environment,time.monotonic()+a.reader_budget_seconds),sort_keys=True))

if __name__=='__main__':main()
