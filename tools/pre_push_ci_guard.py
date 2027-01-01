#!/usr/bin/env python3
"""Single-pass pre-push guard for recurring PR contract checks.

Read-only: never modifies manifests, weakens gates, or grants authority.
Runs the fast local contracts and flags unreviewed CI-successor blob drift
before pushing so issues are caught in one local pass instead of repeated CI runs.
"""
from __future__ import annotations

import json
import subprocess
import sys
from pathlib import Path

ROOT = Path(__file__).resolve().parents[1]
REVIEWS_PATH = (
    ROOT
    / "specs/007-content-intelligence-workflow-platform/extensions/"
    "competitive-experience/ci-successor-source-reviews.json"
)
CHECKS = [
    ("content_readiness_extraction", [sys.executable, "tests/test_content_readiness_browser_extraction.py"]),
    ("auth_recovery_nonregression", [sys.executable, "tests/test_authorization_recovery_trait_nonregression.py"]),
    ("content_readiness_trait_parity", [sys.executable, "tests/test_content_readiness_trait_parity.py"]),
    ("feature007_inherited_review", [sys.executable, "tests/test_feature007_inherited_source_review.py"]),
    ("g9_delivery_contract", [sys.executable, "wp-content/plugins/mad4b-site-control-plane/tests/g9-delivery-contract.py"]),
    ("admin_suite_nav_contract", [sys.executable, "wp-content/plugins/mad4b-site-control-plane/tests/admin-suite-nav-contract.py"]),
    ("capability_blob_drift", [sys.executable, "tools/check_capability_blob_drift.py"]),
]


def check_ci_successor_blobs() -> list[str]:
    issues: list[str] = []
    if not REVIEWS_PATH.is_file():
        return [f"missing review registry: {REVIEWS_PATH.relative_to(ROOT)}"]
    data = json.loads(REVIEWS_PATH.read_text(encoding="utf-8"))
    if data.get("authorizing") is not False or data.get("production_authorized") is not False:
        issues.append("security invariant violated: authorizing/production_authorized must be false")
    reviewed = {(r.get("path"), r.get("source_blob_sha")) for r in data.get("reviewed_sources", []) if isinstance(r, dict)}
    for rel in (
        ".github/workflows/feature-007-spec-ci.yml",
        "wp-content/plugins/mad4b-site-control-plane/tests/g9-delivery-contract.py",
    ):
        blob = subprocess.check_output(["git", "rev-parse", f"HEAD:{rel}"], cwd=ROOT).decode().strip()
        if (rel, blob) not in reviewed:
            issues.append(f"unreviewed blob drift: {rel} -> {blob}")
    return issues


def main() -> int:
    failed = 0
    print("=== Pre-Push CI Guard ===", flush=True)
    for name, cmd in CHECKS:
        try:
            proc = subprocess.run(cmd, cwd=ROOT, stdin=subprocess.DEVNULL, capture_output=True, text=True, timeout=15)
        except subprocess.TimeoutExpired:
            failed += 1
            print(f"[TIMEOUT] {name}", flush=True)
            continue
        status = "PASS" if proc.returncode == 0 else "FAIL"
        print(f"[{status}] {name}", flush=True)
        if proc.returncode != 0:
            failed += 1
            tail = (proc.stdout + proc.stderr).strip().splitlines()[-8:]
            for line in tail:
                print(f"    {line}")
    drift = check_ci_successor_blobs()
    if drift:
        failed += 1
        print("[FAIL] ci_successor_blob_drift")
        for item in drift:
            print(f"    {item}")
    else:
        print("[PASS] ci_successor_blob_drift")
    print(f"Summary: {len(CHECKS) + 1 - failed}/{len(CHECKS) + 1} passed")
    return 1 if failed else 0


if __name__ == "__main__":
    raise SystemExit(main())
