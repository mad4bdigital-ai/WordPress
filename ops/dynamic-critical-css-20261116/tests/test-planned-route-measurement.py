import copy,hashlib,importlib.util,json,tempfile
from pathlib import Path
spec=importlib.util.spec_from_file_location('runner',Path(__file__).resolve().parents[1]/'run-public-route.py')
m=importlib.util.module_from_spec(spec);spec.loader.exec_module(m)
def plan(n=680,c=599):
 w=sorted({320,390,414,c,c+1,n,n+1})
 p={'contract':'mad4b.mobile-critical-css.viewport-plan.v1','native_mobile_breakpoint':n,'critical_cap_px':c,'breakpoint_digest':'a'*64,'capture_widths':w,'qa_widths':w,'authorizing':False,'performance_certified':False}
 return {**p,'digest':hashlib.sha256(json.dumps(p,separators=(',',':')).encode()).hexdigest()}
p=plan();w=p['qa_widths'];route={'language':'en','path':'/contact/','id':12}
source=b'.example{color:blue}'*1000;critical=b'.example{color:red}'*1000
critical_sha=hashlib.sha256(critical).hexdigest()
row={'lang':'en','uri':route['path'],'css_file':'b'*32+'.css','source_sha':hashlib.sha256(source).hexdigest(),'source_bytes':len(source),'dom_sha':'d'*64,'resolved_market':'static','resolved_currency':'USD','page_id':12}
def scenario(mode):
 with tempfile.TemporaryDirectory() as td:
  root=Path(td);d=root/'job';d.mkdir();native=root/'native';native.mkdir();(native/row['css_file']).write_bytes(source+b'x' if mode=='qualification_source_drift' else source);calls=[];observations=[]
  def observe():
   observations.append(1)
   return plan(700) if mode=='drift' and len(observations)>1 else p
  def stage(name,env):
   calls.append(name)
   assert json.loads(env['MAD4B_VIEWPORT_PLAN'])==p
   if name=='capture.js':
    assert env['MAD4B_WIDTHS']==','.join(map(str,w))
    items=[{**row,'width':v} for v in w]
    if mode=='css_drift':items[-1]['source_sha']='f'*64
    m.jsonsave(d/'capture-index.json',{'contract':'mad4b.mobile-critical.capture.v1','host':'wayfatours.com','viewport_plan':p,'widths':w,'scenarios':items})
   elif name=='assemble.js':
    m.jsonsave(d/'candidates.json',{'contract':'mad4b.mobile-critical.candidates.v1','host':'wayfatours.com','viewport_plan':p,'publish_eligible':False,'errors':[],'candidates':[{**row,'route':route['path'],'device':'mobile','widths':w,'critical_sha':critical_sha,'critical_file':critical_sha+'.css','critical_bytes':len(critical),'stats':{'failed':0}}]})
    (d/(critical_sha+'.css')).write_bytes(critical+b'x' if mode=='critical_drift' else critical)
   elif name=='verify.js':
    assert env['MAD4B_QA_WIDTHS']==','.join(map(str,w)) and env['MAD4B_CSS_ADAPTIVE_MAX']=='599'
    def sample(v):
     common={'language':'en','width':v,'status':200,'cls':.01,'lcp':1400,'h1':[0,0,100,20],'hero':None}
     return {'lang':'en','width':v,'pass':True,'fcpGain':200,'lcpReg':0,'baseline':{**common,'variant':'baseline','fcp':1000},'variant':{**common,'variant':'candidate','fcp':800,'rewritten':True,'styleLoaded':True,'cssMedia':'all','failedCss':[],'errors':[],'overflow':0}}
    rows=[sample(v) for v in w]
    if mode=='metric_drift':rows[0]['fcpGain']=900
    if mode=='missing':rows.pop()
    if mode=='failed':rows[-1]['pass']=False
    if mode=='duplicate':rows[-1]['width']=w[-2]
    if mode=='foreign':rows[-1]['lang']='es'
    gate={'decision':'passed_evidence','widths':w,'adaptiveMaxWidth':599,'cssPriority':'high','fullCssPreload':True,'hero900':False,'deferCity':False,'source_identity':{'css_file':row['css_file'],'dom_sha':row['dom_sha'],'critical_sha':critical_sha}}
    if mode=='wrong_cap':gate['adaptiveMaxWidth']=680
    qualification_sha=hashlib.sha256((d/'qualification.json').read_bytes()).hexdigest()
    if mode=='qualification_drift':qualification_sha='f'*64
    m.jsonsave(d/'verification.json',{'qualification_sha256':qualification_sha,'contract':'mad4b.mobile-critical.qa.v1' if mode=='legacy' else 'mad4b.mobile-critical.qa.planned.v1','viewport_plan':p,'results':rows,'tested':len(rows),'gates':{'en':gate}})
   else:raise AssertionError('unexpected stage '+name)
  result=m.planned_measurement(route,d,observe,stage,lambda filename:source+b'x' if mode=='source_drift' else source,native_source_directory=native)
  assert (d/'manifest-review.json').is_file()==(mode=='ok')
  assert result['publish_allowed'] is False and result['performance_certified'] is False
  assert json.loads((d/'experimental-result.json').read_text())==result
  assert not any('cert' in x.name or 'ledger' in x.name for x in d.iterdir())
  return result,calls
cases={'ok':('measured_not_certified','exact_planned_qa_and_manifest_review_complete'),'css_drift':('hold','unstable_css_source'),'drift':('hold','native_breakpoint_drift'),'missing':('hold','incomplete_or_failed_measurement'),'failed':('hold','incomplete_or_failed_measurement'),'duplicate':('hold','incomplete_or_failed_measurement'),'foreign':('hold','incomplete_or_failed_measurement'),'wrong_cap':('hold','incomplete_or_failed_measurement'),'legacy':('hold','qa_plan_mismatch'),'source_drift':('hold','manifest_review_failed:planned-css-byte-identity-mismatch'),'critical_drift':('hold','native_qualification_failed'),'qualification_source_drift':('hold','native_qualification_failed'),'qualification_drift':('hold','native_qualification_drift'),'metric_drift':('hold','manifest_review_failed:planned-qa-performance-or-interaction-failed')}
for mode,expected in cases.items():
 result,calls=scenario(mode)
 assert (result['decision'],result['reason'])==expected,(mode,result)
 assert calls==(['capture.js','assemble.js'] if mode in ('css_drift','critical_drift','qualification_source_drift') else ['capture.js','assemble.js','verify.js'])
 print('PASS',mode)
with tempfile.TemporaryDirectory() as td:
 d=Path(td);(d/'old.json').write_text('{}')
 try:m.planned_measurement(route,d,lambda:p,lambda *args:(_ for _ in ()).throw(AssertionError('must not dispatch')),lambda filename:source,native_source_directory=d)
 except ValueError:print('PASS nonempty evidence directory rejected')
 else:raise AssertionError('nonempty directory accepted')
print('PLANNED_ROUTE_MEASUREMENT: PASS 15')
