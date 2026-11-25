import sys
import tempfile
import unittest
from pathlib import Path
from subprocess import CompletedProcess
from unittest.mock import patch
sys.path.insert(0, str(Path(__file__).resolve().parents[1] / "tools"))
import mad4b_standalone_build as b

class EnvironmentTest(unittest.TestCase):
    def setUp(self):
        self.t = tempfile.TemporaryDirectory()
        self.addCleanup(self.t.cleanup)
        self.root = Path(self.t.name).resolve()
        self.source = self.root / b.PLUGIN
        self.source.mkdir(parents=True)
        self.file = self.source / "file.php"
        self.file.write_text("<?php echo 1;")
    @patch.object(b.shutil, "which", return_value="/usr/bin/docker")
    def test_exact_source_readonly(self, _):
        env = b.PHPBuildEnvironment(self.root, "auto")
        self.assertIn(f"type=bind,source={self.source},target={self.source},readonly", env.prefix)
        self.assertEqual(env.prefix.count("--mount"), 1)
        for flag in ("--network=none", "--read-only", "--pull=never", "--cap-drop=ALL", "--user=65534:65534"):
            self.assertIn(flag, env.prefix)
        self.assertEqual(env.prefix[-1], b.PHP_COMPAT_IMAGE)
    @patch.object(b.shutil, "which", return_value=None)
    def test_no_implicit_fallback(self, _):
        with self.assertRaisesRegex(b.BuildBlocked, "isolated_php_runner_unavailable"):
            b.PHPBuildEnvironment(self.root, "auto")
    @patch.object(b.shutil, "which", return_value="/usr/bin/docker")
    def test_version_mismatch(self, _):
        env = b.PHPBuildEnvironment(self.root, "auto")
        with patch.object(env, "run", return_value=CompletedProcess([], 0, "8.5", "")):
            with self.assertRaisesRegex(b.BuildBlocked, "php83_cli_version_required"):
                env.version()
    @patch.object(b.shutil, "which", return_value="/usr/bin/docker")
    def test_lint_requires_exact_paths(self, _):
        env = b.PHPBuildEnvironment(self.root, "auto")
        with patch.object(env, "version", return_value="8.3"):
            with patch.object(env, "run", return_value=CompletedProcess([], 0, "No syntax errors detected in Standard input code\n", "")):
                with self.assertRaisesRegex(b.BuildBlocked, "php_syntax_invalid_or_incomplete"):
                    b.require_php_syntax(self.root, environment=env)
            with patch.object(env, "run", return_value=CompletedProcess([], 0, f"No syntax errors detected in {self.file}\n", "")) as run:
                result = b.require_php_syntax(self.root, environment=env)
                self.assertEqual(result["files_checked"], 1)
                self.assertEqual(run.call_args.args[0], ["-l", str(self.file)])
    @patch.object(b.shutil, "which", return_value="/usr/bin/docker")
    def test_symlink_rejected(self, _):
        (self.source / "link.php").symlink_to(self.file)
        env = b.PHPBuildEnvironment(self.root, "auto")
        with patch.object(env, "version", return_value="8.3"):
            with self.assertRaisesRegex(b.BuildBlocked, "php_source_file_unsafe"):
                b.require_php_syntax(self.root, environment=env)

if __name__ == "__main__":
    unittest.main()
