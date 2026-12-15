#!/usr/bin/env python3
"""Parse-check and exercise the passive consent refresh against inert mocks."""
from __future__ import annotations
import pathlib
import re
import shutil
import subprocess
import tempfile

ROOT = pathlib.Path(__file__).resolve().parents[1]
source = (ROOT / "includes/class-mad4b-scp-local-oauth-server.php").read_text(encoding="utf-8")
# Exactly one passive-poll closure, with a bounded interval and backoff.
# The static parser must not depend on one retired constant pair.
intervals = list(re.finditer(r";const BASE=(\d+),MAX=(\d+);", source))
end_marker = "})();</script>"
if len(intervals) != 1 or source.count(end_marker) != 1:
    raise SystemExit("CONSENT_SCRIPT_BOUNDARY_INVALID")
baseline, maximum = (int(x) for x in intervals[0].groups())
if not (15000 <= baseline <= 60000 and baseline <= maximum <= 180000):
    raise SystemExit("CONSENT_POLLING_BOUNDS_INVALID")
start = intervals[0].start()
end = source.index(end_marker, start) + len("})();")
js = "(function(){const u='https://example.invalid',nonce='fixture'" + source[start:end]
required = (
    "developer_execution_blockers", "developer-host-state", "Readback unavailable",
    "lastFingerprint=\"\"", "No displayable grant names", "textContent",
)
for token in required:
    if token not in js:
        raise SystemExit("CONSENT_JS_EXPECTED_GUARD_MISSING:" + token)
if "innerHTML" in js or "eval(" in js:
    raise SystemExit("CONSENT_JS_UNSAFE_RENDERER")
node = shutil.which("node")
if node is None:
    raise SystemExit("CONSENT_JS_NODE_REQUIRED")
with tempfile.TemporaryDirectory(prefix="mad4b-consent-syntax-") as directory:
    target = pathlib.Path(directory) / "consent.js"
    target.write_text(js + "\n", encoding="utf-8")
    result = subprocess.run([node, "--check", str(target)], capture_output=True, text=True)
    if result.returncode:
        raise SystemExit("CONSENT_JS_SYNTAX_FAILED:" + (result.stderr or "").strip()[:500])
print("OAUTH_CONSENT_JS_SYNTAX: PASS")

# Exercise the exact extracted closure with a deterministic event loop and deferred
# fetches. These are read-only mock requests; no OAuth tokens or WP writes exist.
harness = r'''
const vm = require("node:vm");
const assert = require("node:assert/strict");
const fs = require("node:fs");
const timers = new Map();
const listeners = {};
const requests = [];
const nodes = new Map();
let serial = 0;
let hidden = false;
const node = () => ({
  firstChild: null, textContent: "", className: "",
  append(){}, appendChild(){}, removeChild(){this.firstChild=null;}
});
const document = {
  get hidden(){return hidden;},
  addEventListener(name, cb){listeners[name]=cb;},
  querySelector(key){if(!nodes.has(key)) nodes.set(key,node());return nodes.get(key);},
  createElement(){return node();}
};
const context = {
  document, window:{addEventListener(name, cb){listeners[name]=cb;}},
  AbortController, URLSearchParams,
  setTimeout(fn, delay){const id=++serial;timers.set(id,{fn,delay});return id;},
  clearTimeout(id){timers.delete(id);},
  fetch(url, options){return new Promise((resolve,reject)=>requests.push({resolve,reject,options}));}
};
const settle=()=>new Promise(resolve=>setImmediate(resolve));
const setHidden=value=>{hidden=value;listeners.visibilitychange();};
const ok=req=>req.resolve({ok:true,json:async()=>({success:true,data:{projection:{projection_fingerprint:"fixture"}}})});
(async()=>{
  vm.runInNewContext(fs.readFileSync(process.argv[2],"utf8"),context);
  const initial=[...timers.entries()].find(([,v])=>v.delay===1200);
  assert(initial,"initial read must be scheduled");
  timers.delete(initial[0]);initial[1].fn();
  assert.equal(requests.length,1);
  setHidden(true);listeners.focus();
  assert.equal(requests.length,1,"hidden page cannot start reads");
  setHidden(false);
  assert.equal(requests.length,1,"visible resume must not overlap an in-flight read");
  ok(requests[0]);await settle();
  assert.equal(requests.length,2,"visible resume during inflight must replay after settlement");
  setHidden(true);setHidden(false);setHidden(true);
  ok(requests[1]);await settle();
  assert.equal(requests.length,2,"hidden again cancels deferred resume");
  setHidden(false);
  assert.equal(requests.length,3,"idle visible page refreshes immediately");
  setHidden(true);setHidden(false);
  requests[2].reject(new Error("fixture failure"));await settle();
  assert.equal(requests.length,4,"failed prior read cannot drop visible resume");
  ok(requests[3]);await settle();
  assert.equal(requests.length,4,"no unrequested repeated reads");
  assert(requests.every(x=>x.options.method==="POST" && x.options.credentials==="same-origin"));
  console.log("OAUTH_CONSENT_VISIBILITY_CONTINUITY: PASS");
})().catch(error=>{console.error(error);process.exitCode=1;});
'''
with tempfile.TemporaryDirectory(prefix="mad4b-consent-visibility-") as directory:
    target = pathlib.Path(directory) / "consent.js"
    runner = pathlib.Path(directory) / "runner.cjs"
    target.write_text(js, encoding="utf-8")
    runner.write_text(harness, encoding="utf-8")
    subprocess.run([node, str(runner), str(target)], check=True)

