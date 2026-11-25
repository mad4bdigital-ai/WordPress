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

class BranchCatalogTests(unittest.TestCase):
 def test_discovered_actual_local_refs(self):
  with patch.object(w.pre,'command',return_value=('fix/actual\t'+'a'*40+'\tcommit\n').encode()) as cmd:
   x=w.branch_catalog({'repo':'/fixture/repo'},100)
   self.assertEqual(x['branches'],[{'reference':'fix/actual','head':'a'*40}])
   self.assertFalse(x['authorizing']);self.assertIn('refs/heads',cmd.call_args.args[0])
 def test_bad_rows_filtered(self):
  with patch.object(w.pre,'command',return_value=('fix/../bad\t'+'a'*40+'\tcommit\nother\t'+'b'*40+'\tblob').encode()):
   self.assertEqual(w.branch_catalog({'repo':'/fixture/repo'},100)['branches'],[])
 def test_duplicate_rejected(self):
  line=('fix/actual\t'+'a'*40+'\tcommit\n')
  with patch.object(w.pre,'command',return_value=(line*2).encode()):
   with self.assertRaises(w.WorkerBlocked):w.branch_catalog({'repo':'/fixture/repo'},100)
 def test_bound(self):
  rows='\n'.join('fix/ref'+str(i)+'\t'+'a'*40+'\tcommit' for i in range(1001))
  with patch.object(w.pre,'command',return_value=rows.encode()):
   with self.assertRaises(w.WorkerBlocked):w.branch_catalog({'repo':'/fixture/repo'},100)

class ComponentObservationTests(unittest.TestCase):
 def test_grouping_and_exact_count(self):
  head='a'*40
  report={'source':{'immutable_git_sha':head},'targets':{'toursdev':{'reconciliation':{'reconciliation_actions':[{'path':'plugin/includes/a.php'},{'path':'plugin/includes/b.php'},{'path':'mu/a.php'}],'reconciliation_delta_count':3,'reconciliation_plan_sha256':'b'*64}}}}
  result=w.component_observation(report,'toursdev','request',head,100)
  self.assertEqual(result['components'],{'mu':1,'plugin/includes':2})
  self.assertEqual(result['total'],3)
  self.assertFalse(result['authorizing'])
  with self.assertRaises(w.WorkerBlocked):w.component_observation(report,'toursdev','request','c'*40,100)
  report['targets']['toursdev']['reconciliation']['reconciliation_delta_count']=4
  with self.assertRaises(w.WorkerBlocked):w.component_observation(report,'toursdev','request',head,100)
