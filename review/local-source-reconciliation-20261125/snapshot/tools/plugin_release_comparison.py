#!/usr/bin/env python3
"""Read-only plugin release comparison. Never grants installation readiness."""
import argparse
import hashlib
import json
import re
import stat
from pathlib import Path

def snapshot(root, entry):
    root = Path(root)
    if not root.is_dir() or root.resolve() != root.absolute():
        raise ValueError("missing or indirect plugin directory")
    files = {}
    for path in sorted(root.rglob("*")):
        s = path.lstat()
        if stat.S_ISLNK(s.st_mode):
            raise ValueError("symlink in plugin tree")
        if stat.S_ISDIR(s.st_mode):
            continue
        if not stat.S_ISREG(s.st_mode):
            raise ValueError("non-regular plugin file")
        if s.st_size > 64 * 1024 * 1024:
            raise ValueError("file exceeds comparison limit")
        data = path.read_bytes()
        end = path.stat()
        if (s.st_ino, s.st_size, s.st_mtime_ns) != (end.st_ino, end.st_size, end.st_mtime_ns):
            raise ValueError("plugin file changed during comparison")
        files[path.relative_to(root).as_posix()] = hashlib.sha256(data).hexdigest()
    if entry not in files:
        raise ValueError("plugin entry missing")
    header = (root / entry).read_bytes()[:8192]
    match = re.search(rb"(?mi)^\s*\*?\s*Version:\s*([^\r\n]+)", header)
    if not match:
        raise ValueError("plugin version missing")
    if hashlib.sha256((root / entry).read_bytes()).hexdigest() != files[entry]:
        raise ValueError("plugin entry changed")
    digest = hashlib.sha256(json.dumps(files, sort_keys=True, separators=(",", ":")).encode()).hexdigest()
    return {"version": match.group(1).decode("utf-8").strip(), "digest": digest, "files": files}

def compare(source, target, entry):
    a = snapshot(source, entry)
    b = snapshot(target, entry)
    if a != snapshot(source, entry) or b != snapshot(target, entry):
        raise ValueError("plugin tree changed during comparison")
    af, bf = a["files"], b["files"]
    changed = sorted(k for k in af.keys() & bf.keys() if af[k] != bf[k])
    only_source = sorted(af.keys() - bf.keys())
    only_target = sorted(bf.keys() - af.keys())
    return {
        "contract": "mad4b.plugin-release-comparison.v1",
        "source_version": a["version"], "target_version": b["version"],
        "source_tree_sha256": a["digest"], "target_tree_sha256": b["digest"],
        "source_file_count": len(af), "target_file_count": len(bf),
        "changed_files": changed, "source_only_files": only_source, "target_only_files": only_target,
        "state": "CONTENT_MATCH" if a == b else "CONTENT_DIFFERENT_REVIEW_REQUIRED",
        "observation_only": True, "release_certified": False, "installation_authorized": False
    }

def main():
    p = argparse.ArgumentParser(description=__doc__)
    p.add_argument("source", type=Path)
    p.add_argument("target", type=Path)
    p.add_argument("--entry", required=True)
    args = p.parse_args()
    if Path(args.entry).name != args.entry:
        p.error("entry must be a filename")
    try:
        row = compare(args.source, args.target, args.entry)
    except (OSError, ValueError) as exc:
        print(json.dumps({"state": "OBSERVATION_UNAVAILABLE", "reason": str(exc), "release_certified": False}))
        return 2
    print(json.dumps(row, indent=2, sort_keys=True))
    return 0

if __name__ == "__main__":
    raise SystemExit(main())
