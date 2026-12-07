"""A 767px LCP failure plus minor 768px FCP loss remains
eligible for an independent 599 test. Seven-width proof still mandatory."""
import copy,importlib.util,json,pathlib,sys,tempfile
D=pathlib.Path(sys.argv[1]);spec=importlib.util.spec_from_file_location('fallback',D/'safe-cap-fallback.py')
m=importlib.util.module_from_spec(spec);spec.loader.exec_module(m)
widths=sorted(m.PRIMARY)
orig={'contract':'mad4b.mobile-critical.qa.v1',
      'gates':{'it':{'decision':'hold','widths':widths,'adaptiveMaxWidth':767}},
      'results':[
          {'lang':'it','width':w,'pass':w not in (767,768),
           'fcpGain':-150 if w==768 else 350,'lcpReg':900 if w==767 else 100,
           'baseline':{'status':200,'lcp':3200},
           'variant':{'status':200,'rewritten':True,'errors':[],'failedCss':[]}}
          for w in widths
      ],'tested':len(widths)}
row={'lang':'it','route':'/it/','source_sha':'a'*64}
candidate={'contract':'mad4b.mobile-critical.candidates.v1','host':'tours.dev.mad4b.com',
           'candidates':[row]}
state={'site_host':'tours.dev.mad4b.com','native_breakpoint':767}
selection={'site':'source','routes':[{'locale':'it','route':'/it/',
           'status':'needs_native_browser_qa','css_sha':row['source_sha']}]}
full={'contract':'mad4b.mobile-critical.qa.v1',
      'gates':{'it':{'decision':'passed_evidence','widths':sorted(m.SAFE),'adaptiveMaxWidth':599}},
      'results':[{'lang':'it','width':w,'pass':True} for w in sorted(m.SAFE)],
      'tested':len(m.SAFE)}
n=0
def ok(label,v):
 global n
 assert v,label;n+=1;print('PASS',label)
ok('Italian 767+768 edge case eligible for independent 599px QA',
 m.qualifies_for_independent_599_trial(orig,'it'))
rows=m.safe_candidates(orig,candidate,selection,state)
ok('Italian source CSS candidate selected for a separate trial',len(rows)==1 and rows[0]['lang']=='it')
ok('independent Italian fixture contains seven passing widths',set(x['width'] for x in full['results'])==m.SAFE and full['gates']['it']['decision']=='passed_evidence')
def merge(primary,trial):
 with tempfile.TemporaryDirectory() as t:
  names=[pathlib.Path(t)/x for x in ('primary.json','trial.json','decision.json')]
  for p,data in zip(names,[primary,trial,{'contract':'mad4b.critical-css.safe-cap-attempt.v1','site':'tours.dev.mad4b.com','languages':['it']}]):
   p.write_text(json.dumps(data))
  return m.merge(*names)
combined,accepted=merge(copy.deepcopy(orig),full)
ok('independent seven-width evidence eligible for admission',accepted==['it'] and combined['gates']['it']['adaptiveMaxWidth']==599 and len(combined['results'])==7)
bad=copy.deepcopy(orig)
next(x for x in bad['results'] if x['width']==768)['fcpGain']=-600
ok('severe desktop FCP loss refuses fallback trial',not m.qualifies_for_independent_599_trial(bad,'it'))
bad=copy.deepcopy(orig)
next(x for x in bad['results'] if x['width']==768)['variant']['errors']=['broken']
ok('interaction failure at desktop not smuggled into CSS fallback',not m.qualifies_for_independent_599_trial(bad,'it'))
bad=copy.deepcopy(orig)
next(x for x in bad['results'] if x['width']==390)['pass']=False
ok('independent mobile failure blocks fallback',not m.qualifies_for_independent_599_trial(bad,'it'))
badfull=copy.deepcopy(full)
next(x for x in badfull['results'] if x['width']==600)['pass']=False
_,accepted=merge(copy.deepcopy(orig),badfull)
ok('failed 599->600 transition never issues CSS certificate',accepted==[])
print(f'PASS {n}/{n} seven-width Italian fallback admission safety invariants')
