#!/usr/bin/env python3
"""Same-PR trusted Python regression contract test for PR #1347.

Non-authorizing CI-only verification; does not certify live runtime or grant Production.
"""
from pathlib import Path
import sys

ROOT = Path(__file__).resolve().parent.parent


def check(cond: bool, msg: str) -> None:
    if not cond:
        print(f"FAIL: {msg}", file=sys.stderr)
        sys.exit(1)


for rel in (
    "includes/class-mad4b-scp-ability-categories.php",
    "includes/class-mad4b-scp-activation-policy-audit.php",
    "includes/class-mad4b-scp-site-promotion-admin.php",
    "includes/class-mad4b-scp-site-promotion-controller.php",
    "includes/class-mad4b-scp-site-promotion-provenance.php",
    "includes/class-mad4b-scp-site-promotion-registry.php",
    "includes/class-mad4b-scp-site-promotion-rewrite.php",
    "includes/class-mad4b-scp-site-promotion-smoke.php",
    "includes/class-mad4b-scp-site-promotion-snapshot.php",
):
    fp = ROOT / rel
    check(fp.is_file(), f"Missing file: {rel}")
    text = fp.read_text(encoding="utf-8")
    check("eval(" not in text, f"Unsafe eval( in {rel}")

audit = (ROOT / "includes/class-mad4b-scp-activation-policy-audit.php").read_text(encoding="utf-8")
check("'production_policy'          => 'deny'" in audit or "'production_policy'           => 'deny'" in audit, "Missing fail-closed production_policy deny")
check("owner_attestation_required" in audit, "Missing owner_attestation_required gate")
check("audit_channel_mode_conflicts" in audit, "Missing channel mode conflict audit")
check("audit_nested_tabs_visibility_gaps" in audit, "Missing nested-tabs visibility audit")

admin = (ROOT / "includes/class-mad4b-scp-site-promotion-admin.php").read_text(encoding="utf-8")
check("https://..." not in admin, "Literal https://... placeholder found in admin UI")

print("PR1347_REGRESSION_PASS")
