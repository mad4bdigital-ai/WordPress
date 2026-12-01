import importlib.util
import pathlib
import unittest

spec = importlib.util.spec_from_file_location("compatibility_gate", pathlib.Path(__file__).with_name("compatibility_gate.py"))
gate = importlib.util.module_from_spec(spec)
spec.loader.exec_module(gate)


def package():
    return {"packages": [{"slug": "fluent-crm", "sha256": "a" * 64, "version": "3.3.5",
                          "approved_for_deployment": False, "comparison": {"status": "compared"}}]}


def evidence():
    return {"schema_version": 1, "environment": {"wordpress_version": "7.1", "php_version": "8.5"},
            "plugins": {"fluent-crm": {**{key: True for key in gate.REQUIRED}, "package_sha256": "a" * 64, "version": "3.3.5"}}}


class CompatibilityGateTests(unittest.TestCase):
    def test_complete_evidence_is_eligible_but_not_deployed(self):
        result = gate.assess(package(), evidence())
        self.assertTrue(result["eligible"])
        self.assertTrue(result["review_required"])
        self.assertFalse(result["deployment_performed"])

    def test_missing_mcp_test_fails_closed(self):
        e = evidence()
        e["plugins"]["fluent-crm"].pop("mcp_adapter")
        self.assertFalse(gate.assess(package(), e)["eligible"])

    def test_missing_local_source_comparison_fails(self):
        p = package()
        p["packages"][0]["comparison"]["status"] = "local_source_not_supplied"
        self.assertFalse(gate.assess(p, evidence())["eligible"])

    def test_wrong_package_hash_fails(self):
        e = evidence()
        e["plugins"]["fluent-crm"]["package_sha256"] = "b" * 64
        self.assertFalse(gate.assess(package(), e)["eligible"])

    def test_empty_report_fails(self):
        self.assertFalse(gate.assess({"packages": []}, evidence())["eligible"])


if __name__ == "__main__":
    unittest.main()
