#!/usr/bin/env python3
"""Read-only summary of external cron delivery logs from systemd journal.

A delivered HTTP 200 is not proof that a WordPress callback completed.
"""
import argparse
import collections
import json
import subprocess

def summarize(lines):
    counts = collections.defaultdict(lambda: collections.Counter())
    for line in lines:
        try:
            row = json.loads(line)
        except (ValueError, TypeError):
            continue
        site, state = row.get("site"), row.get("state")
        if site and state in ("DELIVERED", "FAILED", "SKIPPED_LOCKED"):
            counts[site][state] += 1
    return {site: dict(counter) for site, counter in sorted(counts.items())}

def main():
    parser = argparse.ArgumentParser()
    parser.add_argument("--since", default="24 hours ago")
    args = parser.parse_args()
    result = subprocess.run(
        ["/usr/bin/journalctl", "-u", "mad4b-cloud-cron-staging.service",
         "--since", args.since, "--no-pager", "-o", "cat"],
        capture_output=True, text=True, timeout=20, check=False)
    if result.returncode:
        raise SystemExit(result.stderr)
    print(json.dumps({"contract": "mad4b.cloud-cron-delivery-summary.v1",
                      "since": args.since, "sites": summarize(result.stdout.splitlines())},
                     ensure_ascii=False, sort_keys=True))

if __name__ == "__main__":
    main()
