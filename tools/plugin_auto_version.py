#!/usr/bin/env python3
"""Synchronize numeric plugin versions for changed source trees before release CI."""
import argparse
import pathlib
import re
import subprocess

ROOT = pathlib.Path("wp-content/plugins")
HEADER = re.compile(r"(?m)^(\s*\*\s*Version:\s*)(\S+)(\s*)$")
NUMERIC = re.compile(r"^\d+\.\d+\.\d+$")

def git(*args):
    return subprocess.check_output(["git", *args], text=True).strip()

def main():
    parser = argparse.ArgumentParser()
    parser.add_argument("--base", required=True)
    parser.add_argument("--staged", action="store_true", help="compare staged source tree rather than HEAD; apply edits to working files only")
    modes = parser.add_mutually_exclusive_group()
    modes.add_argument("--apply", action="store_true")
    modes.add_argument("--check", action="store_true", help="fail if synchronization would change files")
    args = parser.parse_args()
    import importlib.util
    spec = importlib.util.spec_from_file_location("plugin_release_gate", pathlib.Path(__file__).with_name("plugin_release_gate.py"))
    gate = importlib.util.module_from_spec(spec)
    spec.loader.exec_module(gate)
    head = git("write-tree") if args.staged else "HEAD"
    def candidate_bytes(path):
        return subprocess.check_output(["git", "show", f"{head}:{path}"])
    def read_current(path):
        if args.staged:
            return candidate_bytes(path).decode("utf-8")
        return pathlib.Path(path).read_text()
    changes = []
    for slug in gate.changed_plugins(args.base, head):
        old, _ = gate.version(args.base, str(ROOT / slug))
        current, main = gate.version(head, str(ROOT / slug))
        if gate.legacy_compatibility(args.base, head, slug):
            if not old or old != current or not main:
                raise SystemExit(f"{slug}: legacy compatibility source must preserve its historical version")
            print(f"{slug}: legacy compatibility only; no new release")
            continue
        if not main:
            raise SystemExit(f"{slug}: no numeric plugin main header; manual review required")
        old_parts = gate.historical_parts(old)
        current_parts = gate.historical_parts(current)
        if old and old_parts is None:
            raise SystemExit(f"{slug}: unrecognized historical version {old}; explicit migration required")
        if current_parts is None:
            raise SystemExit(f"{slug}: missing or unrecognized current version {current}")
        minimum = (old_parts[0], old_parts[1], old_parts[2]+1) if old_parts else current_parts
        target_parts = max(current_parts, minimum)
        target = ".".join(map(str, target_parts))
        try:
            planned = gate.release_file_plan(args.base,head,slug,old,current,target,main,
                                             read_current=read_current)
        except ValueError as exc:
            raise SystemExit(f"{slug}: {exc}") from exc
        changes.extend((pathlib.Path(path),data,target) for path,data in planned)
    if args.staged and args.apply:
        # Validate the entire edit set before touching any file. Unstaged
        # changes or a changed index require explicit restaging and review.
        if git("write-tree") != head:
            raise SystemExit("Staged source changed during version planning")
        for path, _, _ in changes:
            if path.is_symlink() or not path.is_file() or path.read_bytes() != candidate_bytes(str(path)):
                raise SystemExit(f"{path}: working file differs from staged candidate")
    for path, data, target in changes:
        print(f"{path}: {target}")
        if args.apply:
            path.write_text(data, encoding="utf-8")
    if args.staged and args.apply and changes:
        print("Review and stage the synchronized release files before committing.")
    if args.check and changes:
        raise SystemExit("Release metadata synchronization required; run with --apply")
    if not args.apply and not args.check:
        print("DRY RUN: use --apply to write changes")
if __name__ == "__main__":
    main()
