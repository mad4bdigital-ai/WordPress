"""Exercise actual vendor archives in temporary copies, never a live target."""
import copy, importlib.util, json, sys, tempfile, zipfile, time
from pathlib import Path
HERE=Path(__file__).resolve().parent
spec=importlib.util.spec_from_file_location('verify',HERE/'verify.py')
m=importlib.util.module_from_spec(spec);spec.loader.exec_module(m)
b=m.builder;c=json.loads(b.CATALOG_PATH.read_text())
src=Path(sys.argv[1]);php=sys.argv[2]
plugin='jet-smart-filters';pagination='jetsmartfilters.pagination-url';sort='jetsmartfilters.sort-type'
with tempfile.TemporaryDirectory(prefix='mad4b-selective-fixture-') as scratch:
 r=Path(scratch)
 fixture=r/'partial.zip'
 with zipfile.ZipFile(src/(plugin+'.zip')) as z,zipfile.ZipFile(fixture,'w',compression=zipfile.ZIP_DEFLATED) as out:
  patches=[p for p in c['patches'] if p['solution_id']==pagination]
  entries={p['entry']:z.read(p['entry']) for p in patches}
  result=b.apply_pinned_recipes(entries,patches)
  for item in z.infolist():out.writestr(copy.copy(item),result.get(item.filename,z.read(item)))
  out.writestr('local-custom-fixture.txt',b'not selected')
 plan=b.selective_candidate(src,fixture,r/'sort-only',c,plugin,[sort])
 assert plan['changed_count']==1 and plan['files'][0]['preserved_solution_ids']==[pagination] and plan['files'][0]['added_solution_ids']==[sort]
 with zipfile.ZipFile(fixture) as z:
  header=b.sha(z.read(plugin+'.php'))
 observation={'contract':'mad4b.company-managed-solution-observation.v1','state':'FRESH_HOST_WPCLI_UNSIGNED',
  'company':'fixture-company','environment':'staging','site_uuid':'11111111-1111-4111-8111-111111111111',
  'catalog_identity_matched':True,'catalog_sha256':plan['catalog_sha256'],'observed_epoch':int(time.time()),
  'read_only':True,'authorizing':False,'runtime_acceptance_verified':False,'retirement_allowed':False,
  'overlay_candidates':[{'provider':plugin,'installed_version':plan['observed_version'],'main_file_sha256':header,
   'requested_solution_ids':plan['requested_solution_ids'],'files':plan['files'],'file_preimages':copy.deepcopy(plan['files']),
   'changed_count':plan['changed_count'],'state':'EXACT_TRANSITION_REVIEW_CANDIDATE',
   'candidate_bytes_verified':False,'runtime_acceptance_verified':False,'executor_admission_verified':False,'execution_authorized':False}]}
 result=m.verify_selective_candidate(src,fixture,r/'sort-only',plugin,[sort],php,target_observation=observation)
 assert result['target_transition_comparison']['state']=='SUPPLIED_TARGET_TRANSITION_MATCHES'
 assert not result['target_transition_comparison']['observation_independently_verified']
 for name,mutate in [
  ('stale',lambda o:o.update(observed_epoch=int(time.time())-3601)),
  ('catalog',lambda o:o.update(catalog_sha256='f'*64)),
  ('header',lambda o:o['overlay_candidates'][0].update(main_file_sha256='f'*64)),
  ('preimages',lambda o:o['overlay_candidates'][0].update(file_preimages=[])),
  ('transition',lambda o:o['overlay_candidates'][0].update(files=[])),
  ('after',lambda o:o['overlay_candidates'][0]['file_preimages'][0].update(after_sha256='f'*64))]:
  invalid=copy.deepcopy(observation);mutate(invalid)
  try:m.match_target_transition(fixture,plan,invalid)
  except ValueError:pass
  else:raise AssertionError('invalid target observation accepted: '+name)
 print('TARGET_TRANSITION_COMPARISON 7/7 PASS',flush=True)
 assert result['state']=='ISOLATED_ACCEPTANCE_PASSED',result
 assert result['untouched_file_contents_verified'] and result['rollback_replay_verified']
 assert {p['solution_id'] for p in result['probes']}=={pagination,sort}
 print('PASS selected repair, preserved repair, rollback and untouched bytes',json.dumps(result),flush=True)
 fixed=r/'fixed.zip'
 with zipfile.ZipFile(fixture) as z,zipfile.ZipFile(r/'sort-only/overlay.zip') as overlay,zipfile.ZipFile(fixed,'w') as out:
  for item in z.infolist():
   name=plugin+'/'+item.filename
   out.writestr(copy.copy(item),overlay.read(name) if name in overlay.namelist() else z.read(item))
 repeat=b.selective_candidate(src,fixed,r/'repeat',c,plugin,[sort])
 assert repeat['changed_count']==0
 unknown=r/'unknown.zip'
 with zipfile.ZipFile(fixture) as z,zipfile.ZipFile(unknown,'w') as out:
  for item in z.infolist():out.writestr(copy.copy(item),z.read(item)+b'\n// unknown' if item.filename=='includes/utils.php' else z.read(item))
 try:b.selective_candidate(src,unknown,r/'unknown-result',c,plugin,[sort])
 except ValueError as exc:assert 'unreviewed target implementation' in str(exc)
 else:raise AssertionError('unknown accepted')
 assert not (r/'unknown-result').exists()
 try:b.selective_candidate(src,fixture,r/'native',c,'jet-search',['jetsearch.ajax-search-context'])
 except ValueError as exc:assert 'only declared managed patch' in str(exc)
 else:raise AssertionError('native hook admitted as patch')
 with (r/'sort-only/overlay.zip').open('ab') as f:f.write(b'tampered')
 try:m.verify_selective_candidate(src,fixture,r/'sort-only',plugin,[sort],php)
 except ValueError as exc:assert 'bundle digest mismatch' in str(exc)
 else:raise AssertionError('tampered candidate accepted')
 unsafe=r/'unsafe.zip'
 with zipfile.ZipFile(fixture) as z,zipfile.ZipFile(unsafe,'w') as out:
  for item in z.infolist():out.writestr(copy.copy(item),z.read(item))
  out.writestr('../unsafe.txt',b'unsafe')
 try:b.selective_candidate(src,unsafe,r/'unsafe-result',c,plugin,[sort])
 except ValueError as exc:assert 'unsafe target archive entry' in str(exc)
 else:raise AssertionError('unsafe archive accepted')
 print('SELECTIVE_CANDIDATE 9/9 PASS',flush=True)
