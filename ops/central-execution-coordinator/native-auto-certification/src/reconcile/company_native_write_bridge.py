"""MAD4B Company Manager -> original Native 305/312/313 read-only acceptance.

This module never performs execution or grants, and never treats an installed
Option canary as support for general content, strategy or commerce writes.
"""
from __future__ import annotations
from datetime import datetime, timezone
from .native_scoped_write_contract import CONTRACT as SCOPED_WITNESS_CONTRACT, INTENTS as SIGNED_WRITE_INTENTS
import re
from urllib.parse import urlsplit
from uuid import UUID
from typing import Any

WRITE_INTENTS = ("content.write", "strategy.write", "operations.write", "commerce.write")
ORIGINAL_CANARY = "wpcli.option.update"
EXPECTED_CONTRACT = "mad4b.company-native-write-preflight.v1"
REPORT_CONTRACT = "mad4b.company-native-original-operation-bridge.v1"


def evaluate(
    *,
    company: str,
    environment: str,
    site_uuid: str,
    canonical_origin: str,
    exact_preflights: dict[str, dict[str, Any]],
    original_transport: dict[str, Any],
    original_worker: dict[str, Any],
    original_313: dict[str, Any] | None = None,
    manager_entitlements: dict[str, dict[str, Any]] | None = None,
) -> dict[str, Any]:
    """Separate existing host WP-CLI capability from operation-specific jobs.

    All inputs are independently observed; no input grants execution by itself.
    The four write operations must each have their own original 312 handler.
    """
    try:
        if str(UUID(site_uuid)) != site_uuid:
            raise ValueError("EXACT_SITE_UUID_REQUIRED")
    except (ValueError, AttributeError, TypeError) as err:
        raise ValueError("EXACT_SITE_UUID_REQUIRED") from err
    url = urlsplit(canonical_origin)
    if (url.scheme != "https" or not url.hostname or url.port is not None
            or url.username or url.password or url.query or url.fragment
            or url.path not in ("",)
            or canonical_origin != f"https://{url.hostname}"):
        raise ValueError("EXACT_CANONICAL_ORIGIN_REQUIRED")
    exact = (original_transport.get("contract")
             == "mad4b.company-native-wpcli-auto-readiness.v1"
             and original_transport.get("company") == company
             and original_transport.get("environment") == environment
             and original_transport.get("target_uuid") == site_uuid)
    # Seed 313 is a one-time lineage proof of the currently enrolled company
    # Site UUID. Its periodic readiness timestamp is NOT an authorization
    # renewal requirement. Original Central preflight re-verifies the current
    # grant, host transport, exact Site UUID and target identity on every run.
    access_lineage = (exact
                   and original_transport.get("cutover_state") == "COMPLETE_VERIFIED"
                   and isinstance(original_transport.get("checks"), dict)
                   and all(original_transport["checks"].get(field) is True for field in (
                       "exact_new_company_identity", "305_original_pair_enrolled",
                       "native_signed_host_proof_fresh", "target_profile_exact",
                       "target_host_binding_verified",
                       "independent_313_native_wpcli_receipt_certified",
                       "full_wpcli_active_readback",
                   )))
    live_access = (access_lineage
                   and original_transport.get("state") == "FULL_WPCLI_ACCESS_ACTIVE"
                   and original_transport.get("access_active") is True)
    worker_code = bool(original_worker.get("native_signed_option_provider_deployed"))
    # Original existing executor covers *only* the verified option canary; it
    # does not imply execution for arbitrary WordPress API operations.
    scopes = {}
    for intent in WRITE_INTENTS:
        p = exact_preflights.get(intent) or {}
        bound = (p.get("contract") == EXPECTED_CONTRACT
                 and p.get("company_code") == company
                 and p.get("environment") == environment
                 and p.get("site_uuid") == site_uuid
                 and p.get("canonical_origin") == canonical_origin)
        fresh_original_grant = (bound
            and p.get("original_transport_verified") is True
            and p.get("transport_provider_ready") is True
            and p.get("scope_preflight_passed") is True)
        # Do not demand a new human approval or a refreshed legacy report
        # after an original 305/313 enrollment, provided the live original
        # WordPress Core still verifies the currently bound exact grant.
        original_305 = (access_lineage and fresh_original_grant)
        manager=(manager_entitlements or {}).get(intent) or {}
        manager_verified=(manager.get("assignment_authorized") is True
            and manager.get("manager_membership_active") is True
            and manager.get("company_binding_verified") is True
            and manager.get("execution_target_environment")==environment
            and manager.get("execution_target_site_uuid")==site_uuid)
        handler_registered = bound and p.get("operation_provider_registered") is True
        handler = (original_305 and handler_registered
                   and p.get("operation_provider_ready") is True
                   and p.get("target_wordpress_actor_capability_verified") is True)
        # An independent 313 from another operation cannot certify the current
        # scope, even if site UUID or worker code hashes match.
        cert = (original_313 or {}).get(intent) or {}
        executed = (handler and cert.get("contract") ==
                    "mad4b.company-native-write-executor.v1"
                    and cert.get("company_code") == company
                    and cert.get("environment") == environment
                    and cert.get("site_uuid") == site_uuid
                    and cert.get("canonical_origin") == canonical_origin
                    and cert.get("intent") == intent
                    and cert.get("state") == "ORIGINAL_EXACT_WRITE_AND_ROLLBACK_CERTIFIED"
                    and cert.get("native_wordpress_capability_verified") is True
                    and isinstance(cert.get("verified_at_epoch"), int)
                    and 0 <= datetime.now(timezone.utc).timestamp()
                        - cert["verified_at_epoch"] < 900
                    and cert.get("executor_authenticated") is True
                    and cert.get("readback_handler_verified") is True
                    and cert.get("rollback_handler_verified") is True
                    and isinstance(cert.get("receipt_sha256"), str)
                    and re.fullmatch(r"[a-f0-9]{64}", cert["receipt_sha256"]) is not None)
        blockers = []
        if not original_305:
            blockers.append("EXACT_ORIGINAL_305_SITE_TRANSPORT_NOT_READY")
        if not handler_registered:
            blockers.append("EXACT_OPERATION_PROVIDER_NOT_REGISTERED")
        elif not handler:
            blockers.append("ORIGINAL_312_OPERATION_HANDLER_NOT_CERTIFIED")
        if not executed:
            blockers.append("NO_EXACT_OPERATION_ORIGINAL_313_POSTCONDITION_RECEIPT")
        scopes[intent] = {
            "scoped_witness_validator_source": SCOPED_WITNESS_CONTRACT
                if intent in SIGNED_WRITE_INTENTS else None,
            "scope_witness_is_not_312_313_authority": True,
            "scope_bound": bound,
            "original_transport_preflight_verified": fresh_original_grant,
            "original_access_report_current": live_access,
            "original_enrollment_lineage_verified": access_lineage,
            "current_central_manager_delegation_verified":manager_verified,
            "original_305_ready": original_305,
            "original_305_authority_source": (
                "FRESH_CENTRAL_ORIGINAL_GRANT_PREFLIGHT_WITH_ORIGINAL_ENROLLMENT"
                if original_305 else "NOT_VERIFIED"),
            "per_job_manual_owner_renewal_required": False if original_305 else None,
            "provider_registered": handler_registered,
            "original_312_handler_verified": handler,
            "original_313_write_verified": executed,
            "original_313_receipt_sha256":cert.get("receipt_sha256") if executed else None,
            "original_313_verified_at_epoch":cert.get("verified_at_epoch") if executed else None,
            "execution_performed_by_bridge": False,
            "state": ("EXACT_313_VERIFIED" if executed else
                      "ORIGINAL_312_HANDLER_PENDING" if original_305 and handler_registered
                      else "ORIGINAL_305_OR_REGISTRATION_PENDING"),
            "blockers": blockers,
        }
    return {
        "contract": REPORT_CONTRACT,
        "company": company,
        "environment": environment,
        "site_uuid": site_uuid,
        "canonical_origin": canonical_origin,
        "original_engine": {
            "name": "mad4b-original-305-306-312-313",
            "single_worker_reused": True,
            "original_305_access_verified": live_access,
            "original_305_enrollment_lineage_verified": access_lineage,
            "original_305_fresh_grant_preflight_verified":
                any(v["original_305_ready"] for v in scopes.values()),
            "existing_option_canary_worker_installed": worker_code,
            "existing_worker_operation": ORIGINAL_CANARY if worker_code else None,
            "existing_worker_not_general_scoped_write": True,
        },
        "scopes": scopes,
        "original_jobs_created": False,
        "grants_minted": False,
        "write_executed": False,
    }
