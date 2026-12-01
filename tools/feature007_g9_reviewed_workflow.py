"""Fail-closed CI-only proof for Feature 007's immutable G9 workflow archive.

The G9 manifest is archival evidence; its SHA/bytes remain immutable. A newer
workflow is admitted only when its actual checkout matches one exact reviewed
Git blob, the source-review tests exist and old archive metadata is untouched.
This does not certify deployment, grant authority or issue owner attestation.
"""
from __future__ import annotations

import hashlib
import json
from pathlib import Path
import re
import subprocess

ROOT = Path(__file__).resolve().parents[1]
WORKFLOW = ".github/workflows/feature-007-spec-ci.yml"
G9_TEST = "wp-content/plugins/mad4b-site-control-plane/tests/g9-delivery-contract.py"
G9 = ("specs/007-content-intelligence-workflow-platform/extensions/"
      "competitive-experience/g9-delivery.json")
REVIEWS = ("specs/007-content-intelligence-workflow-platform/extensions/"
           "competitive-experience/ci-successor-source-reviews.json")
ARCHIVED_SHA256 = "889e5db65f937d6a56c62c78a185e7372911165f19374c40e388671ced2ebe76"
ARCHIVED_BYTES = 60528
ARCHIVED_G9_TEST_SHA256 = "9de459975163a8cac67bb71964dbbd74beb089491f0caedff37a00d91c54dfb3"
ARCHIVED_G9_TEST_BYTES = 10119
REVIEWED_PREDECESSOR = "736d2e098e3f0b9a1a28160c5b3bad60ea2dd8a4"
G9_TEST_REVIEWED_PREDECESSOR = "3b6133c38bfe9313329174aa85ed0e65b3044dc8"



def admitted(root: Path, path: str, archived_sha: object,
             archived_bytes: object, current: bytes) -> bool:
    if not isinstance(root, Path) or root.resolve() != ROOT.resolve():
        return False
    known = {
        WORKFLOW: (ARCHIVED_SHA256, ARCHIVED_BYTES, REVIEWED_PREDECESSOR),
        G9_TEST: (ARCHIVED_G9_TEST_SHA256, ARCHIVED_G9_TEST_BYTES,
                  G9_TEST_REVIEWED_PREDECESSOR),
    }
    expected = known.get(path) if isinstance(path, str) else None
    if (expected is None or archived_sha != expected[0]
            or type(archived_bytes) is not int or archived_bytes != expected[1]
            or not isinstance(current, bytes) or len(current) <= 20):
        return False
    try:
        actual_path = root / path
        if (not actual_path.is_file() or actual_path.is_symlink()
                or actual_path.read_bytes() != current
                or any(p.is_symlink() for p in actual_path.parents
                       if p != root and p.is_relative_to(root))):
            return False
        archive = json.loads((root / G9).read_text(encoding="utf-8"))
        if (archive.get("contract") != "mad4b.feature007-g9-delivery.v1"
                or archive.get("authorizing") is not False
                or archive.get("production_authorized") is not False
                or archive.get("task_status") != "PARTIAL"):
            return False
        records = [x for x in archive.get("evidence_integrity", [])
                   if isinstance(x, dict) and x.get("path") == path]
        if (len(records) != 1 or records[0].get("sha256") != expected[0]
                or records[0].get("bytes") != expected[1]):
            return False
        reviewed = json.loads((root / REVIEWS).read_text(encoding="utf-8"))
        if (reviewed.get("contract") != "feature007.ci-successor-source-reviews.v1"
                or reviewed.get("authorizing") is not False
                or reviewed.get("production_authorized") is not False):
            return False
        git_blob = subprocess.check_output(
            ["git", "rev-parse", "HEAD:" + path], cwd=root,
            stderr=subprocess.DEVNULL, timeout=8).decode().strip()
        current_blob = hashlib.sha1(
            b"blob " + str(len(current)).encode("ascii") + b"\0" + current
        ).hexdigest()
        if git_blob != current_blob:
            return False
        ancestry = subprocess.run(
            ["git", "merge-base", "--is-ancestor", expected[2], "HEAD"],
            cwd=root, stdout=subprocess.DEVNULL, stderr=subprocess.DEVNULL,
            timeout=8, check=False)
        if ancestry.returncode != 0:
            return False
        if path == G9_TEST:
            # A prior G9 validator was archived from this exact PR base,
            # not the older Feature 007 test fixture ancestor. Both the old
            # SHA256/length and the new reviewed Git blob must match.
            old = subprocess.check_output(
                ["git", "show", expected[2] + ":" + path], cwd=root,
                stderr=subprocess.DEVNULL, timeout=8)
            if len(old) != expected[1] or hashlib.sha256(old).hexdigest() != expected[0]:
                return False
        rows = [x for x in reviewed.get("reviewed_sources", [])
                if isinstance(x, dict) and x.get("path") == path
                and x.get("source_blob_sha") == git_blob]
        if len(rows) != 1:
            return False
        row = rows[0]
        if (row.get("status") != "reviewed_for_ci_only"
                or row.get("production_authorized") is not False
                or row.get("live_evidence_required") is not True
                or not isinstance(row.get("control_ids"), list)
                or len(row["control_ids"]) < 2):
            return False
        regressions = row.get("regression_tests")
        required_test = (
            "wp-content/plugins/mad4b-site-control-plane/tests/g9-delivery-contract.py"
            if path == G9_TEST else
            "specs/007-content-intelligence-workflow-platform/extensions/"
            "competitive-experience/test_rebind_delivery.py"
        )
        if (not isinstance(regressions, list) or required_test not in regressions
                or any(not isinstance(x, str) or not x.startswith(
                    ("tests/", "wp-content/plugins/mad4b-site-control-plane/tests/",
                     "specs/007-content-intelligence-workflow-platform/"
                     "extensions/competitive-experience/"))
                    or not (root / x).is_file() or (root / x).is_symlink()
                    for x in regressions)):
            return False
        return True
    except (OSError, ValueError, TypeError, KeyError,
            subprocess.CalledProcessError, subprocess.TimeoutExpired,
            json.JSONDecodeError):
        return False
