#!/usr/bin/env python3
"""Normalize existing VPS planner output to the shared, read-only evidence contract.

No SSH, WordPress, SQL, filesystem mutation or approval actions.
"""
import argparse
import hashlib
import json
from pathlib import Path
from reconcile_interop_contract import CONTRACT, validate

def binding(value):
    if not isinstance(value, dict):
        raise ValueError("BINDING_REQUIRED")
    return {k: value[k] for k in ("company", "environment", "site_uuid", "origin")}

def normalize(plan, source, target, producer="vps.one_pass_plan"):
    if not isinstance(plan, dict) or plan.get("contract") != "mad4b.reconciliation.one-pass-plan.v1":
        raise ValueError("UNSUPPORTED_PLANNER_CONTRACT")
    if plan.get("mutation_performed") is not False or plan.get("write_admitted") is not False:
        raise ValueError("PLANNER_MUST_BE_READONLY")
    def measure(section, key):
        group = plan.get(section)
        if not isinstance(group, dict) or not isinstance(group.get(key), (list, dict)):
            raise ValueError("MISSING_" + section.upper() + "_" + key.upper())
        return len(group[key])
    candidates = sum(measure(section, "candidate_map") for section in ("posts", "terms"))
    ambiguous = sum(measure(section, "ambiguous") for section in ("posts", "terms"))
    unresolved = sum(measure(section, "unresolved") for section in ("posts", "terms"))
    missing = sum(measure(section, "missing_on_target") for section in ("posts", "terms"))
    # Digest the exact planner evidence; this is not an inventory digest.
    evidence_hash = hashlib.sha256(json.dumps(plan, sort_keys=True, ensure_ascii=False, separators=(",", ":")).encode()).hexdigest()
    result = {"contract": CONTRACT, "producer": producer, "source": binding(source), "target": binding(target),
              "inventory_sha256": evidence_hash, "candidate_count": candidates,
              "ambiguous_count": ambiguous, "unresolved_count": unresolved,
              "missing_on_target_count": missing,
              "mutation_performed": False, "write_admitted": False,
              "evidence_kind": "planner_report_sha256", "planner_contract": plan["contract"],
              "evidence_sha256": plan.get("evidence_sha256")}
    validate(result)
    return result

def main():
    p = argparse.ArgumentParser()
    p.add_argument("--plan", type=Path, required=True)
    p.add_argument("--source-binding", type=Path, required=True)
    p.add_argument("--target-binding", type=Path, required=True)
    a = p.parse_args()
    result = normalize(json.loads(a.plan.read_text()), json.loads(a.source_binding.read_text()), json.loads(a.target_binding.read_text()))
    print(json.dumps(result, ensure_ascii=False, sort_keys=True))

if __name__ == "__main__":
    main()
