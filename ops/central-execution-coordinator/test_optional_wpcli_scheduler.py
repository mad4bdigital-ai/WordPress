import unittest
from optional_wpcli_scheduler import choose,note_event,outcome
class SchedulerTests(unittest.TestCase):
    def test_due(self):self.assertEqual(choose({'source':{'due':10},'wayfa':{'due':20}},30),'source')
    def test_no_due(self):self.assertIsNone(choose({'a':{'due':100}},10))
    def test_retry(self):self.assertEqual(choose({'a':{'due':10,'retry_after':99},'b':{'due':20}},30),'b')
    def test_pending(self):self.assertIsNone(choose({'a':{'due':10,'pending':True}},30))
    def test_event(self):
        row={'due':900,'event_seen':'old','last_success':50};note_event(row,'new',100);self.assertEqual(row['due'],170)
    def test_event_idempotent(self):
        row={'due':900,'event_seen':'same'};note_event(row,'same',10);self.assertEqual(row['due'],900)
    def test_success(self):
        row={'due':1,'pending':{'at':10,'marker':'1','event_seen':'x'},'event_seen':'x','deferrals':5};outcome(row,{'active':'inactive','marker':'2','result':'success','status':'0','started':'9'},20);self.assertEqual(row['due'],920);self.assertEqual(row['deferrals'],0)
    def test_condition_skip(self):
        row={'due':1,'pending':{'at':10,'marker':'1'}};outcome(row,{'active':'inactive','marker':'2','result':'exec-condition','status':'0','started':'0'},20);self.assertEqual(row['due'],1);self.assertEqual(row['deferrals'],1)
    def test_lock_skip(self):
        row={'due':1,'pending':{'at':10,'marker':'1'}};outcome(row,{'active':'inactive','marker':'2','result':'success','status':'75','started':'9'},20);self.assertEqual(row['last_outcome'],'deferred_or_failed')
    def test_wait(self):
        row={'due':1,'pending':{'at':10,'marker':'1'}};outcome(row,{'active':'inactive','marker':'1','result':'success','status':'0','started':'9'},20);self.assertIn('pending',row)
if __name__=='__main__':unittest.main()

class FleetTests(unittest.TestCase):
    def test_stdio_interval(self):
        row={'due':1,'pending':{'at':10,'marker':'1'}};outcome(row,{'active':'inactive','marker':'2','result':'success','status':'0','started':'9'},20,300);self.assertEqual(row['due'],320)
    def test_fleet_periods(self):
        from optional_wpcli_scheduler import TASKS,PERIODS
        self.assertEqual(set(TASKS),set(PERIODS));self.assertEqual(PERIODS['faore'],300);self.assertIsNone(TASKS['faore'][1])

class ReceiptTests(unittest.TestCase):
    def test_garbage_collected_success(self):
        row={'due':1,'pending':{'at':10,'marker':'0'}};outcome(row,{'active':'inactive','marker':'0','result':'success','status':'0','started':'0'},20,900,{'success':True});self.assertEqual(row['last_outcome'],'completed')
    def test_garbage_collected_skip(self):
        row={'due':1,'pending':{'at':10,'marker':'0'}};outcome(row,{'active':'inactive','marker':'0','result':'success','status':'0','started':'0'},20,900,{'success':False});self.assertEqual(row['last_outcome'],'deferred_or_failed')

class Original312YieldTests(unittest.TestCase):
    def test_current_renewal_only(self):
        from optional_wpcli_scheduler import renewal_window
        x={'contract':'mad4b.original312.adaptive-renewal.v1','refresh_due':True,'eligible_scopes':1,'nearest_expiry_seconds':70,'report_age_seconds':220}
        self.assertEqual(renewal_window(x,100),170)
        for k,v in [('nearest_expiry_seconds',-1),('nearest_expiry_seconds',91),('eligible_scopes',0),('report_age_seconds',301),('refresh_due',False)]:self.assertIsNone(renewal_window(dict(x,**{k:v}),100))
    def test_bounded_no_repeat(self):
        from optional_wpcli_scheduler import reserve_renewal_window
        d={};self.assertTrue(reserve_renewal_window(d,190,100));self.assertTrue(reserve_renewal_window(d,190,150));self.assertFalse(reserve_renewal_window(d,190,176));self.assertFalse(reserve_renewal_window(d,190,191));self.assertTrue(reserve_renewal_window(d,400,330))

class CycleReuseTests(unittest.TestCase):
 def test_valid_persisted_cycle_and_expiry(self):
  import tempfile,json,os
  from types import SimpleNamespace
  from pathlib import Path
  from unittest.mock import patch
  import optional_wpcli_scheduler as s
  with tempfile.TemporaryDirectory() as d:
   p=Path(d)/'state.json';r={'contract':'mad4b.optional-wpcli-scheduler.v1','inspect':False,'tasks':{k:{} for k in s.TASKS}};p.write_text(json.dumps({'contract':r['contract'],'boot':Path('/proc/sys/kernel/random/boot_id').read_text().strip(),'last_cycle_observation':{'observed_epoch':100,'result':r}}));p.chmod(0o600)
   original_fstat=os.fstat
   def fixture_stat(fd):
    st=original_fstat(fd)
    return SimpleNamespace(st_mode=st.st_mode,st_size=st.st_size,st_uid=0)
   with patch.object(s,'STATE',p),patch.object(s.os,'fstat',side_effect=fixture_stat):
    self.assertEqual(s.last_cycle(120),r)
    with self.assertRaises(ValueError):s.last_cycle(221)
    p.chmod(0o644)
    with self.assertRaisesRegex(ValueError,'untrusted_scheduler_state'):s.last_cycle(120)
    p.chmod(0o600)
   with patch.object(s,'STATE',p),patch.object(s.os,'fstat',return_value=SimpleNamespace(st_mode=p.stat().st_mode,st_size=p.stat().st_size,st_uid=1000)):
    with self.assertRaisesRegex(ValueError,'untrusted_scheduler_state'):s.last_cycle(120)
