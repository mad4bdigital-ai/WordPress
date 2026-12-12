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

from unittest.mock import patch
runner=load('run-public-route-site-owned')
policies=config.load_policies()
source=expected['source'];wayfa=expected['wayfa']
check('existing capture egress and read-only group preserved',config.browser_args(policies,source[0],source[3],'capture.js')[0]==['--network=host','--cap-drop=ALL','--group-add=33'])
check('assembly does not receive host egress',config.browser_args(policies,source[0],source[3],'assemble.js')[0]==[])
check('Wayfa ordered resources preserved',config.browser_args(policies,wayfa[0],wayfa[3],'verify-ordered-css.js')==([],['--memory=1900m','--cpus=1','--shm-size=256m']))
check('new site default is restricted bridge',config.browser_args({('fixture.invalid','production'):config.DEFAULT_POLICY},'fixture.invalid','production','capture.js')[0]==['--cap-drop=ALL'])
for label,args in [('unknown host',('foreign.invalid','staging','capture.js')),('wrong environment',(source[0],'production','capture.js')),('unknown script',(source[0],source[3],'other.js'))]:
    try:config.browser_args(policies,*args)
    except ValueError:check(label+' denied',True)
    else:raise AssertionError(label)
cat={'contract':'mad4b.public-critical-css.routes.v1','host':source[0],'routes':[{'type':'properties'},{'type':'page'}]}
check('service policy filters any site with native observation',runner.public_service_route_scope(cat,{'properties':False,'tours':True})['routes']==[{'type':'page'}])
check('absent optional native service owner preserves catalog',runner.public_service_route_scope(cat,None)==cat)
with patch.object(runner,'wp_eval',return_value={'catalog':cat,'public_service_channels':{'properties':False,'tours':True}}):
    check('catalog uses native service policy on non-Wayfa site',runner.catalog(source[1],source[0])['routes']==[{'type':'page'}])
with patch.object(runner,'wp_eval',return_value={'catalog':dict(cat,host=wayfa[0]),'public_service_channels':None}):
    try:runner.catalog(wayfa[1],wayfa[0])
    except ValueError as e:check('required missing service owner holds catalog',str(e)=='PUBLIC_SERVICE_POLICY_UNATTESTED')
    else:raise AssertionError('required service policy')
for bad in [{'browser_profile':'arbitrary','ordered_resources':'standard','service_visibility_required':False},{'browser_profile':'restricted_bridge','ordered_resources':'standard','service_visibility_required':1}]:
    try:config.validate_policy(bad)
    except ValueError:check('invalid policy rejected',True)
    else:raise AssertionError('invalid policy')
print(f'PASS {count}/{count} shared site and browser policy invariants')
