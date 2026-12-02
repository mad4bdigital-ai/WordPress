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
    parser.add_argument("--apply", action="store_true")
    args = parser.parse_args()
    import importlib.util
    spec = importlib.util.spec_from_file_location("plugin_release_gate", pathlib.Path(__file__).with_name("plugin_release_gate.py"))
    gate = importlib.util.module_from_spec(spec)
    spec.loader.exec_module(gate)
    head = "HEAD"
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
        main_path = pathlib.Path(main)
        original = main_path.read_text()
        revised, count = HEADER.subn(lambda m: m.group(1)+target+m.group(3), original, count=1)
        if count != 1:
            raise SystemExit(f"{slug}: cannot synchronize header")
        changes.append((main_path, revised, target))
        runtime = ROOT / slug / "MAD4B-RUNTIME-BUILD.txt"
        if runtime.is_file():
            body = runtime.read_text()
            if re.search(r"(?m)^release=", body):
                changes.append((runtime, re.sub(r"(?m)^release=.*$", "release="+target, body, count=1), target))
    for path, data, target in changes:
        print(f"{path}: {target}")
        if args.apply:
            path.write_text(data)
    if not args.apply:
        print("DRY RUN: use --apply to write changes")
if __name__ == "__main__":
    main()
