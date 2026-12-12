#!/usr/bin/env python3
"""Isolated native source/QA worker tests. No external process or live site."""
import importlib.util,json,pathlib,sys,tempfile,time
D=pathlib.Path(sys.argv[1]).resolve()
spec=importlib.util.spec_from_file_location('bulk',D/'bulk-postrelease-qa.py')
b=importlib.util.module_from_spec(spec);spec.loader.exec_module(b);r=b.runner
checks=[]
def check(name,ok):
    assert ok,name;checks.append(name);print('PASS',name)
def reject(name,fn):
    try:fn()
    except ValueError:check(name,True)
    else:raise AssertionError(name)
host='tours.dev.mad4b.com';env='staging';route={'path':'/about-us/','language':'en','route_key':'a'*64,'revision':7,'id':93,'type':'page'}
graph={'contract':'mad4b.page-dependency.route-revision.v1','state':'observed','site_host':host,'site_uuid':'12345678-1234-4321-8123-123456789abc','environment':env,'path':route['path'],'language':'en','device':'mobile','global_css_epoch':129,'graph_epoch':'7','qualification_revision':'c'*64,'edge_digest':'d'*64,'requires_global_epoch':True,'selective_reuse_authorized':False}
state={'site_host':host,'environment':env,'css_epoch':129,'runtime_sha':'e'*64,'consumer_v2_sha':'f'*64,'qa_policy_sha':'a'*64}
measured={**state,'market_country':'static','currency':'USD','route_graph_before':graph,'route_graph_after':graph}
# Exercise the original native read helper using a fake WP-CLI transport.
r.wp_eval=lambda *a:dict(graph)
check('native exact route observation',r.route_graph_observation('fixture',host,env,route)==graph)
check('matching pair retained',r.graph_source_pair('fixture',host,env,route,graph)=={'route_graph_before':graph,'route_graph_after':graph})
r.wp_eval=lambda *a:dict(graph,site_host='foreign.invalid')
reject('foreign graph refused',lambda:r.route_graph_observation('fixture',host,env,route))
r.wp_eval=lambda *a:{'state':'route_not_observed'}
check('both absent keep original epoch checks',r.graph_source_pair('fixture',host,env,route,None)=={})
reject('observed graph disappearing is drift',lambda:r.graph_source_pair('fixture',host,env,route,graph))
r.wp_eval=lambda *a:dict(graph)
reject('graph appearing during source QA requires retry',lambda:r.graph_source_pair('fixture',host,env,route,None))
check('fresh postrelease observation added',r.graph_postrelease_state(measured,'fixture',host,env,route)['route_graph_post_release']==graph and 'route_graph_post_release' not in measured)
check('stale postrelease field not reused', 'route_graph_post_release' not in r.graph_postrelease_state({**state,'route_graph_post_release':graph},'fixture',host,env,route))
reject('mismatched original pair rejected',lambda:r.graph_postrelease_state(dict(measured,route_graph_after=dict(graph,graph_epoch='8')),'fixture',host,env,route))
legacy_spec=importlib.util.spec_from_file_location('legacy_runner',D/'run-public-route.py')
legacy=importlib.util.module_from_spec(legacy_spec);legacy_spec.loader.exec_module(legacy)
for owner in (legacy,r):
    owner.wp_eval=lambda *a:dict(graph)
    check(owner.__name__+' matching graph pair',owner.graph_source_pair('fixture',host,env,route,graph)['route_graph_after']==graph)
    reject(owner.__name__+' appearance requires requalification',lambda:owner.graph_source_pair('fixture',host,env,route,None))
    owner.wp_eval=lambda *a:{'state':'route_not_observed'}
    reject(owner.__name__+' disappearance requires requalification',lambda:owner.graph_source_pair('fixture',host,env,route,graph))
    check(owner.__name__+' legacy pair absence unchanged',owner.graph_source_pair('fixture',host,env,route,None)=={})
with tempfile.TemporaryDirectory(prefix='bulk-route-graph-') as td:
    root=pathlib.Path(td);wp=root/'wp-content';wp.mkdir();folder=root/'job';folder.mkdir();b.ROOT=root/'reports'
    r.CONFIG={'source':(host,'fixture',wp,env)};cat={'host':host,'routes':[route]}
    doc={'route_key':route['route_key'],'path':route['path'],'language':'en','currency':'USD','market_country':'static','manifest_sha256':'b'*64,'released_at':int(time.time())}
    cert={'status':'released_pending_qa','host':host,'path':route['path'],'language':'en','currency':'USD','market_country':'static','source_manifest_sha256':doc['manifest_sha256'],'post_release_deadline':int(time.time())+21600,'dependencies':{'contains_dynamic_listing':False},'route_graph_revision':b.issuer.legacy.route_graph_binding(measured,route)}
    cp=b.cert_path('source',doc);cp.parent.mkdir(parents=True)
    def dump(p,obj):p.write_text(json.dumps(obj))
    for name,obj in [('selected.json',{'route':route}),('route.json',route),('site.json',state),('catalog.json',cat),('measured-site-v2.json',measured)]:dump(folder/name,obj)
    r.obs=lambda *a:dict(state);r.approved_native_runtime_sha=lambda *a:state['runtime_sha'];r.approved_v2_consumer_sha=lambda *a:state['consumer_v2_sha'];r.qa_policy_sha=lambda:state['qa_policy_sha'];r.catalog=lambda *a:cat
    def scenario(observations,expected,browser_count):
        dump(cp,cert);calls=[];seq=iter(observations)
        r.wp_eval=lambda *a:next(seq)
        r.browser=lambda *a,**kw:calls.append(('browser',a[4]))
        def run(args,**kw):
            name=pathlib.Path(args[1]).name;mode=args[-1];calls.append((name,mode))
            if name=='public-ordered-critical-admission.py':return 'ORDERED_CRITICAL_ADMISSION '+json.dumps({'decision':'qualified_for_delivery_review','source_manifest_sha256':doc['manifest_sha256'],'market_country':'static','currency':'USD'})
            if name=='public-ordered-critical-certificate-v2.py':
                if mode=='verify':
                    assert pathlib.Path(args[4]).name=='measured-site-v2-postrelease.json'
                    assert b.issuer.post_release_graph_matches(cert,b.read(pathlib.Path(args[4])))
                    dump(cp,{**cert,'status':'certified','evidence':{'tested':5}})
                elif mode=='revert':dump(cp,{**cert,'status':'reverted_post_release_qa'})
                else:raise AssertionError(mode)
            return ''
        r.run=run
        result=b.qa_one('source',folder,doc)
        assert result==expected,(result,calls)
        assert len([x for x in calls if x[0]=='browser'])==browser_count,calls
        assert b.read(folder/'measured-site-v2.json')==measured
        if expected=='reverted':assert not any(x==('public-ordered-critical-certificate-v2.py','verify') for x in calls)
        return True
    check('bulk fresh matching graph verifies with separate receipt',scenario([graph,graph],'certified',2))
    check('bulk pre-QA drift reverts without browser',scenario([dict(graph,graph_epoch='8')],'reverted',0))
    check('bulk mid-QA drift reverts instead of verifying',scenario([graph,dict(graph,graph_epoch='8')],'reverted',2))
    check('bulk graph disappearance reverts',scenario([graph,{'state':'route_not_observed'}],'reverted',2))
print('PASS',len(checks),'site-owned graph lifecycle cases')
