import unittest
from mad4b_dynamic_reconciliation import analyze
class TestDynamic(unittest.TestCase):
 def test_arbitrary_post_taxonomy_and_meta(self):
  a=analyze([{'kind':'complete','data':{}},{'kind':'post','data':{'post_id':1,'post_type':'anything_custom','parent':0,'slug':'x'}},{'kind':'term','data':{'term_id':2,'taxonomy':'any_taxonomy','parent':0,'slug':'a'}},{'kind':'meta','data':{'owner_type':'post','owner_id':1,'key':'_arbitrary_field','value_hash':'abc'}},{'kind':'relation','data':{'post_id':1,'taxonomy':'any_taxonomy','term_id':2}}]);self.assertEqual(a['findings'],[]);self.assertIn('_arbitrary_field',a['discovered_meta_keys']['post'])
 def test_broken_relations_and_parents(self):
  a=analyze([{'kind':'complete','data':{}},{'kind':'post','data':{'post_id':1,'post_type':'x','parent':9}},{'kind':'term','data':{'term_id':2,'taxonomy':'y','parent':8}},{'kind':'relation','data':{'post_id':1,'taxonomy':'y','term_id':3}}]);self.assertEqual(len(a['findings']),3)
 def test_incomplete_inventory_does_not_certify_findings(self):
  a=analyze([{'kind':'post','data':{'post_id':1,'post_type':'x','parent':9}}]);self.assertFalse(a['inventory_complete']);self.assertEqual(a['findings'],[]);self.assertEqual(len(a['provisional_findings']),1)
if __name__=='__main__':unittest.main()
