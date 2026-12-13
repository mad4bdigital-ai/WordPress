import hashlib,importlib.util,json,os,pathlib,socket,stat,tempfile,threading,sys
dir=pathlib.Path(sys.argv[1])
spec=importlib.util.spec_from_file_location("cache",dir/"public-route-cache-release.py")
m=importlib.util.module_from_spec(spec);spec.loader.exec_module(m)
h=lambda b:hashlib.sha256(b).hexdigest()
checks=[]
def ok(label,cond):
 assert cond,label;checks.append(label);print("PASS",label)
with tempfile.TemporaryDirectory() as base:
 root=pathlib.Path(base)/"wp-content"
 (root/"litespeed/css").mkdir(parents=True)
 (root/"mu-plugins").mkdir()
 (root/"mu-plugins/422-mad4b-public-critical-css-runtime.php").write_bytes(b'<?php // measured runtime')
 (root/"mad4b-public-critical-css-v1/certs").mkdir(parents=True)
 (root/"mad4b-public-critical-css-v1/assets").mkdir(parents=True)
 (root/".mad4b-purge").mkdir(parents=True)
 m.ROOTS["source"]=(str(root),"tours.dev.mad4b.com")
 route={"type":"page","id":93,"path":"/about-us/","language":"en","revision":17,
   "route_key":"a"*64}
 catalog={"contract":m.queue.CATALOG,"host":"tours.dev.mad4b.com",
 "wpml_languages":["en","es"],"default_language":"en","routes":[route]}
 state={"currency":"EUR","market_country":"static","css_epoch":129,
         "runtime_sha":h((root/"mu-plugins/422-mad4b-public-critical-css-runtime.php").read_bytes())}
 ok("fresh certified page preflight requires only authenticated exact route",
   m.validate("source",root,catalog,route,"before_capture")=="/about-us/")
 try:m.validate("source",root,catalog,dict(route,path="/checkout/"),"before_capture")
 except ValueError:ok("checkout cannot version public cache",True)
 else:raise AssertionError
 try:m.validate("wayfa",root,catalog,route,"before_capture")
 except ValueError:ok("cross-company cache path denied",True)
 else:raise AssertionError
 css=b"a{font-size:14px}"*1000;critical=b"a{font-size:12px}"*1100
 cssfile="b"*32+".css";criticalfile=h(critical)+".css"
 (root/"litespeed/css"/cssfile).write_bytes(css)
 (root/"mad4b-public-critical-css-v1/assets"/criticalfile).write_bytes(critical)
 cert={"contract":"mad4b.public-critical-css.route-certificate.v1",
 "status":"certified","host":"tours.dev.mad4b.com",
 "path":"/about-us/","language":"en","type":"page","object_id":93,
 "market_country":"static","currency":"EUR","css_epoch":129,
 "runtime_sha":state["runtime_sha"],
 "critical_cap_px":767,"evidence":{"decision":"passed_evidence"},
 "dependencies":{"route_generation":17},
 "css_file":cssfile,"critical_file":criticalfile,
 "css_sha":h(css),"critical_sha":h(critical)}
 key=h(b"tours.dev.mad4b.com|en|/about-us/|static|EUR")
 file=root/"mad4b-public-critical-css-v1/certs"/(key+".json")
 try:m.validate("source",root,catalog,route,"after_promotion",state)
 except ValueError:ok("route without actual published certificate held",True)
 else:raise AssertionError
 file.write_text(json.dumps(cert))
 ok("published exact CSS source and market allows only its own cache key",
  m.validate("source",root,catalog,route,"after_promotion",state)=="/about-us/")
 try:m.validate("source",root,catalog,route,"after_promotion",dict(state,runtime_sha="f"*64))
 except ValueError:ok("old PHP runtime cannot inherit current CSS certificate",True)
 else:raise AssertionError
 try:m.validate("source",root,catalog,route,"after_promotion",dict(state,currency="USD"))
 except ValueError:ok("cross-currency cache release denied",True)
 else:raise AssertionError
 changed=dict(route,revision=18);cat=dict(catalog,routes=[changed])
 try:m.validate("source",root,cat,changed,"after_promotion",state)
 except ValueError:ok("stale route generation cannot trigger promotion release",True)
 else:raise AssertionError
 (root/"mad4b-public-critical-css-v1/assets"/criticalfile).write_bytes(b"tampered")
 try:m.validate("source",root,catalog,route,"after_promotion",state)
 except ValueError:ok("tampered critical stylesheet cannot version cache",True)
 else:raise AssertionError
 (root/"mad4b-public-critical-css-v1/assets"/criticalfile).write_bytes(critical)
 for typ,id,path in [
  ('tour-types',625,'/tour-types/combined-tours/'),
  ('archive:tours-and-activities',0,'/tours-and-activities/')]:
  typed=dict(route,type=typ,id=id,path=path,revision=0)
  typedcat=dict(catalog,routes=[typed])
  ok('typed '+typ+' accepts exact WPML source before capture',
     m.validate('source',root,typedcat,typed,'before_capture')==path)
  market_state=dict(state,market_country='DE')
  typedcert=dict(cert,type=typ,object_id=id,path=path,market_country='DE',
                 dependencies=dict(cert['dependencies'],route_generation=0))
  typedkey=h(('tours.dev.mad4b.com|en|'+path+'|DE|EUR').encode())
  typedfile=root/'mad4b-public-critical-css-v1/certs'/(typedkey+'.json')
  typedfile.write_text(json.dumps(typedcert))
  ok('typed '+typ+' requires exact certified route, market, CSS and revision',
     m.validate('source',root,typedcat,typed,'after_promotion',market_state)==path)
 graph={'contract':'mad4b.page-dependency.route-revision.v1','state':'observed','site_host':'tours.dev.mad4b.com','environment':'staging','site_uuid':'12345678-1234-4321-8123-123456789abc','path':route['path'],'language':'en','device':'mobile','global_css_epoch':129,'graph_epoch':'7','edge_digest':'a'*64,'qualification_revision':'d'*64,'requires_global_epoch':True,'selective_reuse_authorized':False}
 bound=dict(state,site_host='tours.dev.mad4b.com',environment='staging',route_graph_before=graph,route_graph_after=graph)
 binding=m.publisher.route_graph_binding(bound,route)
 file.write_text(json.dumps(dict(cert,route_graph_revision=binding)))
 fresh=dict(bound,route_graph_post_release=graph)
 ok('fresh exact graph permits bound certificate release',m.validate('source',root,catalog,route,'after_promotion',fresh)==route['path'])
 for label,bad in [('missing post-release observation',bound),('changed post-release observation',dict(fresh,route_graph_post_release=dict(graph,graph_epoch='8'))),('missing original proof',state),('changed original pair',dict(fresh,route_graph_after=dict(graph,graph_epoch='8')))]:
  try:m.validate('source',root,catalog,route,'after_promotion',bad)
  except ValueError:ok(label+' rejects cache release',True)
  else:raise AssertionError(label)
 file.write_text(json.dumps(cert))
 try:m.validate('source',root,catalog,route,'after_promotion',fresh)
 except ValueError:ok('unbound certificate cannot inherit graph release proof',True)
 else:raise AssertionError
 ok('legacy certificate retains original exact release checks',m.validate('source',root,catalog,route,'after_promotion',state)==route['path'])
 native=root/"plugins/mad4b-platform/modules/critical-css/422-mad4b-public-critical-css-runtime.php"
 native.parent.mkdir(parents=True);native.write_bytes(b'<?php // native owner runtime')
 native_state=dict(state,runtime_sha=h(native.read_bytes()))
 file.write_text(json.dumps(dict(cert,runtime_sha=native_state['runtime_sha'])))
 ok('observed native runtime accepts exact native certificate',
     m.validate('source',root,catalog,route,'after_promotion',native_state,runtime_file=native)==route['path'])
 try:m.validate('source',root,catalog,route,'after_promotion',native_state)
 except ValueError:ok('inactive legacy file cannot substitute native certificate',True)
 else:raise AssertionError
 file.write_text(json.dumps(cert))
 endpoint=root/".mad4b-purge/origin.sock"
 requests=[]
 ready=threading.Event()
 def server():
  with socket.socket(socket.AF_UNIX,socket.SOCK_STREAM) as listener:
   listener.bind(str(endpoint));listener.listen(1);ready.set()
   conn,_=listener.accept()
   with conn:
    line=conn.makefile("rb").readline()
    requests.append(json.loads(line))
    conn.sendall(b'{"status":"ok","paths":1,"versioned":1}\n')
 thread=threading.Thread(target=server,daemon=True)
 thread.start();ready.wait(5)
 receipt=m.rotate(root,"/about-us/")
 thread.join(5)
 ok("native per-path generation socket acknowledges exactly one URL",
    requests==[["/about-us/"]] and receipt["versioned"]==1)
 print(f"PASS {len(checks)}/{len(checks)} per-route safe FastCGI refresh invariants")

# Provider choice is sourced from the native owner, not site names or sockets.
from unittest.mock import patch
from copy import deepcopy
host='fixture.invalid';path='/public/'
provider='native_litespeed_web'
row={'url':'https://'+host+path,'revision':'a'*24,'reason':'page_dependency_origin','delivery_state':'READY','renderer_expected_revision':None}
def status(selected=provider,**kw):
 return {'selected':selected,'available':{'path_generation':True,provider:True},**kw}
fresh={'status':200,'litespeed':'miss','age':'0','cf_cache':'dynamic','content_type':'text/html',
       'content_revision':row['revision'],'body_sha256':'c'*64}
def exercise(responses,observations,checkpoint=None):
 calls=[];reads=[];saved=[];observed_revision=[None]
 def call(php,h,p,action,*expected):
  assert (php,h,p)==('fixture-php',host,path)
  calls.append(action)
  if action=='queue':
   assert expected==(observed_revision[0],row['revision'])
   assert saved and saved[0]['accepted'] is False
  else:assert not expected
  response=deepcopy(responses.pop(0))
  if action=='status':observed_revision[0]=(response.get('route') or {}).get('revision')
  return response
 def observe(h,p):
  assert (h,p)==(host,path)
  reads.append('public')
  return observations.pop(0)
 def trigger(h,p):
  assert (h,p)==(host,path)
  reads.append('delivery')
  assert not saved or saved[-1]['accepted'] is True
  return {}
 with patch.object(m.secrets,'token_hex',return_value=row['revision']), patch.object(m,'rotate',return_value={'status':'ok','paths':1,'versioned':1}) as rotate:
  try: result=m.release(pathlib.Path('/unused'),host,path,'fixture-php',call,observe,trigger,checkpoint,saved.append)
  except ValueError as e:result=str(e)
  return result,calls,reads,rotate.call_count
delivered=dict(row,delivery_state='HOOK_RETURNED')
def sequence():
 return [status(),status(queued=True,route=row),status(route=delivered),status(route=delivered)]
out,calls,reads,rotations=exercise(sequence(),[fresh])
ok('explicit LiteSpeed with both providers present never touches FastCGI',rotations==0 and out['provider']==provider)
ok('exact revision and public miss required after native hook',calls==['status','queue','status','status'] and reads==['delivery','public'] and out['revision']==row['revision'] and out['origin_miss_observed'])
ok('exact public content revision and body fingerprint observed',out['content_revision_verified'] is True and out['http_observation']['body_sha256']==fresh['body_sha256'])
ok('revision and miss do not certify CSS or semantic content freshness',out['fresh_response_verified'] is False and out['certificate_verified'] is False)
out,calls,reads,rotations=exercise([status('path_generation')],[])
ok('native FastCGI selection routes to existing socket only',rotations==1 and calls==['status'] and not reads and out['provider']=='path_generation')
out,calls,reads,rotations=exercise([status('unavailable')],[])
ok('unavailable explicit selection never falls back',out=='selected-origin-provider-unavailable' and rotations==0)
out,calls,reads,rotations=exercise([status(route=row),status(route=delivered),status(route=delivered)],[fresh])
ok('unowned READY intent cannot be adopted by a new phase',out=='native-litespeed-unowned-active-intent' and calls==['status'] and not reads)
out,calls,reads,rotations=exercise([status(),status(queued=False,intent_state='REVISION_CONFLICT')],[])
ok('competing new intent is not silently adopted',out=='native-litespeed-concurrent-enqueue-conflict' and calls==['status','queue'] and not reads)
previous=dict(delivered,revision='b'*24)
out,calls,reads,rotations=exercise([status(route=previous),status(queued=True,route=dict(row,renderer_expected_revision='b'*24)),status(route=dict(delivered,renderer_expected_revision='b'*24)),status(route=dict(delivered,renderer_expected_revision='b'*24))],[fresh])
ok('new phase passes the exact previously observed revision into native CAS',out['content_revision_verified'] and calls==['status','queue','status','status'])
out,calls,reads,rotations=exercise([status(route=delivered),status(queued=True,route=row)],[])
ok('same revision cannot be represented as a new committed phase',out=='native-litespeed-intent-not-confirmed' and not reads)

out,calls,reads,rotations=exercise([status(route=dict(row,reason='content_change'))],[])
ok('foreign active intent is not claimed',out=='native-litespeed-unowned-active-intent' and calls==['status'] and not reads)
out,calls,reads,rotations=exercise([status(route=dict(row,delivery_state='UNCERTAIN'))],[])
ok('uncertain intent never replays provider hook',out=='native-litespeed-unowned-active-intent' and calls==['status'] and not reads)
out,calls,reads,rotations=exercise([status(route=dict(row,delivery_state='ENTERED')),status(route=delivered),status(route=delivered)],[fresh],{'revision':row['revision'],'expected':None,'accepted':False})
ok('ENTERED intent resumes by readback only',calls==['status','status','status'] and reads==['public'] and out['content_revision_verified'])
out,calls,reads,rotations=exercise([status(route=delivered),status(route=delivered),status(route=delivered)],[fresh],row['revision'])
ok('checkpoint resumes HOOK_RETURNED without replay',calls==['status','status','status'] and reads==['public'] and out['content_revision_verified'])
out,calls,reads,rotations=exercise([status(route=dict(delivered,revision='b'*24))],[],row['revision'])
ok('checkpoint cannot adopt a different revision',out=='native-litespeed-resume-revision-drift' and not reads and calls==['status'])
out,calls,reads,rotations=exercise([status('path_generation')],[],row['revision'])
ok('resume cannot silently switch provider',out=='native-litespeed-provider-changed-during-resume' and not rotations)
for label,bad in [('still queued',row),('unknown delivery',dict(delivered,delivery_state='UNCERTAIN')),('changed revision',dict(delivered,revision='b'*24)),('foreign URL',dict(delivered,url='https://other.invalid/public/'))]:
 out,calls,reads,rotations=exercise([status(),status(queued=True,route=row),status(route=bad)],[])
 ok(label+' cannot qualify native web delivery',out=='native-litespeed-web-delivery-unconfirmed' and calls.count('queue')==1 and reads==['delivery'])
for label,bad in [('cache hit',dict(fresh,litespeed='hit')),('stale age',dict(fresh,age='2')),('CDN hit',dict(fresh,cf_cache='hit')),('redirect',dict(fresh,status=301)),('non HTML',dict(fresh,content_type='application/json')),('stale content revision',dict(fresh,content_revision='b'*24)),('missing content revision',dict(fresh,content_revision='')),('missing body evidence',dict(fresh,body_sha256=''))]:
 out,calls,reads,rotations=exercise(sequence(),[bad])
 ok(label+' cannot qualify public readback',out=='native-litespeed-fresh-response-unconfirmed')
seq=sequence();seq[-1]=status(route=dict(delivered,revision='b'*24))
out,calls,reads,rotations=exercise(seq,[fresh])
ok('concurrent native revision drift holds release',out=='native-litespeed-release-revision-drift')
# Simulate the actual lost-response boundary using a persisted checkpoint.
with tempfile.TemporaryDirectory() as temp:
 receipt=pathlib.Path(temp)/'crash.json'
 identity={'site':'fixture','path':path,'mode':'before_capture'}
 for committed in (False,True):
  receipt=pathlib.Path(temp)/('committed.json' if committed else 'uncommitted.json')
  current=[None];calls=[];triggers=[]
  def native(php,h,p,action,*args):
   calls.append(action)
   if action=='status':return status(route=deepcopy(current[0]))
   expected,revision=args
   prior,_=m.intent_checkpoint(receipt,identity)
   assert prior=={'revision':revision,'expected':expected,'accepted':False}
   if calls.count('queue')==1:
    if committed:current[0]=dict(row,revision=revision,renderer_expected_revision=expected,delivery_state='HOOK_RETURNED')
    raise TimeoutError('lost response')
   current[0]=dict(row,revision=revision,renderer_expected_revision=expected)
   return status(queued=True,route=deepcopy(current[0]))
  def trigger(h,p):
   triggers.append(p);current[0]['delivery_state']='HOOK_RETURNED'
  def observe(h,p):return dict(fresh,content_revision=current[0]['revision'])
  prior,save=m.intent_checkpoint(receipt,identity)
  try:m.release(pathlib.Path(temp),host,path,'fixture-php',native,observe,trigger,prior,save)
  except TimeoutError:pass
  else:raise AssertionError('lost response not simulated')
  prior,save=m.intent_checkpoint(receipt,identity);revision=prior['revision']
  result=m.release(pathlib.Path(temp),host,path,'fixture-php',native,observe,trigger,prior,save)
  ok(('post-commit lost response recovers without enqueue' if committed else 'pre-commit lost response retries same revision'),
     result['revision']==revision and calls.count('queue')==(1 if committed else 2)
     and len(triggers)==(0 if committed else 1))
  accepted,_=m.intent_checkpoint(receipt,identity)
  ok('accepted operation remains durable after recovery',accepted==dict(prior,accepted=True))
  current[0]=None
  try:m.release(pathlib.Path(temp),host,path,'fixture-php',native,observe,trigger,accepted,save)
  except ValueError as e:ok('missing accepted revision never recreated',str(e)=='native-litespeed-resume-revision-drift')
  else:raise AssertionError('missing accepted revision recreated')
with tempfile.TemporaryDirectory() as temp:
 receipt=pathlib.Path(temp)/'receipt.json'
 identity={'site':'fixture','path':path}
 prior,save=m.intent_checkpoint(receipt,identity)
 ok('first operation has no checkpoint',prior is None)
 prepared={'revision':row['revision'],'expected':None,'accepted':False}
 save(prepared)
 prior,_=m.intent_checkpoint(receipt,identity)
 ok('checkpoint persists exact revision with private permissions',prior==prepared and stat.S_IMODE(pathlib.Path(str(receipt)+'.intent.json').stat().st_mode)==0o600)
 try:m.intent_checkpoint(receipt,dict(identity,path='/other/'))
 except ValueError:ok('checkpoint scope mismatch denied',True)
 else:raise AssertionError('checkpoint scope mismatch')
 print(f"PASS {len(checks)}/{len(checks)} route and provider release invariants")

with tempfile.TemporaryDirectory() as temp:
 root=pathlib.Path(temp)/'wp-content';root.mkdir()
 m.SITE_CONFIG={'fixture':('fixture.invalid','php-fixture',root,'staging')}
 m.ROOTS={'fixture':(str(root),'fixture.invalid')}
 ok('registered PHP runtime bound to site root',m.bound_runtime('fixture',root,'php-fixture')=='php-fixture')
 for label,args in [('foreign PHP runtime',('fixture',root,'php-other')),('foreign root',('fixture',root.parent,'php-fixture')),('unknown site',('other',root,'php-fixture'))]:
  try:m.bound_runtime(*args)
  except ValueError:ok(label+' rejected before execution',True)
  else:raise AssertionError(label)
 m.ROOTS['fixture']=(str(root),'foreign.invalid')
 try:m.bound_runtime('fixture',root,'php-fixture')
 except ValueError:ok('root and host registry drift rejected',True)
 else:raise AssertionError('registry drift')
 m.ROOTS['fixture']=(str(root),'fixture.invalid')
 root.rmdir();root.symlink_to(root.parent)
 try:m.bound_runtime('fixture',root,'php-fixture')
 except ValueError:ok('symbolic WordPress root rejected',True)
 else:raise AssertionError('symbolic root')
print(f'PASS {len(checks)}/{len(checks)} route release and runtime binding invariants')
