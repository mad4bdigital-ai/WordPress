#!/usr/bin/env python3
"""Generalized read-only contract validation for discovered abilities.

Supports metadata ownership from MAD4B adapter contracts and vendor runtime
snapshots. Unattributed capabilities are retained, never silently assigned.
"""
import argparse
import json
import pathlib
import sys


def audit(contracts, discovered):
    failures = []
    ownership = {}
    for adapter in contracts.get("adapters", []):
        owner = adapter["id"]
        for name in adapter.get("ability_names", []):
            if name in ownership:
                failures.append(f"duplicate_declared_ability:{name}")
            ownership[name] = owner
    actual = discovered.get("abilities", {})
    if not isinstance(actual, dict):
        raise ValueError("abilities must be a metadata dictionary")
    for name, owner in ownership.items():
        if name not in actual:
            failures.append(f"missing_registration:{owner}:{name}")
            continue
        meta = actual[name]
        if not isinstance(meta, dict):
            failures.append(f"invalid_metadata:{name}")
            continue
        category = meta.get("category")
        expected_category = "mad4b-" + owner
        if category != expected_category:
            failures.append(f"category_mismatch:{name}")
        adapter = next((item for item in contracts.get("adapters", []) if item["id"] == owner), {})
        surfaces = adapter.get("ability_names", {})
        if isinstance(surfaces, dict):
            expected_surface = next((surface for surface, names in surfaces.items() if name in names), None)
            if expected_surface is not None and meta.get("surface") != expected_surface:
                failures.append(f"surface_mismatch:{name}")
        reversibles = adapter.get("reversible_contracts", {})
        expected_rollback = reversibles.get(name, "")
        if meta.get("reversible_contract", "") != expected_rollback:
            failures.append(f"rollback_metadata_mismatch:{name}")
    for name, meta in actual.items():
        if not isinstance(meta, dict):
            continue
        category = meta.get("category", "")
        if isinstance(category, str) and category.startswith("mad4b-") and name not in ownership:
            failures.append(f"unlisted_registered_ability:{name}")
    return {"schema_version": 1, "passed": not failures,
            "failures": sorted(failures), "declared": len(ownership),
            "observed": len(actual)}


def main():
    p = argparse.ArgumentParser()
    p.add_argument("--contracts", type=pathlib.Path, required=True)
    p.add_argument("--discovered", type=pathlib.Path, required=True)
    p.add_argument("--output", type=pathlib.Path, required=True)
    a = p.parse_args()
    try:
        result = audit(json.loads(a.contracts.read_text()), json.loads(a.discovered.read_text()))
    except (OSError, ValueError, KeyError, TypeError) as exc:
        result = {"schema_version": 1, "passed": False, "failures": ["invalid_input:" + str(exc)]}
    a.output.parent.mkdir(parents=True, exist_ok=True)
    a.output.write_text(json.dumps(result, indent=2) + "\n")
    print(json.dumps(result))
    return 0 if result["passed"] else 1


if __name__ == "__main__":
    sys.exit(main())
