#!/usr/bin/env python3
import json
from pathlib import Path

repo = Path(__file__).resolve().parents[4]
cp = repo / "wp-content" / "plugins" / "mad4b-site-control-plane"
main = (cp / "mad4b-site-control-plane.php").read_text(encoding="utf-8")
servers = (cp / "includes" / "class-mad4b-scp-servers.php").read_text(encoding="utf-8")
servers += (cp / "includes" / "class-mad4b-scp-server-core-catalog.php").read_text(encoding="utf-8")
registry = (cp / "includes" / "class-mad4b-scp-addon-registry.php").read_text(encoding="utf-8")
catalog = json.loads((cp / "config" / "wordpress-addon-catalog.json").read_text(encoding="utf-8"))

if catalog.get("contract") != "mad4b.wordpress-addon-catalog.v1":
    raise SystemExit("add-on catalog contract mismatch")
if not isinstance(catalog.get("addons"), list):
    raise SystemExit("add-on catalog must expose an addons list")
if catalog.get("defaults", {}).get("production_authorized") is not False:
    raise SystemExit("add-on catalog must not authorize Production")

for marker in [
    "const CONTRACT = 'mad4b.wordpress-addon-registry.v1'",
    "const CATALOG_CONTRACT = 'mad4b.wordpress-addon-catalog.v1'",
    "mad4b/addon-registry-status",
    "activated_plugin",
    "deactivated_plugin",
    "upgrader_process_complete",
    "exact_provider_version_required",
    "exact_addon_version_required",
    "mad4b.wordpress-addon-execution-binding.v1",
    "mutation_guard",
    "mad4b_addon_pair_fingerprint_drift",
    "mad4b_addon_certification_fingerprint_drift",
    "pair_fingerprint",
    "certification_fingerprint",
    "compatible_range_is_not_execution_authority",
    "revalidation_required_after_plugin_lifecycle_change",
    "plugin_lifecycle_invalidates_plan_fingerprint",
    "runtime_pair_revalidated_on_every_status_read",
    "production_authorized",
]:
    if marker not in registry:
        raise SystemExit(f"add-on registry missing guard: {marker}")

for forbidden in ["shell_exec(", "proc_open(", "passthru(", "eval("]:
    if forbidden in registry:
        raise SystemExit(f"add-on registry may not contain execution primitive: {forbidden}")

if "class-mad4b-scp-addon-registry.php" not in main or "MAD4B_SCP_Addon_Registry::boot()" not in main:
    raise SystemExit("add-on registry is not loaded/booted")
if "mad4b/addon-registry-status" not in servers:
    raise SystemExit("add-on registry status is not mounted on the read plane")

# Check the recovered source candidate against the exact repository entrypoint.
# This is source evidence only; never substitute it for a runtime certificate.
import hashlib
for candidate in catalog.get("pending_addon_candidates", []):
    if candidate.get("state") != "SOURCE_RESTORED_EXACT_PAIR_REVIEW_REQUIRED":
        continue
    entry = repo / "wp-content/plugins" / candidate["plugin_file"]
    assert entry.is_file() and not entry.is_symlink()
    assert entry.parent == repo / candidate["source_root"]
    import subprocess
    def observed(ref):
        assert isinstance(ref,str) and len(ref)==40
        return subprocess.check_output(["git","-C",str(repo),"show",ref+":"+entry.relative_to(repo).as_posix()])
    recovery=observed(candidate["source_recovery_commit"])
    assert hashlib.sha256(recovery).hexdigest()==candidate["source_recovery_main_file_sha256"]
    historical=observed(candidate["source_main_file_observed_commit"])
    assert hashlib.sha256(historical).hexdigest()==candidate["source_main_file_sha256"]
    latest=candidate["latest_source_review"]
    assert latest["contract"]=="mad4b.addon-source-entry-observation.v1" and latest["authorizing"] is False
    reviewed=observed(latest["source_commit"])
    assert hashlib.sha256(reviewed).hexdigest()==latest["main_file_sha256"]
    import re
    assert re.search(rb"(?mi)^\s*\*?\s*Version:\s*([^\r\n]+)",reviewed[:8192]).group(1).decode().strip()==latest["version"]
    # The historical source record is immutable; a new source head is a
    # separate observation, not a failed historical receipt or certificate.
    current=hashlib.sha256(entry.read_bytes()).hexdigest()
    print(json.dumps({"addon_id":candidate["addon_id"],"historical_lineage_verified":True,
        "current_source_entry_sha256":current,"current_matches_latest_review":current==latest["main_file_sha256"],
        "authorizing":False,"full_package_parity_verified":False}))
    assert candidate["active_catalog_member"] is False
    assert candidate["execution_eligible"] is False
    assert candidate["production_authorized"] is False
    assert not any(a.get("addon_id") == candidate["addon_id"] for a in catalog["addons"])

print("mad4b.wordpress-addon-registry.v1: PASS")
