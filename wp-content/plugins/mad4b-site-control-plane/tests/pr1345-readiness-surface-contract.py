#!/usr/bin/env python3
"""Hermetic contract test for PR #1345 readiness surface files and context REST routes.

Non-authorizing CI-only verification; does not certify live runtime or grant Production.
"""
from pathlib import Path
import re
import sys

PLUGIN_ROOT = Path(__file__).resolve().parent.parent


def check(cond: bool, msg: str) -> None:
    if not cond:
        print(f"FAIL: {msg}", file=sys.stderr)
        sys.exit(1)


# 1. CSS assets: non-empty, balanced braces, no embedded HTML/script tags.
for rel in ("assets/admin-workspace.css", "assets/operational-remediation-ui.css"):
    p = PLUGIN_ROOT / rel
    check(p.is_file(), f"Missing CSS file: {rel}")
    css = p.read_text(encoding="utf-8")
    check(len(css.strip()) > 100, f"CSS file unexpectedly small: {rel}")
    stripped = re.sub(r"/\*.*?\*/", "", css, flags=re.S)
    check(stripped.count("{") == stripped.count("}"), f"Unbalanced braces in {rel}")
    check(not re.search(r"<\s*(?:script|/style)\b", stripped, flags=re.I), f"Unsafe HTML tag inside {rel}")

# 2. PHP classes: class declaration present, no unsafe __return_true permission_callback or eval(.
php_classes = {
    "includes/adapters/class-mad4b-scp-context-adapter.php": "MAD4B_SCP_Context_Adapter",
    "includes/class-mad4b-scp-admin-experience.php": "MAD4B_SCP_Admin_Experience",
    "includes/class-mad4b-scp-browser-acceptance-admin-ui.php": "MAD4B_SCP_Browser_Acceptance_Admin_UI",
    "includes/class-mad4b-scp-context-admin-ui.php": "MAD4B_SCP_Context_Admin_UI",
    "includes/class-mad4b-scp-context-authority.php": "MAD4B_SCP_Context_Authority",
    "includes/class-mad4b-scp-elementor-runtime-trace.php": "MAD4B_SCP_Elementor_Runtime_Trace",
    "includes/class-mad4b-scp-native-render-binding.php": "MAD4B_SCP_Native_Render_Binding",
    "includes/class-mad4b-scp-provider-opt-in.php": "MAD4B_SCP_Provider_Opt_In",
    "includes/class-mad4b-scp-site-profile-admin.php": "MAD4B_SCP_Site_Profile_Admin",
}
for rel, expected_class in php_classes.items():
    p = PLUGIN_ROOT / rel
    check(p.is_file(), f"Missing PHP file: {rel}")
    src = p.read_text(encoding="utf-8")
    check(
        bool(re.search(rf"^\s*(?:final\s+|abstract\s+)?class\s+{re.escape(expected_class)}\b", src, flags=re.M)),
        f"Missing class {expected_class} in {rel}",
    )
    check(
        not re.search(r"""permission_callback["']?\s*=>\s*["']__return_true["']""", src),
        f"Unsafe __return_true permission_callback in {rel}",
    )
    check(not re.search(r"\beval\s*\(", src, flags=re.I), f"Unsafe eval() call in {rel}")

# 3. Context authority REST routes.
auth_src = (PLUGIN_ROOT / "includes/class-mad4b-scp-context-authority.php").read_text(encoding="utf-8")
for route in (
    "/context/foreign-recycle/apply",
    "/context/foreign-recycle/plan",
    "/context/foreign-recycle/status",
    "/context/profile",
    "/context/review-policy",
    "/context/review-queue",
    "/context/sources",
    "/context/sources/policy",
    "/context/sources/remove",
    "/context/status",
):
    check(f"'{route}'" in auth_src, f"Missing REST route {route} in context authority")

# 4. Main plugin bootstrap headers.
main_src = (PLUGIN_ROOT / "mad4b-site-control-plane.php").read_text(encoding="utf-8")
check("Plugin Name:" in main_src, "Missing Plugin Name header")
check(bool(re.search(r"^\s*\*\s*Version:\s*\d+\.\d+\.\d+", main_src, flags=re.M)), "Missing semantic Version header")

print("PASS: pr1345-readiness-surface-contract (2 CSS, 9 PHP classes, 10 context REST routes, plugin bootstrap)")
