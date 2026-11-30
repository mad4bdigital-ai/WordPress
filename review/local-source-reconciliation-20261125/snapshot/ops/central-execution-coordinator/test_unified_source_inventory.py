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
