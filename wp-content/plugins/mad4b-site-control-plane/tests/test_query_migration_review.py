import importlib.util
from pathlib import Path
import unittest
spec=importlib.util.spec_from_file_location('review',Path(__file__).resolve().parents[1]/'tools/query-migration-review.py')
m=importlib.util.module_from_spec(spec);spec.loader.exec_module(m)
def q(id,**kwargs):
    return dict(id=id,family='query',args=dict(query_type='terms',terms={'taxonomy':['package_levels']},__dynamic_terms={'include':'%current_meta|field%'},**kwargs))
class MigrationReviewTests(unittest.TestCase):
    def test_preview(self):
        r=m.review(q('1',preview_page_title='old'),[q('2',preview_page_title='new')],[{'post_type':'tour-rates'}])['candidates'][0]
        self.assertEqual(r['difference_paths'],[['preview_page_title']])
        self.assertTrue(r['dynamic_equal'])
        self.assertFalse(r['write_qualified'])
    def test_cache(self):
        r=m.review(q('1',cache_expires=60),[q('2',cache_expires=90)],[{'post_type':'tour-rates'}])['candidates'][0]
        self.assertIn('non_preview_configuration_difference',r['blockers'])
    def test_scope(self):
        b=q('2');b['expected_consumer_post_type']='tours-and-activities'
        r=m.review(q('1'),[b],[{'post_type':'tour-rates'}])['candidates'][0]
        self.assertIn('consumer_context_mismatch',r['blockers'])
    def test_dependency(self):
        r=m.review(q('1'),[q('2')],[{'post_type':'tour-rates'}],missing_dependency_keys=['relation:46'])['candidates'][0]
        self.assertIn('historical_dependency_migration_required',r['blockers'])
    def test_dynamic(self):
        b=q('2');b['args']['__dynamic_terms']['include']='%current_id%'
        r=m.review(q('1'),[b],[{'post_type':'tour-rates'}])['candidates'][0]
        self.assertFalse(r['dynamic_equal'])
    def test_unknown_scope(self):
        self.assertIn('consumer_scope_unresolved',m.review(q('1'),[q('2')],[])['candidates'][0]['blockers'])
    def test_duplicate(self):
        with self.assertRaises(ValueError):m.review(q('1'),[q('2'),q('2')],[])
if __name__=='__main__':unittest.main()
