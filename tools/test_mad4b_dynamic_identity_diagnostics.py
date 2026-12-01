import tempfile,json,unittest
from mad4b_dynamic_identity_diagnostics import diagnose
class Diagnostics(unittest.TestCase):
 def test_absent_parent_and_missing_language(self):
  with tempfile.NamedTemporaryFile(mode='w+',encoding='utf8') as f:
   for kind,data in [('post',dict(post_id=1,post_type='page',slug='x',parent=99,language='en')),('post',dict(post_id=2,post_type='page',slug='y',parent=0,language=None)),('complete',{})]:f.write(json.dumps({'kind':kind,'data':data})+'\n')
   f.flush();r=diagnose(f.name)
  self.assertEqual(r['results']['post']['reasons'],{'parent_absent_from_inventory':1,'missing_wpml_language':1})
if __name__=='__main__':unittest.main()
