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
    return sorted({p.split("/")[2] for p in paths if len(p.split("/")) >= 4 and not p.endswith(".zip") and "/tests/" not in p})
SOURCE_REGISTRY = "wp-content/plugins/mad4b-site-control-plane/config/cross-plugin-sources.json"

def legacy_compatibility(base, head, slug):
    """Classify existing non-release sources; never retire a source in this gate.

    Both immutable revisions must carry the same previously registered legacy
    record and an active distinct replacement. Compatibility CI remains mandatory.
    """
    try:
        records = []
        for ref in (base, head):
            raw = json.loads(git("show", f"{ref}:{SOURCE_REGISTRY}"))
            if raw.get("contract") != "mad4b.cross-plugin-sources.v1":
                return None
            rows = raw["sources"]
            by_id = {row["id"]: row for row in rows}
            if len(by_id) != len(rows):
                return None
            matches = [row for row in rows if row.get("plugin_subdirectory") == str(ROOT / slug)]
            if len(matches) != 1:
                return None
            row = matches[0]
            replacement = by_id.get(row.get("replacement_source_id"))
            if (row.get("review_state") != "legacy_retirement_pending"
                or row.get("candidate_state") != "REVIEW_ONLY_SOURCE_PINNED"
                or any(row.get(k) for k in ("source_commit_sha", "artifact_sha256", "artifact_version", "production_promotion_attestation"))
                or not replacement or replacement["id"] == row["id"]
                or replacement.get("plugin_subdirectory") == row["plugin_subdirectory"]
                or replacement.get("review_state") not in ("source_reviewed_artifact_pending", "source_reviewed_artifact_certified")):
                return None
            records.append(row)
        if records[0] != records[1]:
            return None
        return {"slug": slug, "replacement_source_id": records[0]["replacement_source_id"],
                "state": "legacy_compatibility_only", "package_eligible": False}
    except (KeyError, TypeError, ValueError, subprocess.CalledProcessError):
        return None

def assess(base, head):
    rows, failures, legacy = [], [], []
    for slug in changed_plugins(base, head):
        directory = str(ROOT / slug)
        old, _ = version(base, directory)
        new, main = version(head, directory)
        compatibility = legacy_compatibility(base, head, slug)
        if compatibility:
            if not old or old != new or not main:
                failures.append(f"{slug}: legacy compatibility source must preserve its historical version")
            legacy.append({**compatibility, "historical_version": old})
            continue
        if not new or not version_from(" * Version: " + new):
            failures.append(f"{slug}: missing numeric plugin header")
        elif old and (historical_parts(old) is None or historical_parts(new) <= historical_parts(old)):
            failures.append(f"{slug}: version must increase ({old} -> {new})")
        rows.append({"slug": slug, "previous": old, "version": new, "main_file": main})
    return {"schema_version": 1, "base": base, "head": head, "plugins": rows, "legacy_compatibility": legacy, "failures": failures, "passed": not failures}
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
