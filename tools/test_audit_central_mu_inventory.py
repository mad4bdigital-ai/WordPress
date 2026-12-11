import tempfile
import unittest
from pathlib import Path
from audit_central_mu_inventory import audit

class MuAuditTest(unittest.TestCase):
    def test_scope_and_protected(self):
        with tempfile.TemporaryDirectory() as d:
            root = Path(d); (root / 'mu-plugins').mkdir()
            (root / 'mu-plugins' / '003-mad4b-lifecycle-access.php').write_text('<?php add_action("init", "x");')
            (root / 'mu-plugins' / 'other.php').write_text('<?php function test_fn() {}')
            result = audit(root, '003-mad4b-lifecycle-access.php')
            self.assertEqual(result['total'], 2)
            self.assertEqual(result['files'][0]['status'], 'protected_early_mu')
            self.assertFalse(result['deletion_authorized'])
            self.assertTrue(all(not f['deletion_authorized'] for f in result['files']))

    def test_plugin_list_filter_owner_migration(self):
        with tempfile.TemporaryDirectory() as d:
            root = Path(d); (root / 'mu-plugins').mkdir()
            (root / 'mu-plugins' / 'arbitrary-early-loader.php').write_text(
                """<?php $essential = ['old-provider/old-provider.php'];
add_filter('option_active_plugins', static function($plugins) use ($essential) {
    return array_intersect($plugins, $essential);
});""")
            (root / 'mu-plugins' / 'ordinary.php').write_text(
                '<?php add_action("init", "x");')
            result = audit(root, 'not-present.php')
            self.assertEqual(result['bootstrap_filter_candidates'], ['arbitrary-early-loader.php'])
            row = result['files'][0]['bootstrap_filter_evidence']
            self.assertEqual(row['plugin_list_filters'], ['option_active_plugins'])
            self.assertEqual(row['plugin_entrypoint_literals'], ['old-provider/old-provider.php'])
            self.assertFalse(row['dependency_closure_verified'])
            self.assertFalse(row['pruning_recommended'])
            self.assertTrue(row['normal_bootstrap_fallback'])
            self.assertFalse(result['files'][1]['bootstrap_filter_evidence']['normal_bootstrap_fallback'])

    def test_network_and_pre_option_filters(self):
        from audit_central_mu_inventory import bootstrap_filter_evidence
        evidence = bootstrap_filter_evidence(
            'add_filter("pre_option_active_plugins", $fn);'
            'add_filter("site_option_active_sitewide_plugins", $fn);')
        self.assertEqual(evidence['plugin_list_filters'],
                         ['pre_option_active_plugins', 'site_option_active_sitewide_plugins'])
        self.assertFalse(evidence['dependency_closure_verified'])

    def test_migration_plan_carries_bootstrap_evidence(self):
        from central_mu_native_migration_plan import plan
        with tempfile.TemporaryDirectory() as d:
            root = Path(d); (root / 'mu-plugins').mkdir()
            (root / 'mu-plugins' / 'arbitrary-loader.php').write_text(
                '<?php add_filter("option_active_plugins", $fn);')
            (root / 'mu-plugins' / 'ordinary.php').write_text(
                '<?php add_action("init", "x");')
            result = plan(root)
            self.assertEqual(result['bootstrap_filter_candidates'], ['arbitrary-loader.php'])
            row = result['files'][0]
            self.assertIn('plugin_bootstrap_filter', row['signals'])
            self.assertEqual(row['risk'], 'critical')
            self.assertFalse(row['retirement_authorized'])
            self.assertTrue(row['bootstrap_filter_evidence']['normal_bootstrap_fallback'])
            self.assertNotIn('plugin_bootstrap_filter', result['files'][1]['signals'])

    def test_missing_dir_rejected(self):
        with tempfile.TemporaryDirectory() as d:
            with self.assertRaises(ValueError):
                audit(Path(d), '003-mad4b-lifecycle-access.php')

if __name__ == '__main__':
    unittest.main()
