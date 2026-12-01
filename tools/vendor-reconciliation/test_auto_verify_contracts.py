import importlib.util
import pathlib
import unittest

spec = importlib.util.spec_from_file_location("auto_verify_contracts", pathlib.Path(__file__).with_name("auto_verify_contracts.py"))
mod = importlib.util.module_from_spec(spec)
spec.loader.exec_module(mod)


class AutoContractTests(unittest.TestCase):
    def setUp(self):
        self.candidate = {"plugins": [{"slug": "vendor", "version": "1.2.3", "package_sha256": "abc",
                                       "probes": {"abilities": ["custom/run"], "rest_routes": []}}]}
        self.observed = {"plugins": {"vendor": {"abilities": ["custom/run"], "rest_routes": []}}}
        self.packages = {"packages": [{"slug": "vendor", "version": "1.2.3", "sha256": "abc"}]}

    def test_verified_but_not_deployable(self):
        result = mod.validate(self.candidate, self.observed, self.packages)
        self.assertTrue(result["runtime_verified"])
        self.assertFalse(result["approved_for_deployment"])

    def test_capability_drift_fails(self):
        self.observed["plugins"]["vendor"]["abilities"] = ["different/run"]
        self.assertFalse(mod.validate(self.candidate, self.observed, self.packages)["runtime_verified"])

    def test_combined_runtime_missing_ability_fails(self):
        combined = {"abilities": [], "rest_routes": []}
        result = mod.validate(self.candidate, self.observed, self.packages, combined)
        self.assertFalse(result["runtime_verified"])
        self.assertTrue(any("combined_runtime_missing" in item for item in result["failures"]))

    def test_combined_runtime_with_ability_passes(self):
        combined = {"abilities": ["custom/run"], "rest_routes": []}
        result = mod.validate(self.candidate, self.observed, self.packages, combined)
        self.assertTrue(result["runtime_verified"])
        self.assertFalse(result["approved_for_deployment"])

    def test_package_hash_drift_fails(self):
        self.packages["packages"][0]["sha256"] = "different"
        self.assertFalse(mod.validate(self.candidate, self.observed, self.packages)["runtime_verified"])


if __name__ == "__main__":
    unittest.main()
