#!/usr/bin/env python3
"""Detect changed WordPress plugins and require a monotonically increased numeric version."""
import argparse
import json
import re
import subprocess
from pathlib import Path

VERSION = re.compile(r"(?im)^\s*\*\s*Version:\s*((?:0|[1-9][0-9]*)\.(?:0|[1-9][0-9]*)\.(?:0|[1-9][0-9]*))\s*$")
RAW_VERSION = re.compile(r"(?im)^\s*\*\s*Version:\s*(\S+)\s*$")
HISTORICAL = re.compile(r"^((?:0|[1-9][0-9]*)\.(?:0|[1-9][0-9]*)\.(?:0|[1-9][0-9]*))(?:-[A-Za-z0-9][A-Za-z0-9.-]*)?$")
ROOT = Path("wp-content/plugins")
def git(*args):
    return subprocess.check_output(["git", *args], text=True).strip()
def files_at(ref, prefix):
    return git("ls-tree", "-r", "--name-only", ref, "--", prefix).splitlines()
def version_from(text):
    m = VERSION.search(text)
    return m.group(1) if m else None
def historical_parts(value):
    match = HISTORICAL.fullmatch(value or "")
    return tuple(map(int, match.group(1).split("."))) if match else None
def version(ref, directory):
    candidates = [p for p in files_at(ref, directory) if p.endswith(".php") and p.count("/") == 3]
    candidates.sort(key=lambda p: (Path(p).stem != Path(directory).name, p))
    for path in candidates:
        try:
            source = git("show", f"{ref}:{path}")
        except subprocess.CalledProcessError:
            continue
        if not re.search(r"(?im)^\s*\*?\s*Plugin Name:", source):
            continue
        match = RAW_VERSION.search(source)
        return (match.group(1) if match else None), path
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
        if not new or not version_from(" * Version: " + new):
            failures.append(f"{slug}: missing numeric plugin header")
        elif old and (historical_parts(old) is None or historical_parts(new) <= historical_parts(old)):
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
