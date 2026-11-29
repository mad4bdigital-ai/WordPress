#!/usr/bin/env python3
"""Reconcile derived Feature 007 baseline references from Git, never attest delivery."""
import argparse
import json
import subprocess
from pathlib import Path

ROOT = Path(__file__).resolve().parents[2]
SPEC = Path(__file__).resolve().parent

def git(*args):
    return subprocess.check_output(["git", "-C", str(ROOT), *args], text=True).strip()

def resolve(base_ref):
    # The reviewed base is the PR event base, not an arbitrary historical merge-base.
    base = git("rev-parse", "--verify", base_ref + "^{commit}")
    head = git("rev-parse", "HEAD")
    subprocess.check_call(["git", "-C", str(ROOT), "merge-base", "--is-ancestor", base, head])
    return base

def reconcile(base, write=False):
    feature = json.loads((SPEC / "feature.json").read_text())
    recorded = feature["last_reviewed_master_parent_sha"]
    if recorded != base:
        raise ValueError("feature.json reviewed parent differs from Git base: " + recorded + " != " + base +
                         "; requires explicit reviewed-parent update, not automatic attestation")
    targets = [
        ("implementation-closure.json", ("repository_baseline", "last_reviewed_parent_sha")),
        ("post-merge-capability-fabric-closure.json", ("baseline_merge_commit",)),
    ]
    report = []
    for filename, keys in targets:
        path = SPEC / filename
        data = json.loads(path.read_text())
        old = data
        for key in keys:
            old = old[key]
        row = {"file": filename, "recorded": old, "expected": base, "matches": old == base}
        report.append(row)
        if write and old != base:
            target = data
            for key in keys[:-1]:
                target = target[key]
            target[keys[-1]] = base
            path.write_text(json.dumps(data, indent=2, ensure_ascii=False) + "\n")
    markdown = SPEC / "implementation-closure.md"
    body = markdown.read_text()
    row = {"file": markdown.name, "recorded": "present" if base in body else "missing", "expected": base,
           "matches": base in body}
    report.append(row)
    if write and base not in body:
        # Add an explicitly labelled derived reference; never overwrite the historical record.
        markdown.write_text(body.rstrip() + "\n\n## Derived reviewed repository parent\n\n" +
                            "Git-reviewed PR base (not runtime deployment authorization): `" + base + "`\n")
    return report

def main():
    parser = argparse.ArgumentParser()
    parser.add_argument("--base", default="origin/master")
    parser.add_argument("--mode", choices=("check", "reconcile", "report"), default="check")
    args = parser.parse_args()
    base = resolve(args.base)
    rows = reconcile(base, args.mode == "reconcile")
    print(json.dumps({"contract": "mad4b.dynamic-reviewed-baseline.v1", "base": base, "mode": args.mode,
                      "changes": rows}, indent=2))
    if args.mode == "check" and any(not row["matches"] for row in rows):
        raise SystemExit(1)

if __name__ == "__main__":
    main()
