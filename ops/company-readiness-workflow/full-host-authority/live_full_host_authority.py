#!/usr/bin/env python3
"""Read-only runtime bridge: live Original Core decisions + protected Host policy.

A default full-host capability PRESET is not permission. No apply, signing,
remote execution, grants, WordPress user impersonation or deployment.
"""
from __future__ import annotations
import argparse
import datetime
import json
import os
from pathlib import Path
import subprocess
import sys
from full_host_authority import CAPABILITIES, COMPANY_RE, UUID_RE, HOST_CONTRACT, InvalidAuthoritySource

ROOT = Path("/opt/mad4b-company-provisioning")
CORE = ROOT / "bin/company-unified-operation-policy.py"
REPORT = ROOT / "reports/company-unified-operation-policy-current.json"
HOST = Path("/opt/mad4b-company-transport/native-operator-v1/host-authority.json")
BINDINGS = HOST.parent / "target-runtime-bindings.v1.json"
BINDINGS_CONTRACT = "mad4b.company-native-target-runtime-bindings.v1"
PROJECT_CONTRACT = "mad4b.unified-operation-policy-projection.v1"
RESULT_CONTRACT = "mad4b.full-host-authority-live-reconciliation.v1"
REQUIRED_OPERATIONS = {"plugin.install", "content.write"}


def _exact_uuid(value):
    return isinstance(value, str) and bool(UUID_RE.fullmatch(value))


def identity_observation(key, uuid, origin, policies, bindings):
    """Compare original identity sources without substituting for host authority."""
    exact = _exact_uuid(uuid)
    rows = []
    for host, policy in sorted(policies.items()):
        scope = policy["scopes"].get(key)
        registry = bindings.get(host)
        binding = registry["targets"].get(key) if registry is not None else None
        if scope is None and binding is None:
            continue
        if binding is not None and not isinstance(binding, dict):
            raise InvalidAuthoritySource("RUNTIME_BINDING_INVALID")
        scope_match = bool(exact and isinstance(scope, dict) and
                           scope.get("site_uuid") == uuid and scope.get("canonical_origin") == origin)
        binding_match = bool(exact and isinstance(binding, dict) and
                             binding.get("site_uuid") == uuid and binding.get("canonical_origin") == origin)
        binding_conflict = bool(isinstance(binding, dict) and not binding_match)
        rows.append({"host_id": host, "host_scope_identity_exact": scope_match,
                     "runtime_binding_identity_exact": binding_match,
                     "runtime_binding_conflict_or_incomplete": binding_conflict,
                     "scope_present": isinstance(scope, dict),
                     "raw_sql_policy_flag_observed": bool(isinstance(scope, dict) and
                        policy.get("allow_raw_sql") is True and scope.get("allow_operator") is True
                        and scope.get("allow_sql") is True),
                     "transport_kind": binding.get("transport_kind") if isinstance(binding,dict) else None})
    matched = [r for r in rows if r["host_scope_identity_exact"] or r["runtime_binding_identity_exact"]]
    conflict = any(r["runtime_binding_conflict_or_incomplete"] for r in rows) or len(matched)>1
    if conflict:
        state = "IDENTITY_SOURCE_CONFLICT_REVIEW"
    elif not matched:
        state = "IDENTITY_BINDING_NOT_OBSERVED"
    elif matched[0]["host_scope_identity_exact"]:
        state = "EXACT_HOST_SCOPE_IDENTITY_OBSERVED"
    else:
        state = "EXACT_RUNTIME_IDENTITY_HOST_SCOPE_INCOMPLETE"
    return {"contract":"mad4b.company.identity-source-observation.v1",
            "state":state,"original_core_identity_present":exact,"sources":rows,
            "runtime_identity_observed":not conflict and any(r["runtime_binding_identity_exact"] for r in rows),
            "host_scope_rebinding_required":state=="EXACT_RUNTIME_IDENTITY_HOST_SCOPE_INCOMPLETE",
            "live_runtime_verified":False,"authorizing":False,"policy_mutated":False}


def reconcile(core: dict, policies: dict, bindings=None) -> dict:
    """Compute requested capabilities for all discovered sites; never confer authority."""
    if (not isinstance(core, dict) or core.get("contract") != PROJECT_CONTRACT
        or core.get("status") != "ORIGINAL_CORE_AND_LEGACY_TRANSPORT_SEMANTICS_SEPARATED"
        or core.get("original_authority") != "live_mad4b_company_execution_resolver"
        or core.get("native_ssh_grant_authority") != "original_core_305_transport_grant"
        or any(core.get(x) is not False for x in ("grants_created", "operations_executed", "production_mutated"))):
        raise InvalidAuthoritySource("LIVE_ORIGINAL_CORE_PROJECTION_REQUIRED")
    sites = core.get("targets")
    if not isinstance(sites, list) or type(core.get("target_count")) is not int or len(sites) != core["target_count"]:
        raise InvalidAuthoritySource("LIVE_TARGET_COUNT_INVALID")
    if not isinstance(policies, dict) or not policies:
        raise InvalidAuthoritySource("LIVE_SIGNED_HOST_POLICY_REQUIRED")
    for host, policy in policies.items():
        if (not isinstance(host, str) or not isinstance(policy, dict)
            or policy.get("contract") != HOST_CONTRACT or policy.get("host_id") != host
            or policy.get("revoked") is not False or policy.get("principal") != "root"
            or not isinstance(policy.get("scopes"), dict)):
            raise InvalidAuthoritySource("HOST_POLICY_CONTRACT_INVALID")
    bindings = {} if bindings is None else bindings
    if not isinstance(bindings,dict) or set(bindings)-set(policies):
        raise InvalidAuthoritySource("RUNTIME_BINDINGS_HOST_UNKNOWN")
    for host, registry in bindings.items():
        if (not isinstance(registry,dict) or registry.get("contract") != BINDINGS_CONTRACT
                or registry.get("host_id") != host or not isinstance(registry.get("targets"),dict)):
            raise InvalidAuthoritySource("RUNTIME_BINDINGS_CONTRACT_INVALID")
    seen = set()
    result = []
    for site in sites:
        if not isinstance(site, dict):
            raise InvalidAuthoritySource("ORIGINAL_SITE_NOT_OBJECT")
        key, uuid, origin = site.get("target"), site.get("site_uuid"), site.get("canonical_origin")
        if (not isinstance(key, str) or key.count(":") != 1):
            raise InvalidAuthoritySource("SITE_SCOPE_INVALID")
        company, env = key.split(":")
        if not COMPANY_RE.fullmatch(company) or env not in ("staging", "production"):
            raise InvalidAuthoritySource("SITE_SCOPE_INVALID")
        if key in seen:
            raise InvalidAuthoritySource("DUPLICATE_SITE_SCOPE")
        seen.add(key)
        if not isinstance(origin, str) or not origin.startswith("https://") or "/" in origin[8:]:
            raise InvalidAuthoritySource("CANONICAL_ORIGIN_INVALID")
        if (site.get("legacy_operations_are_not_native_write_grants") is not True
            or site.get("grant_or_job_issued_by_projection") is not False
            or site.get("original_312_job_verified_by_projection") is not False
            or site.get("original_313_receipt_verified_by_projection") is not False
            or site.get("production_mutated") is not False):
            raise InvalidAuthoritySource("SITE_AUTHORITY_PROJECTION_CONTRACT_INVALID")
        operations = site.get("operations")
        if not isinstance(operations, dict) or set(operations) != REQUIRED_OPERATIONS:
            raise InvalidAuthoritySource("ORIGINAL_OPERATIONS_MISSING")
        if not all(isinstance(v, dict) for v in operations.values()):
            raise InvalidAuthoritySource("ORIGINAL_OPERATION_INVALID")
        hosts = []
        for host, policy in policies.items():
            scope = policy["scopes"].get(key)
            if scope is None:
                continue
            if not isinstance(scope, dict):
                raise InvalidAuthoritySource("HOST_SCOPE_INVALID")
            # A historical unbound scope (missing UUID/origin) must NOT
            # certify host authority, but must not block other companies.
            # A nonempty *different* identity is a real conflict.
            observed_uuid, observed_origin = scope.get("site_uuid"), scope.get("canonical_origin")
            if (observed_uuid not in (None, "", uuid)
                or observed_origin not in (None, "", origin)):
                raise InvalidAuthoritySource("HOST_SCOPE_IDENTITY_CONFLICT")
            if not _exact_uuid(uuid) or observed_uuid != uuid or observed_origin != origin:
                continue
            hosts.append((host, policy, scope))
        if len(hosts) > 1:
            raise InvalidAuthoritySource("MULTIPLE_HOSTS_CLAIM_SAME_SITE")
        identity = identity_observation(key, uuid, origin, policies, bindings)
        exact_site = _exact_uuid(uuid)
        host = hosts[0][0] if hosts else None
        policy = hosts[0][1] if hosts else None
        scope = hosts[0][2] if hosts else None
        host_full = bool(hosts
            and policy.get("allow_general_shell") is True
            and policy.get("allow_raw_sql") is True
            and scope.get("allow_operator") is True
            and scope.get("allow_mutation") is True
            and scope.get("allow_sql") is True
            and scope.get("allow_production_mutation") is (env == "production"))
        # SQL is a distinct native operator lane. Do not conflate it with
        # WordPress breakglass, full shell, or an Original 305 transport pair.
        sql_read_scope = bool(hosts and policy.get("allow_raw_sql") is True
                              and scope.get("allow_operator") is True
                              and scope.get("allow_sql") is True)
        sql_mutation_scope = bool(sql_read_scope and scope.get("allow_mutation") is True
                                  and (env != "production" or
                                       scope.get("allow_production_mutation") is True))
        sql_observation = {
            "contract": "mad4b.native-sql-scope-observation.v1",
            "provider": "native_vps_operator",
            "host_scope_bound": bool(hosts),
            "read_scope_observed": sql_read_scope,
            "mutation_scope_observed": sql_mutation_scope,
            "state": ("NATIVE_SQL_SCOPE_OBSERVED" if sql_read_scope
                      else "NATIVE_SQL_SCOPE_NOT_OBSERVED"),
            "runtime_target_verified_by_projection": False,
            "execution_verified_by_projection": False,
            "wordpress_breakglass_authorized_by_projection": False,
            "broker_dispatch_authorized_by_projection": False,
            "requires_exact_command_and_readback": True,
            "requires_backup_and_rollback_for_mutation": True,
            "authorizing": False,
        }
        original_305 = site.get("original_305_native_ssh_active_pair_present") is True
        admitted = all(operations[op].get("eligible_for_native_wordpress_operation") is True
                       for op in REQUIRED_OPERATIONS)
        blockers = []
        if not exact_site or site.get("identity_registered_by_original_305") is not True:
            blockers.append("EXACT_ORIGINAL_CORE_SITE_IDENTITY_PENDING")
        if not hosts:
            blockers.append("EXACT_HOST_SCOPE_AND_BINDING_PENDING")
        elif not host_full:
            blockers.append("FULL_SHELL_SQL_AND_HOST_SCOPE_PENDING")
        if not original_305:
            blockers.append("ORIGINAL_305_ACTIVE_TRANSPORT_GRANT_PENDING")
        if not admitted:
            blockers.append("ORIGINAL_NATIVE_OPERATION_ADMISSION_PENDING")
        # 312/313 and host credential/manager issuer proofs must still be
        # independently checked when executing, not inferred from this report.
        blockers.append("INDEPENDENT_EXECUTION_AND_313_RECEIPT_REQUIRED")
        if env == "production":
            blockers.append("SEPARATE_PRODUCTION_OPERATION_APPROVAL_REQUIRED")
        result.append({
            "target": key, "site_uuid": uuid, "canonical_origin": origin,
            "verified_host_scope_id": host, "requested_capabilities": list(CAPABILITIES),
            "default_capability_preset": "full_host_authority",
            "site_identity_registered": site.get("identity_registered_by_original_305") is True,
            "full_host_scope_observed": host_full,
            "native_sql": sql_observation,
            "identity_sources": identity,
            "original_305_active_pair_observed": original_305,
            "native_operations_admitted_by_original_core": admitted,
            "state": "PENDING_SITE_SPECIFIC_AUTHORITY",
            "blockers": blockers,
            "grants_created": False, "operations_executed": False,
            "production_mutated": False,
        })
    if type(core.get("company_count")) is not int or core["company_count"] != len({v["target"].split(":")[0] for v in result}):
        raise InvalidAuthoritySource("LIVE_COMPANY_COUNT_INVALID")
    return {
        "contract": RESULT_CONTRACT,
        "source": "exact_original_core_readback_plus_root_protected_host_policy",
        "company_count": core["company_count"], "target_count": len(result),
        "targets": sorted(result, key=lambda item: item["target"]),
        "wildcard_grants_created": False, "grants_created": False,
        "operations_executed": False, "production_mutated": False,
    }


def root_json(path: Path) -> dict:
    st = path.lstat()
    if not path.is_file() or path.is_symlink() or st.st_uid != 0 or st.st_mode & 0o077 or st.st_size > 1_000_000:
        raise InvalidAuthoritySource("ROOT_PROTECTED_AUTHORITY_SOURCE_REQUIRED")
    return json.loads(path.read_text())


def live_once() -> dict:
    if os.geteuid() != 0:
        raise InvalidAuthoritySource("REGISTERED_LOCAL_ROOT_READBACK_REQUIRED")
    st = CORE.lstat()
    if not CORE.is_file() or CORE.is_symlink() or st.st_uid != 0 or st.st_mode & 0o022:
        raise InvalidAuthoritySource("ORIGINAL_CORE_READBACK_SCRIPT_UNTRUSTED")
    completed = subprocess.run([sys.executable, str(CORE), "once"], capture_output=True, text=True, timeout=195, check=False)
    if completed.returncode != 0:
        raise InvalidAuthoritySource("ORIGINAL_CORE_LIVE_READBACK_FAILED")
    core = root_json(REPORT)
    observed = core.get("observed_utc")
    try:
        t = datetime.datetime.fromisoformat(observed)
        age = (datetime.datetime.now(datetime.timezone.utc) - t).total_seconds()
        if t.tzinfo is None or not 0 <= age <= 300:
            raise ValueError("stale")
    except (ValueError, TypeError):
        raise InvalidAuthoritySource("ORIGINAL_CORE_READBACK_STALE")
    policy = root_json(HOST)
    registry = root_json(BINDINGS)
    return reconcile(core, {policy["host_id"]: policy}, {policy["host_id"]: registry})


if __name__ == "__main__":
    a = argparse.ArgumentParser()
    a.add_argument("operation", choices=("once",))
    args = a.parse_args()
    try:
        print(json.dumps(live_once(), sort_keys=True))
    except (OSError, TypeError, ValueError, subprocess.TimeoutExpired) as exc:
        print(json.dumps({"state":"DENIED","reason":str(exc),"grants_created":False}), file=sys.stderr)
        raise SystemExit(2)
