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

class TestInventory(unittest.TestCase):
    def inputs(self):
        def observed(ident, language="en", sha="a"):
            return dict(kind="listing", id=ident, language=language,
                        status="publish", document_sha256=sha * 64)
        def binding(key, ident, lang="en", sha="a", deps=()):
            return dict(kind=key[0], identity=key[1], language=key[2], id=ident,
                        observed_language=lang, expected_document_sha256=sha * 64,
                        dependencies=list(deps))
        manifest = dict(source_site="central", target_site="are", roots=[ROOT],
                        source_bindings=[binding(ROOT, 46557, "ar", deps=[SHARED]),
                                         binding(SHARED, 56197)],
                        target_bindings=[binding(SHARED, 43976)])
        source = dict(site="central", complete=True,
                      rows=[observed(46557, "ar"), observed(56197)])
        target = dict(site="are", complete=True, rows=[observed(43976)])
        return manifest, source, target

    def test_exact_document_and_unbound(self):
        result = planner.plan_inventory(*self.inputs())
        self.assertEqual([s["action"] for s in result["steps"]],
                         ["EXACT_DOCUMENT_REUSE_CANDIDATE", "UNBOUND_TARGET_REVIEW"])
        self.assertFalse(result["authorizing"])
        self.assertEqual(len(result["inventory_evidence_sha256"]["source"]), 64)

    def test_unbound_target_does_not_claim_absence(self):
        manifest, source, target = self.inputs()
        target["rows"].append(dict(kind="listing", id=777, language="ar",
                                   status="publish", document_sha256="a"*64))
        self.assertEqual(planner.plan_inventory(manifest, source, target)["steps"][-1]["action"],
                         "UNBOUND_TARGET_REVIEW")

    def test_stale_binding(self):
        manifest, source, target = self.inputs()
        target["rows"][0]["document_sha256"] = "b"*64
        with self.assertRaisesRegex(ValueError, "INVENTORY_DOCUMENT_DRIFT"):
            planner.plan_inventory(manifest, source, target)

    def test_language_and_status(self):
        for field, value, code in [("language", "de", "INVENTORY_LANGUAGE_MISMATCH"),
                                   ("status", "draft", "INVENTORY_ROW_NOT_PUBLISHED")]:
            manifest, source, target = self.inputs()
            target["rows"][0][field] = value
            with self.assertRaisesRegex(ValueError, code):
                planner.plan_inventory(manifest, source, target)

    def test_incomplete_inventory(self):
        manifest, source, target = self.inputs()
        target["complete"] = False
        with self.assertRaisesRegex(ValueError, "INVENTORY_INCOMPLETE"):
            planner.plan_inventory(manifest, source, target)

    def test_site_binding(self):
        manifest, source, target = self.inputs()
        target["site"] = "other"
        with self.assertRaisesRegex(ValueError, "INVENTORY_SITE_MISMATCH"):
            planner.plan_inventory(manifest, source, target)

if __name__ == "__main__":
    unittest.main()
