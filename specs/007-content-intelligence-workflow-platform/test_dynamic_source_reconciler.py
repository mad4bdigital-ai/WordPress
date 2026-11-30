#!/usr/bin/env python3
"""Regression tests for derived, non-authorizing baseline reconciliation."""
import importlib.util
import json
import tempfile
import unittest
from pathlib import Path
from unittest.mock import patch

source = Path(__file__).with_name("dynamic_source_reconciler.py")
spec = importlib.util.spec_from_file_location("reconciler", source)
mod = importlib.util.module_from_spec(spec)
spec.loader.exec_module(mod)

class ReconcilerTests(unittest.TestCase):
    def test_rejects_unreviewed_base(self):
        with tempfile.TemporaryDirectory() as folder:
            with patch.object(mod, "SPEC", Path(folder)):
                (Path(folder) / "feature.json").write_text(json.dumps({"last_reviewed_master_parent_sha": "a"*40}))
                with self.assertRaisesRegex(ValueError, "requires explicit reviewed-parent update"):
                    mod.reconcile("b"*40, True)

    def test_check_never_mutates(self):
        with tempfile.TemporaryDirectory() as folder:
            root = Path(folder)
            (root / "feature.json").write_text(json.dumps({"last_reviewed_master_parent_sha": "a"*40}))
            (root / "implementation-closure.json").write_text(json.dumps({"repository_baseline":{"last_reviewed_parent_sha":"b"*40}}))
            (root / "post-merge-capability-fabric-closure.json").write_text(json.dumps({"baseline_merge_commit":"b"*40}))
            (root / "implementation-closure.md").write_text("historical evidence\n")
            with patch.object(mod, "SPEC", root):
                before = {p.name:p.read_bytes() for p in root.iterdir()}
                rows = mod.reconcile("a"*40, False)
                self.assertEqual(sum(not row["matches"] for row in rows), 3)
                self.assertEqual(before, {p.name:p.read_bytes() for p in root.iterdir()})
                mod.reconcile("a"*40, True)
                self.assertTrue(all(r["matches"] for r in mod.reconcile("a"*40, False)))
                self.assertIn("historical evidence", (root / "implementation-closure.md").read_text())

if __name__ == "__main__":
    unittest.main()
