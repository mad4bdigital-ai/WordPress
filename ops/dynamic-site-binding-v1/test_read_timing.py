import subprocess,tempfile,unittest,os
from pathlib import Path
from read_timing import ReadTiming
class Adaptive(unittest.TestCase):
    @unittest.skipUnless(os.geteuid()==0,'root private telemetry fixture')
    def test_timeout_grows_and_success_recovers(self):
        with tempfile.TemporaryDirectory() as tmp:
            budget=ReadTiming(Path(tmp))
            seen=[]
            def fail(t):
                seen.append(t);raise subprocess.TimeoutExpired('read-only fixture',t)
            for expected in (10,20,40):
                with self.assertRaises(subprocess.TimeoutExpired):budget.run('site:a:read',10,fail)
                self.assertEqual(seen[-1],expected)
            self.assertEqual(budget.run('site:a:read',10,lambda t:t),80)
            self.assertEqual(budget.run('site:b:read',10,lambda t:t),10)
            self.assertEqual(budget.run('site:a:read',10,lambda t:t),10)
    @unittest.skipUnless(os.geteuid()==0,'root private telemetry fixture')
    def test_non_timeout_does_not_retry(self):
        with tempfile.TemporaryDirectory() as tmp:
            budget=ReadTiming(Path(tmp))
            def fail(t):raise ValueError('identity mismatch')
            with self.assertRaises(ValueError):budget.run('site:a',10,fail)
            self.assertEqual(budget.read(),{})
