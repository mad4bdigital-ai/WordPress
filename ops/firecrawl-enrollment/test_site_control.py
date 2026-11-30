import unittest
from site_control import canonical_origin, evidence_path, evidence_value, verify_evidence

class SiteControlTests(unittest.TestCase):
    def test_valid_domain(self):
        self.assertEqual(canonical_origin('https://travel.example.com'),'https://travel.example.com')

    def test_reject_unsafe_origins(self):
        for value in ('http://travel.example.com','https://localhost','https://127.0.0.1',
                      'https://10.0.0.2','https://travel.example.com:8443',
                      'https://user:pass@travel.example.com','https://travel.example.com/admin',
                      'https://travel.example.com/?x=1','https://travel.example.com#frag',
                      'https://travel.example.com.evil.test','https://example.com@127.0.0.1'):
            with self.subTest(value=value), self.assertRaises(ValueError): canonical_origin(value)

    def test_evidence_is_installation_bound(self):
        key=b'a'*32
        eid='A'*24
        evidence=evidence_value(eid,key).encode()
        self.assertTrue(verify_evidence(eid,key,evidence+b'\n'))
        self.assertFalse(verify_evidence(eid,b'b'*32,evidence))
        self.assertFalse(verify_evidence('B'*24,key,evidence))
        self.assertFalse(verify_evidence(eid,key,evidence+b'extra'))
        self.assertEqual(evidence_path(eid),'/.well-known/mad4b-enrollment/'+eid)

if __name__=='__main__': unittest.main()
