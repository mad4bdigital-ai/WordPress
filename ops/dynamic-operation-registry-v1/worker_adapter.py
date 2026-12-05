#!/usr/bin/env python3
"""Additive dynamic 306 worker adapter, gated by original first-party install.

The old 306 Worker may retain all legacy operations. Once FIRST-PARTY
installed, it can call digest_table() + execute_claimed(). Neither reads
arbitrary commands from Central nor executes an unclaimed original Job.
"""
from __future__ import annotations

import json
import os
from pathlib import Path
import re
import stat
import subprocess
import sys
from typing import Any

import admission
import registry

INSTALLED_REGISTRY = Path(
    "/opt/mad4b-company-transport/native-313-independent/"
    "dynamic-operation-registry-v1/enrolled"
)
INSTALLED_PLANS = Path(
    "/var/lib/mad4b/dynamic-operation-registry/plans"
)
RESERVATIONS = Path(
    "/opt/mad4b-company-transport/native-313-independent/reserved"
)
HEX = re.compile(r"^[a-f0-9]{64}$")


def indexed_plans(index: registry.Registry, plan_store: Path) -> dict[str, dict]:
    """Return signed-command digests computed from *enrolled* immutable plans."""
    store = Path(plan_store)
    registry.require(store.is_absolute() and store.is_dir() and
                     not store.is_symlink() and store.stat().st_uid == 0 and
                     not store.stat().st_mode & 0o022,
                     "FIRST_PARTY_PLAN_STORE_NOT_INSTALLED")
    paths = sorted(store.glob("*.json"))
    registry.require(len(paths) <= 256, "DYNAMIC_PLAN_REGISTRY_LIMIT_EXCEEDED")
    rows: dict[str, dict] = {}
    for path in paths:
        digest=path.stem
        registry.require(HEX.fullmatch(digest) is not None,
                         "DYNAMIC_PLAN_FILENAME_INVALID")
        # Match the immutable first-party manifests ONCE for this plan.
        # Do not derive the operation from unsigned Job metadata.
        raw=registry.checked_json(path,store)
        matching={
            op:manifest for op,manifest in index.manifests.items()
            if raw.get("contract")==manifest.get("plan_contract")
        }
        # Database references are typed and discoverable but not executable
        # by the existing WordPress/Host worker. Do not attempt association
        # loading or fall back to a legacy provider for their plan contract.
        if any(m.get("command",{}).get("format")==registry.DATABASE_FORMAT
               for m in matching.values()):
            continue
        # Original 312 Host Anchor plans belong to a separate authority lane.
        # They must never enter the generic 306 plan-association verifier,
        # nor prevent unrelated WordPress operations from being discovered.
        # Mixed-format contracts are not eligible for this exception.
        if matching and all(
            m.get("command",{}).get("format")==registry.HOST_ANCHOR_FORMAT
            and m.get("source_family")==registry.HOST_ANCHOR_FAMILY
            and op in registry.HOST_ANCHOR_OPERATIONS
            for op,m in matching.items()
        ):
            continue
        protected_ops={
            op:manifest for op,manifest in matching.items()
            if manifest.get("source_family") is not None
        }
        if protected_ops:
            # Enrolling any source-family provider makes this shared plan
            # contract fail closed. In particular, an unsigned pending plan
            # cannot fallback to a legacy provider sharing the same contract.
            registry.require(all(
                isinstance(m.get("source_family"),str) and
                m.get("source_family") and
                isinstance(m.get("hooks"),dict) and
                isinstance(m["hooks"].get("operation_association"),dict)
                for m in protected_ops.values()),
                "ORIGINAL306_SOURCE_ASSOCIATION_HOOK_REQUIRED")
            # A single verifier implementation, pinned in *each* enrolled
            # source manifest, covers every operation sharing this contract.
            hooks={(
                m["hooks"]["operation_association"].get("path"),
                m["hooks"]["operation_association"].get("sha256"),
                m["hooks"]["operation_association"].get("entrypoint")
            ) for m in protected_ops.values()}
            registry.require(len(hooks)==1,
                "ORIGINAL306_ASSOCIATION_HOOK_CONFLICT")
            trust=getattr(index,"operation_association_authority",None)
            registry.require(isinstance(trust,dict) and
                             isinstance(trust.get("store"),Path) and
                             isinstance(trust.get("issuer_public_key_b64"),str),
                             "ORIGINAL306_SIGNED_ASSOCIATION_TRUST_NOT_ENROLLED")
            source_operation=next(iter(sorted(protected_ops)))
            callback=registry.load_provider_hook(
                index,source_operation,"operation_association")
            try:
                proof=callback(raw,index,trust["store"],
                               trust["issuer_public_key_b64"])
            except ValueError as exc:
                # Missing or expired historical association must make THIS
                # plan non-dispatchable, not disable unrelated valid plans.
                # All other errors (tampering, scope drift, untrusted store,
                # hook source change) still abort the full registry index.
                if str(exc) in (
                    "ASSOCIATION_FILE_NOT_ENROLLED", "ASSOCIATION_EXPIRED"
                ):
                    continue
                raise
            operation=proof.get("operation_id") if isinstance(proof,dict) else None
            registry.require(
                isinstance(proof,dict) and
                proof.get("state")=="SIGNED_PLAN_ASSOCIATION_VERIFIED_ONLY" and
                proof.get("plan_sha256")==digest and
                proof.get("site_uuid")==raw.get("site_uuid") and
                proof.get("issuer")=="mad4b-first-party-plan-association" and
                proof.get("authority_issued") is False and
                proof.get("job_claimed") is False and
                proof.get("original313_signed_receipt_issued") is False and
                # A signed selection may target an enrolled LEGACY provider
                # sharing this plan contract. This is never an unsigned
                # fallback: the same independently signed association must
                # select the exact manifest and operation. Otherwise source
                # enrollment would strand existing plans permanently.
                operation in matching and
                proof.get("manifest_sha256")==registry.sha(
                    registry.canonical(matching[operation])),
                "ORIGINAL306_SIGNED_ASSOCIATION_NOT_EXCLUSIVE")
            selected=[(operation,matching[operation])]
        else:
            selected=sorted(matching.items())
        for operation,manifest in selected:
            # Host Anchor v2 is a separate Original306/312/313 authority lane.
            # Never index its plan as the generic WordPress executable or
            # accept an unsigned fallback to wpcli.argv.json.v1.
            if manifest.get("command", {}).get("format") == registry.HOST_ANCHOR_FORMAT:
                continue
            plan=admission.checked_plan(store,digest,manifest)
            sha=index.command_sha256(operation,plan["plan_sha256"])
            registry.require(sha not in rows,
                             "DYNAMIC_COMMAND_DIGEST_COLLISION")
            rows[sha]={"operation":operation,"plan":plan}
    return rows


def digest_table(index: registry.Registry, plan_store: Path) -> dict[str,str]:
    return {digest:row["operation"] for digest,row in
            indexed_plans(index,plan_store).items()}


def provider_preclaim(index: registry.Registry, plan_store: Path,
                      job_id: str, command_sha256: str) -> bool:
    """Manifest-driven Original 306 admission for future operations.

    This is a pre-Claim read; a first-party original 312 cannot yet be
    evaluated as a claimed Job. The pinned provider-specific admission must
    require the exact queued 305 Job and independently enrolled Original 313,
    plus the signed provider grant. No command can make this run merely by
    adding a field to a public WordPress request.
    """
    if (not isinstance(job_id,str) or
        re.fullmatch(r"[a-f0-9]{32}",job_id) is None or
        not isinstance(command_sha256,str) or
        HEX.fullmatch(command_sha256) is None):
        return False
    try:
        entry=indexed_plans(index,plan_store).get(command_sha256)
        if not isinstance(entry,dict):
            return False
        operation=entry["operation"]
        # Discovery of a historical plan is not admission to the generic
        # apply lane. Until the independently reviewed receipt-only adapter
        # is released, do not claim or reserve this operation.
        if operation=="company.code.release.receipt.reconcile":
            return False
        # The Registry owns operation resolution and source verification/import for ALL provider
        # hooks, including legacy Preclaim and new optional capabilities.
        # No second dynamic-import policy is maintained in the Worker.
        preclaim=registry.load_provider_hook(index,operation,"preclaim",
                                             legacy_entrypoint="verify_claimable")
        state=preclaim(
            index,entry["plan"],job_id,command_sha256)
        return (isinstance(state,dict) and
            state.get("contract")=="mad4b.original306.dynamic-provider-preclaim.v1"
            and state.get("state")==
              "REGISTERED_PROVIDER_ORIGINAL_305_EXACT_SIGNED_PRECLAIM"
            and state.get("operation_id")==operation
            and state.get("job_id")==job_id
            and state.get("command_sha256")==command_sha256
            and state.get("original_313_finalizer_enrolled") is True
            and state.get("provider_release_grant_verified") is True
            and state.get("new_grant_issued") is False
            and state.get("new_job_issued") is False
            and state.get("original_313_certified") is False)
    except (Exception,ValueError):
        # Never produce a claim as a fallback to unavailable broker/313.
        return False


def select(index: registry.Registry, store: Path,
           original_job: dict, original_pending: dict) -> dict:
    cmd=original_job.get("command_sha256")
    registry.require(isinstance(cmd,str) and HEX.fullmatch(cmd),
                     "DYNAMIC_JOB_COMMAND_MISSING")
    table=indexed_plans(index,store)
    registry.require(cmd in table, "DYNAMIC_OPERATION_NOT_REGISTERED")
    row=table[cmd]
    return admission.resolve_claimed(index,row["operation"],row["plan"],
                                     original_job,original_pending)


def diagnose_host_anchor_v2_provider(index: registry.Registry) -> dict:
    """Read-only typed provider enrollment check, NOT a Host issue/revoke issuer.

    Both signed-issuer manifest pins and an independently rooted Original312
    public key must be present. The original Worker can use this to decide
    whether to route a future signed Job into the dedicated original lane.
    A manifest name alone must never be counted as execution authorization.
    """
    registry.require(type(index) is registry.Registry,
                     "ORIGINAL_HOST_V2_FIRST_PARTY_REGISTRY_REQUIRED")
    registry.require(index.host_anchor_312_public_key is not None,
                     "ORIGINAL_HOST_V2_312_ISSUER_NOT_ENROLLED")
    operations = sorted(registry.HOST_ANCHOR_OPERATIONS)
    manifests = [index.resolve(op) for op in operations]
    registry.require(all(
        m.get("resource_kind") == "host_anchor"
        and m.get("source_family") == registry.HOST_ANCHOR_FAMILY
        and m.get("job_type") == "signed_remote_hostinger_wpcli_v2"
        and m.get("execution_enabled") is False
        for m in manifests
    ), "ORIGINAL_HOST_V2_TYPED_SIGNER_PROVIDER_DRIFT")
    return {
        "contract": "mad4b.original306.host-v2-provider-enrollment.v1",
        "enrolled_operations": operations,
        "typed_registry_and_signer_pin_verified": True,
        "original312_signed_job_verified": False,
        "original313_signed_receipt_verified": False,
        "issue_or_revoke_enabled": False,
        "execution_authorized": False,
    }


def review_receipt_only_claimed(index, store, original_job, original_claim):
    """Internal, non-dispatching review candidate; generic lane stays blocked."""
    candidate=select(index,store,original_job,original_claim)
    operation=candidate["operation_id"]
    registry.require(operation=="company.code.release.receipt.reconcile",
                     "RECEIPT_ONLY_OPERATION_REQUIRED")
    hook=registry.load_provider_hook(index,operation,"receipt_only_readback")
    plan=indexed_plans(index,store)[candidate["command_sha256"]]["plan"]
    registry.require(plan["plan_sha256"]==candidate["plan_sha256"],
                     "RECEIPT_ONLY_PLAN_CHANGED")
    checked=admission.verify_claimed_312(candidate,admission.fresh_original_312(
        candidate["job_id"],candidate["command_sha256"]))
    result=hook(index,checked,plan)
    registry.require(isinstance(result,dict) and
        result.get("contract")=="mad4b.original306.receipt-only-evidence.v1" and
        result.get("state")=="RECEIPT_ONLY_POSTIMAGE_VERIFIED_PENDING_ORIGINAL_313" and
        result.get("job_id")==candidate["job_id"] and
        result.get("plan_sha256")==candidate["plan_sha256"] and
        result.get("original_job_id")==plan["original_job_id"] and
        result.get("original_313_certified") is False and
        result.get("production_mutation") is False and
        result.get("job_replayed") is False and
        result.get("authorizing") is False and result.get("reservation_created") is False,
        "RECEIPT_ONLY_HOOK_RESULT_INVALID")
    return result


def execute_claimed(original_job: dict, original_pending: dict) -> dict:
    """Installed 306 hook only, never exposed as a public WordPress Ability."""
    registry.require(os.geteuid() == 0,"ORIGINAL_ROOT_EXECUTOR_REQUIRED")
    registry.require(INSTALLED_REGISTRY.exists() and
                     INSTALLED_PLANS.exists(),
                     "FIRST_PARTY_DYNAMIC_REGISTRY_NOT_INSTALLED")
    index=registry.Registry(INSTALLED_REGISTRY)
    candidate=select(index,INSTALLED_PLANS,original_job,original_pending)
    registry.require(candidate["operation_id"]!="company.code.release.receipt.reconcile",
                     "RECEIPT_ONLY_SPECIALIZED_EXECUTOR_NOT_ENROLLED")
    authority=admission.fresh_original_312(
        candidate["job_id"],candidate["command_sha256"])
    checked=admission.verify_claimed_312(candidate,authority)
    operation=checked["operation_id"]
    m=index.resolve(operation)
    handler=Path(checked["handler_path"])
    registry.require(registry.sha(registry.protected_file(
        handler,index.root,maximum=2_000_000)) ==
        m["handler"]["sha256"],"HANDLER_CHANGED_AFTER_ADMISSION")
    # Original job is reserved BEFORE execution, so timeout can never replay
    # an uncertain WordPress mutation. No operator may delete this as a retry.
    lock=RESERVATIONS
    registry.require(lock.is_dir() and not lock.is_symlink() and
                     lock.stat().st_uid==0 and not lock.stat().st_mode & 0o077,
                     "ORIGINAL_RESERVATION_STORE_UNTRUSTED")
    reservation=lock/(candidate["job_id"]+".reserved")
    fd=os.open(reservation,os.O_CREAT|os.O_EXCL|os.O_WRONLY|
               getattr(os,"O_NOFOLLOW",0),0o600)
    with os.fdopen(fd,"w") as stream:
        stream.write("dynamic:"+operation+" "+candidate["command_sha256"]+"\n")
        stream.flush();os.fsync(stream.fileno())
    # No shell, no argv sourced from the Job. Handler validates its own
    # exact broker release grant and pinned WordPress release policy again.
    p=subprocess.run([sys.executable,str(handler),
                      "--job",candidate["job_id"],
                      "--plan-sha256",candidate["plan_sha256"]],
                     capture_output=True,text=True,timeout=320,check=False)
    if p.returncode:
        raise registry.RegistryDenied(
            "DYNAMIC_HANDLER_FAILED_RECEIPT_RECONCILIATION_REQUIRED")
    try:
        result=json.loads(p.stdout.strip().splitlines()[-1])
    except (IndexError,ValueError) as exc:
        raise registry.RegistryDenied("DYNAMIC_HOST_RESULT_INVALID") from exc
    registry.require(result.get("state") ==
                     "HOST_APPLIED_PENDING_INDEPENDENT_ORIGINAL_313" and
                     result.get("job_id")==candidate["job_id"] and
                     result.get("plan_sha256")==candidate["plan_sha256"] and
                     result.get("original_313_certified") is False,
                     "DYNAMIC_HOST_READBACK_REQUIRED")
    return {
        "contract":"mad4b.dynamic-306-worker-result.v1",
        "state":"HOST_EXECUTED_PENDING_INDEPENDENT_ORIGINAL_313",
        "job_id":candidate["job_id"],"operation_id":operation,
        "original_312_verified":True,
        "original_313_certified":False,
        "grant_created":False,
        "central_313_receipt_created":False,
    }
