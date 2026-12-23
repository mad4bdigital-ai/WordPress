#!/usr/bin/env python3
"""Static CI gate: verify Admin/CLI/REST/Abilities surface parity & permission_callback guards."""
from pathlib import Path
import re
import sys

ROOT = Path(__file__).resolve().parents[1]

PARITY_TARGETS = [
    (
        "wp-content/plugins/mad4b-commerce/modules/commerce/mad4b-tour-pricing-control-v1.php",
        ["add_submenu_page", "WP_CLI::add_command", "register_rest_route", "wp_register_ability"],
    ),
    (
        "wp-content/plugins/mad4b-commerce/modules/commerce/native-package-commercial/mad4b-cost-source-registry-v1.php",
        ["add_submenu_page", "WP_CLI::add_command", "register_rest_route", "wp_register_ability"],
    ),
    (
        "wp-content/plugins/mad4b-commerce/modules/commerce/native-package-commercial/mad4b-tour-pricing-breakdown-v1.php",
        ["add_submenu_page", "WP_CLI::add_command", "register_rest_route", "wp_register_ability"],
    ),
]

OPTIONAL_TARGETS = [
    ("wp-content/plugins/mad4b-commerce/modules/commerce/mad4b-property-cost-sheet-sync-v1.php", ["add_submenu_page", "WP_CLI::add_command", "register_rest_route", "wp_register_ability"]),
    ("wp-content/plugins/mad4b-commerce/modules/commerce/mad4b-tour-cost-sheet-sync-v1.php", ["add_submenu_page", "WP_CLI::add_command", "register_rest_route", "wp_register_ability"]),
]

def audit(root: Path = ROOT) -> list[str]:
    errors: list[str] = []
    for rel, markers in PARITY_TARGETS:
        p = root / rel
        if not p.is_file():
            errors.append(f"MISSING_TARGET: {rel}")
            continue
        txt = p.read_text(encoding="utf-8", errors="replace")
        for m in markers:
            if m not in txt:
                errors.append(f"MISSING_SURFACE({m}): {rel}")
        # Check every register_rest_route block has a permission_callback nearby
        for match in re.finditer(r"register_rest_route\s*\(", txt):
            window = txt[match.start(): match.start() + 500]
            if "permission_callback" not in window:
                line = txt.count("\n", 0, match.start()) + 1
                errors.append(f"REST_MISSING_PERMISSION_CALLBACK: {rel}:{line}")
    for rel, markers in OPTIONAL_TARGETS:
        p = root / rel
        if not p.is_file():
            continue
        txt = p.read_text(encoding="utf-8", errors="replace")
        for m in markers:
            if m not in txt:
                errors.append(f"MISSING_SURFACE({m}): {rel}")
    return errors

def main() -> int:
    errs = audit()
    if errs:
        for e in errs:
            print(f"FAIL: {e}")
        return 1
    print("PASS: pricing surface parity audit (Admin + WP-CLI + REST + Abilities + permission_callback)")
    return 0

if __name__ == "__main__":
    sys.exit(main())
