"""Hermetic scope tests: no Docker, SSH, WordPress or privileged jobs run."""
import importlib.util
import json
import os
from pathlib import Path
from tempfile import TemporaryDirectory
import unittest
from unittest.mock import patch

MODULE = Path(__file__).with_name("stdio_scope.py")
spec = importlib.util.spec_from_file_location("mad4b_stdio_scope", MODULE)
scope = importlib.util.module_from_spec(spec)
spec.loader.exec_module(scope)

UUID = "a3a7cc36-db7e-4a14-8456-b41857def05c"
ORIGIN = "https://example.test"
BINDING = {
    "company_id": "company-a", "site_id": "site-a", "environment": "production",
    "provider": "docker_wpcli", "registration_status": "enrolled",
    "host_id": "host-a", "wp_root": "/srv/wordpress",
    "provider_locator": "php-" + "a" * 20,
    "site_uuid": UUID, "canonical_origin": ORIGIN,
}


class ScopeTests(unittest.TestCase):
    def test_registry_selection_and_path(self):
        with TemporaryDirectory() as d:
            registry = Path(d) / "registry.json"
            registry.write_text(json.dumps({
                "contract": "mad4b.dynamic-infrastructure-site-binding.registry.v1",
                "site_bindings": [BINDING],
            }))
            original_lstat = registry.lstat
            def trusted_lstat():
                st = original_lstat()
                return type("Stat", (), {"st_mode": st.st_mode, "st_uid": 0,
                                          "st_size": st.st_size})()
            with patch.object(Path, "lstat", lambda p: trusted_lstat() if p == registry else original_lstat()), \
                 patch.dict(os.environ, {"MAD4B_COMPANY_ID": "company-a",
                                         "MAD4B_SITE_ID": "site-a",
                                         "MAD4B_HOST_ID": "host-a"}):
                resolved = scope.enrolled_central_binding(path=registry, environment="production")
                self.assertEqual(resolved["wp_root"], "/srv/wordpress")
                with patch.dict(os.environ, {"MAD4B_HOST_ID": "other-host"}):
                    with self.assertRaisesRegex(RuntimeError, "CENTRAL_BINDING_NOT_UNIQUE"):
                        scope.enrolled_central_binding(path=registry, environment="production")
                # A second enrolled site must never be selected arbitrarily.
                second = dict(BINDING, site_id="site-b", provider_locator="php-" + "b" * 20)
                registry.write_text(json.dumps({
                    "contract": "mad4b.dynamic-infrastructure-site-binding.registry.v1",
                    "site_bindings": [BINDING, second],
                }))
                with patch.dict(os.environ, {"MAD4B_COMPANY_ID": "",
                                             "MAD4B_SITE_ID": "",
                                             "MAD4B_HOST_ID": ""}):
                    with self.assertRaisesRegex(RuntimeError, "CENTRAL_BINDING_NOT_UNIQUE"):
                        scope.enrolled_central_binding(path=registry, environment="production")

    def test_reject_unsafe_binding_path_and_locator(self):
        with TemporaryDirectory() as d:
            registry = Path(d) / "registry.json"
            original_lstat = registry.lstat
            def trusted_lstat():
                st = original_lstat()
                return type("Stat", (), {"st_mode": st.st_mode, "st_uid": 0,
                                          "st_size": st.st_size})()
            with patch.object(Path, "lstat", lambda p: trusted_lstat() if p == registry else original_lstat()), \
                 patch.dict(os.environ, {"MAD4B_COMPANY_ID": "company-a",
                                         "MAD4B_SITE_ID": "site-a",
                                         "MAD4B_HOST_ID": "host-a"}):
                for override in ({"wp_root": "/srv/../other"},
                                 {"wp_root": "relative/path"},
                                 {"provider_locator": "php-$(unsafe)"}):
                    with self.subTest(override=override):
                        registry.write_text(json.dumps({
                            "contract": "mad4b.dynamic-infrastructure-site-binding.registry.v1",
                            "site_bindings": [dict(BINDING, **override)],
                        }))
                        with self.assertRaisesRegex(RuntimeError, "CENTRAL_DOCKER_BINDING_SCOPE_INVALID"):
                            scope.enrolled_central_binding(path=registry, environment="production")

    def test_live_target_uses_bound_wp_root(self):
        calls = []
        def runner(argv, **kwargs):
            calls.append(argv)
            if argv[1] == "ps":
                return BINDING["provider_locator"]
            if argv[1] == "inspect":
                return "a" * 20 + " php running"
            return json.dumps({
                "company_manager_loaded": True, "contract": "mad4b.site-profile.v2",
                "site_uuid": UUID, "canonical_origin": ORIGIN,
                "environment": "production", "configured": True,
                "origin_match": True, "environment_match": True,
                "deployment_binding_match": True, "siteurl": ORIGIN,
            })
        with patch.object(scope.os, "open", return_value=10), \
             patch.object(scope.os, "close"), \
             patch.object(scope.fcntl, "flock"):
            target = scope.central_target(
                "production", runner=runner,
                binding_reader=lambda **kwargs: BINDING)
        self.assertEqual(target["site_uuid"], UUID)
        self.assertTrue(any("--path=/srv/wordpress" in args for args in calls))
        self.assertFalse(any("--path=/var/www/html" in args for args in calls))
        self.assertEqual(sum(args[1] == "ps" for args in calls), 1)
        self.assertEqual(sum(args[1] == "inspect" for args in calls), 1)
        self.assertEqual(sum("eval" in args for args in calls), 1)

    def test_reject_mismatched_live_identity(self):
        row = {"company_manager_loaded": True, "contract": "mad4b.site-profile.v2",
               "site_uuid": UUID, "canonical_origin": ORIGIN,
               "environment": "production", "configured": True,
               "origin_match": True, "environment_match": True,
               "deployment_binding_match": True, "siteurl": ORIGIN}
        self.assertTrue(scope._valid_site_row(row, "production"))
        self.assertFalse(scope._valid_site_row(row, "staging"))
        row["siteurl"] = "https://foreign.test"
        self.assertFalse(scope._valid_site_row(row, "production"))


if __name__ == "__main__":
    unittest.main()
