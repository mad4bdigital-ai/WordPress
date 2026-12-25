#!/usr/bin/env python3
"""CI guard: ensure key mad4b-commerce policy & sheet-sync options are registered
in mad4b-site-control-plane (MCP Control Plane) so updates never drift silently."""

from pathlib import Path
import sys

ROOT = Path(__file__).resolve().parent.parent
SCP_POLICY = ROOT / "wp-content/plugins/mad4b-site-control-plane/includes/class-mad4b-scp-site-policy-operations.php"

REQUIRED_SCP_OPTIONS = {
    "mad4b_cost_source_registry_v1": "Cost Source Registry",
    "mad4b_sheet_sync_config_v1": "Dynamic CPT & Sheet Sync Registry",
    "mad4b_dynamic_dimension_markup_v1": "Dynamic Dimensions Markup Policy",
    "mad4b_tour_cost_composition_v1": "Tour Cost Composition & Charm Pricing",
}


def main() -> int:
    if not SCP_POLICY.exists():
        print(f"ERROR: Missing SCP policy map: {SCP_POLICY}")
        return 1
    text = SCP_POLICY.read_text(encoding="utf-8")
    missing = [
        f"{opt} ({label})"
        for opt, label in REQUIRED_SCP_OPTIONS.items()
        if f"'{opt}'" not in text and f'"{opt}"' not in text
    ]
    if missing:
        print("ERROR: MCP Control Plane missing registered policy options:")
        for item in missing:
            print(f"  - {item}")
        return 1

    print(
        f"MCP_SKILLS_COVERAGE: PASS | RequiredOptions={len(REQUIRED_SCP_OPTIONS)} Missing=0"
    )
    return 0


if __name__ == "__main__":
    raise SystemExit(main())
