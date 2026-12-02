#!/usr/bin/env python3
"""Read-only bridge for GitHub resource observations and VPS planner evidence.

Preserves separate semantics: inventory checks are NOT content identity matches.
"""
import argparse
import hashlib
import json
from pathlib import Path

CONTRACT = "mad4b.company.reconcile.observation-bridge.v1"
RESOURCE_CONTRACT = "mad4b.company.resource.reconcile.observation.v1"
PLANNER_CONTRACT = "mad4b.company.reconcile.interop.v1"

def canonical_digest(value):
    return hashlib.sha256(json.dumps(value, sort_keys=True, ensure_ascii=False, separators=(",", ":")).encode()).hexdigest()

def bridge(resource, planner):
    if not isinstance(resource, dict) or resource.get("contract") != RESOURCE_CONTRACT:
        raise ValueError("RESOURCE_CONTRACT_MISMATCH")
    if not isinstance(planner, dict) or planner.get("contract") != PLANNER_CONTRACT:
        raise ValueError("PLANNER_CONTRACT_MISMATCH")
    if resource.get("read_only") is not True or resource.get("authorizing") is not False or resource.get("mutation_performed") is not False or resource.get("reconcile_closure_accepted") is not False:
        raise ValueError("RESOURCE_EVIDENCE_NOT_READONLY")
    from reconcile_interop_contract import validate
    validate(planner)
    target = planner["target"]
    if resource.get("target_site_uuid") != target["site_uuid"] or resource.get("target_origin") != target["origin"] or resource.get("target_environment") != target["environment"]:
        raise ValueError("TARGET_IDENTITY_DRIFT")
    checks = resource.get("checks")
    if not isinstance(checks, (dict, list)):
        raise ValueError("CHECKS_NOT_COLLECTION")
    if isinstance(checks, list) and any(not isinstance(row, dict) or not isinstance(row.get("check"), str) for row in checks):
        raise ValueError("INVALID_CHECK_ROWS")
    if not isinstance(resource.get("source_inventory_sha256"), str) or not isinstance(resource.get("target_inventory_sha256"), str):
        raise ValueError("MISSING_RESOURCE_DIGESTS")
    # Resource inventories are Central-sourced; a Wayfa-sourced planner is not a like-for-like comparison.
    source_uuid = resource.get("source_site_uuid")
    if not isinstance(source_uuid, str) or not source_uuid.strip():
        raise ValueError("RESOURCE_SOURCE_UNBOUND")
    source_aligned = source_uuid == planner["source"]["site_uuid"]
    return {"contract": CONTRACT, "resource_evidence_sha256": canonical_digest(resource),
            "planner_evidence_sha256": canonical_digest(planner),
            "target": target, "resource_check_count": len(checks),
            "source_identity_aligned": source_aligned,
            "source_comparison_state": "SAME_SOURCE_IDENTITY" if source_aligned else "DIFFERENT_SOURCE_IDENTITY",
            "planner_candidate_count": planner["candidate_count"],
            "planner_ambiguous_count": planner["ambiguous_count"],
            "planner_unresolved_count": planner["unresolved_count"],
            "planner_missing_on_target_count": planner.get("missing_on_target_count"),
            "semantic_parity_verified": False, "mutation_performed": False,
            "write_admitted": False, "requires_independent_readback": True}

def main():
    p = argparse.ArgumentParser()
    p.add_argument("--resource-report", type=Path, required=True)
    p.add_argument("--planner-evidence", type=Path, required=True)
    a = p.parse_args()
    print(json.dumps(bridge(json.loads(a.resource_report.read_text()), json.loads(a.planner_evidence.read_text())), ensure_ascii=False, sort_keys=True))

if __name__ == "__main__":
    main()
