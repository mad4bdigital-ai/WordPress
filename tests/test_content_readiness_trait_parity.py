#!/usr/bin/env python3
"""Verify byte-identical extraction of Content Readiness scan/reconcile source.
This is exact-head CI only, never an authority or publication certificate.
"""
import sys as _sqg_sys
from pathlib import Path as _SqgPath
_sqg_root = str(_SqgPath(__file__).resolve().parents[1])
if _sqg_root not in _sqg_sys.path:
    _sqg_sys.path.insert(0, _sqg_root)
from tools.source_quality_guard import advisory_line_budget, assert_read_only_php
from pathlib import Path
import hashlib
import json
import os
import shutil
import subprocess
from test_content_readiness_browser_extraction import BASE as BROWSER_BASE, TRAITS, reconstruct

ROOT = Path(__file__).resolve().parents[1]
SOURCE = "wp-content/plugins/mad4b-site-control-plane/includes/class-mad4b-scp-content-readiness-alerts.php"
SCAN = "wp-content/plugins/mad4b-site-control-plane/includes/trait-mad4b-scp-content-readiness-scanning.php"
RECON = "wp-content/plugins/mad4b-site-control-plane/includes/trait-mad4b-scp-content-readiness-reconciliation.php"
BASE = "d8f3a937781616755d1b832b8f653cb7652a7dff"
START = "    public static function rules() {"
MIDDLE = "    public static function run_scheduled() {"
END = "    public static function summary($issues=null) {"
ORIGINAL_REQUIRE = "require_once __DIR__.'/class-mad4b-scp-presentation-integrity.php';\n"
NEW_REQUIRE = (
    "require_once __DIR__.'/trait-mad4b-scp-content-readiness-scanning.php';\n"
    "require_once __DIR__.'/trait-mad4b-scp-content-readiness-reconciliation.php';\n"
)
CLASS = "final class MAD4B_SCP_Content_Readiness_Alerts {\n"
NEW_USE = (
    "    use MAD4B_SCP_Content_Readiness_Scanning_Trait;\n"
    "    use MAD4B_SCP_Content_Readiness_Reconciliation_Trait;\n"
)
HEADER_SCAN = (
    "<?php\nif ( ! defined( 'ABSPATH' ) ) { exit; }\n"
    "/** Byte-preserved original read-only content scan and issue-classification methods. */\n"
    "trait MAD4B_SCP_Content_Readiness_Scanning_Trait {\n"
)
HEADER_RECON = (
    "<?php\nif ( ! defined( 'ABSPATH' ) ) { exit; }\n"
    "/** Byte-preserved original governed reconciliation and audit lifecycle methods. */\n"
    "trait MAD4B_SCP_Content_Readiness_Reconciliation_Trait {\n"
)

def verify(original: str, facade: str, scan: str, recon: str) -> None:
    assert all(original.count(a) == 1 for a in (START, MIDDLE, END, ORIGINAL_REQUIRE, CLASS))
    a, b, c = original.index(START), original.index(MIDDLE), original.index(END)
    assert 0 < a < b < c
    before, first, second = original[:a] + original[c:], original[a:b], original[b:c]
    assert scan == HEADER_SCAN + first + "}\n", "Scan trait changed from reviewed source bytes"
    assert recon == HEADER_RECON + second + "}\n", "Reconciliation trait changed from reviewed source bytes"
    expected = before.replace(ORIGINAL_REQUIRE, ORIGINAL_REQUIRE + NEW_REQUIRE)
    expected = expected.replace(CLASS, CLASS + NEW_USE)
    assert facade == expected, "Facade changed beyond exact require/use and extraction"
    for _lbl, _d in (("facade", facade), ("scan", scan), ("recon", recon)):
        advisory_line_budget(_lbl, _d, 900)
    assert_read_only_php("scan", scan)
    assert "public static function discover(" in scan and "private static function source_backed_hotel_pickup(" in scan
    assert "public static function reconcile(" in recon and "private static function audit(" in recon
    assert "public static function render(" in facade
    assert "public static function run_scheduled(" not in facade

# Keep the original extraction proof and the exact subsequent change history
# separate. These immutable source checkpoints are not publication evidence.
SPLIT = "542e5115479552019f4cbce8dce456b77b0da5c9"
SUCCESSOR = "555272929a259d9e12d9a10d7dc32d5fb5f03298"
CHAINS = {
    SOURCE: (
        "7df661262c7b6592a86557babfdffab6e44cf64e",
        "371126c829322a6bd36898a2223ed94e546456f7",
        (
            "711b3945ff7814c28c8ba6e4bb1f9dc1201deb4e",
            "0624b06bd33d6c7a4a28fac813af0f5ac43f43e5",
            "5cf589e0f37de0529daa98ecb7df969f9bca7678",
            "472976b6ae19b52ecfb285e1383aabb80a7c5b02",
        ),
    ),
    SCAN: (
        "2b27f89094fd7823a9c6ba08d1e4b1c2be1a87e4",
        "d6305fb675f7962c38763790063be25fbab4352e",
        ("c8020ff562166960c864e2dfc7be83bdee7824b7",),
    ),
    RECON: (
        "0b66fe0e32d59befc91051d7fea3d9f72fb9022a",
        "23f4d0b27726d2afadb0c294ebd759a60dc00cd6",
        (
            "107f06e08f56c2db36b443426f34d4ec0d9c05c5",
            "c8020ff562166960c864e2dfc7be83bdee7824b7",
        ),
    ),
}


def git_source(ref, path):
    return subprocess.check_output(["git", "show", ref + ":" + path], cwd=ROOT)


def blob_identity(data):
    return hashlib.sha1(b"blob " + str(len(data)).encode("ascii") + b"\0" + data).hexdigest()


def verify_successor(path, current, historical):
    initial_blob, final_blob, commits = CHAINS[path]
    assert blob_identity(historical) == initial_blob, "Original extraction blob mismatch"
    prior = historical
    for commit in commits:
        # A complete, exact first-parent transition for this file is required.
        subprocess.run(["git", "merge-base", "--is-ancestor", commit, SUCCESSOR],
                       cwd=ROOT, check=True)
        assert git_source(commit + "^", path) == prior, "Unaccounted predecessor source: " + path
        next_source = git_source(commit, path)
        assert next_source != prior, "Empty source transition: " + path
        prior = next_source
    assert blob_identity(prior) == final_blob, "Pinned successor blob mismatch"
    assert git_source(SUCCESSOR, path) == prior, "Unaccounted historical successor bytes"
    assert current == prior, "Unreviewed current source bytes: " + path
    advisory_line_budget(path, current, 900)
    if path == SCAN:
        assert_read_only_php("content-readiness-scanning", current)


# Preserve the original proof at its historical checkpoint. The subsequent
# behavior changes are not a byte-identical extraction of that checkpoint.
# The exact-source review registry, not a moving HEAD, supplies their evidence.
BROWSER_SPLIT = "0b58ca6c3e65a600ba6c961480011ece041d7333"
BROWSER_PATHS = tuple(str(Path(SOURCE).with_name(
    "trait-mad4b-scp-content-readiness-" + name + ".php")) for name, _ in TRAITS)

def verify_current_review(path, data, records):
    matches = [r for r in records if r.get("path") == path
               and r.get("source_blob_sha") == blob_identity(data)]
    assert len(matches) == 1, "Current exact-source review missing: " + path
    row = matches[0]
    assert row.get("status") == "reviewed_for_ci_only"
    assert row.get("production_authorized") is False and row.get("live_evidence_required") is True
    advisory_line_budget(path, data, 900)
    if path.endswith("scanning.php"):
        assert_read_only_php(path, data)

def verify_browser_successor(current):
    for ref in (SUCCESSOR, BROWSER_BASE, BROWSER_SPLIT):
        subprocess.run(["git", "merge-base", "--is-ancestor", ref, "HEAD"], cwd=ROOT, check=True)
    subprocess.run(["git", "merge-base", "--is-ancestor", SUCCESSOR, BROWSER_BASE], cwd=ROOT, check=True)
    assert git_source(BROWSER_SPLIT + "^", SOURCE) == git_source(BROWSER_BASE, SOURCE)
    coverage = json.loads((ROOT / "governance/production-readiness/capability-coverage.json").read_text())
    assert coverage.get("authorizing") is False and coverage.get("production_promotion_from_ci") is False
    records = coverage["reviewed_changes"]
    for path, data in current.items():
        assert data == git_source("HEAD", path), "Uncommitted readiness source: " + path
        verify_current_review(path, data, records)
        try:
            verify_current_review(path, data + b"\n# unreviewed", records)
        except AssertionError:
            pass
        else:
            raise AssertionError("Unreviewed current bytes accepted: " + path)
    # Prove the extraction against its immutable historical checkpoint.
    # Current behavior changes are independently pinned by the exact-source
    # review registry above; they are not part of the original extraction.
    bodies = []
    for path, (_, cls) in zip(BROWSER_PATHS, TRAITS):
        text = git_source(BROWSER_SPLIT, path).decode("utf-8")
        marker = "trait MAD4B_SCP_Content_Readiness_" + cls + "_Trait {\n"
        assert text.count(marker) == 1 and text.endswith("}\n")
        bodies.append(text.split(marker, 1)[1][:-2])
    facade = git_source(BROWSER_SPLIT, SOURCE).decode("utf-8")
    original = git_source(BROWSER_BASE, SOURCE).decode("utf-8")
    assert reconstruct(facade, bodies) == original, "Browser extraction changes reviewed method bytes"
    altered = bodies[:]
    altered[0] += "    // changed bytes\n"
    assert reconstruct(facade, altered) != original

def cost_fixture_php():
    # The original cost MU source uses match/union types and array_is_list.
    # The control-plane parity job remains PHP 7.4; run only the distinct
    # cost-source fixture with an installed compatible runtime. Never skip it.
    override = os.environ.get("MAD4B_TEST_COST_PHP_BIN")
    candidates = [override] if override else ["php", "php8.5", "php8.4", "php8.3", "php8.2", "php8.1"]
    for candidate in candidates:
        binary = shutil.which(candidate)
        if not binary:
            continue
        probe = subprocess.run([binary, "-r", "echo PHP_VERSION_ID;"], capture_output=True,
                               text=True, timeout=10, check=False)
        if probe.returncode == 0 and probe.stdout.isdecimal() and int(probe.stdout) >= 80100:
            return binary
    raise AssertionError("Original cost MU fixture requires an installed PHP >= 8.1 runtime")


def main() -> None:
    original = subprocess.check_output(["git", "show", BASE + ":" + SOURCE], cwd=ROOT, text=True)
    facade = (ROOT / SOURCE).read_text(encoding="utf-8")
    scan = (ROOT / SCAN).read_text(encoding="utf-8")
    recon = (ROOT / RECON).read_text(encoding="utf-8")
    historic = tuple(git_source(SPLIT, p) for p in (SOURCE, SCAN, RECON))
    hf, hs, hr = (data.decode("utf-8") for data in historic)
    verify(original, hf, hs, hr)
    for altered in (
        (hf.replace(NEW_REQUIRE, ""), hs, hr),
        (hf.replace(NEW_USE, ""), hs, hr),
        (hf, hs.replace("public static function rules(", "public static function unrelated(", 1), hr),
        (hf, hs, hr.replace("public static function reconcile(", "public static function disabled(", 1)),
    ):
        try:
            verify(original, *altered)
        except AssertionError:
            continue
        raise AssertionError("Source tampering accepted by Readiness trait parity")
    # Preserve the original pinned history and its negative tests independently.
    for path, historical in zip((SOURCE, SCAN, RECON), historic):
        current_path = ROOT / path
        assert current_path.is_file() and not current_path.is_symlink()
        current = git_source(SUCCESSOR, path)
        verify_successor(path, current, historical)
        try:
            verify_successor(path, current + b"\n", historical)
        except AssertionError:
            pass
        else:
            raise AssertionError("Current readiness source tampering accepted")
    current = {}
    for path in (SOURCE, SCAN, RECON) + BROWSER_PATHS:
        target = ROOT / path
        assert target.is_file() and not target.is_symlink()
        current[path] = target.read_bytes()
    verify_browser_successor(current)
    assert NEW_REQUIRE in facade and NEW_USE in facade
    # Exercise the exact existing isolated fixtures for all six source commits.
    fixtures = (
        "content-readiness/provider-scoped-reconciliation.php",
        "content-readiness/provider-closure-scope-contract.php",
        "content-readiness/dynamic-cost-link-contract.php",
        "content-readiness/export-review-url-runtime.php",
        "readiness-summary-severity-runtime.php",
    )
    fixture_root = ROOT / "wp-content/plugins/mad4b-site-control-plane/tests"
    for fixture in fixtures:
        target = fixture_root / fixture
        assert target.is_file() and not target.is_symlink()
        command = ["php", str(target)]
        if fixture == "content-readiness/dynamic-cost-link-contract.php":
            command[0] = cost_fixture_php()
            command.extend([str(fixture_root.parent), str(ROOT / "wp-content/mu-plugins")])
        subprocess.run(command, cwd=ROOT, check=True, timeout=90)
    print("CONTENT_READINESS_BYTE_PARITY: PASS historical extraction, reviewed current source, exact browser extraction, negative cases and 5 runtime fixtures")

if __name__ == "__main__":
    main()
