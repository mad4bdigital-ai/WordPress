#!/usr/bin/env python3
import os
from pathlib import Path
import tempfile
import unittest
from unittest.mock import patch
import subprocess
from ci_runtime_identity import core_identity, file_digest, image_identity, observe


class RuntimeTests(unittest.TestCase):
    def setUp(self):
        t = tempfile.TemporaryDirectory()
        self.addCleanup(t.cleanup)
        self.root = Path(t.name)
        self.write("wp-includes/version.php", "version")
        self.write("wp-admin/index.php", "admin")
        self.write("wp-settings.php", "settings")
        self.write("wp-config.php", "secret")
        self.write("wp-content/private.php", "private")
    def write(self, name, value):
        p = self.root / name
        p.parent.mkdir(parents=True, exist_ok=True)
        p.write_text(value)
    def digest(self):
        return core_identity(self.root)["sha256"]
    def test_config_and_content_excluded(self):
        a = self.digest()
        self.write("wp-config.php", "other secret")
        self.write("wp-config-backup.php", "backup secret")
        self.write("wp-content/private.php", "changed")
        self.assertEqual(a, self.digest())
    def test_core_change(self):
        a = self.digest()
        self.write("wp-includes/version.php", "new")
        self.assertNotEqual(a, self.digest())
    def test_core_add_delete(self):
        a = self.digest()
        self.write("wp-admin/new.php", "new")
        self.assertNotEqual(a, self.digest())
        (self.root/"wp-admin/new.php").unlink()
        self.assertEqual(a, self.digest())
    def test_core_mode(self):
        a = self.digest()
        os.chmod(self.root/"wp-admin/index.php", 0o755)
        self.assertNotEqual(a, self.digest())
    def test_missing_core(self):
        (self.root/"wp-settings.php").unlink()
        with self.assertRaises(ValueError):
            self.digest()
    def test_symlink(self):
        (self.root/"wp-admin/link.php").symlink_to("../wp-config.php")
        with self.assertRaises(ValueError):
            self.digest()
    def test_image_identity(self):
        with patch("ci_runtime_identity.subprocess.check_output", return_value="sha256:"+"a"*64+"\n"):
            self.assertEqual(image_identity("b"*64), "a"*64)
        for value in ("mysql:8.0", "--help", ""):
            with self.assertRaises(ValueError):
                image_identity(value)
    def test_file_bytes(self):
        a = file_digest(self.root/"wp-settings.php")
        self.write("wp-settings.php", "other")
        self.assertNotEqual(a, file_digest(self.root/"wp-settings.php"))
    def test_observation_non_authorizing(self):
        def git(*args):
            return subprocess.check_output(["git", "-C", str(self.root), *args]).decode().strip()
        git("init","-q")
        git("config","user.name","Fixture")
        git("config","user.email","fixture@example.invalid")
        git("add",".")
        git("commit","-qm","fixture")
        sha=git("rev-parse","HEAD")
        with patch.dict(os.environ, {"SECRET_TOKEN":"do-not-capture"}):
            r=observe(self.root,sha)
        self.assertNotIn("do-not-capture",str(r))
        for key in ("runtime_evidence_verified","reuse_authorized","skip_authorized","release_authorized"):
            self.assertIs(r[key],False)
        self.assertTrue(r["unknown_inputs"])
        with self.assertRaises(ValueError):
            observe(self.root,sha,wordpress=self.root)

if __name__=="__main__":
    unittest.main(verbosity=2)
