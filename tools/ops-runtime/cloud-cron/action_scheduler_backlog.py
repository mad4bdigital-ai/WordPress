#!/usr/bin/env python3
"""Read-only Action Scheduler backlog probe via an existing remote WP-CLI channel.

Run the SQL below with WP-CLI using WordPress's resolved table prefix. This
module only parses and classifies JSON snapshots, so no DB credentials are
stored on the VPS and no new remote execution pathway is introduced.
"""
import argparse
import datetime as dt
import json
import sys

def assess(snapshot, now=None, threshold_seconds=600):
    now = now or dt.datetime.now(dt.timezone.utc)
    pending = int(snapshot["pending"])
    overdue = int(snapshot["overdue"])
    failed = int(snapshot["failed"])
    oldest = snapshot.get("oldest_overdue_gmt")
    age = None
    if oldest:
        ts = dt.datetime.fromisoformat(oldest.replace(" ", "T")).replace(tzinfo=dt.timezone.utc)
        age = max(0, int((now - ts).total_seconds()))
    return {
        "pending": pending, "overdue": overdue, "failed_total": failed,
        "oldest_overdue_age_seconds": age,
        "state": "LATE" if age is not None and age > threshold_seconds else "OK",
    }

def main():
    parser = argparse.ArgumentParser()
    parser.add_argument("--threshold-seconds", type=int, default=600)
    args = parser.parse_args()
    payload = json.load(sys.stdin)
    print(json.dumps({"contract": "mad4b.action-scheduler-backlog.v1",
                      "sites": {key: assess(value, threshold_seconds=args.threshold_seconds)
                                for key, value in payload["sites"].items()}}, sort_keys=True))

if __name__ == "__main__":
    main()
