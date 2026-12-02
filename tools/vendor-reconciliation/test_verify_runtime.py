import importlib.util
import pathlib
import unittest

spec = importlib.util.spec_from_file_location("verify_runtime", pathlib.Path(__file__).with_name("verify_runtime.py"))
mod = importlib.util.module_from_spec(spec)
spec.loader.exec_module(mod)


class RuntimeVerificationTests(unittest.TestCase):
    def test_expected_capability_passes(self):
        plan = {"plugins": [{"slug": "demo", "probes_configured": True,
                              "abilities": ["demo/run"], "rest_routes": ["/demo/v1/run"]}]}
        found = {"plugins": {"demo": {"abilities": ["demo/run"], "rest_routes": ["/demo/v1/run"]}}}
        self.assertTrue(mod.compare(plan, found)["eligible"])

    def test_missing_capability_fails(self):
        plan = {"plugins": [{"slug": "demo", "probes_configured": True,
                              "abilities": ["demo/run"], "rest_routes": []}]}
        self.assertFalse(mod.compare(plan, {"plugins": {"demo": {"abilities": []}}})["eligible"])

    def test_unconfigured_probe_fails(self):
        plan = {"plugins": [{"slug": "demo", "probes_configured": False,
                              "abilities": [], "rest_routes": []}]}
        self.assertFalse(mod.compare(plan, {"plugins": {}})["eligible"])


if __name__ == "__main__":
    unittest.main()
