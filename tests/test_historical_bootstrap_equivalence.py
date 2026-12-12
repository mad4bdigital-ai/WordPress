"""Regression checks for historical bootstrap version equivalence."""
import hashlib
import json
import runpy
from pathlib import Path
import subprocess
import sys
import unittest

ROOT = Path(__file__).resolve().parents[1]
sys.path.insert(0, str(ROOT / "wp-content/plugins/mad4b-site-control-plane/tests"))
from historical_source_successor import (
    DELIVERY_REVIEWED_ANCESTORS,
    is_exact_reviewed_successor,
    is_exact_historical_delivery_successor,
)

BOOTSTRAP = "wp-content/plugins/mad4b-site-control-plane/mad4b-site-control-plane.php"


class HistoricalBootstrapEquivalence(unittest.TestCase):
    @classmethod
    def setUpClass(cls):
        cls.current = (ROOT / BOOTSTRAP).read_bytes()
        cls.archived = subprocess.check_output(
            ["git", "show", DELIVERY_REVIEWED_ANCESTORS[BOOTSTRAP] + ":" + BOOTSTRAP],
            cwd=ROOT,
        )
        cls.digest = hashlib.sha256(cls.archived).hexdigest()

    def test_reviewed_current_bootstrap(self):
        self.assertTrue(is_exact_reviewed_successor(ROOT, BOOTSTRAP, self.current))

    def test_current_bytes_must_match(self):
        self.assertFalse(is_exact_reviewed_successor(ROOT, BOOTSTRAP, self.current + b"\n"))

    def test_foreign_root_rejected(self):
        self.assertFalse(is_exact_reviewed_successor(Path("/tmp"), BOOTSTRAP, self.current))

    def test_foreign_path_rejected(self):
        self.assertFalse(is_exact_reviewed_successor(ROOT, BOOTSTRAP + ".foreign", self.current))

    def test_exact_archive_and_reviewed_successor(self):
        self.assertTrue(is_exact_historical_delivery_successor(
            ROOT, BOOTSTRAP, self.current, self.digest, len(self.archived)))

    def test_forged_archive_digest_rejected(self):
        self.assertFalse(is_exact_historical_delivery_successor(
            ROOT, BOOTSTRAP, self.current, "0" * 64, len(self.archived)))

    def test_forged_archive_length_rejected(self):
        self.assertFalse(is_exact_historical_delivery_successor(
            ROOT, BOOTSTRAP, self.current, self.digest, len(self.archived) + 1))

    def test_tampered_successor_rejected(self):
        self.assertFalse(is_exact_historical_delivery_successor(
            ROOT, BOOTSTRAP, self.current + b"\n", self.digest, len(self.archived)))



class CumulativeArchiveContract(unittest.TestCase):
    @classmethod
    def setUpClass(cls):
        cls.ext = ROOT / "specs/007-content-intelligence-workflow-platform/extensions/competitive-experience"
        cls.verify = staticmethod(runpy.run_path(str(cls.ext / "validate.py"))["matches_immutable_delivery_source"])

    def test_g9_exact_archive(self):
        row = next(r for r in json.loads((self.ext / "g9-delivery.json").read_text())["evidence_integrity"]
                   if r["path"] == BOOTSTRAP)
        self.assertTrue(self.verify(ROOT, BOOTSTRAP, row["sha256"], row["bytes"]))
        self.assertFalse(self.verify(ROOT, BOOTSTRAP, "0" * 64, row["bytes"]))
        self.assertFalse(self.verify(ROOT, BOOTSTRAP, row["sha256"], row["bytes"] + 1))

    def test_reviewed_g8_workflow(self):
        path = ".github/workflows/feature-007-pre-staging-hybrid-audit.yml"
        doc = json.loads((self.ext / "g8-delivery.json").read_text())
        row = next(r for group in ("code_paths", "test_paths", "spec_paths", "workflow_paths")
                   for r in doc[group] if r["path"] == path)
        self.assertTrue(self.verify(ROOT, path, row["sha256"], row["bytes"]))
        self.assertFalse(self.verify(ROOT, path, "0" * 64, row["bytes"]))
        self.assertFalse(self.verify(ROOT, path, row["sha256"], row["bytes"] + 1))

    def test_reviewed_ui_metadata(self):
        doc = json.loads((self.ext / "ui-delivery.json").read_text())
        for name in ("README.md", "MAD4B-RUNTIME-BUILD.txt"):
            path = "wp-content/plugins/mad4b-site-control-plane/" + name
            row = next(r for group in ("code_paths", "test_paths", "spec_paths", "workflow_paths")
                       for r in doc[group] if r["path"] == path)
            with self.subTest(path=path):
                self.assertTrue(self.verify(ROOT, path, row["sha256"], row.get("bytes")))
                self.assertFalse(self.verify(ROOT, path, "0" * 64, row.get("bytes")))
                invalid_size = row["bytes"] + 1 if "bytes" in row else 1
                self.assertFalse(self.verify(ROOT, path, row["sha256"], invalid_size))

if __name__ == "__main__":
    unittest.main()
