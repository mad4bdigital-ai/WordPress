#!/usr/bin/env python3
"""CI guard: ensure mad4b-commerce pricing & sheet-sync capabilities are covered
across MCP Control Plane options, REST routes, WP-CLI commands, Admin hooks, and Cron."""

from pathlib import Path
import sys

ROOT = Path(__file__).resolve().parent.parent
SCP_POLICY = ROOT / "wp-content/plugins/mad4b-site-control-plane/includes/class-mad4b-scp-site-policy-operations.php"
COMMERCE_DIR = ROOT / "wp-content/plugins/mad4b-commerce/modules/commerce"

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

    if errors:
        print("MCP_SKILLS_COVERAGE: FAIL")
        for err in errors:
            print(f"  - {err}")
        return 1

    print(
        f"MCP_SKILLS_COVERAGE: PASS | SCPOptions={len(REQUIRED_SCP_OPTIONS)} SurfaceChecks={len(REQUIRED_SURFACE_CHECKS)} Missing=0"
    )
    return 0


if __name__ == "__main__":
    raise SystemExit(main())
