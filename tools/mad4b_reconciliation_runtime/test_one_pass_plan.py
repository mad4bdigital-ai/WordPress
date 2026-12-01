import unittest
from one_pass_plan import match
class IdentitySerializationTests(unittest.TestCase):
 def test_term_keys_are_structured(self):
  source={('tax','1'):{'taxonomy':'tax','term_id':'1','slug':'a','parent':'0','language':'en'}}
  target={('tax','9'):{'taxonomy':'tax','term_id':'9','slug':'a','parent':'0','language':'en'}}
  self.assertEqual(match(source,target,'term')['candidate_map']['["tax", "1"]'],['tax','9'])
 def test_missing_term_keeps_taxonomy(self):
  source={('tax','1'):{'taxonomy':'tax','term_id':'1','slug':'a','parent':'0','language':'en'}}
  self.assertEqual(match(source,{},'term')['missing_on_target'],[['tax','1']])
if __name__=='__main__':unittest.main()
