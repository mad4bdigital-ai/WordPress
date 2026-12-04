import copy,hashlib,importlib.util,json
from pathlib import Path
spec=importlib.util.spec_from_file_location('publisher',Path(__file__).resolve().parents[1]/'public-route-certificate.py')
m=importlib.util.module_from_spec(spec);spec.loader.exec_module(m)
w=[320,390,414,599,600,680,681];p={'contract':'mad4b.mobile-critical-css.viewport-plan.v1','native_mobile_breakpoint':680,'critical_cap_px':599,'breakpoint_digest':'a'*64,'capture_widths':w,'qa_widths':w,'authorizing':False,'performance_certified':False};p['digest']=hashlib.sha256(json.dumps(p,separators=(',',':')).encode()).hexdigest()
source=b'.example{color:blue}'*1000;critical=b'.example{color:red}'*1000
route={'language':'en','path':'/contact/','id':12}
row={'lang':'en','uri':route['path'],'css_file':'b'*32+'.css','source_sha':m.sha(source),'source_bytes':len(source),'dom_sha':'c'*64,'resolved_market':'static','resolved_currency':'USD','page_id':12}
a={'contract':'mad4b.mobile-critical.capture.v1','host':'wayfatours.com','viewport_plan':p,'widths':w,'scenarios':[{**row,'width':v} for v in w]}
b={'contract':'mad4b.mobile-critical.candidates.v1','host':'wayfatours.com','viewport_plan':p,'errors':[],'candidates':[{**row,'route':route['path'],'widths':w,'critical_sha':m.sha(critical),'critical_file':m.sha(critical)+'.css','critical_bytes':len(critical)}]}
def sample(v):
 common={'language':'en','width':v,'status':200,'cls':0.01,'lcp':1400,'h1':[0,0,100,20],'hero':None,'popupOpened':True,'calendarOpened':True}
 return {'lang':'en','width':v,'pass':True,'fcpGain':200,'lcpReg':0,'baseline':{**common,'variant':'baseline','fcp':1000},'variant':{**common,'variant':'candidate','fcp':800,'rewritten':True,'styleLoaded':True,'cssMedia':'all','failedCss':[],'errors':[],'overflow':0}}
q={'contract':'mad4b.mobile-critical.qa.planned.v1','viewport_plan':p,'tested':len(w),'results':[sample(v) for v in w],'gates':{'en':{'decision':'passed_evidence','widths':w,'adaptiveMaxWidth':599,'cssPriority':'high','fullCssPreload':True,'hero900':False,'deferCity':False}}}
def review(qa=q,candidates=b,src=source,crit=critical,current=p):return m.review_planned_manifest(a,candidates,qa,route,p,current,src,crit)
count=0
def ck(name,ok):
 global count
 assert ok,name
 count+=1;print('PASS '+name)
def deny(name,fn):
 try:fn()
 except ValueError:ck(name,True)
 else:raise AssertionError(name)
x=review();ck('complete structural evidence review is not a certificate',x['status']=='structurally_reviewed_not_certified' and x['publish_allowed'] is False and x['performance_certified'] is False)
ck('review binds source, critical bytes and native plan',x['css_sha']==m.sha(source) and x['critical_sha']==m.sha(critical) and x['viewport_plan_digest']==p['digest'])
deny('source byte drift',lambda:review(src=source+b'x'))
deny('critical byte drift',lambda:review(crit=critical+b'x'))
for name,change in [('missing metric',lambda z:z['results'][0]['baseline'].pop('fcp')),('fabricated gain',lambda z:z['results'][0].update(fcpGain=900)),('LCP regression',lambda z:(z['results'][0]['variant'].update(lcp=2000),z['results'][0].update(lcpReg=600))),('CLS regression',lambda z:z['results'][0]['variant'].update(cls=.2)),('missing interaction',lambda z:z['results'][0]['variant'].update(popupOpened=False)),('missing stylesheet',lambda z:z['results'][0]['variant'].update(styleLoaded=False)),('duplicate width',lambda z:z['results'][-1].update(width=680)),('foreign language',lambda z:z['results'][0].update(lang='es')),('strategy drift',lambda z:z['gates']['en'].update(hero900=True)),('legacy QA contract',lambda z:z.update(contract='mad4b.mobile-critical.qa.v1'))]:
 bad=copy.deepcopy(q);change(bad);deny(name,lambda:review(qa=bad))
bad=copy.deepcopy(p);bad['breakpoint_digest']='d'*64;bad.pop('digest');bad['digest']=hashlib.sha256(json.dumps(bad,separators=(',',':')).encode()).hexdigest()
deny('native plan drift',lambda:review(current=bad))
import tempfile
with tempfile.TemporaryDirectory() as td:
 root=Path(td);(root/'litespeed/css').mkdir(parents=True)
 (root/'litespeed/css'/row['css_file']).write_bytes(source)
 rr={**route,'type':'page','revision':17};catalog={'contract':m.CATALOG,'host':'wayfatours.com','routes':[rr]}
 aa=copy.deepcopy(a);bb=copy.deepcopy(b)
 doc=m.sha(b'12')
 for item in aa['scenarios']:item['dom_sha']=doc
 bb['candidates'][0].update(dom_sha=doc,device='mobile')
 state={'site_host':'wayfatours.com','critical_css':'on','native_breakpoint':680,'breakpoint_digest':p['breakpoint_digest'],'css_epoch':129,'currency':'USD','market_country':'static','runtime_sha':'e'*64,'global_generation':4,'listing_generation':9,'wpml_languages':['en']}
 html='<html><head><link rel="stylesheet" href="https://wayfatours.com/wp-content/litespeed/css/'+row['css_file']+'"></head><body class="page-id-12"><div class="elementor-12">Public route</div></body></html>'
 headers='HTTP/2 200\nx-mad4b-public-ccss-currency: USD\nx-mad4b-public-ccss-market: static\n'
 context={'capture':aa,'plan':p,'current_plan':p,'critical_bytes':critical}
 def route_review(st=state,h=html,hs=headers,ctx=context):
  return m.proof(catalog,rr,bb,q,h,hs,st,root,planned_review=ctx)
 candidate=route_review()
 ck('dynamic route review reuses exact route and dependency checks',candidate['status']=='reviewed_not_certified' and candidate['dependencies']['route_generation']==17 and candidate['critical_cap_px']==599 and candidate['native_mobile_breakpoint']==680)
 ck('review cannot be used as a runtime certificate',candidate['contract']!=m.CONTRACT and candidate['publish_allowed'] is False and 'certified_at' not in candidate)
 deny('legacy publisher rejects planned QA',lambda:m.proof(catalog,rr,bb,q,html,headers,state,root))
 deny('native site breakpoint digest mismatch',lambda:route_review(st={**state,'breakpoint_digest':'f'*64}))
 deny('native site breakpoint mismatch',lambda:route_review(st={**state,'native_breakpoint':767}))
 deny('source revision mismatch',lambda:route_review(st={**state,'route_generation':18}))
 deny('native HTML object mismatch',lambda:route_review(h=html.replace('page-id-12','page-id-99')))
 deny('native DOM graph mismatch',lambda:route_review(h=html.replace('elementor-12','elementor-99')))
 deny('server currency mismatch',lambda:route_review(hs=headers.replace('USD','EUR')))
 deny('source runtime identity missing',lambda:route_review(st={**state,'runtime_sha':''}))
print(f'PLANNED_MANIFEST_REVIEW: PASS {count}')
