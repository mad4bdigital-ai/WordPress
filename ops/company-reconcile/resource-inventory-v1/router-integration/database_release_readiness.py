"""Read-only publication and environment coverage review.
Never writes the owner catalog, grants, router or policy.
"""
import hashlib
import json
import stat
from pathlib import Path
from build_single_router import build

HERE=Path(__file__).resolve().parent
OP='database.schema.inventory.read'
LIVE=Path('/opt/mad4b-company-transport/unified-execution-router-v1/router.py')
SOURCE='ops/company-reconcile/resource-inventory-v1/router-integration/router.single.py'
LANES=('cross_ssh_wpcli','hostinger_pinned_read')
RESOURCE_OP='wordpress.resource.inventory.read'

def sha(data):return hashlib.sha256(data).hexdigest()

def trusted_bytes(path):
    info=path.lstat()
    if not stat.S_ISREG(info.st_mode) or info.st_uid!=0 or info.st_mode&0o022 or info.st_size>2000000:
        raise ValueError('ROUTER_PREIMAGE_UNTRUSTED')
    return path.read_bytes()

def release_review(manifest,candidate,live_bytes,catalog):
    spec=manifest['single_file_release']
    if (spec['source']!=SOURCE or spec['target']!='router.py'
        or spec['requires_existing_owner_claim'] is not True
        or sha(candidate)!=spec['sha256']):
        raise ValueError('ROUTER_RELEASE_SOURCE_DRIFT')
    claims=[]
    for owner,record in catalog.get('owners',{}).items():
        if record.get('target_root')==str(LIVE.parent):
            for claim in record.get('file_claims',[]):
                if claim.get('target')==LIVE.name:
                    claims.append((owner,claim.get('source')))
    exact=len(claims)==1 and claims[0][1]==SOURCE
    before=sha(live_bytes)
    state=('SOURCE_ALREADY_INSTALLED' if before==spec['sha256'] else
           'LIVE_PREIMAGE_MATCHED' if before==spec['expected_before_sha256'] else
           'LIVE_PREIMAGE_DRIFT')
    return {'state':state,'live_sha256':before,'candidate_sha256':spec['sha256'],
            'owner_claim_verified':exact,'owner_id':claims[0][0] if exact else None,
            'source_publisher_release_required':state!='SOURCE_ALREADY_INSTALLED',
            'release_authorized':False,'installation_performed':False}

def policy_review(registry,router,policy,probe_hash,*,host_policy=None,local_bindings=None):
    from database_inventory import local_binding_matches
    rows=[]
    for target,identity in sorted(registry.items()):
        if identity.get('environment') not in ('staging','production'):continue
        row={'target':target,'environment':identity['environment'],'operation':OP,
             'providers':[],'authorizing':False,'policy_mutated':False}
        scope=policy.get('targets',{}).get(target)
        local_scope=(host_policy or {}).get('scopes',{}).get(target)
        local_binding=(local_bindings or {}).get(target)
        if ((host_policy or {}).get('revoked') is False
            and target==identity.get('company','')+':'+identity['environment']
            and identity.get('site_uuid') and identity.get('origin')
            and local_binding_matches(identity,local_scope,local_binding)):
            row.update(state='ORIGINAL_LOCAL_PROVIDER_REGISTERED',providers=['original_local_wpcli'])
        elif (not isinstance(scope,dict) or target!=identity.get('company','')+':'+identity['environment']
            or any(scope.get(k)!=identity.get(v) for k,v in
                    (('site_uuid','site_uuid'),('canonical_origin','origin'),('environment','environment')))):
            row['state']='ORIGINAL_TARGET_NOT_MATCHED'
        elif not router.registered_target(target,scope) or router.authority(target,scope)!='VERIFIED':
            row['state']='ORIGINAL_AUTHORITY_NOT_VERIFIED'
        else:
            lanes=[lane for lane in scope.get('preferences',[])
                   if lane in LANES and isinstance(scope.get('providers',{}).get(lane),dict)
                   and (scope.get('read_only_hostinger_binding') is not True or lane=='hostinger_pinned_read')]
            row['providers']=lanes
            cfg=scope.get('database_schema_inventory_read')
            admitted=(OP in policy.get('allowed_read_operations',[])
                      and isinstance(cfg,dict) and cfg.get('operation')==OP
                      and cfg.get('enabled') is True and cfg.get('probe_sha256')==probe_hash)
            row['state']=('NO_REGISTERED_REMOTE_PROVIDER' if not lanes else
                          'DATABASE_POLICY_PRESENT' if admitted else 'DATABASE_POLICY_ADMISSION_REQUIRED')
            if lanes and not admitted:
                row['proposed_operation_binding']={'operation':OP,'enabled':True,'probe_sha256':probe_hash}
        rows.append(row)
    return rows

def resource_policy_review(registry,router,policy,probe_hash,*,host_policy,local_bindings):
    # Review the existing typed resource owner separately from database reads.
    # A database binding, home.read, or a Staging provider cannot admit a
    # different operation on Production.
    from live_inventory import reader_selection
    rows=[]
    for target,identity in sorted(registry.items()):
        row={'target':target,'environment':identity['environment'],'operation':RESOURCE_OP,
             'providers':[],'authorizing':False,'policy_mutated':False}
        host_scope=host_policy.get('scopes',{}).get(target)
        if target!=identity.get('company','')+':'+identity['environment'] or not identity.get('site_uuid') or not identity.get('origin'):
            row['state']='ORIGINAL_TARGET_NOT_MATCHED'
        else:
            route=reader_selection(identity,host_scope,local_bindings.get(target))
            if route in ('CENTRAL_SOURCE','ORIGINAL_LOCAL_WPCLI_READ','PINNED_STAGING_READ'):
                row.update(state='ORIGINAL_READER_SELECTED',providers=[route])
            else:
                scope=policy.get('targets',{}).get(target)
                if not isinstance(scope,dict) or any(scope.get(k)!=identity.get(v) for k,v in
                     (('site_uuid','site_uuid'),('canonical_origin','origin'),('environment','environment'))):
                    row['state']='ORIGINAL_TARGET_NOT_MATCHED'
                elif not router.registered_target(target,scope) or router.authority(target,scope)!='VERIFIED':
                    row['state']='ORIGINAL_AUTHORITY_NOT_VERIFIED'
                elif (scope.get('read_only_hostinger_binding') is not True
                      or scope.get('preferences')!=['hostinger_pinned_read']
                      or not isinstance(scope.get('providers',{}).get('hostinger_pinned_read'),dict)):
                    row['state']='NO_REGISTERED_PINNED_RESOURCE_PROVIDER'
                else:
                    row['providers']=['hostinger_pinned_read']
                    cfg=scope.get('resource_inventory_read')
                    present=(RESOURCE_OP in policy.get('allowed_read_operations',[])
                       and isinstance(cfg,dict) and cfg.get('operation')==RESOURCE_OP
                       and cfg.get('enabled') is True and cfg.get('probe_sha256')==probe_hash)
                    row['state']='RESOURCE_POLICY_PRESENT' if present else 'RESOURCE_POLICY_ADMISSION_REQUIRED'
                    if not present:
                        row['proposed_operation_binding']={'operation':RESOURCE_OP,'enabled':True,'probe_sha256':probe_hash}
        rows.append(row)
    return rows

def main():
    import sys
    sys.path.insert(0,str(HERE.parent))
    sys.path.insert(0,str(HERE.parents[2]/'native-source-publisher-v1'))
    import live_inventory as live
    import native_host_source_ownership as ownership
    manifest=json.loads((HERE/'manifest.json').read_text())
    candidate=build()
    if candidate!=(HERE/'router.single.py').read_bytes():
        raise ValueError('ROUTER_PACKAGE_NOT_REPRODUCIBLE')
    catalog=ownership.checked_host_catalog()
    release=release_review(manifest,candidate,trusted_bytes(LIVE),catalog)
    original=live.local_operator().original_router()
    reader,host_policy=live.host_reader()
    registry=live.registered_environments(); policy=original.load(); bindings=live.local_bindings(reader)
    rows=policy_review(registry,original,policy,manifest['database_probe_sha256'],
                       host_policy=host_policy,local_bindings=bindings)
    resources=resource_policy_review(registry,original,policy,manifest['probe_sha256'],
                       host_policy=host_policy,local_bindings=bindings)
    print(json.dumps({'contract':'mad4b.database.remote-router-release-review.v1',
                     'release':release,'targets':rows,'resource_targets':resources,'authorizing':False,
                     'mutation_performed':False},sort_keys=True))
if __name__=='__main__':main()
