import sys
from pathlib import Path
import unittest
from unittest.mock import patch
sys.path.insert(0,str(Path(__file__).resolve().parents[1]))
import host_worker as w

class RefreshTests(unittest.TestCase):
 def setUp(self):
  self.req={'type':'local_integration','reference':'fix/discovered-branch'}
  self.sha='a'*40
  self.prev={'request_sha':'request','source_sha':self.sha,'processed_at':100,'signed':False,'status':'NEEDS_RECONCILIATION'}
 def test_current_within_cooldown(self):
  self.assertTrue(w.reuse_previous(self.prev,'request',self.sha,101))
 def test_head_change_invalidates_cooldown(self):
  self.assertFalse(w.reuse_previous(self.prev,'request','b'*40,101))
 def test_different_request(self):
  self.assertFalse(w.reuse_previous(self.prev,'other',self.sha,101))
 def test_force(self):
  self.assertFalse(w.reuse_previous(self.prev,'request',self.sha,101,True))
 def test_periodic_full_preflight_retained(self):
  self.assertFalse(w.reuse_previous(self.prev,'request',self.sha,1900))
 def test_future_marker(self):
  self.assertFalse(w.reuse_previous(self.prev,'request',self.sha,99))
 def test_signed_age_unchanged(self):
  self.prev['signed']=True
  self.assertFalse(w.reuse_previous(self.prev,'request',self.sha,600))
 def test_source_head_from_actual_ref(self):
  with patch.object(w.pre,'branch_name',return_value=self.req['reference']),patch.object(w.pre,'command',return_value=self.sha.encode()) as cmd:
   self.assertEqual(w.observe_local_source(self.req,{'repo':'/fixture/repo'}),self.sha)
   self.assertEqual(cmd.call_args.args[0][-1],'refs/heads/fix/discovered-branch^{commit}')
 def test_observation_not_authority(self):
  r=w.source_observation(self.req,'request',self.sha,self.prev,101)
  self.assertTrue(r['report_current']);self.assertFalse(r['authorizing'])
  self.assertTrue(r['observation_only'])
 def test_report_from_old_commit_stale(self):
  r=w.source_observation(self.req,'request','b'*40,self.prev,101)
  self.assertFalse(r['report_current'])
 def test_old_request_not_current(self):
  self.assertFalse(w.source_observation(self.req,'other',self.sha,self.prev,101)['report_current'])
 def test_other_source_unchanged(self):
  self.assertIsNone(w.observe_local_source({'type':'github_master'},{}))
