import unittest
from elementor_complete_manifest import build
class CompleteManifestTests(unittest.TestCase):
 def test_preserve_kit(self):
  a={'elementor':{'identity_candidates':{}}};b={'missing':[{'source_id':'4'}],'content_or_condition_differences':[]};s={'templates':{'4':{'meta':{'_elementor_template_type':['kit']}}}};t={'templates':{}}
  r=build(a,b,s,t);self.assertEqual(r['summary']['ignored'],1);self.assertEqual(r['summary']['create'],0)
 def test_update_requires_identity(self):
  a={'elementor':{'identity_candidates':{'1':'2'}}};b={'missing':[],'content_or_condition_differences':[{'source_id':'1','target_id':'2'}]};s={'templates':{'1':{'meta':{}}}};t={'templates':{'2':{'meta':{}}}}
  r=build(a,b,s,t);self.assertEqual(r['summary']['update'],1);self.assertFalse(r['write_admitted'])
if __name__=='__main__':unittest.main()
