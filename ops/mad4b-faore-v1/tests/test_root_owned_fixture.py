"""Exercise fixture metadata on both independent pathlib read paths."""
import os
import stat
import tempfile
import unittest
from pathlib import Path
from unittest.mock import patch
from root_owned_fixture import fixture_owner


class FixtureTests(unittest.TestCase):
    def test_independent_lstat_preserves_real_metadata(self):
        with tempfile.TemporaryDirectory() as tmp:
            path=Path(tmp)/'command'
            path.write_bytes(b'fixture')
            path.chmod(0o600)
            alias=Path(tmp)/'alias'
            alias.symlink_to(path)
            unrelated=Path(tmp)/'other'
            unrelated.touch()
            original=unrelated.stat().st_uid
            # Emulate pathlib variants where lstat does not delegate to stat.
            with patch.object(Path,'lstat',lambda p:os.lstat(p)):
                with fixture_owner([path],uid=12345):
                    self.assertEqual(path.stat().st_uid,12345)
                    self.assertEqual(path.lstat().st_uid,12345)
                    self.assertEqual(path.lstat().st_size,7)
                    self.assertEqual(stat.S_IMODE(path.lstat().st_mode),0o600)
                    self.assertTrue(stat.S_ISLNK(alias.lstat().st_mode))
                    self.assertEqual(unrelated.lstat().st_uid,original)
                self.assertEqual(path.lstat().st_uid,os.lstat(path).st_uid)
