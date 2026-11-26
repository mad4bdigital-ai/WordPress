import base64,unittest
from cryptography.exceptions import InvalidSignature
import test_native_v3_registry_provenance as fixture
p=fixture.p
from registry_provenance_coverage import coverage

class CoverageTests(unittest.TestCase):
    def setUp(self):
        self.f=fixture.Provenance();self.f.setUp()
    def go(self,index,records,historical):
        f=self.f
        return coverage(f.census,index,f.policy,f.pins,records,historical)
    def test_genesis_does_not_retroactively_prove_unknown_index(self):
        f=self.f
        r=self.go(f.a,[],p.sha(b'older'))
        self.assertFalse(r['historical_index_covered'])
        self.assertTrue(r['current_registry_provenance_verified'])
        self.assertEqual(r['verified_transition_count'],0)
        self.assertFalse(r['authorization_conferred'])
    def test_covered_ancestor(self):
        f=self.f;x=f.doc(f.a,f.b);y=f.doc(f.b,f.c,x)
        r=self.go(f.c,[x,y],p.sha(f.b))
        self.assertEqual(r['historical_revision'],1)
        self.assertEqual(r['signed_transition_digests'],[p.digest(y)])
        self.assertFalse(r['incident_closed'])
    def test_current_genesis_has_no_transition(self):
        f=self.f;r=self.go(f.a,[],p.sha(f.a))
        self.assertTrue(r['historical_index_covered'])
        self.assertEqual(r['signed_transition_digests'],[])
    def test_tampered_chain_never_claims_coverage(self):
        f=self.f;x=f.doc(f.a,f.b)
        x['signatures']['original313']=base64.b64encode(b'x'*64).decode()
        with self.assertRaises(InvalidSignature):self.go(f.b,[x],p.sha(f.a))
    def test_missing_chain_rejected(self):
        f=self.f
        with self.assertRaises(ValueError):self.go(f.b,[],p.sha(f.a))
    def test_invalid_digest_rejected(self):
        f=self.f
        with self.assertRaisesRegex(ValueError,'HISTORICAL_REGISTRY_DIGEST_INVALID'):self.go(f.a,[],'invalid')
