import importlib.util,unittest
from pathlib import Path
from unittest.mock import patch
p=Path(__file__).with_name('company-original-authority-auto-recovery.py');s=importlib.util.spec_from_file_location('hold_candidate',p);m=importlib.util.module_from_spec(s);s.loader.exec_module(m)
class Tests(unittest.TestCase):
 def setUp(self):
  self.k='example:production';self.row={'company':'example','environment':'production','site_identity_registered':True,'original_persistent_full_wpcli_grants':1,'original_matched_pending_transport_grant_pairs':0,'original_matched_active_transport_grant_pairs':1};self.scopes={self.k:{'allow_operator':True,'allow_mutation':True,'allow_production_mutation':True}};self.attempts={self.k:{'state':'ISSUER_ATTEMPT_PENDING_INDEPENDENT_READBACK'}}
 def test_pending_current_proof_observed(self):
  with patch.object(m,'verify_enrolled'),patch.object(m,'host_status',return_value={'verified':True,'state':'HOST_PROOF_VERIFIED_NATIVE_EXECUTOR_PENDING'}),patch.object(m,'cmd') as cmd,patch.object(m,'atomic') as atomic:
   r=m.recover(self.row,self.scopes,self.attempts);self.assertEqual(r['state'],'AMBIGUOUS_PREVIOUS_ISSUER_ATTEMPT_HOLD');self.assertTrue(r['existing_host_proof_current']);self.assertIn(self.k,self.attempts);cmd.assert_not_called();atomic.assert_not_called()
 def test_pending_missing_proof_no_replay(self):
  with patch.object(m,'verify_enrolled'),patch.object(m,'host_status',return_value={'state':'DENIED','reason':'HOST_PROOF_NOT_FOUND'}),patch.object(m,'cmd') as cmd:
   self.assertFalse(m.recover(self.row,self.scopes,self.attempts)['existing_host_proof_current']);cmd.assert_not_called()
 def test_pending_no_grant_no_replay(self):
  row=dict(self.row,original_persistent_full_wpcli_grants=0,original_matched_active_transport_grant_pairs=0)
  with patch.object(m,'cmd') as cmd:self.assertEqual(m.recover(row,self.scopes,self.attempts)['state'],'AMBIGUOUS_PREVIOUS_ISSUER_ATTEMPT_HOLD');cmd.assert_not_called()
 def test_unrelated_hold_does_not_block_existing_read(self):
  with patch.object(m,'verify_enrolled'),patch.object(m,'host_status',return_value={'verified':True,'state':'HOST_PROOF_VERIFIED_NATIVE_EXECUTOR_PENDING'}),patch.object(m,'cmd') as cmd:
   self.assertEqual(m.recover(self.row,self.scopes,{'other:production':{}})['state'],'ORIGINAL_SIGNED_HOST_PROOF_CURRENT');cmd.assert_not_called()
 def test_timeout_preserves_marker(self):
  plan={'state':'INDEPENDENT_HOST_SITE_PROOF_READY','company':'example','environment':'production','original_persistent_305_pair_verified':True}
  with patch.object(m,'verify_enrolled'),patch.object(m,'host_status',return_value={'state':'DENIED','reason':'HOST_PROOF_NOT_FOUND'}),patch.object(m,'atomic') as atomic,patch.object(m,'cmd',side_effect=[plan,m.subprocess.TimeoutExpired('fixture',1)]):
   attempts={};self.assertRaises(m.subprocess.TimeoutExpired,m.recover,self.row,self.scopes,attempts);self.assertEqual(attempts[self.k]['state'],'HOST_PROOF_ATTEMPT_PENDING_INDEPENDENT_READBACK');self.assertEqual(atomic.call_count,1)
 def test_verified_success_removes_only_own_marker(self):
  plan={'state':'INDEPENDENT_HOST_SITE_PROOF_READY','company':'example','environment':'production','original_persistent_305_pair_verified':True};success={'state':'HOST_PROOF_VERIFIED_NATIVE_EXECUTOR_PENDING','verified':True};attempts={'other:production':{}}
  with patch.object(m,'verify_enrolled'),patch.object(m,'host_status',side_effect=[{'state':'DENIED','reason':'HOST_PROOF_NOT_FOUND'},success]),patch.object(m,'atomic') as atomic,patch.object(m,'cmd',side_effect=[plan,success]):
   self.assertTrue(m.recover(self.row,self.scopes,attempts)['host_proof_renewed']);self.assertEqual(attempts,{'other:production':{}});self.assertEqual(atomic.call_count,2)
if __name__=='__main__':unittest.main(verbosity=2)
