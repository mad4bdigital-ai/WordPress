import sys,unittest,json
from pathlib import Path
sys.path.insert(0,str(Path(__file__).resolve().parents[1]))
import canonical_migration_review as m
class Review(unittest.TestCase):
 def manifest(self):
  return {'operation_id':m.OP,'handler':{'path':'a.py','sha256':m.sha(b'a')},'verifier':{'path':'b.py','sha256':m.sha(b'b')},'evidence':{'path':'e.json','sha256':m.sha(b'e')},'dependencies':[{'path':'d.py','sha256':m.sha(b'd')}]}
 def test_closure_detects_drift(self):
  rows=m.closure(self.manifest(),lambda p:p[0].encode() if p!='d.py' else b'wrong');self.assertEqual([r['matches'] for r in rows],[True,True,True,False])
 def test_duplicate_rejected(self):
  x=self.manifest();x['dependencies']=[x['handler']]
  with self.assertRaises(ValueError):m.closure(x,lambda p:b'a')
 def test_historical_observation_not_authority(self):
  rows=m.plan_review([Path('one.json')],lambda p:json.dumps({'plan_sha256':'one'}),lambda p:{'source_objects_verified':True,'authorizing':False,'files_verified':2,'historical_git_root':'old'})
  self.assertTrue(rows[0]['original_lifecycle_review_required'])
 def test_filename_mismatch(self):
  with self.assertRaises(ValueError):m.plan_review([Path('one.json')],lambda p:json.dumps({'plan_sha256':'two'}),lambda p:None)
 def test_reject_authorizing_observation(self):
  with self.assertRaises(ValueError):m.plan_review([Path('one.json')],lambda p:json.dumps({'plan_sha256':'one'}),lambda p:{'source_objects_verified':True,'authorizing':True})
 def test_historical_timeout_does_not_hide_other_evidence(self):
  import subprocess
  def verify(p):
   if p['plan_sha256']=='one':raise subprocess.TimeoutExpired('git',10)
   return {'source_objects_verified':True,'authorizing':False,'files_verified':2,'historical_git_root':'old'}
  rows=m.historical_inventory([Path('one.json'),Path('two.json')],lambda p:json.dumps({'plan_sha256':p.stem}),verify)
  self.assertEqual([r['state'] for r in rows],['HISTORICAL_SOURCE_UNVERIFIED','SOURCE_OBJECTS_VERIFIED'])
  self.assertEqual([r['files_verified'] for r in rows],[0,2])
 def test_central_binding_is_dynamic_and_non_authorizing(self):
  identity={'integration_ref':'refs/heads/selected','resolved_commit':'a'*40,'repository_id':'repo','source_site_uuid':'site'}
  policy={'source_git_root':'old','targets':{'test:staging':{'release_catalog':None}}}
  result=m.source_binding_projection(policy,identity,Path('canonical'))
  self.assertEqual(result['state'],'LEGACY_OR_DIFFERENT_BINDING')
  self.assertFalse(result['policy_changed']);self.assertFalse(result['authorizing'])
  identity['resolved_commit']='b'*40
  self.assertEqual(m.source_binding_projection(policy,identity,Path('canonical'))['central_selected_commit'],'b'*40)
if __name__=='__main__':unittest.main()
