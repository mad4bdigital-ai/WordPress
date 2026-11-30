import base64
import unittest
from cryptography.hazmat.primitives.asymmetric.ed25519 import Ed25519PrivateKey
from cryptography.hazmat.primitives.serialization import Encoding, PublicFormat
from host_rbac_manager import (management_request, verify_decision_readback,
                               decision_message, digest, DECISION_CONTRACT, verify_role_history)
from full_host_authority import CATALOG_CONTRACT


class DecisionReadbackTests(unittest.TestCase):
    def setUp(self):
        self.site = {"company": "company-a", "environment": "staging",
                     "site_uuid": "aaaaaaaa-aaaa-aaaa-aaaa-aaaaaaaaaaaa",
                     "canonical_origin": "https://staging.example.org", "host_id": "host-a"}
        self.catalog = {"contract": CATALOG_CONTRACT, "targets": [self.site]}
        self.keys = {name: Ed25519PrivateKey.generate() for name in ("management_issuer", "original313")}
        self.pins = {name: key.public_key().public_bytes(Encoding.Raw, PublicFormat.Raw)
                     for name, key in self.keys.items()}
        self.args = (self.catalog, self.site, "operator-a", "host_policy_manager",
                     "assign", 0, "a" * 64)

    def signed(self, request, revision, state, prior="0"*64):
        decision = {"contract": DECISION_CONTRACT, "request_sha256": request["request_sha256"],
                    "revision": revision, "prior_sha256": prior, "state": state}
        decision["signatures"] = {name: base64.b64encode(key.sign(decision_message(decision))).decode()
                                  for name, key in self.keys.items()}
        return decision

    def verify(self, request, decision, previous=None, args=None, pins=None):
        return verify_decision_readback(request, decision, previous,
                    self.pins if pins is None else pins, *(self.args if args is None else args))

    def test_signed_assignment_is_readback_only(self):
        req = management_request(*self.args)
        result = self.verify(req, self.signed(req, 1, "ACTIVE"))
        self.assertEqual(result["reported_role_state"], "ACTIVE")
        self.assertFalse(result["execution_authorized"])
        self.assertFalse(result["role_assignment_changed"])

    def test_revoke_exact_signed_revision(self):
        req = management_request(*self.args)
        first = self.signed(req, 1, "ACTIVE")
        result = self.verify(req, first)
        scope = {k: req[k] for k in ("company", "environment", "site_uuid",
                                    "canonical_origin", "host_id", "principal", "role")}
        prior = {"revision": 1, "decision_sha256": result["decision_sha256"],
                 "principal_binding_sha256": "a"*64, "scope_sha256": digest(scope), "state": "ACTIVE"}
        args = (*self.args[:4], "revoke", 1, self.args[-1])
        revoke = management_request(*args)
        second = self.signed(revoke, 2, "REVOKED", prior["decision_sha256"])
        self.assertEqual(self.verify(revoke, second, prior, args)["reported_role_state"], "REVOKED")
        with self.assertRaises(ValueError):
            self.verify(revoke, second, dict(prior, state="REVOKED"), args)
        with self.assertRaises(ValueError):
            self.verify(revoke, second, dict(prior, scope_sha256="b"*64), args)

    def test_signature_tampering(self):
        req = management_request(*self.args)
        decision = self.signed(req, 1, "ACTIVE")
        decision["signatures"]["original313"] = base64.b64encode(b"x"*64).decode()
        with self.assertRaisesRegex(ValueError, "ROLE_DECISION_SIGNATURE_INVALID"):
            self.verify(req, decision)

    def test_same_key_not_independent(self):
        req = management_request(*self.args)
        with self.assertRaisesRegex(ValueError, "ROLE_TRUST_PINS_INVALID"):
            self.verify(req, self.signed(req, 1, "ACTIVE"),
                        pins=dict(self.pins, original313=self.pins["management_issuer"]))

    def test_invalid_revision(self):
        req = management_request(*self.args)
        with self.assertRaisesRegex(ValueError, "ROLE_DECISION_REVISION_MISMATCH"):
            self.verify(req, self.signed(req, 2, "ACTIVE"))

    def history(self):
        rows = []
        prior = "0"*64
        for index, action in enumerate(("assign", "revoke", "assign")):
            args = (*self.args[:4], action, index, self.args[-1])
            request = management_request(*args)
            decision = self.signed(request, index+1,
                                   "ACTIVE" if action == "assign" else "REVOKED", prior)
            rows.append({"request": request, "decision": decision})
            prior = digest(decision)
        return rows

    def replay(self, rows, revision, head):
        return verify_role_history(rows, self.pins, *self.args[:4],
                                   self.args[-1], revision, head)

    def test_history_assign_revoke_reassign(self):
        rows = self.history()
        for i, state in enumerate(("ACTIVE", "REVOKED", "ACTIVE"), 1):
            result = self.replay(rows[:i], i, digest(rows[i-1]["decision"]))
            self.assertEqual(result["reported_role_state"], state)
            self.assertFalse(result["execution_authorized"])

    def test_history_empty(self):
        self.assertEqual(self.replay([], 0, "0"*64)["reported_role_state"], "UNASSIGNED")

    def test_empty_history_invalid_identity_denied(self):
        for site, principal, role, binding in (
                (dict(self.site, host_id="other-host"), self.args[2], self.args[3], self.args[-1]),
                (self.site, "*", self.args[3], self.args[-1]),
                (self.site, self.args[2], "unknown_role", self.args[-1]),
                (self.site, self.args[2], self.args[3], "invalid")):
            with self.assertRaises(ValueError):
                verify_role_history([], self.pins, self.catalog, site, principal,
                                    role, binding, 0, "0"*64)

    def test_empty_history_requires_distinct_original_pins(self):
        for pins in ({}, dict(self.pins, original313=self.pins["management_issuer"])):
            with self.assertRaisesRegex(ValueError, "ROLE_TRUST_PINS_INVALID"):
                verify_role_history([], pins, *self.args[:4], self.args[-1], 0, "0"*64)

    def test_two_admin_histories_are_independent(self):
        rows = self.history()
        head = digest(rows[-1]["decision"])
        self.assertEqual(self.replay(rows, 3, head)["reported_role_state"], "ACTIVE")
        for principal, binding in (("operator-b", self.args[-1]),
                                   (self.args[2], "b"*64)):
            with self.assertRaises(ValueError):
                verify_role_history(rows, self.pins, self.catalog, self.site,
                                    principal, self.args[3], binding, 3, head)

    def test_revoking_one_admin_does_not_change_other_admin_history(self):
        # Synthetic signed fixtures only: two independently bound accounts
        # with the same role and exact site. No actual assignment or grant.
        role = self.args[3]
        def history_for(principal, binding, actions):
            rows = []
            prior = "0"*64
            for revision, action in enumerate(actions):
                request = management_request(self.catalog, self.site, principal,
                                             role, action, revision, binding)
                decision = self.signed(request, revision+1,
                    "ACTIVE" if action == "assign" else "REVOKED", prior)
                rows.append({"request": request, "decision": decision})
                prior = digest(decision)
            return rows, prior
        a, a_head = history_for("operator-a", "a"*64, ("assign", "revoke"))
        b, b_head = history_for("operator-b", "b"*64, ("assign",))
        def replay(rows, head, principal, binding):
            return verify_role_history(rows, self.pins, self.catalog, self.site,
                principal, role, binding, len(rows), head)
        before_a = replay(a[:1], digest(a[0]["decision"]), "operator-a", "a"*64)
        before_b = replay(b, b_head, "operator-b", "b"*64)
        self.assertEqual(before_a["reported_role_state"], "ACTIVE")
        self.assertEqual(before_b["reported_role_state"], "ACTIVE")
        self.assertEqual(replay(a, a_head, "operator-a", "a"*64)
                         ["reported_role_state"], "REVOKED")
        self.assertEqual(replay(b, b_head, "operator-b", "b"*64), before_b)
        with self.assertRaises(ValueError):
            replay(a, a_head, "operator-b", "b"*64)
        self.assertFalse(before_b["execution_authorized"])

    def test_history_cannot_cross_host_or_environment(self):
        rows = self.history()
        for site in (dict(self.site, host_id="other-host"),
                     dict(self.site, environment="production")):
            catalog = {"contract": CATALOG_CONTRACT, "targets": [site]}
            with self.assertRaises(ValueError):
                verify_role_history(rows, self.pins, catalog, site, self.args[2],
                                    self.args[3], self.args[-1], 3, digest(rows[-1]["decision"]))

    def test_history_truncation(self):
        rows = self.history()
        with self.assertRaisesRegex(ValueError, "ROLE_HISTORY_LENGTH_MISMATCH"):
            self.replay(rows[:1], 3, digest(rows[-1]["decision"]))

    def test_history_wrong_head(self):
        rows = self.history()
        with self.assertRaisesRegex(ValueError, "ROLE_HISTORY_HEAD_MISMATCH"):
            self.replay(rows, 3, "b"*64)

    def test_history_replay_or_reorder(self):
        rows = self.history()
        for invalid in ([rows[0], rows[0], rows[2]], [rows[1], rows[0], rows[2]]):
            with self.assertRaises(ValueError):
                self.replay(invalid, 3, digest(rows[-1]["decision"]))

    def test_wrong_request(self):
        req = management_request(*self.args)
        other = management_request(*(*self.args[:2], "other-user", *self.args[3:]))
        with self.assertRaisesRegex(ValueError, "ROLE_DECISION_REQUEST_MISMATCH"):
            self.verify(req, self.signed(other, 1, "ACTIVE"))


if __name__ == "__main__":
    unittest.main()
