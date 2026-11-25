import sys
import unittest
from pathlib import Path
sys.path.insert(0,str(Path(__file__).resolve().parents[1]/'tools'))
from mad4b_standing_refresh import verify_with_refresh

class Denied(ValueError): pass

class Refresh(unittest.TestCase):
    def run_case(self, proofs):
        capability = object()
        calls = []
        def read(binding, cap):
            self.assertIs(cap,capability)
            calls.append(cap)
            item=proofs.pop(0)
            if isinstance(item,Exception): raise item
            return item
        def verify(cap, proof, binding, owner, independent, *, now, production_receipt):
            self.assertIs(cap,capability)
            if proof.get('invalid'):
                raise Denied('STANDING_WRITE_SIGNATURE_INVALID')
            if proof['state']!='ACTIVE' or not now-30<=proof['observed_epoch']<=now+5:
                raise Denied('STANDING_WRITE_REVOKED_OR_STALE')
            return {'standing_capability_verified':True,'specific_write_authorized':False}
        result=verify_with_refresh(capability=capability,binding='exact-site',owner_public=b'a',
                  highwater_public=b'b',read_highwater=read,verify=verify,denied_type=Denied,clock=lambda:100)
        self.assertEqual(result['attempts'],len(calls))
        self.assertFalse(result['owner_renewal_performed'])
        self.assertFalse(result['specific_write_authorized'])
        return result
    def test_stale_then_fresh_same_entitlement(self):
        r=self.run_case([{'state':'ACTIVE','observed_epoch':69},{'state':'ACTIVE','observed_epoch':100}])
        self.assertTrue(r['standing_capability_verified'])
    def test_unavailable_then_fresh(self):
        self.assertTrue(self.run_case([TimeoutError(),{'state':'ACTIVE','observed_epoch':100}])['standing_capability_verified'])
    def test_unavailable_is_unknown_not_revoked(self):
        r=self.run_case([None,OSError()])
        self.assertEqual(r['current_entitlement_state'],'UNKNOWN')
    def test_revocation_never_retried(self):
        r=self.run_case([{'state':'REVOKED','observed_epoch':100}])
        self.assertEqual(r['attempts'],1)
        self.assertEqual(r['state'],'HIGHWATER_NOT_ACTIVE')
    def test_bad_signature_is_not_retried(self):
        with self.assertRaisesRegex(Denied,'SIGNATURE_INVALID'):
            self.run_case([{'invalid':True}])
    def test_future_proof_is_denied(self):
        with self.assertRaisesRegex(Denied,'REVOKED_OR_STALE'):
            self.run_case([{'state':'ACTIVE','observed_epoch':106}])
    def test_stale_twice_still_unknown(self):
        r=self.run_case([{'state':'ACTIVE','observed_epoch':69},{'state':'ACTIVE','observed_epoch':69}])
        self.assertEqual(r['current_entitlement_state'],'UNKNOWN')
