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
