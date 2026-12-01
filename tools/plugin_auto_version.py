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
        if not main:
            raise SystemExit(f"{slug}: no numeric plugin main header; manual review required")
        if old and NUMERIC.fullmatch(old):
            parts = tuple(map(int, old.split(".")))
            minimum = f"{parts[0]}.{parts[1]}.{parts[2]+1}"
        elif old:
            raise SystemExit(f"{slug}: historical version {old} is nonnumeric; explicit migration required")
        else:
            minimum = current
        if not minimum:
            raise SystemExit(f"{slug}: missing version")
        target = max((current, minimum), key=lambda x: tuple(map(int, x.split("."))))
        if old and tuple(map(int, target.split("."))) <= tuple(map(int, old.split("."))):
            raise SystemExit(f"{slug}: no increase")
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
