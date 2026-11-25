"""Actual filesystem tests on private temporary directories only."""
import hashlib,os,stat,tempfile,unittest
from pathlib import Path
from unittest.mock import patch
import host_source_create_filesystem as fs

@unittest.skipUnless(os.geteuid()==0,'root ownership acceptance requires root fixture')
class AtomicCreateTests(unittest.TestCase):
    def setUp(self):
        self.tmp=tempfile.TemporaryDirectory(prefix='mad4b-create-fs-')
        self.addCleanup(self.tmp.cleanup)
        self.root=Path(self.tmp.name)
        self.fd=os.open(self.root,os.O_RDONLY|os.O_DIRECTORY|os.O_NOFOLLOW)
        self.addCleanup(os.close,self.fd)
        self.data=b'print("fixture")\n'
        self.sha=hashlib.sha256(self.data).hexdigest()
    def create(self,name='new.py'):
        return fs._atomic_create(self.fd,name,self.data,self.sha)
    def test_real_atomic_create_and_readback(self):
        proof=self.create()
        self.assertEqual((self.root/'new.py').read_bytes(),self.data)
        self.assertEqual(stat.S_IMODE((self.root/'new.py').stat().st_mode),0o600)
        self.assertTrue(fs._verify_created(self.fd,'new.py',proof))
        self.assertEqual(sorted(p.name for p in self.root.iterdir()),['new.py'])
    def test_existing_file_not_overwritten(self):
        p=self.root/'new.py';p.write_bytes(b'keep')
        with self.assertRaises(FileExistsError):self.create()
        self.assertEqual(p.read_bytes(),b'keep')
        self.assertEqual(len(list(self.root.iterdir())),1)
    def test_dangling_symlink_not_overwritten(self):
        p=self.root/'new.py';p.symlink_to('missing')
        with self.assertRaises(FileExistsError):self.create()
        self.assertTrue(p.is_symlink())
    def test_invalid_source_hash_no_file(self):
        with self.assertRaisesRegex(ValueError,'SOURCE_INVALID'):
            fs._atomic_create(self.fd,'new.py',self.data,'0'*64)
        self.assertFalse(list(self.root.iterdir()))
    def test_bad_path_denied(self):
        with self.assertRaisesRegex(ValueError,'BASENAME_INVALID'):self.create('../outside')
    def test_exact_rollback(self):
        proof=self.create()
        self.assertTrue(fs._rollback_created(self.fd,'new.py',proof))
        self.assertFalse((self.root/'new.py').exists())
    def test_changed_bytes_refuse_rollback(self):
        proof=self.create();p=self.root/'new.py';p.write_bytes(b'other')
        with self.assertRaisesRegex(ValueError,'READBACK_DRIFT'):fs._rollback_created(self.fd,'new.py',proof)
        self.assertEqual(p.read_bytes(),b'other')
    def test_replaced_inode_same_bytes_refuse_rollback(self):
        proof=self.create();p=self.root/'new.py';p.rename(self.root/'old.py')
        p.write_bytes(self.data);p.chmod(0o600)
        with self.assertRaisesRegex(ValueError,'READBACK_DRIFT'):fs._rollback_created(self.fd,'new.py',proof)
        self.assertTrue(p.exists())
    def test_post_link_sync_failure_is_uncertain_no_replay(self):
        real=os.fsync
        def fail_directory(fd):
            if stat.S_ISDIR(os.fstat(fd).st_mode):raise OSError('fixture sync failed')
            return real(fd)
        with patch.object(fs.os,'fsync',side_effect=fail_directory):
            with self.assertRaisesRegex(fs.CreateUncertain,'EFFECT_UNCONFIRMED'):self.create()
        self.assertEqual((self.root/'new.py').read_bytes(),self.data)
        with self.assertRaises(FileExistsError):self.create()
    def test_untrusted_directory_denied(self):
        self.root.chmod(0o755)
        with self.assertRaisesRegex(ValueError,'DIRECTORY_NOT_ROOT_PRIVATE'):self.create()
        self.assertFalse(list(self.root.iterdir()))
    def test_hardlink_drift_refuses_rollback(self):
        proof=self.create();os.link(self.root/'new.py',self.root/'other.py')
        with self.assertRaisesRegex(ValueError,'NOT_EXACT_PRIVATE_REGULAR'):fs._rollback_created(self.fd,'new.py',proof)
        self.assertTrue((self.root/'new.py').exists())
