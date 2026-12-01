"""Hermetic build provenance tests: exact source identity, tamper detection, no authority."""
from __future__ import annotations
import importlib.util
import json
from pathlib import Path
import tempfile
import unittest

ROOT = Path(__file__).resolve().parents[1]
SOURCE = ROOT / "tools/build_control_plane_provenance.py"
spec = importlib.util.spec_from_file_location("mad4b_package_provenance", SOURCE)
module = importlib.util.module_from_spec(spec)
spec.loader.exec_module(module)
SHA = "a" * 40
HEADER = "<?php\n/**\n * Plugin Name: MAD4B Site Control Plane\n * Version: 0.4.131\n */\n"


class PackageBuildProvenanceTest(unittest.TestCase):
    def setUp(self):
        self.temp = tempfile.TemporaryDirectory()
        self.addCleanup(self.temp.cleanup)
        self.plugin = Path(self.temp.name) / module.PLUGIN
        self.plugin.mkdir()
        (self.plugin / (module.PLUGIN + ".php")).write_text(HEADER)
        (self.plugin / "MAD4B-RUNTIME-BUILD.txt").write_text("release=0.4.131\n")
        (self.plugin / "includes").mkdir()
        (self.plugin / "includes" / "module.php").write_text("<?php echo 'ok';\n")

    def test_exact_package_identity_is_deterministic(self):
        first = module.build(self.plugin, SHA)
        self.assertEqual(first, module.build(self.plugin, SHA))
        self.assertEqual(first["source_commit_sha"], SHA)
        self.assertEqual(first["contract"], "mad4b.build-provenance.v1")
        self.assertIs(first["production_authorized"], False)
        self.assertIs(first["authorizing"], False)
        self.assertEqual(len(first["build_fingerprint"]), 64)
        self.assertEqual(len(first["package_manifest_digest"]), 64)

    def test_output_file_is_not_self_referential(self):
        previous = module.build(self.plugin, SHA)
        (self.plugin / module.FILENAME).write_text(json.dumps(previous))
        self.assertEqual(previous, module.build(self.plugin, SHA))
        data = (self.plugin / "includes" / "module.php")
        data.write_text("<?php echo 'tampered';\n")
        self.assertNotEqual(previous["package_manifest_digest"],
                            module.build(self.plugin, SHA)["package_manifest_digest"])

    def test_missing_or_mismatched_release_is_not_accepted(self):
        with self.assertRaisesRegex(ValueError, "SOURCE_SHA"):
            module.build(self.plugin, "not-a-commit")
        (self.plugin / "MAD4B-RUNTIME-BUILD.txt").write_text("release=0.4.130\n")
        with self.assertRaisesRegex(ValueError, "BUILD_RELEASE_DIFFERS"):
            module.build(self.plugin, SHA)

    def test_symlink_not_accepted(self):
        (self.plugin / "link.php").symlink_to(self.plugin / "includes/module.php")
        with self.assertRaisesRegex(ValueError, "SYMLINK"):
            module.build(self.plugin, SHA)


if __name__ == "__main__":
    unittest.main()
