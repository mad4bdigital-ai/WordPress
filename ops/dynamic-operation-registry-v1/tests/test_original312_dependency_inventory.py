"""Offline source-index tests. No authorization simulation."""
import sys
from pathlib import Path
import unittest
sys.path.insert(0, str(Path(__file__).resolve().parents[1]))
from original312_dependency_inventory import inventory, locate, SEEDS


class DependencyInventoryTests(unittest.TestCase):
    def test_method_scope(self):
        source = "function first() {\n anchor();\n}\nfunction second() {\n other();\n}"
        self.assertEqual(locate(source, "first", ("anchor()",)), [2])
        self.assertIsNone(locate(source, "first", ("other()",)))
        self.assertIsNone(locate(source, "absent", ("anchor()",)))

    def test_ambiguous_method_not_admitted(self):
        self.assertIsNone(locate("function a(){ x(); } function a(){ x(); }", "a", ("x()",)))

    def test_missing_source_never_implies_authority(self):
        result = inventory(lambda _: None, "a"*40)
        self.assertEqual(result["source_reference_count"], 0)
        self.assertEqual(result["dependency_count"], len(SEEDS))
        for flag in ("complete_dependency_graph", "runtime_inputs_bound", "authorizing", "execution_ready"):
            self.assertFalse(result[flag])
        self.assertTrue(all(not r["transaction_bound"] for r in result["dependencies"]))

    def test_all_observed_still_not_runtime_bound(self):
        sources = {}
        for _, path, method, _, anchors in SEEDS:
            sources.setdefault(path, []).append("function "+method+"(){\n"+"\n".join(anchors)+"\n}")
        result = inventory(lambda path: "\n".join(sources[path]).encode(), "b"*40)
        self.assertEqual(result["source_reference_count"], len(SEEDS))
        self.assertFalse(result["execution_ready"])
        self.assertFalse(result["runtime_inputs_bound"])
        self.assertTrue(all(r["source_sha256"] and not r["runtime_input_bound"] for r in result["dependencies"]))


if __name__ == "__main__":
    unittest.main()
