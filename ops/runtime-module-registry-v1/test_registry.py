import unittest,json
from registry import verify,sha,state,hints
class Tests(unittest.TestCase):
 def fixture(self):
  r=[['a.php','mad4b-platform/modules/compat/a.php']];return {'contract':'mad4b.mu-ordered-map-integrity.v1','expected_count':1,'ordered_entries':r,'ordered_entries_sha256':sha(json.dumps(r,separators=(',',':')).encode()),'by_family':{'mad4b-platform':1}}
 def test_map(self):self.assertEqual(len(verify(self.fixture())),1)
 def test_digest(self):m=self.fixture();m['ordered_entries_sha256']='0'*64;self.assertRaises(ValueError,verify,m)
 def test_family(self):m=self.fixture();m['by_family']={};self.assertRaises(ValueError,verify,m)
 def test_invalid_path(self):m=self.fixture();m['ordered_entries'][0][1]='../a.php';m['ordered_entries_sha256']=sha(json.dumps(m['ordered_entries'],separators=(',',':')).encode());self.assertRaises(ValueError,verify,m)
 def test_states(self):self.assertEqual([state(a,b) for a,b in [(0,0),(1,0),(0,1),(1,1)]],['not_observed_loaded','legacy_loaded','canonical_loaded','both_paths_loaded'])
 def test_mutation_hint(self):self.assertIn('data_mutation_review',hints(b'update_option("a",1);','compat'))
 def test_sensitive_hint(self):self.assertIn('sensitive_group_review',hints(b'<?php','authority'))
 def test_hook_hint(self):self.assertIn('hook_registration_review',hints(b'add_action("init", "callback");','presentation'))
if __name__=='__main__':unittest.main(verbosity=2)
