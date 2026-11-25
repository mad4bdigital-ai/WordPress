#!/usr/bin/env python3
"""MAD4B dynamic Company->Site->Environment->Host/Provider reconciliation.
Does not issue grants, mutate targets, or upgrade authority from host discovery.
"""
import argparse, datetime as dt, hashlib, importlib.util, json, os, re, stat, subprocess, tempfile
from pathlib import Path
# Resolver is also imported by absolute filename from the original router.
# Resolve this local telemetry-only helper independently of caller sys.path.
def _load_read_timing():
    path=Path(__file__).resolve().with_name('read_timing.py')
    st=path.lstat()
    if not stat.S_ISREG(st.st_mode) or st.st_uid!=0 or st.st_mode&0o022:
        raise ValueError('READ_TIMING_MODULE_UNTRUSTED')
    spec=importlib.util.spec_from_file_location('mad4b_resolver_read_timing',path)
    module=importlib.util.module_from_spec(spec)
    spec.loader.exec_module(module)
    return module.ReadTiming
ReadTiming=_load_read_timing()

BASE=Path('/opt/mad4b-company-transport/dynamic-site-binding-v1')
REGISTRY=BASE/'registry.json'
STATUS=BASE/'status.json'
CONTRACT='mad4b.dynamic-infrastructure-binding.v1'
OPS={'identity.read','wordpress.siteurl.read','wpcli.general','wordpress.content.write'}
LOCAL=['/usr/bin/docker','exec','-u','www-data','php-wkgtkzta35wkkgouwt6ruljc',
       '/usr/local/bin/wp','--path=/var/www/html','--skip-themes']
COMPANY=re.compile(r'^[a-z][a-z0-9-]{2,47}$')
ENV=re.compile(r'^[a-z][a-z0-9_-]{1,39}$')
TIMING=None
def enable_adaptive_timing():
    global TIMING
    TIMING=ReadTiming(BASE)
def timed_read(stage,initial,callback,success=lambda value:True):
    return TIMING.run(stage,initial,callback,success) if TIMING is not None else callback(initial)
def read_process(stage,argv,initial):
    return timed_read(stage,initial,lambda timeout:subprocess.run(
        argv,capture_output=True,text=True,timeout=timeout,check=False),
        lambda p:p.returncode==0)


def safe_json(path):
    st=path.lstat()
    if not stat.S_ISREG(st.st_mode) or st.st_uid!=0 or st.st_mode&0o022:
        raise ValueError('ROOT_OWNED_REGISTRY_REQUIRED')
    return json.loads(path.read_text())

def canonical(value):
    return json.dumps(value,sort_keys=True,separators=(',',':'),ensure_ascii=False)

def sha(value):
    return hashlib.sha256(canonical(value).encode()).hexdigest()

def registry():
    d=safe_json(REGISTRY)
    if d.get('contract')!='mad4b.dynamic-infrastructure-site-binding.registry.v1':
        raise ValueError('REGISTRY_CONTRACT_MISMATCH')
    hosts=d.get('host_registry')
    bindings=d.get('site_bindings')
    if not isinstance(hosts,dict) or not isinstance(bindings,list):
        raise ValueError('INVALID_REGISTRY')
    seen=set()
    for b in bindings:
        if not isinstance(b,dict) or not COMPANY.fullmatch(str(b.get('company_id',''))) or not ENV.fullmatch(str(b.get('environment',''))):
            raise ValueError('INVALID_COMPANY_ENVIRONMENT')
        key=b.get('binding_id')
        if not isinstance(key,str) or key in seen:raise ValueError('DUPLICATE_BINDING_ID')
        seen.add(key)
        if b.get('host_id') not in hosts:raise ValueError('UNREGISTERED_HOST_REFERENCE')
    return d

def central_sites():
    php='$a=MAD4B_Company_Environment_Registry_V2::discover();$o=[];foreach($a as $company=>$record){foreach($record["environments"] as $environment=>$x){$o[]=["company_id"=>$company,"site_id"=>"primary","environment"=>$environment,"canonical_origin"=>$x["canonical_origin"]??null,"site_uuid"=>$x["site_uuid"]??null,"identity_verified"=>$x["identity_evidence"]["signed_v4_centrally_verified"]??false,"write_authorized"=>$x["write_authorized"]??false];}}echo wp_json_encode($o,JSON_UNESCAPED_SLASHES);'
    p=read_process('central-registry',LOCAL+['eval',php],38)
    if p.returncode:raise RuntimeError('CENTRAL_COMPANY_REGISTRY_UNAVAILABLE')
    rows=json.loads(p.stdout.strip().splitlines()[-1])
    if not isinstance(rows,list):raise RuntimeError('CENTRAL_COMPANY_REGISTRY_SHAPE_INVALID')
    result={}
    for row in rows:
        k=(row.get('company_id'),row.get('site_id','primary'),row.get('environment'))
        if k in result:raise RuntimeError('AMBIGUOUS_CENTRAL_COMPANY_ENVIRONMENT')
        result[k]=row
    return result

def remote_module(path):
    spec=importlib.util.spec_from_file_location('mad4b_dynamic_provider',path)
    module=importlib.util.module_from_spec(spec)
    spec.loader.exec_module(module)
    return module

def provider_read(b,hosts):
    kind=b['provider']
    if kind=='docker_wpcli':
        if b['host_id']!='srv2030908' or b['wp_root']!='/var/www/html':
            return 'UNTRUSTED_LOCAL_HOST',None
        name=b['provider_locator']
        central_container=(name=='php-wkgtkzta35wkkgouwt6ruljc'
                           and b['company_id']=='tours-central'
                           and b['environment']=='staging')
        if not central_container:
            # A registered Coolify service PHP container is a read route only:
            # Docker project and service labels must match its exact locator.
            # This never enrolls a site, creates an Original grant, or writes.
            m=re.fullmatch(r'php-([a-z0-9]{20,40})',str(name))
            if not m or b.get('registration_status')!='observed_not_enrolled':
                return 'UNENROLLED_LOCAL_CONTAINER',None
            labels=read_process(b.get('binding_id',name)+':docker-labels',['/usr/bin/docker','inspect','--format',
                  '{{index .Config.Labels "com.docker.compose.project"}} '
                  '{{index .Config.Labels "com.docker.compose.service"}} '
                  '{{.State.Status}}',name],
                  10)
            if labels.returncode!=0 or labels.stdout.strip()!=m.group(1)+' php running':
                return 'UNTRUSTED_COOLIFY_CONTAINER_SCOPE',None
        args=['/usr/bin/docker','exec','-u','www-data',name,
              '/usr/local/bin/wp','--path=/var/www/html','--skip-plugins',
              '--skip-themes','option','get','siteurl']
        p=read_process(b.get('binding_id',name)+':siteurl',args,28)
        if p.returncode!=0:
            return 'PROVIDER_UNAVAILABLE',None
        origin=p.stdout.strip()
        if not central_container:
            profile=read_process(b.get('binding_id',name)+':profile',args[:-3]+['option','get',
                  'mad4b_scp_site_profile_v2','--format=json'],
                  28)
            if profile.returncode!=0:
                return 'SITE_PROFILE_UNAVAILABLE',None
            try:
                data=json.loads(profile.stdout)
            except (TypeError,ValueError):
                return 'SITE_PROFILE_MALFORMED',None
            if (not isinstance(data,dict) or
                data.get('site_uuid')!=b.get('site_uuid') or
                data.get('environment')!=b.get('environment') or
                data.get('canonical_origin')!=b.get('canonical_origin') or
                origin!=b.get('canonical_origin')):
                return 'SITE_PROFILE_SCOPE_MISMATCH',None
        return 'OBSERVED',origin
    if kind=='registry_ssh_wpcli':
        h=hosts[b['host_id']]
        mod=remote_module(h['registry_module'])
        route=b['provider_locator']
        item=mod.TARGETS.get(route)
        if not item or item.get('root')!=b['wp_root'] or item.get('site_uuid')!=b['site_uuid']:
            return 'SSH_HOST_OR_SITE_SCOPE_DRIFT',None
        mod.guard(route)
        origin=timed_read(b['binding_id']+':ssh-siteurl',45,lambda timeout:mod.remote(route,'/usr/local/bin/wp --path='+__import__('shlex').quote(b['wp_root'])+' --skip-plugins --skip-themes option get siteurl',timeout=timeout))
        return 'OBSERVED',origin.strip()
    # API, MCP and Remote Native are valid candidate types, but have no
    # executable route without an independently enrolled verified provider.
    if kind in ('rest_api','mcp','remote_native'):
        return 'PROVIDER_ENROLLMENT_REQUIRED',None
    return 'UNKNOWN_PROVIDER',None

def actual_host_anchor(b,hosts):
    # Cryptographic SSH pin is evidence of host connection, not site authorization.
    anchor={'host_id':b['host_id'],'provider':b['provider']}
    if b['provider']=='registry_ssh_wpcli':
        mod=remote_module(hosts[b['host_id']]['registry_module'])
        target=mod.TARGETS.get(b['provider_locator'])
        if not target:raise ValueError('REMOTE_HOST_NOT_REGISTERED')
        _,_,_,known_hosts=mod.ssh_base(b['provider_locator'])
        anchor.update({'endpoint':target.get('host'),'port':target.get('port'),
            'principal':target.get('user'),'known_hosts_sha256':hashlib.sha256(known_hosts.read_bytes()).hexdigest()})
    elif b['provider']=='docker_wpcli':
        anchor['host_machine']='srv2030908'
        anchor['container']=b['provider_locator']
    else:
        anchor['host_identity_state']='PROVIDER_ATTESTATION_NOT_REGISTERED'
    return anchor

def identity_key(b):return (b['company_id'],b['site_id'],b['environment'])

def resolve(b,hosts,discovery,prior=None,probe=provider_read):
    row={'binding_id':b['binding_id'],'company_id':b['company_id'],
      'site_id':b['site_id'],'environment':b['environment'],
      'site_uuid':b.get('site_uuid'),'canonical_origin':b['canonical_origin'],
      'host_id':b['host_id'],'provider':b['provider'],
      'provider_locator':b['provider_locator'],'execution_authorized':False,
      'write_authorized':False,'fallback_scope': 'SAME_SITE_UUID_AND_ENVIRONMENT_PRE_DISPATCH_ONLY'}
    anchor={k:b.get(k) for k in ('company_id','site_id','environment','site_uuid',
      'canonical_origin','host_id','provider','provider_locator','wp_root')}
    try:
        anchor['actual_host']=actual_host_anchor(b,hosts)
    except (OSError,ValueError,RuntimeError,KeyError):
        row['state']='HOST_IDENTITY_ATTESTATION_MISSING'
        return row
    digest=sha(anchor);row['binding_fingerprint']=digest
    if prior and prior.get('binding_fingerprint')!=digest:
        # One-time schema upgrade: legacy digest omitted the physical host pin.
        legacy=sha({k:b.get(k) for k in ('company_id','site_id','environment','site_uuid',
            'canonical_origin','host_id','provider','provider_locator','wp_root')})
        legacy_schema=(prior.get('binding_fingerprint')==legacy and
            prior.get('state') in ('IDENTITY_AND_HOST_READBACK_VERIFIED','BINDING_NOT_ENROLLED','HOST_OBSERVED_IDENTITY_AND_AUTHORITY_PENDING'))
        if not legacy_schema:
            row['state']='REBIND_REATTESTATION_REQUIRED'
            return row
        row['host_fingerprint_upgrade_requires_fresh_readback']=True
    if b.get('registration_status')!='enrolled':
        row['state']='BINDING_NOT_ENROLLED'
        # A read-only probe can confirm a candidate's site address, not a Grant.
        if b.get('registration_status')=='observed_not_enrolled' and b['provider'] in ('docker_wpcli','registry_ssh_wpcli'):
            try:
                observed,origin=probe(b,hosts)
                row['provider_probe']=observed
                if observed=='OBSERVED' and origin==b['canonical_origin']:
                    row['state']='HOST_OBSERVED_IDENTITY_AND_AUTHORITY_PENDING'
                    row['readback_verified']=True
            except (OSError,ValueError,RuntimeError,subprocess.TimeoutExpired):
                pass
        return row
    if b['company_id']=='tours-central' and b['site_id']=='control-plane':
        source={'site_uuid':'e5e64bca-ed62-48d2-b2b3-dff693cd702a',
          'canonical_origin':'https://tours.dev.mad4b.com',
          'identity_verified':True,'environment':'staging'}
    else:
        source=discovery.get((b['company_id'],b['site_id'],b['environment']))
    if not source:
        row['state']='SITE_NOT_IN_CANONICAL_REGISTRY';return row
    if (source.get('site_uuid')!=b['site_uuid'] or
        source.get('canonical_origin')!=b['canonical_origin']):
        row['state']='CANONICAL_SITE_IDENTITY_CHANGED';return row
    if not source.get('identity_verified'):
        # Signed proof OR explicitly pinned central self site; never an inferred host.
        row['state']='SIGNED_SITE_PROOF_REQUIRED';return row
    try:state,origin=probe(b,hosts)
    except (subprocess.TimeoutExpired,TimeoutError):
        state,origin='PROVIDER_READ_TIMEOUT',None
    except (OSError,ValueError,RuntimeError):
        state,origin='PROVIDER_UNAVAILABLE',None
    row['provider_probe']=state
    if state!='OBSERVED':
        row['state']=state;return row
    if origin!=b['canonical_origin']:
        row['state']='SITE_ORIGIN_READBACK_MISMATCH';return row
    row['state']='IDENTITY_AND_HOST_READBACK_VERIFIED'
    row['readback_verified']=True
    row['execution_authorized']=False # separate original grant admission
    row['next_action']='EXACT_OPERATION_GRANT_REQUIRED'
    return row

def reconcile(source=None,reg=None,prior=None,probe=provider_read,selector=None):
    conf=reg or registry()
    source=central_sites() if source is None else source
    source=dict(source)
    # Preserve the central control-plane identity as its own registered site.
    # A primary site row must never silently substitute for this binding.
    for binding in conf['site_bindings']:
        if (binding.get('company_id'),binding.get('site_id'),binding.get('environment')) != ('tours-central','control-plane','staging'):
            continue
        if (binding.get('registration_status') != 'enrolled' or
            binding.get('site_uuid') != 'e5e64bca-ed62-48d2-b2b3-dff693cd702a' or
            binding.get('canonical_origin') != 'https://tours.dev.mad4b.com'):
            continue
        key=identity_key(binding)
        if key not in source:
            source[key]={'company_id':key[0],'site_id':key[1],'environment':key[2],
                'site_uuid':binding['site_uuid'],'canonical_origin':binding['canonical_origin'],
                'identity_verified':True,'write_authorized':False}
    # Additional company sites remain separate identities, never inherited
    # from a company's primary WordPress site or the host connection.
    for candidate in conf.get('additional_sites',[]):
        if not isinstance(candidate,dict):raise ValueError('ADDITIONAL_SITE_SHAPE_INVALID')
        key=(candidate.get('company_id'),candidate.get('site_id'),candidate.get('environment'))
        if key in source:raise ValueError('DUPLICATE_CANONICAL_SITE_IDENTITY')
        if not COMPANY.fullmatch(str(key[0])) or not ENV.fullmatch(str(key[2])) or not key[1]:
            raise ValueError('ADDITIONAL_SITE_IDENTITY_INVALID')
        source[key]={'company_id':key[0],'site_id':key[1],
            'environment':key[2],'site_uuid':candidate.get('site_uuid'),
            'canonical_origin':candidate.get('canonical_origin'),
            'identity_verified':False,'write_authorized':False,
            'next_action':'INDEPENDENT_SIGNED_SITE_PROOF_REQUIRED'}
    old=prior
    if old is None:
        try:old=safe_json(STATUS)['bindings']
        except (OSError,KeyError,ValueError,TypeError):old={}
    if not isinstance(old,dict):old={}
    rows={};seen={}
    # Select by company/environment/site before running external probes.
    # Check all routes for the selected identity, even if their UUID conflicts.
    bindings=conf['site_bindings']
    if selector is not None:
        target,site_id=selector
        bindings=[b for b in bindings if b['company_id']+':'+b['environment']==target
                  and (not site_id or b['site_id']==site_id)]
    for b in bindings:
        key=identity_key(b)
        # Multiple providers can serve one site; conflicting origin/UUID cannot.
        scope=(b.get('site_uuid'),b.get('canonical_origin'))
        if key in seen and seen[key]!=scope:
            rows[b['binding_id']]={'state':'SITE_BINDING_CONFLICT','execution_authorized':False,
                'binding_id':b['binding_id'],'company_id':b['company_id'],'site_id':b['site_id'],
                'environment':b['environment'],'site_uuid':b.get('site_uuid')}
            continue
        seen[key]=scope
        rows[b['binding_id']]=resolve(b,conf['host_registry'],source,old.get(b['binding_id']),probe)
    targets=[]
    for (company,site_id,environment),s in sorted(source.items()):
        related=[x for x in rows.values() if x.get('company_id')==company and x.get('site_id')==site_id and x.get('environment')==environment]
        targets.append({'company_id':company,'site_id':site_id,'environment':environment,
          'canonical_origin':s.get('canonical_origin'),'site_uuid':s.get('site_uuid'),
          'site_registry_identity_verified':bool(s.get('identity_verified')),
          'binding_ids':[x.get('binding_id') for x in related],
          'state':'BINDING_REGISTERED' if related else 'HOST_OR_PROVIDER_ENROLLMENT_REQUIRED'})
    return {'contract':CONTRACT,'generated_at':dt.datetime.now(dt.timezone.utc).isoformat(),
      'host_count':len(conf['host_registry']),'company_target_count':len(source),
      'binding_count':len(rows),'targets':targets,'bindings':rows,
      'grants_issued':0,'remote_operations_executed':0,
      'production_mutation':False,'host_moves_auto_authorized':False}

def write_status(data):
    fd,tmp=tempfile.mkstemp(prefix='.dynamic-',dir=BASE)
    try:
        with os.fdopen(fd,'w') as f:
            json.dump(data,f,sort_keys=True,indent=2);f.write('\n');f.flush();os.fsync(f.fileno())
        os.chmod(tmp,0o600);os.replace(tmp,STATUS)
    finally:
        if os.path.exists(tmp):os.unlink(tmp)

def plan(target,operation,site_id='',site_uuid=''):
    if operation not in OPS and operation!='site.code.atomic.install':return {'state':'OPERATION_NOT_REGISTERED','execution_authorized':False}
    # The caller's target never causes unrelated site or host I/O.
    d=reconcile(selector=(target,site_id))
    rows=[x for x in d['bindings'].values() if
          (x.get('company_id')+':'+x.get('environment') if x.get('company_id') and x.get('environment') else None)==target]
    if not site_id and len(set(x.get('site_id') for x in rows))>1:
        return {'state':'SITE_ID_REQUIRED_AMBIGUOUS_COMPANY_ENVIRONMENT','execution_authorized':False}
    if site_id:rows=[x for x in rows if x.get('site_id')==site_id]
    if any(x.get('state')=='SITE_BINDING_CONFLICT' for x in d['bindings'].values()):
        return {'state':'SITE_BINDING_CONFLICT','execution_authorized':False}
    eligible=[x for x in rows if x.get('state')=='IDENTITY_AND_HOST_READBACK_VERIFIED']
    if operation=='site.code.atomic.install':
        result={'contract':CONTRACT,'target':target,'operation':operation,
                'site_id':site_id,'site_uuid':site_uuid,'execution_authorized':False}
        if not re.fullmatch(r'[a-f0-9]{8}(?:-[a-f0-9]{4}){3}-[a-f0-9]{12}',site_uuid):
            return dict(result,state='EXACT_SITE_UUID_REQUIRED')
        matching=[r for r in eligible if r.get('site_uuid')==site_uuid and
                  r.get('provider') in ('registry_ssh_wpcli','docker_wpcli')]
        if len(matching)!=1:
            return dict(result,state='NO_UNIQUE_VERIFIED_INSTALL_DESTINATION')
        row=matching[0]
        destination={key:row[key] for key in ('company_id','environment','site_id','site_uuid',
                     'canonical_origin','binding_id','binding_fingerprint','provider','host_id')}
        return dict(result,state='DESTINATION_VERIFIED_EXACT_RELEASE_GRANT_REQUIRED',
                    destination=destination)
    state='CENTRAL_GRANT_REQUIRED' if eligible else 'NO_ENROLLED_VERIFIED_BINDING'
    return {'contract':CONTRACT,'target':target,'site_id':site_id or (rows[0]['site_id'] if rows else None),'operation':operation,'state':state,
      'eligible_readback_verified_providers':[x['provider'] for x in eligible],
      'execution_authorized':False,'production_mutation':False,
      'fallback_requires_same_exact_site_scope':True}

EXTERNAL_EVIDENCE=Path('/opt/mad4b-company-transport/host-authority-v146-external-sites-readonly/latest.json')

def external_readback_sites(inventory, evidence, now=None):
    # Join original v146 observational readback, never enroll an execution route.
    now=dt.datetime.now(dt.timezone.utc) if now is None else now
    if (evidence.get('contract')!='mad4b.host-v146.external-host-exact-site-ssh-readback.v1'
        or evidence.get('write_authorized') is not False
        or evidence.get('owner_stepup_v3_satisfied_by_ssh') is not False):
        raise ValueError('EXTERNAL_READBACK_CONTRACT_INVALID')
    epoch=evidence.get('observed_epoch')
    if type(epoch) is not int or not 0 <= now.timestamp()-epoch <= 1800:
        return inventory
    rows={}
    for row in evidence['sites']:
        key=(row['company'],row['environment'],row['site_uuid'],row['canonical_origin'])
        if key in rows:raise ValueError('AMBIGUOUS_EXTERNAL_READBACK')
        rows[key]=row
    for site in inventory['sites']:
        key=(site['company_id'],site['environment'],site['site_uuid'],site['canonical_origin'])
        row=rows.get(key,{})
        if (not site.get('identity_conflict') and site.get('state')!='SITE_BINDING_CONFLICT'
            and all(row.get(k) is True for k in ('identity_verified','pinned_ssh_verified','host_company_binding_readonly_verified'))
            and row.get('host_write_authorized') is False and row.get('production_mutated') is False):
            site['original_external_readback']={'host_id':row['host_id'],'observed_epoch':epoch,
                'state':'VERIFIED_READONLY_HOST_SITE_BINDING','execution_authorized':False,'write_authorized':False}
    inventory['external_readback_verified_site_count']=sum('original_external_readback' in site for site in inventory['sites'])
    return inventory

def execution_targets(conf, snapshot, now=None):
    """Discover candidate routes from current registry and exact prior readback.
    Never registers a site, constructs a command, grants access or dispatches.
    No extra WordPress/SSH probes; stale observations explicitly require refresh.
    """
    now=dt.datetime.now(dt.timezone.utc) if now is None else now
    if snapshot.get('contract') != CONTRACT or not isinstance(snapshot.get('bindings'),dict):
        raise ValueError('EXECUTION_TARGET_SNAPSHOT_INVALID')
    observed=dt.datetime.fromisoformat(snapshot['generated_at'])
    if observed.tzinfo is None:raise ValueError('EXECUTION_TARGET_TIMESTAMP_INVALID')
    age=(now-observed).total_seconds()
    fresh=0 <= age <= 1800
    bindings=conf['site_bindings']
    identities={}
    for b in bindings:
        identities.setdefault(identity_key(b),set()).add((b.get('site_uuid'),b.get('canonical_origin')))
    out=[]
    for b in sorted(bindings,key=lambda x:x['binding_id']):
        prior=snapshot['bindings'].get(b['binding_id'],{})
        fields=('binding_id','company_id','site_id','environment','site_uuid','canonical_origin','host_id','provider','provider_locator')
        match=all(prior.get(k)==b.get(k) for k in fields)
        conflict=len(identities[identity_key(b)])!=1
        # Prior result is observational; never promote candidates or copy grants.
        anchor_valid=isinstance(prior.get('binding_fingerprint'),str) and bool(re.fullmatch('[a-f0-9]{64}',prior['binding_fingerprint']))
        readback=match and anchor_valid and prior.get('readback_verified') is True
        enrolled=b.get('registration_status')=='enrolled'
        if conflict:state='SITE_BINDING_CONFLICT'
        elif not match or not anchor_valid:state='EXACT_BINDING_READBACK_REQUIRED'
        elif not fresh:state='OBSERVATION_REFRESH_REQUIRED'
        elif not enrolled:state='OBSERVED_NOT_ENROLLED' if readback else 'ENROLLMENT_REQUIRED'
        elif readback and prior.get('state')=='IDENTITY_AND_HOST_READBACK_VERIFIED':
            state='VERIFIED_ROUTE_OPERATION_ADMISSION_REQUIRED'
        else:state='EXACT_BINDING_READBACK_REQUIRED'
        row={k:b.get(k) for k in fields if k!='provider_locator'}
        row.update({'registration_status':b.get('registration_status'),'state':state,
            'prior_readback_matches':readback and not conflict,'observation_fresh':fresh,
            'transport_family':b['provider'],'shell_sql_scope':'ORIGINAL_TRANSPORT_AND_OPERATION_POLICY_REQUIRED',
            'execution_authorized':False,'write_authorized':False})
        out.append(row)
    # Canonical company targets include sites without any enrolled provider.
    # Keep routes separate from sites: never fabricate a route for an absent binding.
    sites={}
    for b in snapshot.get('targets',[]):
        key=identity_key(b)
        if key in sites:raise ValueError('DUPLICATE_CANONICAL_EXECUTION_TARGET')
        sites[key]={'company_id':key[0],'site_id':key[1],'environment':key[2],
            'site_uuid':b.get('site_uuid'),'canonical_origin':b.get('canonical_origin'),
            'site_registry_identity_verified':b.get('site_registry_identity_verified') is True,
            'binding_ids':[],'execution_authorized':False,'write_authorized':False}
    # Include enrolled bindings not yet present in canonical snapshot. No authority
    # is inferred from the route. Conflicting identity is explicitly visible.
    for b in out:
        key=identity_key(b)
        if key not in sites:
            sites[key]={'company_id':key[0],'site_id':key[1],'environment':key[2],
                'site_uuid':b['site_uuid'],'canonical_origin':b['canonical_origin'],
                'site_registry_identity_verified':False,'binding_ids':[],
                'execution_authorized':False,'write_authorized':False}
        item=sites[key]
        item['binding_ids'].append(b['binding_id'])
        if (item['site_uuid'],item['canonical_origin'])!=(b['site_uuid'],b['canonical_origin']):
            item['identity_conflict']=True
    # Display the exact central self-site alias once, but never merge arbitrary
    # sites or use an alias for operation admission. Both registry IDs remain intact.
    primary=('tours-central','primary','staging')
    control=('tours-central','control-plane','staging')
    if primary in sites and control in sites:
        a,b=sites[primary],sites[control]
        exact=('e5e64bca-ed62-48d2-b2b3-dff693cd702a','https://tours.dev.mad4b.com')
        if not a['binding_ids'] and b['binding_ids'] and not b.get('identity_conflict') and (
            a['site_uuid'],a['canonical_origin'])==exact==(b['site_uuid'],b['canonical_origin']):
            b['display_aliases']=['primary']
            del sites[primary]
    route_by_id={b['binding_id']:b for b in out}
    for item in sites.values():
        routes=[route_by_id[k] for k in item['binding_ids']]
        if item.get('identity_conflict') or any(b['state']=='SITE_BINDING_CONFLICT' for b in routes):
            item['state']='SITE_BINDING_CONFLICT'
        elif not routes:item['state']='HOST_OR_PROVIDER_ENROLLMENT_REQUIRED'
        elif any(b['registration_status']=='enrolled' for b in routes):item['state']='ENROLLED_BINDING_PRESENT'
        else:item['state']='OBSERVED_NOT_ENROLLED'
        item['observation_fresh']=fresh
    return {'contract':'mad4b.dynamic-execution-target-inventory.v1','generated_from':snapshot['generated_at'],
        'observation_fresh':fresh,'target_count':len(out),'route_count':len(out),
        'site_count':len(sites),'unbound_site_count':sum(not b['binding_ids'] for b in sites.values()),
        'sites':[sites[k] for k in sorted(sites)],'routes':out,'observation_only':True,
        'dispatch_attempted':False,'grants_issued':0,'write_authorized':False}

def cli():
    ap=argparse.ArgumentParser()
    ap.add_argument('action',choices=['status','reconcile','plan','execution-targets'])
    ap.add_argument('--target',default='')
    ap.add_argument('--site-id',default='')
    ap.add_argument('--site-uuid',default='')
    ap.add_argument('--operation',default='wordpress.siteurl.read')
    a=ap.parse_args()
    if os.geteuid()!=0:raise SystemExit('ROOT_ENROLLED_HOST_REQUIRED')
    if a.action=='execution-targets':
        inventory=execution_targets(registry(),safe_json(STATUS))
        try:inventory=external_readback_sites(inventory,safe_json(EXTERNAL_EVIDENCE))
        except (OSError,ValueError,TypeError,KeyError):inventory['external_readback_state']='UNAVAILABLE_OR_INVALID'
        print(json.dumps(inventory,sort_keys=True));return
    enable_adaptive_timing()
    if a.action=='plan':out=plan(a.target,a.operation,a.site_id,a.site_uuid)
    elif a.action=='reconcile':
        out=reconcile();write_status(out)
    else:out=safe_json(STATUS) if STATUS.exists() else reconcile()
    print(json.dumps(out,sort_keys=True))
if __name__=='__main__':cli()
