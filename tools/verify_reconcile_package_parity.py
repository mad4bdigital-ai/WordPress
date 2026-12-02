#!/usr/bin/env python3
"""Fail-closed parity for reconciliation files embedded in installable plugin ZIPs."""
import argparse
import hashlib
import json
from pathlib import Path
import zipfile

def verify(root, archive, slug, exclude_tests=False):
    root = Path(root)
    archive = Path(archive)
    prefix = f"{slug}/"
    source_dir = root / "wp-content" / "plugins" / slug
    if not source_dir.is_dir():
        raise ValueError("SOURCE_PLUGIN_MISSING")
    def relevant(path):
        return "reconcil" in path.lower() or "company-start-reconcile" in path.lower()
    expected = {prefix + str(p.relative_to(source_dir)).replace("\\", "/"): hashlib.sha256(p.read_bytes()).hexdigest()
                for p in source_dir.rglob("*") if p.is_file() and relevant(str(p.relative_to(source_dir))) and not (exclude_tests and p.relative_to(source_dir).parts[0] == "tests")}
    if not expected:
        raise ValueError("NO_RECONCILIATION_FILES_IN_SOURCE")
    with zipfile.ZipFile(archive) as z:
        names = z.namelist()
        if len(names) != len(set(names)):
            raise ValueError("DUPLICATE_ARCHIVE_PATH")
        actual = {}
        for item in z.infolist():
            name = item.filename
            if name.startswith("/") or ".." in Path(name).parts:
                raise ValueError("UNSAFE_ARCHIVE_PATH")
            if item.is_dir() or not name.startswith(prefix) or not relevant(name[len(prefix):]):
                continue
            actual[name] = hashlib.sha256(z.read(item)).hexdigest()
    missing = sorted(set(expected) - set(actual))
    extra = sorted(set(actual) - set(expected))
    changed = sorted(k for k in expected.keys() & actual.keys() if expected[k] != actual[k])
    if missing or extra or changed:
        raise ValueError(f"RECONCILIATION_PACKAGE_DRIFT missing={missing} extra={extra} changed={changed}")
    return {"contract": "mad4b.reconcile.package-parity.v1", "slug": slug, "verified_files": len(expected), "valid": True, "write_admitted": False}

def main():
    p = argparse.ArgumentParser()
    p.add_argument("--root", default=".")
    p.add_argument("--archive", required=True)
    p.add_argument("--slug", required=True)
    p.add_argument("--exclude-tests", action="store_true")
    args = p.parse_args()
    try:
        print(json.dumps(verify(args.root, args.archive, args.slug, args.exclude_tests), sort_keys=True))
    except (ValueError, OSError, zipfile.BadZipFile) as exc:
        print(json.dumps({"valid": False, "error": str(exc), "write_admitted": False}))
        raise SystemExit(2)

if __name__ == "__main__":
    main()
