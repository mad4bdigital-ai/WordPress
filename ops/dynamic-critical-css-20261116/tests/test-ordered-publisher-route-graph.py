#!/usr/bin/env python3
"""Isolated exact-source compiler, V2 issuer and post-release graph contract."""
import hashlib,importlib.util,json,pathlib,sys,tempfile,time
root=pathlib.Path(sys.argv[1]).resolve()
spec=importlib.util.spec_from_file_location('issuer',root/'public-ordered-critical-certificate-v2.py')
p=importlib.util.module_from_spec(spec);spec.loader.exec_module(p)
checks=[]
def check(label,result):
    assert result,label;checks.append(label);print('PASS',label)
def reject(label,fn):
    try:fn()
    except (ValueError,OSError):check(label,True)
    else:raise AssertionError(label)
with tempfile.TemporaryDirectory(prefix='ordered-graph-fixture-') as tmp:
    base=pathlib.Path(tmp);wp=base/'wp-content';job=base/'job';job.mkdir();(wp/'css').mkdir(parents=True);mu=wp/'mu-plugins';mu.mkdir()
    runtime=mu/'422-mad4b-public-critical-css-runtime.php';consumer=mu/'422-mad4b-public-critical-css-v2-consumer.php'
    runtime.write_text('<?php /* isolated runtime fixture */');consumer.write_text('<?php /* isolated companion fixture */')
    host='tours.dev.mad4b.com';path='/about-us/';route={'id':93,'type':'page','language':'en','path':path,'revision':7,'route_key':'b'*64}
    cat={'contract':'mad4b.public-critical-css.routes.v1','host':host,'routes':[route]}
    html='<html><head><link rel="stylesheet" href="/wp-content/css/a.css"><style>.inline{color:red}</style><link rel="stylesheet" href="/wp-content/css/b.css"></head><body class="page-id-93 elementor-93">Fixture</body></html>'
    (job/'source.html').write_text(html);(wp/'css/a.css').write_text('.a{color:red}'*1600);(wp/'css/b.css').write_text('.b{color:blue}'*1600)
    manifest=p.ordered.inspect(html,host,wp);built=p.ordered.compile_manifest(manifest,wp);key=manifest['manifest_sha256'];slots=[];chunks=[]
    for x in built['chunks']:
        crit=x['css'];sha=p.sha(crit);name=sha+'.css';(job/name).write_bytes(crit)
        slots.append({'slot':x['slot'],'source_sha256':x['sha256'],'source_bytes':x['bytes'],'critical_sha256':sha,'critical_bytes':len(crit),'critical_file':name});chunks.append({k:v for k,v in x.items() if k!='css'})
    def dump(name,obj): (job/name).write_text(json.dumps(obj))
    check('real compiler preserves inline cascade boundaries',[x['slot'] for x in chunks]==[0,1])
    dump('css-dependencies.json',manifest);dump('compiled-chunks.json',{'manifest_sha256':key,'chunks':chunks})
    dump('multi-css-source-report.json',{'contract':'mad4b.public-css.manifest-observer.v1','host':host,'path':path,'language':'en','market_country':'static','currency':'USD','route_key':route['route_key'],'manifest_sha256':key,'css_source_proven':True,'public_css_route_certificate_issued':False,'fastcgi_ready_for_promotion':False,'original_html_sha256':p.sha(html.encode()),'cascade_slots':2})
    candidate={'contract':'mad4b.public-css.ordered-critical-candidate.v1','manifest_sha256':key,'host':host,'path':path,'viewports':p.VIEWS,'critical_viewports':p.VIEWS[:4],'desktop_validation_viewports':[768],'observation_count':5,'source_cascade_slots':2,'public_route_certificate_issued':False,'critical_total_bytes':sum(x['critical_bytes'] for x in slots),'critical_slots':slots}
    dump('ordered-critical-candidate.json',candidate)
    state={'site_host':host,'environment':'staging','critical_css':'on','market_country':'static','currency':'USD','wpml_languages':['en'],'runtime_sha':p.sha(runtime.read_bytes()),'consumer_v2_sha':p.sha(consumer.read_bytes()),'css_epoch':129,'native_breakpoint':767,'global_generation':4,'listing_generation':8}
    graph={'contract':'mad4b.page-dependency.route-revision.v1','state':'observed','site_host':host,'site_uuid':'12345678-1234-4321-8123-123456789abc','environment':'staging','path':path,'language':'en','device':'mobile','global_css_epoch':129,'graph_epoch':'7','qualification_revision':'c'*64,'edge_digest':'d'*64,'requires_global_epoch':True,'selective_reuse_authorized':False}
    bound=dict(state,route_graph_before=graph,route_graph_after=graph)
    def issue(st,release=True):return p.certificate(cat,route,st,job,wp,runtime,consumer,release_first=release)
    legacy=issue(state);cert=issue(bound)
    check('legacy provisional certificate unchanged','route_graph_revision' not in legacy and legacy['status']=='released_pending_qa')
    check('bound release preserves exact graph and pending QA',cert['route_graph_revision']['qualification_revision']=='c'*64 and cert['evidence']['tested']==0)
    observer=json.loads((job/'multi-css-source-report.json').read_text())
    for label,changed in [
        ('reordered original styles cannot inherit a valid manifest',html.replace('/wp-content/css/a.css','/wp-content/css/temporary.css').replace('/wp-content/css/b.css','/wp-content/css/a.css').replace('/wp-content/css/temporary.css','/wp-content/css/b.css')),
        ('removed cascade boundary cannot inherit a valid manifest',html.replace('<style>.inline{color:red}</style>','')),
        ('changed stylesheet media cannot inherit a valid manifest',html.replace('href="/wp-content/css/a.css"','href="/wp-content/css/a.css" media="print"')),
        ('changed stylesheet query cannot inherit a valid manifest',html.replace('/wp-content/css/a.css','/wp-content/css/a.css?ver=2')),
    ]:
        (job/'source.html').write_text(changed)
        dump('multi-css-source-report.json',{**observer,'original_html_sha256':p.sha(changed.encode())})
        reject(label,lambda:issue(bound))
    (job/'source.html').write_text(html);dump('multi-css-source-report.json',observer)
    check('restored original ordered source remains eligible',issue(bound)['status']=='released_pending_qa')
    reject('source observation drift rejected',lambda:issue(dict(bound,route_graph_after=dict(graph,graph_epoch='8'))))
    reject('missing second source observation rejected',lambda:issue(dict(bound,route_graph_after=None)))
    check('before/after source observation cannot stand in for fresh post-release observation',not p.post_release_graph_matches(cert,bound))
    check('fresh matching graph admitted',p.post_release_graph_matches(cert,dict(bound,route_graph_post_release=graph)))
    check('changed graph rejected',not p.post_release_graph_matches(cert,dict(bound,route_graph_post_release=dict(graph,graph_epoch='8'))))
    check('old unbound certificate keeps original post-release contract',p.post_release_graph_matches(legacy,None))
    dump('browser-parity.json',{'contract':'mad4b.ordered-css.browser-parity.qa.v1','host':host,'pathname':path,'manifest_sha256':key,'pass':True,'widths':p.VIEWS,'results':[{} for _ in p.VIEWS]})
    dump('ordered-native-critical-qa.json',{'contract':'mad4b.public-css.ordered-critical-real-origin-qa.v1','manifest_sha256':key,'host':host,'path':path,'source_css_mode':'original-css-urls','performance_policy_sha256':p.sha((root/'tools/performance-policy.json').read_bytes()),'critical_candidate_sha256':p.sha((job/'ordered-critical-candidate.json').read_bytes()),'public_certificate_issued':False,'fastcgi_purged':False,'pass':True,'viewport_results':[{'width':w,'source':{'fcp':1300,'lcp':2000,'cls':0},'critical':{'fcp':1000,'lcp':2000,'cls':0},'fcp_gain_ms':300,'lcp_reg_ms':0,'pass':True,'layout_pass':True,'unequal_late_lcp':False,'peer_order_confirmation':{'critical_first':True,'pass':True,'layout_pass':True,'unequal_late_lcp':False,'real_css_links_loaded':True,'source':{'fcp':1300,'lcp':2000,'cls':0},'critical':{'fcp':1000,'lcp':2000,'cls':0},'fcp_gain_ms':300,'lcp_reg_ms':0},'failed_css':[],'errors':[],'real_css_links_loaded':True,'stylesheet_count':2} for w in p.VIEWS]})
    qa=json.loads((job/'ordered-native-critical-qa.json').read_text())
    for label,field,value,reported in [
        ('V2 inactive FCP regression rejected','fcp',1551,-251),
        ('V2 absolute CLS rejected','cls',0.11,None),
        ('V2 relative CLS rejected','cls',0.021,None),
        ('V2 forged FCP delta rejected','fcp',1400,300),
        ('V2 forged LCP delta rejected','lcp',2500,0),
        ('V2 nonfinite metric rejected','cls',float('nan'),None),
    ]:
        changed=json.loads(json.dumps(qa))
        row=changed['viewport_results'][-1]
        row['critical'][field]=value
        if field=='fcp':row['fcp_gain_ms']=reported
        if field=='lcp':row['lcp_reg_ms']=reported
        dump('ordered-native-critical-qa.json',changed)
        reject(label,lambda:issue(bound,False))
    for label,mutate in [
        ('V2 stale performance policy rejected',lambda q:q.update(performance_policy_sha256='0'*64)),
        ('V2 missing reverse order rejected',lambda q:q['viewport_results'][0].update(peer_order_confirmation=None)),
        ('V2 fabricated reverse FCP rejected',lambda q:q['viewport_results'][0]['peer_order_confirmation'].update(fcp_gain_ms=999)),
        ('V2 unequal observation window rejected',lambda q:q['viewport_results'][0].update(unequal_late_lcp=True)),
    ]:
        changed=json.loads(json.dumps(qa));mutate(changed)
        dump('ordered-native-critical-qa.json',changed)
        reject(label,lambda:issue(bound,False))
    dump('ordered-native-critical-qa.json',qa)
    certified=issue(bound,False);check('complete five-width isolated QA binds graph',certified['status']=='certified' and certified['evidence']['tested']==5 and certified['route_graph_revision']==cert['route_graph_revision'])
    # All state transitions below use a temporary fixture root, never a live site.
    p.LIVE_ROOTS={str(wp)};p.legacy.SITE_ROOT_HOSTS={str(wp):host};certdir=wp/'mad4b-public-critical-css-v1/certs-v2';certdir.mkdir(parents=True)
    certfile=certdir/(p.sha((host+'|en|'+path+'|static|USD').encode())+'.json')
    reject('foreign host cannot use enrolled fixture root',lambda:p.finalize_post_release(dict(cert,host='wayfatours.com'),job,wp,current_state=bound))
    def reset():certfile.write_text(json.dumps(cert))
    reset();out,_=p.finalize_post_release(cert,job,wp,current_state=dict(bound,route_graph_post_release=graph));check('exact graph and original QA promote same provisional certificate',out=='certified' and json.loads(certfile.read_text())['route_graph_revision']==cert['route_graph_revision'])
    reset();out,_=p.finalize_post_release(cert,job,wp,current_state=bound);check('missing post-release observation reverts exact pending certificate',out=='reverted' and json.loads(certfile.read_text())['status']=='reverted_post_release_qa')
    reset();out,_=p.finalize_post_release(cert,job,wp,current_state=dict(bound,route_graph_post_release=dict(graph,graph_epoch='8')));check('changed post-release observation reverts',out=='reverted')
    # The original source-family reader must accept only current, exact V2 evidence.
    fspec=importlib.util.spec_from_file_location('family',root/'public-source-families.py')
    family=importlib.util.module_from_spec(fspec);fspec.loader.exec_module(family)
    family.ROOTS={'source':(str(wp),host)}
    cat.update(global_generation=4,listing_generation=8,wpml_languages=['en'],default_language='en')
    family_state=dict(bound,enabled_currencies=['USD'],base_currency='USD',wcml_multi_currency=False)
    record={'status':'certified','source_key':family.queue.source_key(cat,route,family_state,False)}
    ledger={'site':'source','routes':{route['route_key']:record}}
    assets=wp/'mad4b-public-critical-css-v1/assets';assets.mkdir()
    for slot in slots:
        if slot['critical_bytes']:
            (assets/slot['critical_file']).write_bytes((job/slot['critical_file']).read_bytes())
    certfile.write_text(json.dumps(certified))
    check('V2-only certificate is discovered without a V1 directory',family.load_certs(wp)[('en',path,'static','USD')]==certified)
    check('V2 exact immutable assets and current policy admitted',family.valid_canary(wp,host,route,family_state,cat,record,certified))
    report=family.build('source',cat,family_state,ledger,wp)
    check('V2 singleton qualifies source family only',report['routes_with_exact_current_certificate']==1 and report['source_canary_qualified_groups']==1)
    bad=dict(certified,evidence=dict(certified['evidence'],performance_policy_sha256='0'*64))
    certfile.write_text(json.dumps(bad))
    check('V2 stale policy never qualifies family',not family.valid_canary(wp,host,route,family_state,cat,record,bad))
    certfile.write_text(json.dumps(certified))
    check('V2 foreign ledger generation rejected',not family.valid_canary(wp,host,route,family_state,cat,dict(record,source_key='0'*64),certified))
    (wp/'css/a.css').write_text('.a{color:green}');reject('actual source byte drift rejected',lambda:issue(bound))
    check('V2 changed source bytes never qualify family',not family.valid_canary(wp,host,route,family_state,cat,record,certified))
print('PASS',len(checks),'ordered publisher route graph regressions')
