#!/usr/bin/env python3
import unittest
from pathlib import Path
from unittest.mock import patch
import subprocess
import importlib.util
from unified_branch_census import governance_observation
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

    def test_candidate_relation_does_not_change_protected_inventory(self):
        paths = ["tools/collector.py", "tools/test_new.py"]
        candidate = 'from pathlib import Path\nPath(__file__).with_name("collector.py")\nraise RuntimeError("never execute")\n'
        result = plan(SOURCE, paths, "ci/example", BASE,
                      {"tools/test_new.py": candidate})
        self.assertEqual(result["protected_root_paths"], ["tools/collector.py"])
        self.assertEqual(result["outside_root_inventory"], ["tools/test_new.py"])
        self.assertEqual(result["candidate_test_relations"][0]["related_protected_paths"],
                         ["tools/collector.py"])
        self.assertTrue(result["mixed_scope_detected"])
        self.assertIn("MIXED_SCOPE_REVIEW_REQUIRED", result["required_reviews"])
        for key in ("branch_admitted", "authorization_granted", "merge_authorized",
                    "relationship_discovery_grants_authority"):
            self.assertIs(result[key], False)

    def test_candidate_import_and_unrelated_names(self):
        result = plan(SOURCE, ["tools/collector.py", "tools/test_new.py"],
                      "ci/example", BASE,
                      {"tools/test_new.py": "import collector\nimport arbitrary\n"})
        self.assertEqual(result["candidate_test_relations"][0]["related_protected_paths"],
                         ["tools/collector.py"])

    def test_candidate_missing_or_invalid_is_not_evidence(self):
        for sources in ({}, {"tools/test_new.py": "def invalid("}):
            result = plan(SOURCE, ["tools/collector.py", "tools/test_new.py"],
                          "ci/example", BASE, sources)
            self.assertEqual(result["candidate_test_relations"][0]["status"],
                             "source_unavailable")
            self.assertTrue(result["mixed_scope_detected"])
            self.assertFalse(result["authorization_granted"])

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


class CensusIntegrationTests(unittest.TestCase):
    def test_census_imported_by_file_path(self):
        spec = importlib.util.spec_from_file_location('isolated_census', Path(__file__).with_name('unified_branch_census.py'))
        module = importlib.util.module_from_spec(spec)
        spec.loader.exec_module(module)
        self.assertEqual(module.preflight_module().plan(SOURCE, ['tools/collector.py'], 'ci/example', BASE)['protected_root_paths'], ['tools/collector.py'])

    def test_complete_diff_not_tip_sample(self):
        with patch("unified_branch_census.git", return_value=(0, "")), \
             patch("unified_branch_census.subprocess.check_output",
                   return_value=bytes([0]).join((b"tools/collector.py", b"tools/test_new.py", b""))) as diff:
            report = governance_observation(Path("."), BASE, SOURCE, "b" * 40, "ci/example")
        self.assertEqual(report["status"], "observed")
        self.assertTrue(report["mixed_scope_detected"])
        self.assertEqual(report["outside_root_inventory"], ["tools/test_new.py"])
        self.assertFalse(report["merge_authorized"])
        self.assertIn("--no-renames", diff.call_args.args[0])
        self.assertIn(BASE + "..." + "b" * 40, diff.call_args.args[0])

    def test_census_reads_candidate_relationships_from_exact_head(self):
        head = "b" * 40
        candidate = 'from pathlib import Path\nPath(__file__).with_name("collector.py")\n'
        def read(repo, *args, **kwargs):
            if args[0] == "merge-base":
                return 0, ""
            if args == ("cat-file", "-s", head + ":tools/test_new.py"):
                return 0, str(len(candidate.encode("utf-8")))
            if args == ("show", head + ":tools/test_new.py"):
                return 0, candidate
            raise AssertionError(args)
        with patch("unified_branch_census.git", side_effect=read), \
             patch("unified_branch_census.subprocess.check_output",
                   return_value=b"tools/collector.py\\x00tools/test_new.py\\x00"):
            report = governance_observation(Path("."), BASE, SOURCE, head, "ci/example")
        self.assertEqual(report["status"], "observed")
        self.assertEqual(report["head_sha"], head)
        self.assertEqual(report["candidate_test_relations"][0]["related_protected_paths"],
                         ["tools/collector.py"])
        self.assertTrue(report["mixed_scope_detected"])
        self.assertFalse(report["authorization_granted"])

    def test_census_unavailable_candidate_preserves_scope_review(self):
        head = "b" * 40
        def read(repo, *args, **kwargs):
            if args[0] == "merge-base":
                return 0, ""
            if args[0] == "cat-file":
                raise RuntimeError("candidate unavailable")
            raise AssertionError(args)
        with patch("unified_branch_census.git", side_effect=read), \
             patch("unified_branch_census.subprocess.check_output",
                   return_value=b"tools/collector.py\\x00tools/test_new.py\\x00"):
            report = governance_observation(Path("."), BASE, SOURCE, head, "ci/example")
        self.assertEqual(report["status"], "observed")
        self.assertEqual(report["candidate_test_relations"][0]["status"], "source_unavailable")
        self.assertTrue(report["mixed_scope_detected"])
        self.assertFalse(report["merge_authorized"])

    def test_divergent_baseline_is_not_classified(self):
        with patch("unified_branch_census.git", return_value=(1, "")), \
             patch("unified_branch_census.subprocess.check_output") as diff:
            report = governance_observation(Path("."), BASE, SOURCE, "b" * 40, "ci/example")
        diff.assert_not_called()
        self.assertEqual(report["reason"], "baseline_not_ancestor_of_branch")
        self.assertFalse(report["branch_admitted"])

    def test_incomplete_diff_is_unavailable(self):
        with patch("unified_branch_census.git", return_value=(0, "")), \
             patch("unified_branch_census.subprocess.check_output",
                   side_effect=subprocess.TimeoutExpired("git", 65)):
            report = governance_observation(Path("."), BASE, SOURCE, "b" * 40, "ci/example")
        self.assertEqual(report["status"], "unavailable")
        self.assertFalse(report["authorization_granted"])

    def test_empty_diff_does_not_imply_authorization(self):
        with patch("unified_branch_census.git", return_value=(0, "")), \
             patch("unified_branch_census.subprocess.check_output", return_value=b""):
            report = governance_observation(Path("."), BASE, SOURCE, "b" * 40, "ci/example")
        self.assertEqual(report["status"], "empty_diff")
        self.assertFalse(report["merge_authorized"])


if __name__ == "__main__":
    unittest.main()
