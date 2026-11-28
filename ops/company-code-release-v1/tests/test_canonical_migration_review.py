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
 def exact_transition(self):
  before=b'    owner.verify_host_plan(plan,catalog)\n'
  after=(b'    # The transaction has already changed the live preimages. Verify plan\n'
         b'    # identity here; the mandatory independent readback below checks the\n'
         b'    # enrolled owner, original journal/preimages and actual postimages.\n'
         b'    owner.verify_host_plan_identity(plan)\n')
  old={'operation_id':'host.source.release','version':8,'finalizer':{'path':'f.py','sha256':m.sha(before)},'dependencies':[],'command':{'format':'fixture'}}
  new=dict(old,version=12,finalizer={'path':'f.py','sha256':m.sha(after)})
  def raw(d):return json.dumps(d,sort_keys=True).encode()
  review={'contract':'mad4b.host-finalizer-transition-review.v1','operation':'host.source.release','installed_version':8,'candidate_version':12,'installed_manifest_sha256':m.sha(raw(old)),'candidate_manifest_sha256':m.sha(raw(new)),'installed_finalizer':old['finalizer'],'candidate_finalizer':new['finalizer'],'nondependency_changed_fields':['finalizer'],'original_upgrade_approved':False,'deployment_authorized':False}
  return old,new,raw(old),raw(new),lambda _:before,lambda _:after,review
 def test_exact_finalizer_transition_is_advisory(self):
  r=m.reviewed_finalizer_delta(*self.exact_transition())
  self.assertFalse(r['authorizing']);self.assertTrue(r['independent_upgrade_admission_required']);self.assertFalse(r['historical_receipts_reinterpreted'])
 def test_finalizer_review_rejects_stale_or_authorizing_report(self):
  for k,v in [('candidate_manifest_sha256','f'*64),('original_upgrade_approved',True),('deployment_authorized',True)]:
   args=list(self.exact_transition());args[-1][k]=v
   with self.assertRaisesRegex(ValueError,'EXACT_FINALIZER_TRANSITION_REVIEW_REQUIRED'):m.reviewed_finalizer_delta(*args)
 def test_finalizer_review_rejects_other_command_change(self):
  args=list(self.exact_transition());args[1]['command']={'format':'other'};args[3]=json.dumps(args[1],sort_keys=True).encode();args[-1]['candidate_manifest_sha256']=m.sha(args[3])
  with self.assertRaisesRegex(ValueError,'FINALIZER_TRANSITION_OTHER_CONTRACT_CHANGED'):m.reviewed_finalizer_delta(*args)
 def test_finalizer_review_rejects_any_extra_source_change(self):
  args=list(self.exact_transition());after=args[5]('f.py')+b'extra()\n';args[1]['finalizer']={'path':'f.py','sha256':m.sha(after)};args[3]=json.dumps(args[1],sort_keys=True).encode();args[5]=lambda _:after;args[-1]['candidate_finalizer']=args[1]['finalizer'];args[-1]['candidate_manifest_sha256']=m.sha(args[3])
  with self.assertRaisesRegex(ValueError,'FINALIZER_TRANSITION_NOT_EXACT_PHASE_CORRECTION'):m.reviewed_finalizer_delta(*args)
if __name__=='__main__':unittest.main()
