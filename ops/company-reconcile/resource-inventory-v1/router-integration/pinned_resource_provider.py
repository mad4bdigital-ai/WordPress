"""Typed extension of the original Hostinger pinned read owner.
No caller PHP, path, SSH endpoint or general shell authorization.
The deployed original router must explicitly admit this operation and payload.
"""
import hashlib,json,os,re,selectors,shlex,subprocess,time

OP='wordpress.resource.inventory.read'
CONTRACT='mad4b.company.resource.inventory.readonly.v1'
MAX_BYTES=4*1024*1024
MAX_PROBE_BYTES=96*1024
MAX_STDERR_BYTES=128*1024
KEYS=set('contract site_uuid profile_digest enrolled origin environment plugins theme post_types taxonomies definition_tables resources languages default_language definition_option_names jet_definitions jet_definition_families jet_meta_boxes fluent_form_definitions registered_widgets registered_dynamic_tags registered_widget_providers registered_dynamic_tag_providers option_source_providers wpml_translation_policy selected_definition_options resource_meta_keys'.split())
MAPS=('plugins','post_types','taxonomies','definition_tables','jet_definitions','wpml_translation_policy','selected_definition_options','resource_meta_keys')
def sha(raw):return hashlib.sha256(raw).hexdigest()

def bounded_command(argv, timeout=75, *, max_stdout=MAX_BYTES, max_stderr=MAX_STDERR_BYTES):
    """Bound both pipes while the SSH process runs, not after capture."""
    deadline=time.monotonic()+timeout
    output={'stdout':bytearray(),'stderr':bytearray()}
    caps={'stdout':max_stdout,'stderr':max_stderr}
    with subprocess.Popen(argv,stdin=subprocess.DEVNULL,stdout=subprocess.PIPE,
                          stderr=subprocess.PIPE,shell=False) as proc:
        try:
            with selectors.DefaultSelector() as sel:
                for name in output:
                    stream=getattr(proc,name)
                    sel.register(stream,selectors.EVENT_READ,name)
                while sel.get_map():
                    left=deadline-time.monotonic()
                    if left<=0:raise TimeoutError('RESOURCE_READ_TIMEOUT')
                    for key,_ in sel.select(left):
                        chunk=os.read(key.fileobj.fileno(),65536)
                        if not chunk:
                            sel.unregister(key.fileobj)
                            continue
                        name=key.data
                        if len(output[name])+len(chunk)>caps[name]:
                            raise ValueError('RESOURCE_'+name.upper()+'_BOUND')
                        output[name].extend(chunk)
            left=deadline-time.monotonic()
            if left<=0:raise TimeoutError('RESOURCE_READ_TIMEOUT')
            rc=proc.wait(timeout=left)
            return subprocess.CompletedProcess(argv,rc,bytes(output['stdout']).decode('utf-8','strict'),
                                                bytes(output['stderr']).decode('utf-8','replace'))
        except BaseException:
            if proc.poll() is None:proc.kill()
            proc.wait()
            raise

def validate_payload(raw,scope):
    if not isinstance(raw,str) or len(raw.encode('utf-8'))>MAX_BYTES:
        raise ValueError('RESOURCE_OUTPUT_BOUND')
    def unique(pairs):
        result={}
        for k,v in pairs:
            if k in result:raise ValueError('RESOURCE_DUPLICATE_JSON_KEY')
            result[k]=v
        return result
    obj=json.loads(raw,object_pairs_hook=unique,parse_constant=lambda _: (_ for _ in ()).throw(ValueError('RESOURCE_NONFINITE_JSON')))
    if not isinstance(obj,dict) or set(obj)!=KEYS:
        raise ValueError('RESOURCE_SCHEMA_INVALID')
    if (obj['contract']!=CONTRACT or obj['enrolled'] is not True or
        obj['site_uuid']!=scope['site_uuid'] or obj['origin']!=scope['canonical_origin'] or
        obj['environment']!=scope['environment'] or
        not isinstance(obj['profile_digest'],str) or not re.fullmatch('[a-f0-9]{64}',obj['profile_digest'])):
        raise ValueError('RESOURCE_IDENTITY_MISMATCH')
    # PHP encodes an observed empty associative array as []; preserve null
    # as unavailable and normalize only the explicitly defined map fields.
    for k in MAPS:
        if obj[k]==[]:obj[k]={}
    if any(not isinstance(obj[k],dict) for k in MAPS):
        raise ValueError('RESOURCE_MAP_INVALID')
    # The fixed probe now reports reflected provider evidence. Missing
    # registries (null) and observed empty registries remain distinct.
    for k in ('registered_widget_providers','registered_dynamic_tag_providers'):
        if obj[k]==[]:obj[k]={}
        if obj[k] is not None and (not isinstance(obj[k],dict) or any(
            not isinstance(row,dict) or not isinstance(row.get('state'),str)
            for row in obj[k].values())):
            raise ValueError('RESOURCE_PROVIDER_MAP_INVALID')
    callbacks=obj['option_source_providers']
    if callbacks is not None and (not isinstance(callbacks,list) or any(
        not isinstance(row,dict) or not isinstance(row.get('state'),str)
        for row in callbacks)):
        raise ValueError('RESOURCE_CALLBACK_ROWS_INVALID')
    if not isinstance(obj['resources'],list) or len(obj['resources'])>1500 or any(not isinstance(x,dict) for x in obj['resources']):
        raise ValueError('RESOURCE_ROWS_INVALID')
    for row in obj['resources']:
        if row.get('type') not in ('elementor_library','jet-engine','jet-smart-filters','jet-form-builder') or not isinstance(row.get('slug'),str):
            raise ValueError('RESOURCE_ROW_IDENTITY_INVALID')
    return obj

def admitted(router,target,policy,scope,probe_bytes):
    # Existing root policy is necessary, including operation-level opt-in.
    # A home.read decision or SSH login is never sufficient.
    cfg=scope.get('resource_inventory_read')
    return (isinstance(cfg,dict) and cfg.get('operation')==OP and cfg.get('enabled') is True
        and cfg.get('probe_sha256')==sha(probe_bytes)
        and OP in policy.get('allowed_read_operations',[])
        and router.operation_allowed(policy,OP)
        and router.registered_target(target,scope)
        and router.authority(target,scope)=='VERIFIED'
        and scope.get('read_only_hostinger_binding') is True
        and scope.get('preferences')==['hostinger_pinned_read'])

def status(router,target):
    probe=router.root_resource_probe()
    policy=router.load()
    scope=policy.get('targets',{}).get(target)
    if (not isinstance(scope,dict) or not 0<len(probe)<=MAX_PROBE_BYTES or not probe.startswith(b'<?php')
        or not admitted(router,target,policy,scope,probe)):
        return {'state':'RESOURCE_OPERATION_NOT_ADMITTED','operation':OP,'target':target,'authorizing':False}
    return {'state':'RESOURCE_OPERATION_ADMITTED','operation':OP,'target':target,
            'site_uuid':scope['site_uuid'],'canonical_origin':scope['canonical_origin'],
            'environment':scope['environment'],'provider':'hostinger_pinned_read','authorizing':False}

def read(router,target):
    # No caller-provided payload or path. Payload is installed next to the original router.
    probe_bytes=router.root_resource_probe()
    if not 0<len(probe_bytes)<=MAX_PROBE_BYTES or not probe_bytes.startswith(b'<?php'):
        raise ValueError('RESOURCE_PROBE_INVALID')
    policy=router.load()
    scope=policy.get('targets',{}).get(target)
    if not isinstance(scope,dict) or not admitted(router,target,policy,scope,probe_bytes):
        raise ValueError('RESOURCE_OPERATION_NOT_ADMITTED')
    provider=scope['providers']['hostinger_pinned_read']
    if router.pinned_hostinger_preflight(target,scope,provider)!='READY':
        raise ValueError('RESOURCE_PRE_READ_IDENTITY_UNVERIFIED')
    module,root,ssh=router.pinned_hostinger_read_scope(target,scope,provider)
    # Fixed structural inventory, no mutation commands or customer rows.
    cmd='cd '+shlex.quote(root)+' && wp --skip-themes eval '+shlex.quote(probe_bytes[5:].decode('utf-8'))
    result=bounded_command(module.ssh_cmd(ssh)+[cmd],75)
    if result.returncode!=0:
        raise RuntimeError('RESOURCE_READ_FAILED')
    obj=validate_payload(result.stdout,scope)
    fresh=router.load()
    current=fresh.get('targets',{}).get(target)
    if current!=scope or not admitted(router,target,fresh,current,router.root_resource_probe()):
        raise ValueError('RESOURCE_SCOPE_CHANGED_DURING_READ')
    if router.pinned_hostinger_preflight(target,current,provider)!='READY':
        raise ValueError('RESOURCE_POST_READ_IDENTITY_UNVERIFIED')
    return obj

# Database metadata is a distinct typed operation; the resource inventory
# permission or a scalar WP-CLI read is not a substitute for its admission.
DB_OP='database.schema.inventory.read'
DB_ENDPOINT='mad4b.database.wordpress-endpoint-observation.v1'
DB_SCHEMA='mad4b.database.structural-census.v1'

def database_payload(raw,scope):
    if not isinstance(raw,str) or len(raw.encode('utf-8'))>MAX_BYTES:
        raise ValueError('DATABASE_OUTPUT_BOUND')
    def unique(pairs):
        out={}
        for key,value in pairs:
            if key in out:raise ValueError('DATABASE_DUPLICATE_JSON_KEY')
            out[key]=value
        return out
    doc=json.loads(raw,object_pairs_hook=unique,
                   parse_constant=lambda _: (_ for _ in ()).throw(ValueError('DATABASE_NONFINITE_JSON')))
    if not isinstance(doc,dict) or set(doc)!= {'endpoint','schema'}:
        raise ValueError('DATABASE_OBSERVATION_INVALID')
    endpoint,schema=doc['endpoint'],doc['schema']
    for item,contract in ((endpoint,DB_ENDPOINT),(schema,DB_SCHEMA)):
        if (not isinstance(item,dict) or item.get('contract')!=contract
            or item.get('site_uuid')!=scope.get('site_uuid')
            or item.get('origin')!=scope.get('canonical_origin')
            or item.get('environment')!=scope.get('environment')
            or item.get('enrolled') is not True or item.get('read_only') is not True
            or item.get('authorizing') is not False):
            raise ValueError('DATABASE_OBSERVATION_IDENTITY_MISMATCH')
    if (set(endpoint)!={'contract','site_uuid','origin','environment','enrolled',
                       'endpoint_sha256','table_prefix','read_only','authorizing','mutation_performed'}
        or endpoint['mutation_performed'] is not False
        or not isinstance(endpoint['endpoint_sha256'],str)
        or not re.fullmatch('[a-f0-9]{64}',endpoint['endpoint_sha256'])
        or not isinstance(endpoint['table_prefix'],str)
        or not re.fullmatch('[A-Za-z0-9_]{1,64}',endpoint['table_prefix'])
        or set(schema)!={'contract','site_uuid','origin','environment','enrolled','tables',
                        'read_only','authorizing','complete_schema_verified'}
        or schema['complete_schema_verified'] is not False
        or not isinstance(schema['tables'],dict)):
        raise ValueError('DATABASE_OBSERVATION_SHAPE_INVALID')
    for name,row in schema['tables'].items():
        if (not isinstance(name,str) or not re.fullmatch('[A-Za-z0-9_]{1,64}',name)
            or len(endpoint['table_prefix']+name)>64
            or not isinstance(row,dict)
            or set(row)!={'table','columns','indexes','constraints','keys'}
            or not isinstance(row['table'],dict)
            or any(not isinstance(row[k],list) for k in ('columns','indexes','constraints','keys'))
            or not row['columns']):
            raise ValueError('DATABASE_TABLE_METADATA_INVALID')
    return doc

def database_admitted(router,target,policy,scope,probe_bytes):
    cfg=scope.get('database_schema_inventory_read')
    return (isinstance(cfg,dict) and cfg.get('operation')==DB_OP
            and cfg.get('enabled') is True
            and cfg.get('probe_sha256')==sha(probe_bytes)
            and router.operation_allowed(policy,DB_OP)
            and router.registered_target(target,scope)
            and router.authority(target,scope)=='VERIFIED')

def database_status(router,target):
    probe=router.root_database_probe()
    policy=router.load()
    scope=policy.get('targets',{}).get(target)
    if (not isinstance(scope,dict) or not 0<len(probe)<=MAX_PROBE_BYTES
        or not probe.startswith(b'<?php') or not database_admitted(router,target,policy,scope,probe)):
        return {'state':'DATABASE_OPERATION_NOT_ADMITTED','operation':DB_OP,
                'target':target,'authorizing':False}
    lanes=[lane for lane in scope.get('preferences',[])
           if lane in ('cross_ssh_wpcli','hostinger_pinned_read')
           and isinstance(scope.get('providers',{}).get(lane),dict)]
    if scope.get('read_only_hostinger_binding') is True:
        lanes=[lane for lane in lanes if lane=='hostinger_pinned_read']
    if not lanes:
        return {'state':'DATABASE_REMOTE_PROVIDER_UNAVAILABLE','operation':DB_OP,
                'target':target,'authorizing':False}
    return {'state':'DATABASE_OPERATION_ADMITTED','operation':DB_OP,
            'target':target,'site_uuid':scope['site_uuid'],
            'canonical_origin':scope['canonical_origin'],'environment':scope['environment'],
            'providers':lanes,'authorizing':False}

def database_read(router,target):
    initial=database_status(router,target)
    if initial['state']!='DATABASE_OPERATION_ADMITTED':
        raise ValueError(initial['state'])
    probe=router.root_database_probe()
    policy=router.load()
    scope=policy.get('targets',{}).get(target)
    if not isinstance(scope,dict) or not database_admitted(router,target,policy,scope,probe):
        raise ValueError('DATABASE_OPERATION_NOT_ADMITTED')
    for lane in initial['providers']:
        provider=scope.get('providers',{}).get(lane)
        if not isinstance(provider,dict):raise ValueError('DATABASE_SCOPE_CHANGED')
        pre=router.cross_preflight if lane=='cross_ssh_wpcli' else router.pinned_hostinger_preflight
        state=pre(target,scope,provider)
        if state=='READY':break
        if state not in ('PROVIDER_UNAVAILABLE','PROVIDER_NOT_ENROLLED','CAPABILITY_NOT_SUPPORTED'):
            raise ValueError('DATABASE_REMOTE_IDENTITY_UNVERIFIED')
    else:raise ValueError('DATABASE_REMOTE_PROVIDER_UNAVAILABLE')
    # Exactly one dispatch. A failed or uncertain read never falls back.
    if lane=='cross_ssh_wpcli':
        module=router.registry_module()
        binding=provider['registered_target']
        root=provider['expected_root']
        if module.guard(binding)!=root:raise ValueError('DATABASE_REMOTE_ROOT_CHANGED')
        prefix,endpoint,_,_=module.ssh_base(binding)
        argv=prefix+[endpoint,shlex.join(['/usr/local/bin/wp','--path='+root,
              '--skip-themes','eval',probe[5:].decode('utf-8')])]
    else:
        module,root,ssh=router.pinned_hostinger_read_scope(target,scope,provider)
        argv=module.ssh_cmd(ssh)+['cd '+shlex.quote(root)+' && wp --skip-themes eval '+shlex.quote(probe[5:].decode('utf-8'))]
    result=bounded_command(argv,75)
    if result.returncode!=0:raise RuntimeError('DATABASE_REMOTE_READ_FAILED')
    doc=database_payload(result.stdout,scope)
    fresh=router.load()
    current=fresh.get('targets',{}).get(target)
    if (current!=scope or router.root_database_probe()!=probe
        or not database_admitted(router,target,fresh,current,probe)
        or pre(target,current,provider)!='READY'):
        raise ValueError('DATABASE_SCOPE_CHANGED_DURING_READ')
    return {'contract':'mad4b.database.remote-router-observation.v1','operation':DB_OP,
            'target':target,'provider':lane,'probe_sha256':sha(probe),'observation':doc,
            'read_only':True,'authorizing':False,'mutation_performed':False}
