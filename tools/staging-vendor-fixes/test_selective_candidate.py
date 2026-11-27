"""Exercise actual vendor archives in temporary copies, never a live target."""
import copy, importlib.util, json, sys, tempfile, zipfile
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
 result=m.verify_selective_candidate(src,fixture,r/'sort-only',plugin,[sort],php)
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
