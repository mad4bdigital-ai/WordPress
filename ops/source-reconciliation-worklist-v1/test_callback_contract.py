import unittest
from callback_contract import compare_callbacks,callbacks,test_references
class CallbackContract(unittest.TestCase):
    def test_distinct_callback_on_same_hook(self):
        r=compare_callbacks(b"add_action('save_post','old',90,3);",b"add_action('save_post','new',200,3);")
        self.assertEqual(r['state'],'SHARED_HOOK_DIFFERENT_CALLBACK')
        self.assertFalse(r['behavior_verified'])
    def test_exact_with_default_args(self):
        r=compare_callbacks(b"add_action('fixture_hook','fn');",b"add_action('fixture_hook','fn',10,1);")
        self.assertEqual(r['exact_callback_contracts'],1)
        self.assertFalse(r['retirement_eligible'])
    def test_class_context(self):
        a=b"class One { function boot(){add_filter('fixture_hook',[self::class,'run'],10,2);} }"
        b=b"class Two { function boot(){add_filter('fixture_hook',[self::class,'run'],10,2);} }"
        self.assertEqual(compare_callbacks(a,b)['different_callback_contracts'],1)
    def test_ambiguous_and_dynamic(self):
        self.assertEqual(callbacks(b"class A{} class B{ add_action('fixture_hook',[self::class,'run']); }"),{})
        self.assertEqual(callbacks(b"add_action('fixture_'.$suffix,'fn');"),{})
    def test_test_reference_only(self):
        self.assertEqual(test_references('a/adapter.php',{'test.php':b"require 'adapter.php';",'other.php':b"require 'other-adapter.php';"}),['test.php'])

    def test_bulk_reference_equivalence(self):
        from callback_contract import index_test_references
        paths=['old/adapter.php','new/adapter.php','new/other-adapter.php','odd/with space.php','x/file.js']
        tests={'a.php':b"require 'adapter.php'; require 'other-adapter.php';",
               'b.php':b'prefix-adapter.php adapter.php.old adapter.php adapter.php',
               'c.php':b'"with space.php" adapter.php/'}
        bulk=index_test_references(paths,tests)
        self.assertEqual({p:bulk.get(p,[]) for p in paths},{p:test_references(p,tests) for p in paths})

    def test_batch_preserves_exact_preimages(self):
        from callback_contract import review_batch
        from lineage import sha
        raw=b"add_action('fixture_hook','fn');"
        rows=[{'path':'mu/a.php','target_sha256':sha(raw),'candidate_reviews':[{'path':'plugin/b.php','source_sha256':sha(raw)}]}]
        tests={'fixture.php':b"require 'b.php';"}
        r=review_batch(rows,{'mu/a.php':raw},{'plugin/b.php':raw},tests)[0]
        self.assertEqual(r['state'],'EXACT_CALLBACK_CANDIDATE')
        self.assertEqual(r['candidate_reviews'][0]['test_references'],['fixture.php'])
        self.assertFalse(r['retirement_eligible'])
        with self.assertRaises(ValueError):review_batch(rows,{'mu/a.php':b'changed'},{'plugin/b.php':raw},tests)
        with self.assertRaises(ValueError):review_batch(rows,{'mu/a.php':raw},{'plugin/b.php':b'changed'},tests)
