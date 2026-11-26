import sys,unittest
from pathlib import Path
sys.path.insert(0,str(Path(__file__).resolve().parents[1]))
from database_backup_capacity_review import review
class CapacityTests(unittest.TestCase):
    def setUp(self):
        self.p={'contract':'mad4b.database.transactional-backup-plan.v1','target':{'company':'fixture'},'target_sha256':'a'*64,'snapshot_sha256':'b'*64,'hold_budget_seconds':30,'authorizing':False,'execution_authorized':False}
        self.i={'contract':'mad4b.database.instance-impact-review.v1','target':self.p['target'],'native_target_sha256':'a'*64,'snapshot_sha256':'b'*64,'authorizing':False,'scopes':{'TARGET':{'data_bytes_estimate':100,'index_bytes_estimate':50}}}
        self.c={'contract':'mad4b.hub.adaptive-concurrency.v1','global_scope':'site_all_batches_all_executors','never_preempts_running_tasks':True,'effective':2,'maximum':2}
        self.s={'contract':'mad4b.database.storage-observation.v1','available_bytes':1000,'total_bytes':2000,'available_inodes':100,'observed_epoch':1,'authorizing':False}
        self.m={'estimated_dump_bytes':101,'estimated_restore_bytes':150,'capture_bytes_per_second':10,'coordination_seconds':4,'reserve_bytes':100,'maximum_hold_seconds':30}
    def run_review(self,m=None):return review(self.p,self.i,self.c,self.s,m)
    def test_observation_not_reservation(self):
        r=self.run_review();self.assertEqual(r['state'],'MEASUREMENT_REQUIRED');self.assertIsNone(r['observed_worker_headroom']);self.assertFalse(r['execution_admitted'])
    def test_zero_capacity(self):
        self.c['effective']=0;self.assertEqual(self.run_review()['state'],'DEFERRED_ORIGINAL_CAPACITY_ZERO')
    def test_occupied(self):
        self.c['observed_active_tasks']=2;self.assertEqual(self.run_review()['state'],'DEFERRED_OBSERVED_CAPACITY_OCCUPIED')
    def test_zero_storage(self):
        self.s['available_inodes']=0;self.assertEqual(self.run_review()['state'],'DEFERRED_NO_STORAGE_HEADROOM')
    def test_model(self):
        r=self.run_review(self.m);self.assertEqual(r['scenario']['estimated_hold_seconds'],15);self.assertEqual(r['state'],'SCENARIO_FITS_NOT_ADMISSION');self.assertFalse(r['hold_budget_qualified'])
    def test_duration_exceeds(self):
        self.m['capture_bytes_per_second']=1;self.assertEqual(self.run_review(self.m)['state'],'SCENARIO_EXCEEDS_DECLARED_BUDGET')
    def test_storage_exceeds(self):
        self.m['reserve_bytes']=1000;self.assertEqual(self.run_review(self.m)['state'],'SCENARIO_EXCEEDS_DECLARED_BUDGET')
    def test_context_changed(self):
        self.i['snapshot_sha256']='c'*64
        with self.assertRaisesRegex(ValueError,'CONTEXT_MISMATCH'):self.run_review()
    def test_invalid_capacity(self):
        self.c['effective']=3
        with self.assertRaises(ValueError):self.run_review()
    def test_invalid_scenario(self):
        self.m['capture_bytes_per_second']=0
        with self.assertRaises(ValueError):self.run_review(self.m)
    def test_invalid_storage(self):
        self.s['available_bytes']=2001
        with self.assertRaises(ValueError):self.run_review()
