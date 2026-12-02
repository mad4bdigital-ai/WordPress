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
            ("total_seconds", 9.0),
        ):
            case = stale_fixture()
            case["targets"]["build-provenance"][key] = value
            with self.subTest(key=key):
                self.assertFalse(module.legacy_provenance_unavailable_on_different_release(case))

    def test_existing_provenance_contract_must_validate_normally(self):
        case = stale_fixture()
        case["live_build_provenance"]["contract"] = "mad4b.build-provenance.v1"
        self.assertFalse(module.legacy_provenance_unavailable_on_different_release(case))


if __name__ == "__main__":
    unittest.main()
