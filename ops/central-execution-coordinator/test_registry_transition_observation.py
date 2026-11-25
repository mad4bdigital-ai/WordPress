import unittest
from registry_transition_observation import classify,observe,EXPECTED
class Tests(unittest.TestCase):
 def setUp(self):self.e={'contract':'mad4b.original305.registry-transition-incident-evidence.v1','authorizing':False,'release_authorized':False,'original_v8_index':{'sha256':EXPECTED},'v85_index':{'sha256':'b'},'v87_index':{'sha256':'c'},'hold_sha256':'h','original_manifest_digests_preserved':True,'current_manifest_digests_verified':6}
 def test_documented_never_authorizes(self):
  r=classify(self.e,EXPECTED,'b','c','h');self.assertTrue(r['state'].startswith('DOCUMENTED_'));self.assertFalse(r['automatic_retry_allowed']);self.assertFalse(r['authorization_conferred'])
 def test_changed_registry(self):self.assertEqual(classify(self.e,EXPECTED,'b','new','h')['state'],'REGISTRY_TRANSITION_EVIDENCE_UNVERIFIED')
 def test_changed_hold(self):self.assertEqual(classify(self.e,EXPECTED,'b','c','new')['state'],'REGISTRY_TRANSITION_EVIDENCE_UNVERIFIED')
 def test_bad_baseline(self):self.assertEqual(classify(self.e,'new','b','c','h')['state'],'REGISTRY_TRANSITION_EVIDENCE_UNVERIFIED')
 def test_authorizing_evidence_rejected(self):
  self.e['authorizing']=True;self.assertEqual(classify(self.e,EXPECTED,'b','c','h')['state'],'REGISTRY_TRANSITION_EVIDENCE_UNVERIFIED')
 def test_missing(self):
  def missing(p):raise FileNotFoundError()
  r=observe(missing);self.assertEqual(r['state'],'REGISTRY_TRANSITION_EVIDENCE_UNAVAILABLE');self.assertFalse(r['authorization_conferred'])
if __name__=='__main__':unittest.main()
