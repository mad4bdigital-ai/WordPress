import importlib.util, os, tempfile, unittest
from pathlib import Path
BASE=Path(__file__).resolve().parents[1]/'integrations'
def load(name):
 spec=importlib.util.spec_from_file_location(name,BASE/f'{name}.py');m=importlib.util.module_from_spec(spec);spec.loader.exec_module(m);return m
journal=load('registry_recovery_journal');exchange=load('rehearse_registry_directory_exchange')
def exchange_pair(active,candidate):exchange.exchange(active,candidate)
class RecoveryJournalTests(unittest.TestCase):
 def test_recovery_restores_pre_exchange_generation_and_removes_journal(self):
  with tempfile.TemporaryDirectory() as td:
   root=Path(td);active=root/'active';candidate=root/'candidate';active.mkdir(mode=0o700);candidate.mkdir(mode=0o700)
   (active/'v').write_text('old');(candidate/'v').write_text('new');record=root/'recovery.json'
   journal.write_journal(record,active,candidate);exchange.exchange(active,candidate)
   result=journal.recover_exchange(record,active,candidate,exchange_pair)
   self.assertEqual(result['state'],'ROLLED_BACK');self.assertEqual((active/'v').read_text(),'old');self.assertFalse(record.exists())
 def test_recovery_is_idempotent_when_exchange_never_happened(self):
  with tempfile.TemporaryDirectory() as td:
   root=Path(td);active=root/'active';candidate=root/'candidate';active.mkdir(mode=0o700);candidate.mkdir(mode=0o700);record=root/'recovery.json'
   journal.write_journal(record,active,candidate)
   result=journal.recover_exchange(record,active,candidate,exchange_pair)
   self.assertEqual(result['state'],'ALREADY_ACTIVE');self.assertFalse(record.exists())
 def test_ambiguous_generations_fail_closed_and_keep_journal(self):
  with tempfile.TemporaryDirectory() as td:
   root=Path(td);active=root/'active';candidate=root/'candidate';active.mkdir(mode=0o700);candidate.mkdir(mode=0o700);record=root/'recovery.json'
   journal.write_journal(record,active,candidate);moved=root/'old-active';active.rename(moved);active.mkdir(mode=0o700)
   with self.assertRaisesRegex(RuntimeError,'AMBIGUOUS'):journal.recover_exchange(record,active,candidate,exchange_pair)
   self.assertTrue(record.exists())
if __name__=='__main__':unittest.main()
