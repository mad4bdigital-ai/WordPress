import unittest
import reconcile_closed_loop_v1 as cl


class TestReconcileClosedLoopV1(unittest.TestCase):
    def test_resolve_lanes_full_and_standalone(self):
        self.assertEqual(cl.resolve_lanes("full-loop", []), list(cl.ALL_LANES))
        self.assertEqual(len(cl.ALL_LANES), 8)
        self.assertEqual(cl.resolve_lanes("standalone", ["tenant-boundary,queries", "fields"]), ["tenant-boundary", "queries", "fields"])
        with self.assertRaises(ValueError):
            cl.resolve_lanes("standalone", [])
        with self.assertRaises(ValueError):
            cl.resolve_lanes("standalone", ["unknown-lane"])

    def test_evaluate_site_lanes_standalone_tenant_boundary(self):
        obs = {
            "blogname": "Dream Desert Tours",
            "tour_count": 137,
            "service_activation": {
                "active_services": ["tours"],
                "properties_channel_mode": "tour_only",
                "transportations_channel_mode": "tour_only",
                "operating_country_ids": [499],
            },
            "fluent_forms": [
                {"id": 5, "notification_emails": ["booking@dreamdeserttours.com"]},
                {"id": 6, "notification_emails": []},
                {"id": 7, "notification_emails": []},
            ],
            "active_kit_id": 6,
            "kit_settings": {"body_typography_font_family": "Cairo"},
        }
        res = cl.evaluate_site_lanes("dreamdesert", obs, None, ["tenant-boundary"])
        self.assertTrue(res["passed"])

        # Break operating_country_ids with a foreign country
        obs["service_activation"]["operating_country_ids"] = [499, 999]
        bad = cl.evaluate_site_lanes("dreamdesert", obs, None, ["tenant-boundary"])
        self.assertFalse(bad["passed"])


if __name__ == "__main__":
    unittest.main()
