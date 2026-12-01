import importlib.util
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
        with patch.object(module, "changed_plugins", return_value=["demo"]), patch.object(module, "version", side_effect=[("1.0.0", "a.php"), ("1.0.0", "a.php")]):
            self.assertFalse(module.assess("base", "head")["passed"])
    def test_accept_increased_version(self):
        with patch.object(module, "changed_plugins", return_value=["demo"]), patch.object(module, "version", side_effect=[("1.0.0", "a.php"), ("1.0.1", "a.php")]):
            self.assertTrue(module.assess("base", "head")["passed"])

if __name__ == "__main__":
    unittest.main()
