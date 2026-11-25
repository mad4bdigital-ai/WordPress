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
KEYS=set('contract site_uuid profile_digest enrolled origin environment plugins theme post_types taxonomies definition_tables resources languages default_language definition_option_names jet_definitions jet_definition_families jet_meta_boxes fluent_form_definitions registered_widgets registered_dynamic_tags wpml_translation_policy selected_definition_options resource_meta_keys'.split())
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
