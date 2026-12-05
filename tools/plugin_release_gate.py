#!/usr/bin/env python3
"""Detect changed WordPress plugins and require a monotonically increased numeric version."""
import argparse
import json
import re
import subprocess
from pathlib import Path
from release_source_qualification import qualify_git_paths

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

# Only literal, conventional release declarations in the main entrypoint
# and explicitly labeled release metadata. Do not rewrite dependency
# versions, asset hashes, build identities, historical notes or manifests.
ENTRY_RELEASE = re.compile(r"""(?m)^[ \t]*(?:define\([ \t]*['"](?P<symbol>[A-Z][A-Z0-9_]*_VERSION)['"][ \t]*,[ \t]*['"](?P<literal>[^'"]+)['"][ \t]*\)|(?:public[ \t]+)?const[ \t]+(?P<class_symbol>VERSION)[ \t]*=[ \t]*['"](?P<class_literal>[^'"]+)['"])[ \t]*;""")
BUILD_RELEASE = re.compile(r"(?m)^release=([^\r\n]+)$")
README_RELEASE = re.compile(r"(?m)^(?:Current plugin version: \*\*([^*\r\n]+)\*\*\.|The current numeric source candidate `([^`\r\n]+)`)")

def release_declarations(source, pattern):
    """Identify literal declarations and their exact value spans."""
    result = {}
    for m in pattern.finditer(source):
        if pattern is ENTRY_RELEASE:
            name = m.group("symbol") or m.group("class_symbol")
            group = "literal" if m.group("symbol") else "class_literal"
        else:
            name = "release"
            group = next(i for i in range(1,len(m.groups())+1) if m.group(i) is not None)
        if name in result:
            raise ValueError("ambiguous release declaration: "+name)
        result[name] = (m.group(group), m.span(group))
    return result

def synchronize_release_text(before, after, old, current, target, pattern):
    """Reuse exact previously version-bound literals, not equal-looking guesses.

    A new entrypoint can bind literals equal to its current header. Existing
    entrypoints bind only declarations observed equal to the base header.
    Explicit build/readme release labels are intrinsically version-bound.
    """
    previous = release_declarations(before or "",pattern)
    observed = release_declarations(after,pattern)
    edits = []
    for name,(value,span) in observed.items():
        bound = (pattern is not ENTRY_RELEASE or
                 (name in previous and previous[name][0] == old) or
                 (name not in previous and value == current))
        if bound and value != target:
            edits.append((span,target))
    for (start,end),value in sorted(edits,reverse=True):
        after = after[:start]+value+after[end:]
    return after

def release_file_plan(base, head, slug, old, current, target, main, read_current=None):
    """Return only actual edits; all inputs are exact revision paths."""
    prefix = str(ROOT / slug)
    paths = set(files_at(head,prefix))
    old_paths = set(files_at(base,prefix))
    read_current = read_current or (lambda path: git("show",f"{head}:{path}"))
    candidates = [(main,ENTRY_RELEASE)]
    for name,pattern in (("MAD4B-RUNTIME-BUILD.txt",BUILD_RELEASE),
                         ("README.md",README_RELEASE),("readme.md",README_RELEASE)):
        path = prefix+"/"+name
        if path in paths:
            candidates.append((path,pattern))
    changes = []
    for path,pattern in candidates:
        raw = read_current(path)
        before = git("show",f"{base}:{path}") if path in old_paths else ""
        revised = synchronize_release_text(before,raw,old,current,target,pattern)
        if pattern is ENTRY_RELEASE:
            revised,count = re.subn(r"(?m)^(\s*\*\s*Version:[ \t]*)\S+",lambda m:m.group(1)+target,revised,count=1)
            if count != 1:
                raise ValueError("missing version header: "+slug)
        if revised != raw:
            changes.append((path,revised))
    return changes

def qualify_python_sources(base, head, slugs):
    """Qualify exact changed Python blobs without executing project code."""
    if not slugs:
        return qualify_git_paths(Path.cwd(), head, [])
    changed = git("diff", "--name-only", "--diff-filter=ACMRT", base, head,
                  "--", *(str(ROOT / slug) for slug in slugs)).splitlines()
    return qualify_git_paths(Path.cwd(), head, changed)

def assess(base, head):
    rows, failures, legacy = [], [], []
    slugs = changed_plugins(base, head)
    source_qualification = qualify_python_sources(base, head, slugs)
    if source_qualification.get("state") != "PASS":
        failures.append("changed plugin Python source qualification: " + source_qualification.get("reason", "not passed"))
    for slug in slugs:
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
    return {"schema_version": 1, "base": base, "head": head, "plugins": rows,
            "legacy_compatibility": legacy, "source_qualification": source_qualification,
            "failures": failures, "passed": not failures}
def main():
    p = argparse.ArgumentParser()
    p.add_argument("--base", required=True)
    p.add_argument("--head", required=True)
    p.add_argument("--output", required=True)
    a = p.parse_args()
    result = assess(a.base, a.head)
    for row in result["plugins"]:
        if not row["main_file"] or not version_from(" * Version: " + (row["version"] or "")):
            continue
        try:
            changes = release_file_plan(a.base,a.head,row["slug"],row["previous"],
                                        row["version"],row["version"],row["main_file"])
            result["failures"].extend(f"{row['slug']}: release metadata out of sync: {path}"
                                      for path,_ in changes)
        except ValueError as exc:
            result["failures"].append(f"{row['slug']}: {exc}")
    result["passed"] = not result["failures"]
    Path(a.output).write_text(json.dumps(result, indent=2) + "\n")
    print(json.dumps(result, indent=2))
    return 0 if result["passed"] else 1
if __name__ == "__main__":
    raise SystemExit(main())
