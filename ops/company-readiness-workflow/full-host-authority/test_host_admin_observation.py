import subprocess
import unittest
from types import SimpleNamespace
from host_admin_observation import observe

class ObservationTests(unittest.TestCase):
    def lookup(self, name):
        if name == "missing":
            raise KeyError(name)
        return SimpleNamespace(pw_uid=0 if name == "root" else 1000,
                               pw_shell="/bin/bash")
    def run_fixture(self, *args, **kwargs):
        return SimpleNamespace(returncode=0, stdout="    (ALL : ALL) ALL\n")
    def test_two_accounts_are_observations_only(self):
        result = observe(["root", "admin"], self.lookup, self.run_fixture)
        rows = {r["account"]: r for r in result["accounts"]}
        self.assertEqual(rows["root"]["linux_admin_observation"], "UID_ZERO")
        self.assertEqual(rows["admin"]["linux_admin_observation"], "FULL_SUDO_RULE_OBSERVED")
        self.assertFalse(result["authorizing"])
        self.assertFalse(result["role_assignment_changed"])
        self.assertTrue(all(r["mad4b_role_state"] == "NOT_VERIFIED"
                            and not r["principal_authenticated"] for r in rows.values()))
    def test_missing_account(self):
        self.assertFalse(observe(["missing"], self.lookup)["accounts"][0]["account_present"])
    def test_restricted_rule_not_full(self):
        result = observe(["admin"], self.lookup, lambda *a, **k:
                         SimpleNamespace(returncode=0, stdout="(root) /usr/bin/id"))
        self.assertEqual(result["accounts"][0]["linux_admin_observation"], "OTHER_SUDO_RULES_OBSERVED")
    def test_timeout_is_unknown(self):
        def unavailable(*a, **k):
            raise subprocess.TimeoutExpired("sudo", 8)
        self.assertEqual(observe(["admin"], self.lookup, unavailable)["accounts"][0]
                         ["linux_admin_observation"], "NOT_OBSERVED")
    def test_invalid_or_duplicate_names(self):
        for names in (["--help"], ["admin", "admin"], ["*"], []):
            with self.assertRaises(ValueError):
                observe(names, self.lookup, self.run_fixture)
