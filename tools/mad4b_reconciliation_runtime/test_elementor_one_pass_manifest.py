import unittest
from elementor_one_pass_manifest import build
class ManifestTests(unittest.TestCase):
 def test_partial_payloads_are_blocked(self):
  plan={'elementor':{'identity_candidates':{}}};comp={'missing':[{'source_id':'1'}],'content_or_condition_differences':[{'source_id':'2','target_id':'3'}]}
  result=build(plan,comp,{'templates':{}},{'templates':{}})
  self.assertEqual(result['summary']['blocked'],2)
  self.assertFalse(result['write_admitted'])
 def test_existing_requires_candidate_identity(self):
  plan={'elementor':{'identity_candidates':{}}};comp={'missing':[],'content_or_condition_differences':[{'source_id':'2','target_id':'3'}]}
  result=build(plan,comp,{'templates':{'2':{'data':'a'}}},{'templates':{'3':{'data':'b'}}})
  self.assertEqual(result['summary']['update'],0)
  self.assertEqual(result['blocked'][0]['reason'],'identity_not_confirmed_by_candidate_map')
if __name__=='__main__':unittest.main()
