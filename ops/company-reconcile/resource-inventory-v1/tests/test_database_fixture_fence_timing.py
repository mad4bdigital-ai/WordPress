import sys,unittest
from pathlib import Path
sys.path.insert(0,str(Path(__file__).resolve().parents[1]))
from database_fixture_fence_timing import split_timing
from database_fence_session_review import EVENTS

class FenceTiming(unittest.TestCase):
    def setUp(self):
        common=('schema_sha256='+'a'*64+'\nrows_sha256='+'b'*64+'\nparent_rows=1\nchild_rows=2\nforeign_keys=1\ntable_count=2\nartifact_sha256='+'c'*64+'\n')
        self.clean=(common+'capture_session=42\npost_session=42\nrelease_session=42\nRESULT=FIXTURE_CAPTURE_COMPLETE\n').encode()
        self.raw=(''.join('FENCE %s 42 100.%02d\n'%(name,i*10) for i,name in enumerate(EVENTS))).encode()+self.clean
    def test_exact_measurement(self):
        clean,events=split_timing(self.raw,1)
        self.assertEqual(clean,self.clean)
        self.assertEqual(events[-1]['elapsed_seconds'],0.4)
    def test_session_change(self):
        with self.assertRaises(ValueError):split_timing(self.raw.replace(b'RELEASED 42',b'RELEASED 43'),1)
    def test_missing_event(self):
        with self.assertRaises(ValueError):split_timing(self.raw.replace(b'FENCE ACQUIRED 42 100.00\n',b''),1)
    def test_clock_drift(self):
        with self.assertRaises(ValueError):split_timing(self.raw.replace(b'100.40',b'99.40'),1)
    def test_runtime_budget(self):
        with self.assertRaises(ValueError):split_timing(self.raw,0.1)
