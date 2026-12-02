import importlib.util
import pathlib
import unittest

spec = importlib.util.spec_from_file_location("runtime_plan", pathlib.Path(__file__).with_name("runtime_plan.py"))
module = importlib.util.module_from_spec(spec)
spec.loader.exec_module(module)


class DynamicPlanTests(unittest.TestCase):
    def test_inventory_is_dynamic(self):
        result = module.plan({"plugins": [
            {"slug": "one", "probes": {"abilities": ["one/do"], "rest_routes": ["/one/v1/test"]}},
            {"slug": "another-plugin"}]})
        self.assertEqual(len(result["plugins"]), 2)
        self.assertEqual(result["plugins"][0]["abilities"], ["one/do"])
        self.assertEqual(result["plugins"][1]["rest_routes"], [])
        self.assertFalse(result["plugins"][1]["probes_configured"])

    def test_reject_invalid_probe(self):
        with self.assertRaises(ValueError):
            module.plan({"plugins": [{"slug": "one", "probes": {"abilities": [42]}}]})

    def test_duplicate_slug_fails(self):
        with self.assertRaises(ValueError):
            module.plan({"plugins": [{"slug": "one"}, {"slug": "one"}]})

    def test_reject_empty_inventory(self):
        with self.assertRaises(ValueError):
            module.plan({"plugins": []})


if __name__ == "__main__":
    unittest.main()
