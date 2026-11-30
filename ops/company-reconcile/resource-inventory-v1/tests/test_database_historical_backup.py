import gzip,sys,tempfile,unittest
from pathlib import Path
sys.path.insert(0,str(Path(__file__).resolve().parents[1]))
from database_historical_backup import inspect_artifact,review
class HistoricalTests(unittest.TestCase):
    def setUp(self):
        self.tmp=tempfile.TemporaryDirectory();self.p=Path(self.tmp.name)/'fixture.sql.gz'
        self.p.write_bytes(gzip.compress(b'synthetic fixture'));self.p.chmod(0o600)
    def tearDown(self):self.tmp.cleanup()
    def test_historical_integrity_is_not_current_readiness(self):
        a=inspect_artifact(self.p)
        r=review({'company':'example','environment':'staging','backup_sha256':a['artifact_sha256'],
                  'backup_size_bytes':a['compressed_bytes'],'restore_import_success':True},a,'example','staging')
        self.assertTrue(r['historical_restore_success_declared'])
        self.assertFalse(r['restore_verified']);self.assertFalse(r['migration_eligible'])
    def test_corrupt_gzip(self):
        self.p.write_bytes(b'not gzip')
        with self.assertRaises(OSError):inspect_artifact(self.p)
    def test_public_artifact_rejected(self):
        self.p.chmod(0o644)
        with self.assertRaises(ValueError):inspect_artifact(self.p)
    def test_symlink_rejected(self):
        q=self.p.with_name('link');q.symlink_to(self.p)
        with self.assertRaises(OSError):inspect_artifact(q)
    def test_wrong_target(self):
        a=inspect_artifact(self.p)
        with self.assertRaises(ValueError):review({'company':'foreign','environment':'staging'},a,'example','staging')
