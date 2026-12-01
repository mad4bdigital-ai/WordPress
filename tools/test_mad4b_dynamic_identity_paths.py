import unittest
from mad4b_dynamic_identity_paths import signatures,compare
class IdentityPaths(unittest.TestCase):
 def test_parent_paths_remap_ids(self):
  a={'1':dict(post_type='page',slug='root',parent=0,language='en'),'2':dict(post_type='page',slug='child',parent=1,language='en')}
  b={'99':dict(post_type='page',slug='root',parent=0,language='en'),'100':dict(post_type='page',slug='child',parent=99,language='en')}
  self.assertEqual(compare((a,{}),(b,{}))['counts']['post_candidate_exact_path_language'],2)
 def test_language_and_missing_parent_fail_closed(self):
  a={'2':dict(post_type='page',slug='child',parent=3,language='en')}
  self.assertIsNone(signatures(a,'post')['2'])
  b={'1':dict(post_type='page',slug='root',parent=0,language='ar')}
  self.assertEqual(compare(({'9':dict(post_type='page',slug='root',parent=0,language='en')},{}),(b,{}))['counts']['post_no_exact_path_match'],1)
 def test_attachment_cross_type_parent(self):
  src={'1':dict(post_type='page',slug='root',parent=0,language='en'),'2':dict(post_type='attachment',slug='photo',parent=1,language='en')}
  dst={'90':dict(post_type='page',slug='root',parent=0,language='en'),'91':dict(post_type='attachment',slug='photo',parent=90,language='en')}
  self.assertEqual(compare((src,{}),(dst,{}))['counts']['post_candidate_exact_path_language'],2)
 def test_cross_type_slug_collision_prevented(self):
  src={'1':dict(post_type='page',slug='root',parent=0,language='en'),'2':dict(post_type='attachment',slug='photo',parent=1,language='en')}
  dst={'90':dict(post_type='post',slug='root',parent=0,language='en'),'91':dict(post_type='attachment',slug='photo',parent=90,language='en')}
  self.assertEqual(compare((src,{}),(dst,{}))['counts']['post_no_exact_path_match'],2)
 def test_cycle_rejected(self):
  a={'1':dict(post_type='x',slug='a',parent=2,language='en'),'2':dict(post_type='x',slug='b',parent=1,language='en')}
  self.assertEqual(set(signatures(a,'post').values()),{None})
if __name__=='__main__':unittest.main()
