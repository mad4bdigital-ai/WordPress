#!/usr/bin/env python3
"""Non-authorizing exact-source regression for PR1097 readiness gap closure.

Verifies actual Git blobs, source-specific fail-closed invariants and executes
existing original source tests. Mutation checks ensure required invariants are
not satisfied by merely loading a file. No site writes, grants or approvals.
"""
import json
import subprocess
from pathlib import Path

ROOT = Path(__file__).resolve().parents[1]
SOURCE = "wp-content/plugins/mad4b-site-control-plane/includes/"
CASES = {
    "class-mad4b-scp-catalog-table-backend.php":
        ("catalog_table_head_cas_conflict", "FOR UPDATE", "fencing_token"),
    "class-mad4b-scp-content-experience-runtime.php":
        ("class MAD4B_SCP_Content_Experience_Runtime", "public static function"),
    "class-mad4b-scp-dynamic-recovery.php":
        ("review_exact_meta_row", "plan_cross_storage_review", "hash_equals"),
    "class-mad4b-scp-production-unchanged-attestation.php":
        ("evaluate_receipt", "trusted_external_finalizer_context", "hash_equals"),
    "class-mad4b-scp-provider-closure-matrix.php":
        ("class MAD4B_SCP_Provider_Closure_Matrix", "public static function"),
    "class-mad4b-scp-runtime-evidence-collectors.php":
        ("class MAD4B_SCP_Runtime_Evidence_Collectors", "public static function"),
    "class-mad4b-scp-runtime-policy-conformance.php":
        ("class MAD4B_SCP_Runtime_Policy_Conformance", "public static function"),
    "class-mad4b-scp-standalone-build-control.php":
        ("class MAD4B_SCP_Standalone_Build_Control", "public static function"),
    "class-mad4b-scp-unified-agent-connection.php":
        ("class MAD4B_SCP_Unified_Agent_Connection", "public static function"),
    "class-mad4b-scp-wp-native-build.php":
        ("class MAD4B_SCP_WP_Native_Build", "public static function"),
    "trait-mad4b-scp-content-readiness-reconciliation.php":
        ("function scheduled_window(", "function run_scheduled(", "hash_equals", "mad4b-locale-experience"),
    "trait-mad4b-scp-content-readiness-scanning.php":
        ("function discover(", "function validate_external_rows(", "read_only", "browser_discover()", "translation_readiness"),
}
TESTS = (
    "wp-content/plugins/mad4b-site-control-plane/tests/catalog-table-backend-contract.py",
    "wp-content/plugins/mad4b-site-control-plane/tests/content-experience-media-validation-runtime.php",
    "wp-content/plugins/mad4b-site-control-plane/tests/provider-closure-matrix-contract.py",
    "wp-content/plugins/mad4b-site-control-plane/tests/g1-runtime-evidence-contract.py",
    "wp-content/plugins/mad4b-site-control-plane/tests/unified-agent-connection-contract.py",
    "wp-content/plugins/mad4b-site-control-plane/tests/unified-agent-connection-runtime.php",
    "wp-content/plugins/mad4b-site-control-plane/tests/wp-native-build-runtime.php",
    "wp-content/plugins/mad4b-site-control-plane/tests/wp-native-build-dispatch-admission-runtime.php",
)
def check_markers(source, markers):
    return all(marker in source for marker in markers)

def main():
    coverage = json.loads((ROOT / "governance/production-readiness/capability-coverage.json").read_text())
    assert coverage["authorizing"] is False
    assert coverage["production_promotion_from_ci"] is False
    reviews = coverage["reviewed_changes"]
    for filename, markers in CASES.items():
        path = SOURCE + filename
        content = (ROOT / path).read_text()
        blob = subprocess.check_output(["git", "hash-object", path], cwd=ROOT, text=True).strip()
        records = [r for r in reviews if r["path"] == path and r["source_blob_sha"] == blob]
        assert len(records) == 1, (path, "current blob review missing")
        row = records[0]
        assert row["status"] == "reviewed_for_ci_only"
        assert row["production_authorized"] is False and row["live_evidence_required"] is True
        assert "tests/pr1097_readiness_source_regressions.py" in row["regression_tests"]
        assert check_markers(content, markers), (path, "source invariant missing")
        for marker in markers:
            assert not check_markers(content.replace(marker, ""), markers), (
                path, "negative mutation not detected", marker)
        lint = subprocess.run(["php", "-l", path], cwd=ROOT, capture_output=True, text=True, timeout=20)
        assert lint.returncode == 0, (path, lint.stdout, lint.stderr)
        print("PASS exact reviewed source and negative invariants", filename)
    for path in TESTS:
        runner = "php" if path.endswith(".php") else "python3"
        result = subprocess.run([runner, path], cwd=ROOT, capture_output=True, text=True, timeout=90)
        assert result.returncode == 0, (path, result.returncode, result.stdout[-700:], result.stderr[-700:])
        assert "PASS" in result.stdout, (path, "original regression did not pass")
        print("PASS original regression", path)
    print("PR1097_READINESS_SOURCE_REGRESSIONS: PASS 12 exact-source reviews, 8 original suites")

if __name__ == "__main__":
    main()
