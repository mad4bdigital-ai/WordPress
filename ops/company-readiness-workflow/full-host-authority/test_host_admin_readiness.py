import unittest
from copy import deepcopy
from types import SimpleNamespace
from host_admin_observation import observe
from host_admin_readiness import review
from host_rbac_manager import role_catalog

class ReadinessTests(unittest.TestCase):
    def observation(self):
        return observe(["alpha","beta"], lambda n: SimpleNamespace(
            pw_uid=0 if n=="alpha" else 1000, pw_shell="/bin/bash"),
            lambda *a, **k: SimpleNamespace(returncode=0,stdout="(ALL : ALL) ALL"))
    def test_accounts_separate_and_unverified(self):
        result=review(self.observation(),role_catalog())
        self.assertEqual(len(result["accounts"]),2)
        self.assertFalse(result["authorizing"])
        for row in result["accounts"]:
            self.assertEqual(row["mad4b_role_state"],"NOT_VERIFIED")
            self.assertIn("ORIGINAL_PRINCIPAL_BINDING_NOT_VERIFIED",row["blockers"])
            self.assertFalse(row["role_assignment_changed"])
    def test_missing_account(self):
        def missing(name):
            raise KeyError(name)
        result=review(observe(["missing"],missing),role_catalog())
        self.assertIn("LOCAL_ACCOUNT_NOT_FOUND",result["accounts"][0]["blockers"])
    def test_observation_cannot_claim_authentication(self):
        observation=self.observation()
        observation["accounts"][0]["principal_authenticated"]=True
        with self.assertRaises(ValueError):
            review(observation,role_catalog())
    def test_duplicate_account_denied(self):
        observation=self.observation()
        observation["accounts"].append(deepcopy(observation["accounts"][0]))
        with self.assertRaises(ValueError):
            review(observation,role_catalog())
    def test_catalog_drift_denied(self):
        catalog=role_catalog()
        catalog["roles"][0]["execution_authorized"]=True
        with self.assertRaises(ValueError):
            review(self.observation(),catalog)
