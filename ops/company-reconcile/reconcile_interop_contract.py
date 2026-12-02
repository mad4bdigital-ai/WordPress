#!/usr/bin/env python3
"""Cross-source reconciliation evidence contract. Read-only, fail-closed.
Both VPS and repository may keep independent engines; only evidence crosses boundary.
"""
import argparse
import hashlib
import json
from pathlib import Path

CONTRACT = "mad4b.company.reconcile.interop.v1"
REQUIRED = ("producer", "source", "target", "inventory_sha256", "candidate_count",
            "ambiguous_count", "unresolved_count", "mutation_performed")
IDENTITY = ("company", "environment", "site_uuid", "origin")
HEX = set("0123456789abcdef")

def validate(payload):
    if not isinstance(payload, dict) or payload.get("contract") != CONTRACT:
        raise ValueError("INVALID_INTEROP_CONTRACT")
    for key in REQUIRED:
        if key not in payload:
            raise ValueError("MISSING_" + key.upper())
    if not isinstance(payload["producer"], str) or not payload["producer"].strip():
        raise ValueError("INVALID_PRODUCER")
    for role in ("source", "target"):
        binding = payload[role]
        if not isinstance(binding, dict) or any(not isinstance(binding.get(k), str) or not binding[k].strip() for k in IDENTITY):
            raise ValueError("INVALID_" + role.upper() + "_BINDING")
        if not binding["origin"].startswith("https://"):
            raise ValueError("INVALID_ORIGIN")
    if payload["source"] == payload["target"]:
        raise ValueError("IDENTICAL_SOURCE_TARGET")
    h = payload["inventory_sha256"]
    if not isinstance(h, str) or len(h) != 64 or any(c not in HEX for c in h):
        raise ValueError("INVALID_INVENTORY_DIGEST")
    for key in ("candidate_count", "ambiguous_count", "unresolved_count"):
        if type(payload[key]) is not int or payload[key] < 0:
            raise ValueError("INVALID_" + key.upper())
    if payload["mutation_performed"] is not False:
        raise ValueError("EVIDENCE_MUST_BE_READONLY")
    if payload.get("write_admitted") is not False:
        raise ValueError("EVIDENCE_CANNOT_AUTHORIZE_WRITE")
    return {"contract": CONTRACT, "valid": True, "write_admitted": False,
            "requires_independent_readback": True, "requires_cas": True,
            "requires_site_binding": True}

def main():
    p = argparse.ArgumentParser()
    p.add_argument("evidence", type=Path)
    args = p.parse_args()
    try:
        result = validate(json.loads(args.evidence.read_text()))
        print(json.dumps(result, sort_keys=True))
    except (ValueError, OSError, json.JSONDecodeError) as exc:
        print(json.dumps({"valid": False, "error": str(exc), "write_admitted": False}))
        raise SystemExit(2)

if __name__ == "__main__":
    main()
