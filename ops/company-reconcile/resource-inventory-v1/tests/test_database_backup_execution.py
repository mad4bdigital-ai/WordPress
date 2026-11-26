import gzip,os,sys,tempfile,unittest
from pathlib import Path
sys.path.insert(0,str(Path(__file__).resolve().parents[1]))
from database_backup_execution import ARTIFACT,capture,restore

class BackupExecutionTests(unittest.TestCase):
    def setUp(self):
        self.temp=tempfile.TemporaryDirectory()
        self.addCleanup(self.temp.cleanup)
        self.root=Path(self.temp.name)
        self.path=self.root/ARTIFACT
        self.raw=gzip.compress(b'synthetic data')
    def writer(self,f):
        f.write(self.raw)
        return 'capture-instance'
    def test_real_private_transfer(self):
        source,evidence=capture(self.root,self.writer)
        self.assertEqual(source,'capture-instance')
        self.assertEqual(self.path.stat().st_mode&0o777,0o600)
        self.assertEqual(restore(self.root,evidence,lambda f:gzip.decompress(f.read())),b'synthetic data')
    def test_invalid_capture(self):
        with self.assertRaises(OSError):capture(self.root,lambda f:f.write(b'not gzip'))
    def test_exclusive_capture(self):
        capture(self.root,self.writer)
        with self.assertRaises(FileExistsError):capture(self.root,self.writer)
        self.assertEqual(self.path.read_bytes(),self.raw)
    def test_private_directory(self):
        self.root.chmod(0o755)
        with self.assertRaisesRegex(ValueError,'PRIVATE_BACKUP_DIRECTORY'):capture(self.root,self.writer)
    def test_changed_artifact_before_restore(self):
        _,e=capture(self.root,self.writer)
        self.path.write_bytes(gzip.compress(b'changed'))
        with self.assertRaisesRegex(ValueError,'BEFORE_RESTORE'):
            restore(self.root,e,lambda f:self.fail('restore called'))
    def test_changed_artifact_during_restore(self):
        _,e=capture(self.root,self.writer)
        def change(f):
            self.path.write_bytes(gzip.compress(b'changed'))
        with self.assertRaisesRegex(ValueError,'DURING_RESTORE'):restore(self.root,e,change)
    def test_symlink_rejected(self):
        self.path.symlink_to(self.root/'missing')
        with self.assertRaises(FileExistsError):capture(self.root,self.writer)
    def test_restore_requires_private_artifact(self):
        _,e=capture(self.root,self.writer)
        self.path.chmod(0o644)
        with self.assertRaisesRegex(ValueError,'PRIVATE_REGULAR'):
            restore(self.root,e,lambda f:self.fail('restore called'))
