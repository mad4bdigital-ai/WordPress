#!/usr/bin/env python3
"""Reconcile Tours.dev public HTML epoch from original verified release receipts.

Only root-owned, terminal APPLIED_VERIFIED receipts for the exact enrolled
Tours.dev staging identity can rotate the Nginx HTML epoch. CSS/JS-only
releases are ignored. This worker never changes WordPress data or Redis.
"""
from __future__ import annotations
import argparse, fcntl, hashlib, json, os, re, shutil, subprocess, tempfile
from pathlib import Path

CONTRACT = "mad4b.company-code-release.receipt.v1"
SITE = "tours-central"
ENV = "staging"
SITE_UUID = "e5e64bca-ed62-48d2-b2b3-dff693cd702a"
BEGIN = "# MAD4B_PUBLIC_HTML_GLOBAL_EPOCH_V1 BEGIN"
END = "# MAD4B_PUBLIC_HTML_GLOBAL_EPOCH_V1 END"
TOKEN = re.compile(r'(?m)(default\s+")\|gc[a-zA-Z0-9_-]+(";)')
RELEVANT = re.compile(r"^wp-content/(?:mu-plugins|plugins|themes)/.+\.(?:php|js|mjs)$", re.I)

class Denied(RuntimeError): pass

def sha(data: bytes) -> str:
    return hashlib.sha256(data).hexdigest()

def load_receipt(path: Path) -> dict:
    st = path.lstat()
    if not path.is_file() or path.is_symlink() or st.st_uid != 0 or st.st_mode & 0o077:
        raise Denied("RECEIPT_NOT_PRIVATE_ROOT_FILE")
    if st.st_size > 1_000_000:
        raise Denied("RECEIPT_TOO_LARGE")
    d = json.loads(path.read_text())
    if d.get("contract") != CONTRACT or d.get("state") != "APPLIED_VERIFIED":
        raise Denied("RECEIPT_NOT_TERMINAL_APPLIED_VERIFIED")
    if (d.get("company"), d.get("environment"), d.get("site_uuid")) != (SITE, ENV, SITE_UUID):
        raise Denied("RECEIPT_TARGET_IDENTITY_MISMATCH")
    if not re.fullmatch(r"[a-f0-9]{32}", str(d.get("nonce", ""))) or path.name != d.get("nonce") + ".json":
        raise Denied("RECEIPT_NONCE_INVALID")
    return d

def load_plan(path: Path, receipt: dict) -> dict:
    plan_sha = receipt.get("plan_sha256")
    if not isinstance(plan_sha, str) or not re.fullmatch(r"[a-f0-9]{64}", plan_sha):
        raise Denied("RECEIPT_PLAN_SHA_INVALID")
    plan_path = path / (plan_sha + ".json")
    st = plan_path.lstat()
    if not plan_path.is_file() or plan_path.is_symlink() or st.st_uid != 0 or st.st_mode & 0o077 or st.st_size > 2_000_000:
        raise Denied("PINNED_PLAN_NOT_PRIVATE_ROOT_FILE")
    plan = json.loads(plan_path.read_text())
    if plan.get("contract") != "mad4b.company-code-release.plan.v1" or plan.get("plan_sha256") != plan_sha:
        raise Denied("PINNED_PLAN_CONTRACT_MISMATCH")
    stored = dict(plan); stored.pop("plan_sha256", None); stored.pop("changed_count", None)
    canonical = json.dumps(stored, ensure_ascii=False, sort_keys=True, separators=(",", ":")).encode()
    if sha(canonical) != plan_sha:
        raise Denied("PINNED_PLAN_DIGEST_MISMATCH")
    for key in ("company", "environment", "site_uuid"):
        if plan.get(key) != receipt.get(key):
            raise Denied("RECEIPT_PLAN_SCOPE_MISMATCH:" + key)
    files = plan.get("files")
    if not isinstance(files, list) or not files or any(not isinstance(x, dict) or not isinstance(x.get("target"), str) for x in files):
        raise Denied("PINNED_PLAN_FILE_LIST_INVALID")
    return plan

def needs_html_epoch(plan: dict) -> bool:
    return any(RELEVANT.fullmatch(x["target"]) for x in plan["files"])

def rotate_config(path: Path, token: str, *, apply: bool) -> dict:
    st = path.lstat()
    if not path.is_file() or path.is_symlink() or st.st_uid != 0 or st.st_mode & 0o022:
        raise Denied("NGINX_CONFIG_NOT_TRUSTED")
    old = path.read_bytes()
    text = old.decode("utf-8")
    if text.count(BEGIN) != 1 or text.count(END) != 1 or text.index(BEGIN) > text.index(END):
        raise Denied("GLOBAL_EPOCH_BLOCK_INVALID")
    block = text[text.index(BEGIN):text.index(END) + len(END)]
    if len(TOKEN.findall(block)) != 1:
        raise Denied("GLOBAL_EPOCH_TOKEN_INVALID")
    new_block = TOKEN.sub(lambda m: m.group(1) + "|" + token + m.group(2), block)
    new = text.replace(block, new_block, 1).encode()
    if not apply:
        return {"status": "WOULD_ROTATE" if new != old else "ALREADY_CURRENT", "old_sha256": sha(old), "new_sha256": sha(new), "token": token}
    if new == old:
        return {"status": "ALREADY_CURRENT", "old_sha256": sha(old), "new_sha256": sha(new), "token": token}
    fd, tmp = tempfile.mkstemp(prefix=".nginx-epoch-", dir=str(path.parent))
    try:
        with os.fdopen(fd, "wb") as f:
            f.write(new); f.flush(); os.fsync(f.fileno())
        os.chmod(tmp, st.st_mode & 0o777); os.chown(tmp, st.st_uid, st.st_gid)
        os.replace(tmp, path)
        test = subprocess.run(["/usr/bin/docker", "exec", "nginx-wkgtkzta35wkkgouwt6ruljc", "nginx", "-t"], capture_output=True, text=True, timeout=20)
        if test.returncode:
            path.write_bytes(old)
            raise Denied("NGINX_CONFIG_TEST_FAILED:" + test.stderr[-160:])
        reload = subprocess.run(["/usr/bin/docker", "exec", "nginx-wkgtkzta35wkkgouwt6ruljc", "nginx", "-s", "reload"], capture_output=True, text=True, timeout=20)
        if reload.returncode:
            path.write_bytes(old)
            subprocess.run(["/usr/bin/docker", "exec", "nginx-wkgtkzta35wkkgouwt6ruljc", "nginx", "-s", "reload"], capture_output=True, timeout=20)
            raise Denied("NGINX_RELOAD_FAILED:" + reload.stderr[-160:])
        verify = subprocess.run(["/usr/bin/docker", "exec", "nginx-wkgtkzta35wkkgouwt6ruljc", "sh", "-lc", "nginx -T 2>&1 | grep -F -- " + token], capture_output=True, text=True, timeout=20)
        if verify.returncode:
            path.write_bytes(old)
            subprocess.run(["/usr/bin/docker", "exec", "nginx-wkgtkzta35wkkgouwt6ruljc", "nginx", "-s", "reload"], capture_output=True, timeout=20)
            raise Denied("NGINX_EPOCH_READBACK_FAILED")
        return {"status": "ROTATED_VERIFIED", "old_sha256": sha(old), "new_sha256": sha(new), "token": token}
    finally:
        Path(tmp).unlink(missing_ok=True)

def process(receipts: Path, plans: Path, state: Path, config: Path, *, apply: bool) -> dict:
    for p in (receipts, plans, state):
        if p.is_symlink() or not p.is_dir() or p.stat().st_uid != 0 or p.stat().st_mode & 0o077:
            raise Denied("STATE_OR_RECEIPT_DIRECTORY_NOT_PRIVATE")
    lock = state / ".html-epoch-reconcile.lock"
    with lock.open("a+") as lf:
        fcntl.flock(lf, fcntl.LOCK_EX | fcntl.LOCK_NB)
        done = state / "processed"
        done.mkdir(mode=0o700, exist_ok=True)
        results=[]
        for path in sorted(receipts.glob("[a-f0-9]" * 0 + "*.json")):
            if path.name.endswith((".backup.json", ".intent.json")) or not re.fullmatch(r"[a-f0-9]{32}\.json", path.name):
                continue
            try:
                d=load_receipt(path)
                plan=load_plan(plans, d)
            except (Denied, ValueError, OSError, KeyError): continue
            if not needs_html_epoch(plan): continue
            marker=done/(d["nonce"] + ".json")
            if marker.exists(): continue
            receipt_sha=sha(path.read_bytes())
            token="gc" + hashlib.sha256((d["nonce"] + receipt_sha).encode()).hexdigest()[:12]
            action=rotate_config(config, token, apply=apply)
            item={"contract":"mad4b.company-release-html-epoch-reconcile.v1","nonce":d["nonce"],"receipt_sha256":receipt_sha,"plan_sha256":d["plan_sha256"],"files":[x["target"] for x in plan["files"]],"action":action}
            results.append(item)
            if apply and action["status"] in ("ROTATED_VERIFIED", "ALREADY_CURRENT"):
                tmp=marker.with_suffix(".tmp")
                tmp.write_text(json.dumps(item,sort_keys=True)+"\n");os.chmod(tmp,0o600);os.replace(tmp,marker)
        return {"contract":"mad4b.company-release-html-epoch-reconcile.v1","mode":"apply" if apply else "preview","processed":len(results),"results":results}

def main():
    ap=argparse.ArgumentParser();ap.add_argument("--receipts",type=Path,default=Path("/var/lib/mad4b/company-code-release/receipts"));ap.add_argument("--plans",type=Path,default=Path("/var/lib/mad4b/company-code-release/plans"));ap.add_argument("--state",type=Path,default=Path("/var/lib/mad4b/company-release-html-epoch"));ap.add_argument("--nginx-config",type=Path,default=Path("/opt/hostinger-migrations/hosting-3/etg-commerce-staging/stack/nginx.conf"));ap.add_argument("--apply",action="store_true");ap.add_argument("--self-test",action="store_true");a=ap.parse_args()
    if a.self_test:
        assert needs_html_epoch({"files":[{"target":"wp-content/plugins/x/a.php"}]})
        assert needs_html_epoch({"files":[{"target":"wp-content/mu-plugins/a.js"}]})
        assert not needs_html_epoch({"files":[{"target":"wp-content/uploads/a.css"}]})
        assert not needs_html_epoch({"files":[{"target":"wp-content/plugins/x/a.css"}]})
        print(json.dumps({"status":"PASS","checks":4}));return 0
    print(json.dumps(process(a.receipts,a.plans,a.state,a.nginx_config,apply=a.apply),sort_keys=True));return 0
if __name__=="__main__":
    try: raise SystemExit(main())
    except (Denied,OSError,ValueError,KeyError,json.JSONDecodeError,subprocess.TimeoutExpired) as e:
        print(json.dumps({"status":"DENIED","reason":type(e).__name__+":"+str(e)[:180]}));raise SystemExit(2)
