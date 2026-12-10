"""Contract for the destination archive fix and its cross-environment parity."""
from pathlib import Path
import re
import unittest

ROOT = Path(__file__).resolve().parents[1]
MODULE = ROOT / 'wp-content/plugins/mad4b-platform/modules/presentation/mu-batch/mad4b-localized-destination-route.php'
POLICY = ROOT / 'governance/runtime-policy/capability-driven.md'


class CapabilityDrivenRuntimePolicy(unittest.TestCase):
    def test_policy_exists_and_separates_operational_safety(self):
        content = POLICY.read_text()
        self.assertIn('Functional behavior MUST', content)
        self.assertIn('Operational safety controls', content)

    def test_destination_fix_has_no_environment_gate(self):
        code = MODULE.read_text()
        self.assertNotRegex(code, r'wp_get_environment_type|WP_ENVIRONMENT_TYPE|["\'](?:staging|production)["\']')

    def test_destination_owner_is_platform(self):
        platform = ROOT / 'wp-content/plugins/mad4b-platform/mad4b-platform.php'
        scp = ROOT / 'wp-content/plugins/mad4b-site-control-plane/mad4b-site-control-plane.php'
        legacy = ROOT / 'wp-content/plugins/mad4b-site-control-plane/includes/mad4b-destination-taxonomy-query-fix.php'
        self.assertIn('modules/presentation/mu-batch/mad4b-localized-destination-route.php', platform.read_text())
        self.assertNotIn('mad4b-destination-taxonomy-query-fix.php', scp.read_text())
        self.assertNotIn('function mad4b_destination_taxonomy_query_fix(', legacy.read_text())
        self.assertNotIn('add_filter(', legacy.read_text())

    def test_destination_fix_checks_capabilities(self):
        code = MODULE.read_text()
        self.assertIn("taxonomy_exists('destinations')", code)
        self.assertIn("get_term_by('slug'", code)
        self.assertIn("'field' => 'term_id'", code)


if __name__ == '__main__':
    unittest.main()
