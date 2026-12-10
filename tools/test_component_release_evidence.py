"""Component package evidence regressions (no external network)."""
import unittest
from tools.component_release_evidence import changed_slugs, exact_job, PACKAGE_CHECK, PACKAGE_WORKFLOW

class ComponentReleaseTests(unittest.TestCase):
    def test_dynamic_slug_discovery(self):
        self.assertEqual(changed_slugs(['wp-content/plugins/new-plugin/main.php',
            'wp-content/plugins/dynamic-filter-seo-bridge/includes/SEO/file.php',
            'wp-content/plugins/new-plugin/readme.md','wp-content/plugins/plugin.zip','docs/readme']),
            ['dynamic-filter-seo-bridge','new-plugin'])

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
