#!/usr/bin/env python3
"""Regression tests for non-authorizing qualification identity."""
import os
from pathlib import Path
import subprocess
import tempfile
import unittest

from ci_qualification_identity import observe, commit_tree, runtime_identity, scope_roots


class IdentityTests(unittest.TestCase):
    def setUp(self):
        self.tmp = tempfile.TemporaryDirectory()
        self.addCleanup(self.tmp.cleanup)
        self.root = Path(self.tmp.name)
        self.git("init", "-q")
        self.git("config", "user.name", "CI fixture")
        self.git("config", "user.email", "fixture@example.invalid")
        self.write("src/a.php", "a")
        self.write("tests/a.php", "test")
        self.write("other/a.php", "other")
        self.prior = self.commit("prior")
        self.same = self.commit("same")
        self.runtime = {"php": "a"*64, "runner": "b"*64}

    def git(self, *args):
        return subprocess.check_output(["git", "-C", str(self.root), *args]).decode().strip()

    def write(self, name, value):
        p = self.root / name
        p.parent.mkdir(parents=True, exist_ok=True)
        p.write_text(value)

    def commit(self, message):
        self.git("add", "-A")
        self.git("commit", "-q", "--allow-empty", "-m", message)
        return self.git("rev-parse", "HEAD")

    def report(self, candidate=None, roots=(), runtime=None):
        return observe(self.root, self.prior, candidate or self.same, roots,
                       self.runtime if runtime is not None else None, runtime)

    def test_exact_tree_equivalence(self):
        r = self.report()
        self.assertTrue(r["full_tree_equal"])
        self.assertTrue(r["source_inputs_equal"])
        self.assertEqual(r["state"], "SOURCE_EQUAL_RUNTIME_UNKNOWN_OR_CHANGED")

    def test_full_inputs_candidate_not_authorized(self):
        r = self.report(runtime=self.runtime)
        self.assertEqual(r["state"], "FULL_INPUT_IDENTITY_CANDIDATE")
        for key in ("reuse_authorized", "skip_authorized", "release_authorized",
                    "runtime_evidence_verified", "dependency_closure_verified"):
            self.assertIs(r[key], False)

    def test_changed_content(self):
        self.write("src/a.php", "b")
        r = self.report(self.commit("change"), runtime=self.runtime)
        self.assertEqual(r["changed_paths"], ["src/a.php"])
        self.assertFalse(r["source_inputs_equal"])

    def test_added_input(self):
        self.write("src/new.php", "new")
        r = self.report(self.commit("add"), ["src"])
        self.assertEqual(r["changed_paths"], ["src/new.php"])

    def test_deleted_input(self):
        (self.root/"src/a.php").unlink()
        r = self.report(self.commit("delete"), ["src"])
        self.assertEqual(r["missing_scope_roots"], ["src"])
        self.assertFalse(r["source_inputs_equal"])

    def test_rename(self):
        (self.root/"src/a.php").rename(self.root/"src/b.php")
        r = self.report(self.commit("rename"), ["src"])
        self.assertEqual(r["changed_paths"], ["src/a.php", "src/b.php"])

    def test_file_mode(self):
        os.chmod(self.root/"src/a.php", 0o755)
        r = self.report(self.commit("mode"), ["src"])
        self.assertEqual(r["changed_paths"], ["src/a.php"])

    def test_unrelated_scope_change_not_closure_proof(self):
        self.write("other/a.php", "changed")
        r = self.report(self.commit("unrelated"), ["src", "tests"], self.runtime)
        self.assertTrue(r["source_inputs_equal"])
        self.assertFalse(r["full_tree_equal"])
        self.assertEqual(r["state"], "SCOPED_INPUTS_EQUAL_DEPENDENCY_CLOSURE_UNPROVEN")
        self.assertFalse(r["skip_authorized"])

    def test_test_change(self):
        self.write("tests/a.php", "changed")
        r = self.report(self.commit("test"), ["src", "tests"], self.runtime)
        self.assertFalse(r["source_inputs_equal"])

    def test_missing_scope_both(self):
        self.assertFalse(self.report(roots=["missing"])["source_inputs_equal"])

    def test_prefix_boundary(self):
        self.write("src-extra/x", "new")
        r = self.report(self.commit("prefix"), ["src"])
        self.assertTrue(r["source_inputs_equal"])

    def test_runtime_drift(self):
        r = self.report(runtime={"php": "c"*64, "runner": "b"*64})
        self.assertFalse(r["runtime_inputs_equal"])

    def test_runtime_order_independent(self):
        self.assertEqual(runtime_identity(self.runtime),
                         runtime_identity(dict(reversed(list(self.runtime.items())))))

    def test_invalid_runtime(self):
        for value in ({}, {"php":"latest"}, {"php":None}, []):
            with self.assertRaises(ValueError):
                runtime_identity(value)

    def test_invalid_scope(self):
        for value in (["../src"], ["src/"], ["/src"], ["src","src"], ["."]):
            with self.assertRaises(ValueError):
                scope_roots(value)

    def test_not_exact_commit(self):
        for value in ("HEAD", self.git("rev-parse", "HEAD^{tree}")):
            with self.assertRaises(ValueError):
                commit_tree(self.root, value)

    def test_symlink_mode(self):
        (self.root/"src/a.php").unlink()
        (self.root/"src/a.php").symlink_to("../other/a.php")
        r = self.report(self.commit("symlink"), ["src"])
        self.assertFalse(r["source_inputs_equal"])


if __name__ == "__main__":
    unittest.main(verbosity=2)
