import hashlib,importlib.util,json,pathlib,sys,tempfile
D=pathlib.Path(sys.argv[1]);spec=importlib.util.spec_from_file_location('closure',D/'renderer-dependency-closure.py');m=importlib.util.module_from_spec(spec);spec.loader.exec_module(m)
checks=[]
def check(name,ok):
    assert ok,name;checks.append(name);print('PASS',name)
actual=m.report(D)
check('observed files accounted for',actual['observed_total']==len(actual['scanned_sha256'])+len(actual['missing'])+len(actual['scan_errors']))
check('additional transitive manifest discovered','public-css-dependency-manifest.py' in actual['additional_observed'])
check('additional CommonJS dependency discovered','tools/viewport-plan.js' in actual['additional_observed'])
with tempfile.TemporaryDirectory() as temp:
    root=pathlib.Path(temp);(root/'tools').mkdir()
    manifest=root/'site-owned-runner-direct-dependencies.json'
    inventory={'contract':'mad4b.site-owned-renderer.direct-dependency-observation.v1','dependencies':[{'caller':m.ROOTS[0],'dependency':'a.py'}]}
    manifest.write_text(json.dumps(inventory))
    (root/m.ROOTS[0]).write_text("ROOT / 'a.py'\nbrowser(a,b,c,d,'entry.js',f)\n")
    (root/m.ROOTS[1]).write_text("HERE / 'run-public-route-site-owned.py'\n")
    (root/'a.py').write_text("HERE / 'b.py'\n")
    (root/'b.py').write_text("HERE / 'a.py'\n")
    (root/'tools/entry.js').write_text("require('./nested');\n")
    x=m.report(root)
    check('cycle terminates and nested missing dependency discovered',x['missing']==['tools/nested.js'])
    check('historical direct count preserved',x['historical_direct_total']==1)
    (root/'tools/nested.js').write_text("require('./entry');\n")
    x=m.report(root)
    check('all observed files present without deployment authorization',x['observed_files_present'] and not x['recursive_complete'] and not x['deployment_ready'])
    (root/'b.py').write_text('invalid syntax !')
    check('syntax error explicitly reported',m.report(root)['scan_errors']=={'b.py':'SyntaxError'})
    (root/'b.py').unlink();(root/'b.py').symlink_to(root/'a.py')
    check('symlink dependency rejected','b.py' in m.report(root)['missing'])
    (root/'b.py').unlink();(root/'b.py').write_text('')
    check('empty dependency rejected','b.py' in m.report(root)['missing'])
    manifest.write_text(json.dumps({**inventory,'dependencies':[{'dependency':'../outside.py'}]}))
    try:m.report(root)
    except ValueError:check('unsafe inventory path rejected',True)
    else:raise AssertionError('unsafe path accepted')
print(f'PASS {len(checks)}/{len(checks)} static dependency observations')

recovery=actual['source_recovery_observation']
check('source observation cannot grant authority',recovery['authorizing'] is False)
check('all eleven original source files are in observed closure',len(recovery['files'])==11 and all(row['path'] in actual['scanned_sha256'] or row['path'] in actual['missing'] or row['path'] in actual['scan_errors'] for row in recovery['files']))
check('six matching and five differing original source pairs',sum(row['relation']=='identical' for row in recovery['files'])==6 and sum(row['relation']=='different' for row in recovery['files'])==5)
check('additional family canary recognized as entrypoint','public-v2-family-canary.py' in actual['entrypoints'])
check('site registry data file scanned','renderer-sites.json' in actual['scanned_sha256'])
with tempfile.TemporaryDirectory() as temp:
    root=pathlib.Path(temp)
    for name in m.ROOTS:(root/name).write_text('# fixture')
    (root/'site-owned-runner-direct-dependencies.json').write_text(json.dumps({'contract':'mad4b.site-owned-renderer.direct-dependency-observation.v1','dependencies':[]}))
    f=root/'original.py';raw=b'# original'
    meta={'sha256':hashlib.sha256(raw).hexdigest(),'bytes':len(raw)}
    evidence={'contract':'mad4b.renderer.source-recovery-observation.v1','source_roles':['central','wayfa'],'additional_entrypoints':['original.py'],'data_dependencies':[{'caller':m.ROOTS[0],'dependency':'config.json'}],'files':[{'path':'original.py','relation':'identical','sources':{'central':meta,'wayfa':meta}}]}
    file=root/'renderer-source-recovery-observation.json'
    file.write_text(json.dumps(evidence))
    x=m.report(root)
    check('declared data file and observed original both missing',x['missing']==['config.json','original.py'])
    f.write_bytes(raw);(root/'config.json').write_text('{}')
    x=m.report(root);row=x['source_recovery_observation']['files'][0]
    check('exact original byte match remains nonauthorizing',row['matches_observed_sources']==['central','wayfa'] and row['source_recovery_proven'] is False and x['deployment_ready'] is False)
    f.write_bytes(b'# different')
    row=m.report(root)['source_recovery_observation']['files'][0]
    check('different candidate never credited as original match',not row['matches_observed_sources'])
    (root/'config.json').write_text('{invalid')
    check('invalid registry JSON explicitly reported',m.report(root)['scan_errors']=={'config.json':'JSONDecodeError'})
    evidence['files'][0]['relation']='different';file.write_text(json.dumps(evidence))
    try:m.report(root)
    except ValueError:check('inconsistent historical relation denied',True)
    else:raise AssertionError('invalid relation accepted')
print(f'PASS {len(checks)}/{len(checks)} dependency and source recovery observations')
