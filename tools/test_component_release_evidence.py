"""Component package evidence regressions (no external network)."""
import unittest
from tools.test_independent_component_handoff import IndependentHandoffTests
from tools.component_release_evidence import changed_slugs, exact_job, PACKAGE_CHECK, PACKAGE_WORKFLOW, scope_observation

class ComponentReleaseTests(unittest.TestCase):
    def test_dynamic_slug_discovery(self):
        self.assertEqual(changed_slugs(['wp-content/plugins/new-plugin/main.php',
            'wp-content/plugins/dynamic-filter-seo-bridge/includes/SEO/file.php',
            'wp-content/plugins/new-plugin/readme.md','wp-content/plugins/plugin.zip','docs/readme']),
            ['dynamic-filter-seo-bridge','new-plugin'])

    def test_component_scope_distinct_from_distribution(self):
        paths = ['wp-content/plugins/mad4b-platform/mad4b-platform.php',
                 'wp-content/plugins/mad4b-platform/modules/authority/003-mad4b-lifecycle-access.php',
                 'tests/lifecycle-editorial-financial-capability-hermetic.php']
        v = scope_observation(paths, {'mad4b-platform': {
            'package_verified': True, 'ready': True, 'deployment_authorized': False}},
            {}, 'repository_non_runtime')
        self.assertEqual(v['distribution_check_mode'], 'repository_non_runtime')
        self.assertTrue(v['component_source_changes_present'])
        self.assertTrue(v['components']['mad4b-platform']['php_source_paths_present'])
        self.assertEqual(len(v['components']['mad4b-platform']['changed_source_files']), 2)
        self.assertTrue(v['components']['mad4b-platform']['package_verified'])
        self.assertTrue(v['observation_only'])
        self.assertFalse(v['affects_release_authority'])
        self.assertFalse(v['deployment_authorized'])

    def test_missing_or_failed_component_evidence(self):
        p = ['wp-content/plugins/example/readme.md']
        v = scope_observation(p, {}, {'example': 'missing package'}, 'repository_non_runtime')
        self.assertEqual(v['components']['example']['evidence_error'], 'missing package')
        self.assertFalse(v['components']['example']['package_verified'])
        self.assertFalse(v['components']['example']['php_source_paths_present'])
        self.assertFalse(v['components']['example']['review_ready'])
        empty = scope_observation(['docs/readme.md'], {}, {}, 'repository_non_runtime')
        self.assertFalse(empty['component_source_changes_present'])
        self.assertEqual(empty['components'], {})

    def test_specialized_component_evidence_without_plugin_path(self):
        v = scope_observation(['tools/dfsb-neutral/check.py'],
                              {'dynamic-filter-seo-bridge': {'package_verified': True}},
                              {}, 'repository_non_runtime')
        self.assertFalse(v['component_source_changes_present'])
        self.assertTrue(v['components']['dynamic-filter-seo-bridge']['package_verified'])
        self.assertFalse(v['deployment_authorized'])

    def test_exact_run_binding(self):
        head='a'*40
        row={'name': PACKAGE_CHECK,'workflow_path':PACKAGE_WORKFLOW,'head_sha':head,
             'status':'completed','conclusion':'success','workflow_run_id':123}
        self.assertEqual(exact_job({PACKAGE_CHECK:row}, PACKAGE_CHECK, PACKAGE_WORKFLOW, head), 123)
        for key,bad in [('workflow_path','wrong.yml'),('head_sha','b'*40),('conclusion','failure'),
                        ('status','in_progress'),('workflow_run_id',0)]:
            with self.subTest(key=key):
                with self.assertRaises(ValueError):
                    exact_job({PACKAGE_CHECK:{**row,key:bad}}, PACKAGE_CHECK, PACKAGE_WORKFLOW, head)

if __name__ == '__main__':
    unittest.main()
