import copy,hashlib,importlib.util,json
from pathlib import Path
spec=importlib.util.spec_from_file_location('preflight',Path(__file__).resolve().parents[1]/'public-route-capture-preflight.py')
m=importlib.util.module_from_spec(spec);spec.loader.exec_module(m)
widths=[320,390,414,599,600,680,681]
p={'contract':'mad4b.mobile-critical-css.viewport-plan.v1','native_mobile_breakpoint':680,'critical_cap_px':599,'breakpoint_digest':'a'*64,'capture_widths':widths,'qa_widths':widths,'authorizing':False,'performance_certified':False}
p['digest']=hashlib.sha256(json.dumps(p,separators=(',',':')).encode()).hexdigest()
r={'language':'en','path':'/contact/','id':12}
row={'lang':'en','uri':'/contact/','css_file':'b'*32+'.css','source_sha':'c'*64,'dom_sha':'d'*64,'resolved_market':'static','resolved_currency':'USD','page_id':12}
a={'contract':'mad4b.mobile-critical.capture.v1','host':'wayfatours.com','viewport_plan':p,'widths':widths,'scenarios':[{**row,'width':w} for w in widths]}
b={'contract':'mad4b.mobile-critical.candidates.v1','host':'wayfatours.com','viewport_plan':p,'candidates':[{**row,'route':r['path'],'widths':widths}]}
count=0
def ck(name,ok):
 global count
 assert ok,name
 count+=1;print('PASS '+name)
def reject(name,fn):
 try:fn()
 except ValueError:ck(name,True)
 else:raise AssertionError(name)
result=m.examine(a,b,r,p)
ck('complete planned source only admits experimental QA',result['decision']=='admit_experimental_qa' and result['views']==7 and result['performance_certified'] is False)
ck('plan digest preserved',result['viewport_plan_digest']==p['digest'])
reject('legacy caller cannot consume planned evidence',lambda:m.examine(a,b,r))
reject('missing capture plan',lambda:m.examine({k:v for k,v in a.items() if k!='viewport_plan'},b,r,p))
bad=copy.deepcopy(b);bad['viewport_plan']['digest']='e'*64
reject('candidate plan drift',lambda:m.examine(a,bad,r,p))
bad=copy.deepcopy(a);bad['scenarios'].pop()
reject('missing boundary sample',lambda:m.examine(bad,b,r,p))
bad=copy.deepcopy(a);bad['scenarios'][-1]['width']=680
reject('duplicate width',lambda:m.examine(bad,b,r,p))
bad=copy.deepcopy(a);bad['scenarios'][-1]['source_sha']='e'*64
ck('CSS drift held',m.examine(bad,b,r,p)['reason']=='unstable_css_source')
bad=copy.deepcopy(a);bad['scenarios'][-1]['dom_sha']='e'*64
ck('DOM drift held',m.examine(bad,b,r,p)['reason']=='unstable_elementor_graph')
bad=copy.deepcopy(a);bad['scenarios'][-1]['resolved_currency']='EUR'
ck('currency drift held',m.examine(bad,b,r,p)['reason']=='unstable_market_currency')
bad=copy.deepcopy(b);bad['candidates'][0]['widths']=widths[:-1]
ck('incomplete candidate held',m.examine(a,bad,r,p)['reason']=='candidate_incomplete')
bad=copy.deepcopy(p);bad['performance_certified']=True
reject('plan cannot claim certification',lambda:m.examine(a,b,r,bad))
legacy=[320,390,414,768];la={k:v for k,v in a.items() if k!='viewport_plan'};lb={k:v for k,v in b.items() if k!='viewport_plan'}
la.update(widths=legacy,scenarios=[{**row,'width':w} for w in legacy]);lb['candidates']=[{**b['candidates'][0],'widths':legacy}]
ck('legacy four sample contract unchanged',m.examine(la,lb,r)['decision']=='admit_qa')
print(f'PLANNED_CAPTURE_PREFLIGHT: PASS {count}')
