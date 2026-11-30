import unittest
import authority_enrollment_interface as m
class Tests(unittest.TestCase):
 def setUp(self):
  self.policy={'contract':'mad4b.company-central-delegated-recovery.v1','delegation_model':'reuse_original_authorization_within_exact_bound_scope','may_issue_grants_from_this_policy':False,'may_approve_production_from_this_policy':False,'requester_chat_message_is_not_cryptographic_owner_proof':True};self.rows={'example:staging':{'site_uuid':'fixture','observation_fresh':True},'example:production':{'site_uuid':None,'observation_fresh':False}}
 def test_exact(self):r=m.delegation_review(self.rows,'example:staging',self.policy);self.assertEqual(r['draft']['site_uuid'],'fixture');self.assertFalse(r['write_authorized']);self.assertTrue(r['draft']['not_valid_as_owner_intent'])
 def test_production(self):r=m.delegation_review(self.rows,'example:production',self.policy);self.assertTrue(r['draft']['separate_production_review_required']);self.assertIsNone(r['draft']['site_uuid'])
 def test_no_wildcard(self):self.assertRaises(ValueError,m.delegation_review,self.rows,'*',self.policy)
 def test_unknown(self):self.assertRaises(ValueError,m.delegation_review,self.rows,'new:staging',self.policy)
 def test_policy_change(self):self.policy['may_issue_grants_from_this_policy']=True;self.assertRaises(ValueError,m.delegation_review,self.rows,'example:staging',self.policy)
 def test_stable_hash(self):a=m.delegation_review(self.rows,'example:staging',self.policy);b=m.delegation_review(self.rows,'example:staging',self.policy);self.assertEqual(a['draft_sha256'],b['draft_sha256'])
 def test_distinct_hash(self):a=m.delegation_review(self.rows,'example:staging',self.policy);b=m.delegation_review(self.rows,'example:production',self.policy);self.assertNotEqual(a['draft_sha256'],b['draft_sha256'])
if __name__=='__main__':unittest.main()
