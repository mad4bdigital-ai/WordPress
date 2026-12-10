import importlib.util
import tempfile
import unittest
from pathlib import Path

SCRIPT=Path(__file__).resolve().parents[1]/'tools/central_mu_smart_planner.py'
spec=importlib.util.spec_from_file_location('smart_mu',SCRIPT)
mod=importlib.util.module_from_spec(spec);spec.loader.exec_module(mod)

class SmartPlanTests(unittest.TestCase):
    def test_admission_and_protected(self):
        with tempfile.TemporaryDirectory() as tmp:
            root=Path(tmp);(root/'mu-plugins').mkdir();(root/'plugins').mkdir()
            (root/'mu-plugins'/'safe.php').write_text("<?php add_action('wp_head', function(){});")
            (root/'mu-plugins'/'003-mad4b-lifecycle-access.php').write_text("<?php add_action('init', function(){});")
            d=mod.plan(root)
            self.assertEqual(d['candidate_count'],1)
            self.assertFalse(d['execution_authorized'])
            self.assertEqual(d['batches'][0]['files'],['safe.php'])
            self.assertFalse(d['batches'][0]['apply_authorized'])
    def test_collision_and_sensitive(self):
        with tempfile.TemporaryDirectory() as tmp:
            root=Path(tmp);(root/'mu-plugins').mkdir();(root/'plugins').mkdir()
            (root/'mu-plugins'/'a.php').write_text("<?php class Duplicate {} add_filter('x', 'foo');")
            (root/'mu-plugins'/'b.php').write_text("<?php class Duplicate {} add_filter('y', 'bar');")
            (root/'mu-plugins'/'c.php').write_text("<?php add_action('init','foo'); update_option('a','b');")
            d=mod.plan(root)
            self.assertEqual(d['candidate_count'],0)
            self.assertTrue(all(x['risk_reasons'] for x in d['files']))

    def test_direct_include_creates_group_without_authorization(self):
        with tempfile.TemporaryDirectory() as tmp:
            root=Path(tmp);(root/'mu-plugins').mkdir();(root/'plugins').mkdir()
            (root/'mu-plugins'/'a.php').write_text("<?php require __DIR__ . '/b.php'; add_action('init', 'callback_a');")
            (root/'mu-plugins'/'b.php').write_text("<?php add_action('wp', 'callback_b');")
            d=mod.plan(root)
            a=next(x for x in d['files'] if x['file']=='a.php')
            self.assertEqual(a['direct_mu_dependencies'],['b.php'])
            self.assertTrue(any(set(g['members'])=={'a.php','b.php'} for g in d['dependency_groups']))
            self.assertFalse(d['execution_authorized'])

if __name__=='__main__':unittest.main()
