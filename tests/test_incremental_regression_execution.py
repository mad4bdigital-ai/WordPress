"""Candidate selection and receipts cannot approve a source review."""
from pathlib import Path
import sys
import unittest
from unittest import mock

ROOT = Path(__file__).resolve().parents[1]
sys.path.insert(0, str(ROOT / "tools"))
import readiness_test_execution as runner
import production_readiness_registry as registry

A = "wp-content/plugins/mad4b-site-control-plane/tests/maintainability-domain-service-runtime.php"
B = "wp-content/plugins/mad4b-site-control-plane/tests/adaptive-runtime-convergence-runtime.php"

def candidate(path, changed=True):
    return {"path": path, "changed_in_pr": changed}

class IncrementalExecution(unittest.TestCase):
    def test_round_robin_deduplication_and_admission(self):
        plan = {"items": [
            {"test_candidates": [candidate(A), candidate("tests/arbitrary.py"), candidate(B)]},
            {"test_candidates": [candidate(B), candidate("tests/execution-authority-identity-native-hermetic.php"),
                                 candidate("wp-content/plugins/mad4b-site-control-plane/tests/admin-pages-wordpress.php")]},
            {"test_candidates": [candidate(A, False), candidate("tests/unknown.php")]},
        ]}
        self.assertEqual(runner.candidate_execution_selection(plan, 1), [A])
        self.assertEqual(runner.candidate_execution_selection(plan, 2), sorted([A, B]))
        self.assertEqual(runner.admitted_candidate_paths(plan), {A, B})
        for maximum in (0, 65, True):
            with self.assertRaises(ValueError):
                runner.candidate_execution_selection(plan, maximum)

    def test_unchanged_mapped_tests_use_spare_budget_only(self):
        historical = {**candidate(A, False), "reasons": ["HISTORICAL_REVIEW_REGRESSION"]}
        plan = {"items": [{"test_candidates": [historical]}, {"test_candidates": [candidate(B)]}]}
        self.assertEqual(runner.candidate_execution_selection(plan, 1), [B])
        self.assertEqual(runner.candidate_execution_selection(plan, 2), sorted([A, B]))
        historical["reasons"] = ["BASE_REVIEW_REGRESSION"]
        self.assertEqual(runner.admitted_candidate_paths(plan), {A, B})
        historical["reasons"] = ["CHANGED_TEST_SOURCE_REFERENCE"]
        self.assertEqual(runner.admitted_candidate_paths(plan), {B})
        self.assertFalse(registry.same_pr_regression_coverage([A], {B}))

    def test_rejects_forged_or_mutable_plan_before_executor(self):
        head = "a"*40
        plan = {"contract": "mad4b.incremental-source-review-plan.v1", "exact_head_sha": head,
                "base_sha": "b"*40, "authorizing": False, "production_authorized": False, "items": []}
        result = mock.Mock(returncode=0, stdout=(head+"\n").encode())
        with mock.patch.object(registry, "git", return_value=result), \
             mock.patch.object(registry, "evaluate", return_value={"incremental_source_review": {**plan, "items": [1]}}), \
             mock.patch.object(runner, "run_tests") as execute:
            with self.assertRaisesRegex(ValueError, "differs"):
                runner.run_incremental_candidates(plan, head, 10, 1)
            execute.assert_not_called()
        result.returncode = 1
        with mock.patch.object(registry, "git", return_value=result), \
             mock.patch.object(runner, "run_tests") as execute:
            with self.assertRaisesRegex(ValueError, "clean exact"):
                runner.run_incremental_candidates(plan, head, 10, 1)
            execute.assert_not_called()

if __name__ == "__main__":
    unittest.main()
