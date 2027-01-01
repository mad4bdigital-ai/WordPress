import unittest
from pathlib import Path
import sys

RUNTIME_DIR = Path(__file__).resolve().parent
if str(RUNTIME_DIR) not in sys.path:
    sys.path.insert(0, str(RUNTIME_DIR))

import tenant_ux_compliance_reconcile_v1 as mod


class TestTenantUxComplianceReconcileV1(unittest.TestCase):
    def test_mu_bundle_detects_missing_companion_assets(self):
        paths = mod.expected_mu_relative_paths()
        source = {p: f"sha-{i}" for i, p in enumerate(paths)}
        target = dict(source)
        target["assets/mad4b-company-legal-copy.json"] = None
        target["assets/mad4b-consent-gateway.js"] = "different-sha"

        res = mod.evaluate_mu_bundle_parity(source, target)
        self.assertEqual(res["status"], "DRIFT")
        self.assertEqual(res["missing_in_target"], ["assets/mad4b-company-legal-copy.json"])
        self.assertEqual(len(res["drifted"]), 1)
        self.assertEqual(res["drifted"][0]["path"], "assets/mad4b-consent-gateway.js")

    def test_mu_bundle_passes_when_all_php_and_assets_match(self):
        paths = mod.expected_mu_relative_paths()
        digests = {p: f"sha-{i}" for i, p in enumerate(paths)}
        res = mod.evaluate_mu_bundle_parity(digests, digests)
        self.assertEqual(res["status"], "PASS")
        self.assertEqual(res["matched_count"], len(paths))

    def test_legacy_bridge_shadowing_detects_drift_and_parity(self):
        digests = {
            "wp-content/plugins/mad4b-experience/src/presentation/assets/mad4b-footer.css": "aaa",
            "wp-content/mu-plugins/mad4b-footer-bridge/assets/mad4b-footer.css": "bbb",
            "wp-content/plugins/mad4b-experience/src/presentation/assets/mad4b-footer-interactions.js": "ccc",
            "wp-content/mu-plugins/mad4b-footer-bridge/assets/mad4b-footer-interactions.js": "ccc",
            "wp-content/plugins/mad4b-platform/legacy-mu-tree/assets/mad4b-passport-country-ajax-v1.css": "ddd",
            "wp-content/mu-plugins/assets/mad4b-passport-country-ajax-v1.css": None,
            "wp-content/plugins/mad4b-platform/legacy-mu-tree/assets/mad4b-passport-country-ajax-v1.js": "eee",
            "wp-content/mu-plugins/assets/mad4b-passport-country-ajax-v1.js": None,
        }
        res = mod.evaluate_legacy_bridge_shadowing(digests)
        self.assertEqual(res["status"], "DRIFT")
        by_id = {f["id"]: f["state"] for f in res["findings"]}
        self.assertEqual(by_id["footer_css"], "SHADOW_DRIFT")
        self.assertEqual(by_id["footer_js"], "SHADOW_ACTIVE_PARITY")
        self.assertEqual(by_id["passport_country_css"], "CLEAN_NO_SHADOW")

    def test_elementor_widget_parity_catches_wpml_footer_style_and_reads_projected_plan(self):
        plan_doc = {
            "rows": {
                "46179": {
                    "title": "Footer EN",
                    "template_type": "footer",
                    "language": "en",
                    "data": [
                        {
                            "id": "sec1",
                            "elType": "container",
                            "elements": [
                                {
                                    "id": "w1",
                                    "elType": "widget",
                                    "widgetType": "wpml-language-switcher",
                                    "settings": {"style": "footer"},
                                }
                            ],
                        }
                    ],
                },
                "46180": {
                    "title": "Footer AR",
                    "template_type": "footer",
                    "language": "ar",
                    "data": [
                        {
                            "id": "w2",
                            "elType": "widget",
                            "widgetType": "wpml-language-switcher",
                            "settings": {},
                        }
                    ],
                },
            }
        }
        docs = mod.extract_documents_from_projected_plan(plan_doc)
        res = mod.evaluate_elementor_widget_parity(docs)
        self.assertEqual(res["status"], "DRIFT")
        self.assertEqual(res["documents_scanned"], 2)
        self.assertEqual(len(res["issues"]), 1)
        self.assertEqual(res["issues"][0]["code"], "WPML_SWITCHER_LEGACY_FOOTER_STYLE")
        self.assertEqual(res["issues"][0]["post_id"], "46179")

    def test_tenant_compliance_closure_requires_all_6_langs_cct_and_4_links(self):
        langs = ["en", "fr", "de", "es", "it", "ar"]
        ok_state = {
            "privacy_policy": {"option_bound": True, "published_languages": langs},
            "terms_conditions": {"option_bound": True, "published_languages": langs},
            "image_attribution": {"option_bound": True, "published_languages": langs},
            "media_rights_cct": {"table_exists": True, "cct_registered": True, "central_demo_rows_detected": 0},
            "footer_legal_shortcode": {"privacy": True, "terms": True, "cookie_settings": True, "image_credits": True},
        }
        self.assertEqual(mod.evaluate_tenant_compliance_closure(ok_state)["status"], "PASS")

        broken = dict(ok_state)
        broken["media_rights_cct"] = {"table_exists": False, "cct_registered": False, "central_demo_rows_detected": 2}
        broken["footer_legal_shortcode"] = {"privacy": True, "terms": True, "cookie_settings": False, "image_credits": False}
        res = mod.evaluate_tenant_compliance_closure(broken)
        self.assertEqual(res["status"], "DRIFT")
        codes = {i["code"] for i in res["issues"]}
        self.assertIn("MEDIA_RIGHTS_TABLE_MISSING", codes)
        self.assertIn("MEDIA_RIGHTS_CCT_UNREGISTERED", codes)
        self.assertIn("MEDIA_RIGHTS_CENTRAL_DEMO_ROWS_LEAKED", codes)
        self.assertIn("FOOTER_LEGAL_SHORTCODE_INCOMPLETE", codes)

    def test_payment_compliance_gate_blocks_production_warns_staging(self):
        base = {
            "card_marks_visible": True,
            "visa_asset_present": True,
            "mastercard_asset_present": True,
            "enabled_gateways": ["bacs"],
        }
        prod_res = mod.evaluate_payment_compliance_gate({**base, "environment": "production"})
        self.assertEqual(prod_res["status"], "BLOCKED_FOR_PRODUCTION")

        staging_res = mod.evaluate_payment_compliance_gate({**base, "environment": "staging"})
        self.assertEqual(staging_res["status"], "STAGING_WARNING_GATEWAY_INACTIVE")

        pass_res = mod.evaluate_payment_compliance_gate(
            {**base, "environment": "production", "enabled_gateways": ["stripe"]}
        )
        self.assertEqual(pass_res["status"], "PASS")


if __name__ == "__main__":
    unittest.main()
