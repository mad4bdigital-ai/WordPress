import unittest
from unittest.mock import patch,Mock
from release_review_plan import combine,original_plan
class PlanTests(unittest.TestCase):
    def test_blocker_preserved(self):
        r=combine('are','new','old',{'state':'blocked','code':'local_git_head_drift'},{'state':'verified_local_artifact_comparison'})
        self.assertEqual(r['original_router']['code'],'local_git_head_drift');self.assertFalse(r['authorizing']);self.assertFalse(r['mutation_performed']);self.assertFalse(r['selection_matches'])
    def test_review_does_not_promote_router_result(self):
        r=combine('etg','same','same',{'state':'observed','plan':{'release_certified':False,'eligible_to_install_on_site':False}},{'state':'unavailable'})
        self.assertFalse(r['original_router']['plan']['release_certified']);self.assertFalse(r['authorizing'])
    def test_router_denial(self):
        with patch('release_review_plan.subprocess.run',return_value=Mock(returncode=3,stderr='BLOCKED: local_git_head_drift')) as p:
            r=original_plan('are')
        self.assertEqual(r['code'],'local_git_head_drift');self.assertIn('plan',p.call_args.args[0]);self.assertNotIn('stage',p.call_args.args[0])
    def test_target_validation(self):
        with self.assertRaises(ValueError): original_plan('production')

class FixedReleaseSelectionTests(unittest.TestCase):
 def test_verified_selected_not_development(self):
  r=combine('are','dev','fixed',{'state':'observed','plan':{'selected_source_sha':'fixed','source_integrity_passed':True,'eligible_to_install_on_site':False}},{'state':'unavailable'});self.assertTrue(r['selection_matches']);self.assertFalse(r['development_head_matches']);self.assertFalse(r['authorizing'])

class UnifiedSelectionTests(unittest.TestCase):
 def test_historical_router_cannot_qualify_current_selection(self):
  r=combine('are','new','new',{'state':'observed','plan':{'selected_source_sha':'historic','source_integrity_passed':True}},{'state':'unavailable'})
  self.assertFalse(r['selection_matches']);self.assertFalse(r['authorizing'])
 def test_router_uses_existing_entrypoint(self):
  with patch('release_review_plan.subprocess.run',return_value=Mock(returncode=3,stderr='BLOCKED: exact_evidence_required')) as call:
   original_plan('are')
  self.assertEqual(call.call_args.args[0][0],'/opt/mad4b-company-provisioning/bin/mad4b-release-router')

class OriginalGuardHandoffTests(unittest.TestCase):
    def make(self):
        from guard_baseline_review import ORIGINAL_TRANSITION_CONTRACT,canonical,digest
        review={'contract':ORIGINAL_TRANSITION_CONTRACT,'state':'BLOCKED_TRANSITION_OPERATION_NOT_ADVERTISED',
                'review_only':True,'independent_transition_signature_verified':False,
                'authorizing':False,'baseline_changed':False,'release_approved':False,'mutation_performed':False,
                'transition_operation_advertised':False}
        review['review_sha256']=digest(canonical(review))
        result=combine('are','new','old',{'state':'blocked','code':'local_git_head_drift'},{'state':'unavailable'})
        return result,review
    def test_handoff_binds_review_and_selection(self):
        from release_review_plan import attach_original_guard_review
        from diagnostic_execution_contract import release_review
        r,v=self.make();native=dict(r['original_router'])
        attach_original_guard_review(r,v)
        h=r['original_guard_review_handoff']
        self.assertEqual(h['review_sha256'],v['review_sha256'])
        self.assertEqual(h['current_head'],'new')
        self.assertEqual(h['selected_head'],'old')
        self.assertFalse(h['request_submitted'])
        self.assertFalse(h['operation_registered'])
        self.assertFalse(h['authorizing'])
        self.assertEqual(r['original_router'],native)
        obs=release_review(r)
        self.assertIn('local_git_head_drift',obs['blockers'])
        self.assertIn('original_guard_review:BLOCKED_TRANSITION_OPERATION_NOT_ADVERTISED',obs['blockers'])
        self.assertFalse(obs['execution_authorization_conferred'])
    def test_changed_review_unavailable(self):
        from release_review_plan import attach_original_guard_review
        r,v=self.make();v['state']='NO_TRANSITION_REQUIRED'
        attach_original_guard_review(r,v)
        self.assertEqual(r['original_guard_transition_review']['state'],'OBSERVATION_UNAVAILABLE')
        self.assertIsNone(r['original_guard_review_handoff'])
    def test_absent_review_does_not_change_router(self):
        from release_review_plan import attach_original_guard_review
        r,v=self.make();attach_original_guard_review(r,None)
        self.assertEqual(r['original_router']['code'],'local_git_head_drift')
        self.assertIsNone(r['original_guard_review_handoff'])

class GuardBehaviorEvidenceTests(unittest.TestCase):
    make=OriginalGuardHandoffTests.make
    def receipt(self,v):
        return {'contract':'mad4b.original-guard-behavioral-review-observation.v1',
            'source_transition_review_sha256':v['review_sha256'],'test_counts':{'fixture':3},
            'artifact_sha256':{'fixture.log':'a'*64},'independent_certification':False,
            'authorizing':False,'baseline_changed':False,'release_approved':False,'runtime_modified':False}
    def test_exact_evidence_binds_handoff_without_authority(self):
        from release_review_plan import attach_original_guard_review,attach_guard_behavior_review,canonical,digest
        r,v=self.make();attach_original_guard_review(r,v);native=dict(r['original_router'])
        attach_guard_behavior_review(r,self.receipt(v));e=r['original_guard_behavior_review'];h=dict(r['original_guard_review_handoff']);sha=h.pop('handoff_sha256')
        self.assertEqual(e['state'],'MATCHED_REPORTED_TEST_EVIDENCE');self.assertEqual(sha,digest(canonical(h)))
        self.assertFalse(e['artifact_digests_verified']);self.assertFalse(e['independent_certification_verified']);self.assertFalse(e['full_behavioral_coverage_verified']);self.assertFalse(h['authorizing']);self.assertFalse(h['operation_registered']);self.assertEqual(r['original_router'],native)
    def test_stale_or_authorizing_receipts_rejected(self):
        from release_review_plan import attach_original_guard_review,attach_guard_behavior_review
        for change in ({'source_transition_review_sha256':'0'*64},{'authorizing':True},{'test_counts':{'fixture':True}},{'artifact_sha256':{'fixture.log':'bad'}}):
            r,v=self.make();attach_original_guard_review(r,v);before=dict(r['original_guard_review_handoff']);e=self.receipt(v);e.update(change);attach_guard_behavior_review(r,e)
            self.assertEqual(r['original_guard_behavior_review']['state'],'EVIDENCE_INVALID_OR_STALE');self.assertEqual(r['original_guard_review_handoff'],before)
    def test_missing_receipt_not_claimed(self):
        from release_review_plan import attach_original_guard_review,attach_guard_behavior_review
        r,v=self.make();attach_original_guard_review(r,v);attach_guard_behavior_review(r,None)
        self.assertEqual(r['original_guard_behavior_review']['state'],'EVIDENCE_NOT_SUPPLIED')

if __name__=='__main__':unittest.main()
