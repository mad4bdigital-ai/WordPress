"""Hermetic build provenance tests: exact source identity, tamper detection, no authority."""
from __future__ import annotations
import importlib.util
import json
import hashlib
import zipfile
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

    def test_runtime_consumer_contract(self):
        manifest = module.build(self.plugin, SHA)
        self.assertEqual(manifest["control_plane_version"], "0.4.131")
        self.assertTrue(manifest["artifact_identity"].endswith("-" + SHA))
        rows = manifest["package_files"]
        material = b"".join(sorted(
            f"{r['path']}\0{r['bytes']}\0{r['sha256']}\n".encode() for r in rows))
        self.assertEqual(hashlib.sha256(material).hexdigest(), manifest["package_manifest_digest"])
        self.assertEqual(len(rows), manifest["file_count"])

    def artifact(self, legacy=False):
        manifest = module.build(self.plugin, SHA)
        if legacy:
            manifest.pop("release")
            manifest.pop("file_count")
            manifest["build_fingerprint"] = "b" * 64
        archive = Path(self.temp.name) / "trusted.zip"
        with zipfile.ZipFile(archive, "w") as package:
            for row in manifest["package_files"]:
                package.write(self.plugin / row["path"], module.PLUGIN + "/" + row["path"])
            package.writestr(module.PLUGIN + "/" + module.FILENAME, json.dumps(manifest))
        return archive, hashlib.sha256(archive.read_bytes()).hexdigest()

    def test_exact_artifact_restores_missing_manifest_only_on_apply(self):
        archive, sha = self.artifact()
        self.assertEqual(module.restore_missing(self.plugin, archive, SHA, sha)["status"],
                         "EXACT_ARTIFACT_MATCH")
        self.assertFalse((self.plugin / module.FILENAME).exists())
        self.assertEqual(module.restore_missing(self.plugin, archive, SHA, sha, True)["status"],
                         "RESTORED")
        with self.assertRaisesRegex(ValueError, "EXISTING_MANIFEST"):
            module.restore_missing(self.plugin, archive, SHA, sha, True)

    def test_recovery_preserves_trusted_legacy_fingerprint(self):
        archive, sha = self.artifact(legacy=True)
        module.restore_missing(self.plugin, archive, SHA, sha, True)
        restored = json.loads((self.plugin / module.FILENAME).read_text())
        self.assertEqual(restored["build_fingerprint"], "b" * 64)
        self.assertNotIn("release", restored)

    def test_recovery_rejects_wrong_artifact_or_modified_install(self):
        archive, sha = self.artifact()
        with self.assertRaisesRegex(ValueError, "ARTIFACT_DIGEST"):
            module.restore_missing(self.plugin, archive, SHA, "0" * 64, True)
        (self.plugin / "includes/module.php").write_text("tampered")
        with self.assertRaisesRegex(ValueError, "MISMATCH"):
            module.restore_missing(self.plugin, archive, SHA, sha, True)
        self.assertFalse((self.plugin / module.FILENAME).exists())

    def catalog_entry(self, archive, sha, source=SHA):
        manifest = module.build(self.plugin, source, legacy_recovery=True)
        return {"archive_path": str(archive), "archive_sha256": sha,
                "source_commit_sha": source, "control_plane_version": manifest["control_plane_version"],
                "build_fingerprint": manifest["build_fingerprint"],
                "package_manifest_digest": manifest["package_manifest_digest"]}

    def catalog(self, entries):
        path = Path(self.temp.name) / "catalog.json"
        path.write_text(json.dumps({"contract": "mad4b.trusted-provenance-artifacts.v1",
                                    "artifacts": entries}))
        return path

    def test_catalog_exact_unique_and_idempotent(self):
        archive, sha = self.artifact()
        entry = self.catalog_entry(archive, sha)
        cat = self.catalog([entry, dict(entry)])
        self.assertEqual(module.reconcile_from_catalog(self.plugin, cat)["catalog_match"],
                         "unique_exact_identity")
        self.assertFalse((self.plugin / module.FILENAME).exists())
        self.assertEqual(module.reconcile_from_catalog(self.plugin, cat, True)["status"], "RESTORED")
        with self.assertRaisesRegex(ValueError, "EXISTING_MANIFEST"):
            module.reconcile_from_catalog(self.plugin, cat, True)

    def test_catalog_unknown_and_ambiguous_fail_closed(self):
        archive, sha = self.artifact()
        entry = self.catalog_entry(archive, sha)
        wrong = dict(entry, archive_sha256="0" * 64)
        self.assertEqual(module.reconcile_from_catalog(self.plugin, self.catalog([wrong]), True)["reason"],
                         "NO_VERIFIED_ARTIFACT")
        other = Path(self.temp.name) / "other.zip"
        manifest = module.build(self.plugin, "b" * 40)
        with zipfile.ZipFile(other, "w") as package:
            for row in manifest["package_files"]:
                package.write(self.plugin / row["path"], module.PLUGIN + "/" + row["path"])
            package.writestr(module.PLUGIN + "/" + module.FILENAME, json.dumps(manifest))
        other_entry = self.catalog_entry(other, hashlib.sha256(other.read_bytes()).hexdigest(), "b" * 40)
        self.assertEqual(module.reconcile_from_catalog(self.plugin, self.catalog([entry, other_entry]), True)["reason"],
                         "AMBIGUOUS_TRUSTED_IDENTITY")
        self.assertFalse((self.plugin / module.FILENAME).exists())

    def test_legacy_stamp_recovery_without_legacy_new_builds(self):
        (self.plugin / (module.PLUGIN + ".php")).write_text(HEADER.replace("0.4.131", "0.4.0-rc.119"))
        (self.plugin / "MAD4B-RUNTIME-BUILD.txt").write_text("release=0.4.0-rc.119\\ncontract=test\\n")
        with self.assertRaisesRegex(ValueError, "INVALID_NUMERIC"):
            module.build(self.plugin, SHA)
        manifest = module.build(self.plugin, SHA, legacy_recovery=True)
        self.assertEqual(manifest["control_plane_version"], "0.4.0-rc.119")

    def test_recovery_rejects_extra_installed_file(self):
        archive, sha = self.artifact()
        (self.plugin / "unexpected.php").write_text("<?php")
        with self.assertRaisesRegex(ValueError, "INVENTORY_MISMATCH"):
            module.restore_missing(self.plugin, archive, SHA, sha, True)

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
