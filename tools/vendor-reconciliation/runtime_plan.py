#!/usr/bin/env python3
"""Generate runtime assertions from the vendor manifest, not hard-coded plugin names."""
import argparse
import json
import pathlib
import re
import sys

def plan(manifest):
    plugins = manifest.get("plugins", [])
    if not isinstance(plugins, list) or not plugins:
        raise ValueError("empty plugin inventory")
    result = []
    seen = set()
    for p in plugins:
        slug = p.get("slug", "")
        if not re.fullmatch(r"[a-z0-9-]+", slug):
            raise ValueError("invalid plugin slug")
        if slug in seen:
            raise ValueError("duplicate plugin slug")
        seen.add(slug)
        probes = p.get("probes", {})
        if not isinstance(probes, dict):
            raise ValueError("invalid probes")
        for field in ("abilities", "rest_routes"):
            values = probes.get(field, [])
            if not isinstance(values, list) or any(not isinstance(v, str) or not v.strip() for v in values):
                raise ValueError("invalid probe: " + field)
        result.append({"slug": slug, "probes_configured": bool(probes.get("abilities") or probes.get("rest_routes")), "abilities": probes.get("abilities", []),
                       "rest_routes": probes.get("rest_routes", [])})
    return {"schema_version": 1, "plugins": result}

def main():
    parser = argparse.ArgumentParser()
    parser.add_argument("--manifest", type=pathlib.Path, required=True)
    parser.add_argument("--output", type=pathlib.Path, required=True)
    args = parser.parse_args()
    try:
        result = plan(json.loads(args.manifest.read_text()))
        args.output.parent.mkdir(parents=True, exist_ok=True)
        args.output.write_text(json.dumps(result, indent=2) + "\n")
        return 0
    except (OSError, ValueError, TypeError) as exc:
        print(str(exc), file=sys.stderr)
        return 2

if __name__ == "__main__":
    raise SystemExit(main())
