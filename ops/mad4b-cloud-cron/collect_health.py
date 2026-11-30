#!/usr/bin/env python3
"""Read-only remote WP-Cron and Action Scheduler sampling over enrolled SSH keys."""
import datetime as dt
import json
import pathlib
import shlex
import subprocess
import sys

ROOT = pathlib.Path("/opt/mad4b-cloud-cron")
SITES = [
    ("all-royal-staging", "hosting-2", "u948953904", "92.113.28.241",
     "/home/u948953904/domains/allroyalegypt.com/public_html/staging"),
    ("etg-staging", "hosting-3", "u783534439", "82.198.227.227",
     "/home/u783534439/domains/egypttourgates.com/public_html/staging"),
]
PHP = r'''$w=$GLOBALS["wpdb"];$t=$w->prefix."actionscheduler_actions";
$exists=$w->get_var($w->prepare("SHOW TABLES LIKE %s",$t));
if($exists!==$t){echo json_encode(array("error"=>"missing_actions_table"));return;}
$now=gmdate("Y-m-d H:i:s");
$q="SELECT status,COUNT(*) AS n FROM ".$t." GROUP BY status";
$counts=array("pending"=>0,"failed"=>0,"complete"=>0);
foreach($w->get_results($q,ARRAY_A) as $r){$counts[$r["status"]]=(int)$r["n"];}
$q="SELECT COUNT(*) AS n,MIN(scheduled_date_gmt) AS oldest FROM ".$t." WHERE status='pending' AND scheduled_date_gmt < '".$now."'";
$due=$w->get_row($q,ARRAY_A);
$cron=0;$max=0;foreach(_get_cron_array() as $ts=>$hooks){if($ts>time())continue;foreach($hooks as $events){foreach($events as $instances){$cron+=count($instances);$max=max($max,time()-$ts);}}}
echo json_encode(array("pending"=>$counts["pending"],"failed"=>$counts["failed"],"complete"=>$counts["complete"],"overdue"=>(int)$due["n"],"oldest_overdue_gmt"=>$due["oldest"],"due_wp_cron"=>$cron,"max_wp_cron_late_seconds"=>$max));'''

def probe(site):
    name, host, user, ip, path = site
    keys = pathlib.Path("/opt/hostinger-shell-mcp/external-targets") / host
    remote = "cd " + shlex.quote(path) + " && wp eval " + shlex.quote(PHP) + " --skip-plugins --skip-themes"
    cmd = ["ssh", "-F", "/dev/null", "-T", "-o", "BatchMode=yes",
           "-o", "IdentitiesOnly=yes", "-o", "StrictHostKeyChecking=yes",
           "-o", "UpdateHostKeys=no", "-o", "UserKnownHostsFile="+str(keys/"known_hosts_verified"),
           "-o", "ConnectTimeout=8", "-i", str(keys/"id_ed25519"),
           "-p", "65002", user+"@"+ip, remote]
    result = subprocess.run(cmd, capture_output=True, text=True, timeout=45, check=False)
    if result.returncode:
        raise RuntimeError("ssh/wp-cli exit "+str(result.returncode)+": "+result.stderr[-200:])
    return json.loads(result.stdout)

def main():
    now = dt.datetime.now(dt.timezone.utc).isoformat()
    out = {"contract": "mad4b.cloud-cron-health.v1", "timestamp": now, "sites": {}}
    previous = {}
    last = ROOT / "health-latest.json"
    if last.exists():
        try: previous = json.loads(last.read_text()).get("sites", {})
        except (ValueError, OSError): pass
    failures = 0
    for site in SITES:
        name = site[0]
        try:
            item = probe(site)
            if "error" in item: raise RuntimeError(item["error"])
            before = previous.get(name, {})
            item["failed_delta"] = max(0, item["failed"]-before["failed"]) if "failed" in before else None
            item["state"] = "LATE" if (item["overdue"] and item["oldest_overdue_gmt"] and
                (dt.datetime.now(dt.timezone.utc) -
                 dt.datetime.strptime(item["oldest_overdue_gmt"], "%Y-%m-%d %H:%M:%S").replace(tzinfo=dt.timezone.utc)).total_seconds() > 600) else "OK"
            out["sites"][name] = item
        except (ValueError, RuntimeError, OSError, subprocess.TimeoutExpired) as exc:
            out["sites"][name] = {"state": "ERROR", "error": str(exc)[:250]}
            failures += 1
    with (ROOT/"health-history.jsonl").open("a") as f:
        f.write(json.dumps(out, sort_keys=True)+"\n")
    last.write_text(json.dumps(out, sort_keys=True, indent=2)+"\n")
    print(json.dumps(out, sort_keys=True))
    return 1 if failures else 0

if __name__ == "__main__":
    sys.exit(main())
