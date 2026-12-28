#!/usr/bin/env python3
"""Same-PR hermetic regression test for PR #1352 SCP 0.4.215/0.4.216 additions."""
from pathlib import Path
import re
import sys

ROOT = Path(__file__).resolve().parent.parent


def check(cond, msg):
    if not cond:
        print(f"FAIL: {msg}", file=sys.stderr)
        sys.exit(1)


main_php = (ROOT / "mad4b-site-control-plane.php").read_text(encoding="utf-8")
m = re.search(r"(?mi)^\s*\*\s*Version:\s*([0-9]+\.[0-9]+\.[0-9]+)", main_php)
check(bool(m), "Missing SCP Version header")
ver = m.group(1)
check(f"define( 'MAD4B_SCP_VERSION', '{ver}' );" in main_php, "MAD4B_SCP_VERSION mismatch")
check(f"release={ver}" in (ROOT / "MAD4B-RUNTIME-BUILD.txt").read_text(encoding="utf-8"), "MAD4B-RUNTIME-BUILD.txt mismatch")
check(f"Current plugin version: **{ver}**." in (ROOT / "README.md").read_text(encoding="utf-8"), "README.md version mismatch")

audit_php = (ROOT / "includes/class-mad4b-scp-perf-parity-audit.php").read_text(encoding="utf-8")
check("class MAD4B_SCP_Perf_Parity_Audit" in audit_php, "Missing MAD4B_SCP_Perf_Parity_Audit")
check("'mad4b/perf-parity-audit'" in audit_php, "Missing ability mad4b/perf-parity-audit")
check("register_rest_route(" in audit_php, "Missing REST registration in perf parity audit")
check("eval(" not in audit_php and "__return_true" not in audit_php, "Unsafe pattern in perf parity audit")

planner_php = (ROOT / "includes/class-mad4b-scp-site-optimization-planner.php").read_text(encoding="utf-8")
check("class MAD4B_SCP_Site_Optimization_Planner" in planner_php, "Missing MAD4B_SCP_Site_Optimization_Planner")
check("'mad4b/site-optimization-plan'" in planner_php, "Missing ability mad4b/site-optimization-plan")
check("'mad4b/site-optimization-apply'" in planner_php, "Missing ability mad4b/site-optimization-apply")
check("eval(" not in planner_php and "__return_true" not in planner_php, "Unsafe pattern in optimization planner")

policies_php = (ROOT / "includes/class-mad4b-scp-site-policy-operations.php").read_text(encoding="utf-8")
check("class MAD4B_SCP_Site_Policy_Operations" in policies_php, "Missing MAD4B_SCP_Site_Policy_Operations")
check("eval(" not in policies_php, "Unsafe eval() in site policy operations")

print(f"PR1352_REGRESSION_PASS ({ver})")
