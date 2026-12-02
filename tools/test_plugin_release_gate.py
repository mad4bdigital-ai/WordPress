import importlib.util
import json
import pathlib
import unittest
from unittest.mock import patch

spec = importlib.util.spec_from_file_location("plugin_release_gate", pathlib.Path(__file__).with_name("plugin_release_gate.py"))
module = importlib.util.module_from_spec(spec)
spec.loader.exec_module(module)

class PluginReleaseGateTests(unittest.TestCase):
    def test_numeric_versions_only(self):
        self.assertEqual(module.version_from(" * Version: 1.2.3\n"), "1.2.3")
        self.assertIsNone(module.version_from(" * Version: 1.2.3-beta\n"))
    def test_changed_plugin_inventory(self):
        with patch.object(module, "git", return_value="wp-content/plugins/one/main.php\nwp-content/plugins/two/inc/a.php\nwp-content/plugins/archive.zip"):
            self.assertEqual(module.changed_plugins("base", "head"), ["one", "two"])
    def test_reject_same_version(self):
        with patch.object(module, "legacy_compatibility", return_value=None), patch.object(module, "changed_plugins", return_value=["demo"]), patch.object(module, "version", side_effect=[("1.0.0", "a.php"), ("1.0.0", "a.php")]):
            self.assertFalse(module.assess("base", "head")["passed"])
    def test_accept_increased_version(self):
        with patch.object(module, "legacy_compatibility", return_value=None), patch.object(module, "changed_plugins", return_value=["demo"]), patch.object(module, "version", side_effect=[("1.0.0", "a.php"), ("1.0.1", "a.php")]):
            self.assertTrue(module.assess("base", "head")["passed"])

    def test_preexisting_legacy_source_is_not_packaged(self):
        row = {"id":"old","plugin_subdirectory":"wp-content/plugins/old",
               "review_state":"legacy_retirement_pending","candidate_state":"REVIEW_ONLY_SOURCE_PINNED",
               "replacement_source_id":"neutral","artifact_version":""}
        successor = {"id":"neutral","plugin_subdirectory":"wp-content/plugins/neutral",
                     "review_state":"source_reviewed_artifact_pending"}
        raw = {"contract":"mad4b.cross-plugin-sources.v1","sources":[row,successor]}
        with patch.object(module,"git",return_value=json.dumps(raw)), patch.object(module,"changed_plugins",return_value=["old"]), patch.object(module,"version",return_value=("0.4.0-alpha.13","old.php")):
            report = module.assess("base","head")
            self.assertTrue(report["passed"])
            self.assertEqual(report["plugins"],[])
            self.assertFalse(report["legacy_compatibility"][0]["package_eligible"])

    def test_newly_retired_source_does_not_gain_exception(self):
        row = {"id":"old","plugin_subdirectory":"wp-content/plugins/old",
               "review_state":"legacy_retirement_pending","candidate_state":"REVIEW_ONLY_SOURCE_PINNED",
               "replacement_source_id":"neutral"}
        successor = {"id":"neutral","plugin_subdirectory":"wp-content/plugins/neutral",
                     "review_state":"source_reviewed_artifact_pending"}
        def registry(record):
            return json.dumps({"contract":"mad4b.cross-plugin-sources.v1","sources":[record,successor]})
        with patch.object(module,"git",side_effect=[registry({**row,"review_state":"source_reviewed_artifact_pending"}),registry(row)]):
            self.assertIsNone(module.legacy_compatibility("base","head","old"))

    def test_legacy_version_change_is_not_exempt(self):
        with patch.object(module,"changed_plugins",return_value=["old"]), patch.object(module,"version",side_effect=[("1.0.0","a.php"),("1.0.1","a.php")]), patch.object(module,"legacy_compatibility",return_value={"state":"legacy_compatibility_only"}):
            self.assertFalse(module.assess("base","head")["passed"])

if __name__ == "__main__":
    unittest.main()
