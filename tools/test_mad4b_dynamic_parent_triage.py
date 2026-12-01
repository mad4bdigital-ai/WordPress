import unittest
from mad4b_dynamic_parent_triage import triage
class TestTriage(unittest.TestCase):
 def test_dynamic_types_and_meta(self):
  v={'results':[{'finding':{'kind':'missing_post_parent','post_type':'unlisted_type','post_id':'1','parent':'9'},'status':'NOT_FOUND_IN_DATABASE'}]}
  a=[{'kind':'meta','data':{'owner_type':'post','owner_id':1,'key':'_arbitrary'}}]
  x=triage(v,a);self.assertEqual(x['total_verified_missing'],1);self.assertEqual(x['groups'][0]['post_type'],'unlisted_type');self.assertEqual(x['groups'][0]['metadata_state'],'metadata_present')
 def test_present_is_not_missing(self):
  v={'results':[{'finding':{'kind':'missing_post_parent','post_type':'x','post_id':1,'parent':9},'status':'PRESENT_IN_DATABASE'}]}
  self.assertEqual(triage(v,[])['total_verified_missing'],0)
if __name__=='__main__':unittest.main()
