import importlib.util
import unittest
from pathlib import Path

spec = importlib.util.spec_from_file_location("planner", Path(__file__).resolve().parents[1] / "tools/plan-native-listing-reconciliation.py")
planner = importlib.util.module_from_spec(spec)
spec.loader.exec_module(planner)

LEAF = ["listing", "properties", "ar"]
ROOT = ["listing", "grid", "ar"]
SHARED = ["listing", "accordion", "shared"]

def row(key, ident, sha="a", deps=()):
    return dict(kind=key[0], identity=key[1], language=key[2], id=ident,
                semantic_sha256=sha * 64, dependencies=list(deps))

def bundle(target=()):
    return dict(source_site="central", target_site="are",
                source=[row(ROOT, 46557, deps=[LEAF, SHARED]), row(LEAF, 48651), row(SHARED, 56197)],
                target=list(target), roots=[ROOT])

class TestPlanner(unittest.TestCase):
    def test_dependency_order_and_shared_reuse(self):
        result = planner.plan(bundle([row(SHARED, 43976)]))
        self.assertEqual([s["key"] for s in result["steps"]], [LEAF, SHARED, ROOT])
        self.assertEqual([s["action"] for s in result["steps"]], ["MISSING", "REUSE_CANDIDATE", "MISSING"])
        self.assertFalse(result["authorizing"])
        self.assertFalse(result["mutation_performed"])

    def test_ids_are_not_identity(self):
        result = planner.plan(bundle([row(["listing", "other", "ar"], 46557)]))
        self.assertEqual(result["steps"][-1]["action"], "MISSING")

    def test_language_not_substituted(self):
        result = planner.plan(bundle([row(["listing", "properties", "en"], 43588)]))
        self.assertEqual(result["steps"][0]["action"], "MISSING")

    def test_ambiguous(self):
        result = planner.plan(bundle([row(LEAF, 8), row(LEAF, 9)]))
        self.assertEqual(result["steps"][0]["action"], "AMBIGUOUS")

    def test_drift(self):
        result = planner.plan(bundle([row(LEAF, 8, "b")]))
        self.assertEqual(result["steps"][0]["action"], "REVIEW_DRIFT")

    def test_cycle(self):
        data = bundle()
        data["source"][1]["dependencies"] = [ROOT]
        with self.assertRaisesRegex(ValueError, "DEPENDENCY_CYCLE"):
            planner.plan(data)

    def test_missing_source(self):
        data = bundle()
        data["source"].pop(1)
        with self.assertRaisesRegex(ValueError, "SOURCE_IDENTITY_NOT_UNIQUE"):
            planner.plan(data)

    def test_duplicate_local_id(self):
        with self.assertRaisesRegex(ValueError, "DUPLICATE_LOCAL_ID"):
            planner.plan(bundle([row(LEAF, 8), row(SHARED, 8)]))

if __name__ == "__main__":
    unittest.main()
