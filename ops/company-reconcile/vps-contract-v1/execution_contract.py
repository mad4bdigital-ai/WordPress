#!/usr/bin/env python3
"""VPS-side, dependency-free reconciliation contract validation.

This module never executes commands, accesses WordPress, or grants authority.
It validates portable job and receipt envelopes before transport adapters
interpret them. No company, environment, hostname or resource is hardcoded.
"""
from __future__ import annotations

import hashlib
import json
import re
from typing import Any

CONTRACT = "mad4b.reconciliation.execution.v1"
IDENTITY_FIELDS = ("company", "environment", "site_uuid", "origin")
OPERATIONS = frozenset(("inventory", "diff", "plan", "apply", "verify", "rollback"))
HEX64 = re.compile(r"^[a-f0-9]{64}$")
UUID = re.compile(r"^[a-fA-F0-9-]{36}$")


class ContractError(ValueError):
    pass


def _object(value: Any, name: str) -> dict:
    if not isinstance(value, dict):
        raise ContractError(f"{name}_MUST_BE_OBJECT")
    return value


def _string(value: Any, name: str) -> str:
    if not isinstance(value, str) or not value.strip() or len(value) > 2048:
        raise ContractError(f"{name}_INVALID")
    return value


def _identity(value: Any, name: str) -> dict:
    identity = _object(value, name)
    for field in IDENTITY_FIELDS:
        _string(identity.get(field), f"{name}_{field}")
    if not UUID.fullmatch(identity["site_uuid"]):
        raise ContractError(f"{name}_SITE_UUID_INVALID")
    if not identity["origin"].startswith(("https://", "http://")):
        raise ContractError(f"{name}_ORIGIN_INVALID")
    return identity


def digest(value: Any) -> str:
    """Canonical digest for transport comparisons, not an authority signature."""
    raw = json.dumps(value, sort_keys=True, separators=(",", ":"), ensure_ascii=False, allow_nan=False)
    return hashlib.sha256(raw.encode("utf-8")).hexdigest()


def validate_job(value: Any) -> dict:
    job = _object(value, "JOB")
    if job.get("contract") != CONTRACT:
        raise ContractError("CONTRACT_VERSION_UNSUPPORTED")
    _string(job.get("job_id"), "JOB_ID")
    if job.get("operation") not in OPERATIONS:
        raise ContractError("OPERATION_UNSUPPORTED")
    _identity(job.get("source"), "SOURCE")
    _identity(job.get("target"), "TARGET")
    resource = _object(job.get("resource"), "RESOURCE")
    _string(resource.get("provider"), "RESOURCE_PROVIDER")
    _string(resource.get("type"), "RESOURCE_TYPE")
    _string(resource.get("key"), "RESOURCE_KEY")
    if job["operation"] in ("apply", "rollback"):
        expected = job.get("expected_preimage_sha256")
        if not isinstance(expected, str) or not HEX64.fullmatch(expected):
            raise ContractError("PREIMAGE_DIGEST_REQUIRED")
        if not isinstance(job.get("change"), dict):
            raise ContractError("CHANGE_OBJECT_REQUIRED")
    return job


def validate_receipt(job: Any, receipt: Any) -> dict:
    job = validate_job(job)
    result = _object(receipt, "RECEIPT")
    if result.get("contract") != CONTRACT or result.get("job_id") != job["job_id"]:
        raise ContractError("RECEIPT_JOB_MISMATCH")
    if result.get("operation") != job["operation"]:
        raise ContractError("RECEIPT_OPERATION_MISMATCH")
    if result.get("target") != job["target"]:
        raise ContractError("RECEIPT_TARGET_MISMATCH")
    if result.get("status") not in ("completed", "failed", "deferred", "conflict"):
        raise ContractError("RECEIPT_STATUS_INVALID")
    if result["status"] == "completed":
        observed = result.get("readback_sha256")
        if not isinstance(observed, str) or not HEX64.fullmatch(observed):
            raise ContractError("COMPLETED_READBACK_REQUIRED")
    # A receipt is evidence data, never proof of independent authorization.
    return result
