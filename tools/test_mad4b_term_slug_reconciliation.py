import unittest
from mad4b_term_slug_reconciliation import scan
class TermSlugReconciliationTests(unittest.TestCase):
    def test_suggest_and_preserve_ids(self):
        a=scan([{'taxonomy':'destinations','term_id':7,'parent':0,'slug':'africa-containent','name':'Africa'}]);self.assertEqual(a[0]['suggested_slug'],'africa-continent');self.assertEqual(a[0]['term_id'],7)
    def test_collision_blocks(self):
        a=scan([{'taxonomy':'x','term_id':1,'parent':0,'slug':'asia-containent'},{'taxonomy':'x','term_id':2,'parent':0,'slug':'asia-continent'}]);self.assertEqual(a[0]['status'],'BLOCKED_COLLISION')
    def test_different_parent_is_not_collision(self):
        a=scan([{'taxonomy':'x','term_id':1,'parent':0,'slug':'asia-containent'},{'taxonomy':'x','term_id':2,'parent':3,'slug':'asia-continent'}]);self.assertEqual(a[0]['status'],'REVIEW_REQUIRED')
    def test_unrelated_slug_unchanged(self):
        self.assertEqual(scan([{'taxonomy':'x','slug':'egypt','term_id':1,'parent':0}]),[])
if __name__=='__main__':unittest.main()
