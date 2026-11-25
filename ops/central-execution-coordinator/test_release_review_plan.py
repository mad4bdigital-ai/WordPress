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

if __name__=='__main__':unittest.main()
