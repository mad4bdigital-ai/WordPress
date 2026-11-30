import subprocess,tempfile,unittest
from pathlib import Path
from unittest.mock import patch
import source_preflight as pre
import host_worker as worker

class LocalReferenceTests(unittest.TestCase):
 def test_real_history_membership(self):
  with tempfile.TemporaryDirectory() as td:
   repo=Path(td)
   def git(*args):return subprocess.check_output(['git','-C',td,*args],stderr=subprocess.DEVNULL).decode().strip()
   git('init','-b','main');git('config','user.email','fixture@example.invalid');git('config','user.name','Fixture')
   git('commit','--allow-empty','-m','base');base=git('rev-parse','HEAD')
   git('checkout','-b','other');git('commit','--allow-empty','-m','other');other=git('rev-parse','HEAD')
   git('checkout','main');git('commit','--allow-empty','-m','next');head=git('rev-parse','HEAD')
   self.assertEqual(pre.resolve_local_reference(repo,'main'),(head,head))
   self.assertEqual(pre.resolve_local_reference(repo,'main@'+base),(base,head))
   self.assertEqual(worker.observe_local_source({'type':'local_integration','reference':'main@'+base},{'repo':td}),base)
   with self.assertRaisesRegex(pre.Blocked,'membership_unverified'):pre.resolve_local_reference(repo,'main@'+other)
   with patch.object(pre,'archive_git',return_value=({'plugin/a.php':'x'},None)) as archive:
    identity,_,_=pre.source_identity('local_integration','main@'+base,repo,{},repo)
    self.assertEqual(identity['immutable_git_sha'],base);self.assertEqual(identity['reference'],'main@'+base);archive.assert_called_once_with(repo,base,{})
 def test_unsafe_revision_expressions(self):
  for ref in ['main@HEAD','main@abc','main@'+('a'*40)+'~1','main@'+('a'*40)+'@'+('b'*40),'../main@'+('a'*40)]:
   with self.subTest(ref=ref),self.assertRaises(pre.Blocked):pre.local_reference(ref)
 def test_historical_never_signs(self):
  with patch.object(pre,'source_identity',side_effect=AssertionError('must not sign')):
   self.assertIsNone(worker.attest({},'toursdev',{'type':'local_integration','reference':'main@'+'a'*40},{},{},None))
 def test_pinned_comparison_survives_branch_advance(self):
  with patch.object(pre,'resolve_local_reference',side_effect=[('a'*40,'b'*40),('a'*40,'c'*40)]),patch.object(pre,'archive_git',return_value=({},None)):
   row,_,_=pre.source_identity('local_integration','main@'+'a'*40,Path('/fixture'),{},Path('/fixture'))
   self.assertEqual(row['immutable_git_sha'],'a'*40)
 def test_latest_head_movement_still_denied(self):
  with patch.object(pre,'resolve_local_reference',side_effect=[('b'*40,'b'*40),('c'*40,'c'*40)]),patch.object(pre,'archive_git',return_value=({},None)):
   with self.assertRaisesRegex(pre.Blocked,'moved'):pre.source_identity('local_integration','main',Path('/fixture'),{},Path('/fixture'))
 def test_pinned_membership_loss_still_denied(self):
  with patch.object(pre,'resolve_local_reference',side_effect=[('a'*40,'b'*40),pre.Blocked('local_commit_branch_membership_unverified')]),patch.object(pre,'archive_git',return_value=({},None)):
   with self.assertRaisesRegex(pre.Blocked,'membership_unverified'):pre.source_identity('local_integration','main@'+'a'*40,Path('/fixture'),{},Path('/fixture'))
