import pathlib
import sys
import unittest
sys.path.insert(0,str(pathlib.Path(__file__).resolve().parents[1]))
from architecture_review import bind_claims

class ClaimBindingTest(unittest.TestCase):
    def test_bind_without_self_reference(self):
        doc={'claims':[{'resource':'option:x','owner_placement':'placement:a'}]}
        result=bind_claims(doc,'a'*40,'claims.json')
        self.assertEqual(result['source_commit'],'a'*40)
        self.assertEqual(result['provenance']['path'],'claims.json')
        self.assertNotIn('source_commit',doc)
    def test_reject_mismatch_and_invalid(self):
        with self.assertRaises(ValueError): bind_claims({'source_commit':'b'*40,'claims':[]},'a'*40,'claims.json')
        with self.assertRaises(ValueError): bind_claims({'claims':[{}]},'a'*40,'claims.json')
