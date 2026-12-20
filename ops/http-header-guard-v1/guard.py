#!/usr/bin/env python3
"""Public HTTP header regression monitor. Never retain response headers or cookies."""
import concurrent.futures, datetime, json, os, re, subprocess, sys, time
from urllib.parse import urlsplit
from pathlib import Path

SITES = {
    "wayfatours": ("https://wayfatours.com", "nginx-guxhp9y6vgh7oouuw8plxrlr"),
    "central": ("https://tours.dev.mad4b.com", "nginx-wkgtkzta35wkkgouwt6ruljc"),
    "tourism": ("https://tourism.almallahgroup-mg.com", "wordpress-rsh9p9mdpokng5usnfupoyf9"),
    "are-staging": ("https://staging.allroyalegypt.com", None),
    "etg-staging": ("https://staging.egypttourgates.com", None),
}
ROUTES = ("/wp-login.php", "/wp-admin/post.php", "/wp-json/", "/es/wp-json/")
STATE = Path("/var/lib/mad4b/http-header-guard-v1/state.json")

def classify(status, size):
    if status == 0 or status >= 500 or size >= 24576:
        return "FAIL"
    if status >= 400 or size >= 8192:
        return "WARN"
    return "PASS"

def probe(item):
    site, base, route = item
    try:
        p = subprocess.run(
            ["curl", "--silent", "--show-error", "--location", "--max-redirs", "4",
             "--connect-timeout", "8", "--max-time", "25", "--output", os.devnull,
             "--dump-header", "-", "--write-out", "\nMAD4B_RESULT %{http_code} %{size_header} %{time_total}", base + route],
            capture_output=True, text=True, timeout=30)
        raw_headers, metrics = p.stdout.rsplit("MAD4B_RESULT ", 1)
        cookie_count = sum(1 for line in raw_headers.splitlines() if line.lower().startswith("set-cookie:"))
        fields = metrics.split()
        status, size = int(fields[0]), int(fields[1])
        if p.returncode: status = 0
        return {"site": site, "route": route, "status": status, "header_bytes": size, "set_cookie_count": cookie_count,
                "result": classify(status, size)}
    except (ValueError, IndexError, subprocess.TimeoutExpired, OSError):
        return {"site": site, "route": route, "status": 0, "header_bytes": 0, "result": "FAIL"}

def resolve_nginx(site):
    host = urlsplit(SITES[site][0]).hostname
    ids = subprocess.check_output(["docker", "ps", "-q"], text=True).split()
    if not ids: raise ValueError("no running containers")
    docs = json.loads(subprocess.check_output(["docker", "inspect", *ids], text=True))
    matches = []
    for d in docs:
        labels = d["Config"].get("Labels") or {}
        routes = [v for k, v in labels.items() if k.endswith(".rule")]
        if "nginx" in d["Config"]["Image"].lower() and any(host in str(v) for v in routes):
            matches.append(d["Name"].lstrip("/"))
    if len(matches) != 1: raise ValueError("ambiguous nginx")
    return matches[0]

def nginx_checks(site, container):
    result = {"site": site}
    try:
        container = resolve_nginx(site)
    except (ValueError, OSError, subprocess.SubprocessError):
        return {"site": site, "buffer_config": "FAIL", "oversized_header_errors": -1}
    try:
        p = subprocess.run(["docker", "exec", container, "nginx", "-T"],
                           capture_output=True, text=True, timeout=15)
        if p.returncode: raise ValueError()
        config = p.stdout
        sizes = re.findall(r"\bfastcgi_buffer_size\s+(\d+)([kKmM]?)\s*;", config)
        values = [int(n) * {"": 1, "k": 1024, "m": 1048576}[u.lower()] for n, u in sizes]
        result["buffer_config"] = "PASS" if values and min(values) >= 32768 else "FAIL"
    except (ValueError, OSError, subprocess.TimeoutExpired):
        result["buffer_config"] = "FAIL"
    try:
        proc = subprocess.Popen(["docker", "logs", "--since", "6m", container],
                                stdout=subprocess.PIPE, stderr=subprocess.STDOUT)
        count = 0
        for line in proc.stdout:
            if b"upstream sent too big header" in line: count += 1
        result["oversized_header_errors"] = count if proc.wait(timeout=15) == 0 else -1
    except (OSError, subprocess.TimeoutExpired):
        result["oversized_header_errors"] = -1
    return result

def self_test():
    assert classify(200, 500) == "PASS"
    assert classify(200, 9000) == "WARN"
    assert classify(502, 500) == "FAIL"
    assert classify(0, 0) == "FAIL"
    assert classify(200, 24576) == "FAIL"
    assert classify(404, 500) == "WARN"
    print("SELF_TEST PASS")

def main():
    if "--self-test" in sys.argv:
        self_test()
        return 0
    self_test()
    items = [(name, data[0], route) for name, data in SITES.items() for route in ROUTES]
    with concurrent.futures.ThreadPoolExecutor(max_workers=5) as pool:
        probes = list(pool.map(probe, items))
    nginx = [nginx_checks(name, data[1]) for name, data in SITES.items() if data[1]]
    failed = any(p["result"] == "FAIL" for p in probes) or any(
        n["buffer_config"] != "PASS" or n["oversized_header_errors"] != 0 for n in nginx)
    now = int(time.time())
    try: old = json.loads(STATE.read_text())
    except (OSError, ValueError): old = {}
    last_alert = int(old.get("last_alert_unix", 0))
    alert = failed and (not old.get("failed", False) or now - last_alert >= 3600)
    report = {"utc": datetime.datetime.now(datetime.timezone.utc).isoformat(),
              "failed": failed, "probes": probes, "nginx": nginx,
              "last_alert_unix": now if alert else last_alert}
    STATE.parent.mkdir(parents=True, exist_ok=True)
    tmp = STATE.with_suffix(".tmp")
    tmp.write_text(json.dumps(report, indent=2) + "\n")
    os.replace(tmp, STATE)
    for p in probes:
        print(json.dumps(p, separators=(",", ":")))
    for n in nginx:
        print(json.dumps(n, separators=(",", ":")))
    print("HEADER_GUARD", "FAIL" if failed else "PASS", "alert" if alert else "observed")
    return 1 if alert else 0

if __name__ == "__main__":
    sys.exit(main())

