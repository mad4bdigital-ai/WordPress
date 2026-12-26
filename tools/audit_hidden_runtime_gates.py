#!/usr/bin/env python3
"""Dynamic inventory & CI regression guard for hidden _mad4b_* postmeta and mad4b_* option gates.

Detects runtime keys that are read by mad4b-commerce without either:
  1. a writer (update/add_post_meta or update/add_option) in the plugin tree, or
  2. awareness in mad4b-site-control-plane (SCP / MCP / Readiness Alerts).
"""
from __future__ import annotations

import argparse
import json
import os
import re
import sys
from collections import defaultdict
from pathlib import Path

META_READ_RE = re.compile(r"get_post_meta\s*\([^,]+,\s*['\"](_mad4b_[a-zA-Z0-9_-]+)['\"]")
META_WRITE_RE = re.compile(r"(?:update|add)_post_meta\s*\([^,]+,\s*['\"](_mad4b_[a-zA-Z0-9_-]+)['\"]")
OPT_READ_RE = re.compile(r"get_option\s*\(\s*['\"](mad4b_[a-zA-Z0-9_-]+)['\"]")
OPT_WRITE_RE = re.compile(r"(?:update|add)_option\s*\(\s*['\"](mad4b_[a-zA-Z0-9_-]+)['\"]")
KEY_REF_RE = re.compile(r"['\"](_?mad4b_[a-zA-Z0-9_-]+)['\"]")

SKIP_DIRS = {".git", "vendor", "node_modules", "tests", "__pycache__"}


def iter_php_files(root: Path):
    if not root.is_dir():
        return
    for dirpath, dirnames, filenames in os.walk(root):
        dirnames[:] = sorted(d for d in dirnames if d not in SKIP_DIRS)
        for name in sorted(filenames):
            if name.endswith(".php") and ".bak" not in name:
                yield Path(dirpath) / name


def scan(repo_root: Path) -> dict:
    commerce = repo_root / "wp-content" / "plugins" / "mad4b-commerce"
    scp = repo_root / "wp-content" / "plugins" / "mad4b-site-control-plane"

    meta_reads: dict[str, set[str]] = defaultdict(set)
    meta_writes: dict[str, set[str]] = defaultdict(set)
    opt_reads: dict[str, set[str]] = defaultdict(set)
    opt_writes: dict[str, set[str]] = defaultdict(set)
    scp_refs: dict[str, set[str]] = defaultdict(set)

    for path in iter_php_files(commerce):
        rel = path.relative_to(repo_root).as_posix()
        txt = path.read_text(encoding="utf-8", errors="ignore")
        for key in META_READ_RE.findall(txt):
            meta_reads[key].add(rel)
        for key in META_WRITE_RE.findall(txt):
            meta_writes[key].add(rel)
        for key in OPT_READ_RE.findall(txt):
            opt_reads[key].add(rel)
        for key in OPT_WRITE_RE.findall(txt):
            opt_writes[key].add(rel)

    for path in iter_php_files(scp):
        rel = path.relative_to(repo_root).as_posix()
        txt = path.read_text(encoding="utf-8", errors="ignore")
        for key in KEY_REF_RE.findall(txt):
            scp_refs[key].add(rel)

    meta_orphans = {}
    for key in sorted(meta_reads):
        if not meta_writes.get(key) and not scp_refs.get(key):
            files = sorted(meta_reads[key])
            meta_orphans[key] = {"read_file_count": len(files), "files": files}

    opt_orphans = {}
    for key in sorted(opt_reads):
        if not opt_writes.get(key) and not scp_refs.get(key):
            files = sorted(opt_reads[key])
            opt_orphans[key] = {"read_file_count": len(files), "files": files}

    return {
        "schema": "mad4b.hidden_runtime_gates.v1",
        "summary": {
            "hidden_postmeta_reads": len(meta_reads),
            "hidden_postmeta_with_writer": sum(1 for k in meta_reads if meta_writes.get(k)),
            "hidden_postmeta_with_scp_ref": sum(1 for k in meta_reads if scp_refs.get(k)),
            "hidden_postmeta_orphans": len(meta_orphans),
            "option_reads": len(opt_reads),
            "option_with_writer": sum(1 for k in opt_reads if opt_writes.get(k)),
            "option_with_scp_ref": sum(1 for k in opt_reads if scp_refs.get(k)),
            "option_orphans": len(opt_orphans),
        },
        "hidden_postmeta_orphans": meta_orphans,
        "option_orphans": opt_orphans,
    }


def main() -> int:
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument("--repo-root", default=".", help="Repository root directory")
    parser.add_argument("--baseline", default="governance/hidden-runtime-gates-baseline.json")
    parser.add_argument("--write-baseline", action="store_true")
    parser.add_argument("--check-baseline", action="store_true")
    parser.add_argument("--json-out", default="")
    args = parser.parse_args()

    repo_root = Path(args.repo_root).resolve()
    report = scan(repo_root)

    if args.json_out:
        out_path = Path(args.json_out)
        out_path.parent.mkdir(parents=True, exist_ok=True)
        out_path.write_text(json.dumps(report, indent=2, sort_keys=True) + "\n", encoding="utf-8")

    baseline_path = repo_root / args.baseline
    if args.write_baseline:
        baseline_path.parent.mkdir(parents=True, exist_ok=True)
        baseline_path.write_text(json.dumps(report, indent=2, sort_keys=True) + "\n", encoding="utf-8")
        print(f"WROTE_BASELINE={args.baseline}")
        print(json.dumps(report["summary"], indent=2, sort_keys=True))
        return 0

    print(json.dumps(report["summary"], indent=2, sort_keys=True))

    if args.check_baseline:
        if not baseline_path.is_file():
            print(f"ERROR: baseline file missing: {baseline_path}", file=sys.stderr)
            return 2
        baseline = json.loads(baseline_path.read_text(encoding="utf-8"))
        new_meta = sorted(set(report["hidden_postmeta_orphans"]) - set(baseline.get("hidden_postmeta_orphans", {})))
        new_opt = sorted(set(report["option_orphans"]) - set(baseline.get("option_orphans", {})))
        resolved_meta = sorted(set(baseline.get("hidden_postmeta_orphans", {})) - set(report["hidden_postmeta_orphans"]))
        resolved_opt = sorted(set(baseline.get("option_orphans", {})) - set(report["option_orphans"]))
        if resolved_meta or resolved_opt:
            print(f"RESOLVED_META={len(resolved_meta)} RESOLVED_OPT={len(resolved_opt)}")
        if new_meta or new_opt:
            print("FAIL: New orphan runtime gate keys detected without writer or SCP/MCP coverage:", file=sys.stderr)
            for k in new_meta:
                print(f"  [postmeta] {k}: {report['hidden_postmeta_orphans'][k]['files']}", file=sys.stderr)
            for k in new_opt:
                print(f"  [option]   {k}: {report['option_orphans'][k]['files']}", file=sys.stderr)
            return 1
        print("BASELINE_CHECK_OK")

    return 0


if __name__ == "__main__":
    raise SystemExit(main())
