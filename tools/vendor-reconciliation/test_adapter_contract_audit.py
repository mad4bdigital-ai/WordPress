import importlib.util
import pathlib
import unittest

spec = importlib.util.spec_from_file_location("adapter_contract_audit", pathlib.Path(__file__).with_name("adapter_contract_audit.py"))
mod = importlib.util.module_from_spec(spec)
spec.loader.exec_module(mod)


class ContractAuditTests(unittest.TestCase):
    def test_owned_registration(self):
        contracts = {"adapters": [{"id": "sample", "ability_names": ["sample/run"]}]}
        actual = {"abilities": {"sample/run": {"category": "mad4b-sample"}}}
        self.assertTrue(mod.audit(contracts, actual)["passed"])

    def test_unlisted_owned_ability(self):
        result = mod.audit({"adapters": []}, {"abilities": {"sample/run": {"category": "mad4b-sample"}}})
        self.assertIn("unlisted_registered_ability:sample/run", result["failures"])

    def test_missing_and_wrong_category(self):
        contracts = {"adapters": [{"id": "sample", "ability_names": ["sample/run", "sample/read"]}]}
        actual = {"abilities": {"sample/run": {"category": "other"}}}
        result = mod.audit(contracts, actual)
        self.assertIn("category_mismatch:sample/run", result["failures"])
        self.assertIn("missing_registration:sample:sample/read", result["failures"])


if __name__ == "__main__":
    unittest.main()
