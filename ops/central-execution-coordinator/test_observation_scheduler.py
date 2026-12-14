import unittest
from unittest.mock import patch
import optional_wpcli_scheduler as s

class Observations(unittest.TestCase):
    def test_migrate_keeps_existing_pending(self):
        rows={'source':{'due':1,'pending':{'at':1}},'wayfa':{'due':2},'faore':{'due':3}}
        with patch.object(s,'report_ns',return_value=None):s.init_observation_rows(rows,100)
        self.assertEqual(set(rows),set(s.TASKS))
        self.assertEqual(rows['source']['pending'],{'at':1})
        self.assertEqual(rows['identity']['due'],100)
    def test_dependency_order_never_clears_backoff(self):
        rows={k:{'due':1000} for k in s.TASKS}
        rows['authority_evidence']['due']=10
        rows['identity']['retry_after']=200
        with patch.object(s,'report_ns',return_value=None):
            order,blocked=s.dependency_order(rows,100)
        self.assertEqual(set(blocked['authority_evidence']),{'identity','native_contract','self_healing'})
        self.assertNotIn('authority_evidence',order)
        self.assertNotIn('identity',order)
        self.assertEqual(rows['identity']['retry_after'],200)
    def test_transitive_stale_dependency(self):
        rows={k:{'due':1000} for k in s.TASKS}
        rows['authority_evidence']['due']=1
        with patch.object(s,'report_ns',return_value=None):
            order,blocked=s.dependency_order(rows,100)
        self.assertIn('self_healing',blocked)
        self.assertNotIn('self_healing',order)
        self.assertIn('identity',order)
    def test_fresh_dependencies(self):
        rows={k:{'due':1000} for k in s.TASKS}
        rows['authority_evidence']['due']=10
        with patch.object(s,'report_ns',return_value=100000000000):
            order,blocked=s.dependency_order(rows,100)
        self.assertEqual(order,['authority_evidence']);self.assertEqual(blocked,{})
    def test_starved_task_goes_first_when_eligible(self):
        rows={k:{'due':5000} for k in s.TASKS}
        rows['host_scope']['due']=1;rows['faore']['due']=1900
        with patch.object(s,'report_ns',return_value=None):
            order,_=s.dependency_order(rows,2000)
        self.assertEqual(order[0],'host_scope')
    def test_skip_or_unchanged_report_never_success(self):
        row={'due':1,'pending':{'at':10,'marker':'1'}}
        unit={'active':'inactive','marker':'2','result':'success','status':'0','started':'9'}
        s.outcome(row,unit,20,900,{'success':True},False)
        self.assertEqual(row['last_outcome'],'deferred_or_failed')
        self.assertEqual(row['due'],1)
        self.assertGreater(row['retry_after'],20)
    def test_report_advanced_success(self):
        row={'due':1,'pending':{'at':10,'marker':'1'}}
        unit={'active':'inactive','marker':'2','result':'success','status':'0','started':'9'}
        s.outcome(row,unit,20,900,{'success':True},True)
        self.assertEqual(row['last_outcome'],'completed')
        self.assertEqual(row['due'],920)
if __name__=='__main__':unittest.main()
