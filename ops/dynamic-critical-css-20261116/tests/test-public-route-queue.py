import importlib.util,json,pathlib,sys,tempfile,time
d=pathlib.Path(sys.argv[1])
spec=importlib.util.spec_from_file_location('queue',d/'public-route-queue.py')
q=importlib.util.module_from_spec(spec);spec.loader.exec_module(q)
def row(typ,id,route,lang='en',revision=0):
    import hashlib
    return {'type':typ,'id':id,'path':route,'language':lang,'revision':revision,
       'route_key':hashlib.sha256((lang+'|'+route+'|'+typ+'|'+str(id)).encode()).hexdigest()}
a=row('page',51,'/contact-us/')
b=row('page',52,'/about-us/')
c=row('tours-and-activities',53,'/tours-and-activities/nile-tour/')
cat={'contract':q.CATALOG,'host':'tours.dev.mad4b.com',
     'wpml_languages':['en','es'],'default_language':'en',
     'global_generation':0,'listing_generation':0,'generation':0,
     'routes':[a,b,c,row('page',55,'/es/','es')]}
state={'site_host':'tours.dev.mad4b.com','critical_css':'on','css_epoch':129,'native_breakpoint':767}
ledger={'contract':q.QUEUE,'site':'source','routes':{}}
checks=[]
def ok(name,yes):
    assert yes,name;checks.append(name);print('PASS',name)
ok('trusted WPML catalog',len(q.safe_catalog(cat,'source'))==4)
picked,key=q.choose(cat,state,ledger,1000)
ok('new static page selected before expensive public tours',picked==b)
ledger['routes'][b['route_key']]={'source_key':key,'status':'certified','depends_on_listings':False}
picked,key=q.choose(cat,state,ledger,1001)
ok('certified route skipped without repeated QA',picked is not None and picked!=b)
ledger['routes'][a['route_key']]={'source_key':q.source_key(cat,a,state),'status':'hold','retry_after':2000}
picked,key=q.choose(cat,state,ledger,1001)
ok('failed unchanged page cooling off',picked==c)
ledger['routes'][c['route_key']]={'source_key':key,'status':'unsupported'}
picked,key=q.choose(cat,state,ledger,1002)
ok('commerce route not retested continually after independent hold',picked is None)
cat['routes'][0]=row('page',51,'/contact-us/',revision=2)
picked,key=q.choose(cat,state,ledger,1002)
ok('edited content bypasses failure cooldown immediately',picked['id']==51)
cat['routes'][0]=a
cat['global_generation']=3
picked,key=q.choose(cat,state,ledger,1002)
ok('global Elementor update invalidates prior certificates',picked is not None)
ledger2={'contract':q.QUEUE,'site':'source','routes':{
    b['route_key']:{'source_key':q.source_key(cat,b,state,True),'status':'certified','depends_on_listings':True}}}
cat['listing_generation']=1
picked,key=q.choose(cat,state,ledger2,1004)
ok('listing-dependent page re-enters QA after listing change',
   q.choose(dict(cat,routes=[b]),state,ledger2,1004)[0]['route_key']==b['route_key'])
ledger3={'contract':q.QUEUE,'site':'source','routes':{
    b['route_key']:{'source_key':q.source_key(cat,b,state,False),'status':'certified','depends_on_listings':False}}}
picked,key=q.choose(cat,state,ledger3,1004)
ok('static page not retested on unrelated listing-only change',
   q.choose(dict(cat,routes=[b]),state,ledger3,1004)[0] is None)
with tempfile.TemporaryDirectory() as t:
    path=pathlib.Path(t)/'ledger.json'
    q.atom(path,ledger)
    ok('persistent ledger round-trip',q.read_ledger(path,'source')['routes']==ledger['routes'])
try:q.safe_catalog(cat,'wayfa')
except ValueError:ok('cross-tenant source catalog blocked',True)
else:raise AssertionError()
bad=dict(cat,routes=[row('page',59,'/checkout/')])
try:q.safe_catalog(bad,'source')
except ValueError:ok('checkout path refused before any browser',True)
else:raise AssertionError()
# Persist only a fixed system-generated hold reason, never a browser
# exception or input-controlled reason capable of poisoning private reports.
with tempfile.TemporaryDirectory() as t:
    root=pathlib.Path(t)
    clean=dict(cat,routes=[a])
    clean['global_generation']=0;clean['listing_generation']=0
    cfile=root/'catalog.json';cfile.write_text(json.dumps(clean))
    sfile=root/'site.json';sfile.write_text(json.dumps(state))
    lfile=root/'ledger.json'
    jfile=root/'job.json'
    job={'contract':'mad4b.public-critical-css.job.v1','site':'source','route':a,
         'source_key':q.source_key(clean,a,state),'selected_at':int(time.time())}
    jfile.write_text(json.dumps(job))
    original=sys.argv
    try:
        sys.argv=['queue','record','source',str(cfile),str(sfile),
                  str(lfile),str(jfile),'hold','unstable_css_source']
        q.main()
        persisted=q.read_ledger(lfile,'source')['routes'][a['route_key']]
        ok('unstable JetEngine stylesheet reason persisted with safe HOLD',
           persisted['status']=='hold' and persisted['hold_reason']=='unstable_css_source')
        sys.argv[-1]='unsafe_comment_from_browser'
        try:q.main()
        except ValueError:ok('untrusted arbitrary HOLD explanation rejected',True)
        else:raise AssertionError('untrusted reason accepted')
        after=q.read_ledger(lfile,'source')['routes'][a['route_key']]
        ok('rejected HOLD text never alters previous trusted ledger',after==persisted)
        sys.argv[-1]='source_html_drift'
        q.main()
        classified=q.read_ledger(lfile,'source')['routes'][a['route_key']]
        ok('zero-viewport HTML drift is a bounded fail-closed reason',
           classified['status']=='hold' and classified['hold_reason']=='source_html_drift')
    finally:
        sys.argv=original
# Source-based canary selection is deliberate, never arbitrary route promotion.
fixture=dict(cat,routes=[a,b,c]);fixture['global_generation']=0;fixture['listing_generation']=0
empty={'contract':q.QUEUE,'site':'source','routes':{}}
chosen,key=q.choose(fixture,state,empty,3000,preferred=c['route_key'])
ok('source owner selects one exact live tour exemplar',chosen==c and isinstance(key,str))
empty['routes'][c['route_key']]={'source_key':key,'status':'hold','retry_after':5000}
chosen,key=q.choose(fixture,state,empty,3000,preferred=c['route_key'])
ok('source canary cannot bypass a HOLD cooldown',chosen is None and key is None)
chosen,key=q.choose(fixture,state,empty,5001,preferred=c['route_key'])
ok('cooldown completion admits source canary again',chosen==c)
empty['routes'][c['route_key']]={'source_key':key,'status':'certified'}
ok('already certified source exemplar never reruns',q.choose(fixture,state,empty,5002,preferred=c['route_key'])[0] is None)
for wrong in ['../private', 'a'*64]:
 try:q.choose(fixture,state,empty,5002,preferred=wrong)
 except ValueError:ok('untrusted or missing source route rejected',True)
 else:raise AssertionError('forged source selector accepted')
print('PASS',len(checks),'/',len(checks),'incremental route scheduler invariants')

for bad in ('/%63heckout/','/en/%77p-admin/','/EN/CART/','/en/%2e%2e/private/',
            '/en/a%2fb/','/en/%255c/','/en/%00/','/en/%3fquery/',
            '/en/%23fragment/','/en/%xx/','/en/%ff/','/booking/','/reserve/'):
    try:q.safe_catalog(dict(cat,routes=[row('page',1,bad)]),'source')
    except ValueError:ok('unsafe encoded or private route rejected '+bad,True)
    else:raise AssertionError(bad)
ok('valid percent encoded Arabic slug retained',q.safe_public_path('/ar/%D8%B1%D8%AD%D9%84%D8%A7%D8%AA/'))
ok('valid percent encoded accented slug retained',q.safe_public_path('/es/caf%C3%A9/'))
ok('valid public tour retained',q.safe_public_path('/tours-and-activities/nile-tour/'))
try:q.safe_catalog(dict(cat,routes=[row('page',True,'/public/')]),'source')
except ValueError:ok('boolean object identity denied',True)
else:raise AssertionError('boolean object identity')
print(f'PASS {len(checks)}/{len(checks)} route scheduler and path identity invariants')
