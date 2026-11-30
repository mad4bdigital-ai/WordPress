import os
from pathlib import Path
import subprocess
import tempfile
import unittest
from worktree_retention import retire


class RetentionTest(unittest.TestCase):
    def setUp(self):
        self.tmp = tempfile.TemporaryDirectory()
        self.addCleanup(self.tmp.cleanup)
        self.root = Path(self.tmp.name).resolve()
        self.repo = self.root / "repo"
        self.repo.mkdir()
        self.run_git(self.repo, "init", "-q")
        self.run_git(self.repo, "config", "user.email", "fixture@example.invalid")
        self.run_git(self.repo, "config", "user.name", "Fixture")
        (self.repo / "tracked").write_text("fixture")
        self.run_git(self.repo, "add", "tracked")
        self.run_git(self.repo, "commit", "-qm", "fixture")
        self.sha = self.run_git(self.repo, "rev-parse", "HEAD").strip()
        self.reports = self.root / "reports"
        self.tree = self.reports / "completed" / "tree"
        self.tree.parent.mkdir(parents=True)
        self.run_git(self.repo, "worktree", "add", "--detach", str(self.tree), self.sha)

    def run_git(self, repo, *args):
        return subprocess.run(["git", "-C", str(repo), *args], check=True,
                              capture_output=True, text=True).stdout

    def check(self, apply=False, sha=None):
        return retire(self.repo, self.reports, self.tree, sha or self.sha, apply)

    def test_review_then_remove(self):
        self.assertEqual(self.check()["state"], "ELIGIBLE_COMPLETED_WORKTREE")
        self.assertTrue(self.tree.exists())
        self.assertTrue(self.check(True)["removed"])
        self.assertFalse(self.tree.exists())

    def test_untracked_preserved(self):
        (self.tree / "untracked").write_text("keep")
        self.assertEqual(self.check(True)["state"], "DIRTY_OR_GENERATED")
        self.assertTrue(self.tree.exists())

    def test_locked_preserved(self):
        self.run_git(self.repo, "worktree", "lock", str(self.tree))
        self.assertEqual(self.check(True)["state"], "NOT_EXACT_UNLOCKED_DETACHED")

    def test_wrong_commit_preserved(self):
        self.assertEqual(self.check(True, "0" * len(self.sha))["state"],
                         "NOT_EXACT_UNLOCKED_DETACHED")

    def test_unmerged_preserved(self):
        (self.tree / "tracked").write_text("new")
        self.run_git(self.tree, "commit", "-qam", "unmerged")
        sha = self.run_git(self.tree, "rev-parse", "HEAD").strip()
        self.assertEqual(self.check(True, sha)["state"], "UNMERGED")

    def test_ignored_preserved(self):
        (self.repo / ".git" / "info" / "exclude").write_text("generated\n")
        (self.tree / "generated").write_text("keep")
        self.assertEqual(self.check(True)["state"], "DIRTY_OR_GENERATED")

    def test_outside_scope_preserved(self):
        self.assertEqual(retire(self.repo, self.root, self.tree, self.sha, True)["state"],
                         "OUTSIDE_REPORT_SCOPE")

    def test_active_preserved(self):
        process = subprocess.Popen(["sleep", "10"], cwd=self.tree)
        try:
            self.assertEqual(self.check(True)["state"], "PROCESS_ACTIVE")
        finally:
            process.terminate()
            process.wait()


if __name__ == "__main__":
    unittest.main()
