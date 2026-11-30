#!/usr/bin/env python3
"""CI-only source and executable WP-CLI command ownership regression."""
from pathlib import Path
import shutil
import subprocess

root = Path(__file__).resolve().parent
source = (root.parent / "includes/class-mad4b-scp-cli-readiness.php").read_text()
for required in (
    "MAD4B_SCP_CLI_Execution_Context::resolve(",
    "content_readiness.scheduled_scan",
    "hash_equals($plan['plan_sha256'],$expected)",
    "hash_equals(self::CONFIRM,$confirmed)",
    "MAD4B_SCP_Content_Readiness_Alerts::run_scheduled",
    "Append-only intent audit failed",
):
    if required not in source:
        raise SystemExit("FAIL: scheduled readiness source invariant absent: " + required)
php = shutil.which("php")
if not php:
    raise SystemExit("FAIL: PHP CLI required")
result = subprocess.run(
    [php, str(root / "wp-cli-readonly-contract.php")],
    cwd=root.parent, capture_output=True, text=True, timeout=40, check=False,
)
if result.returncode:
    raise SystemExit("FAIL: WP-CLI ownership contract\n" + (result.stdout + result.stderr)[-2500:])
print("CLI_READINESS_SOURCE_REGRESSION: PASS")
