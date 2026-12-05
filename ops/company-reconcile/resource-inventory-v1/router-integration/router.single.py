#!/usr/bin/env python3
"""MAD4B Unified Execution Router v1.

Three first-class adapters; a read-only WordPress siteurl slice is executable.
The route is chosen BEFORE execution. A failed/uncertain attempt never falls back.
Host operator authority is checked independently from SSH authentication.
"""
from __future__ import annotations
import argparse, datetime as dt, hashlib, importlib.util, json, os, re, stat
import subprocess, sys, tempfile
from pathlib import Path

ROOT=Path('/opt/mad4b-company-transport')
HERE=ROOT/'unified-execution-router-v1'
POLICY=HERE/'policy.json'
OPERATOR=ROOT/'native-operator-v1/host-authority.json'
INVENTORY=ROOT/'environment-inventory-v1.json'
JOURNAL=HERE/'journal'
STATUS=HERE/'status.json'
CONTRACT='mad4b.unified-execution-router.v1'
LANES=('local_wpcli','cross_ssh_wpcli','hostinger_pinned_read','remote_native')
OP='wordpress.siteurl.read'
READ_OPTION_KEYS={OP:'siteurl',
                  'wordpress.home.read':'home',
                  'wordpress.blogname.read':'blogname'}
RESOURCE_OP='wordpress.resource.inventory.read'
DATABASE_OP='database.schema.inventory.read'
ID=re.compile(r'^[a-zA-Z0-9][a-zA-Z0-9._-]{5,127}$')

def secure_json(path):
    st=path.lstat()
    if not stat.S_ISREG(st.st_mode) or st.st_uid!=0 or (st.st_mode&0o022):
        raise ValueError('UNTRUSTED_ROOT_OWNED_POLICY')
    return json.loads(path.read_text())

def load():
    policy=secure_json(POLICY)
    if policy.get('contract')!='mad4b.unified-execution-router.policy.v1':
        raise ValueError('ROUTER_POLICY_INVALID')
    if policy.get('operation')!=OP or policy.get('fallback',{}).get('only_before_dispatch') is not True:
        raise ValueError('ROUTER_FALLBACK_CONTRACT_INVALID')
    allow=policy.get('allowed_read_operations',[OP])
    if not isinstance(allow,list) or not allow or len(set(allow))!=len(allow) or any(v not in set(READ_OPTION_KEYS)|{RESOURCE_OP,DATABASE_OP} for v in allow):
        raise ValueError('UNSUPPORTED_WPCLI_OPERATION_IN_POLICY')
    return discover_enrolled_crossssh(policy)

def discover_enrolled_crossssh(policy):
    """Project already approved Original Host Scopes as router targets.

    This adds no grant, trust root or Production mutation; an exact WordPress
    Site UUID, registered target/root, company environment and host policy
    must all exist before a new remote target can enter the route catalog.
    """
    original=secure_json(OPERATOR)
    registered=secure_json(INVENTORY).get('targets',{})
    native=registry_module().TARGETS
    if original.get('contract')!='mad4b.native-vps-operator.v1' or original.get('revoked') is not False:
        raise ValueError('ORIGINAL_HOST_AUTHORITY_UNAVAILABLE')
    for target,host in original.get('scopes',{}).items():
        if target in policy['targets'] or not isinstance(host,dict) or ':' not in target:
            continue
        company,environment=target.rsplit(':',1)
        binding=host.get('registry_binding')
        site=registered.get(target)
        target_config=native.get(binding)
        if (environment not in ('staging','production')
            or host.get('allow_operator') is not True
            or host.get('allow_remote_shell') is not True
            or not isinstance(binding,str) or binding.split(':')[-1]!=environment
            or not isinstance(site,dict) or not isinstance(target_config,dict)):
            continue
        uuid=host.get('site_uuid')
        origin=host.get('canonical_origin')
        expected=host.get('expected_root')
        if (not isinstance(uuid,str) or len(uuid)!=36
            or not isinstance(origin,str) or not origin.startswith('https://')
            or not isinstance(expected,str) or not expected.startswith('/home/')
            or any(site.get(x)!=value for x,value in (
               ('site_uuid',uuid),('canonical_origin',origin),('environment',environment)))
            or target_config.get('site_uuid')!=uuid
            or target_config.get('root')!=expected):
            continue
        policy['targets'][target]={
          'site_uuid':uuid,'canonical_origin':origin,'environment':environment,
          'providers':{'cross_ssh_wpcli':{
             'registered_target':binding,'expected_root':expected}},
          'preferences':['cross_ssh_wpcli','remote_native']}
    return policy

def operation_allowed(policy, operation):
    allowed=policy.get('allowed_read_operations',[OP])
    return isinstance(operation,str) and operation in set(READ_OPTION_KEYS)|{RESOURCE_OP,DATABASE_OP} and operation in allowed

def authority(target,scope):
    """Root's original delegated host policy, not caller-provided identity."""
    try:
        source=secure_json(OPERATOR)
        assigned=source.get('scopes',{}).get(target)
        if source.get('contract')!='mad4b.native-vps-operator.v1' or source.get('revoked') is not False:
            return 'AUTHORITY_DENIED'
        if source.get('host_id')!='srv2030908' or source.get('allow_general_shell') is not True:
            return 'AUTHORITY_DENIED'
        if not isinstance(assigned,dict):
            return 'AUTHORITY_DENIED'
        # A narrowly allowlisted Hostinger WP-CLI read cannot grant the
        # original general root-shell operator capability or a mutation.
        if (scope.get('read_only_hostinger_binding') is True
            and assigned.get('allow_pinned_wpcli_read') is True
            and assigned.get('allow_operator') is False
            and assigned.get('allow_mutation') is False
            and assigned.get('allow_production_mutation') is False
            and assigned.get('allow_remote_shell') is False
            and assigned.get('allow_sql') is False
            and assigned.get('registry_binding')==
                scope.get('providers',{}).get('hostinger_pinned_read',{}).get('ssh_target','')+':'+scope.get('environment','')
            and assigned.get('expected_root')==
                scope.get('providers',{}).get('hostinger_pinned_read',{}).get('expected_root')
            and assigned.get('site_environment')==scope.get('environment')):
            pass
        elif scope.get('read_only_hostinger_binding') is True:
            return 'AUTHORITY_DENIED'
        elif assigned.get('allow_operator') is not True:
            return 'AUTHORITY_DENIED'
        if assigned.get('site_uuid')!=scope.get('site_uuid'):
            return 'SCOPE_MISMATCH'
        if assigned.get('canonical_origin')!=scope.get('canonical_origin'):
            return 'SCOPE_MISMATCH'
        if assigned.get('site_environment',scope.get('environment'))!=scope.get('environment'):
            return 'SCOPE_MISMATCH'
        return 'VERIFIED'
    except (OSError,ValueError,KeyError,TypeError):
        return 'AUTHORITY_DENIED'

def registered_target(target,scope):
    """Never route a request to a different company/site/environment."""
    if target=='tours-central:staging':
        return (scope.get('environment')=='staging'
                and scope.get('canonical_origin')=='https://tours.dev.mad4b.com')
    try:
        row=secure_json(INVENTORY)['targets'][target]
        return all(row.get(k)==scope.get(k) for k in
                   ('canonical_origin','environment','site_uuid'))
    except (OSError,KeyError,ValueError,TypeError):
        return False

def command(argv,timeout=20):
    return subprocess.run(argv,capture_output=True,text=True,check=False,timeout=timeout)

def local_preflight(provider):
    container=provider.get('container')
    if container not in ('php-wkgtkzta35wkkgouwt6ruljc',):
        return 'SCOPE_MISMATCH'
    if provider.get('wp_path')!='/var/www/html':
        return 'SCOPE_MISMATCH'
    try:
        p=command(['/usr/bin/docker','inspect','-f','{{.State.Running}}',container])
        return 'READY' if p.returncode==0 and p.stdout.strip()=='true' else 'PROVIDER_UNAVAILABLE'
    except (OSError,subprocess.TimeoutExpired):
        return 'PROVIDER_UNAVAILABLE'

def registry_module():
    path=ROOT/'registry-remote-v1/registry_remote.py'
    spec=importlib.util.spec_from_file_location('mad4b_router_registry_remote',path)
    module=importlib.util.module_from_spec(spec)
    spec.loader.exec_module(module)
    return module

def cross_preflight(target,scope,provider):
    transport=provider.get('registered_target')
    # Original per-site Host Scope and pinned registry are authoritative.
    # Do not make any one customer/hosting account a universal prerequisite.
    if (not isinstance(transport,str) or not isinstance(target,str)
        or ':' not in target or transport.split(':')[-1]!=target.rsplit(':',1)[-1]):
        return 'SCOPE_MISMATCH'
    expected=provider.get('expected_root')
    try:
        original=secure_json(OPERATOR)['scopes'][target]
        if original.get('allow_remote_shell') is not True:
            return 'AUTHORITY_DENIED'
        if original.get('expected_root')!=expected or original.get('registry_binding')!=transport:
            return 'SCOPE_MISMATCH'
        m=registry_module()
        enrolled=m.TARGETS.get(transport)
        if (not isinstance(enrolled,dict)
            or enrolled.get('root')!=expected
            or enrolled.get('site_uuid')!=scope.get('site_uuid')):
            return 'SCOPE_MISMATCH'
        if m.guard(transport)!=expected:
            return 'SCOPE_MISMATCH'
        # Verify the actual target WordPress instance on the pinned SSH host.
        # This replaces a redundant static binding map for READ operations.
        # A successful generic SSH login or `command -v wp` is insufficient.
        import shlex
        found=m.remote(transport,'command -v wp')
        if found!='/usr/local/bin/wp':
            return 'PROVIDER_UNAVAILABLE'
        home=m.remote(transport,shlex.join(['/usr/local/bin/wp',
            '--path='+expected,'--skip-plugins','--skip-themes',
            'option','get','home']))
        if home.strip()!=scope['canonical_origin']:
            return 'SCOPE_MISMATCH'
        php=('echo wp_json_encode(["site_uuid" => '
             '(class_exists("MAD4B_SCP_Site_Profile") ? '
             'MAD4B_SCP_Site_Profile::site_uuid() : null), '
             '"environment"=>wp_get_environment_type()]);')
        response=m.remote(transport,shlex.join(['/usr/local/bin/wp',
            '--path='+expected,'--skip-themes','eval',php]))
        identity=json.loads(response)
        if (identity.get('site_uuid')!=scope['site_uuid']
            or identity.get('environment')!=scope['environment']):
            return 'SCOPE_MISMATCH'
        return 'READY'
    except ValueError as exc:
        return 'SCOPE_MISMATCH' if 'mismatch' in str(exc) else 'PROVIDER_UNAVAILABLE'
    except (OSError,RuntimeError,subprocess.TimeoutExpired,KeyError,TypeError):
        return 'PROVIDER_UNAVAILABLE'

def pinned_hostinger_read_scope(target,scope,provider):
    """Resolve exact company/environment/host from existing root-owned registry.

    No target may be inferred solely from SSH accessibility or a caller
    supplied shell path. The already approved scope stays read-only.
    """
    if (not isinstance(target,str) or ':' not in target
        or scope.get('read_only_hostinger_binding') is not True
        or scope.get('company_id')!=target.rsplit(':',1)[0]
        or target!=scope.get('company_id','')+':'+scope.get('environment','')
        or not isinstance(scope.get('environment'),str)
        or not re.fullmatch(r'[a-z][a-z0-9_-]{1,39}',scope['environment'])
        or not isinstance(scope.get('site_uuid'),str)
        or not isinstance(provider,dict)):
        raise ValueError('HOSTINGER_EXACT_READ_SCOPE_INVALID')
    from urllib.parse import urlsplit
    origin=scope.get('canonical_origin','')
    parsed=urlsplit(origin)
    if (parsed.scheme!='https' or not parsed.hostname or parsed.username
        or parsed.password or parsed.port or parsed.query or parsed.fragment
        or parsed.path not in ('','/')):
        raise ValueError('HOSTINGER_ORIGIN_INVALID')
    binding_path=Path('/opt/mad4b-company-provisioning/policies/company-hostinger-site-binding-map-v1.json')
    binding=secure_json(binding_path)
    if binding.get('contract')!='mad4b.company-hostinger-site-binding-map.v1':
        raise ValueError('HOSTINGER_REGISTRY_CONTRACT_INVALID')
    matches=[b for b in binding.get('sites',[]) if
             b.get('company_id')==scope['company_id'] and
             b.get('environment')==scope['environment']]
    if len(matches)!=1:raise ValueError('HOSTINGER_EXACT_BINDING_MISSING')
    row=matches[0]
    if (row.get('origin')!=origin
        or row.get('ssh_target')!=provider.get('ssh_target')
        or row.get('ssh_root')!=provider.get('expected_root')
        or not isinstance(row.get('ssh_root'),str)
        or not row['ssh_root'].startswith('/home/'+str(row.get('ssh_username'))+'/domains/')
        or provider.get('ssh_target') not in ('hosting-1','hosting-2','hosting-3')):
        raise ValueError('HOSTINGER_PROVIDER_REGISTRY_SCOPE_DRIFT')
    import importlib.util
    filename=Path('/opt/mad4b-company-provisioning/bin/company-hostinger-two-route-binding-v1.py')
    spec=importlib.util.spec_from_file_location('mad4b_existing_hostinger_pinned_v1',filename)
    m=importlib.util.module_from_spec(spec);spec.loader.exec_module(m)
    return m,row['ssh_root'],row['ssh_target']


def pinned_hostinger_read_option(target,scope,provider,operation):
    name=READ_OPTION_KEYS.get(operation)
    if name is None:raise ValueError('HOSTINGER_READ_OPERATION_NOT_ALLOWED')
    import shlex
    module,root,ssh=pinned_hostinger_read_scope(target,scope,provider)
    cmd='cd '+shlex.quote(root)+' && wp --skip-plugins --skip-themes option get '+shlex.quote(name)
    result=command(module.ssh_cmd(ssh)+[cmd],38)
    if result.returncode!=0 or len(result.stdout)>2048:
        raise RuntimeError('PINNED_HOSTINGER_WPCLI_READ_UNAVAILABLE')
    return result.stdout.strip()


def pinned_hostinger_preflight(target,scope,provider):
    try:
        module,root,ssh=pinned_hostinger_read_scope(target,scope,provider)
        expected=pinned_hostinger_read_option(target,scope,provider,OP)
        if expected!=scope['canonical_origin']:return 'SCOPE_MISMATCH'
        import shlex
        cmd='cd '+shlex.quote(root)+' && wp --skip-plugins --skip-themes option get mad4b_scp_site_profile_v2 --format=json'
        response=command(module.ssh_cmd(ssh)+[cmd],38)
        if response.returncode!=0 or len(response.stdout)>65536:return 'PROVIDER_UNAVAILABLE'
        profile=json.loads(response.stdout.strip())
        if (profile.get('site_uuid')!=scope['site_uuid']
            or profile.get('canonical_origin')!=scope['canonical_origin']
            or profile.get('environment')!=scope['environment']):
            return 'SCOPE_MISMATCH'
        return 'READY'
    except (OSError,RuntimeError,ValueError,KeyError,TypeError,subprocess.TimeoutExpired):
        return 'PROVIDER_UNAVAILABLE'



def native_preflight(target,scope,provider):
    # A registered broker or SSH session alone does not authorize a new job.
    # Native runtime currently exposes only status/selftest and no execute.
    try:
        p=command(['/usr/local/bin/node','/opt/mad4b-company-provisioning/governed-execution/native-ssh-v1/runtime/native-cli.mjs','status'])
        if p.returncode==0:
            data=json.loads(p.stdout)
            if data.get('contract')=='mad4b.native-managed-ssh-status.v1':
                return 'PROVIDER_NOT_ENROLLED'
    except (OSError,ValueError,subprocess.TimeoutExpired):
        pass
    return 'PROVIDER_NOT_ENROLLED'

def probe(lane,target,scope):
    provider=scope.get('providers',{}).get(lane)
    if not isinstance(provider,dict):
        return 'PROVIDER_NOT_ENROLLED'
    if lane=='local_wpcli':return local_preflight(provider)
    if lane=='cross_ssh_wpcli':return cross_preflight(target,scope,provider)
    if lane=='hostinger_pinned_read':return pinned_hostinger_preflight(target,scope,provider)
    if lane=='remote_native':return native_preflight(target,scope,provider)
    return 'CAPABILITY_NOT_SUPPORTED'

def choose(preferences,states):
    """Fallback only while NOT_STARTED and for identical target/operation."""
    acceptable={'PROVIDER_UNAVAILABLE','PROVIDER_NOT_ENROLLED','CAPABILITY_NOT_SUPPORTED'}
    observations=[]
    for lane in preferences:
        state=states(lane) if callable(states) else states.get(lane,'PROVIDER_NOT_ENROLLED')
        observations.append({'lane':lane,'status':state})
        if state=='READY':
            return {'state':'READY','selected_lane':lane,'routes':observations,
                    'effect_state':'NOT_STARTED'}
        if state not in acceptable:
            return {'state':'DENIED','reason':state,'selected_lane':None,
                    'routes':observations,'effect_state':'NOT_STARTED'}
    return {'state':'NO_ELIGIBLE_ROUTE','selected_lane':None,
            'routes':observations,'effect_state':'NOT_STARTED'}

def plan(target,policy=None,probe_fn=probe,operation=OP):
    policy=policy or load()
    if not operation_allowed(policy,operation):
        return {'contract':CONTRACT,'state':'DENIED','reason':'OPERATION_NOT_ALLOWLISTED'}
    if operation in (RESOURCE_OP,DATABASE_OP):
        return {'contract':CONTRACT,'state':'DENIED','reason':'TYPED_RESOURCE_READER_REQUIRED'}
    scope=policy['targets'].get(target)
    if not isinstance(scope,dict):
        return {'contract':CONTRACT,'state':'DENIED','reason':'TARGET_NOT_ENROLLED'}
    trusted=registered_target(target,scope)
    if not trusted:
        return {'contract':CONTRACT,'state':'DENIED','reason':'SCOPE_MISMATCH'}
    gate=authority(target,scope)
    if gate!='VERIFIED':
        return {'contract':CONTRACT,'state':'DENIED','reason':gate}
    preferences=scope.get('preferences',[])
    if not isinstance(preferences,list) or not preferences or len(set(preferences))!=len(preferences) or any(l not in LANES for l in preferences):
        return {'contract':CONTRACT,'state':'DENIED','reason':'INVALID_ROUTE_ORDER'}
    # Lazy provider preflights: no probing of unselected subsequent routes.
    decision=choose(preferences,lambda lane:probe_fn(lane,target,scope))
    if decision.get('state')=='READY' and policy.get('dynamic_binding',{}).get('required_for_read_router'):
        # Cross-SSH preflight has already independently verified exact
        # WordPress origin, Site UUID and environment against Original Core.
        # The legacy secondary binding catalog must not re-block read-only
        # operations once this stronger live identity proof succeeds.
        if decision['selected_lane'] not in ('cross_ssh_wpcli','hostinger_pinned_read'):
            import dynamic_binding_guard
            binding=dynamic_binding_guard.check(target,scope,decision['selected_lane'])
            if binding!='VERIFIED':
                decision={'state':'WAITING_AUTHORIZED_BINDING','reason':binding,
                          'execution_authorized':False}
        else:
            decision['binding_evidence']='ORIGINAL_SCOPE_PINNED_HOSTINGER_LIVE_WORDPRESS' if decision['selected_lane']=='hostinger_pinned_read' else 'ORIGINAL_SCOPE_PINNED_CROSSSSH_LIVE_WORDPRESS'
    return {'contract':CONTRACT,'target':target,'site_uuid':scope['site_uuid'],
            'canonical_origin':scope['canonical_origin'],'environment':scope['environment'],
            'operation':operation,'production_mutation':False,'authority_source':'native_host_operator_scope',
            'fallback_policy':'PRE_DISPATCH_ONLY_SAME_SCOPE_NO_REPLAY',**decision}

def read_option(lane,scope,operation):
    # No caller-controlled WP-CLI arguments, plugin execution, or arbitrary shell.
    name=READ_OPTION_KEYS.get(operation)
    if name is None:
        raise RuntimeError('OPERATION_NOT_ALLOWLISTED')
    provider=scope['providers'][lane]
    if lane=='local_wpcli':
        args=['/usr/bin/docker','exec','-u','www-data',provider['container'],
              '/usr/local/bin/wp','--path=/var/www/html','--skip-plugins','--skip-themes',
              'option','get',name]
        result=command(args,35)
        if result.returncode!=0: raise RuntimeError('LOCAL_WPCLI_FAILED')
        return result.stdout.strip()
    if lane=='hostinger_pinned_read':
        target=scope.get('company_id','')+':'+scope.get('environment','')
        return pinned_hostinger_read_option(target,scope,provider,operation)
    if lane=='cross_ssh_wpcli':
        import shlex
        m=registry_module()
        root=provider['expected_root']
        if m.TARGETS[provider['registered_target']]['root']!=root:
            raise RuntimeError('REMOTE_ROOT_DRIFT')
        fixed='/usr/local/bin/wp --path='+shlex.quote(root)+ ' --skip-plugins --skip-themes option get '+name
        return m.remote(provider['registered_target'],fixed).strip()
    raise RuntimeError('NATIVE_EXECUTOR_NOT_ENROLLED')

def read_siteurl(lane,scope):
    return read_option(lane,scope,OP)

def atomic_record(path,data):
    fd,tmp=tempfile.mkstemp(prefix='.router-',dir=JOURNAL)
    try:
        with os.fdopen(fd,'w') as f:
            json.dump(data,f,sort_keys=True,indent=2)
            f.write('\n');f.flush();os.fsync(f.fileno())
        os.chmod(tmp,0o600)
        os.replace(tmp,path)
    finally:
        if os.path.exists(tmp):os.unlink(tmp)

def run(target,opid,policy=None,preflight=probe,reader=None,operation=OP):
    if operation in (RESOURCE_OP,DATABASE_OP):
        return {'contract':CONTRACT,'state':'DENIED','reason':'TYPED_RESOURCE_READER_REQUIRED'}
    if not ID.fullmatch(opid):
        return {'contract':CONTRACT,'state':'DENIED','reason':'OPERATION_ID_INVALID'}
    cfg=policy or load()
    decision=plan(target,cfg,preflight,operation)
    if decision.get('state')!='READY':
        return decision
    lane=decision['selected_lane']
    scope=cfg['targets'][target]
    JOURNAL.mkdir(mode=0o700,parents=True,exist_ok=True)
    receipt=JOURNAL/(opid+'.json')
    try:
        fd=os.open(receipt,os.O_CREAT|os.O_EXCL|os.O_NOFOLLOW|os.O_WRONLY,0o600)
    except FileExistsError:
        return {'contract':CONTRACT,'state':'DENIED','reason':'OPERATION_ALREADY_ATTEMPTED_NO_REPLAY'}
    evidence={'contract':CONTRACT,'operation_id':opid,'target':target,
             'site_uuid':scope['site_uuid'],'environment':scope['environment'],
             'canonical_origin':scope['canonical_origin'],'operation':operation,
             'selected_lane':lane,'state':'ATTEMPTED',
             'at':dt.datetime.now(dt.timezone.utc).isoformat(),
             'production_mutation':False,'fallback_after_dispatch':False}
    with os.fdopen(fd,'w') as f:
        json.dump(evidence,f,sort_keys=True);f.write('\n');f.flush();os.fsync(f.fileno())
    # After the attempt is journaled, NEVER try another transport on failure.
    if reader is None:
        reader=lambda lane,scope:read_option(lane,scope,operation)
    try:
        result=reader(lane,scope)
        back=reader(lane,scope)
        if not isinstance(result,str) or not result or len(result)>512 or back!=result or (
                operation==OP and result!=scope['canonical_origin']):
            raise RuntimeError('INDEPENDENT_READBACK_MISMATCH')
        evidence.update({'state':'VERIFIED','result_sha256':hashlib.sha256(result.encode()).hexdigest(),
                         'readback_verified':True})
    except (OSError,RuntimeError,ValueError,KeyError,subprocess.TimeoutExpired):
        evidence.update({'state':'RECONCILIATION_REQUIRED','readback_verified':False})
    atomic_record(receipt,evidence)
    return {'contract':CONTRACT,'target':target,'operation_id':opid,
            'selected_lane':lane,'state':evidence['state'],'execution_attempted':True,
            'readback_verified':evidence['readback_verified'],
            'replay_allowed':False,'receipt_path':str(receipt),
            'production_mutation':False}


# Generated provider; canonical source digests: 44644333e5f94b3e6450b340b5605e7dde6c5196bba49ef1eb9ceff01156a616 / 92787ff9782bd874835ed9155f6cc8767a3d5e81306bc3b880af9a196d4c177c
"""Typed extension of the original Hostinger pinned read owner.
No caller PHP, path, SSH endpoint or general shell authorization.
The deployed original router must explicitly admit this operation and payload.
"""
import hashlib, json, os, re, selectors, shlex, subprocess, time
_resource_OP = 'wordpress.resource.inventory.read'
_resource_CONTRACT = 'mad4b.company.resource.inventory.readonly.v1'
_resource_MAX_BYTES = 4 * 1024 * 1024
_resource_MAX_PROBE_BYTES = 96 * 1024
_resource_MAX_STDERR_BYTES = 128 * 1024
_resource_KEYS = set('contract site_uuid profile_digest enrolled origin environment plugins theme post_types taxonomies definition_tables resources languages default_language definition_option_names jet_definitions jet_definition_families jet_meta_boxes fluent_form_definitions registered_widgets registered_dynamic_tags registered_widget_providers registered_dynamic_tag_providers option_source_providers wpml_translation_policy selected_definition_options resource_meta_keys'.split())
_resource_MAPS = ('plugins', 'post_types', 'taxonomies', 'definition_tables', 'jet_definitions', 'wpml_translation_policy', 'selected_definition_options', 'resource_meta_keys')

def _resource_sha(raw):
    return hashlib.sha256(raw).hexdigest()

def _resource_bounded_command(argv, timeout=75, *, max_stdout=_resource_MAX_BYTES, max_stderr=_resource_MAX_STDERR_BYTES):
    """Bound both pipes while the SSH process runs, not after capture."""
    deadline = time.monotonic() + timeout
    output = {'stdout': bytearray(), 'stderr': bytearray()}
    caps = {'stdout': max_stdout, 'stderr': max_stderr}
    with subprocess.Popen(argv, stdin=subprocess.DEVNULL, stdout=subprocess.PIPE, stderr=subprocess.PIPE, shell=False) as proc:
        try:
            with selectors.DefaultSelector() as sel:
                for name in output:
                    stream = getattr(proc, name)
                    sel.register(stream, selectors.EVENT_READ, name)
                while sel.get_map():
                    left = deadline - time.monotonic()
                    if left <= 0:
                        raise TimeoutError('RESOURCE_READ_TIMEOUT')
                    for key, _ in sel.select(left):
                        chunk = os.read(key.fileobj.fileno(), 65536)
                        if not chunk:
                            sel.unregister(key.fileobj)
                            continue
                        name = key.data
                        if len(output[name]) + len(chunk) > caps[name]:
                            raise ValueError('RESOURCE_' + name.upper() + '_BOUND')
                        output[name].extend(chunk)
            left = deadline - time.monotonic()
            if left <= 0:
                raise TimeoutError('RESOURCE_READ_TIMEOUT')
            rc = proc.wait(timeout=left)
            return subprocess.CompletedProcess(argv, rc, bytes(output['stdout']).decode('utf-8', 'strict'), bytes(output['stderr']).decode('utf-8', 'replace'))
        except BaseException:
            if proc.poll() is None:
                proc.kill()
            proc.wait()
            raise

def _resource_validate_payload(raw, scope):
    if not isinstance(raw, str) or len(raw.encode('utf-8')) > _resource_MAX_BYTES:
        raise ValueError('RESOURCE_OUTPUT_BOUND')

    def unique(pairs):
        result = {}
        for k, v in pairs:
            if k in result:
                raise ValueError('RESOURCE_DUPLICATE_JSON_KEY')
            result[k] = v
        return result
    obj = json.loads(raw, object_pairs_hook=unique, parse_constant=lambda _: (_ for _ in ()).throw(ValueError('RESOURCE_NONFINITE_JSON')))
    if not isinstance(obj, dict) or set(obj) != _resource_KEYS:
        raise ValueError('RESOURCE_SCHEMA_INVALID')
    if obj['contract'] != _resource_CONTRACT or obj['enrolled'] is not True or obj['site_uuid'] != scope['site_uuid'] or (obj['origin'] != scope['canonical_origin']) or (obj['environment'] != scope['environment']) or (not isinstance(obj['profile_digest'], str)) or (not re.fullmatch('[a-f0-9]{64}', obj['profile_digest'])):
        raise ValueError('RESOURCE_IDENTITY_MISMATCH')
    for k in _resource_MAPS:
        if obj[k] == []:
            obj[k] = {}
    if any((not isinstance(obj[k], dict) for k in _resource_MAPS)):
        raise ValueError('RESOURCE_MAP_INVALID')
    for k in ('registered_widget_providers', 'registered_dynamic_tag_providers'):
        if obj[k] == []:
            obj[k] = {}
        if obj[k] is not None and (not isinstance(obj[k], dict) or any((not isinstance(row, dict) or not isinstance(row.get('state'), str) for row in obj[k].values()))):
            raise ValueError('RESOURCE_PROVIDER_MAP_INVALID')
    callbacks = obj['option_source_providers']
    if callbacks is not None and (not isinstance(callbacks, list) or any((not isinstance(row, dict) or not isinstance(row.get('state'), str) for row in callbacks))):
        raise ValueError('RESOURCE_CALLBACK_ROWS_INVALID')
    if not isinstance(obj['resources'], list) or len(obj['resources']) > 1500 or any((not isinstance(x, dict) for x in obj['resources'])):
        raise ValueError('RESOURCE_ROWS_INVALID')
    for row in obj['resources']:
        if row.get('type') not in ('elementor_library', 'jet-engine', 'jet-smart-filters', 'jet-form-builder') or not isinstance(row.get('slug'), str):
            raise ValueError('RESOURCE_ROW_IDENTITY_INVALID')
    return obj

def _resource_admitted(router, target, policy, scope, probe_bytes):
    cfg = scope.get('resource_inventory_read')
    return isinstance(cfg, dict) and cfg.get('operation') == _resource_OP and (cfg.get('enabled') is True) and (cfg.get('probe_sha256') == _resource_sha(probe_bytes)) and (_resource_OP in policy.get('allowed_read_operations', [])) and router.operation_allowed(policy, _resource_OP) and router.registered_target(target, scope) and (router.authority(target, scope) == 'VERIFIED') and (scope.get('read_only_hostinger_binding') is True) and (scope.get('preferences') == ['hostinger_pinned_read'])

def _resource_status(router, target):
    probe = router.root_resource_probe()
    policy = router.load()
    scope = policy.get('targets', {}).get(target)
    if not isinstance(scope, dict) or not 0 < len(probe) <= _resource_MAX_PROBE_BYTES or (not probe.startswith(b'<?php')) or (not _resource_admitted(router, target, policy, scope, probe)):
        return {'state': 'RESOURCE_OPERATION_NOT_ADMITTED', 'operation': _resource_OP, 'target': target, 'authorizing': False}
    return {'state': 'RESOURCE_OPERATION_ADMITTED', 'operation': _resource_OP, 'target': target, 'site_uuid': scope['site_uuid'], 'canonical_origin': scope['canonical_origin'], 'environment': scope['environment'], 'provider': 'hostinger_pinned_read', 'authorizing': False}

def _resource_read(router, target):
    probe_bytes = router.root_resource_probe()
    if not 0 < len(probe_bytes) <= _resource_MAX_PROBE_BYTES or not probe_bytes.startswith(b'<?php'):
        raise ValueError('RESOURCE_PROBE_INVALID')
    policy = router.load()
    scope = policy.get('targets', {}).get(target)
    if not isinstance(scope, dict) or not _resource_admitted(router, target, policy, scope, probe_bytes):
        raise ValueError('RESOURCE_OPERATION_NOT_ADMITTED')
    provider = scope['providers']['hostinger_pinned_read']
    if router.pinned_hostinger_preflight(target, scope, provider) != 'READY':
        raise ValueError('RESOURCE_PRE_READ_IDENTITY_UNVERIFIED')
    module, root, ssh = router.pinned_hostinger_read_scope(target, scope, provider)
    cmd = 'cd ' + shlex.quote(root) + ' && wp --skip-themes eval ' + shlex.quote(probe_bytes[5:].decode('utf-8'))
    result = _resource_bounded_command(module.ssh_cmd(ssh) + [cmd], 75)
    if result.returncode != 0:
        raise RuntimeError('RESOURCE_READ_FAILED')
    obj = _resource_validate_payload(result.stdout, scope)
    fresh = router.load()
    current = fresh.get('targets', {}).get(target)
    if current != scope or not _resource_admitted(router, target, fresh, current, router.root_resource_probe()):
        raise ValueError('RESOURCE_SCOPE_CHANGED_DURING_READ')
    if router.pinned_hostinger_preflight(target, current, provider) != 'READY':
        raise ValueError('RESOURCE_POST_READ_IDENTITY_UNVERIFIED')
    return obj
_resource_DB_OP = 'database.schema.inventory.read'
_resource_DB_ENDPOINT = 'mad4b.database.wordpress-endpoint-observation.v1'
_resource_DB_SCHEMA = 'mad4b.database.structural-census.v1'

def _resource_database_payload(raw, scope):
    if not isinstance(raw, str) or len(raw.encode('utf-8')) > _resource_MAX_BYTES:
        raise ValueError('DATABASE_OUTPUT_BOUND')

    def unique(pairs):
        out = {}
        for key, value in pairs:
            if key in out:
                raise ValueError('DATABASE_DUPLICATE_JSON_KEY')
            out[key] = value
        return out
    doc = json.loads(raw, object_pairs_hook=unique, parse_constant=lambda _: (_ for _ in ()).throw(ValueError('DATABASE_NONFINITE_JSON')))
    if not isinstance(doc, dict) or set(doc) != {'endpoint', 'schema'}:
        raise ValueError('DATABASE_OBSERVATION_INVALID')
    endpoint, schema = (doc['endpoint'], doc['schema'])
    for item, contract in ((endpoint, _resource_DB_ENDPOINT), (schema, _resource_DB_SCHEMA)):
        if not isinstance(item, dict) or item.get('contract') != contract or item.get('site_uuid') != scope.get('site_uuid') or (item.get('origin') != scope.get('canonical_origin')) or (item.get('environment') != scope.get('environment')) or (item.get('enrolled') is not True) or (item.get('read_only') is not True) or (item.get('authorizing') is not False):
            raise ValueError('DATABASE_OBSERVATION_IDENTITY_MISMATCH')
    if set(endpoint) != {'contract', 'site_uuid', 'origin', 'environment', 'enrolled', 'endpoint_sha256', 'table_prefix', 'read_only', 'authorizing', 'mutation_performed'} or endpoint['mutation_performed'] is not False or (not isinstance(endpoint['endpoint_sha256'], str)) or (not re.fullmatch('[a-f0-9]{64}', endpoint['endpoint_sha256'])) or (not isinstance(endpoint['table_prefix'], str)) or (not re.fullmatch('[A-Za-z0-9_]{1,64}', endpoint['table_prefix'])) or (set(schema) != {'contract', 'site_uuid', 'origin', 'environment', 'enrolled', 'tables', 'read_only', 'authorizing', 'complete_schema_verified'}) or (schema['complete_schema_verified'] is not False) or (not isinstance(schema['tables'], dict)):
        raise ValueError('DATABASE_OBSERVATION_SHAPE_INVALID')
    for name, row in schema['tables'].items():
        if not isinstance(name, str) or not re.fullmatch('[A-Za-z0-9_]{1,64}', name) or len(endpoint['table_prefix'] + name) > 64 or (not isinstance(row, dict)) or (set(row) != {'table', 'columns', 'indexes', 'constraints', 'keys'}) or (not isinstance(row['table'], dict)) or any((not isinstance(row[k], list) for k in ('columns', 'indexes', 'constraints', 'keys'))) or (not row['columns']):
            raise ValueError('DATABASE_TABLE_METADATA_INVALID')
    return doc

def _resource_database_admitted(router, target, policy, scope, probe_bytes):
    cfg = scope.get('database_schema_inventory_read')
    return isinstance(cfg, dict) and cfg.get('operation') == _resource_DB_OP and (cfg.get('enabled') is True) and (cfg.get('probe_sha256') == _resource_sha(probe_bytes)) and router.operation_allowed(policy, _resource_DB_OP) and router.registered_target(target, scope) and (router.authority(target, scope) == 'VERIFIED')

def _resource_database_status(router, target):
    probe = router.root_database_probe()
    policy = router.load()
    scope = policy.get('targets', {}).get(target)
    if not isinstance(scope, dict) or not 0 < len(probe) <= _resource_MAX_PROBE_BYTES or (not probe.startswith(b'<?php')) or (not _resource_database_admitted(router, target, policy, scope, probe)):
        return {'state': 'DATABASE_OPERATION_NOT_ADMITTED', 'operation': _resource_DB_OP, 'target': target, 'authorizing': False}
    lanes = [lane for lane in scope.get('preferences', []) if lane in ('cross_ssh_wpcli', 'hostinger_pinned_read') and isinstance(scope.get('providers', {}).get(lane), dict)]
    if scope.get('read_only_hostinger_binding') is True:
        lanes = [lane for lane in lanes if lane == 'hostinger_pinned_read']
    if not lanes:
        return {'state': 'DATABASE_REMOTE_PROVIDER_UNAVAILABLE', 'operation': _resource_DB_OP, 'target': target, 'authorizing': False}
    return {'state': 'DATABASE_OPERATION_ADMITTED', 'operation': _resource_DB_OP, 'target': target, 'site_uuid': scope['site_uuid'], 'canonical_origin': scope['canonical_origin'], 'environment': scope['environment'], 'providers': lanes, 'authorizing': False}

def _resource_database_read(router, target):
    initial = _resource_database_status(router, target)
    if initial['state'] != 'DATABASE_OPERATION_ADMITTED':
        raise ValueError(initial['state'])
    probe = router.root_database_probe()
    policy = router.load()
    scope = policy.get('targets', {}).get(target)
    if not isinstance(scope, dict) or not _resource_database_admitted(router, target, policy, scope, probe):
        raise ValueError('DATABASE_OPERATION_NOT_ADMITTED')
    for lane in initial['providers']:
        provider = scope.get('providers', {}).get(lane)
        if not isinstance(provider, dict):
            raise ValueError('DATABASE_SCOPE_CHANGED')
        pre = router.cross_preflight if lane == 'cross_ssh_wpcli' else router.pinned_hostinger_preflight
        state = pre(target, scope, provider)
        if state == 'READY':
            break
        if state not in ('PROVIDER_UNAVAILABLE', 'PROVIDER_NOT_ENROLLED', 'CAPABILITY_NOT_SUPPORTED'):
            raise ValueError('DATABASE_REMOTE_IDENTITY_UNVERIFIED')
    else:
        raise ValueError('DATABASE_REMOTE_PROVIDER_UNAVAILABLE')
    if lane == 'cross_ssh_wpcli':
        module = router.registry_module()
        binding = provider['registered_target']
        root = provider['expected_root']
        if module.guard(binding) != root:
            raise ValueError('DATABASE_REMOTE_ROOT_CHANGED')
        prefix, endpoint, _, _ = module.ssh_base(binding)
        argv = prefix + [endpoint, shlex.join(['/usr/local/bin/wp', '--path=' + root, '--skip-themes', 'eval', probe[5:].decode('utf-8')])]
    else:
        module, root, ssh = router.pinned_hostinger_read_scope(target, scope, provider)
        argv = module.ssh_cmd(ssh) + ['cd ' + shlex.quote(root) + ' && wp --skip-themes eval ' + shlex.quote(probe[5:].decode('utf-8'))]
    result = _resource_bounded_command(argv, 75)
    if result.returncode != 0:
        raise RuntimeError('DATABASE_REMOTE_READ_FAILED')
    doc = _resource_database_payload(result.stdout, scope)
    fresh = router.load()
    current = fresh.get('targets', {}).get(target)
    if current != scope or router.root_database_probe() != probe or (not _resource_database_admitted(router, target, fresh, current, probe)) or (pre(target, current, provider) != 'READY'):
        raise ValueError('DATABASE_SCOPE_CHANGED_DURING_READ')
    return {'contract': 'mad4b.database.remote-router-observation.v1', 'operation': _resource_DB_OP, 'target': target, 'provider': lane, 'probe_sha256': _resource_sha(probe), 'observation': doc, 'read_only': True, 'authorizing': False, 'mutation_performed': False}

_RESOURCE_PROBE=b'<?php\n/** Fixed, read-only inventory probe; use through enrolled WP-CLI readers. */\n// Export structural field identity only. Defaults and company values stay on site.\nfunction mad4b_inventory_definition_array($raw) {\n    if (is_string($raw)) {\n        $raw = is_serialized($raw) ? unserialize($raw, [\'allowed_classes\' => false]) : json_decode($raw, true);\n    }\n    return is_array($raw) ? $raw : null;\n}\nfunction mad4b_inventory_field_types($raw) {\n    $raw = mad4b_inventory_definition_array($raw);\n    if ($raw === null) return null;\n    $fields = [];\n    $walk = static function($rows, $prefix, $depth) use (&$walk, &$fields) {\n        if (!is_array($rows) || $depth > 12) return false;\n        foreach ($rows as $field) {\n            if (!is_array($field) || !is_string($field[\'name\'] ?? null) ||\n                $field[\'name\'] === \'\' || !is_string($field[\'type\'] ?? null) ||\n                $field[\'type\'] === \'\' || count($fields) >= 10000) return false;\n            $key = $prefix.str_replace([\'~\',\'/\'], [\'~0\',\'~1\'], $field[\'name\']);\n            if (array_key_exists($key, $fields)) return false;\n            $fields[$key] = $field[\'type\'];\n            if (isset($field[\'repeater-fields\']) &&\n                !$walk($field[\'repeater-fields\'], $key.\'/\', $depth+1)) return false;\n        }\n        return true;\n    };\n    if (!$walk($raw, \'\', 0)) return null;\n    ksort($fields);\n    return (object)$fields;\n}\n/** Stored option-source declarations, not resolved choices or saved values. */\nfunction mad4b_inventory_option_sources($raw): ?array {\n    $raw=mad4b_inventory_definition_array($raw);if($raw===null)return null;\n    $out=[];$visited=0;\n    $identifier=static fn($v)=>is_string($v)&&preg_match(\'/^[A-Za-z0-9_.:-]{1,200}$/D\',$v)?$v:null;\n    $id=static fn($v)=>(is_int($v)||is_string($v))&&preg_match(\'/^[1-9][0-9]{0,17}$/D\',(string)$v)?(string)$v:null;\n    $walk=static function($rows,$prefix,$depth)use(&$walk,&$out,&$visited,$identifier,$id){\n        if(!is_array($rows)||$depth>12)return false;\n        foreach($rows as $field){\n            if(++$visited>10000||!is_array($field))return false;\n            $name=$field[\'name\']??null;if(!is_string($name)||$name===\'\')continue;\n            $key=$prefix.str_replace([\'~\',\'/\'],[\'~0\',\'~1\'],$name);\n            $source=$identifier($field[\'options_source\']??null);\n            $legacy=!isset($field[\'options_source\'])&&!empty($field[\'options_from_glossary\'])&&$id($field[\'glossary_id\']??null)!==null;\n            if($source!==null||$legacy||in_array($field[\'type\']??null,[\'select\',\'checkbox\',\'radio\'],true)){\n                if(isset($out[$key]))return false;\n                $out[$key]=[\'source\'=>$legacy?\'glossary\':$source,\'source_state\'=>$legacy?\'LEGACY_GLOSSARY\':($source!==null?\'DECLARED\':\'UNSPECIFIED\'),\n                    \'field_type\'=>$identifier($field[\'type\']??null),\n                    \'manual_option_count\'=>is_array($field[\'options\']??null)?count($field[\'options\']):null,\n                    \'shared_source\'=>$identifier($field[\'shared_source\']??null),\n                    \'glossary_id\'=>$id($field[\'glossary_id\']??null),\'query_id\'=>$id($field[\'query_id\']??null),\n                    \'taxonomy\'=>$identifier($field[\'taxonomy\']??null),\'return_value\'=>$identifier($field[\'return_value\']??null),\n                    \'query_value_field\'=>$identifier($field[\'query_value_field\']??null),\'query_label_field\'=>$identifier($field[\'query_label_field\']??null),\n                    \'configuration_keys\'=>array_values(array_filter(array_keys($field),static fn($k)=>is_string($k)&&preg_match(\'/^[A-Za-z0-9_-]{1,100}$/D\',$k))),\n                    \'effective_options_verified\'=>false];\n            }\n            if(isset($field[\'repeater-fields\'])&&!$walk($field[\'repeater-fields\'],$key.\'/\', $depth+1))return false;\n        }return true;\n    };\n    if(!$walk($raw,\'\',0))return null;ksort($out);return $out;\n}\nfunction mad4b_inventory_jet_families(array $rows): array {\n    $families = [];\n    foreach ($rows as $row) {\n        $status = (string)($row[\'status\'] ?? \'\');\n        $family = match($status) {\n            \'publish\' => \'post_type\',\n            \'page\' => \'options_page\',\n            \'query\' => \'query\',\n            \'relation\' => \'relation\',\n            \'content-type\' => \'content_type\',\n            \'glossary\'=>\'glossary\', \'built-in\'=>\'built_in_post_type\',\n            \'data-store\'=>\'data_store\', \'rest-api-endpoint\'=>\'rest_api_endpoint\',\n            default => \'unclassified:\'.$status\n        };\n        $labels = mad4b_inventory_definition_array($row[\'labels\'] ?? null);\n        $args = mad4b_inventory_definition_array($row[\'args\'] ?? null);\n        $identity = in_array($family, [\'post_type\',\'options_page\',\'content_type\'], true)\n            ? ($row[\'slug\'] ?? null)\n            : (in_array($family,[\'query\',\'glossary\'],true) ? ($labels[\'name\'] ?? null)\n                : ($family === \'relation\' ? ($args[\'name\'] ?? null) : null));\n        $local_id=$row[\'id\']??null;unset($row[\'id\']);\n        $families[$family][] = [\n            \'local_id\'=>(is_int($local_id)||is_string($local_id))&&preg_match(\'/^[1-9][0-9]{0,17}$/D\',(string)$local_id)?(string)$local_id:null,\n            \'native_status\'=>$status,\n            \'option_sources\'=>$family===\'glossary\'?null:mad4b_inventory_option_sources($row[\'meta_fields\']??null),\n            \'glossary_option_count\'=>$family===\'glossary\'&&is_array($options=mad4b_inventory_definition_array($row[\'meta_fields\']??null))?count($options):null,\n            \'identity\'=>is_string($identity) && trim($identity)!==\'\' ? $identity : null,\n            \'identity_kind\'=>in_array($family,[\'post_type\',\'options_page\',\'content_type\'],true)?\'slug\':\'candidate_label_only\',\n            \'field_types\'=>mad4b_inventory_field_types($row[\'meta_fields\']??null),\n            \'definition_sha256\'=>hash(\'sha256\',wp_json_encode($row))\n        ];\n    }\n    ksort($families);\n    return $families;\n}\n// Field and layout kinds come from the installed definitions, including extension types.\nfunction mad4b_inventory_box_coverage(array $box): array {\n    $args = $box[\'args\'] ?? [];\n    $kind = $args[\'object_type\'] ?? null;\n    $selectors = [];\n    foreach ([\'allowed_post_type\', \'allowed_tax\', \'allowed_user_screens\'] as $key) {\n        $items = $args[$key] ?? null;\n        if (!is_array($items) || count(array_filter($items, \'is_string\')) !== count($items)) continue;\n        $items = array_values(array_unique($items));\n        sort($items, SORT_STRING);\n        $selectors[$key] = $items;\n    }\n    $counts = []; $roles = []; $nested = 0; $visited = 0; $complete = true;\n    $walk = static function($rows, $depth) use (&$walk, &$counts, &$roles, &$nested, &$visited, &$complete) {\n        if (!is_array($rows) || $depth > 12) { $complete = false; return; }\n        foreach ($rows as $row) {\n            if (++$visited > 10000) { $complete = false; return; }\n            if (!is_array($row)) { $complete = false; continue; }\n            $role = $row[\'object_type\'] ?? \'field\';\n            if (!is_string($role) || $role === \'\') { $complete = false; continue; }\n            $roles[$role] = 1 + ($roles[$role] ?? 0);\n            if ($role === \'field\') {\n                $type = $row[\'type\'] ?? null;\n                if (is_string($type) && $type !== \'\') {\n                    $counts[$type] = 1 + ($counts[$type] ?? 0);\n                    if ($depth > 0) ++$nested;\n                } else { $complete = false; }\n            }\n            if (isset($row[\'repeater-fields\'])) $walk($row[\'repeater-fields\'], $depth + 1);\n        }\n    };\n    $walk(mad4b_inventory_definition_array($box[\'meta_fields\'] ?? null), 0);\n    ksort($counts); ksort($roles);\n    return [\'object_type\'=>is_string($kind) ? $kind : null, \'declared_selectors\'=>(object)$selectors,\n            \'field_type_counts\'=>(object)$counts, \'editor_role_counts\'=>(object)$roles,\n            \'nested_fields\'=>$nested, \'field_scan_complete\'=>$complete];\n}\nfunction mad4b_inventory_meta_boxes($raw): ?array {\n    if (!is_array($raw)) return null;\n    $out=[];\n    foreach ($raw as $box) {\n        if (!is_array($box)) return null;\n        $name=$box[\'args\'][\'name\']??null;\n        $out[]=[\'identity\'=>is_string($name)&&trim($name)!==\'\'?$name:null,\n            \'identity_kind\'=>\'candidate_label_only\',\n            \'coverage\'=>mad4b_inventory_box_coverage($box),\n            \'option_sources\'=>mad4b_inventory_option_sources($box[\'meta_fields\']??null),\n            \'field_types\'=>mad4b_inventory_field_types($box[\'meta_fields\']??null),\n            \'definition_sha256\'=>hash(\'sha256\',wp_json_encode($box))];\n    }\n    return $out;\n}\nfunction mad4b_inventory_fluent_fields($raw): ?object {\n    $form=mad4b_inventory_definition_array($raw);\n    if (!is_array($form[\'fields\']??null)) return null;\n    $out=[];$visited=0;\n    $walk=static function($rows,$prefix,$depth) use (&$walk,&$out,&$visited) {\n        if (!is_array($rows)||$depth>12) return false;\n        foreach ($rows as $row) {\n            if (++$visited>10000 || !is_array($row)) return false;\n            $element=$row[\'element\']??null;\n            if (!is_string($element)||$element===\'\') return false;\n            $name=$row[\'attributes\'][\'name\']??null;\n            if (is_string($name)&&$name!==\'\') {\n                $key=$prefix.str_replace([\'~\',\'/\'],[\'~0\',\'~1\'],$name);\n                if (isset($out[$key])) return false;\n                $out[$key]=$element;\n            } else {\n                $key=$prefix;\n            }\n            if (isset($row[\'columns\'])) {\n                if (!is_array($row[\'columns\'])) return false;\n                foreach ($row[\'columns\'] as $column) {\n                    if (!is_array($column)||!$walk($column[\'fields\']??null,$prefix,$depth+1)) return false;\n                }\n            }\n            if (isset($row[\'fields\']) && !$walk($row[\'fields\'],$key===$prefix?$prefix:$key.\'/\',$depth+1)) return false;\n        }\n        return true;\n    };\n    if (!$walk($form[\'fields\'],\'\',0)) return null;\n    ksort($out);\n    return (object)$out;\n}\n// Do not evaluate dynamic tags or read the values they reference.\nfunction mad4b_inventory_elementor_bindings($raw): ?array {\n    $data=mad4b_inventory_definition_array($raw);\n    if ($data===null) return null;\n    $tags=[];$widgets=[];$references=[];$unknown=0;$visited=0;\n    $walk=static function($value,$depth) use (&$walk,&$tags,&$widgets,&$references,&$unknown,&$visited) {\n        if (++$visited>200000||$depth>60) return false;\n        if (!is_array($value)) return true;\n        if (is_string($value[\'widgetType\']??null)&&$value[\'widgetType\']!==\'\')\n            $widgets[$value[\'widgetType\']]=true;\n        if (isset($value[\'__dynamic__\'])) {\n            if (!is_array($value[\'__dynamic__\'])) return false;\n            foreach ($value[\'__dynamic__\'] as $text) {\n                if (!is_string($text)) {$unknown++;continue;}\n                $n=preg_match_all(\'/\\[elementor-tag\\b[^\\]]*\\]/\',$text,$matches);\n                if (!$n) {$unknown++;continue;}\n                foreach ($matches[0] as $tag) {\n                    if (!preg_match(\'/\\bname="([a-zA-Z0-9_.-]+)"/\',$tag,$name)||\n                        !preg_match(\'/\\bsettings="([^"]*)"/\',$tag,$settings)) {$unknown++;continue;}\n                    $tags[$name[1]]=true;\n                    $cfg=json_decode(urldecode($settings[1]),true);\n                    if (!is_array($cfg)) {$unknown++;continue;}\n                    $key=match($name[1]) {\n                        \'jet-post-custom-field\'=>\'meta_field\',\n                        \'jet-term-field\'=>($cfg[\'term_field\']??\'\')===\'meta_field\'?\'meta_field\':null,\n                        \'jet-post-custom-image\'=>\'img_field\',\n                        \'jet-options-page\'=>\'option_field\',\n                        default=>null\n                    };\n                    // Only identifier-shaped references, no raw tag settings or fallback text.\n                    $ref=$key!==null?($cfg[$key]??null):null;\n                    if ($key!==null&&is_string($ref)&&preg_match(\'/^[A-Za-z0-9_.:\\/\\-]{1,200}$/D\',$ref)) {\n                        $tax=$cfg[\'taxonomy\']??null;\n                        $edge=[\'tag\'=>$name[1],\'field\'=>$ref,\n                            \'taxonomy\'=>is_string($tax)&&preg_match(\'/^[A-Za-z0-9_-]{1,80}$/D\',$tax)?$tax:null];\n                        $references[wp_json_encode($edge)]=$edge;\n                    } else {$unknown++;}\n                }\n            }\n        }\n        foreach ($value as $k=>$child) if ($k!==\'__dynamic__\'&&is_array($child)&&!$walk($child,$depth+1)) return false;\n        return true;\n    };\n    if (!$walk($data,0)) return null;\n    ksort($tags);ksort($widgets);ksort($references);\n    return [\'tags\'=>array_keys($tags),\'widgets\'=>array_keys($widgets),\n        \'candidate_references\'=>array_values($references),\'unresolved_tag_count\'=>$unknown];\n}\nfunction mad4b_inventory_theme_conditions($raw): ?array {\n    if (!is_array($raw)) return null;\n    $out=[];\n    foreach ($raw as $condition) {\n        if (!is_string($condition)||$condition===\'\') return null;\n        $parts=explode(\'/\',$condition);\n        if (count($parts)>4||!in_array($parts[0],[\'include\',\'exclude\'],true)) return null;\n        $out[]=[\'kind\'=>$parts[0],\'scope\'=>$parts[1]??\'\',\'subscope\'=>$parts[2]??\'\',\n            \'local_target_present\'=>isset($parts[3])&&$parts[3]!==\'\',\n            \'raw_sha256\'=>hash(\'sha256\',$condition)];\n    }\n    usort($out,static fn($a,$b)=>strcmp($a[\'raw_sha256\'],$b[\'raw_sha256\']));\n    return $out;\n}\n/** Reflect registered objects only; no constructor, callback or get_name invocation. */\nfunction mad4b_inventory_registered_providers(array $registry): array {\n    $roots=[];\n    foreach ([\'wp-content/plugins\'=>\'WP_PLUGIN_DIR\',\'wp-content/mu-plugins\'=>\'WPMU_PLUGIN_DIR\'] as $prefix=>$constant) {\n        if (defined($constant) && ($root=realpath(constant($constant)))!==false) $roots[$prefix]=$root.DIRECTORY_SEPARATOR;\n    }\n    $result=[];$digests=[];\n    foreach ($registry as $name=>$provider) {\n        if (!is_string($name)||$name===\'\') continue;\n        $row=[\'state\'=>\'UNRESOLVED_PROVIDER\'];\n        if (is_array($provider)) {\n            $instance=$provider[\'instance\']??null;$declared=$provider[\'class\']??null;\n            if (is_object($instance)&&is_string($declared)&&strcasecmp(get_class($instance),$declared)!==0) {\n                $result[$name]=[\'state\'=>\'REGISTRY_CLASS_CONFLICT\'];continue;\n            }\n            $provider=is_object($instance)?$instance:$declared;\n        }\n        $class=is_object($provider)?get_class($provider):(is_string($provider)&&class_exists($provider,false)?$provider:null);\n        if ($class!==null) {\n            try {\n                $reflection=new ReflectionClass($class);$file=$reflection->getFileName();\n                $real=is_string($file)?realpath($file):false;\n                $row[\'class\']=strtolower($reflection->getName());\n                if ($real!==false) foreach($roots as $prefix=>$root) {\n                    if (!str_starts_with($real,$root)) continue;\n                    if (!isset($digests[$real])) {\n                        $body=is_file($real)&&is_readable($real)&&filesize($real)<=8388608?file_get_contents($real):false;\n                        $digests[$real]=is_string($body)?sha1(\'blob \'.strlen($body).chr(0).$body):null;\n                    }\n                    $row+=[\'source_path\'=>$prefix.\'/\'.str_replace(DIRECTORY_SEPARATOR,\'/\',substr($real,strlen($root))),\'git_blob_candidate\'=>$digests[$real]];\n                    $row[\'state\']=$digests[$real]!==null?\'REFLECTED_SOURCE\':\'SOURCE_BYTES_UNAVAILABLE\';break;\n                }\n            } catch(Throwable $e) { $row[\'state\']=\'REFLECTION_UNAVAILABLE\'; }\n        }\n        $result[$name]=$row;\n    }\n    ksort($result);return $result;\n}\n/** Observe the existing provider callbacks without calling any of them. */\nfunction mad4b_inventory_option_source_providers(): ?array {\n    global $wp_filter;\n    $hook=$wp_filter[\'jet-engine/meta-fields/field-options\']??null;\n    if(!is_object($hook)||!is_array($hook->callbacks??null))return null;\n    $result=[];\n    foreach($hook->callbacks as $priority=>$callbacks) foreach($callbacks as $entry) {\n        $fn=$entry[\'function\']??null;\n        try {\n            $source=null;$symbol=null;$providerClass=null;\n            if(is_array($fn)&&is_object($fn[0]??null)&&is_string($fn[1]??null)){\n                $r=new ReflectionMethod($fn[0],$fn[1]);$symbol=strtolower(get_class($fn[0]).\'::\'.$fn[1]);\n                $source=get_object_vars($fn[0])[\'source_name\']??null;\n                $providerClass=mad4b_inventory_registered_providers([\'provider\'=>$fn[0]])[\'provider\']??null;\n            }elseif($fn instanceof Closure){$r=new ReflectionFunction($fn);}\n            elseif(is_string($fn)&&function_exists($fn)){$r=new ReflectionFunction($fn);$symbol=strtolower($fn);}\n            elseif(is_array($fn)&&is_string($fn[0]??null)&&class_exists($fn[0],false)&&is_string($fn[1]??null)){\n                $r=new ReflectionMethod($fn[0],$fn[1]);$symbol=strtolower($fn[0].\'::\'.$fn[1]);\n            }else{ $result[]=[\'state\'=>\'UNRESOLVED_CALLBACK\',\'priority\'=>$priority];continue; }\n            $file=$r->getFileName();$real=is_string($file)?realpath($file):false;$path=null;$blob=null;$selectors=[];\n            if($real!==false)foreach([\'wp-content/plugins\'=>\'WP_PLUGIN_DIR\',\'wp-content/mu-plugins\'=>\'WPMU_PLUGIN_DIR\'] as $prefix=>$constant){\n                $root=defined($constant)?realpath(constant($constant)):false;\n                if($root===false||!str_starts_with($real,$root.DIRECTORY_SEPARATOR))continue;\n                $path=$prefix.\'/\'.str_replace(DIRECTORY_SEPARATOR,\'/\',substr($real,strlen($root)+1));\n                $body=is_file($real)&&is_readable($real)&&filesize($real)<=8388608?file_get_contents($real):false;\n                if(is_string($body)){\n                    $blob=sha1(\'blob \'.strlen($body).chr(0).$body);\n                    // Narrow lexical guard evidence. Never evaluate callbacks or infer exclusive ownership.\n                    $slice=implode("\\n",array_slice(explode("\\n",$body),$r->getStartLine()-1,$r->getEndLine()-$r->getStartLine()+1));\n                    $tokens=token_get_all(\'<?php \'.$slice);$clean=\'\';\n                    foreach($tokens as $token)if(!is_array($token)||!in_array($token[0],[T_COMMENT,T_DOC_COMMENT,T_WHITESPACE],true))$clean.=is_array($token)?$token[1]:$token;\n                    preg_match_all("~\\\\\\$[A-Za-z_][A-Za-z0-9_]*\\\\[[\'\\"]options_source[\'\\"]\\\\](?:\\\\?\\\\?[\'\\"][\'\\"]\\\\))?(!==|===|!=|==)[\'\\"]([A-Za-z0-9_-]+)[\'\\"]~",$clean,$matches);\n                    $selectors=array_values(array_unique($matches[2]??[]));\n                }break;\n            }\n            $result[]=[\'state\'=>$blob!==null?\'REFLECTED_SOURCE\':\'CALLBACK_SOURCE_UNAVAILABLE\',\n                \'priority\'=>$priority,\'accepted_args\'=>$entry[\'accepted_args\']??null,\'symbol\'=>$symbol,\n                \'source_name\'=>is_string($source)&&preg_match(\'/^[A-Za-z0-9_-]+$/D\',$source)?$source:null,\n                \'selector_candidates\'=>$selectors,\'source_path\'=>$path,\'git_blob_candidate\'=>$blob,\n                \'declaring_method_class\'=>$r instanceof ReflectionMethod?strtolower($r->getDeclaringClass()->getName()):null,\n                \'provider_class_source\'=>$providerClass,\n                \'start_line\'=>$r->getStartLine(),\'end_line\'=>$r->getEndLine(),\'callback_executed\'=>false];\n        }catch(Throwable $e){$result[]=[\'state\'=>\'REFLECTION_UNAVAILABLE\',\'priority\'=>$priority];}\n    }return $result;\n}\nglobal $wpdb;require_once ABSPATH.\'wp-admin/includes/plugin.php\';$plugins=[];foreach(get_plugins() as $name=>$p){$plugins[$name]=[\'version\'=>$p[\'Version\'],\'active\'=>is_plugin_active($name)];}$pts=[];foreach(get_post_types([], \'objects\') as $k=>$p){if(!$p->_builtin)$pts[$k]=[\'public\'=>$p->public,\'hierarchical\'=>$p->hierarchical,\'show_in_rest\'=>$p->show_in_rest];}$tax=[];foreach(get_taxonomies([], \'objects\') as $k=>$t){if(!$t->_builtin){$types=$t->object_type;sort($types);$tax[$k]=[\'object_types\'=>$types,\'hierarchical\'=>$t->hierarchical,\'public\'=>$t->public];}}$tables=[];foreach($wpdb->get_col(\'SHOW TABLES\') as $t){if(strpos($t,$wpdb->prefix)!==0)continue;$key=substr($t,strlen($wpdb->prefix));if(!preg_match(\'/^(jet_|jetengine_|jet_cct_|icl_)/\',$key))continue;if(!preg_match(\'/^[A-Za-z0-9_]+$/D\',$t))continue;$cols=$wpdb->get_results(\'SHOW COLUMNS FROM `\'.$t.\'`\',ARRAY_A);$tables[$key]=array_map(static function($r){return [$r[\'Field\'],$r[\'Type\'],$r[\'Null\'],$r[\'Key\']];},$cols);}$templates=[];$rows=$wpdb->get_results("SELECT ID,post_name,post_status FROM {$wpdb->posts} WHERE post_type IN (\'elementor_library\',\'jet-engine\',\'jet-smart-filters\',\'jet-form-builder\') AND post_status IN (\'publish\',\'draft\') ORDER BY ID LIMIT 1501",ARRAY_A);if(count($rows)>1500)WP_CLI::error(\'bounded resource inventory exceeded\');foreach($rows as $row){$id=(int)$row[\'ID\'];$p=get_post($id);$kind=get_post_meta($id,\'_elementor_template_type\',true);$lang=apply_filters(\'wpml_element_language_code\',null,[\'element_id\'=>$id,\'element_type\'=>\'post_\'.$p->post_type]);$data=get_post_meta($id,\'_elementor_data\',true);$bindings=$p->post_type===\'elementor_library\'?mad4b_inventory_elementor_bindings($data):null;$conditions=$p->post_type===\'elementor_library\'?(metadata_exists(\'post\',$id,\'_elementor_conditions\')?mad4b_inventory_theme_conditions(get_post_meta($id,\'_elementor_conditions\',true)):[]):null;$templates[]=[\'elementor_bindings\'=>$bindings,\'theme_conditions\'=>$conditions,\'id\'=>$id,\'slug\'=>$row[\'post_name\'],\'type\'=>$p->post_type,\'kind\'=>$kind,\'lang\'=>$lang,\'status\'=>$row[\'post_status\'],\'data_bytes\'=>is_string($data)?strlen($data):0,\'data_sha256\'=>is_string($data)?hash(\'sha256\',$data):null];}$languages=[];if(isset($GLOBALS[\'sitepress\'])&&is_callable([$GLOBALS[\'sitepress\'],\'get_active_languages\']))$languages=array_keys($GLOBALS[\'sitepress\']->get_active_languages());sort($languages);$options=$wpdb->get_col("SELECT option_name FROM {$wpdb->options} WHERE option_name LIKE \'jet\\\\_%\' OR option_name LIKE \'jetengine%\' OR option_name LIKE \'elementor\\\\_%\' ORDER BY option_name LIMIT 1001");if(count($options)>1000)WP_CLI::error(\'option inventory exceeded\');$options=array_values(array_filter($options,static function($k){return !preg_match(\'/token|secret|key|license|password|credential|cache|transient|session|log/i\',$k);}));$jet=[];$jet_families=null;foreach([\'jet_post_types\',\'jet_taxonomies\'] as $name){$jet[$name]=null;if(!isset($tables[$name]))continue;$cols=array_column($tables[$name],0);$allowed=array_values(array_intersect([\'id\',\'slug\',\'status\',\'object_type\',\'labels\',\'args\',\'meta_fields\'],$cols));if(!in_array(\'slug\',$allowed,true))continue;$rows=$wpdb->get_results(\'SELECT \'.implode(\',\',array_map(static function($k){return \'`\'.$k.\'`\';},$allowed)).\' FROM `\'.$wpdb->prefix.$name.\'` LIMIT 501\',ARRAY_A);if(count($rows)>500)WP_CLI::error(\'definition inventory exceeded\');$jet[$name]=[];if($name===\'jet_post_types\'&&in_array(\'status\',$allowed,true))$jet_families=(object)mad4b_inventory_jet_families($rows);foreach($rows as $row){$slug=$row[\'slug\'];$local_id=$row[\'id\']??null;unset($row[\'slug\'],$row[\'id\']);$jet[$name][]=[\'slug\'=>$slug,\'local_id\'=>$local_id===null?null:(string)$local_id,\'option_sources\'=>mad4b_inventory_option_sources($row[\'meta_fields\']??null),\'field_types\'=>mad4b_inventory_field_types($row[\'meta_fields\']??null),\'definition_sha256\'=>hash(\'sha256\',wp_json_encode($row))];}}\n// Read only native form definitions. Never query submissions or form metadata values.\n$ff=null;\n$ff_table=$wpdb->prefix.\'fluentform_forms\';\nif (in_array($ff_table,$wpdb->get_col(\'SHOW TABLES\'),true) &&\n    preg_match(\'/^[A-Za-z0-9_]+$/D\',$ff_table)) {\n    $ff_rows=$wpdb->get_results(\'SELECT title,status,form_fields FROM \'.$ff_table.\' ORDER BY id LIMIT 501\',ARRAY_A);\n    if (is_array($ff_rows)&&count($ff_rows)<=500&&$wpdb->last_error===\'\') {\n        $ff=[];\n        foreach ($ff_rows as $row) {\n            $ff[]=[\'identity\'=>is_string($row[\'title\']??null)&&trim($row[\'title\'])!==\'\'?$row[\'title\']:null,\n                \'identity_kind\'=>\'candidate_label_only\',\'status\'=>$row[\'status\']??null,\n                \'field_types\'=>mad4b_inventory_fluent_fields($row[\'form_fields\']??null),\n                \'definition_sha256\'=>hash(\'sha256\',wp_json_encode($row))];\n        }\n    }\n}\n$boxes=mad4b_inventory_meta_boxes(get_option(\'jet_engine_meta_boxes\',null));\n$widgets=null;$widget_providers=null;if(class_exists(\'Elementor\\Plugin\')){$manager=\\Elementor\\Plugin::$instance->widgets_manager??null;if(is_object($manager)&&is_callable([$manager,\'get_widget_types\'])){$widget_registry=$manager->get_widget_types();$widgets=array_keys($widget_registry);sort($widgets);$widget_providers=mad4b_inventory_registered_providers($widget_registry);}}\n$tags=null;$tag_providers=null;\nif(class_exists(\'Elementor\\Plugin\')){\n    $manager=\\Elementor\\Plugin::$instance->dynamic_tags??null;\n    if(is_object($manager)&&is_callable([$manager,\'get_tags\'])){\n        $tag_registry=$manager->get_tags();$tags=array_keys($tag_registry);sort($tags);$tag_providers=mad4b_inventory_registered_providers($tag_registry);\n    }\n}\n$translatable=[];$settings=get_option(\'icl_sitepress_settings\',[]);foreach([\'custom_posts_sync_option\',\'taxonomies_sync_option\'] as $name){$v=$settings[$name]??null;$translatable[$name]=is_array($v)?array_filter($v,\'is_scalar\'):null;}\n$field_policy=$settings[\'translation-management\'][\'custom_fields_translation\']??null;\n$translatable[\'custom_fields_translation\']=is_array($field_policy)?(object)array_filter($field_policy,static fn($v)=>is_int($v)||is_string($v)&&ctype_digit($v)):null;\n$design_policy=get_option(\'mad4b_wpml_design_auto_sync_enabled_v1\',\'yes\');\n$translatable[\'mad4b_design_auto_sync\']=in_array($design_policy,[\'yes\',\'no\'],true)?$design_policy:null;\n$definitions=[];foreach([\'jet_engine_meta_boxes\',\'jet_engine_modules\',\'elementor_cpt_support\',\'elementor_disabled_elements\'] as $name){$v=get_option($name,null);$definitions[$name]=$v===null?null:[\'sha256\'=>hash(\'sha256\',wp_json_encode($v)),\'count\'=>is_array($v)?count($v):null];}\n$resource_meta=[];foreach([\'jet-engine\',\'jet-smart-filters\',\'jet-form-builder\',\'elementor_library\'] as $type){$query=$wpdb->prepare("SELECT DISTINCT m.meta_key FROM {$wpdb->postmeta} m INNER JOIN {$wpdb->posts} p ON p.ID=m.post_id WHERE p.post_type=%s ORDER BY m.meta_key LIMIT 501",$type);$keys=$wpdb->get_col($query);if(count($keys)>500)WP_CLI::error(\'resource meta inventory exceeded\');$resource_meta[$type]=array_values(array_filter($keys,static function($k){return !preg_match(\'/token|secret|password|credential|license|session|log/i\',$k);}));}\necho wp_json_encode([\'contract\'=>\'mad4b.company.resource.inventory.readonly.v1\',\'site_uuid\'=>MAD4B_SCP_Site_Profile::site_uuid(),\'profile_digest\'=>MAD4B_SCP_Site_Profile::profile_digest(),\'enrolled\'=>MAD4B_SCP_Site_Profile::site_urls_match_enrollment(),\'origin\'=>untrailingslashit(home_url()),\'environment\'=>wp_get_environment_type(),\'plugins\'=>$plugins,\'theme\'=>get_stylesheet(),\'post_types\'=>$pts,\'taxonomies\'=>$tax,\'definition_tables\'=>$tables,\'resources\'=>$templates,\'languages\'=>$languages,\'default_language\'=>apply_filters(\'wpml_default_language\',null),\'definition_option_names\'=>$options,\'jet_definitions\'=>$jet,\'jet_definition_families\'=>$jet_families,\'option_source_providers\'=>mad4b_inventory_option_source_providers(),\'jet_meta_boxes\'=>$boxes,\'fluent_form_definitions\'=>$ff,\'registered_widgets\'=>$widgets,\'registered_dynamic_tags\'=>$tags,\'registered_widget_providers\'=>$widget_providers,\'registered_dynamic_tag_providers\'=>$tag_providers,\'wpml_translation_policy\'=>$translatable,\'selected_definition_options\'=>$definitions,\'resource_meta_keys\'=>$resource_meta]);'

def root_resource_probe():
    return _RESOURCE_PROBE

def resource_inventory_owner():
    from types import SimpleNamespace
    return SimpleNamespace(**{name:globals()[name] for name in (
        'root_resource_probe','load','operation_allowed','registered_target','authority',
        'pinned_hostinger_preflight','pinned_hostinger_read_scope','command')})

def resource_inventory_status(target):
    return _resource_status(resource_inventory_owner(),target)

def resource_inventory(target):
    return _resource_read(resource_inventory_owner(),target)


_DATABASE_PROBE=b'<?php\nob_start(); (static function(){\n/** Observe the current database connection without returning credentials or rows. */\nglobal $wpdb;\n$sql=\'SELECT SHA2(CONCAT_WS(CHAR(31), DATABASE(), @@hostname, @@port, @@version),256)\';\n$hash=$wpdb->get_var($sql);\nif(!is_string($hash)||!preg_match(\'/^[a-f0-9]{64}$/D\',$hash)||$wpdb->last_error!==\'\') WP_CLI::error(\'database endpoint observation unavailable\');\necho wp_json_encode([\'contract\'=>\'mad4b.database.wordpress-endpoint-observation.v1\',\n    \'site_uuid\'=>MAD4B_SCP_Site_Profile::site_uuid(),\n    \'origin\'=>untrailingslashit(home_url()),\'environment\'=>wp_get_environment_type(),\n    \'enrolled\'=>MAD4B_SCP_Site_Profile::site_urls_match_enrollment(),\n    \'endpoint_sha256\'=>$hash,\'table_prefix\'=>$wpdb->prefix,\'read_only\'=>true,\'authorizing\'=>false,\'mutation_performed\'=>false]);\n})(); $endpoint=json_decode(ob_get_clean(),true); ob_start(); (static function(){\n/** Fixed local schema metadata probe. No tenant table rows, arbitrary SQL or DDL. */\nglobal $wpdb;\n$prefix=$wpdb->prefix;\nif (!is_string($prefix)||!preg_match(\'/^[A-Za-z0-9_]+$/D\',$prefix)) WP_CLI::error(\'schema prefix unsupported\');\n$metadata = static function($sql) use ($wpdb) {\n    $rows=$wpdb->get_results($sql,ARRAY_A);\n    if (!is_array($rows)||$wpdb->last_error!==\'\') WP_CLI::error(\'schema metadata unavailable\');\n    return $rows;\n};\n$filter=$wpdb->prepare(\'TABLE_SCHEMA=DATABASE() AND TABLE_NAME LIKE %s\',$wpdb->esc_like($prefix).\'%\');\n$tables=$metadata("SELECT TABLE_NAME,TABLE_TYPE,ENGINE,TABLE_COLLATION FROM information_schema.TABLES WHERE $filter ORDER BY TABLE_NAME");\n$columns=$metadata("SELECT TABLE_NAME,COLUMN_NAME,ORDINAL_POSITION,COLUMN_TYPE,IS_NULLABLE,COLUMN_DEFAULT,EXTRA,CHARACTER_SET_NAME,COLLATION_NAME FROM information_schema.COLUMNS WHERE $filter ORDER BY TABLE_NAME,ORDINAL_POSITION");\n$indexes=$metadata("SELECT TABLE_NAME,INDEX_NAME,NON_UNIQUE,SEQ_IN_INDEX,COLUMN_NAME,COLLATION,SUB_PART,INDEX_TYPE FROM information_schema.STATISTICS WHERE $filter ORDER BY TABLE_NAME,INDEX_NAME,SEQ_IN_INDEX");\n$constraints=$metadata("SELECT TABLE_NAME,CONSTRAINT_NAME,CONSTRAINT_TYPE FROM information_schema.TABLE_CONSTRAINTS WHERE $filter ORDER BY TABLE_NAME,CONSTRAINT_NAME");\n$keys=$metadata("SELECT TABLE_NAME,CONSTRAINT_NAME,COLUMN_NAME,ORDINAL_POSITION,POSITION_IN_UNIQUE_CONSTRAINT,REFERENCED_TABLE_SCHEMA,REFERENCED_TABLE_NAME,REFERENCED_COLUMN_NAME FROM information_schema.KEY_COLUMN_USAGE WHERE $filter ORDER BY TABLE_NAME,CONSTRAINT_NAME,ORDINAL_POSITION");\n$database=$wpdb->get_var(\'SELECT DATABASE()\');\nif(!is_string($database)||$database===\'\'||$wpdb->last_error!==\'\') WP_CLI::error(\'schema database identity unavailable\');\n$out=[];\nforeach($tables as $t){\n    $name=$t[\'TABLE_NAME\'];\n    if(strpos($name,$prefix)!==0||!preg_match(\'/^[A-Za-z0-9_]+$/D\',$name)) WP_CLI::error(\'schema table identity invalid\');\n    $key=substr($name,strlen($prefix));unset($t[\'TABLE_NAME\']);\n    if(isset($out[$key])) WP_CLI::error(\'schema duplicate table\');\n    $out[$key]=[\'table\'=>$t,\'columns\'=>[],\'indexes\'=>[],\'constraints\'=>[],\'keys\'=>[]];\n}\nforeach([\'columns\'=>$columns,\'indexes\'=>$indexes,\'constraints\'=>$constraints,\'keys\'=>$keys] as $family=>$rows){\n    foreach($rows as $r){\n        $name=$r[\'TABLE_NAME\'];unset($r[\'TABLE_NAME\']);\n        if(strpos($name,$prefix)!==0||!isset($out[substr($name,strlen($prefix))])) WP_CLI::error(\'schema table set changed during read\');\n        if($family===\'columns\'){\n            $r[\'default_sha256\']=$r[\'COLUMN_DEFAULT\']===null?null:hash(\'sha256\',(string)$r[\'COLUMN_DEFAULT\']);\n            unset($r[\'COLUMN_DEFAULT\']);\n        }\n        if($family===\'keys\'){\n            $same=$r[\'REFERENCED_TABLE_SCHEMA\']===$database;\n            $ref=$r[\'REFERENCED_TABLE_NAME\'];\n            $r[\'reference_scope\']=$ref===null?\'none\':($same&&strpos($ref,$prefix)===0?\'same_site_prefix\':\'external_or_unresolved\');\n            $r[\'reference_table\']=$r[\'reference_scope\']===\'same_site_prefix\'?substr($ref,strlen($prefix)):null;\n            unset($r[\'REFERENCED_TABLE_SCHEMA\'],$r[\'REFERENCED_TABLE_NAME\']);\n        }\n        $out[substr($name,strlen($prefix))][$family][]=$r;\n    }\n}\nforeach($out as $entry)if(!$entry[\'columns\']) WP_CLI::error(\'schema columns unavailable\');\necho wp_json_encode([\'contract\'=>\'mad4b.database.structural-census.v1\',\'site_uuid\'=>MAD4B_SCP_Site_Profile::site_uuid(),\'origin\'=>untrailingslashit(home_url()),\'environment\'=>wp_get_environment_type(),\'enrolled\'=>MAD4B_SCP_Site_Profile::site_urls_match_enrollment(),\'tables\'=>(object)$out,\'read_only\'=>true,\'authorizing\'=>false,\'complete_schema_verified\'=>false]);\n})(); $schema=json_decode(ob_get_clean(),true); echo wp_json_encode(["endpoint"=>$endpoint,"schema"=>$schema]);\n'

def root_database_probe():
    return _DATABASE_PROBE

def database_inventory_owner():
    from types import SimpleNamespace
    return SimpleNamespace(**{name:globals()[name] for name in (
        'root_database_probe','load','operation_allowed','registered_target','authority',
        'cross_preflight','registry_module','pinned_hostinger_preflight','pinned_hostinger_read_scope')})

def database_inventory_status(target):
    return _resource_database_status(database_inventory_owner(),target)

def database_inventory(target):
    return _resource_database_read(database_inventory_owner(),target)

def native_registration_status():
    # This is status only. Root session via the connector is not a central job grant.
    path=Path('/opt/mad4b-company-provisioning/governed-execution/native-ssh-v1/registration.json')
    try:
        source=secure_json(path)
        if source.get('contract')!='mad4b.native-managed-ssh-installation.v1':
            return {'state':'REGISTRATION_UNTRUSTED','dispatch_enabled':False}
        supported=source.get('interfaces',[])
        registered=(source.get('registration_state')=='ENROLLED'
            and source.get('central_dispatcher_binding_verified') is True
            and source.get('ssh_credential_enrolled') is True
            and source.get('host_registry_enrolled') is True
            and source.get('trusted_grant_verifier_bound') is True
            and isinstance(supported,list) and 'execute' in supported)
        return {'state':'ENROLLED' if registered else 'INSTALLED_UNENROLLED',
                'dispatch_enabled':registered,
                'registration_state':source.get('registration_state'),
                'has_execute_interface':isinstance(supported,list) and 'execute' in supported}
    except (OSError,ValueError,TypeError):
        return {'state':'REGISTRATION_UNAVAILABLE','dispatch_enabled':False}

def snapshot():
    cfg=load()
    rows={target:plan(target,cfg) for target in cfg['targets']}
    output={'contract':CONTRACT,'checked_at':dt.datetime.now(dt.timezone.utc).isoformat(),
            'routes':rows,'native_lanes':list(LANES),
            'allowed_read_operations':cfg.get('allowed_read_operations',[OP]),
            'remote_native_registration':native_registration_status(),
            'production_mutation':False,'queued_jobs_executed':0}
    fd,tmp=tempfile.mkstemp(prefix='.status-',dir=HERE)
    try:
        with os.fdopen(fd,'w') as f:
            json.dump(output,f,sort_keys=True,indent=2);f.write('\n');f.flush();os.fsync(f.fileno())
        os.chmod(tmp,0o600);os.replace(tmp,STATUS)
    finally:
        if os.path.exists(tmp):os.unlink(tmp)
    return output

def cli():
    parser=argparse.ArgumentParser()
    parser.add_argument('action',choices=('status','plan','run','reconcile','general-prepare','general-plan','general-run','database-status','database-read'))
    parser.add_argument('--target',default='')
    parser.add_argument('--operation-id',default='')
    parser.add_argument('--operation',default=OP)
    parser.add_argument('--request-file',default='')
    opts=parser.parse_args()
    if os.geteuid()!=0:raise SystemExit('ROOT_OWNED_ROUTER_REQUIRED')
    try:
        if opts.action in ('general-prepare','general-plan','general-run'):
            import general_wpcli
            out=(general_wpcli.prepare(opts.request_file) if opts.action=='general-prepare' else general_wpcli.operation(opts.action.split('-',1)[1],opts.request_file))
        elif opts.action=='database-status':out=database_inventory_status(opts.target)
        elif opts.action=='database-read':out=database_inventory(opts.target)
        elif opts.action=='reconcile':out=snapshot()
        elif opts.action=='status':
            out={'contract':CONTRACT,'lanes':list(LANES),'fallback':'PRE_DISPATCH_ONLY',
                 'production_mutation':False,'policy_version':1,
                 'general_wpcli':{'source':'central_signed_grant_305_316',
                   'supported_lanes':['local_wpcli','cross_ssh_wpcli'],
                   'original_grant_required':True,
                   'allow_any_originally_authorized_wpcli_subcommand':True,
                   'execution_without_grant':False},
                 'allowed_read_operations':load().get('allowed_read_operations',[OP]),
                 'remote_native_registration':native_registration_status()}
        elif opts.action=='plan':out=plan(opts.target,operation=opts.operation)
        else:out=run(opts.target,opts.operation_id,operation=opts.operation)
        print(json.dumps(out,sort_keys=True))
        if out.get('state') in ('DENIED','RECONCILIATION_REQUIRED'):raise SystemExit(2)
    except (OSError,ValueError,TypeError,KeyError) as exc:
        print(json.dumps({'contract':CONTRACT,'state':'DENIED','reason':str(exc)[:120]}))
        raise SystemExit(2)
if __name__=='__main__':cli()
