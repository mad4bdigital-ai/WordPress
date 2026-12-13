"""Configuration-driven exact original HTML evidence."""
import importlib.util,sys
from pathlib import Path
root=Path(sys.argv[1]).resolve()
def load(name):
    spec=importlib.util.spec_from_file_location(name,root/(name+'.py'))
    module=importlib.util.module_from_spec(spec);spec.loader.exec_module(module);return module
m=load('public-css-manifest-observer')
v=load('public-template-variant-index')
d=load('public-route-live-css-drift')
assert v.HOSTS==d.HOSTS
count=0
def check(label,ok):
    global count
    assert ok,label
    count+=1;print('PASS',label)
for host,header in m.BYPASS_HEADERS.items():
    good={header:'BYPASS','Cache-Control':'private, no-store'}
    check(host+' exact bypass',m.original_proven_fresh(host,good))
    check(host+' cached response rejected',not m.original_proven_fresh(host,{**good,header:'HIT'}))
    check(host+' missing no-store rejected',not m.original_proven_fresh(host,{**good,'Cache-Control':'private'}))
    check(host+' misleading directive rejected',not m.original_proven_fresh(host,{**good,'Cache-Control':'x-no-store'}))
    check(host+' missing provider proof rejected',not m.original_proven_fresh(host,{'Cache-Control':'no-store'}))
check('foreign host rejected',not m.original_proven_fresh('foreign.invalid',{'X-Wayfa-Origin-Cache':'BYPASS','Cache-Control':'no-store'}))
m.BYPASS_HEADERS['fixture.invalid']='X-Fixture-Origin'
check('new configured provider proof requires no code change',m.original_proven_fresh('fixture.invalid',{'X-Fixture-Origin':'BYPASS','Cache-Control':'no-store'}))
print('PASS',count,'origin proof contracts')
