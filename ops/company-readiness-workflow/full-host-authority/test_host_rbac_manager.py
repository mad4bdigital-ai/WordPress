import unittest
from host_rbac_manager import (management_request, verify_request, role_catalog,
                               POLICY_SCOPE_APPLY)
from full_host_authority import CATALOG_CONTRACT


class RbacTests(unittest.TestCase):
    def setUp(self):
        self.site = {"company": "company-a", "environment": "staging",
                     "site_uuid": "aaaaaaaa-aaaa-aaaa-aaaa-aaaaaaaaaaaa",
                     "canonical_origin": "https://staging.example.org",
                     "host_id": "host-a"}
        self.catalog = {"contract": CATALOG_CONTRACT, "targets": [self.site]}
        self.args = (self.catalog, self.site, "operator-a", "host_policy_manager",
                     "assign", 4, "a" * 64)

    def test_catalog_does_not_grant(self):
        catalog = role_catalog()
        self.assertFalse(catalog["authorizing"])
        self.assertTrue(all(not r["execution_authorized"] for r in catalog["roles"]))

    def test_manager_request_exact_non_authorizing(self):
        result = management_request(*self.args)
        self.assertIn(POLICY_SCOPE_APPLY, result["requested_operations"])
        for flag in ("authorizing", "principal_authenticated", "role_assignment_changed",
                     "grant_issued", "execution_authorized"):
            self.assertFalse(result[flag])

    def test_reader_excludes_apply(self):
        args = list(self.args)
        args[3] = "host_policy_reader"
        self.assertNotIn(POLICY_SCOPE_APPLY, management_request(*args)["requested_operations"])

    def test_revoke_separate_digest(self):
        args = list(self.args)
        args[4] = "revoke"
        self.assertNotEqual(management_request(*self.args)["request_sha256"],
                            management_request(*args)["request_sha256"])

    def test_wrong_environment_denied(self):
        args = list(self.args)
        args[1] = dict(self.site, environment="production")
        with self.assertRaisesRegex(ValueError, "EXACT_SITE_NOT_UNIQUE"):
            management_request(*args)

    def test_wildcard_principal_denied(self):
        args = list(self.args)
        args[2] = "*"
        with self.assertRaises(ValueError):
            management_request(*args)

    def test_unknown_role_denied(self):
        args = list(self.args)
        args[3] = "root_all"
        with self.assertRaises(ValueError):
            management_request(*args)

    def test_revision_drift_denied(self):
        args = list(self.args)
        args[5] += 1
        with self.assertRaisesRegex(ValueError, "ROLE_REQUEST_DRIFT"):
            verify_request(management_request(*self.args), *args)

    def test_forged_authorization_denied(self):
        req = management_request(*self.args)
        req["execution_authorized"] = True
        with self.assertRaisesRegex(ValueError, "ROLE_REQUEST_DRIFT"):
            verify_request(req, *self.args)

    def test_exact_readback(self):
        result = verify_request(management_request(*self.args), *self.args)
        self.assertEqual(result["state"], "EXACT_REQUEST_VERIFIED")
        self.assertFalse(result["authorizing"])


if __name__ == "__main__":
    unittest.main()
