"""Automatic per-operation admission/reconciliation for original Native 305/312/313.

This is an evidence-driven state machine. It neither signs receipts nor creates
a new executor or elevates a company manager. Source of truth remains original
Central WordPress and the independently verified 313 native receipt.
"""
from __future__ import annotations

from collections.abc import Mapping
from datetime import datetime, timezone
from typing import Any

CONTRACT="mad4b.company-native-auto-certification.v1"
WRITE_INTENTS=("content.write","strategy.write","operations.write","commerce.write")
STATES=(
    "BLOCKED_SITE_OR_ORIGINAL_305",
    "WAITING_OPERATION_PROVIDER",
    "WAITING_SIGNED_312_CAPABILITY",
    "READY_FOR_ORIGINAL_305_JOB",
    "JOB_QUEUED_FOR_ORIGINAL_WORKER",
    "EXECUTED_WAITING_INDEPENDENT_313",
    "ORIGINAL_313_CERTIFIED_RECONCILE_REQUIRED",
)
ACCEPTED_JOB_STATES=(
    "QUEUED_FOR_VPS_BROKER_CLAIM",
    "BROKER_CLAIMED_PENDING_INDEPENDENT_HOST_AUTHORITY",
    "EXECUTED_PENDING_INDEPENDENT_READBACK",
    "WPCLI_NATIVE_EXECUTION_READBACK_VERIFIED",
)

def canonical_site(job:Mapping[str,Any],site:Mapping[str,Any],intent:str)->bool:
    if not isinstance(job,Mapping):
        return False
    expected={
        "company":site["company"],"environment":site["environment"],
        "site_uuid":site["site_uuid"],
        "canonical_origin":site["canonical_origin"],
        "operation":"company.remote.wpcli.full",
        "domain_intent":intent,
        "job_type":"signed_vps_wpcli",
        "command_format":"wpcli.argv.json.v1",
    }
    return (
        all(job.get(k)==v for k,v in expected.items())
        and job.get("state") in ACCEPTED_JOB_STATES
        and type(job.get("original_owner_authenticated")) is bool
        and job["original_owner_authenticated"] is True
        and job.get("original_305_verified") is True
        and job.get("original_grant_active") is True
        and isinstance(job.get("job_id"),str)
        and len(job["job_id"])==32
    )


def project(
    *,
    target_key:str,
    bridge:Mapping[str,Any],
    operation_jobs:Mapping[str,Any],
    observed_epoch:int,
)->dict[str,Any]:
    if not isinstance(bridge,Mapping) or not isinstance(bridge.get("scopes"),Mapping):
        raise ValueError("ORIGINAL_NATIVE_BRIDGE_REQUIRED")
    if not isinstance(observed_epoch,int) or observed_epoch<=0:
        raise ValueError("OBSERVED_EPOCH_REQUIRED")
    company,sep,env=target_key.partition(":")
    if not sep or bridge.get("company")!=company or bridge.get("environment")!=env:
        raise ValueError("EXACT_COMPANY_ENVIRONMENT_BINDING_REQUIRED")
    site={
        "company":company,"environment":env,
        "site_uuid":bridge["site_uuid"],
        "canonical_origin":bridge["canonical_origin"],
    }
    rows={}
    for intent in WRITE_INTENTS:
        info=bridge["scopes"].get(intent)
        if not isinstance(info,Mapping):
            raise ValueError("ORIGINAL_NATIVE_SCOPE_NOT_OBSERVED")
        jobs=operation_jobs.get(intent,[])
        if not isinstance(jobs,list):
            raise ValueError("ORIGINAL_NATIVE_JOBS_NOT_LIST")
        authorized_jobs=[j for j in jobs if canonical_site(j,site,intent)]
        # Only select exact original claims. The "home" read-only canary has
        # no signed domain_intent and MUST never enter these collections.
        authorized_jobs.sort(key=lambda j:int(j.get("created_epoch",0)),reverse=True)
        job=authorized_jobs[0] if authorized_jobs else None
        # A v5 Original 313 signature proves one exact non-autoloaded
        # private first-touch resource. It does NOT certify unrestricted
        # Strategy/Operations changes, shared policy or Content/Commerce.
        # Source observer has independently checked the pinned Ed25519
        # signature, Original 305/306 records and persisted Central finish.
        private_drafts=[
            item for item in authorized_jobs
            if intent in ("strategy.write","operations.write")
            and item.get("state")=="WPCLI_NATIVE_EXECUTION_READBACK_VERIFIED"
            and item.get("private_draft_original_313_job_certified") is True
            and item.get("private_draft_313_is_not_generic_write_authority") is True
            and isinstance(item.get("private_draft_original_313_receipt_sha256"),str)
            and len(item["private_draft_original_313_receipt_sha256"])==64
            and all(c in "0123456789abcdef" for c in
                    item["private_draft_original_313_receipt_sha256"])
        ]
        private_proof=private_drafts[0] if private_drafts else None
        transport=(info.get("original_305_ready") is True
            and info.get("current_central_manager_delegation_verified") is True)
        # Standing central delegation is reusable. A newly required original
        # 305 Job is NOT a request for another Owner certificate. Until the
        # first-party signed native domain issuer exists, the current
        # authenticated original route may still need the Owner session.
        standing_delegation=transport and (
            info.get("per_job_manual_owner_renewal_required") is False
            and info.get("current_central_manager_delegation_verified") is True)
        automatic_issuer=info.get("original_305_domain_issuer_ready") is True
        provider=info.get("provider_registered") is True
        handler=info.get("original_312_handler_verified") is True
        certified=info.get("original_313_write_verified") is True
        if certified and not (transport and provider and handler):
            raise ValueError("ORIGINAL_313_CANNOT_CERTIFY_MISSING_ORIGINAL_305_312")
        if not transport and info.get("original_transport_preflight_verified") is True:
            stage="WAITING_FRESH_ORIGINAL_HOST_READBACK"
        elif not transport:
            stage=STATES[0]
        elif not provider:
            stage=STATES[1]
        elif private_proof and standing_delegation:
            stage="PRIVATE_DRAFT_313_VERIFIED_GENERAL_WRITE_POLICY_PENDING"
        elif not handler:
            stage=STATES[2]
        elif certified:
            stage=STATES[6]
        elif job:
            if job["state"] in ACCEPTED_JOB_STATES[2:]:
                stage=STATES[5]
            else:
                stage=STATES[4]
        elif not automatic_issuer:
            stage="WAITING_AUTOMATIC_ORIGINAL_305_DOMAIN_ISSUER"
        else:
            stage=STATES[3]
        rows[intent]={
            "state":stage,
            "transport_verified":transport,
            "original_transport_preflight_verified":info.get("original_transport_preflight_verified") is True,
            "host_access_report_current":info.get("original_access_report_current") is True,
            "provider_registered":provider,
            "signed_original_312_verified":handler,
            "original_305_job_id":job["job_id"] if job else None,
            "original_305_job_state":job["state"] if job else None,
            "signed_original_313_write_verified":certified,
            "original_313_receipt_sha256":info.get("original_313_receipt_sha256") if certified else None,
            "private_draft_first_touch_313_verified":private_proof is not None,
            "private_draft_original_job_id":private_proof["job_id"] if private_proof else None,
            "private_draft_original_313_receipt_sha256":(
                private_proof["private_draft_original_313_receipt_sha256"]
                if private_proof else None),
            "private_draft_is_not_generic_operation_authority":True,
            "reconcile_candidate":certified,
            "human_owner_session_required_for_new_job":(
                not bool(job) and not automatic_issuer),
            "per_job_manager_approval_required_by_policy": (
                False if standing_delegation else None),
            "standing_central_delegation_verified":standing_delegation,
            "automatic_original_305_domain_issuer_ready":automatic_issuer,
            "signing_and_original_313_are_automatic_job_proofs_not_owner_approvals":True,
            "no_unenrolled_wp_actor_required_for_central_native":True,
            "write_grant_minted_by_controller":False,
            "production_mutated_by_controller":False,
            "blockers":list(info.get("blockers",[])),
        }
    completed=[k for k,v in rows.items() if v["reconcile_candidate"]]
    private_draft_only=[
        k for k,v in rows.items() if v["private_draft_first_touch_313_verified"]]
    return {
        "contract":CONTRACT,
        "target_key":target_key,
        "company":site["company"],
        "environment":site["environment"],
        "site_uuid":site["site_uuid"],
        "canonical_origin":site["canonical_origin"],
        "observed_epoch":observed_epoch,
        "observed_utc":datetime.fromtimestamp(observed_epoch,timezone.utc).isoformat(),
        "operations":rows,
        "certified_intents":completed,
        "certified_private_draft_first_touch_intents":private_draft_only,
        "private_draft_receipts_by_intent":{
            k:rows[k]["private_draft_original_313_receipt_sha256"]
            for k in private_draft_only},
        "private_draft_proofs_do_not_grant_generic_operations":True,
        "all_four_original_313_verified":len(completed)==len(WRITE_INTENTS),
        "automatic_reconcile_eligible":bool(completed),
        "authorization_model":"single_central_standing_delegation_plus_per_job_305_312_313_proof",
        "original_executor_reused":True,
        "new_grants_created":False,
        "new_305_jobs_created":False,
        "original_313_receipts_created":False,
        "production_mutated":False,
    }
