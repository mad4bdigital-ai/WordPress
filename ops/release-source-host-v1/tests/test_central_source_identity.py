import sys
import unittest
from pathlib import Path
from unittest.mock import patch
sys.path.insert(0, str(Path(__file__).resolve().parents[1]))
import central_source_identity as s
class Identity(unittest.TestCase):
 def test_dynamic_selection_non_authorizing(self):
  repo=Path('/fixture/repo');head='a'*40
  request={'type':'local_integration','reference':'selected-branch','authorizing':False}
  site={'request':request,'origin':'https://tours.dev.mad4b.com','enrolled':True,'site_uuid':'fixture','profile_digest':'fixture'}
  with patch.object(s.pre,'load_host_config',return_value={'repo':str(repo),'toursdev':'/fixture/site'}),patch.object(s.read,'repository',return_value=repo),patch.object(s.worker,'request_for',return_value=site),patch.object(s.pre,'source_identity',return_value=({'immutable_git_sha':head},{'fixture.php':b'fixture'},None)),patch.object(s.read,'git',side_effect=[head.encode(),b'b'*40]),patch.object(s.pre,'branch_name',side_effect=lambda x:x),patch.object(s.pre,'inventory_digest',return_value='c'*64):
   x=s.observe();self.assertEqual(x['integration_ref'],'refs/heads/selected-branch');self.assertEqual(x['resolved_commit'],head);self.assertFalse(x['release_authorized'])
 def test_no_selection_and_wrong_origin(self):
  repo=Path('/fixture/repo')
  with patch.object(s.pre,'load_host_config',return_value={'repo':str(repo)}),patch.object(s.read,'repository',return_value=repo),patch.object(s.worker,'request_for',side_effect=[None,{'request':{},'origin':'https://other.invalid','enrolled':True}]):
   with self.assertRaisesRegex(s.read.SourceReadError,'unselected'):s.observe()
   with self.assertRaisesRegex(s.read.SourceReadError,'identity_mismatch'):s.observe()
 def test_exact_update_target_is_not_silently_rebound(self):
  repo=Path('/fixture/repo');head='a'*40
  request={'type':'local_integration','reference':'selected-branch','authorizing':False,
           'purpose':'local_technical_review','target_commit':'b'*40}
  site={'request':request,'origin':'https://tours.dev.mad4b.com','enrolled':True,'site_uuid':'fixture','profile_digest':'fixture'}
  with patch.object(s.pre,'load_host_config',return_value={'repo':str(repo),'toursdev':'/fixture/site'}),patch.object(s.read,'repository',return_value=repo),patch.object(s.worker,'request_for',return_value=site),patch.object(s.pre,'source_identity',return_value=({'immutable_git_sha':head},{'fixture.php':b'fixture'},None)),patch.object(s.read,'git',side_effect=[head.encode(),b'b'*40]),patch.object(s.pre,'branch_name',side_effect=lambda x:x),patch.object(s.pre,'inventory_digest',return_value='c'*64):
   with self.assertRaisesRegex(s.read.SourceReadError,'local_update_target_changed'):s.observe()
   request['target_commit']=head
   x=s.observe();self.assertEqual(x['resolved_commit'],head);self.assertFalse(x['release_authorized'])
if __name__=='__main__':unittest.main()
