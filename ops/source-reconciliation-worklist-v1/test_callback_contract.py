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
