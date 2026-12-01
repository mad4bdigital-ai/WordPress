import importlib.util
import pathlib
import unittest

spec = importlib.util.spec_from_file_location("discover_capabilities", pathlib.Path(__file__).with_name("discover_capabilities.py"))
mod = importlib.util.module_from_spec(spec)
spec.loader.exec_module(mod)


class DiscoveryTests(unittest.TestCase):
    def test_delta_uses_real_capabilities_not_slug(self):
        baseline = {"abilities": ["core/read"], "rest_routes": ["/wp/v2/types"]}
        snapshots = {"fluent-crm": {"abilities": ["core/read", "custom-namespace/send"],
                                     "rest_routes": ["/wp/v2/types", "/unrelated-name/v1"]}}
        result = mod.build(baseline, snapshots)
        self.assertEqual(result["plugins"]["fluent-crm"]["abilities"], ["custom-namespace/send"])
        self.assertEqual(result["plugins"]["fluent-crm"]["rest_routes"], ["/unrelated-name/v1"])
        self.assertFalse(result["approved"])

    def test_detects_removed_capabilities(self):
        result = mod.delta({"abilities": ["core/read"]}, {"abilities": []})
        self.assertEqual(result["removed_abilities"], ["core/read"])


if __name__ == "__main__":
    unittest.main()
