import unittest
from pathlib import Path
from unified_source_inventory import classify,guard_fields,sha
class SourceTests(unittest.TestCase):
 def test_match(self):self.assertEqual(classify('a','a'),'matches_pinned_reference')
 def test_drift(self):self.assertEqual(classify('a','b'),'different_requires_review')
 def test_pin_extract(self):
  x=guard_fields(('guard.CORE=Path("/a")\nguard.VETTED=Path(__file__).resolve().parents[1]/"candidates/a"\nguard.EXPECTED_NEW="'+'a'*64+'"').encode(),Path('/tmp/scripts/guard.py'));self.assertEqual(x['VETTED'],Path('/tmp/candidates/a'))
 def test_reject_dynamic(self):
  with self.assertRaises(ValueError):guard_fields(b'guard.CORE=run()',Path('/tmp/a'))
 def test_sha(self):self.assertEqual(sha(b'abc'),'ba7816bf8f01cfea414140de5dae2223b00361a396177a9cb410ff61f20015ad')
if __name__=='__main__':unittest.main()

class OriginalSelectionTests(unittest.TestCase):
 def fixture(self, head='b'*40):
  from unittest.mock import Mock
  source={'type':'local_integration','repository':'mad4bdigital-ai/WordPress','origin_verified':'host_git_ref','reference':'fix/actual-ref','immutable_git_sha':'a'*40}
  e={'contract':'mad4b.release-source-selection-status.v1','receipt_integrity_verified':True,'production_deployment_allowed':False,'preflight_status':'NEEDS_RECONCILIATION','selected_source':source}
  return Mock(return_value=(Path('/fixture/repo'),e)),Mock(side_effect=lambda args: '' if args[-2:]==['remote','-v'] else head)
 def test_stale_receipt_observed_not_promoted(self):
  from unified_source_inventory import source_observation
  read,cmd=self.fixture();r=source_observation(read,cmd)
  self.assertEqual(r['source_selection_state'],'SOURCE_PREFLIGHT_REFRESH_REQUIRED');self.assertFalse(r['selected_checkout_verified']);self.assertFalse(r['release_authorized'])
 def test_current_receipt_is_not_artifact(self):
  from unified_source_inventory import source_observation
  read,cmd=self.fixture('a'*40);r=source_observation(read,cmd)
  self.assertTrue(r['head_matches_candidate']);self.assertIsNone(r['selected_artifact_sha256']);self.assertFalse(r['selected_checkout_verified'])
  self.assertIn('refs/heads/fix/actual-ref^{commit}',cmd.call_args.args[0])
 def test_invalid_receipt_rejected(self):
  from unified_source_inventory import source_observation
  read,cmd=self.fixture();read.return_value[1]['receipt_integrity_verified']=False
  with self.assertRaises(ValueError):source_observation(read,cmd)
  cmd.assert_not_called()
 def test_ref_movement_rejected(self):
  from unified_source_inventory import source_observation
  read,cmd=self.fixture();cmd.side_effect=['a'*40,'','b'*40]
  with self.assertRaisesRegex(ValueError,'source_changed'):source_observation(read,cmd)
