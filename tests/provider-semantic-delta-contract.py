#!/usr/bin/env python3
"""Bounded package delta, independent of compression and enclosing folder."""
import importlib.util
import io
import pathlib
import zipfile

root = pathlib.Path(__file__).resolve().parents[1]
spec = importlib.util.spec_from_file_location("provider_delta", root / "tools/provider-semantic-delta.py")
m = importlib.util.module_from_spec(spec)
spec.loader.exec_module(m)

def manifest(rows, compression=zipfile.ZIP_STORED):
    buf = io.BytesIO()
    with zipfile.ZipFile(buf, "w", compression=compression) as archive:
        for name, value in rows:
            archive.writestr(name, value)
    with zipfile.ZipFile(buf) as archive:
        return m.package_manifest(archive)

a = manifest([("plugin/main.php", "test"), ("plugin/other.php", "old")])
b = manifest([("plugin/other.php", "old"), ("plugin/main.php", "test")], zipfile.ZIP_DEFLATED)
assert m.compare_package_manifests(a, b)["compared_entries_identical"]
c = manifest([("main.php", "test"), ("other.php", "old")])
assert m.compare_package_manifests(m.plugin_content_manifest(a, "plugin/main.php"), m.plugin_content_manifest(c, "main.php"))["compared_entries_identical"]
d = manifest([("main.php", "test"), ("other.php", "new"), ("added.php", "new")])
v = m.compare_package_manifests(c, d)
assert v["changed_entries"] == ["other.php"] and v["added_entries"] == ["added.php"] and not v["certification_reuse_authorized"] and not v["runtime_equivalence_verified"]
assert m.compare_package_manifests(d, c)["removed_entries"] == ["added.php"]
e = manifest([("plugin/main.php", "test"), ("outside.php", "x")])
assert "outside/outside.php" in m.plugin_content_manifest(e, "plugin/main.php")
try:
    manifest([("../outside", "x")])
except SystemExit:
    pass
else:
    raise AssertionError("ambiguous path accepted")
print("PACKAGE_DELTA_FIXTURE: 6/6 PASS")

def archive(rows):
    buf = io.BytesIO()
    with zipfile.ZipFile(buf, "w") as zf:
        for name, content in rows:
            zf.writestr(name, content)
    return buf.getvalue()

base = archive([("plugin/jet-engine.php", "<?php\n/*\nVersion: 1\n*/\nclass Jet_Engine {}"),
                ("plugin/query.php", "<?php\nnamespace Jet_Engine\\Query_Builder;\nclass Manager {}"),
                ("plugin/dependency.php", "<?php\n// old")])
candidate = archive([("jet-engine.php", "<?php\n/*\nVersion: 2\n*/\nclass Jet_Engine {}"),
                     ("query.php", "<?php\nnamespace Jet_Engine\\Query_Builder;\nclass Manager {}"),
                     ("dependency.php", "<?php\n// new")])
old = m.inspect_archive(base, "jetengine", [])
new = m.inspect_archive(candidate, "jetengine", [])
delta = m.compare_package_manifests(m.plugin_content_manifest(old["package_manifest"], old["main_entry"]),
                                   m.plugin_content_manifest(new["package_manifest"], new["main_entry"]))
catalog = {"providers": {"jetengine": {"capabilities": {
    "bootstrap": {"risk": "read", "probes": [{"type": "class_any", "values": ["Jet_Engine"]}]},
    "query": {"risk": "read", "probes": [{"type": "class_any", "values": ["Jet_Engine\\Query_Builder\\Manager"]}]},
    "unknown": {"risk": "read", "probes": [{"type": "class_any", "values": ["Missing"]}]},
    "empty": {"risk": "read", "probes": [{"type": "adapter_available"}]},
}}}}
impact = m.capability_delta("jetengine", base, candidate, old, new, delta, catalog)
rows = impact["capabilities"]
assert rows["bootstrap"]["state"] == "direct_probe_candidate_changed"
assert rows["query"]["state"] == "direct_probe_candidates_unchanged"
assert rows["query"]["declaration_candidate_paths"] == ["plugin/query.php"]
assert rows["unknown"]["state"] == "probe_coverage_incomplete"
assert rows["empty"]["state"] == "probe_coverage_incomplete"
assert not impact["dependency_coverage_verified"] and all(not r["certification_reuse_authorized"] for r in rows.values())
print("CAPABILITY_SEMANTIC_IMPACT: 6/6 PASS")

# Explicit opt-in: PHP is not required by the original package-only fixture.
import os
if os.environ.get("MAD4B_TEST_SYMBOL_TOKENIZER"):
    x = archive([("jet-engine.php", "<?php\n/*\nVersion: 1\n*/\nclass Jet_Engine { function stable() {return 1;} function changed() {return 2;} }\nfunction jet_engine() {return new Jet_Engine;}")])
    y = archive([("jet-engine.php", "<?php\n/*\nVersion: 2\n*/\nclass Jet_Engine { function stable() { return 1; } function changed() {return 3;} }\nfunction jet_engine() {return new Jet_Engine;}")])
    a = m.inspect_archive(x, "jetengine", [])
    b = m.inspect_archive(y, "jetengine", [])
    scope = {"capabilities":{"test":{"declaration_candidate_paths":["plugin/jet-engine.php"]}}}
    report = m.declaration_token_delta(x, y, a, b, scope, os.environ["MAD4B_TEST_SYMBOL_TOKENIZER"])
    row = report["files"]["plugin/jet-engine.php"]
    assert row["state"] == "tokenized"
    assert row["changed_declarations"] == ["class:jet_engine","function:changed"]
    assert row["unchanged_declarations"] == ["function:jet_engine","function:stable"]
    assert not row["file_tokens_identical"]
    assert not report["runtime_equivalence_verified"] and not report["certification_reuse_authorized"]
    z = archive([("jet-engine.php", "<?php\n/*\nVersion: 2\n*/\nclass Broken {")])
    c = m.inspect_archive(z, "jetengine", [])
    bad = m.declaration_token_delta(x, z, a, c, scope, os.environ["MAD4B_TEST_SYMBOL_TOKENIZER"])
    assert bad["files"]["plugin/jet-engine.php"]["state"] == "tokenization_or_file_unresolved"
    print("DECLARATION_TOKEN_DELTA: 6/6 PASS")

if os.environ.get("MAD4B_TEST_SYMBOL_TOKENIZER"):
    x = archive([("jet-engine.php", "<?php\n/*\nVersion: 1\n*/\nfunction changed(){return 1;}"),
                 ("consumer.php", "<?php\nchanged();\n// changed()\n$x='changed';"),
                 ("comment.php", "<?php\n// changed()"),
                 ("declaration.php", "<?php\nfunction changed(){return 4;}")])
    y = archive([("jet-engine.php", "<?php\n/*\nVersion: 2\n*/\nfunction changed(){return 2;}"),
                 ("consumer.php", "<?php\nchanged();\n$x='changed';"),
                 ("new.php", "<?php\n$o->changed();")])
    a=m.inspect_archive(x,"jetengine",[]);b=m.inspect_archive(y,"jetengine",[])
    delta={"files":{"plugin/jet-engine.php":{"changed_declarations":["function:changed"]}}}
    r=m.consumer_reference_delta(x,y,a,b,delta,os.environ["MAD4B_TEST_SYMBOL_TOKENIZER"])
    edges={e["consumer_path"]:e for e in r["edges"]}
    assert set(edges)=={"plugin/consumer.php","plugin/new.php"}
    assert edges["plugin/consumer.php"]["baseline_reference_counts"]=={"call_or_construction_candidate":1,"literal_reference_candidate":1}
    assert edges["plugin/new.php"]["baseline_reference_counts"]=={}
    assert edges["plugin/new.php"]["candidate_reference_counts"]=={"member_call_candidate":1}
    assert r["php_files_scanned"]=={"baseline":4,"candidate":3}
    assert not r["complete_dependency_graph"] and not r["certification_reuse_authorized"]
    print("CONSUMER_REFERENCE_DELTA: 6/6 PASS")

if os.environ.get("MAD4B_TEST_SYMBOL_TOKENIZER"):
    a_raw=archive([("jet-engine.php", "<?php\n/*\nVersion: 1\n*/\nclass Manager { function changed(){return 1;} function boot(){add_filter('actual_hook',array($this,'changed'));} }"),
                   ("consumer.php", "<?php\nnew \\Vendor\\Manager(); new Manager();"),
                   ("other.php", "<?php\nadd_filter('other',[$other,'changed']);")])
    b_raw=archive([("jet-engine.php", "<?php\n/*\nVersion: 2\n*/\nclass Manager { function changed(){return 2;} function boot(){add_filter('actual_hook',[$this,'changed']);} }"),
                   ("consumer.php", "<?php\nnew \\Other\\Manager(); new Manager();"),
                   ("other.php", "<?php\nadd_filter('other',[$other,'changed']);")])
    a=m.inspect_archive(a_raw,"jetengine",[]);b=m.inspect_archive(b_raw,"jetengine",[])
    delta={"files":{"plugin/jet-engine.php":{"changed_declarations":["class:manager","function:changed"]}}}
    r=m.consumer_reference_delta(a_raw,b_raw,a,b,delta,os.environ["MAD4B_TEST_SYMBOL_TOKENIZER"])
    edges={(e["identifier"],e["consumer_path"]):e for e in r["edges"]}
    c=edges[("manager","plugin/consumer.php")]["reference_context"]
    assert c["baseline"]["fully_qualified_reference_counts"]=={"vendor\\manager":1}
    assert c["candidate"]["fully_qualified_reference_counts"]=={"other\\manager":1}
    h=edges[("changed","plugin/jet-engine.php")]["reference_context"]
    assert all(v["same_file_changed_method_candidate"] for v in h.values())
    assert h["candidate"]["literal_self_hook_registrations"][0]["hook_literal"]=="actual_hook"
    assert not edges[("changed","plugin/other.php")]["reference_context"]["candidate"]["same_file_changed_method_candidate"]
    assert r["qualified_reference_edge_count"]==1 and r["same_file_self_hook_candidate_count"]==1
    print("CONSUMER_REFERENCE_CONTEXT: 6/6 PASS")

hint_report={"provider":"jetengine","baseline":{"archive_sha256":"a"*64},"candidate":{"archive_sha256":"b"*64},
             "capability_semantic_impact":{"capabilities":{"example":{"state":"direct_probe_candidate_changed"}}}}
hint=m.semantic_review_hint(hint_report,new,"c"*64)
assert hint["candidate_main_sha256"]==new["package_manifest"][new["main_entry"]][0]
assert hint["candidate_version"]==new["version"]
assert hint["capabilities"]==[{"capability_id":"example","state":"direct_probe_candidate_changed"}]
assert hint["capability_catalog_sha256"]=="c"*64
print("SEMANTIC_REVIEW_HINT: 4/4 PASS")

identity=m.installed_content_identity(m.inspect_archive(archive([("jet-engine.php","<?php\n/*\nVersion: 1\n*/"),("a.txt","abc")]),"jetengine",[]))
assert identity["candidate_file_count"]==2
import hashlib
expected="a.txt\t"+hashlib.sha256(b"abc").hexdigest()+"\t3\n"
main=b"<?php\n/*\nVersion: 1\n*/"
expected+="jet-engine.php\t"+hashlib.sha256(main).hexdigest()+"\t"+str(len(main))+"\n"
assert identity["candidate_content_sha256"]==hashlib.sha256(expected.encode()).hexdigest()
print("INSTALLED_CONTENT_HINT: 2/2 PASS")
