import unittest
from elementor_reference_rewrite import rewrite
class TestReferenceRewrite(unittest.TestCase):
 def test_typed_template_reference(self):
  x={'settings':{'template_id':'67247','post_id':'67247','css':'67247','popup_id':123}}
  changes,missing=rewrite(x,{'67247':'46655'}, {'67247','123'})
  self.assertEqual(x['settings']['template_id'],'46655');self.assertEqual(x['settings']['post_id'],'67247');self.assertEqual(x['settings']['css'],'67247');self.assertEqual(missing,[{'path':'/settings/popup_id','source_id':'123'}]);self.assertEqual(len(changes),1)
 def test_numeric_collision_never_falls_back(self):
  x={'template_id':46168};changes,missing=rewrite(x,{}, {'46168'});self.assertEqual(x['template_id'],46168);self.assertEqual(len(missing),1)
 def test_nested_rewrite(self):
  x=[{'elements':[{'settings':{'template_id':45149}}]}];changes,missing=rewrite(x,{'45149':'47000'},{'45149'});self.assertEqual(x[0]['elements'][0]['settings']['template_id'],47000);self.assertFalse(missing)
if __name__=='__main__':unittest.main()
