import unittest
from mad4b_term_slug_reconciliation import scan
class TermSlugReconciliationTests(unittest.TestCase):
    def test_suggest_and_descendant_impact(self):
        a=scan([{'taxonomy':'destinations','term_id':7,'parent':0,'slug':'africa-containent','name':'Africa'}, {'taxonomy':'destinations','term_id':8,'parent':7,'slug':'egypt'}, {'taxonomy':'destinations','term_id':9,'parent':8,'slug':'cairo'}]);self.assertEqual(a[0]['suggested_slug'],'africa-continent');self.assertEqual(a[0]['descendant_ids'],[8,9])
    def test_global_collision_blocks_even_with_different_parent(self):
        a=scan([{'taxonomy':'x','term_id':1,'parent':0,'slug':'asia-containent'},{'taxonomy':'x','term_id':2,'parent':3,'slug':'asia-continent'}]);self.assertEqual(a[0]['status'],'BLOCKED_COLLISION')
    def test_different_taxonomy_not_collision(self):
        a=scan([{'taxonomy':'x','term_id':1,'parent':0,'slug':'asia-containent'},{'taxonomy':'y','term_id':2,'parent':0,'slug':'asia-continent'}]);self.assertEqual(a[0]['status'],'REVIEW_REQUIRED')
    def test_missing_parent_blocks(self):
        a=scan([{'taxonomy':'x','term_id':1,'parent':99,'slug':'asia-containent'}]);self.assertEqual(a[0]['status'],'BLOCKED_MISSING_PARENT')
    def test_unrelated_slug_unchanged(self):
        self.assertEqual(scan([{'taxonomy':'x','slug':'egypt','term_id':1,'parent':0}]),[])
    def test_cycle_does_not_loop(self):
        a=scan([{'taxonomy':'x','term_id':1,'parent':2,'slug':'asia-containent'},{'taxonomy':'x','term_id':2,'parent':1,'slug':'egypt'}]);self.assertEqual(a[0]['descendant_ids'],[2])
if __name__=='__main__':unittest.main()
