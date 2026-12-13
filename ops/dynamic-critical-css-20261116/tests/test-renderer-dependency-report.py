#!/usr/bin/env python3
"""Read-only dependency diagnostics and early discovery failure fixtures."""
import importlib.util,json,pathlib,sys,tempfile
D=pathlib.Path(sys.argv[1]).resolve()
spec=importlib.util.spec_from_file_location('runner',D/'run-public-route-site-owned.py')
r=importlib.util.module_from_spec(spec);spec.loader.exec_module(r)
checks=[]
def check(label,ok):
    assert ok,label;checks.append(label);print('PASS',label)
def deny(label,fn,reason):
    try:fn()
    except ValueError as e:check(label,reason in str(e))
    else:raise AssertionError(label)
actual=r.dependency_report(D)
check('real inventory accounts for each unique direct dependency',len(actual['present'])+len(actual['missing'])==actual['direct_total'])
check('direct report cannot grant deployment or recursive closure',not actual['deployment_ready'] and not actual['recursive_complete'])
with tempfile.TemporaryDirectory() as t:
    root=pathlib.Path(t);r.TOOLS=root;r.ROOT=root/'reports-root'
    r.CONFIG={'source':('fixture.invalid','fixture',root/'wp-content','staging')}
    names=['public-source-families.py','public-route-live-css-drift.py','public-template-variant-index.py','public-v2-family-canary.py','tools/verify.js']
    inventory={'contract':'mad4b.site-owned-renderer.direct-dependency-observation.v1','dependencies':[{'dependency':x,'candidate_present':True} for x in names+names[:1]]}
    mp=root/'site-owned-runner-direct-dependencies.json';mp.write_text(json.dumps(inventory))
    report=r.dependency_report(root)
    check('deduplicated missing files measured from filesystem',report['direct_total']==5 and len(report['missing'])==5)
    deny('missing discovery stops before creating job directories',lambda:r.run_core('source'),'RENDERER_DISCOVERY_DEPENDENCIES_MISSING')
    check('no report tree created by rejected discovery',not r.ROOT.exists())
    for name in names[:4]:(root/name).write_text('# fixture')
    r.check_discovery_dependencies(root)
    check('browser absence does not prevent independent discovery',r.dependency_report(root)['missing']==['tools/verify.js'])
    (root/'tools').mkdir();(root/'tools/verify.js').write_text('// fixture')
    check('all recorded direct dependencies found but not deployment qualified',r.dependency_report(root)['direct_complete'] and not r.dependency_report(root)['deployment_ready'])
    (root/names[0]).write_text('')
    deny('empty required module rejected',lambda:r.check_discovery_dependencies(root),'RENDERER_DISCOVERY_DEPENDENCIES_MISSING')
    (root/names[0]).unlink();(root/names[0]).symlink_to(root/names[1])
    deny('symbolic required module rejected',lambda:r.check_discovery_dependencies(root),'RENDERER_DISCOVERY_DEPENDENCIES_MISSING')
    mp.write_text(json.dumps({**inventory,'dependencies':[{'dependency':'../outside.py'}]}))
    deny('inventory traversal refused',lambda:r.dependency_report(root),'RENDERER_DEPENDENCY_PATH_INVALID')
print('PASS',len(checks),'dependency diagnostics and discovery admission cases')
