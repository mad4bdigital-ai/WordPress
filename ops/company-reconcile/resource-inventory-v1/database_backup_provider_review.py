"""Observe Coolify service database components against an existing native target.
No backup schedules, credentials, exports, or restore operations are issued.
"""
import re
from compare import digest

def review(identity,native_target,service_response,standalone_response):
    if (native_target.get('contract')!='mad4b.faore.native-operator-dynamic-target.v1'
        or native_target.get('company_id')!=identity.get('company')
        or native_target.get('environment')!=identity.get('environment')
        or native_target.get('site_uuid')!=identity.get('site_uuid')
        or native_target.get('canonical_origin')!=identity.get('origin')
        or native_target.get('authorization_created') is not False
        or native_target.get('read_only') is not True):
        raise ValueError('NATIVE_TARGET_IDENTITY_MISMATCH')
    service=service_response.get('data')
    if not isinstance(service,dict) or service.get('service_uuid')!=native_target.get('coolify_service_uuid'):
        raise ValueError('SERVICE_IDENTITY_MISMATCH')
    rows=service.get('databases')
    if not isinstance(rows,list):raise ValueError('SERVICE_COMPONENTS_INVALID')
    ids=set();components=[]
    for row in rows:
        uid=row.get('uuid');name=row.get('name');image=row.get('image')
        if (not isinstance(uid,str) or not re.fullmatch(r'[a-z0-9]{20,64}',uid)
            or uid in ids or not isinstance(name,str) or not isinstance(image,str)):
            raise ValueError('SERVICE_COMPONENT_IDENTITY_INVALID')
        ids.add(uid)
        family=image.split('@',1)[0].rsplit('/',1)[-1].split(':',1)[0]
        components.append({'component_uuid':uid,'component_name':name,'image_family':family,
                           'status':row.get('status')})
    candidates=[r for r in components if r['component_name']=='db' and r['image_family'] in ('mariadb','mysql')]
    standalone=standalone_response.get('data')
    page=standalone_response.get('_pagination',{})
    complete=(isinstance(standalone,list) and page.get('page')==1 and
              page.get('total')==len(standalone) and page.get('total_pages') in (0,1))
    standalone_ids={r.get('uuid') for r in standalone if isinstance(r,dict)} if complete else set()
    exact=candidates[0] if len(candidates)==1 else None
    if exact is None:state='SERVICE_DATABASE_COMPONENT_UNRESOLVED'
    elif exact['component_uuid'] in standalone_ids:state='RESOURCE_TYPE_CONFLICT_REVIEW'
    elif not complete:state='STANDALONE_INVENTORY_INCOMPLETE'
    else:state='SERVICE_DATABASE_COMPONENT_OBSERVED'
    return {'contract':'mad4b.database.backup-provider-observation.v1',
            'company':identity['company'],'environment':identity['environment'],
            'site_uuid':identity['site_uuid'],'canonical_origin':identity['origin'],
            'native_target_sha256':digest(native_target),'service_uuid':service['service_uuid'],
            'service_observation_sha256':digest(service_response),
            'standalone_observation_sha256':digest(standalone_response),
            'standalone_inventory_complete':complete,'components':components,
            'state':state,'database_component_candidate':exact,
            'standalone_backup_api_applicability_verified':False,
            'service_backup_provider_verified':False,'component_container_link_verified':False,
            'backup_capture_performed':False,'restore_verified':False,
            'migration_eligible':False,'authorizing':False,'mutation_performed':False}
