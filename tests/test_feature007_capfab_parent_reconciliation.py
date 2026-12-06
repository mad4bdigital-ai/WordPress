#!/usr/bin/env python3
"""Repository-only reviewed-parent regression. Never grants deployment authority."""
import copy
import json
import unittest
from pathlib import Path

ROOT = Path(__file__).resolve().parents[1]
DIR = ROOT / "specs/007-content-intelligence-workflow-platform"
EXPECTED = "f6c385e8806b52b970894cd46e12e005a75f4fc3"
NOV18 = "c934e0a5a3ddc924db2c7adc2dc1241785ab49ee"
ARCHIVED = "3785892316d3c395ad144500fdecc6836ed2c176"

def agrees(capfab, feature, closure):
    return (capfab.get("baseline_merge_commit")
            == feature.get("last_reviewed_master_parent_sha")
            == (closure.get("repository_baseline") or {}).get("last_reviewed_parent_sha"))

class Feature007CapabilityFabricParent(unittest.TestCase):
    @classmethod
    def setUpClass(cls):
        cls.capfab = json.loads((DIR / "post-merge-capability-fabric-closure.json").read_text(encoding="utf8"))
        cls.feature = json.loads((DIR / "feature.json").read_text(encoding="utf8"))
        cls.closure = json.loads((DIR / "implementation-closure.json").read_text(encoding="utf8"))

    def test_current_reviewed_parent_matches_all_three_mirrors(self):
        self.assertEqual(self.capfab["baseline_merge_commit"], EXPECTED)
        self.assertTrue(agrees(self.capfab, self.feature, self.closure))
        review = self.capfab["baseline_source_review"]
        self.assertEqual(review["reconciled_repository_parent"], EXPECTED)
        self.assertIs(review["authorizing"], False)
        self.assertIn(EXPECTED, (DIR / "baseline-review-20261126-dfsb.md").read_text())

    def test_historical_review_preserved_as_history(self):
        review, prior = self.capfab["historical_repository_parent_reviews"]
        self.assertEqual(prior["reconciled_repository_parent"], ARCHIVED)
        self.assertIs(prior["authorizing"], False)
        self.assertEqual(review["reviewed_master_parent"], NOV18)
        self.assertTrue(review["historic_phase37_review_retained"])
        for key in ("authorizing", "production_authorized", "live_acceptance_claimed"):
            self.assertIs(review[key], False)

    def test_independent_negative_parent_drifts_denied(self):
        for changed in ("capfab", "feature", "closure"):
            with self.subTest(changed=changed):
                capfab, feature, closure = map(copy.deepcopy, (self.capfab, self.feature, self.closure))
                if changed == "capfab":
                    capfab["baseline_merge_commit"] = ARCHIVED
                elif changed == "feature":
                    feature["last_reviewed_master_parent_sha"] = ARCHIVED
                else:
                    closure["repository_baseline"]["last_reviewed_parent_sha"] = ARCHIVED
                self.assertFalse(agrees(capfab, feature, closure))

    def test_release_and_runtime_authority_unchanged(self):
        for key in ("production_authorized", "breakglass_widened",
                    "generic_shell_authorized", "generic_raw_sql_authorized"):
            self.assertIs(self.capfab[key], False)
        self.assertEqual(self.capfab["completeness_claim"], "NOT_YET_PROVEN")
        self.assertTrue(self.capfab["critical_kernel_terminal_gate_unchanged"])
        self.assertIs(self.feature["production_activation_authorized"], False)
        self.assertEqual(self.feature["runtime_release_identity"]["state"], "RECAPTURE_REQUIRED")

if __name__ == "__main__":
    unittest.main()
