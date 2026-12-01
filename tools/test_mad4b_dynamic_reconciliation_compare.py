import unittest
from mad4b_dynamic_reconciliation_compare import compare
class CrossSite(unittest.TestCase):
 def test_slug_only_never_confirms_identity(self):
  a=({'x':[]},{('tax','slug'):[{'term_id':1,'parent':0}]},{})
  b=({'x':[]},{('tax','slug'):[{'term_id':999,'parent':0}]},{})
  x=compare(a,b);self.assertFalse(x['identity_confirmed']);self.assertEqual(x['counts']['term_candidate_same_slug'],1)
 def test_parent_requires_more_evidence(self):
  a=({}, {('tax','slug'):[{'term_id':1,'parent':2}]},{})
  b=({}, {('tax','slug'):[{'term_id':9,'parent':3}]},{})
  self.assertEqual(compare(a,b)['counts']['term_needs_parent_identity'],1)
if __name__=='__main__':unittest.main()
