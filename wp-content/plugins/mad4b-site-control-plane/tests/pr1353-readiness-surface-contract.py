"""Hermetic CI regression contract for PR #1353 readiness coverage:
18 newly-mapped abilities/services, 10 context-authority REST routes,
and 3 SCP behavior files. Non-authorizing; no live runtime claim.
"""
from pathlib import Path
import unittest

ROOT = Path(__file__).resolve().parents[4]

FILES = (
    'wp-content/plugins/mad4b-site-control-plane/includes/000-mad4b-frontend-admin-plugin-defer.php',
    'wp-content/plugins/mad4b-site-control-plane/includes/000-mad4b-host-v3-root-trust.php',
    'wp-content/plugins/mad4b-site-control-plane/includes/000-mad4b-portable-tenant-loader.php',
    'wp-content/plugins/mad4b-site-control-plane/includes/425-mad4b-original305-remote-handoff.php',
    'wp-content/plugins/mad4b-site-control-plane/includes/430-mad4b-host-authority-human-ui.php',
    'wp-content/plugins/mad4b-site-control-plane/includes/class-mad4b-scp-content-completeness.php',
    'wp-content/plugins/mad4b-site-control-plane/includes/class-mad4b-scp-context-authority.php',
    'wp-content/plugins/mad4b-site-control-plane/includes/class-mad4b-scp-dynamic-enrichment-gate-policies.php',
    'wp-content/plugins/mad4b-site-control-plane/includes/class-mad4b-scp-dynamic-enrichment-rules.php',
    'wp-content/plugins/mad4b-site-control-plane/includes/class-mad4b-scp-entity-label-enricher-v1.php',
    'wp-content/plugins/mad4b-site-control-plane/includes/class-mad4b-scp-grid-policy.php',
    'wp-content/plugins/mad4b-site-control-plane/includes/class-mad4b-scp-locale-experience-alerts.php',
    'wp-content/plugins/mad4b-site-control-plane/includes/class-mad4b-scp-operational-remediation.php',
    'wp-content/plugins/mad4b-site-control-plane/includes/mad4b-jsf-css-guarantee.php',
    'wp-content/plugins/mad4b-site-control-plane/includes/mad4b-language-consistency-guard.php',
    'wp-content/plugins/mad4b-site-control-plane/includes/trait-mad4b-scp-dynamic-enrichment-gate-policies-admin.php',
    'wp-content/plugins/mad4b-site-control-plane/includes/trait-mad4b-scp-dynamic-enrichment-rules-admin.php',
)


class Pr1353ReadinessSurfaceContract(unittest.TestCase):
    def test_all_files_exist_with_abspath_guard(self):
        for rel in FILES:
            with self.subTest(file=rel):
                p = ROOT / rel
                self.assertTrue(p.is_file(), f'missing: {rel}')
                self.assertIn('ABSPATH', p.read_text(errors='ignore'))

    def test_dynamic_enrichment_abilities_registered(self):
        rules = (ROOT / 'wp-content/plugins/mad4b-site-control-plane/includes/class-mad4b-scp-dynamic-enrichment-rules.php').read_text()
        for ab in ('mad4b/dynamic-enrichment-list', 'mad4b/dynamic-enrichment-queue', 'mad4b/dynamic-enrichment-submit-evidence'):
            self.assertIn(ab, rules)
        gates = (ROOT / 'wp-content/plugins/mad4b-site-control-plane/includes/class-mad4b-scp-dynamic-enrichment-gate-policies.php').read_text()
        for ab in ('mad4b/enrichment-gate-audit-existing', 'mad4b/enrichment-gate-policy-get'):
            self.assertIn(ab, gates)

    def test_context_authority_routes_and_permissions(self):
        ctx = (ROOT / 'wp-content/plugins/mad4b-site-control-plane/includes/class-mad4b-scp-context-authority.php').read_text()
        for route in (
            '/context/foreign-recycle/apply',
            '/context/foreign-recycle/plan',
            '/context/foreign-recycle/status',
            '/context/profile',
            '/context/review-policy',
            '/context/review-queue',
            '/context/sources',
            '/context/sources/policy',
            '/context/sources/remove',
            '/context/status',
        ):
            self.assertIn(route, ctx)
        self.assertIn('permission_callback', ctx)


if __name__ == '__main__':
    unittest.main()
