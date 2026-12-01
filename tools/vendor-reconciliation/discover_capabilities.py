#!/usr/bin/env python3
"""Attribute runtime capabilities to plugins using differential discovery.

Input snapshots: base (WordPress only) and each plugin activated in isolation.
No slug/namespace heuristics. No automatic approval of new capabilities.
"""
import argparse
import json
import pathlib
import sys

FIELDS = ("abilities", "rest_routes")


def delta(baseline, activated):
    result = {}
    for field in FIELDS:
        before = set(baseline.get(field, []))
        after = set(activated.get(field, []))
        result[field] = sorted(after - before)
        result["removed_" + field] = sorted(before - after)
    return result


def build(baseline, snapshots):
    plugins = {}
    for slug, snapshot in snapshots.items():
        plugins[slug] = delta(baseline, snapshot)
    return {"schema_version": 1, "attribution": "isolated_activation_delta",
            "approved": False, "plugins": plugins}


def main():
    p = argparse.ArgumentParser()
    p.add_argument("--baseline", type=pathlib.Path, required=True)
    p.add_argument("--snapshots", type=pathlib.Path, required=True)
    p.add_argument("--output", type=pathlib.Path, required=True)
    a = p.parse_args()
    try:
        baseline = json.loads(a.baseline.read_text())
        snapshots = json.loads(a.snapshots.read_text())
        result = build(baseline, snapshots)
        a.output.parent.mkdir(parents=True, exist_ok=True)
        a.output.write_text(json.dumps(result, indent=2) + "\n")
        return 0
    except (OSError, ValueError, TypeError) as exc:
        print(str(exc), file=sys.stderr)
        return 2


if __name__ == "__main__":
    sys.exit(main())
