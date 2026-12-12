"""Independent Python/JS comparison with original candidate thresholds."""
import importlib.util,json,subprocess,sys,tempfile
from pathlib import Path
D=Path(sys.argv[1]).resolve()
spec=importlib.util.spec_from_file_location('publisher',D/'public-route-certificate.py')
m=importlib.util.module_from_spec(spec);spec.loader.exec_module(m)
policy=m.performance_policy()
cases=[
 ('inside cap fails at 149',390,767,149,3000,0,0,0,False),
 ('inside cap passes at 150',390,767,150,3000,0,0,0,True),
 ('exact cap still active',767,767,149,3000,0,0,0,False),
 ('outside cap -250 allowed',768,767,-250,3000,0,0,0,True),
 ('outside cap -251 rejected',768,767,-251,3000,0,0,0,False),
 ('Central exception not admitted',768,767,-1500,3000,0,0,0,False),
 ('no adaptive cap requires improvement',768,0,149,3000,0,0,0,False),
 ('narrower cap uses same outside policy',600,599,-250,3000,0,0,0,True),
 ('LCP floor edge',390,767,150,3000,400,0,0,True),
 ('LCP floor exceeded',390,767,150,3000,401,0,0,False),
 ('LCP relative edge',390,767,150,6000,600,0,0,True),
 ('LCP relative exceeded',390,767,150,6000,601,0,0,False),
 ('absolute CLS edge',390,767,150,3000,0,0.09,0.10,True),
 ('absolute CLS exceeded',390,767,150,3000,0,0.10,0.11,False),
 ('CLS relative edge',390,767,150,3000,0,0,0.02,True),
 ('CLS relative exceeded',390,767,150,3000,0,0,0.021,False),
]
script="""const p=require(process.argv[1]);const cases=JSON.parse(process.argv[2]);
console.log(JSON.stringify(cases.map(([label,w,c,g,l,r,b,v])=>p.fcpPass(w,c,g)&&p.lcpPass(l,r)&&p.clsPass(b,v))));"""
out=json.loads(subprocess.check_output(['node','-e',script,str(D/'tools/performance-policy.js'),json.dumps(cases)]))
for case,js in zip(cases,out):
    label,*args,expected=case
    assert js==expected==m.planned_performance_pass(policy,*args),label
    print('PASS',label)
assert len(out)==len(cases)
from unittest.mock import patch
with patch.object(m,'load',return_value={**policy,'max_cls':True}):
    try:m.performance_policy()
    except ValueError:print('PASS malformed policy rejected')
    else:raise AssertionError('invalid policy')
spec=importlib.util.spec_from_file_location('runner',D/'run-public-route-site-owned.py')
r=importlib.util.module_from_spec(spec);spec.loader.exec_module(r)
with tempfile.TemporaryDirectory() as tmp:
    r.TOOLS=Path(tmp);tools=r.TOOLS/'tools';tools.mkdir()
    for name in ('verify.js','performance-policy.js','performance-policy.json','verify-native-ordered-critical.js','lcp-observation-window.js'):
        (tools/name).write_text(name)
    original=r.qa_policy_sha()
    (tools/'performance-policy.json').write_text('changed')
    assert original!=r.qa_policy_sha()
    print('PASS QA identity binds policy data')
    (tools/'performance-policy.js').unlink()
    try:r.qa_policy_sha()
    except ValueError:print('PASS missing QA policy helper prevents identity')
    else:raise AssertionError('missing policy')
print(f'PASS {len(cases)+3}/{len(cases)+3} performance policy contracts')
