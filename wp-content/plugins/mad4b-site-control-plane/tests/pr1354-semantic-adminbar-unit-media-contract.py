"""Hermetic CI regression contract for PR #1354 semantic admin-bar,
unit media parity audit, defer module, and policy-option registration.
Non-authorizing; no live runtime or Production claim.
"""
from pathlib import Path
import unittest

ROOT = Path(__file__).resolve().parents[4]


class Pr1354SemanticAdminbarUnitMediaContract(unittest.TestCase):
    def test_admin_bar_page_context_routes_and_permissions(self):
        src = (ROOT / 'wp-content/plugins/mad4b-site-control-plane/includes/class-mad4b-scp-admin-bar-page-context.php').read_text()
        self.assertIn('final class MAD4B_SCP_Admin_Bar_Page_Context', src)
        self.assertIn("register_rest_route( 'mad4b-scp/v1', '/page-context'", src)
        self.assertIn("register_rest_route( 'mad4b-scp/v1', '/staff-notes-index'", src)
        self.assertIn("is_user_logged_in() && ( current_user_can( 'manage_options' ) || current_user_can( 'edit_others_posts' ) )", src)

    def test_unit_media_parity_audit_routes_and_permissions(self):
        src = (ROOT / 'wp-content/plugins/mad4b-site-control-plane/includes/class-mad4b-scp-unit-media-parity-audit.php').read_text()
        self.assertIn('final class MAD4B_SCP_Unit_Media_Parity_Audit', src)
        self.assertIn("register_rest_route( 'mad4b-scp/v1', '/unit-media-parity-audit'", src)
        self.assertIn("register_rest_route( 'mad4b-scp/v1', '/unit-media-parity-remediate'", src)
        self.assertIn("current_user_can( 'manage_options' )", src)

    def test_defer_module_has_abspath_guard(self):
        src = (ROOT / 'wp-content/plugins/mad4b-site-control-plane/includes/000-mad4b-frontend-admin-plugin-defer.php').read_text()
        self.assertIn('ABSPATH', src)

    def test_policy_ops_allowlists_semantic_qv_options(self):
        src = (ROOT / 'wp-content/plugins/mad4b-site-control-plane/includes/class-mad4b-scp-site-policy-operations.php').read_text()
        self.assertIn("'unit-qv-bridge-enabled' => 'mad4b_unit_qv_bridge_enabled'", src)
        self.assertIn("'unit-qv-frame-extra-css' => 'mad4b_unit_qv_frame_extra_css_v1'", src)

    def test_scp_version_header_matches_0_4_248(self):
        src = (ROOT / 'wp-content/plugins/mad4b-site-control-plane/mad4b-site-control-plane.php').read_text()
        self.assertIn('Version: 0.4.250', src)


if __name__ == '__main__':
    unittest.main()
