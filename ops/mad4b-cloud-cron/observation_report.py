#!/usr/bin/env python3
"""Summarize recorded health evidence without claiming 24h coverage prematurely."""
import argparse
import datetime as dt
import json
from pathlib import Path

def summarize(rows, minimum_hours=24, max_gap_seconds=900):
    if minimum_hours <= 0 or max_gap_seconds <= 0:
        raise ValueError("Observation thresholds must be positive")
    valid = []
    for row in rows:
        if not isinstance(row, dict) or not isinstance(row.get("sites"), dict):
            return {"state": "INVALID_EVIDENCE", "ready_for_24h_review": False}
        try:
            stamp = dt.datetime.fromisoformat(row["timestamp"])
            if stamp.tzinfo is None:
                raise ValueError("Missing timezone")
        except (KeyError, TypeError, ValueError):
            return {"state": "INVALID_EVIDENCE", "ready_for_24h_review": False}
        valid.append((stamp, row["sites"]))
    if not valid:
        return {"state": "NO_EVIDENCE", "ready_for_24h_review": False}
    valid.sort(key=lambda item: item[0])
    first, last = valid[0][0], valid[-1][0]
    seconds = (last - first).total_seconds()
    largest_gap = max(((b[0] - a[0]).total_seconds() for a, b in zip(valid, valid[1:])), default=0)
    names = sorted(set().union(*(sites.keys() for _, sites in valid)))
    sites = {}
    for name in names:
        samples = [row.get(name) for _, row in valid]
        missing = sum(not isinstance(x, dict) or x.get("state") not in ("OK", "ERROR", "LATE") for x in samples)
        samples = [x for x in samples if isinstance(x, dict)]
        errors = sum(x.get("state") == "ERROR" for x in samples)
        late = sum(x.get("state") == "LATE" for x in samples)
        try:
            max_overdue = max((int(x.get("overdue", 0)) for x in samples), default=0)
            failed_increases = sum(int(x.get("failed_delta") or 0) for x in samples)
            completed = [int(x["complete"]) for x in samples if "complete" in x]
        except (TypeError, ValueError):
            return {"state": "INVALID_EVIDENCE", "ready_for_24h_review": False}
        sites[name] = {"samples": len(samples), "missing_samples": missing, "errors": errors,
                       "late_samples": late, "max_overdue": max_overdue,
                       "new_failures_observed": failed_increases,
                       "completed_growth": completed[-1]-completed[0] if completed else None}
    return {"contract": "mad4b.cloud-cron-observation.v1",
            "first": first.isoformat(), "last": last.isoformat(),
            "observed_hours": round(seconds/3600, 2), "required_hours": minimum_hours,
            "max_observed_gap_seconds": largest_gap, "allowed_gap_seconds": max_gap_seconds,
            "ready_for_24h_review": bool(sites) and seconds >= minimum_hours*3600
                and largest_gap <= max_gap_seconds and all(
                    x["missing_samples"] == 0 and x["errors"] == 0 and x["late_samples"] == 0
                    for x in sites.values()),
            "sites": sites}

def main():
    p=argparse.ArgumentParser()
    p.add_argument("--history",default="/opt/mad4b-cloud-cron/health-history.jsonl")
    p.add_argument("--minimum-hours",type=float,default=24)
    p.add_argument("--max-gap-seconds",type=int,default=900,help="Maximum allowed interval between health samples")
    p.add_argument("--since",help="UTC ISO8601 start of acceptance window")
    a=p.parse_args()
    rows=[json.loads(line) for line in Path(a.history).read_text().splitlines() if line.strip()]
    if a.since:
        cutoff=dt.datetime.fromisoformat(a.since.replace("Z","+00:00"))
        if cutoff.tzinfo is None:
            p.error("--since must include timezone")
        rows=[r for r in rows if dt.datetime.fromisoformat(r["timestamp"])>=cutoff]
    result=summarize(rows,a.minimum_hours,a.max_gap_seconds)
    result["window_since"]=a.since
    print(json.dumps(result,sort_keys=True))

if __name__=="__main__":
    main()
