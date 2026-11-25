"""Read-only observations against actual isolated filesystem states."""
import json,os,unittest
from unittest.mock import patch
import host_source_create_filesystem as fs
import host_source_create_recovery as recovery
import test_host_source_create_filesystem as fixtures

class Interrupted(BaseException):pass

@unittest.skipUnless(os.geteuid()==0,'root ownership acceptance requires root fixture')
class RecoveryTests(unittest.TestCase):
    setUp=fixtures.AtomicCreateTests.setUp
    create=fixtures.AtomicCreateTests.create
    def observe(self):
        return recovery.observe(self.fd,self.jfd,self.plan,'new.py',self.sha)
    def assert_state(self,state):
        r=self.observe()
        self.assertEqual(r['state'],state)
        for k in ('publication_authorized','automatic_retry_allowed','original_313_signed_receipt','mutation_performed'):
            self.assertFalse(r[k])
    def test_missing_journal_is_not_retry_permission(self):
        self.assert_state('RECOVERY_REQUIRED')
        self.assertEqual(self.observe()['reason'],'PREPARED_RECORD_UNAVAILABLE')
    def test_interrupt_before_link_staged_only(self):
        with patch.object(fs.os,'link',side_effect=Interrupted):
            with self.assertRaises(Interrupted):self.create()
        self.assert_state('STAGED_ONLY_OBSERVED')
        self.assertEqual(len(list(self.root.iterdir())),1)
    def test_interrupt_after_link_two_names(self):
        real=fs.os.unlink
        def interrupt(name,*args,**kwargs):
            if name.startswith('.mad4b-create-'):raise Interrupted()
            return real(name,*args,**kwargs)
        with patch.object(fs.os,'unlink',side_effect=interrupt):
            with self.assertRaises(Interrupted):self.create()
        self.assert_state('TWO_LINKS_OBSERVED')
        self.assertEqual(len(list(self.root.iterdir())),2)
    def test_expected_target(self):
        self.create();self.assert_state('EXPECTED_TARGET_OBSERVED')
    def test_both_absent_after_rollback_not_proof_never_executed(self):
        proof=self.create();fs._rollback_created(self.fd,'new.py',proof)
        self.assert_state('BOTH_NAMES_ABSENT_OBSERVED')
    def test_foreign_target_preserved(self):
        (self.root/'new.py').write_bytes(b'foreign')
        with self.assertRaises(FileExistsError):self.create()
        self.assert_state('RECOVERY_REQUIRED')
        self.assertEqual((self.root/'new.py').read_bytes(),b'foreign')
    def test_extra_link_not_accepted(self):
        self.create();os.link(self.root/'new.py',self.root/'other.py')
        self.assert_state('RECOVERY_REQUIRED')
    def test_wrong_digest_not_accepted(self):
        self.create()
        r=recovery.observe(self.fd,self.jfd,self.plan,'new.py','0'*64)
        self.assertEqual(r['reason'],'PREPARED_BINDING_MISMATCH')
    def test_bad_journal_rejected(self):
        self.create();p=next(self.journal.iterdir())
        p.write_text('{"name":"a","name":"b"}')
        self.assert_state('RECOVERY_REQUIRED')
    def test_same_content_new_inode_not_accepted(self):
        self.create();p=self.root/'new.py';p.rename(self.root/'old.py')
        p.write_bytes(self.data);p.chmod(0o600)
        self.assert_state('RECOVERY_REQUIRED')
