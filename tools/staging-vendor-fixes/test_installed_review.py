"""Regression against the pinned archive; no installed site writes."""
import importlib.util,json,sys
from pathlib import Path
HERE=Path(__file__).resolve().parent
spec=importlib.util.spec_from_file_location("vendor_build",HERE/"build.py")
m=importlib.util.module_from_spec(spec);spec.loader.exec_module(m)
c=json.loads((HERE/"recipes.json").read_text())
source=Path(sys.argv[1]) if len(sys.argv)>1 else HERE.parents[1]/"wp-content/plugins"
plugin="jet-engine"
p=[row for row in c["patches"] if row["plugin"]==plugin]
obs={"plugin":plugin,"version":"3.9.0","files":{row["entry"]:row["input_entry_sha256"] for row in p}}
r=m.review_installed_files(source,c,plugin,obs)
assert r["exact_input_match_count"]==len({row["entry"] for row in p}) and not r["authorizing"]
obs["files"]={row["entry"]:row["expected_repair_sha256"] for row in r["rows"]}
r=m.review_installed_files(source,c,plugin,obs)
assert r["already_matches_count"]==len(obs["files"]) and not r["mutation_performed"]
key=next(iter(obs["files"]));obs["files"][key]="0"*64
r=m.review_installed_files(source,c,plugin,obs)
assert r["unresolved_count"]==1 and r["exact_input_match_count"]==0
del obs["files"][key]
assert m.review_installed_files(source,c,plugin,obs)["unresolved_count"]==1
assert not r["full_package_parity_verified"] and not r["observations_independently_verified"]
try:
 bad=json.loads(json.dumps(c));bad["archives"][plugin]="0"*64
 m.review_installed_files(source,bad,plugin,obs)
except ValueError as exc:
 assert "input archive drift" in str(exc)
else:raise AssertionError("drift accepted")
print("INSTALLED_VENDOR_REVIEW: 6/6 PASS")
