#!/usr/bin/env python3
"""Dynamic fleet HTML cache pre-warmer (mobile + desktop) driven by fleet_sites_registry.json.

Zero hardcoded hostnames. Zero purge_all/flushall. Strictly GET-only warm requests.
"""
from __future__ import annotations

import argparse
import json
import pathlib
import subprocess
import sys

REGISTRY = pathlib.Path(__file__).resolve().parent / "fleet_sites_registry.json"
USER_AGENTS = {
    "mobile": "Mozilla/5.0 (Linux; Android 11; moto g power (2022)) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/119.0.0.0 Mobile Safari/537.36",
    "desktop": "Mozilla/5.0 (Macintosh; Intel Mac OS X 10_15_7) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/120.0.0.0 Safari/537.36",
}


def load_sites(filter_keys: set[str], transport_filter: str | None) -> list[dict]:
    data = json.loads(REGISTRY.read_text(encoding="utf-8"))
    sites = data.get("sites") if isinstance(data, dict) else data
    out = []
    for s in (sites or []):
        if not s.get("enabled", True):
            continue
        if filter_keys and s.get("key") not in filter_keys:
            continue
        if transport_filter and s.get("transport") != transport_filter:
            continue
        if s.get("origin"):
            out.append(s)
    return out


def warm_url(url: str, device: str, timeout: int = 20) -> dict:
    ua = USER_AGENTS[device]
    cmd = [
        "curl", "-sS", "-L", f"--max-time", str(timeout),
        "-o", "/dev/null", "-D", "-",
        "-A", ua,
        "-w", "\n__METRICS__ code=%{http_code} ttfb=%{time_starttransfer} total=%{time_total} size=%{size_download}\n",
        url,
    ]
    r = subprocess.run(cmd, capture_output=True, text=True)
    headers: dict[str, str] = {}
    metrics: dict[str, str] = {}
    for line in r.stdout.splitlines():
        if line.startswith("__METRICS__ "):
            for part in line[12:].split():
                if "=" in part:
                    k, v = part.split("=", 1)
                    metrics[k] = v
        elif ":" in line:
            k, v = line.split(":", 1)
            headers[k.strip().lower()] = v.strip()
    return {
        "device": device,
        "url": url,
        "http_code": int(metrics.get("code") or 0),
        "ttfb_ms": round(float(metrics.get("ttfb") or 0.0) * 1000, 1),
        "total_ms": round(float(metrics.get("total") or 0.0) * 1000, 1),
        "size_bytes": int(float(metrics.get("size") or 0)),
        "preset_cache": headers.get("x-mad4b-preset-cache", ""),
        "cache_lifecycle": headers.get("x-mad4b-cache-lifecycle", ""),
        "cache_control": headers.get("cache-control", ""),
        "ok": r.returncode == 0 and int(metrics.get("code") or 0) == 200,
    }


def main() -> int:
    ap = argparse.ArgumentParser(description="MAD4B dynamic fleet cache pre-warmer")
    ap.add_argument("--site", action="append", default=[], help="Filter by registry site key")
    ap.add_argument("--transport", default="", help="Optional transport filter (docker, ssh, http_only)")
    ap.add_argument("--double-pass", action="store_true", help="Warm twice to verify HIT TTFB")
    args = ap.parse_args()

    sites = load_sites(set(args.site), args.transport or None)
    results = []
    for s in sites:
        base = s["origin"].rstrip("/") + "/"
        entry = {"key": s["key"], "domain": s.get("domain"), "checks": []}
        for dev in ("mobile", "desktop"):
            first = warm_url(base, dev)
            if args.double_pass:
                second = warm_url(base, dev)
                entry["checks"].append({"pass1": first, "pass2": second})
            else:
                entry["checks"].append({"pass1": first})
        results.append(entry)

    all_ok = all(
        c.get("pass2", c["pass1"])["ok"]
        for r in results
        for c in r["checks"]
    )
    print(json.dumps({"ok": all_ok, "sites_warmed": len(results), "results": results}, ensure_ascii=False, indent=2))
    return 0 if all_ok else 1


if __name__ == "__main__":
    raise SystemExit(main())
