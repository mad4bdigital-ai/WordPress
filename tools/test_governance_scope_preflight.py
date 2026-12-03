#!/usr/bin/env python3
import unittest
from governance_scope_preflight import plan, protected_inventory

BASE = "a" * 40
SOURCE = """
POLICY = ".github/policy.json"
IMMUTABLE_FEATURE_PATHS = {POLICY, "tools/collector.py"}
RELEASE_CRITICAL_ROOT_PATHS = {".github/workflows/release.yml"}
GOVERNANCE_SUPPORT_PATHS = {"tools/test_existing.py"}
SENSITIVE_REPOSITORY_ROOT_PATHS = (IMMUTABLE_FEATURE_PATHS
    | RELEASE_CRITICAL_ROOT_PATHS | GOVERNANCE_SUPPORT_PATHS)
"""


class PreflightTests(unittest.TestCase):
    def report(self, paths, source=SOURCE):
        result = plan(source, paths, "ci/example", BASE)
        for key in ("live_master_verified", "branch_admitted",
                    "authorization_granted", "merge_authorized"):
            self.assertIs(result[key], False)
        return result

    def test_mixed_scope(self):
        result = self.report(["tools/collector.py", "tools/test_new.py"])
        self.assertTrue(result["mixed_scope_detected"])
        self.assertEqual(result["outside_root_inventory"], ["tools/test_new.py"])
        self.assertIn("MIXED_SCOPE_REVIEW_REQUIRED", result["required_reviews"])

    def test_protected_only(self):
        result = self.report([".github/policy.json", "tools/test_existing.py"])
        self.assertFalse(result["mixed_scope_detected"])
        self.assertIn("EXACT_HEAD_OWNER_ATTESTATION_REQUIRED", result["required_reviews"])

    def test_other_only_not_authorized(self):
        result = self.report(["docs/guide.md"])
        self.assertEqual(result["protected_root_paths"], [])
        self.assertIn("INDEPENDENT_FEATURE_BOUNDARY_REQUIRED", result["required_reviews"])

    def test_baseline_source_not_executed(self):
        self.assertEqual(protected_inventory(SOURCE + "\nraise RuntimeError('never execute')\n"),
                         protected_inventory(SOURCE))

    def test_unsupported_and_ambiguous_definitions(self):
        for source in (SOURCE.replace("{POLICY, ", "{make_path(), "),
                       SOURCE + "\nIMMUTABLE_FEATURE_PATHS = {'x'}\n",
                       SOURCE.replace("| GOVERNANCE_SUPPORT_PATHS)", ")")):
            with self.assertRaises(ValueError):
                self.report(["tools/collector.py"], source)

    def test_invalid_paths(self):
        for path in ("../secret", "/tmp/file", "tools/../x", "a//b", "a\\b"):
            with self.assertRaises(ValueError):
                self.report([path])

    def test_exact_baseline_required(self):
        with self.assertRaises(ValueError):
            plan(SOURCE, ["tools/collector.py"], "ci/example", "master")


if __name__ == "__main__":
    unittest.main()
