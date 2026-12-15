"""Fail-closed classification tests for old deployed provenance only."""
from __future__ import annotations
import importlib.util
from pathlib import Path
import copy
import unittest

SOURCE = Path(__file__).resolve().parents[1] / "tools/wpml_external_deployment_drift.py"
spec = importlib.util.spec_from_file_location("wpml_drift_classifier", SOURCE)
module = importlib.util.module_from_spec(spec)
spec.loader.exec_module(module)


def stale_fixture():
    return {
        "contract": "mad4b.external-mcp-hotpath-diagnostic.v1",
        "read_only": True,
        "mutation_performed": False,
        "authority_granted": False,
        "acceptance_authorized": False,
        "deployment_drift": True,
        "inconclusive": True,
        "runtime_identity_match": False,
        "accepted": False,
        "live_runtime_build": {
            "contract": "mad4b.runtime-build-evidence.v1", "release": "0.4.130",
        },
        "expected_runtime_build": {
            "contract": "mad4b.runtime-build-evidence.v1",
            "release": "0.4.131", "source_commit_sha": "a" * 40,
        },
        "live_build_provenance": {},
        "validation_failures": ["build-provenance:http_status=404:allowed=[200]"],
        "targets": {"build-provenance": {
            "curl_exit": 0, "http_status": 404, "hcdn_challenge": False,
            "total_seconds": 3.1,
        }},
    }


class LegacyDeploymentDriftClassification(unittest.TestCase):
    def test_old_release_is_only_inconclusive_not_accepted(self):
        evidence = stale_fixture()
        before = copy.deepcopy(evidence)
        self.assertTrue(module.legacy_provenance_unavailable_on_different_release(evidence))
        self.assertEqual(evidence, before)
        self.assertIs(evidence["accepted"], False)
        self.assertIs(evidence["acceptance_authorized"], False)

    def test_matching_release_does_not_excuse_missing_provenance(self):
        case = stale_fixture()
        case["live_runtime_build"]["release"] = "0.4.131"
        self.assertFalse(module.legacy_provenance_unavailable_on_different_release(case))

    def test_concurrent_mcp_or_oauth_failure_never_excused(self):
        case = stale_fixture()
        case["validation_failures"].append("oauth-jwks:http_status=500:allowed=[200]")
        self.assertFalse(module.legacy_provenance_unavailable_on_different_release(case))

    def test_untrusted_evidence_does_not_get_drift_admission(self):
        for key, value in (
            ("read_only", False),
            ("mutation_performed", True),
            ("authority_granted", True),
            ("acceptance_authorized", True),
            ("deployment_drift", False),
            ("inconclusive", False),
            ("accepted", True),
            ("runtime_identity_match", True),
        ):
            case = stale_fixture()
            case[key] = value
            with self.subTest(key=key):
                self.assertFalse(module.legacy_provenance_unavailable_on_different_release(case))

    def test_missing_probe_or_broken_transport_not_excused(self):
        for key, value in (
            ("curl_exit", 28),
            ("http_status", 403),
            ("hcdn_challenge", True),
            ("total_seconds", None),
            ("total_seconds", -1),
            ("total_seconds", float("nan")),
            ("total_seconds", float("inf")),
            ("total_seconds", True),
        ):
            case = stale_fixture()
            case["targets"]["build-provenance"][key] = value
            with self.subTest(key=key):
                self.assertFalse(module.legacy_provenance_unavailable_on_different_release(case))

    def test_slow_but_complete_legacy_provenance_has_no_absolute_sla(self):
        case = stale_fixture()
        case["targets"]["build-provenance"]["total_seconds"] = 9.0
        self.assertTrue(module.legacy_provenance_unavailable_on_different_release(case))
        self.assertFalse(case["accepted"])

    def test_existing_provenance_contract_must_validate_normally(self):
        case = stale_fixture()
        case["live_build_provenance"]["contract"] = "mad4b.build-provenance.v1"
        self.assertFalse(module.legacy_provenance_unavailable_on_different_release(case))


class RelativeHotpathPerformance(unittest.TestCase):
    def sample(self, a, b, mcp):
        def row(value, status=200):
            return {"curl_exit": 0, "http_status": status, "hcdn_challenge": False, "total_seconds": value}
        return {"rest-core-types": row(a), "rest-wpml": row(b), "mcp-chatgpt": row(mcp, 401)}

    def test_uniform_slowness_is_not_an_absolute_failure(self):
        r = module.relative_hotpath_performance(self.sample(9, 11, 12))
        self.assertEqual(r["rest_baseline_seconds"], 10)
        self.assertEqual(r["adaptive_mcp_threshold_seconds"], 20)
        self.assertFalse(r["mcp_specific_suspected"])
        self.assertFalse(r["absolute_latency_sla_assessed"])

    def test_fast_site_detects_anomaly_below_old_limit(self):
        r = module.relative_hotpath_performance(self.sample(.2, .3, 2))
        self.assertTrue(r["mcp_specific_suspected"])

    def test_variability_scales_allowance(self):
        r = module.relative_hotpath_performance(self.sample(2, 5, 9))
        self.assertEqual(r["adaptive_mcp_threshold_seconds"], 11)
        self.assertFalse(r["mcp_specific_suspected"])

    def test_scaling_preserves_classification(self):
        for factor in (.1, 1, 10):
            r = module.relative_hotpath_performance(self.sample(2*factor, 3*factor, 7*factor))
            self.assertTrue(r["mcp_specific_suspected"])

    def test_missing_or_invalid_control_is_not_a_baseline(self):
        for invalid in (None, -1, float("nan"), "3", True):
            r = module.relative_hotpath_performance(self.sample(invalid, 2, 10))
            self.assertTrue(r["rest_stack_degraded"])
            self.assertIsNone(r["adaptive_mcp_threshold_seconds"])

    def test_failed_control_and_failed_mcp_are_not_performance_passes(self):
        targets = self.sample(2, 3, 4)
        targets["rest-wpml"]["http_status"] = 500
        self.assertTrue(module.relative_hotpath_performance(targets)["rest_stack_degraded"])
        targets = self.sample(2, 3, 4)
        targets["mcp-chatgpt"]["curl_exit"] = 28
        self.assertEqual(module.relative_hotpath_performance(targets)["bottleneck_classification"],
                         "performance_baseline_unavailable")

    def test_zero_baseline_not_infinite_or_accepted(self):
        r = module.relative_hotpath_performance(self.sample(0, 0, 1))
        self.assertFalse(r["performance_baseline_available"])
        self.assertIsNone(r["mcp_to_rest_ratio"])


if __name__ == "__main__":
    unittest.main()
