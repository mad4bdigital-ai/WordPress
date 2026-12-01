"""Hermetic contract tests; never contact remote sites."""
import importlib.util
import json
import pathlib
import tempfile
import unittest
from unittest.mock import Mock

MODULE = pathlib.Path(__file__).with_name("dispatch.py")
spec = importlib.util.spec_from_file_location("mad4b_cloud_cron_dispatch", MODULE)
mod = importlib.util.module_from_spec(spec)
spec.loader.exec_module(mod)

def site(**changes):
    value = {"id": "etg-staging", "environment": "staging",
             "url": "https://staging.egypttourgates.com", "enabled": True}
    value.update(changes)
    return value

class CloudCronTests(unittest.TestCase):
    def test_valid_site(self):
        self.assertEqual(len(mod.validate({"contract": "mad4b.cloud-cron-sites.v1",
                                           "sites": [site()]})), 1)

    def test_reject_unsafe_urls(self):
        for url in ("http://example.com", "https://127.0.0.1",
                    "https://localhost", "https://example.com@localhost",
                    "https://example.com:8080", "https://example.com/other",
                    "https://example.com/?a=1"):
            with self.subTest(url=url), self.assertRaises(ValueError):
                mod.validate({"contract": "mad4b.cloud-cron-sites.v1",
                              "sites": [site(url=url)]})

    def test_reject_duplicate_ids(self):
        with self.assertRaises(ValueError):
            mod.validate({"contract": "mad4b.cloud-cron-sites.v1",
                          "sites": [site(), site()]})

    def test_production_disabled(self):
        with tempfile.TemporaryDirectory() as d:
            base = pathlib.Path(d)
            (base / "sites.json").write_text(json.dumps({
                "contract": "mad4b.cloud-cron-sites.v1",
                "sites": [site(environment="production", enabled=False)]}))
            runner = Mock()
            self.assertEqual(mod.dispatch("production", base=base, runner=runner), 0)
            runner.assert_not_called()

    def test_staging_dispatch_no_redirect(self):
        with tempfile.TemporaryDirectory() as d:
            base = pathlib.Path(d)
            (base / "sites.json").write_text(json.dumps({
                "contract": "mad4b.cloud-cron-sites.v1", "sites": [site()]}))
            runner = Mock(return_value=Mock(returncode=0, stdout="200", stderr=""))
            self.assertEqual(mod.dispatch("staging", base=base, runner=runner), 0)
            argv = runner.call_args.args[0]
            self.assertNotIn("--location", argv)
            self.assertIn("--proto", argv)
            self.assertTrue(argv[-1].endswith("/wp-cron.php?doing_wp_cron"))

    def test_transient_307_retries_same_origin_once(self):
        with tempfile.TemporaryDirectory() as d:
            base = pathlib.Path(d)
            (base / "sites.json").write_text(json.dumps({
                "contract": "mad4b.cloud-cron-sites.v1", "sites": [site()]}))
            runner = Mock(side_effect=[
                Mock(returncode=0, stdout="307", stderr=""),
                Mock(returncode=0, stdout="200", stderr="")])
            with unittest.mock.patch.object(mod.time, "sleep") as sleep:
                self.assertEqual(mod.dispatch("staging", base=base, runner=runner), 0)
            self.assertEqual(runner.call_count, 2)
            self.assertEqual(runner.call_args_list[0].args[0][-1],
                             runner.call_args_list[1].args[0][-1])
            self.assertNotIn("--location", runner.call_args_list[1].args[0])
            sleep.assert_called_once_with(1)

    def test_persistent_307_fails_without_following_redirect(self):
        with tempfile.TemporaryDirectory() as d:
            base = pathlib.Path(d)
            (base / "sites.json").write_text(json.dumps({
                "contract": "mad4b.cloud-cron-sites.v1", "sites": [site()]}))
            runner = Mock(return_value=Mock(returncode=0, stdout="307", stderr=""))
            with unittest.mock.patch.object(mod.time, "sleep"):
                self.assertEqual(mod.dispatch("staging", base=base, runner=runner), 1)
            self.assertEqual(runner.call_count, 2)
            self.assertTrue(all("--location" not in call.args[0]
                                for call in runner.call_args_list))

    def test_non_redirect_failure_does_not_retry(self):
        with tempfile.TemporaryDirectory() as d:
            base = pathlib.Path(d)
            (base / "sites.json").write_text(json.dumps({
                "contract": "mad4b.cloud-cron-sites.v1", "sites": [site()]}))
            runner = Mock(return_value=Mock(returncode=22, stdout="503", stderr="error"))
            self.assertEqual(mod.dispatch("staging", base=base, runner=runner), 1)
            runner.assert_called_once()

if __name__ == "__main__":
    unittest.main()
