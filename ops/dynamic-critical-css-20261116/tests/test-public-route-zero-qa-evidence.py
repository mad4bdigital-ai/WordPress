"""Regressions: no silent success or context leak when public QA is held."""
import hashlib, json, os, pathlib, subprocess, sys, tempfile
D=pathlib.Path(sys.argv[1])
COUNT=0
HOST='example.test'
CSS='a'*32+'.css'
MOCK="""const fs=require('fs');module.exports={chromium:{launch:async()=>({newContext:async()=>({newPage:async()=>({goto:async()=>({status:()=>200,text:async()=>process.env.MOCK_HTML,headers:()=>({'x-mad4b-public-ccss-currency':'USD','x-mad4b-public-ccss-market':'base'})})}),close:async()=>fs.appendFileSync(process.env.MOCK_CLOSED,'closed\\n')}),close:async()=>{}})}};"""
for reason,html,currency in [('source_html_drift','<html>old stylesheet</html>','USD'),('country_or_currency_context_drift','<html>/stable.css</html>','EUR')]:
 with tempfile.TemporaryDirectory() as td:
  p=pathlib.Path(td);mods=p/'playwright';mods.mkdir();(mods/'index.js').write_text(MOCK)
  css=b'.main{color:red}\n'*1300
  digest=hashlib.sha256(css).hexdigest()
  critical=digest+'.css'
  (p/CSS).write_bytes(css)
  (p/critical).write_bytes(css)
  candidate={'lang':'en','route':'/article/','device':'mobile','page_id':1,
             'widths':[320,390,414,768],'css_file':CSS,'resolved_currency':currency,'resolved_market':'base',
             'source_sha':digest,'source_bytes':len(css),'dom_sha':'d'*64,
             'critical_file':critical,'critical_sha':digest,'critical_bytes':len(css),'stats':{'failed':0}}
  (p/'candidates.json').write_text(json.dumps({'contract':'mad4b.mobile-critical.candidates.v1',
      'device':'mobile','host':HOST,'errors':[],'candidates':[candidate]}))
  subprocess.run(['node',str(D/'tools/candidate-qualification.js'),td,HOST,td],check=True,capture_output=True)
  qualified=(p/'qualification.json').read_bytes()
  env={**os.environ,'NODE_PATH':str(p),'MAD4B_OUTPUT':str(p),'MAD4B_QA_LANGS':'en','MAD4B_SOURCE_SITE':'https://example.test','MOCK_HTML':html,'MOCK_CLOSED':str(p/'closed.log')}
  output=p
  original=p/'verification.json'
  if reason=='source_html_drift':
   output=p/'next-attempt'
   output.mkdir()
   original.write_text('prior QA attempt')
   env.update(MAD4B_QUALIFIED_DIR=str(p),MAD4B_OUTPUT=str(output),MAD4B_QA_DIAGNOSTIC='1')
  proc=subprocess.run(['node',str(D/'tools/verify.js')],env=env,capture_output=True,text=True,timeout=12)
  assert proc.returncode==0,(reason,proc.stdout,proc.stderr)
  if output!=p:
   assert original.read_text()=='prior QA attempt'
  proof=json.loads((output/'verification.json').read_text())
  assert proof['tested']==0 and proof['results']==[],proof
  if output!=p:
   assert proof['contract']=='mad4b.ccss.qa-diagnostic.v1' and proof['publish_eligible'] is False
  else:
   assert proof['contract']=='mad4b.mobile-critical.qa.v1'
  qualification_sha=hashlib.sha256(qualified).hexdigest()
  assert proof['qualification_sha256']==qualification_sha
  assert proof['gates']['en']=={'decision':'hold','reason':reason,'qualification_sha256':qualification_sha},proof
  assert (p/'qualification.json').read_bytes()==qualified
  assert (p/'closed.log').read_text().count('closed')==1,'Browser context leak on held QA'
  COUNT+=1;print('PASS',reason,'zero-width proof preserved and browser context closed')
print(f'PASS {COUNT}/{COUNT} held-QA evidence regression')
