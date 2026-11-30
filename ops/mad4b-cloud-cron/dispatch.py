#!/usr/bin/env python3
"""Wake up native WordPress Cron on explicitly configured remote sites.

This does not execute Bit Flows directly or replace Action Scheduler.
Production targets must be enabled separately after staging acceptance.
"""
import argparse
import fcntl
import json
import pathlib
import subprocess
import time

BASE = pathlib.Path("/opt/mad4b-cloud-cron")
CONFIG = BASE / "sites.json"

def dispatch(environment, dry_run=False):
    data = json.loads(CONFIG.read_text())
    if data.get("contract") != "mad4b.cloud-cron-sites.v1":
        raise ValueError("Unexpected cloud cron config contract")
    sites = data["sites"]
    failed = False
    for site in sites:
        if site["environment"] != environment or not site.get("enabled", False):
            continue
        name = site["id"]
        url = site["url"].rstrip("/") + "/wp-cron.php?doing_wp_cron"
        if dry_run:
            print(json.dumps({"site": name, "state": "DRY_RUN", "url": url}), flush=True)
            continue
        with (BASE / (name + ".lock")).open("a") as lock:
            try:
                fcntl.flock(lock, fcntl.LOCK_EX | fcntl.LOCK_NB)
            except BlockingIOError:
                print(json.dumps({"site": name, "state": "SKIPPED_LOCKED"}), flush=True)
                continue
            started = time.monotonic()
            result = subprocess.run(
                ["/usr/bin/curl", "--fail", "--silent", "--show-error",
                 "--location", "--max-redirs", "2", "--connect-timeout", "8",
                 "--max-time", "45", "--output", "/dev/null",
                 "--write-out", "%{http_code}", url],
                capture_output=True, text=True, timeout=50, check=False,
            )
            print(json.dumps({
                "site": name,
                "state": "DELIVERED" if result.returncode == 0 else "FAILED",
                "http": result.stdout.strip(),
                "exit_code": result.returncode,
                "seconds": round(time.monotonic() - started, 2),
                "error": result.stderr.strip()[:300],
            }), flush=True)
            failed |= result.returncode != 0
    return 1 if failed else 0

if __name__ == "__main__":
    parser = argparse.ArgumentParser()
    parser.add_argument("--environment", required=True, choices=["staging", "production"])
    parser.add_argument("--dry-run", action="store_true")
    args = parser.parse_args()
    raise SystemExit(dispatch(args.environment, args.dry_run))
