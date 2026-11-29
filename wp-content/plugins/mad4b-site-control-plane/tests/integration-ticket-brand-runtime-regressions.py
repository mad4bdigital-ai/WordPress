#!/usr/bin/env python3
"""Run exact isolated PHP regression fixtures for CI readiness evidence.

No WordPress bootstrap, network request, subprocess shell, release mutation or
external site authorization is performed. Nonzero results fail closed.
"""
from pathlib import Path
import shutil
import subprocess
import sys

TESTS = (
    "ai-approval-target-context-contract.php",
    "content-job-dependency-recovery-contract.php",
    "context-semantic-source-approval-runtime.php",
    "content-bundle-semantic-contract-runtime.php",
    "approval-decision-runtime.php",
    "context-preflight-runtime.php",
    "reconnect-hardening-runtime.php",
    "runtime-restart-grace-readonly-runtime.php",
    "guided-runtime-convergence-runtime.php",
    "skill-context-preflight-runtime.php",
    "wpcli-passive-gate-contract.php",
    "local-client-vps-port-runtime.php",
    "local-client-credential-lifecycle-runtime.php",
)
ROOT = Path(__file__).resolve().parent
# Bind the runtime fixture lane to the actual registered read and job abilities.
registration = (ROOT.parent / 'includes/trait-mad4b-scp-abilities-registration.php').read_text()
grants = (ROOT.parent / 'includes/class-mad4b-scp-staging-write-grant-reconciliation.php').read_text()
if "'mad4b/content-get-post'" not in registration or "'mad4b/content-job-create'" not in grants:
    raise SystemExit('FAIL: registered content read/job ability missing from source')
# Verify deferred report access checks on the exact current PHP source.
deferred = (ROOT.parent / 'includes/class-mad4b-scp-deferred-admin-reports.php').read_text()
for required in ("current_user_can( 'manage_options' )", "check_ajax_referer( 'mad4b_admin_report', 'nonce', false )", "'POST' !== ( $_SERVER['REQUEST_METHOD'] ?? '' )", "wp_send_json_success( self::measure( $key ) )"):
    if required not in deferred:
        raise SystemExit('FAIL: deferred admin report access or dispatch guard missing: ' + required)
client = (ROOT.parent / 'assets/deferred-admin-reports.js').read_text()
for required in ("if (busy) return;", "credentials: 'same-origin'", "method: 'POST'", "nonce: root.dataset.nonce", "controller.abort()", "parsed.querySelectorAll('script')"):
    if required not in client:
        raise SystemExit('FAIL: deferred admin report client serialization or response guard missing: ' + required)
php = shutil.which("php")
if not php:
    raise SystemExit("FAIL: trusted PHP executable unavailable")
for name in TESTS:
    fixture = ROOT / name
    if not fixture.is_file() or fixture.resolve().parent != ROOT:
        raise SystemExit("FAIL: missing or unsafe PHP fixture " + name)
    try:
        result = subprocess.run(
            [php, str(fixture)], cwd=ROOT.parent,
            capture_output=True, text=True, timeout=35, check=False
        )
    except (subprocess.TimeoutExpired, OSError) as exc:
        raise SystemExit("FAIL: " + name + ": " + str(exc))
    if result.returncode != 0:
        raise SystemExit(
            "FAIL: " + name + " exit=" + str(result.returncode)
            + "\n" + (result.stdout + result.stderr)[-3000:]
        )
    print("PASS:", name)
print("INTEGRATED_TICKET_BRAND_RUNTIME_REGRESSIONS: PASS")
