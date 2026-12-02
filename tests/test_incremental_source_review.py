"""Immutable source review planning; candidates never qualify as approval."""
import copy
import json
from pathlib import Path
import subprocess
import sys
import tempfile
import unittest
from unittest import mock

ROOT = Path(__file__).resolve().parents[1]
sys.path.insert(0, str(ROOT / "tools"))
import production_readiness_registry as reg


class IncrementalReviewTests(unittest.TestCase):
    def test_real_git_delta_and_historical_evidence(self):
        policy = json.loads((ROOT / reg.COVERAGE).read_text())
        path = reg.PLUGIN + "includes/fixture-review.php"
        reused = reg.PLUGIN + "includes/fixture-reviewed.php"
        old_test = "tests/old.php"
        new_test = "tests/new.py"
        unrelated = "tests/unrelated.php"
        with tempfile.TemporaryDirectory() as tmp:
            root = Path(tmp)
            def git(*args):
                return subprocess.check_output(["git", "-C", tmp, *args], text=True).strip()
            def write(p, value):
                f = root / p
                f.parent.mkdir(parents=True, exist_ok=True)
                f.write_text(value)
            git("init", "-q")
            git("config", "user.name", "Fixture")
            git("config", "user.email", "fixture@example.invalid")
            write(path, "<?php return 1;")
            write(reused, "<?php return 2;")
            write(old_test, "<?php /* historical evidence */")
            git("add", ".")
            git("commit", "-qm", "base")
            base = git("rev-parse", "HEAD")
            old_blob = git("rev-parse", base + ":" + path)
            policy["reviewed_changes"] = [{
                "path": path, "source_blob_sha": old_blob, "regression_tests": [old_test]
            }]
            write(path, "<?php return 3;")
            write(reused, "<?php return 4;")
            write(new_test, "# references fixture-review.php")
            write(unrelated, "<?php /* no matching source */")
            git("add", ".")
            git("commit", "-qm", "head")
            head = git("rev-parse", "HEAD")
            failure = {"id": "behavior:" + path, "source": path, "risk": "P0",
                       "controls": ["PLATFORM-01"], "reasons": ["exact_source_change_review_missing"]}
            reviewed = [{"path": reused, "git_blob": git("rev-parse", head + ":" + reused)}]
            original = copy.deepcopy(policy)
            with mock.patch.object(reg, "ROOT", root):
                changed = reg.changed_paths(base, head)
                plan = reg.incremental_source_review(base, head, policy, changed, [failure], reviewed)
                self.assertEqual(plan, reg.incremental_source_review(base, head, policy, changed, [failure], reviewed))
                self.assertEqual(plan["reviewed_source_reused"], 1)
                self.assertEqual(plan["pending_source_count"], 1)
                self.assertEqual(plan["review_records_created"], 0)
                item = plan["items"][0]
                self.assertEqual(item["head_blob"], git("rev-parse", head + ":" + path))
                self.assertTrue(item["base_review_present"])
                self.assertEqual([x["path"] for x in item["test_candidates"]], [new_test, old_test])
                self.assertTrue(item["test_candidates"][0]["changed_in_pr"])
                self.assertFalse(item["test_candidates"][1]["changed_in_pr"])
                self.assertTrue(all(not x["executed"] and not x["reviewed"] for x in item["test_candidates"]))
                self.assertFalse(plan["authorizing"])
                self.assertEqual(policy, original)
                # A changed source cannot disappear from review planning.
                with self.assertRaises(ValueError):
                    reg.incremental_source_review(base, head, policy, changed, [], reviewed)
                # A new source revision cannot reuse the earlier accepted blob.
                with self.assertRaises(ValueError):
                    reg.incremental_source_review(base, head, policy, changed, [failure],
                        [{"path": reused, "git_blob": "a"*40}])

    def test_reuses_architecture_dependency_analyzer_without_authority(self):
        source, dependent = "source_file:a.php", "source_file:b.php"
        head = "b"*40
        plan = {"exact_head_sha": head, "items": [{"path": "a.php"}, {"path": "missing.php"}]}
        graph = {"contract": "mad4b.architecture.evidence-graph.v1",
                 "source_commit": head, "transfer_authorized": False,
                 "nodes": [{"id": source}, {"id": dependent}],
                 "edges": [{"source": dependent, "target": source, "relation": "LOADS_CANDIDATE"}]}
        result = reg.attach_architecture_review_candidates(plan, graph)["architecture_candidates"]
        self.assertEqual(result["declared_impacted"], [source])
        self.assertEqual(result["lexical_candidate_impacted"], [source, dependent])
        self.assertEqual(result["missing_roots"], ["source_file:missing.php"])
        self.assertFalse(result["authorizing"])
        self.assertFalse(result["coverage_complete"])
        for bad in ({**graph, "source_commit": "c"*40}, {**graph, "transfer_authorized": True}):
            with self.assertRaises(ValueError):
                reg.attach_architecture_review_candidates(plan, bad)


if __name__ == "__main__":
    unittest.main()
