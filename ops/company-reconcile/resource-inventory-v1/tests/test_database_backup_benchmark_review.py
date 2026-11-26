import sys,unittest
from pathlib import Path
sys.path.insert(0,str(Path(__file__).resolve().parents[1]))
from database_backup_benchmark_review import review,scenario
class BenchmarkTests(unittest.TestCase):
    def setUp(self):
        self.a='FIXTURE rows=10 logical_bytes=1000 compressed_bytes=200 capture_cs=10 fence_window_cs=12 restore_cs=20 artifact_sha256='+'a'*64+' restore_verified=true'
        self.b=self.a.replace('rows=10 ','rows=20 ').replace('logical_bytes=1000','logical_bytes=2000')
        self.end='RESULT=ISOLATED_SYNTHETIC_THROUGHPUT_VERIFIED'
    def raw(self,*lines):return ('\n'.join(lines)+'\n').encode()
    def good(self):return review(self.raw(self.a,self.b,self.end))
    def test_rate_and_overhead(self):
        r=self.good();self.assertEqual(r['min_observed_capture_rate'],9090);self.assertEqual(r['max_observed_coordination_cs'],4)
        self.assertFalse(r['hold_budget_qualified'])
    def test_missing_completion(self):
        with self.assertRaises(ValueError):review(self.raw(self.a,self.b))
    def test_duplicate(self):
        with self.assertRaises(ValueError):review(self.raw(self.a,self.a,self.end))
    def test_failed_restore(self):
        with self.assertRaises(ValueError):review(self.raw(self.a.replace('verified=true','verified=false'),self.b,self.end))
    def test_zero_time(self):
        with self.assertRaises(ValueError):review(self.raw(self.a.replace('capture_cs=10','capture_cs=0'),self.b,self.end))
    def test_fence_shorter_than_capture(self):
        with self.assertRaises(ValueError):review(self.raw(self.a.replace('fence_window_cs=12','fence_window_cs=9'),self.b,self.end))
    def test_projection(self):
        r=scenario(self.good(),5000,6000,1000,30);self.assertTrue(r['synthetic_projection_only']);self.assertEqual(r['scenario']['coordination_seconds'],1);self.assertFalse(r['live_budget_qualified'])
    def test_invalid_projection(self):
        with self.assertRaises(ValueError):scenario(self.good(),0,6000,1000,30)
