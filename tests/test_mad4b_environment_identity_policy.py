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

    def test_company_modules_require_enrolled_identity(self):
        text = (ROOT / "mad4b-company-portfolio-manager/mad4b-company-portfolio-manager.php").read_text()
        modules = text.split("// Company domain features are mounted at the original Core bootstrap boundary.", 1)[1]
        self.assertNotIn("wp_get_environment_type() === 'staging'", modules)
        self.assertNotIn("wp_get_environment_type()==='staging'", modules)
        self.assertNotIn("wp_get_environment_type() !== 'staging'", modules)
        self.assertGreaterEqual(modules.count("MAD4B_Company_Portfolio_Manager_V1::staging()"), 8)

    def test_content_hub_uses_capability_and_feature_flag(self):
        text = (ROOT / "mad4b-content-creation-control/mad4b-content-creation-control.php").read_text()
        self.assertIn("getenv('MAD4B_CENTRAL_HUB_ENABLED') !== '1'", text)
        self.assertIn("($data['controller_enabled'] ?? false) === true", text)
        self.assertNotIn("getenv('MAD4B_CENTRAL_HUB_ENABLED') !== '1' || wp_get_environment_type() !== 'staging'", text)

if __name__ == "__main__": unittest.main()
