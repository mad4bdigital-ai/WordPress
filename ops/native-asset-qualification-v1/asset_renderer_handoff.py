"""Bridge current, scoped asset evidence to the existing ordered Renderer queue.

No publication, site mutation, browser launch, or automatic route enrollment.
The operator must choose an exact scope and public path to admit a queue entry.
"""
import argparse,fcntl,importlib.util,json,os,re,stat
from pathlib import Path
from urllib.parse import urlsplit
from registered_asset_scope import canonical_origin,checkpoint_directory,registered_target
from native_asset_public_browser import POLICY,allowed_request

BASE=Path('/opt/mad4b-company-transport')
ASSET_ROOT=BASE/'reconciliation-runtime-v1/runs/asset-observation-environment-v1'
RENDERER=BASE/'renderer-release/ops/dynamic-critical-css-20261116/renderer-remote-qa-scheduler.py'
CONTRACT='mad4b.asset-ordered-renderer-handoff.v1'

def validate_route(site,path):
    if (not isinstance(path,str) or not re.fullmatch(r'/[A-Za-z0-9/_.-]*',path)
        or '..' in path or '//' in path
        or not allowed_request(canonical_origin(site)+path,'GET','document',True,site,path)):
        raise ValueError('ASSET_HANDOFF_PUBLIC_ROUTE_REQUIRED')

def adapter_for(record):
    # Select the registered capability; never substitute another site's root.
    if record.transport=='central_execution_adapter':
        return 'ordered-local-renderer'
    if record.root and record.transport:
        return 'ordered-remote-renderer'
    return 'source-adapter-required'

def private_observation(root,context):
    if not re.fullmatch('[0-9a-f]{64}',context['key']):
        raise ValueError('ASSET_HANDOFF_CONTEXT_KEY_INVALID')
    if root.resolve()!=root:
        raise ValueError('ASSET_HANDOFF_ROOT_ALIAS')
    if not root.exists():return None
    st=root.stat()
    if st.st_uid!=0 or not stat.S_ISDIR(st.st_mode) or st.st_mode&0o077:
        raise ValueError('ASSET_HANDOFF_PRIVATE_ROOT_REQUIRED')
    try:fd=os.open(root/(context['key']+'.json'),os.O_RDONLY|os.O_NOFOLLOW|os.O_CLOEXEC)
    except FileNotFoundError:return None
    with os.fdopen(fd,'rb') as f:
        before=os.fstat(f.fileno())
        if before.st_uid!=0 or not stat.S_ISREG(before.st_mode) or before.st_mode&0o077:
            raise ValueError('ASSET_HANDOFF_PRIVATE_RECORD_REQUIRED')
        data=json.load(f)
        after=os.fstat(f.fileno())
        if (before.st_size,before.st_mtime_ns)!=(after.st_size,after.st_mtime_ns):
            raise ValueError('ASSET_HANDOFF_RECORD_CHANGED')
        return data

def stylesheet_urls(context,record):
    if not isinstance(record,dict):return []
    if (record.get('contract')!='mad4b.asset-observation.v1'
        or record.get('context')!=context
        or record.get('source_before_match') is not True
        or record.get('source_after_match') is not True
        or record.get('certificate_issued') is not False
        or record.get('queue_acknowledged') is not False):
        return []
    o=record.get('observation') or {}
    network=o.get('diagnostic_network') or {}
    if (network.get('contract')!=POLICY or network.get('publication_authorized') is not False
        or network.get('ajax_parity_verified') is not False
        or type(network.get('blocked_requests')) is not int or network['blocked_requests']<0
        or o.get('error') or o.get('http')!=200 or o.get('same_origin_final') is not True):
        return []
    origin=canonical_origin(context['site'])
    if o.get('final_url')!=origin+context['path']:return []
    generation=o.get('document_generations')
    if type(generation) is not int or generation<1:return []
    styles={x['url'] for x in o.get('after',{}).get('styles',[]) if isinstance(x,dict) and isinstance(x.get('url'),str)}
    urls=set()
    for r in o.get('responses',[]):
        url=r.get('url')
        if (not isinstance(url,str) or url not in styles or r.get('type')!='stylesheet'
            or r.get('status')!=200 or r.get('finished') is not True
            or r.get('document_generation')!=generation or r.get('same_origin') is not True):
            continue
        u=urlsplit(url)
        if ('https://'+u.netloc==origin and not u.username and not u.password
            and allowed_request(url,'GET','stylesheet',False,origin,context['path'])):
            urls.add(url)
    return sorted(urls)

def propose(scope,path,record,contexts,read):
    if record.target!=scope or registered_target(scope,{scope:record})!=record:
        raise ValueError('ASSET_HANDOFF_SCOPE_MISMATCH')
    validate_route(record.origin,path)
    base={'contract':CONTRACT,'scope':scope,'path':path,'adapter':adapter_for(record),
          'publication_authorized':False,'certificate_verified':False,
          'browser_execution_performed':False,'site_mutation_performed':False,
          'queue_acknowledged':False,'queue_modified':False}
    selected=[c for c in contexts if c.get('path')==path]
    if any(c.get('scope')!=scope or c.get('uuid')!=record.site_uuid
           or canonical_origin(c.get('site',''))!=canonical_origin(record.origin)
           or c.get('network_policy')!=POLICY for c in selected):
        raise ValueError('ASSET_HANDOFF_CONTEXT_IDENTITY_MISMATCH')
    observed=[];urls=set()
    for c in selected:
        evidence=read(c)
        found=stylesheet_urls(c,evidence)
        if found:
            observed.append({'key':c['key'],'width':c['width'],'stylesheet_count':len(found),
                             'problems':evidence.get('problems',[])})
            urls.update(found)
    out=dict(base,eligible_contexts=len(selected),observed_contexts=observed,
             first_party_stylesheet_count=len(urls),source_bytes_verified=False)
    if not selected:return dict(out,state='no_current_native_route')
    if not observed:return dict(out,state='no_current_scoped_asset_evidence')
    if out['adapter'] not in ('ordered-local-renderer','ordered-remote-renderer'):return dict(out,state='source_adapter_required')
    # Evidence selects a diagnostic route, not a candidate CSS file or quality
    # verdict. Renderer independently verifies route, catalog and CSS bytes.
    return dict(out,state='ready_for_explicit_queue_admission',queue_job={'scope':scope,'path':path})

def propose_routes(scope,record,contexts,read):
    # Discover current public routes from the native plan, not a hard-coded
    # homepage or cache provider filename. Inventory never admits work.
    if record.target!=scope or registered_target(scope,{scope:record})!=record:
        raise ValueError('ASSET_HANDOFF_SCOPE_MISMATCH')
    grouped={}
    excluded=0
    for c in contexts:
        if (c.get('scope')!=scope or c.get('uuid')!=record.site_uuid
                or canonical_origin(c.get('site',''))!=canonical_origin(record.origin)
                or c.get('network_policy')!=POLICY):
            raise ValueError('ASSET_HANDOFF_CONTEXT_IDENTITY_MISMATCH')
        path=c.get('path')
        try:validate_route(record.origin,path)
        except ValueError:
            excluded+=1;continue
        grouped.setdefault(path,[]).append(c)
    rows=[propose(scope,path,record,grouped[path],read) for path in sorted(grouped)]
    return {'contract':'mad4b.asset-ordered-renderer-route-inventory.v1',
            'scope':scope,'state':'routes_observed','routes':rows,
            'eligible_routes':sum(r['state']=='ready_for_explicit_queue_admission' for r in rows),
            'excluded_contexts':excluded,'queue_modified':False,
            'browser_execution_performed':False,'publication_authorized':False,
            'certificate_verified':False}

def admit(proposal,scheduler,root):
    if (proposal.get('contract')!=CONTRACT
        or proposal.get('state')!='ready_for_explicit_queue_admission'
        or proposal.get('adapter') not in ('ordered-local-renderer','ordered-remote-renderer')
        or proposal.get('publication_authorized') is not False
        or proposal.get('queue_modified') is not False
        or proposal.get('queue_job')!={'scope':proposal.get('scope'),'path':proposal.get('path')}):
        raise ValueError('ASSET_HANDOFF_NOT_READY')
    scheduler.private_directory(root)
    fd=os.open(root/'scheduler.lock',os.O_RDWR|os.O_CREAT|os.O_NOFOLLOW|os.O_CLOEXEC,0o600)
    with os.fdopen(fd,'a+') as lock:
        fcntl.flock(lock,fcntl.LOCK_EX|fcntl.LOCK_NB)
        queue=scheduler.read_json(root/'queue.json')
        existing=scheduler.jobs(queue)
        job=proposal['queue_job']
        if job in existing.values():
            return dict(proposal,state='already_queued')
        new={'contract':queue['contract'],'jobs':[*queue['jobs'],job]}
        scheduler.jobs(new)
        scheduler.atomic(root/'queue.json',new)
        if scheduler.read_json(root/'queue.json')!=new:
            raise ValueError('ASSET_HANDOFF_QUEUE_READBACK_MISMATCH')
        return dict(proposal,state='queued_not_executed',queue_modified=True)

def load_scheduler():
    spec=importlib.util.spec_from_file_location('asset_ordered_renderer_scheduler',RENDERER)
    module=importlib.util.module_from_spec(spec)
    spec.loader.exec_module(module)
    return module

def main():
    from environment_target import catalogue
    from native_asset_qualification_worker import snapshot,plan
    p=argparse.ArgumentParser(description=__doc__)
    p.add_argument('--scope',required=True)
    p.add_argument('--path')
    p.add_argument('--admit',action='store_true')
    a=p.parse_args()
    if a.admit and not a.path:p.error('--admit requires an exact --path')
    record=registered_target(a.scope,catalogue())
    if a.path:validate_route(record.origin,a.path)
    current=snapshot(a.scope)
    if registered_target(a.scope,catalogue())!=record:
        raise ValueError('ASSET_HANDOFF_REGISTRATION_CHANGED')
    contexts,_=plan(current)
    root=checkpoint_directory(ASSET_ROOT,a.scope)
    read=lambda c:private_observation(root,c)
    proposal=propose(a.scope,a.path,record,contexts,read) if a.path else propose_routes(a.scope,record,contexts,read)
    if a.admit:
        if proposal['state']!='ready_for_explicit_queue_admission':
            raise ValueError(proposal['state'])
        # Independently confirm exact registered source transport before adding
        # queue intent. The scheduled renderer revalidates again at execution.
        spec=importlib.util.spec_from_file_location('handoff_renderer_source',RENDERER.with_name('renderer-remote-source.py'))
        source=importlib.util.module_from_spec(spec);spec.loader.exec_module(source)
        identity=source.registered_identity(a.scope)
        binding=identity.get('binding',{})
        if (identity.get('identity_verified') is not True
            or identity.get('wordpress_root_verified') is not True
            or identity.get('mutation_performed') is not False
            or binding.get('scope')!=a.scope or binding.get('environment')!=record.environment
            or binding.get('site_uuid')!=record.site_uuid
            or binding.get('provider')!=('local-wpcli' if proposal['adapter']=='ordered-local-renderer' else 'external-ssh')
            or binding.get('origin','').rstrip('/')!=record.origin.rstrip('/')
            or (record.root and binding.get('root')!=record.root) or binding.get('transport')!=record.transport
            or registered_target(a.scope,catalogue())!=record):
            raise ValueError('ASSET_HANDOFF_RENDERER_TRANSPORT_MISMATCH')
        scheduler=load_scheduler()
        proposal=admit(proposal,scheduler,scheduler.ROOT)
    print(json.dumps(proposal,sort_keys=True))

if __name__=='__main__':main()
