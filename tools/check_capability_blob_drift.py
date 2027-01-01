#!/usr/bin/env python3
"""Read-only detector for exact Git blob drift against capability-coverage.json.

Never auto-approves arbitrary code changes (preserves CI-only human/reviewer gates);
reports every tracked path whose HEAD blob is not yet recorded in reviewed_changes.
"""
import json
import subprocess
import sys
from pathlib import Path

ROOT = Path(__file__).resolve().parents[1]
LEDGER = ROOT / "governance/production-readiness/capability-coverage.json"


def main() -> int:
    data = json.loads(LEDGER.read_text(encoding="utf-8"))
    by_path: dict[str, set[str]] = {}
    for entry in data.get("reviewed_changes", []):
        p = entry.get("path")
        sha = entry.get("source_blob_sha")
        if p and sha:
            by_path.setdefault(p, set()).add(sha)

    drifted = []
    for p in sorted(by_path):
        full = ROOT / p
        if not full.exists():
            continue
        r = subprocess.run(
            ["git", "rev-parse", f"HEAD:{p}"],
            cwd=ROOT,
            capture_output=True,
            text=True,
        )
        if r.returncode != 0:
            continue
        head_sha = r.stdout.strip()
        if head_sha not in by_path[p]:
            drifted.append((p, head_sha))

    if not drifted:
        print(f"PASS: 0 blob drifts across {len(by_path)} tracked paths.")
        return 0

    print(f"DRIFT: {len(drifted)}/{len(by_path)} tracked paths lack exact HEAD blob review:")
    for p, sha in drifted:
        print(f"  - {p} (HEAD blob: {sha[:12]})")
    return 1


if __name__ == "__main__":
    raise SystemExit(main())
