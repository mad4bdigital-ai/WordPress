#!/usr/bin/env python3
"""Validate the local vendor repair recipe catalog without deploying patches."""
import hashlib
import json
from pathlib import Path

root = Path(__file__).resolve().parents[1]
path = root / "config/managed-compatibility-solutions.json"
raw = path.read_bytes()
assert len(raw) <= 262144, "catalog exceeds read-only runtime limit"
data = json.loads(raw)
assert data["contract"] == "mad4b.staging-vendor-repair-recipes.v1"
assert data["deployment_authorized"] is False
solutions = data["solutions"]
patches = data["patches"]
assert isinstance(solutions, dict) and 0 < len(solutions) <= 100
assert isinstance(patches, list) and len(patches) <= 200
for key, row in solutions.items():
    assert row["owner"] == "mad4b" and row["revision"] > 0
    assert row["preferred_delivery"] in ("managed_patch", "wordpress_hook")
    assert key.startswith(row["provider"].replace("-", "") + ".") or "." in key
for row in patches:
    assert row["solution_id"] in solutions
    assert row["plugin"] == solutions[row["solution_id"]]["provider"]
    assert not row["entry"].startswith("/") and ".." not in Path(row["entry"]).parts
    assert len(row["input_entry_sha256"]) == 64
    assert len(row["old"]) > 0 and len(row["new"]) > 0
for digest in data["archives"].values():
    assert len(digest) == 64 and all(c in "0123456789abcdef" for c in digest)
runtime = (root / "includes/class-mad4b-scp-provider-installed-artifact.php").read_text()
assert "managed_solution_inventory" in runtime and "'authorizing'=>false" in runtime
print("MANAGED_COMPATIBILITY_CATALOG_READINESS: PASS", len(solutions), len(patches), hashlib.sha256(raw).hexdigest())
