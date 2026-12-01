import importlib.util
import pathlib
import tempfile
import unittest

MODULE = pathlib.Path(__file__).with_name("reconcile.py")
spec = importlib.util.spec_from_file_location("vendor_reconcile", MODULE)
mod = importlib.util.module_from_spec(spec)
spec.loader.exec_module(mod)


class VendorReconcileTests(unittest.TestCase):
    def test_version_comparison_is_numeric(self):
        result = mod.reconcile([{"slug": "fluent-crm", "version": "3.3.9"}], lambda slug: "3.3.10")
        self.assertEqual(result[0]["status"], "update_available")

    def test_no_write_or_auto_install(self):
        result = mod.reconcile([{"slug": "mcp-adapter", "version": "0.7.2"}], lambda slug: "0.7.2")
        self.assertEqual(result[0]["status"], "current")
        self.assertEqual(result[0]["action"], "review_vendor_diff_and_compatibility_tests")

    def test_invalid_manifest_rejected(self):
        with tempfile.TemporaryDirectory() as directory:
            path = pathlib.Path(directory) / "manifest.json"
            path.write_text('{"plugins":[{"slug":"fluent-crm","version":"3.3.5-rc1"}]}')
            with self.assertRaises(ValueError):
                mod.read_manifest(path)

    def test_duplicate_slug_rejected(self):
        with tempfile.TemporaryDirectory() as directory:
            path = pathlib.Path(directory) / "manifest.json"
            path.write_text('{"plugins":[{"slug":"fluent-crm","version":"3.3.1"},{"slug":"fluent-crm","version":"3.3.5"}]}')
            with self.assertRaises(ValueError):
                mod.read_manifest(path)


if __name__ == "__main__":
    unittest.main()
