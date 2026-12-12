#!/usr/bin/env python3
"""Publisher refuses any uncertified locale even when its sibling passed."""
import hashlib,json,os,pathlib,subprocess,sys,tempfile
d=pathlib.Path(sys.argv[1]);pub=d/'tools/publish.py'
h=lambda x:hashlib.sha256(x).hexdigest()
with tempfile.TemporaryDirectory() as t:
 root=pathlib.Path(t)/'wp-content';out=pathlib.Path(t)/'reports'
 for p in [root/'mu-plugins',root/'litespeed/css',root/'mad4b-critical-css-v1',out]:p.mkdir(parents=True)
 consumer=root/'mu-plugins/415-mad4b-critical-css-orchestrator.php'
 repo=d.resolve().parents[1]
 source='wp-content/mu-plugins/415-mad4b-critical-css-orchestrator.php'
 original=subprocess.check_output(['git','show','6c9832e9a95c8b6fd8751a2eabf70e23616f4567:'+source],cwd=repo)
 current=subprocess.check_output(['git','show','f20489c1d51908ef6bd1abc9f834cd82e4579097:'+source],cwd=repo)
 assert h(original)=='75e305345f46af0ec4dbed36f40def63626108de85f938238853b27674c11794'
 assert h(current)=='9e53aec2c3e4ae61c695401db944ef33b18b031dc5f5b8be928be923460edf0a'
 consumer.write_bytes(original)
 manifest={'version':2,'contract':'mad4b.mobile-critical-css.v2','site':'tours.dev.mad4b.com','entries':{}}
 (root/'mad4b-critical-css-v1/manifest.json').write_text(json.dumps(manifest))
 rows=[]
 for lang in ['en','es']:
  source=(lang*11000).encode()
  crit=(lang*8500).encode()
  sourcefile=h(('bundle'+lang).encode())[:32]+'.css'
  criticalfile=h(crit)+'.css'
  (root/'litespeed/css'/sourcefile).write_bytes(source)
  (out/criticalfile).write_bytes(crit)
  rows.append({'lang':lang,'route':'/' if lang=='en' else '/es/',
    'device':'mobile','widths':[320,390,414,768],
    'css_file':sourcefile,'source_sha':h(source),'source_bytes':len(source),
    'critical_file':criticalfile,'critical_sha':h(crit),'critical_bytes':len(crit),
    'page_id':123 if lang=='en' else 124,'dom_sha':h(lang.encode())})
 cand={'contract':'mad4b.mobile-critical.candidates.v1','host':'tours.dev.mad4b.com','candidates':rows,'errors':[]}
 qa={'contract':'mad4b.mobile-critical.qa.v1','tested':10,'results':[],
     'gates':{lang:{'decision':'passed_evidence' if lang=='en' else 'hold',
                     'widths':[320,390,414,767,768], 'adaptiveMaxWidth':0,
                     'cssPriority':'high','fullCssPreload':True,
                     'hero900':False,'deferCity':False,
                     'testedAt':'2026-11-17T00:00:00Z',
                     'minimumFcpGainMs':200,'worstLcpRegMs':100,'worstCls':0.01}
               for lang in ['en','es']}}
 admission={'contract':'mad4b.mobile-critical.locale-admission.v1','site':'source',
            'accepted':['en'],'held':[{'locale':'es'}]}
 def dump(name,value):(out/name).write_text(json.dumps(value))
 dump('candidates.json',cand);dump('verification.json',qa)
 dump('admitted-candidates.json',{**cand,'candidates':[rows[0]]})
 dump('locale-admission.json',admission)
 env={**os.environ,'MAD4B_WP_CONTENT':str(root),'MAD4B_OUTPUT':str(out),
      'MAD4B_TARGET_HOST':'tours.dev.mad4b.com','MAD4B_CSS_EPOCH':'129',
      'MAD4B_DRY_RUN':'1','MAD4B_CSS_NATIVE_V1_COMPAT':'0',
      'MAD4B_CSS_ADMITTED_CANDIDATES':'admitted-candidates.json'}
 env['MAD4B_CSS_ADAPTIVE_CONSUMER_SHA256']=h(original)
 state={'site_host':'tours.dev.mad4b.com','environment':'staging','css_epoch':129,'home_consumer_sha':h(original)}
 dump('site.json',state);dump('site-after.json',state)
 cases=[]
 def check(label,should_pass):
  r=subprocess.run([sys.executable,str(pub)],env=env,capture_output=True,text=True,timeout=10)
  if should_pass:
   assert r.returncode==0,(label,r.stdout,r.stderr)
   stat=json.loads(r.stdout)
   assert [x['language'] for x in stat['promoted']]==['en'] and not stat['holds'],stat
  else:assert r.returncode!=0,(label,r.stdout,r.stderr)
  cases.append(label);print('PASS',label)
 check('only fully passing language is promoted',True)
 # Scope rejection is mandatory even with an otherwise valid locale subset.
 for label, candidate_change, qa_change in [
  ('planned candidate cannot enter legacy publication', {'viewport_plan':{}}, {}),
  ('nonpublishable candidate cannot enter legacy publication', {'publish_eligible':False}, {}),
  ('planned QA cannot enter legacy publication', {}, {'contract':'mad4b.mobile-critical.qa.planned.v1'}),
  ('desktop evidence cannot enter mobile publication', {'device':'desktop'}, {}),
  ('nonpublishable QA cannot enter legacy publication', {}, {'publish_eligible':False}),
 ]:
  dump('candidates.json',{**cand,**candidate_change});dump('verification.json',{**qa,**qa_change})
  result=subprocess.run([sys.executable,'-O',str(pub)],env=env,capture_output=True,text=True,timeout=10)
  assert result.returncode!=0 and 'CCSS_NONPUBLISHABLE_EVIDENCE_SCOPE' in result.stderr,(label,result.stderr)
  cases.append(label);print('PASS',label)
 dump('candidates.json',cand);dump('verification.json',qa)
 dump('admitted-candidates.json',{**cand,'candidates':[rows[0],rows[1]]})
 check('uncertified sibling cannot ride on passing QA',False)
 dump('admitted-candidates.json',{**cand,'candidates':[dict(rows[0],critical_sha=h(b'fake'))]})
 check('candidate content SHA tamper rejected',False)
 dump('admitted-candidates.json',{**cand,'candidates':[rows[0]]})
 dump('locale-admission.json',{**admission,'accepted':['es']})
 check('admission locale tamper rejected',False)
 dump('locale-admission.json',admission)
 env['MAD4B_CSS_ADMITTED_CANDIDATES']='../../arbitrary-file.json'
 check('path traversal refused by exact admission filename',False)
 env['MAD4B_CSS_ADMITTED_CANDIDATES']='admitted-candidates.json'
 env['MAD4B_CSS_NATIVE_V1_COMPAT']='1'
 check('legacy native v1 cannot use adaptive subset publication',False)
 env['MAD4B_CSS_NATIVE_V1_COMPAT']='0'
 env['MAD4B_CSS_ADMITTED_CANDIDATES']='admitted-candidates.json'
 (out/'admitted-candidates.json').write_text(json.dumps({**cand,'candidates':[rows[0]]}))
 graph={'contract':'mad4b.page-dependency.route-revision.v1','state':'observed',
        'site_host':'tours.dev.mad4b.com','site_uuid':'12345678-1234-4321-8123-123456789abc',
        'environment':'staging','path':'/','language':'en','device':'mobile',
        'global_css_epoch':129,'graph_epoch':'7','qualification_revision':'c'*64,
        'edge_digest':'d'*64,'requires_global_epoch':True,'selective_reuse_authorized':False}
 state={**state,'home_route_graph':{'en':graph}}
 dump('site.json',state);dump('site-after.json',state)
 check('graph-bound publication requires capable installed consumer',False)
 consumer.write_bytes(current)
 check('new consumer cannot inherit old pin',False)
 env['MAD4B_CSS_ADAPTIVE_CONSUMER_SHA256']=h(current)
 check('new consumer cannot inherit old loaded runtime observations',False)
 state={**state,'home_consumer_sha':h(current)}
 dump('site.json',state);dump('site-after.json',state)
 consumer.write_bytes(current+b'\n')
 check('modified source consumer is rejected',False)
 consumer.write_bytes(current)
 dump('site-after.json',{**state,'home_consumer_sha':h(original)})
 check('loaded consumer drift during QA prevents promotion',False)
 dump('site-after.json',state)
 check('exact before and after graph admitted',True)
 dump('site-after.json',{**state,'home_route_graph':{'en':dict(graph,graph_epoch='8')}})
 check('changed home graph prevents promotion',False)
 dump('site-after.json',{**state,'home_route_graph':{}})
 check('disappeared home graph prevents promotion',False)
 dump('site-after.json',state)
 env['MAD4B_DRY_RUN']='0'
 target=root/'mad4b-critical-css-v1/manifest.json'
 preimage=target.read_bytes()
 concurrent=json.dumps({**manifest,'other_publisher':True}).encode()
 driver="""import fcntl, pathlib, runpy, sys, os
os.getloadavg=lambda: (0,0,0)
original=fcntl.flock
def competing_publish(fd, operation):
    original(fd, operation)
    pathlib.Path(sys.argv[2]).write_bytes(bytes.fromhex(sys.argv[3]))
fcntl.flock=competing_publish
runpy.run_path(sys.argv[1],run_name='__main__')
"""
 result=subprocess.run([sys.executable,'-c',driver,str(pub),str(target),concurrent.hex()],
  env=env,capture_output=True,text=True,timeout=10)
 assert result.returncode!=0 and 'CONCURRENT_MANIFEST_CHANGE' in result.stderr,result
 assert target.read_bytes()==concurrent
 assert not (root/'litespeed/.mad4b-asset-retention').exists()
 cases.append('concurrent manifest')
 print('PASS stale generation preserves the newer manifest and writes no assets')
 target.write_bytes(preimage)
 driver="import os,runpy,sys; os.getloadavg=lambda:(0,0,0); runpy.run_path(sys.argv[1],run_name='__main__')"
 result=subprocess.run([sys.executable,'-c',driver,str(pub)],
  env=env,capture_output=True,text=True,timeout=10)
 assert result.returncode==0,(result.stdout,result.stderr)
 source=rows[0]
 entry=json.loads(target.read_text())['entries'][source['source_sha']]
 assert entry['variants']['/|en|mobile']['critical_sha']==source['critical_sha']
 assert entry['variants']['/|en|mobile']['route_graph_revision']['qualification_revision']=='c'*64
 retained=root/'litespeed/.mad4b-asset-retention/css'/source['css_file']
 assert h(retained.read_bytes())==source['source_sha'] and retained.stat().st_mode&0o777==0o644
 assert h((target.parent/source['critical_file']).read_bytes())==source['critical_sha']
 assert (out/'manifest-before-promotion.json').read_bytes()==preimage
 cases.append('retained full stylesheet')
 print('PASS matching native and critical assets are retained before manifest commit')
 print('PASS %d/%d publisher source and QA admission constraints'%(len(cases),len(cases)))
