"""Regression checks for conservative MU batch admission."""
import importlib.util
import tempfile
import unittest
from pathlib import Path

ROOT=Path(__file__).resolve().parents[1]
spec=importlib.util.spec_from_file_location('planner',ROOT/'tools/central_mu_smart_planner.py')
planner=importlib.util.module_from_spec(spec)
spec.loader.exec_module(planner)

class BatchAdmission(unittest.TestCase):
    def setUp(self):
        self.temp=tempfile.TemporaryDirectory()
        self.addCleanup(self.temp.cleanup)
        self.root=Path(self.temp.name)
        (self.root/'mu-plugins').mkdir()
        (self.root/'plugins').mkdir()
    def add(self,name,body):
        (self.root/'mu-plugins'/name).write_text('<?php\n'+body)
    def test_large_hook_is_not_automatically_approved(self):
        self.add('large.php',"add_action('init', function(){});\n"+'/* '+('a'*4000)+' */')
        item=planner.plan(self.root)['files'][0]
        self.assertIn('behavioral_contract_required',item['batch_blockers'])
    def test_small_independent_hooks_form_one_batch(self):
        self.add('alpha.php',"add_action('init', function(){});")
        self.add('beta.php',"add_filter('the_title', function($s){return $s;});")
        report=planner.plan(self.root)
        self.assertEqual(report['candidate_count'],2)
        self.assertEqual(len(report['batches']),1)
        self.assertFalse(report['batches'][0]['apply_authorized'])
    def test_protected_and_runtime_path_rejected(self):
        self.add('003-mad4b-lifecycle-access.php',"add_action('init', function(){});")
        self.add('asset.php',"add_action('init', function(){echo __DIR__;});")
        report=planner.plan(self.root)
        self.assertEqual(report['candidate_count'],0)
        self.assertTrue(all(x['batch_blockers'] for x in report['files']))
    def test_class_methods_are_not_global_collisions(self):
        self.add('alpha.php',"class Alpha { public function boot() {} } add_action('init', function(){});")
        self.add('beta.php',"class Beta { public function boot() {} } add_action('init', function(){});")
        report=planner.plan(self.root)
        self.assertEqual(report['group_count'],2)
        self.assertEqual(report['candidate_count'],2)
    def test_real_global_collision_is_grouped(self):
        self.add('alpha.php',"function global_shared() {} add_action('init', function(){});")
        self.add('beta.php',"function global_shared() {} add_action('init', function(){});")
        report=planner.plan(self.root)
        self.assertEqual(report['group_count'],1)
        self.assertEqual(report['candidate_count'],0)
    def test_commerce_named_module_needs_contract(self):
        self.add('checkout-token.php',"add_action('init', function(){});")
        report=planner.plan(self.root)
        self.assertIn('commerce_contract_required',report['files'][0]['batch_blockers'])
    def test_shared_hook_does_not_create_dependency(self):
        self.add('alpha.php',"add_action('init', function(){});")
        self.add('beta.php',"add_action('init', function(){});")
        report=planner.plan(self.root)
        self.assertEqual(report['group_count'],2)

if __name__=='__main__':unittest.main()
