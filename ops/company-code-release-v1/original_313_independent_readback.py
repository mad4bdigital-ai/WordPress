#!/usr/bin/env python3
"""Independent source-only Code Release file readback for original 313.

Observes actual WordPress files AFTER an independently authorized execution.
Never signs a Central receipt, creates a Job/Claim/Grant, or calls the mutating
Company Code Release operator. Original 313 finalization is a separate
first-party Broker path, not implied by this local evidence.
"""
from __future__ import annotations

import datetime as dt
import json
import hashlib
import re
import stat
from pathlib import Path
from typing import Callable

import company_code_release as release
capability_checks = release.capability_checks
import original_313_code_release_contract as original
import original_313_host_handler as handler



TOURS_CENTRAL_SITE_UUID = "e5e64bca-ed62-48d2-b2b3-dff693cd702a"
TOURS_CENTRAL_COMPANY = "tours-central"
TOURS_CENTRAL_ENVIRONMENT = "staging"
HTML_EPOCH_STATE = Path("/var/lib/mad4b/company-release-html-epoch/processed")
HTML_RELEVANT = re.compile(r"^wp-content/(?:mu-plugins|plugins|themes)/.+\.(?:php|js|mjs)$", re.I)

def require_html_cache_reconciled(plan: dict, receipt_path: Path, receipt: dict, *,
                                  marker_root: Path = HTML_EPOCH_STATE) -> None:
    """Gate Original313 readback on the exact host HTML-epoch reconciliation.

    Other sites and non-HTML releases retain their existing independent flow.
    A Tours.dev PHP/JS release cannot reach Original313 readback until the
    timer's root-private marker binds the exact immutable receipt digest.
    """
    identity=(plan.get("company"),plan.get("environment"),plan.get("site_uuid"))
    expected=(TOURS_CENTRAL_COMPANY,TOURS_CENTRAL_ENVIRONMENT,TOURS_CENTRAL_SITE_UUID)
    if identity != expected:
        return
    files=plan.get("files")
    if not isinstance(files,list):
        raise handler.NotEnrolled("HTML_CACHE_RELEASE_FILE_LIST_INVALID")
    needs_html=any(isinstance(row,dict) and isinstance(row.get("target"),str)
                   and HTML_RELEVANT.fullmatch(row["target"]) for row in files)
    if not needs_html:
        return
    marker=marker_root/(str(receipt.get("nonce", ""))+".json")
    if marker_root.is_symlink() or not marker_root.is_dir():
        raise handler.NotEnrolled("HTML_CACHE_RECONCILIATION_NOT_RECORDED")
    root_stat=marker_root.stat()
    if root_stat.st_uid != 0 or stat.S_IMODE(root_stat.st_mode) & 0o077:
        raise handler.NotEnrolled("HTML_CACHE_RECONCILIATION_STORE_UNTRUSTED")
    if marker.is_symlink() or not marker.is_file():
        raise handler.NotEnrolled("HTML_CACHE_RECONCILIATION_PENDING")
    marker_stat=marker.stat()
    if marker_stat.st_uid != 0 or stat.S_IMODE(marker_stat.st_mode) & 0o077 or marker_stat.st_size > 100_000:
        raise handler.NotEnrolled("HTML_CACHE_RECONCILIATION_MARKER_UNTRUSTED")
    try:
        proof=json.loads(marker.read_text())
        actual=hashlib.sha256(receipt_path.read_bytes()).hexdigest()
    except (OSError,ValueError):
        raise handler.NotEnrolled("HTML_CACHE_RECONCILIATION_PROOF_INVALID")
    action=proof.get("action") if isinstance(proof,dict) else None
    expected_files=sorted(row["target"] for row in plan["files"])
    observed_files=proof.get("files") if isinstance(proof,dict) else None
    if (proof.get("contract") != "mad4b.company-release-html-epoch-reconcile.v1"
        or proof.get("nonce") != receipt.get("nonce")
        or proof.get("plan_sha256") != receipt.get("plan_sha256")
        or proof.get("receipt_sha256") != actual
        or not isinstance(observed_files,list)
        or sorted(observed_files) != expected_files
        or not isinstance(action,dict)
        or action.get("status") not in ("ROTATED_VERIFIED","ALREADY_CURRENT")):
        raise handler.NotEnrolled("HTML_CACHE_RECONCILIATION_NOT_VERIFIED")

def fresh_file_sha256(plan: dict) -> dict[str, str | None]:
    root = Path(plan["target_root"])
    result: dict[str, str | None] = {}
    for row in plan["files"]:
        rel = release.exact_relative(row["target"])
        file = root / rel
        release.no_link(file)
        if file.exists() and not file.is_file():
            raise handler.NotEnrolled("INDEPENDENT_TARGET_KIND_CHANGED")
        result[rel] = release.digest(release.safe_regular(file)) if file.is_file() else None
    return result


def independent_verify(
    job_id: str,
    plan: dict,
    policy: dict,
    grant: dict,
    authority_proof: dict,
    *,
    runtime_check: Callable[[dict, dict], None] = release.assert_runtime_binding,
    php_check: Callable[[dict], None] = release.php_lint,
    fresh_read: Callable[[dict], dict] = fresh_file_sha256,
    receipt_read: Callable[[Path], dict] = handler.trusted_load,
    cache_reconcile_check: Callable[[dict, Path, dict], None] = require_html_cache_reconciled,
) -> dict:
    # No metadata-based authorization. Original authority still checks
    # one actual Job and the original command SHA.
    if grant.get("original_job_id") != job_id:
        raise handler.NotEnrolled("INDEPENDENT_JOB_AND_GRANT_MISMATCH")
    original.eligible_original_312_claim(
        authority_proof, plan, job_id, min_window_seconds=20
    )
    release.verify_grant(plan, policy, grant, "apply")
    receipts = Path(policy["receipt_dir"])
    release.assert_pinned_receipt_directory(policy, receipts)
    nonce = grant.get("nonce")
    if (not isinstance(nonce, str) or
            release.NONCE.fullmatch(nonce) is None):
        raise handler.NotEnrolled("ORIGINAL_RELEASE_GRANT_NONCE_INVALID")
    receipt = receipt_read(receipts / (nonce + ".json"))
    if (receipt.get("nonce") != nonce or
            receipt.get("company") != plan["company"] or
            receipt.get("environment") != plan["environment"] or
            receipt.get("site_uuid") != plan["site_uuid"] or
            receipt.get("git_commit") != plan["git_commit"]):
        raise handler.NotEnrolled("INDEPENDENT_HOST_RECEIPT_SCOPE_MISMATCH")
    # Do not reclassify an incomplete/partial Host Apply as an ordinary
    # postimage drift. It must first finish a separately signed recovery.
    if receipt.get("state") != "APPLIED_VERIFIED":
        raise handler.NotEnrolled("INDEPENDENT_HOST_APPLY_NOT_VERIFIED")
    cache_reconcile_check(plan, receipts / (nonce + ".json"), receipt)
    release.confirm_plan(plan, policy, expect_preimage=False)
    runtime_check(plan, policy)
    php_check(plan)
    observed = fresh_read(plan)
    # These are independently signed functional attestations, not Host-only
    # SHA receipts. The first-party provider must have actually run after Apply.
    if plan.get("capability_acceptance", {}).get("checks"):
        intent = receipt_read(release.apply_intent_path(receipts, nonce))
        if (intent.get("state") != "APPLY_STARTED" or
                intent.get("plan_sha256") != plan["plan_sha256"] or
                intent.get("nonce") != nonce or
                intent.get("site_uuid") != plan["site_uuid"]):
            raise handler.NotEnrolled("CAPABILITY_ACCEPTANCE_APPLY_INTENT_INVALID")
        # Original 313 must not accept signed evidence observed before the
        # Host finished complete postimage CAS, PHP lint and WordPress boot.
        postimage_at = receipt.get("postimage_verified_at")
        try:
            postimage_time = dt.datetime.fromisoformat(postimage_at)
            intent_time = dt.datetime.fromisoformat(intent["at"])
            times_valid = (
                postimage_time.tzinfo is not None and
                intent_time.tzinfo is not None and
                postimage_time >= intent_time
            )
        except (TypeError, ValueError, KeyError):
            times_valid = False
        if not times_valid:
            raise handler.NotEnrolled("CAPABILITY_ACCEPTANCE_POSTIMAGE_TIME_MISSING")
        challenge = receipt.get("acceptance_challenge")
        postimage_sha256 = receipt.get("postimage_sha256")
        if postimage_sha256 != capability_checks.postimage_fingerprint(
                plan, observed):
            raise handler.NotEnrolled("CAPABILITY_ACCEPTANCE_POSTIMAGE_DRIFT")
        proof = capability_checks.verify_evidence(
            plan, policy, receipts, nonce, postimage_at, challenge,
            postimage_sha256)
        if proof["evidence_sha256"] != receipt.get("capability_evidence_sha256"):
            raise handler.NotEnrolled("CAPABILITY_ACCEPTANCE_HOST_EVIDENCE_DRIFT")
    return original.independent_release_readback(plan, receipt, observed)
