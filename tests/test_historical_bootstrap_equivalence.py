"""Regression checks for historical bootstrap version equivalence."""
import hashlib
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


if __name__ == "__main__":
    unittest.main()
