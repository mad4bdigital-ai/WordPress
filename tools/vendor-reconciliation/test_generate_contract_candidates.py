import importlib.util
import pathlib
import unittest

spec = importlib.util.spec_from_file_location("generate_contract_candidates", pathlib.Path(__file__).with_name("generate_contract_candidates.py"))
mod = importlib.util.module_from_spec(spec)
spec.loader.exec_module(mod)


class CandidateTests(unittest.TestCase):
    def test_candidate_is_never_approved(self):
        result = mod.generate({"plugins": {"example": {"abilities": ["vendor/run"], "rest_routes": []}}},
                              {"packages": [{"slug": "example", "version": "1.0.0", "sha256": "a" * 64}]})
        self.assertFalse(result["approved_for_deployment"])
        self.assertEqual(result["approval_status"], "candidate_unapproved")

    def test_mismatched_inventory_rejected(self):
        with self.assertRaises(ValueError):
            mod.generate({"plugins": {}}, {"packages": [{"slug": "example"}]})

    def test_removed_capability_rejected(self):
        with self.assertRaises(ValueError):
            mod.generate({"plugins": {"example": {"abilities": ["a"], "removed_abilities": ["b"]}}},
                         {"packages": [{"slug": "example", "version": "1.0.0", "sha256": "a" * 64}]})


if __name__ == "__main__":
    unittest.main()
