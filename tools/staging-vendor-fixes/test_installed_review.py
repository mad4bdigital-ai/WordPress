"""Regression against the pinned archive; no installed site writes."""
import importlib.util,json,sys
from pathlib import Path
HERE=Path(__file__).resolve().parent
spec=importlib.util.spec_from_file_location("vendor_build",HERE/"build.py")
m=importlib.util.module_from_spec(spec);spec.loader.exec_module(m)
c=json.loads(m.CATALOG_PATH.read_text())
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

# The same MAD4B solution identity survives a provider version and file change.
before=m.review_installed_files(source,c,plugin,{"plugin":plugin,"version":"3.8.15","files":{}})
after=m.review_installed_files(source,c,plugin,{"plugin":plugin,"version":"3.9.0","files":{}})
assert [x["solution_id"] for x in before["solutions"]]==[x["solution_id"] for x in after["solutions"]]
assert all(x["owner"]=="mad4b" and not x["solution_identity_depends_on_vendor_version"] for x in after["solutions"])
assert all(x["state"]=="verify_solution_behavior_on_changed_source" and not x["retirement_allowed"] for x in after["solutions"])
assert len(m.solution_catalog(c))==7
assert m.solution_catalog(c)["jetsearch.ajax-search-context"]["preferred_delivery"]=="wordpress_hook"
print("MANAGED_SOLUTION_IDENTITY: 5/5 PASS")

# Native delivery is a package plan dependency, not a claim of installation.
import tempfile,zipfile
with tempfile.TemporaryDirectory(prefix="mad4b-native-solution-") as scratch:
    base=Path(scratch)
    scope={"jet-engine","jet-search"}
    subset=dict(c,archives={k:v for k,v in c["archives"].items() if k in scope},
                patches=[p for p in c["patches"] if p["plugin"] in scope],
                solutions={k:v for k,v in c["solutions"].items() if v["provider"] in scope})
    legacy=m.build(source,base/"legacy",subset)
    native=m.build(source,base/"native",subset,native_solution_ids=["jetsearch.ajax-search-context"])
    a={p["plugin"]:p for p in legacy["plugins"]};b={p["plugin"]:p for p in native["plugins"]}
    assert a["jet-engine"]==b["jet-engine"]
    assert a["jet-search"]["modified_entries"] and not b["jet-search"]["modified_entries"]
    with zipfile.ZipFile(source/"jet-search.zip") as original,zipfile.ZipFile(base/"native"/b["jet-search"]["archive"]) as built:
        files=[n for n in original.namelist() if not n.endswith("/")]
        assert len(files)==len(built.namelist()) and all(original.read(n)==built.read(n) for n in files)
    assert native["native_solution_dependencies"][0]["target_runtime_acceptance_required"] and not native["installed"]
    try:m.build(source,base/"invalid",subset,native_solution_ids=["jetengine.maps-case-syntax"])
    except ValueError:pass
    else:raise AssertionError("compile-boundary solution must not be silently omitted")
print("NATIVE_DELIVERY_BUILD: 5/5 PASS")

# Independent solutions sharing a file must not force each other's repair.
profiles=m.verify_implementation_profiles(source,c,'jet-smart-filters')
utils=profiles['includes/utils.php']
assert len(utils)==4
pagination='jetsmartfilters.pagination-url';sort='jetsmartfilters.sort-type'
digest=lambda table,ids: next(k for k,v in table.items() if v==ids)
obs={'plugin':'jet-smart-filters','version':'9.0.0','files':{
    'includes/utils.php':digest(utils,[pagination]),
    'assets/js/public.js':digest(profiles['assets/js/public.js'],[pagination])}}
report=m.review_installed_files(source,c,'jet-smart-filters',obs)
states={r['solution_id']:r['state'] for r in report['solutions']}
assert states=={pagination:'managed_implementation_observed',sort:'existing_solution_applicable_candidate'}
obs['files']['includes/utils.php']=digest(utils,[sort])
report=m.review_installed_files(source,c,'jet-smart-filters',obs)
states={r['solution_id']:r['state'] for r in report['solutions']}
assert states=={pagination:'existing_solution_applicable_candidate',sort:'managed_implementation_observed'}
bad=json.loads(json.dumps(c));bad['implementation_profiles']['jet-smart-filters']['includes/utils.php']={}
try:m.verify_implementation_profiles(source,bad,'jet-smart-filters')
except ValueError as exc:assert 'profile drift' in str(exc)
else:raise AssertionError('profile drift accepted')
print("SHARED_IMPLEMENTATION_VARIANTS: 4/4 PASS")
