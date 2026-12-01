#!/usr/bin/env python3
"""Automatically validate candidate contracts against independent runtime observations.

Runtime verification can pass autonomously; deployment authorization is separate.
"""
import argparse
import json
import pathlib
import sys

FIELDS = ("abilities", "rest_routes")


def validate(candidate, observed, packages, combined=None):
    failures = []
    rows = candidate.get("plugins", [])
    runtime = observed.get("plugins", {})
    downloaded = {p["slug"]: p for p in packages.get("packages", [])}
    if not rows or len(rows) != len(downloaded) or set(runtime) != set(downloaded):
        failures.append("inventory_mismatch")
    if combined is not None:
        all_abilities = set(combined.get("abilities", []))
        all_routes = set(combined.get("rest_routes", []))
        for row in rows:
            slug = row.get("slug", "")
            for field, present in (("abilities", all_abilities), ("rest_routes", all_routes)):
                missing = set(row.get("probes", {}).get(field, [])) - present
                if missing:
                    failures.append(f"combined_runtime_missing:{slug}:{field}:{len(missing)}")
    seen = set()
    for row in rows:
        slug = row.get("slug")
        if slug in seen:
            failures.append(f"duplicate:{slug}")
        seen.add(slug)
        package = downloaded.get(slug)
        if not package:
            failures.append(f"unknown_plugin:{slug}")
            continue
        if row.get("version") != package.get("version") or row.get("package_sha256") != package.get("sha256"):
            failures.append(f"package_identity_mismatch:{slug}")
        actual = runtime.get(slug, {})
        for field in FIELDS:
            expected = row.get("probes", {}).get(field, [])
            found = actual.get(field, [])
            if not isinstance(expected, list) or not expected or len(expected) != len(set(expected)):
                if not isinstance(expected, list) or not expected:
                    # Empty field is allowed when the other capability family is populated.
                    if not isinstance(expected, list):
                        failures.append(f"invalid_contract:{slug}:{field}")
                else:
                    failures.append(f"duplicate_contract:{slug}:{field}")
            if set(expected) != set(found):
                failures.append(f"capability_drift:{slug}:{field}")
        if not any(row.get("probes", {}).get(field) for field in FIELDS):
            failures.append(f"empty_contract:{slug}")
    return {"schema_version": 1, "runtime_verified": not failures,
            "approved_for_deployment": False, "failures": sorted(set(failures))}


def main():
    p = argparse.ArgumentParser()
    for name in ("candidate", "observed", "packages", "output"):
        p.add_argument("--" + name, type=pathlib.Path, required=True)
    p.add_argument("--combined", type=pathlib.Path, required=True)
    a = p.parse_args()
    try:
        result = validate(json.loads(a.candidate.read_text()), json.loads(a.observed.read_text()),
                          json.loads(a.packages.read_text()), json.loads(a.combined.read_text()))
    except (OSError, ValueError, TypeError, KeyError) as exc:
        result = {"schema_version": 1, "runtime_verified": False,
                  "approved_for_deployment": False, "failures": ["invalid_input:" + str(exc)]}
    a.output.write_text(json.dumps(result, indent=2) + "\n")
    print(json.dumps(result))
    return 0 if result["runtime_verified"] else 1


if __name__ == "__main__":
    sys.exit(main())
