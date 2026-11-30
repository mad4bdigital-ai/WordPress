import unittest
import authority_enrollment_interface as m
class Tests(unittest.TestCase):
 def setUp(self):
  self.scope='other:staging';self.row={'site_uuid':'fixture'};self.chain={'scope':self.scope,'site_uuid':'fixture','revision':1,'signature_chain':'V2_LEDGER_313_CHECKPOINT_AND_FINAL_RECEIPT_VERIFIED','historical_chain_exhaustive':False};self.archive={'contract':'mad4b.original313.host-v134-private-archive-census.v1','write_authorized':False,'absence_of_target_v2_not_treated_as_revision_zero':True,'v2_signed_archival_chains':[self.chain],'root_archive_sha256':'a'*64}
 def run_check(self):return m.reconcile_history(self.scope,self.row,self.archive)
 def test_historical(self):r=self.run_check();self.assertEqual(r['state'],'HISTORICAL_V2_CHAIN_VERIFIED');self.assertFalse(r['current_revision_established']);self.assertFalse(r['v3_registration_verified'])
 def test_no_zero(self):self.scope='new:staging';r=self.run_check();self.assertIsNone(r['historical_chain']);self.assertFalse(r['v3_predecessor_established'])
 def test_scope(self):self.scope='other:production';self.assertIsNone(self.run_check()['historical_chain'])
 def test_uuid(self):self.row['site_uuid']='wrong';self.assertRaises(ValueError,self.run_check)
 def test_duplicate(self):self.archive['v2_signed_archival_chains'].append(self.chain);self.assertRaises(ValueError,self.run_check)
 def test_no_authority(self):self.archive['write_authorized']=True;self.assertRaises(ValueError,self.run_check)
if __name__=='__main__':unittest.main(verbosity=2)
