"""Exact shared configuration and tenant isolation fixtures."""
import importlib.util,json,sys,tempfile
from pathlib import Path
from copy import deepcopy
D=Path(sys.argv[1]).resolve()
def load(name):
    spec=importlib.util.spec_from_file_location(name,D/(name+'.py'))
    m=importlib.util.module_from_spec(spec);spec.loader.exec_module(m);return m
config=load('renderer-site-config')
expected=config.load_config()
count=0
def check(label,ok):
    global count
    assert ok,label
    count+=1;print('PASS',label)
check('both runners share reviewed site tuples',load('run-public-route').CONFIG==expected==load('run-public-route-site-owned').CONFIG)
check('cache release uses same host and content root',load('public-route-cache-release').ROOTS=={k:(str(v[2]),v[0]) for k,v in expected.items()})
check('resume uses same site roots',load('public-route-resume').HOSTS=={k:(v[0],str(v[2])) for k,v in expected.items()})
check('families uses same site roots',load('public-source-families').ROOTS=={k:(str(v[2]),v[0]) for k,v in expected.items()})
queue=load('public-route-queue')
check('queue uses same host identities',queue.SITE_HOSTS=={k:v[0] for k,v in expected.items()})
with tempfile.TemporaryDirectory() as t:
    p=Path(t)/'sites.json'
    original=json.loads((D/'renderer-sites.json').read_text())
    row={'host':'fixture.invalid','php_runtime':'fixture-php','wp_content':'/fixture/wp-content','environment':'staging'}
    good=deepcopy(original);good['sites']['fixture']=row
    p.write_text(json.dumps(good))
    check('new identity can be expressed without code changes',config.load_config(p)['fixture']==('fixture.invalid','fixture-php',Path('/fixture/wp-content'),'staging'))
    def reject(label,doc):
        p.write_text(json.dumps(doc))
        try:config.load_config(p)
        except ValueError:check(label,True)
        else:raise AssertionError(label)
    for key,value in [('host','https://fixture.invalid'),('php_runtime','--privileged'),('wp_content','/fixture/../wp-content'),('environment','unknown')]:
        bad=deepcopy(good);bad['sites']['fixture'][key]=value;reject('invalid '+key+' rejected',bad)
    for key in ('host','php_runtime','wp_content'):
        bad=deepcopy(good);bad['sites']['fixture'][key]=original['sites']['source'][key];reject('cross-site '+key+' alias rejected',bad)
    bad=deepcopy(good);bad['sites']['../other']=bad['sites'].pop('fixture');reject('unsafe site key rejected',bad)
    bad=deepcopy(good);bad['sites']['fixture']['unexpected']=True;reject('unknown setting rejected',bad)
    p.write_text('{"contract":"mad4b.renderer.site-config.v1","sites":{},"sites":{}}')
    try:config.load_config(p)
    except ValueError:check('duplicate JSON key rejected',True)
    else:raise AssertionError('duplicate JSON key')
    link=p.with_name('link.json');link.symlink_to(p)
    try:config.load_config(link)
    except ValueError:check('symbolic config rejected',True)
    else:raise AssertionError('symbolic config')
print(f'PASS {count}/{count} shared site configuration invariants')
