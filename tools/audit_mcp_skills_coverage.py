#!/usr/bin/env python3
"""CI guard: ensure mad4b-commerce pricing & sheet-sync capabilities are registered
in MCP Control Plane and scan REST, WP-CLI, Abilities, Admin, and Cron surfaces
across ALL repository plugin packages (wp-content/plugins/**)."""

from pathlib import Path
import re

ROOT = Path(__file__).resolve().parent.parent
PLUGINS_DIR = ROOT / "wp-content/plugins"
SCP_POLICY = PLUGINS_DIR / "mad4b-site-control-plane/includes/class-mad4b-scp-site-policy-operations.php"
COMMERCE_DIR = PLUGINS_DIR / "mad4b-commerce/modules/commerce"

REQUIRED_SCP_OPTIONS = {
    "mad4b_cost_source_registry_v1": "Cost Source Registry",
    "mad4b_sheet_sync_config_v1": "Dynamic CPT & Sheet Sync Registry",
    "mad4b_dynamic_dimension_markup_v1": "Dynamic Dimensions Markup Policy",
    "mad4b_tour_cost_composition_v1": "Tour Cost Composition & Charm Pricing",
}

REQUIRED_SURFACE_CHECKS = [
    ("REST", "mad4b-dynamic-cpt-sheet-sync-v1.php", "/dynamic-cpt-sync/status"),
    ("REST", "mad4b-dynamic-cpt-sheet-sync-v1.php", "/dynamic-cpt-sync/apply"),
    ("WP-CLI", "mad4b-dynamic-cpt-sheet-sync-v1.php", "mad4b dynamic-cpt-sync"),
    ("ADMIN", "mad4b-dynamic-cpt-sheet-sync-v1.php", "admin_post_mad4b_dynamic_cpt_sync_now"),
    ("CRON", "mad4b-dynamic-cpt-sheet-sync-v1.php", "mad4b_dynamic_cpt_sheet_sync_cron"),
    ("REST", "mad4b-tour-cost-sheet-sync-v1.php", "/tour-cost-sync/status"),
    ("CRON", "mad4b-tour-cost-sheet-sync-v1.php", "mad4b_tour_cost_sheet_sync_cron"),
    ("REST", "mad4b-property-cost-sheet-sync-v1.php", "/property-cost-sync/status"),
    ("CRON", "mad4b-property-cost-sheet-sync-v1.php", "mad4b_property_cost_sheet_sync_cron"),
    ("ADMIN", "mad4b-tour-pricing-control-v1.php", "mad4b_sheet_sync_config_v1"),
]

RE_REST = re.compile(r"register_rest_route\s*\(")
RE_CLI = re.compile(r"WP_CLI::add_command\s*\(")
RE_ABILITY = re.compile(r"wp_register_ability\s*\(")
RE_ADMIN = re.compile(r"add_action\s*\(\s*['\"]admin_(?:menu|post_)")
RE_CRON = re.compile(r"wp_schedule_event\s*\(")


def scan_all_plugins() -> dict:
    totals = {"plugins": 0, "rest": 0, "cli": 0, "abilities": 0, "admin": 0, "cron": 0}
    if not PLUGINS_DIR.exists():
        return totals
    for pdir in sorted(p for p in PLUGINS_DIR.iterdir() if p.is_dir()):
        totals["plugins"] += 1
        for php_file in pdir.rglob("*.php"):
            if "vendor" in php_file.parts or "tests" in php_file.parts:
                continue
            try:
                txt = php_file.read_text(encoding="utf-8", errors="ignore")
            except OSError:
                continue
            totals["rest"] += len(RE_REST.findall(txt))
            totals["cli"] += len(RE_CLI.findall(txt))
            totals["abilities"] += len(RE_ABILITY.findall(txt))
            totals["admin"] += len(RE_ADMIN.findall(txt))
            totals["cron"] += len(RE_CRON.findall(txt))
    return totals


def main() -> int:
    errors = []

    if not SCP_POLICY.exists():
        errors.append(f"Missing SCP policy map: {SCP_POLICY}")
    else:
        scp_text = SCP_POLICY.read_text(encoding="utf-8")
        for opt, label in REQUIRED_SCP_OPTIONS.items():
            if f"'{opt}'" not in scp_text and f'"{opt}"' not in scp_text:
                errors.append(f"SCP missing option: {opt} ({label})")

    for surface, rel_file, needle in REQUIRED_SURFACE_CHECKS:
        fp = COMMERCE_DIR / rel_file
        if not fp.exists():
            errors.append(f"[{surface}] Missing file: {rel_file}")
            continue
        txt = fp.read_text(encoding="utf-8")
        if needle not in txt:
            errors.append(f"[{surface}] Missing '{needle}' in {rel_file}")

    totals = scan_all_plugins()

    if errors:
        print("MCP_SKILLS_COVERAGE: FAIL")
        for err in errors:
            print(f"  - {err}")
        return 1

    print(
        "MCP_SKILLS_COVERAGE: PASS | "
        f"SCPOptions={len(REQUIRED_SCP_OPTIONS)} SurfaceChecks={len(REQUIRED_SURFACE_CHECKS)} Missing=0 | "
        f"RepoPlugins={totals['plugins']} REST={totals['rest']} CLI={totals['cli']} "
        f"Abilities={totals['abilities']} Admin={totals['admin']} Cron={totals['cron']}"
    )
    return 0


if __name__ == "__main__":
    raise SystemExit(main())
