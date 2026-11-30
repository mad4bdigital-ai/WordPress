import hashlib,sys,types,unittest
from pathlib import Path
from unittest.mock import patch
from test_release import release
class HelperClosure(unittest.TestCase):
 def test_load_local_modules_without_using_global_aliases(self):
  bad=types.ModuleType('canonical_source_read')
  with patch.dict(sys.modules,{'canonical_source_read':bad}):
   reader=release.canonical_source_module('canonical_source_read')
   observer=release.canonical_source_module('central_source_identity')
   self.assertIsNot(reader,bad);self.assertIsNot(observer.read,bad)
   self.assertIs(sys.modules['canonical_source_read'],bad)
   self.assertTrue(callable(observer.observe))
 def test_every_helper_including_policy_is_pinned(self):
  folder=Path(release.__file__).resolve().parents[1]/'release-source-host-v1'
  for n,h in release.CANONICAL_HELPER_PINS.items():self.assertEqual(hashlib.sha256((folder/n).read_bytes()).hexdigest(),h)
  with patch.dict(release.CANONICAL_HELPER_PINS,{'policy.json':'0'*64}):
   with self.assertRaisesRegex(release.Denied,'CANONICAL_SOURCE_DEPENDENCY_DRIFT'):release.canonical_source_module('canonical_source_read')
 def test_unrecognized_module_rejected(self):
  with self.assertRaisesRegex(release.Denied,'CANONICAL_SOURCE_MODULE_INVALID'):release.canonical_source_module('os')
if __name__=='__main__':unittest.main()
