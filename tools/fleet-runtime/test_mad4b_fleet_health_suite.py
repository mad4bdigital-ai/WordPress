import tempfile
import unittest
from pathlib import Path
from mad4b_fleet_health_suite import audit_wpml_six_lang_parity, plan_backup_retention
from reconciliation_sites_and_guards import load_fleet_sites, remove_fleet_site, upsert_fleet_site


class TestMad4bFleetHealthSuite(unittest.TestCase):
    def test_dynamic_registry_seed_register_and_remove(self):
        with tempfile.TemporaryDirectory() as td:
            reg = Path(td) / "fleet.json"
            seeded = load_fleet_sites(registry_path=reg)
            self.assertEqual(set(seeded.keys()), {"central", "wayfatours", "are", "etg"})
            added = upsert_fleet_site(
                "almallah",
                "https://tourism.almallahgroup-mg.com/",
                transport="http_only",
                registry_path=reg,
            )
            self.assertEqual(added.domain, "tourism.almallahgroup-mg.com")
            self.assertEqual(added.origin, "https://tourism.almallahgroup-mg.com")
            reloaded = load_fleet_sites(registry_path=reg)
            self.assertIn("almallah", reloaded)
            # http_only skips WP transport cleanly without crashing
            parity = audit_wpml_six_lang_parity([reloaded["almallah"]])
            self.assertEqual(parity["almallah"], {"skipped": "http_only_no_wp_transport"})
            self.assertTrue(remove_fleet_site("almallah", registry_path=reg))
            self.assertNotIn("almallah", load_fleet_sites(registry_path=reg))

    def test_backup_retention_dry_run_preserves_newest(self):
        with tempfile.TemporaryDirectory() as td:
            root = Path(td)
            for i in range(4):
                p = root / f"script.py.bak.2026121{i}"
                p.write_text(str(i))
            res = plan_backup_retention(roots=(root,), keep_last=2, apply=False)
            self.assertEqual(res["kept_bak_files"], 2)
            self.assertEqual(res["prune_bak_files_count"], 2)
            self.assertEqual(len(list(root.glob("*.bak.*"))), 4)


if __name__ == "__main__":
    unittest.main()
