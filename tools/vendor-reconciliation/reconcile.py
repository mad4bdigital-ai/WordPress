#!/usr/bin/env python3
"""Read-only WordPress vendor version inventory and update proposal.

No plugin code is overwritten. No remote WordPress site is modified.
"""
import argparse
import json
import pathlib
import re
import sys
import urllib.request

API = "https://api.wordpress.org/plugins/info/1.2/?action=plugin_information&request[slug]={slug}&request[fields][sections]=0"
VERSION = re.compile(r"^[0-9]+(?:\.[0-9]+){1,3}$")


def read_manifest(path):
    data = json.loads(path.read_text(encoding="utf-8"))
    plugins = data["plugins"]
    if not isinstance(plugins, list) or not plugins:
        raise ValueError("plugins must be a nonempty list")
    for p in plugins:
        if not re.fullmatch(r"[a-z0-9-]+", p["slug"]):
            raise ValueError("invalid slug")
        if not VERSION.fullmatch(p["version"]):
            raise ValueError("non-numeric version")
    if len({p["slug"] for p in plugins}) != len(plugins):
        raise ValueError("duplicate slug")
    return plugins


def latest(slug, timeout=15):
    req = urllib.request.Request(API.format(slug=slug), headers={"User-Agent": "MAD4B-vendor-reconciler/1.0"})
    with urllib.request.urlopen(req, timeout=timeout) as resp:
        data = json.load(resp)
    version = data.get("version")
    if not isinstance(version, str) or not VERSION.fullmatch(version):
        raise ValueError("missing or invalid upstream version for " + slug)
    return version


def key(version):
    return tuple(int(x) for x in version.split("."))


def reconcile(plugins, lookup=latest):
    result = []
    for p in plugins:
        version = lookup(p["slug"])
        result.append({
            "slug": p["slug"], "current": p["version"], "upstream": version,
            "status": "update_available" if key(version) > key(p["version"])
                      else "ahead_of_upstream" if key(version) < key(p["version"])
                      else "current",
            "upstream_source": "wordpress.org/plugins/info/1.2",
            "action": "review_vendor_diff_and_compatibility_tests",
        })
    return result


def main():
    parser = argparse.ArgumentParser()
    parser.add_argument("--manifest", type=pathlib.Path, default=pathlib.Path(__file__).with_name("vendor-manifest.json"))
    parser.add_argument("--output", type=pathlib.Path)
    parser.add_argument("--fail-on-drift", action="store_true")
    args = parser.parse_args()
    try:
        result = reconcile(read_manifest(args.manifest))
    except (OSError, ValueError, KeyError, TypeError, json.JSONDecodeError) as exc:
        print(json.dumps({"error": str(exc), "fail_closed": True}), file=sys.stderr)
        return 2
    payload = {"schema_version": 1, "mutations": False, "plugins": result}
    output = json.dumps(payload, indent=2, sort_keys=True) + "\n"
    if args.output:
        args.output.parent.mkdir(parents=True, exist_ok=True)
        args.output.write_text(output, encoding="utf-8")
    else:
        print(output, end="")
    return 1 if args.fail_on_drift and any(p["status"] != "current" for p in result) else 0


if __name__ == "__main__":
    raise SystemExit(main())
