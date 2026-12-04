"""Source-backed route QA eligibility: stable source vs uncertain CSS identity."""
import pathlib,copy,importlib.util,sys
D=pathlib.Path(sys.argv[1])
spec=importlib.util.spec_from_file_location('safe',D/'public-route-capture-preflight.py')
m=importlib.util.module_from_spec(spec);spec.loader.exec_module(m)
count=0
def ok(label,result):
 global count
 assert result,label
 count+=1;print('PASS',label)
def case(host,path,locale,page_id):
 route={'language':locale,'path':path,'id':page_id}
 identity={'css_file':'a'*32+'.css','source_sha':'b'*64,'dom_sha':'c'*64,
           'resolved_market':'base','resolved_currency':'USD','page_id':page_id}
 capture={'contract':'mad4b.mobile-critical.capture.v1','host':host,'scenarios':[
     {**identity,'lang':locale,'uri':path,'width':width} for width in sorted(m.REQUIRED)
 ]}
 candidates={'contract':'mad4b.mobile-critical.candidates.v1','host':host,'candidates':[
     {**identity,'lang':locale,'route':path,'widths':sorted(m.REQUIRED)}
 ]}
 return capture,candidates,route

def market_unavailable(capture):
 for row in capture['scenarios']:
  row['error']='Error: '+m.MARKET_ERROR

a,b,c=case('tours.dev.mad4b.com','/de/artikel/','de',12)
ok('stable German public route qualifies for five-width QA',m.examine(a,b,c)['decision']=='admit_qa')
a2,b2,c2=case('tours.dev.mad4b.com','/de/blog/','de',0)
market_unavailable(a2)
ok('non-certifiable WordPress posts index needs no repeated Chromium',m.examine(a2,b2,c2)['reason']=='market_context_unavailable')
a3,b3,c3=case('wayfatours.com','/article/','en',34)
for n,row in enumerate(a3['scenarios']):
 row['source_sha']=str(n+1)*64
result=m.examine(a3,b3,c3)
ok('four distinct Wayfa CSS hashes block QA',result['reason']=='unstable_css_source' and result['source_shas']==4)
a4,b4,c4=case('wayfatours.com','/es/blog/','es',0)
market_unavailable(a4)
ok('WPML blog archive has no server market headers',m.examine(a4,b4,c4)['reason']=='market_context_unavailable')
bad=copy.deepcopy(a);bad['scenarios'][0]['width']=390
try:m.examine(bad,b,c)
except ValueError:ok('reused viewport cannot fake independent four-width proof',True)
else:raise AssertionError
bad=copy.deepcopy(a);bad['scenarios'][0]['dom_sha']='f'*64
ok('different Elementor document graph stops before QA',m.examine(bad,b,c)['reason']=='unstable_elementor_graph')
bad=copy.deepcopy(a);bad['scenarios'][0]['resolved_currency']='EUR'
ok('mixed WCML currencies stop before QA',m.examine(bad,b,c)['reason']=='unstable_market_currency')
bad=copy.deepcopy(b);bad['candidates'][0]['source_sha']='f'*64
ok('fabricated published candidate hash cannot pass preflight',m.examine(a,bad,c)['reason']=='candidate_incomplete')
bad=copy.deepcopy(a);bad['scenarios'][0]['uri']='/fake/'
try:m.examine(bad,b,c)
except ValueError:ok('cross-route captured HTML cannot pass proof',True)
else:raise AssertionError
bad=copy.deepcopy(a);bad['scenarios'][0]['error']='Some other network failure'
ok('untrusted browser network errors not mistaken for market contract',m.examine(bad,b,c)['reason']=='capture_error')
print(f'PASS {count}/{count} original public route stability preflight invariants')
