#!/usr/bin/env python3
"""Compare discovered WordPress runtime capabilities against an approved baseline."""
import argparse
import json
import pathlib
import sys


def compare(plan, discovered):
    failures = []
    observed = discovered.get("plugins", {})
    for item in plan["plugins"]:
        slug = item["slug"]
        actual = observed.get(slug, {})
        if not item.get("probes_configured"):
            failures.append(f"{slug}:no_approved_probes")
        for field in ("abilities", "rest_routes"):
            expected = set(item.get(field, []))
            found = set(actual.get(field, []))
            for missing in sorted(expected - found):
                failures.append(f"{slug}:missing_{field}:{missing}")
    return {"eligible": not failures, "failures": failures, "discovered": observed}


def main():
    p = argparse.ArgumentParser()
    p.add_argument("--plan", type=pathlib.Path, required=True)
    p.add_argument("--discovered", type=pathlib.Path, required=True)
    p.add_argument("--report", type=pathlib.Path, required=True)
    a = p.parse_args()
    try:
        result = compare(json.loads(a.plan.read_text()), json.loads(a.discovered.read_text()))
    except (OSError, ValueError, TypeError, KeyError) as exc:
        result = {"eligible": False, "failures": ["invalid_input:" + str(exc)]}
    a.report.parent.mkdir(parents=True, exist_ok=True)
    a.report.write_text(json.dumps(result, indent=2) + "\n")
    print(json.dumps(result))
    return 0 if result["eligible"] else 1


if __name__ == "__main__":
    sys.exit(main())
