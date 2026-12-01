import unittest
from reconcile_interop_adapter import normalize

SOURCE = {"company": "central", "environment": "staging", "site_uuid": "a", "origin": "https://a.example"}
TARGET = {"company": "tenant", "environment": "staging", "site_uuid": "b", "origin": "https://b.example"}

def planner():
    return {"contract": "mad4b.reconciliation.one-pass-plan.v1", "mutation_performed": False,
            "write_admitted": False,
            "posts": {"candidate_map": {"1": "5"}, "ambiguous": [], "unresolved": ["2"], "missing_on_target": ["9"]},
            "terms": {"candidate_map": {"3": "8"}, "ambiguous": ["4"], "unresolved": [], "missing_on_target": ["10", "11"]}}

class AdapterTests(unittest.TestCase):
    def test_counts_and_readonly(self):
        result = normalize(planner(), SOURCE, TARGET)
        self.assertEqual((result["candidate_count"], result["ambiguous_count"], result["unresolved_count"]), (2, 1, 1))
        self.assertFalse(result["write_admitted"])
        self.assertEqual(result["missing_on_target_count"], 3)
        self.assertEqual(result["evidence_kind"], "planner_report_sha256")

    def test_rejects_unsafe_or_incomplete(self):
        for change in ({"write_admitted": True}, {"mutation_performed": True},
                       {"posts": {}}, {"contract": "unknown"}):
            with self.subTest(change=change):
                with self.assertRaises(ValueError):
                    normalize({**planner(), **change}, SOURCE, TARGET)

if __name__ == "__main__":
    unittest.main()
