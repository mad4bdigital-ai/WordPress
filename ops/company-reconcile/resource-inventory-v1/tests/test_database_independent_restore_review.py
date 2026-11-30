import sys,unittest
from pathlib import Path
sys.path.insert(0,str(Path(__file__).resolve().parents[1]))
from database_independent_restore_review import review
class IndependentTests(unittest.TestCase):
    def setUp(self):
        common=('schema_sha256='+'a'*64+'\nrows_sha256='+'b'*64+'\nparent_rows=4\nchild_rows=8\nforeign_keys=1\ntable_count=2\nartifact_sha256='+'c'*64+'\n').encode()
        self.c=common+b'capture_session=5\npost_session=5\nrelease_session=5\nRESULT=FIXTURE_CAPTURE_COMPLETE\n'
        self.r=common+b'RESULT=FIXTURE_RESTORE_COMPLETE\n'
        self.a={'gzip_stream_verified':True,'artifact_sha256':'c'*64}
    def go(self):return review(self.c,self.r,'d'*64,'e'*64,self.a)
    def test_consistent(self):
        r=self.go();self.assertEqual(r['restored_rows'],12);self.assertFalse(r['authorizing']);self.assertFalse(r['live_restore_verified'])
    def test_same_instance(self):
        with self.assertRaisesRegex(ValueError,'DISTINCT'):review(self.c,self.r,'d'*64,'d'*64,self.a)
    def test_rows_changed(self):
        self.r=self.r.replace(b'child_rows=8',b'child_rows=9')
        with self.assertRaisesRegex(ValueError,'RESTORE_MISMATCH'):self.go()
    def test_schema_changed(self):
        self.r=self.r.replace(b'a'*64,b'f'*64)
        with self.assertRaisesRegex(ValueError,'RESTORE_MISMATCH'):self.go()
    def test_artifact_changed(self):
        self.a['artifact_sha256']='f'*64
        with self.assertRaisesRegex(ValueError,'ARTIFACT_MISMATCH'):self.go()
    def test_session_changed(self):
        self.c=self.c.replace(b'post_session=5',b'post_session=6')
        with self.assertRaisesRegex(ValueError,'SESSION_CHANGED'):self.go()
    def test_duplicate(self):
        self.r+=b'child_rows=8\n'
        with self.assertRaises(ValueError):self.go()
    def test_incomplete(self):
        self.r=self.r.replace(b'RESULT=FIXTURE_RESTORE_COMPLETE\n',b'')
        with self.assertRaises(ValueError):self.go()
