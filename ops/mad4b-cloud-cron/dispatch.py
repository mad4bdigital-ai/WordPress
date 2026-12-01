#!/usr/bin/env python3
"""Bounded HTTPS wake-up of native WordPress cron on configured sites."""
import argparse
import fcntl
import ipaddress
import json
import pathlib
import re
import subprocess
import time
from urllib.parse import urlsplit

BASE = pathlib.Path("/opt/mad4b-cloud-cron")
CONFIG = BASE / "sites.json"
SITE_ID = re.compile(r"^[a-z0-9][a-z0-9-]{0,62}$")

def validate(data):
    if data.get("contract") != "mad4b.cloud-cron-sites.v1":
        raise ValueError("Unexpected cloud cron config contract")
    sites = data.get("sites")
    if not isinstance(sites, list):
        raise ValueError("Missing site list")
    seen = set()
    for site in sites:
        if not isinstance(site, dict):
            raise ValueError("Invalid site entry")
        name = site.get("id")
        if not isinstance(name, str) or not SITE_ID.fullmatch(name) or name in seen:
            raise ValueError("Invalid or duplicate site id")
        seen.add(name)
        if site.get("environment") not in ("staging", "production"):
            raise ValueError("Invalid environment")
        if type(site.get("enabled")) is not bool:
            raise ValueError("Enabled must be boolean")
        url = site.get("url")
        if not isinstance(url, str):
            raise ValueError("Invalid URL")
        parsed = urlsplit(url)
        if (parsed.scheme != "https" or not parsed.hostname or parsed.username
                or parsed.password or parsed.port not in (None, 443)
                or parsed.query or parsed.fragment or parsed.path not in ("", "/")):
            raise ValueError("Site URL must be HTTPS origin only")
        host = parsed.hostname
        if host == "localhost" or host.endswith(".localhost") or host.endswith(".local"):
            raise ValueError("Local host forbidden")
        try:
            ipaddress.ip_address(host)
        except ValueError:
            if not re.fullmatch(r"[a-z0-9.-]+", host) or "." not in host:
                raise ValueError("Invalid hostname")
        else:
            raise ValueError("IP literals forbidden")
    return sites

def dispatch(environment, dry_run=False, base=BASE, runner=subprocess.run):
    sites = validate(json.loads((base / "sites.json").read_text()))
    failed = False
    for site in sites:
        if site["environment"] != environment or not site["enabled"]:
            continue
        name = site["id"]
        url = site["url"].rstrip("/") + "/wp-cron.php?doing_wp_cron"
        if dry_run:
            print(json.dumps({"site": name, "state": "DRY_RUN", "url": url}), flush=True)
            continue
        with (base / (name + ".lock")).open("a") as lock:
            try:
                fcntl.flock(lock, fcntl.LOCK_EX | fcntl.LOCK_NB)
            except BlockingIOError:
                print(json.dumps({"site": name, "state": "SKIPPED_LOCKED"}), flush=True)
                continue
            started = time.monotonic()
            attempts = 0
            try:
                result = runner(
                    ["/usr/bin/curl", "--fail", "--silent", "--show-error",
                     "--proto", "=https", "--connect-timeout", "8",
                     "--max-time", "45", "--output", "/dev/null",
                     "--write-out", "%{http_code}", url],
                    capture_output=True, text=True, timeout=50, check=False,
                )
                attempts = 1
                code, http, error = result.returncode, result.stdout.strip(), result.stderr.strip()[:300]
                if code == 0 and http == "307":
                    time.sleep(1)
                    result = runner(
                        ["/usr/bin/curl", "--fail", "--silent", "--show-error",
                         "--proto", "=https", "--connect-timeout", "8",
                         "--max-time", "20", "--output", "/dev/null",
                         "--write-out", "%{http_code}", url],
                        capture_output=True, text=True, timeout=25, check=False,
                    )
                    attempts = 2
                    code, http, error = result.returncode, result.stdout.strip(), result.stderr.strip()[:300]
            except subprocess.TimeoutExpired:
                code, http, error = 124, "", "DISPATCH_TIMEOUT"
            print(json.dumps({
                "site": name, "state": "DELIVERED" if code == 0 and http == "200" else "FAILED",
                "http": http, "exit_code": code, "attempts": attempts,
                "seconds": round(time.monotonic() - started, 2),
                "error": error,
            }), flush=True)
            failed |= code != 0 or http != "200"
    return 1 if failed else 0

if __name__ == "__main__":
    parser = argparse.ArgumentParser()
    parser.add_argument("--environment", required=True, choices=["staging", "production"])
    parser.add_argument("--dry-run", action="store_true")
    args = parser.parse_args()
    raise SystemExit(dispatch(args.environment, args.dry_run))
