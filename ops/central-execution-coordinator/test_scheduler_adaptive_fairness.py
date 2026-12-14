import unittest
from unittest.mock import patch
import optional_wpcli_scheduler as s

class AdaptiveFairness(unittest.TestCase):
    def test_starved_rotation_preserves_due(self):
        rows={'faore':{'due':1},'host_scope':{'due':100},'source':{'due':200}}
        self.assertEqual(s.choose(rows,5000),'faore')
        s.note_retry(rows['faore'],5000,'worker_failed')
        self.assertEqual(s.choose(rows,5300),'host_scope')
        self.assertEqual(rows['faore']['due'],1)
        s.note_retry(rows['host_scope'],5300,'resource_deferred')
        self.assertEqual(s.choose(rows,5400),'source')

    def test_bounded_worker_backoff(self):
        row={'due':1,'deferrals':10014}
        for i,delay in enumerate([300,600,1200,2400,3600,3600]):
            s.note_retry(row,10000+i,'worker_failed')
            self.assertEqual(row['retry_after'],10000+i+delay)
        self.assertEqual(row['deferrals'],10020)
        self.assertEqual(row['due'],1)

    def test_resource_backoff_and_change_reason(self):
        row={'due':1}
        for delay in (90,180,300,300):
            s.note_retry(row,100,'resource_deferred')
            self.assertEqual(row['retry_after'],100+delay)
        s.note_retry(row,100,'worker_failed')
        self.assertEqual(row['retry_after'],400)
        self.assertEqual(row['retry_streak'],1)

    def test_backoff_pending_and_dependency_preserved(self):
        rows={k:{'due':5000} for k in s.TASKS}
        rows['faore']={'due':1,'retry_after':6000}
        rows['host_scope']={'due':1,'pending':{'at':100}}
        rows['authority_evidence']={'due':1}
        rows['identity']['retry_after']=6000
        with patch.object(s,'report_ns',return_value=None):
            order,blocked=s.dependency_order(rows,5500)
        for k in ('faore','host_scope','authority_evidence','identity'):
            self.assertNotIn(k,order)
        self.assertIn('authority_evidence',blocked)
        self.assertEqual(rows['identity']['retry_after'],6000)

    def test_completion_classification(self):
        for result,status,kind in [('exec-condition','0','resource_deferred'),
          ('success','75','slot_busy'),('exit-code','2','worker_failed'),
          ('timeout','1','worker_failed'),('success','0','completed')]:
            self.assertEqual(s.completion_kind(result,status),kind)

    def test_failure_receipt_survives_unit_gc(self):
        row={'due':1,'pending':{'at':10,'marker':'0'}}
        unit={'active':'inactive','marker':'0','result':'success','status':'0','started':'0'}
        s.outcome(row,unit,20,300,{'success':False,'kind':'worker_failed'})
        self.assertEqual(row['retry_kind'],'worker_failed')
        self.assertEqual(row['retry_after'],320)
        self.assertEqual(row['due'],1)

    def test_success_clears_retry_but_not_history_of_attempt(self):
        row={'due':1,'pending':{'at':10,'marker':'1'},'retry_streak':5,
             'retry_kind':'worker_failed','last_attempt':10,'deferrals':5}
        unit={'active':'inactive','marker':'2','result':'success','status':'0','started':'9'}
        s.outcome(row,unit,20,300)
        self.assertNotIn('retry_kind',row)
        self.assertNotIn('retry_streak',row)
        self.assertEqual(row['last_attempt'],10)
        self.assertEqual(row['retry_after'],0)
        self.assertEqual(row['due'],320)

    def test_unchanged_evidence_is_not_success(self):
        row={'due':1,'pending':{'at':10,'marker':'1'}}
        unit={'active':'inactive','marker':'2','result':'success','status':'0','started':'9'}
        s.outcome(row,unit,20,300,{'success':True,'kind':'completed'},False)
        self.assertEqual(row['retry_kind'],'evidence_not_advanced')
        self.assertEqual(row['due'],1)

    def test_no_new_permission_or_worker(self):
        self.assertEqual(len(s.TASKS),10)
        self.assertEqual(set(s.TASKS),set(s.PERIODS))
        self.assertEqual(s.RETRY_POLICY['worker_failed'],(300,3600))

if __name__=='__main__':unittest.main()
