#!/usr/bin/env python3
import pathlib
import subprocess
import sys
import time

BACKUP_ROOT = pathlib.Path("/data/coolify/recovery/redis-auto")
MAX_AGE_SECONDS = 26 * 3600

def inspect(root=BACKUP_ROOT, now=None):
    now = time.time() if now is None else now
    valid = []
    invalid = 0

    if root.is_symlink() or not root.is_dir():
        return "BACKUP_DIRECTORY_MISSING", 0, 0

    for bundle in root.glob("coolify-redis-*.complete"):
        if bundle.is_symlink() or not bundle.is_dir():
            invalid += 1
            continue

        encrypted = list(bundle.glob("*.rdb.age"))
        checksums = list(bundle.glob("*.rdb.age.sha256"))

        if len(encrypted) != 1 or len(checksums) != 1:
            invalid += 1
            continue

        if encrypted[0].is_symlink() or checksums[0].is_symlink():
            invalid += 1
            continue

        result = subprocess.run(
            ["sha256sum", "-c", checksums[0].name],
            cwd=bundle,
            capture_output=True,
            text=True,
            timeout=30,
        )

        if result.returncode != 0:
            invalid += 1
            continue

        age = now - bundle.stat().st_mtime
        if age < -300:
            invalid += 1
            continue

        valid.append(age)

    if not valid:
        return "NO_VALID_BACKUP", 0, invalid

    if min(valid) > MAX_AGE_SECONDS:
        return "BACKUP_STALE", len(valid), invalid

    return "PASS", len(valid), invalid

def main():
    status, valid, invalid = inspect()
    print(f"BACKUP_FRESHNESS={status}")
    print(f"VALID_BUNDLES={valid}")
    print(f"INVALID_BUNDLES={invalid}")
    sys.exit(0 if status == "PASS" else 1)

if __name__ == "__main__":
    main()
