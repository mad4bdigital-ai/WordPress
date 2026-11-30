import sys,unittest
from pathlib import Path
sys.path.insert(0,str(Path(__file__).resolve().parents[1]))
from scheduling_review import review
class Scheduling(unittest.TestCase):
 def job(self,name='example',due=10,count=0,source='observed_match'):
  return dict(id=name,due_at=due,last_verified_at=5,evidence_valid_until=110,deferred_count=count,source_state=source)
 def run_review(self,jobs,**kw):
  return review(jobs,100,slot_busy=kw.get('slot_busy',False),load=kw.get('load',1))
 def test_longest_wait_first(self):
  r=self.run_review([self.job('recent',90,20),self.job('older',10)])
  self.assertEqual(r['recommended_review_order'],['older','recent'])
  self.assertFalse(r['execution_performed'])
 def test_deferred_tie(self):
  self.assertEqual(self.run_review([self.job('a'),self.job('b',count=3)])['recommended_review_order'],['b','a'])
 def test_source_drift_excluded(self):
  r=self.run_review([self.job(source='drift')]);self.assertEqual(r['recommended_review_order'],[])
  self.assertEqual(r['jobs'][0]['state'],'SOURCE_REVIEW_REQUIRED')
 def test_unknown_source_excluded(self):
  self.assertEqual(self.run_review([self.job(source='unobserved')])['recommended_review_order'],[])
 def test_busy(self):
  self.assertEqual(self.run_review([self.job()],slot_busy=True)['jobs'][0]['state'],'DEFERRED_SHARED_SLOT')
 def test_load(self):
  self.assertEqual(self.run_review([self.job()],load=5.6)['jobs'][0]['state'],'DEFERRED_HOST_LOAD')
 def test_not_due(self):
  self.assertEqual(self.run_review([self.job(due=101)])['jobs'][0]['state'],'NOT_DUE')
 def test_duplicate_rejected(self):
  with self.assertRaises(ValueError):self.run_review([self.job(),self.job()])
 def test_future_evidence_rejected(self):
  with self.assertRaises(ValueError):self.run_review([dict(self.job(),last_verified_at=101)])
 def test_evidence_never_reused_implicitly(self):
  r=self.run_review([self.job()]);self.assertFalse(r['evidence_reuse_authorized']);self.assertFalse(r['jobs'][0]['execution_authorized'])
