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
    has_exact_verifier_review,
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



class HistoricalReviewSelection(unittest.TestCase):
    path = "wp-content/plugins/mad4b-site-control-plane/tests/historical_source_successor.py"
    current = "b" * 40

    def row(self, blob=None, **changes):
        record = {
            "path": self.path,
            "source_blob_sha": self.current if blob is None else blob,
            "status": "reviewed_for_ci_only",
            "production_authorized": False,
            "live_evidence_required": True,
            "regression_tests": [
                "wp-content/plugins/mad4b-site-control-plane/tests/historical-delivery-successor-contract.py"
            ],
        }
        record.update(changes)
        return record

    def check(self, rows):
        return has_exact_verifier_review(rows, self.path, self.current)

    def test_exact_successor_after_historical_review(self):
        self.assertTrue(self.check([self.row("a" * 40), self.row()]))

    def test_order_independent(self):
        self.assertTrue(self.check([self.row(), self.row("a" * 40)]))

    def test_missing_exact_review(self):
        self.assertFalse(self.check([self.row("a" * 40)]))

    def test_duplicate_exact_review_rejected(self):
        self.assertFalse(self.check([self.row(), self.row()]))

    def test_authorization_or_missing_regression_rejected(self):
        for changes in (
            {"production_authorized": True},
            {"live_evidence_required": False},
            {"status": "pending"},
            {"regression_tests": []},
            {"path": "other.py"},
        ):
            with self.subTest(changes=changes):
                self.assertFalse(self.check([self.row(**changes)]))

    def test_malformed_review_list_rejected(self):
        for rows in (None, {}, "invalid", [None], []):
            with self.subTest(rows=rows):
                self.assertFalse(self.check(rows))

if __name__ == "__main__":
    unittest.main()
