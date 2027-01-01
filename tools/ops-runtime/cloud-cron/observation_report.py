#!/usr/bin/env python3
"""Summarize recorded health evidence without claiming 24h coverage prematurely."""
import argparse
import datetime as dt
import json
from pathlib import Path

def summarize(rows, minimum_hours=24):
    valid = sorted((r for r in rows if isinstance(r, dict) and "timestamp" in r), key=lambda x:x["timestamp"])
    if not valid:
        return {"state":"NO_EVIDENCE"}
    first = dt.datetime.fromisoformat(valid[0]["timestamp"])
    last = dt.datetime.fromisoformat(valid[-1]["timestamp"])
    hours = round((last-first).total_seconds()/3600, 2)
    names = sorted(set().union(*(r.get("sites", {}).keys() for r in valid)))
    sites = {}
    for name in names:
        samples = [r.get("sites", {}).get(name, {}) for r in valid]
        errors = sum(x.get("state") == "ERROR" for x in samples)
        late = sum(x.get("state") == "LATE" for x in samples)
        max_overdue = max((int(x.get("overdue", 0)) for x in samples), default=0)
        failed_increases = sum(int(x.get("failed_delta") or 0) for x in samples)
        completed = [int(x["complete"]) for x in samples if "complete" in x]
        sites[name] = {"samples":len(samples),"errors":errors,"late_samples":late,
                       "max_overdue":max_overdue,"new_failures_observed":failed_increases,
                       "completed_growth":completed[-1]-completed[0] if completed else None}
    return {"contract":"mad4b.cloud-cron-observation.v1",
            "first":valid[0]["timestamp"],"last":valid[-1]["timestamp"],
            "observed_hours":hours,"required_hours":minimum_hours,
            "ready_for_24h_review":hours >= minimum_hours and all(
                x["errors"] == 0 and x["late_samples"] == 0 for x in sites.values()),
            "sites":sites}

def main():
    p=argparse.ArgumentParser()
    p.add_argument("--history",default="/opt/mad4b-cloud-cron/health-history.jsonl")
    p.add_argument("--minimum-hours",type=float,default=24)
    p.add_argument("--since",help="UTC ISO8601 start of acceptance window")
    a=p.parse_args()
    rows=[json.loads(line) for line in Path(a.history).read_text().splitlines() if line.strip()]
    if a.since:
        cutoff=dt.datetime.fromisoformat(a.since.replace("Z","+00:00"))
        if cutoff.tzinfo is None:
            p.error("--since must include timezone")
        rows=[r for r in rows if dt.datetime.fromisoformat(r["timestamp"])>=cutoff]
    result=summarize(rows,a.minimum_hours)
    result["window_since"]=a.since
    print(json.dumps(result,sort_keys=True))

if __name__=="__main__":
    main()
