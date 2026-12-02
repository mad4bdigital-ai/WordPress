import unittest
from reconcile_observation_bridge import bridge
from reconcile_interop_contract import CONTRACT

TARGET = {"company": "all-royal-egypt", "environment": "staging", "site_uuid": "uuid-b", "origin": "https://b.example"}
SOURCE = {"company": "wayfatours", "environment": "production", "site_uuid": "uuid-a", "origin": "https://a.example"}

def planner():
    return {"contract": CONTRACT, "producer": "vps", "source": SOURCE, "target": TARGET,
            "inventory_sha256": "a" * 64, "candidate_count": 3,
            "ambiguous_count": 1, "unresolved_count": 2, "missing_on_target_count": 4,
            "mutation_performed": False, "write_admitted": False}

def resource():
    return {"contract": "mad4b.company.resource.reconcile.observation.v1",
            "source_site_uuid": SOURCE["site_uuid"], "target_site_uuid": TARGET["site_uuid"], "target_origin": TARGET["origin"],
            "target_environment": TARGET["environment"], "source_inventory_sha256": "b" * 64,
            "target_inventory_sha256": "c" * 64, "checks": [{"check": "identity", "state": "PARTIAL_INVENTORY_ONLY"}],
            "read_only": True, "authorizing": False, "mutation_performed": False,
            "reconcile_closure_accepted": False}

class BridgeTests(unittest.TestCase):
    def test_separate_semantics(self):
        r = bridge(resource(), planner())
        self.assertEqual(r["resource_check_count"], 1)
        self.assertEqual(r["planner_missing_on_target_count"], 4)
        self.assertFalse(r["semantic_parity_verified"])
        self.assertTrue(r["source_identity_aligned"])
        self.assertFalse(bridge({**resource(), "source_site_uuid": "different"}, planner())["source_identity_aligned"])
        self.assertFalse(r["write_admitted"])

    def test_fail_closed(self):
        for update in ({"target_origin": "https://wrong.example"}, {"authorizing": True},
                       {"reconcile_closure_accepted": True}, {"checks": ["invalid"]}):
            with self.subTest(update=update), self.assertRaises(ValueError):
                bridge({**resource(), **update}, planner())

if __name__ == "__main__":
    unittest.main()
