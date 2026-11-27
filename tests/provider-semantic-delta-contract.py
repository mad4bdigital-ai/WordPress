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
