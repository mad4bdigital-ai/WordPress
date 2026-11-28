import json
import sys
import unittest
from pathlib import Path
sys.path.insert(0, str(Path(__file__).resolve().parents[1]))
from policy_scope_review import review_scope, sha

class ScopeReview(unittest.TestCase):
    def setUp(self):
        self.policy = {"contract": "mad4b.company-code-release-policy.v1", "targets": {"site:staging": {"site_uuid": "site", "origin": "https://example.test", "allowed_targets": ["existing.php"]}}}
        self.raw = json.dumps(self.policy).encode()
        self.request = {"status":"pending_review", "operation":"company.code.release", "scope":"site:staging", "site_uuid":"site", "origin":"https://example.test", "policy_path":"/etc/mad4b/company-code-release-policy.json", "requested_scope_duration":"standing", "requested_addition":"wp-content/mu-plugins/example.php", "initial_release_commit":"a"*40, "expected_policy_sha256":sha(self.raw), "expected_live_sha256":sha(b"old"), "candidate_sha256":sha(b"new")}
    def run_review(self):
        return review_scope(self.request, self.raw, b"new", b"old")
    def test_review_is_not_authorization(self):
        result = self.run_review()
        self.assertEqual(result["state"], "OWNER_POLICY_REVIEW_REQUIRED")
        for field in ("authorizing", "policy_changed", "release_authorized"):
            self.assertFalse(result[field])
    def test_policy_drift(self):
        self.raw += b" "
        with self.assertRaisesRegex(ValueError, "POLICY_PREIMAGE_DRIFT"): self.run_review()
    def test_identity(self):
        self.request["site_uuid"] = "other"
        with self.assertRaisesRegex(ValueError, "TARGET_IDENTITY_MISMATCH"): self.run_review()
    def test_live_drift(self):
        self.request["expected_live_sha256"] = sha(b"different")
        with self.assertRaisesRegex(ValueError, "LIVE_PREIMAGE_DRIFT"): self.run_review()
    def test_candidate_drift(self):
        self.request["candidate_sha256"] = sha(b"different")
        with self.assertRaisesRegex(ValueError, "CANDIDATE_DRIFT"): self.run_review()
    def test_exact_path(self):
        self.request["requested_addition"] = "../elsewhere.php"
        with self.assertRaisesRegex(ValueError, "INVALID_EXACT_PATH"): self.run_review()
    def test_already_in_scope(self):
        self.request["requested_addition"] = "existing.php"
        self.assertEqual(self.run_review()["state"], "ALREADY_IN_SCOPE")
if __name__ == "__main__":
    unittest.main()
