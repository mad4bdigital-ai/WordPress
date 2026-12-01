#!/usr/bin/env python3
"""Detect changed WordPress plugins and require a monotonically increased numeric version."""
import argparse
import json
import re
import subprocess
from pathlib import Path

VERSION = re.compile(r"(?im)^\s*\*\s*Version:\s*([0-9]+(?:\.[0-9]+){2})\s*$")
ROOT = Path("wp-content/plugins")
def git(*args):
    return subprocess.check_output(["git", *args], text=True).strip()
def files_at(ref, prefix):
    return git("ls-tree", "-r", "--name-only", ref, "--", prefix).splitlines()
def version_from(text):
    m = VERSION.search(text)
    return m.group(1) if m else None
def version(ref, directory):
    candidates = [p for p in files_at(ref, directory) if p.endswith(".php") and p.count("/") == 3]
    for path in candidates:
        try:
            value = version_from(git("show", f"{ref}:{path}"))
        except subprocess.CalledProcessError:
            continue
        if value:
            return value, path
    return None, None
def changed_plugins(base, head):
    paths = git("diff", "--name-only", "--diff-filter=ACDMRT", base, head, "--", str(ROOT)).splitlines()
    return sorted({p.split("/")[2] for p in paths if len(p.split("/")) >= 4 and not p.endswith(".zip")})
def assess(base, head):
    rows, failures = [], []
    for slug in changed_plugins(base, head):
        directory = str(ROOT / slug)
        old, _ = version(base, directory)
        new, main = version(head, directory)
        if not new:
            failures.append(f"{slug}: missing numeric plugin header")
        elif old and tuple(map(int, new.split("."))) <= tuple(map(int, old.split("."))):
            failures.append(f"{slug}: version must increase ({old} -> {new})")
        rows.append({"slug": slug, "previous": old, "version": new, "main_file": main})
    return {"schema_version": 1, "base": base, "head": head, "plugins": rows, "failures": failures, "passed": not failures}
def main():
    p = argparse.ArgumentParser()
    p.add_argument("--base", required=True)
    p.add_argument("--head", required=True)
    p.add_argument("--output", required=True)
    a = p.parse_args()
    result = assess(a.base, a.head)
    Path(a.output).write_text(json.dumps(result, indent=2) + "\n")
    print(json.dumps(result, indent=2))
    return 0 if result["passed"] else 1
if __name__ == "__main__":
    raise SystemExit(main())
