"""Contract for the destination archive fix and its cross-environment parity."""
from pathlib import Path
import re
import unittest

ROOT = Path(__file__).resolve().parents[1]
MODULE = ROOT / 'wp-content/plugins/mad4b-site-control-plane/includes/mad4b-destination-taxonomy-query-fix.php'
POLICY = ROOT / 'governance/runtime-policy/capability-driven.md'


class CapabilityDrivenRuntimePolicy(unittest.TestCase):
    def test_policy_exists_and_separates_operational_safety(self):
        content = POLICY.read_text()
        self.assertIn('Functional behavior MUST', content)
        self.assertIn('Operational safety controls', content)

    def test_destination_fix_has_no_environment_gate(self):
        code = MODULE.read_text()
        self.assertNotRegex(code, r'wp_get_environment_type|WP_ENVIRONMENT_TYPE|["\'](?:staging|production)["\']')

    def test_destination_fix_checks_capabilities(self):
        code = MODULE.read_text()
        self.assertIn("taxonomy_exists('destinations')", code)
        self.assertIn("get_term_by('slug'", code)
        self.assertIn("'field' => 'term_id'", code)


if __name__ == '__main__':
    unittest.main()
