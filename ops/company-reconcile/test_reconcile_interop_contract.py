import unittest
from reconcile_interop_contract import CONTRACT, validate

A = {"company": "source", "environment": "staging", "site_uuid": "source-uuid", "origin": "https://source.example"}
B = {"company": "target", "environment": "staging", "site_uuid": "target-uuid", "origin": "https://target.example"}

def sample():
    return {"contract": CONTRACT, "producer": "vps", "source": A.copy(), "target": B.copy(),
            "inventory_sha256": "a" * 64, "candidate_count": 4,
            "ambiguous_count": 0, "unresolved_count": 0,
            "mutation_performed": False, "write_admitted": False}

class InteropContractTests(unittest.TestCase):
    def test_valid_evidence_is_still_not_write_authority(self):
        self.assertFalse(validate(sample())["write_admitted"])

    def test_fail_closed(self):
        cases = [
            {"write_admitted": True}, {"mutation_performed": True},
            {"inventory_sha256": "invalid"}, {"ambiguous_count": -1},
            {"candidate_count": True}, {"target": A.copy()},
            {"producer": ""}, {"source": {"company": "missing"}},
        ]
        for changes in cases:
            with self.subTest(changes=changes):
                with self.assertRaises(ValueError):
                    validate({**sample(), **changes})

if __name__ == "__main__":
    unittest.main()
