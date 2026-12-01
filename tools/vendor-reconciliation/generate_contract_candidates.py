#!/usr/bin/env python3
"""Generate review-only capability contract candidates from observed CI evidence."""
import argparse
import json
import pathlib
import sys


def generate(discovered, packages):
    observed = discovered.get("plugins", {})
    inventory = packages.get("packages", [])
    if not inventory or set(observed) != {p["slug"] for p in inventory}:
        raise ValueError("package inventory and discovery mismatch")
    result = {"schema_version": 1, "approval_status": "candidate_unapproved",
              "approved_for_deployment": False, "plugins": []}
    for package in inventory:
        slug = package["slug"]
        delta = observed[slug]
        if any(delta.get("removed_" + key) for key in ("abilities", "rest_routes")):
            raise ValueError(slug + ": capabilities removed during isolated activation")
        probes = {key: sorted(set(delta.get(key, []))) for key in ("abilities", "rest_routes")}
        if not any(probes.values()):
            raise ValueError(slug + ": no capabilities discovered")
        result["plugins"].append({"slug": slug, "version": package["version"],
                                  "package_sha256": package["sha256"], "probes": probes})
    return result


def main():
    parser = argparse.ArgumentParser()
    parser.add_argument("--discovered", type=pathlib.Path, required=True)
    parser.add_argument("--packages", type=pathlib.Path, required=True)
    parser.add_argument("--output", type=pathlib.Path, required=True)
    args = parser.parse_args()
    try:
        result = generate(json.loads(args.discovered.read_text()),
                          json.loads(args.packages.read_text()))
        args.output.parent.mkdir(parents=True, exist_ok=True)
        args.output.write_text(json.dumps(result, indent=2) + "\n")
    except (OSError, ValueError, KeyError, TypeError) as exc:
        print(str(exc), file=sys.stderr)
        return 2
    return 0


if __name__ == "__main__":
    sys.exit(main())
