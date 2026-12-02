"""Hermetic observation-window regression tests; no network or systemd."""
import datetime as dt
import unittest
from observation_report import summarize, expected_site_ids

START = dt.datetime(2026, 12, 1, tzinfo=dt.timezone.utc)

def row(seconds, sites=None):
    return {"timestamp": (START + dt.timedelta(seconds=seconds)).isoformat(),
            "sites": {"a": {"state": "OK"}} if sites is None else sites}

class ObservationTests(unittest.TestCase):
    def window(self):
        return [row(i) for i in range(0, 86401, 300)]

    def test_full_window(self):
        result = summarize(self.window(), expected_sites={"a"})
        self.assertTrue(result["ready_for_24h_review"])
        self.assertEqual(result["sites"]["a"]["samples"], 289)

    def test_no_sites(self):
        self.assertFalse(summarize([row(i, {}) for i in range(0,86401,300)], expected_sites={"a"})["ready_for_24h_review"])

    def test_sparse_window(self):
        self.assertFalse(summarize([row(0),row(86400)], expected_sites={"a"})["ready_for_24h_review"])

    def test_missing_site(self):
        rows = self.window()
        rows[50]["sites"] = {"b": {"state": "OK"}}
        result = summarize(rows, expected_sites={"a"})
        self.assertFalse(result["ready_for_24h_review"])
        self.assertEqual(result["sites"]["a"]["missing_samples"],1)

    def test_unknown_state(self):
        rows = self.window()
        rows[50]["sites"]["a"]["state"] = "UNKNOWN"
        self.assertFalse(summarize(rows, expected_sites={"a"})["ready_for_24h_review"])

    def test_rounding_cannot_admit_short_window(self):
        rows = self.window()
        rows[-1] = row(86399)
        self.assertEqual(summarize(rows, expected_sites={"a"})["observed_hours"],24)
        self.assertFalse(summarize(rows, expected_sites={"a"})["ready_for_24h_review"])

    def test_error_and_late(self):
        for state in ("ERROR", "LATE"):
            rows = self.window()
            rows[50]["sites"]["a"]["state"] = state
            self.assertFalse(summarize(rows, expected_sites={"a"})["ready_for_24h_review"])

    def test_invalid_or_absent_evidence(self):
        for rows in ([],[{"timestamp":"bad","sites":{}}], [{"timestamp":"2026-12-01T00:00:00","sites":{}}]):
            self.assertFalse(summarize(rows, expected_sites={"a"})["ready_for_24h_review"])

    def test_entire_enabled_site_missing(self):
        result = summarize(self.window(), expected_sites={"a", "b"})
        self.assertFalse(result["ready_for_24h_review"])
        self.assertEqual(result["missing_sites"], ["b"])
        self.assertEqual(result["sites"]["b"]["missing_samples"], 289)

    def test_unexpected_site(self):
        result = summarize(self.window(), expected_sites={"b"})
        self.assertFalse(result["ready_for_24h_review"])
        self.assertEqual(result["unexpected_sites"], ["a"])

    def test_missing_or_empty_expected_scope(self):
        for expected in (None, set()):
            self.assertFalse(summarize(self.window(), expected_sites=expected)["ready_for_24h_review"])

    def test_scope_from_enabled_configuration(self):
        config = {"contract": "mad4b.cloud-cron-sites.v1", "sites": [
            {"id": name, "environment": env, "enabled": enabled, "url": "https://example.com"}
            for name,env,enabled in [("a","staging",True),("b","staging",False),("c","production",True)]]}
        self.assertEqual(expected_site_ids(config, "staging"), {"a"})
        self.assertEqual(expected_site_ids(config, "production"), {"c"})
        self.assertTrue(summarize(self.window(), expected_sites=expected_site_ids(config,"staging"))["ready_for_24h_review"])

if __name__ == "__main__":
    unittest.main()
