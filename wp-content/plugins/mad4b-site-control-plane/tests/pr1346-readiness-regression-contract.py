#!/usr/bin/env python3
"""Same-PR hermetic regression test for PR #1346 SCP plugin sync files."""
from pathlib import Path
import re, sys
ROOT = Path(__file__).resolve().parent.parent
def check(cond, msg):
    if not cond:
        print(f"FAIL: {msg}", file=sys.stderr); sys.exit(1)
main_php = (ROOT / "mad4b-site-control-plane.php").read_text(encoding="utf-8")
build_ver = (ROOT / "MAD4B-RUNTIME-BUILD.txt").read_text(encoding="utf-8").strip().split()[0].split("=", 1)[-1]
check(bool(re.search(r"Version:\s*" + re.escape(build_ver) + r"\b", main_php)), f"Expected SCP Version: {build_ver}")
abilities = (ROOT / "includes/class-mad4b-scp-abilities.php").read_text(encoding="utf-8")
check("class MAD4B_SCP_Abilities" in abilities, "Missing MAD4B_SCP_Abilities")
authority = (ROOT / "includes/class-mad4b-scp-context-authority.php").read_text(encoding="utf-8")
check("class MAD4B_SCP_Context_Authority" in authority and "eval(" not in authority, "Authority check failed")
admin_ui = (ROOT / "includes/class-mad4b-scp-context-admin-ui.php").read_text(encoding="utf-8")
check("class MAD4B_SCP_Context_Admin_UI" in admin_ui and "eval(" not in admin_ui, "Admin UI check failed")
print("PR1346_REGRESSION_PASS")
