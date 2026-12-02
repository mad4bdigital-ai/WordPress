"""Regression contract for environment-independent identity admission."""
from pathlib import Path
import unittest

ROOT = Path(__file__).resolve().parents[1] / "wp-content/plugins"

class EnvironmentIdentityPolicyTest(unittest.TestCase):
    def test_company_scope_matches_actual_environment(self):
        text = (ROOT / "mad4b-company-portfolio-manager/mad4b-company-portfolio-manager.php").read_text()
        self.assertIn("$environment=wp_get_environment_type();", text)
        self.assertIn("($profile['environment']??'')!==$environment", text)
        self.assertIn("($scope['environment']??'')!==$environment", text)
        self.assertIn("MAD4B_Native_VPS_Principal_V1::ledger($principal,$scope)", text)
        self.assertNotIn("($scope['environment']??'')!=='staging'", text)

    def test_admission_errors_do_not_claim_staging_is_required(self):
        text = (ROOT / "mad4b-company-portfolio-manager/mad4b-company-portfolio-manager.php").read_text()
        self.assertIn("Enrolled central platform administrator required", text)
        self.assertNotIn("Central platform admin on Staging required", text)

    def test_editorial_and_seo_modules_are_environment_neutral(self):
        directory = ROOT / "mad4b-content-creation-control"
        main = (directory / "mad4b-content-creation-control.php").read_text()
        self.assertNotIn("if ( 'staging' === wp_get_environment_type() )", main)
        self.assertIn("MAD4B_Editorial_Featured_Image_Gate::boot();", main)
        for path in directory.glob("*.php"):
            self.assertNotIn("wp_get_environment_type()!=='staging'", path.read_text())
            self.assertNotIn("https://tours.dev.mad4b.com/", path.read_text())

    def test_company_owner_activation_is_site_scoped_not_staging_only(self):
        text = (ROOT / "mad4b-company-portfolio-manager/includes/class-mad4b-scp-company-owner-activation.php").read_text()
        self.assertIn("MAD4B_Company_Portfolio_Manager_V1::staging()", text)
        self.assertIn("site_profile_environment_mismatch", text)
        self.assertIn("core_release_unavailable", text)
        self.assertNotIn("environment_not_staging", text)
        self.assertNotIn("0.4.0-rc.128", text)
        self.assertIn("wp_verify_nonce($nonce,'wp_rest')", text)

    def test_company_role_migration_requires_enrolled_site_and_owner_session(self):
        text = (ROOT / "mad4b-company-portfolio-manager/includes/class-mad4b-scp-company-master-admin.php").read_text()
        self.assertIn("'production','development'", text)
        self.assertIn("MAD4B_Company_Portfolio_Manager_V1::staging()", text)
        self.assertIn("MAD4B_SCP_Company_Owner_Activation::browserOwnerAuthorized()", text)
        self.assertNotIn("Company setup only allowed on Local or Staging", text)

    def test_company_owner_launchers_use_enrolled_host(self):
        for name in ("class-mad4b-company-experience-install-owner-launch.php", "class-mad4b-company-mu-deploy-owner-launch.php"):
            text = (ROOT / "mad4b-company-portfolio-manager/includes" / name).read_text()
            self.assertIn("MAD4B_Company_Portfolio_Manager_V1::staging()", text)
            self.assertNotIn("https://tours.dev.mad4b.com", text)
            self.assertNotIn("wp_get_environment_type()==='staging'", text)
            self.assertIn("MAD4B_Central_SSH_Command_Intake_V1::permitted", text)

    def test_native_scoped_write_uses_enrolled_host_not_staging_hostname(self):
        text = (ROOT / "mad4b-company-portfolio-manager/includes/class-mad4b-company-native-scoped-write-handler.php").read_text()
        self.assertIn("MAD4B_Company_Portfolio_Manager_V1::staging()", text)
        self.assertNotIn("https://tours.dev.mad4b.com", text)
        self.assertNotIn("EXACT_CENTRAL_STAGING_REQUIRED", text)
        self.assertIn("ENROLLED_CENTRAL_HOST_REQUIRED", text)
        self.assertIn("sodium_crypto_sign_verify_detached", text)

    def test_company_mail_bootstrap_is_not_staging_only(self):
        text = (ROOT / "mad4b-company-portfolio-manager/mad4b-company-portfolio-manager.php").read_text()
        prelude = text.split("final class MAD4B_Company_Portfolio_Manager_V1", 1)[0]
        self.assertNotIn("wp_get_environment_type() === 'staging'", prelude)
        for name in ("class-mad4b-scp-company-communication.php", "class-mad4b-scp-company-email-routing.php", "class-mad4b-scp-company-sender-policy.php"):
            self.assertIn("require_once __DIR__ . '/includes/" + name + "';", prelude)

    def test_company_modules_require_enrolled_identity(self):
        text = (ROOT / "mad4b-company-portfolio-manager/mad4b-company-portfolio-manager.php").read_text()
        modules = text.split("// Company domain features are mounted at the original Core bootstrap boundary.", 1)[1]
        self.assertNotIn("wp_get_environment_type() === 'staging'", modules)
        self.assertNotIn("wp_get_environment_type()==='staging'", modules)
        self.assertNotIn("wp_get_environment_type() !== 'staging'", modules)
        self.assertGreaterEqual(modules.count("MAD4B_Company_Portfolio_Manager_V1::staging()"), 8)

    def test_control_plane_company_bootstrap_requires_identity_admission(self):
        text = (ROOT / "mad4b-site-control-plane/mad4b-site-control-plane.php").read_text()
        self.assertIn("MAD4B_Company_Portfolio_Manager_V1::staging()", text)
        self.assertNotIn("if ( 'staging' === wp_get_environment_type() ) {\n\t// Company Communication", text)
        self.assertIn("0 === strpos( $mad4b_scp_early_rest_path, '/mad4b-content-readiness/v1/' )", text)

    def test_readiness_routes_not_staging_locked(self):
        text = (ROOT / "mad4b-site-control-plane/mad4b-site-control-plane.php").read_text()
        self.assertIn("Readiness routes are registered across environments", text)
        self.assertIn("class_exists('MAD4B_SCP_Readiness_Integrations', false)", text)
        self.assertNotIn("if ( 'staging' === wp_get_environment_type() ) {\n\tMAD4B_SCP_Readiness_Integrations::boot();", text)

    def test_serp_evidence_policy_loads_in_all_environments(self):
        text = (ROOT / "mad4b-content-creation-control/mad4b-content-creation-control.php").read_text()
        self.assertIn("// SERP evidence policy is non-mutating", text)
        self.assertIn("require_once __DIR__ . '/class-mad4b-serp-policy.php';", text.split("final class MAD4B_Content_Creation_Control_Bridge")[0])
        self.assertEqual(text.count("require_once __DIR__ . '/class-mad4b-serp-policy.php';"), 1)
        self.assertLess(text.index("require_once __DIR__ . '/class-mad4b-serp-policy.php';"), text.index("'class-mad4b-serp-policy-admin.php'"))

    def test_staging_only_seo_boot_callbacks_are_not_registered_on_production(self):
        text = (ROOT / "mad4b-content-creation-control/mad4b-content-creation-control.php").read_text()
        for name in ("MAD4B_SEO_Content_Lifecycle", "MAD4B_SEO_Cycle_Admin", "MAD4B_SEO_Image_Lifecycle", "MAD4B_SEO_Render_Audit"):
            self.assertIn(f"if (class_exists('{name}', false)) add_action('plugins_loaded', ['{name}','boot']", text)

    def test_content_hub_uses_capability_and_feature_flag(self):
        text = (ROOT / "mad4b-content-creation-control/mad4b-content-creation-control.php").read_text()
        self.assertIn("getenv('MAD4B_CENTRAL_HUB_ENABLED') !== '1'", text)
        self.assertIn("($data['controller_enabled'] ?? false) === true", text)
        self.assertNotIn("getenv('MAD4B_CENTRAL_HUB_ENABLED') !== '1' || wp_get_environment_type() !== 'staging'", text)

if __name__ == "__main__": unittest.main()
