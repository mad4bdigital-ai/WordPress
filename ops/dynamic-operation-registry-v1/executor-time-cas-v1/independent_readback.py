#!/usr/bin/env python3
"""Independent Original 313 CAS postcondition *source adapter*.

This is not a signer. It evaluates the exact tenant WordPress postimage,
original job replay fence, site identity and preserved company digest.
The Original 313 finalizer must independently sign and persist the result.
"""
from __future__ import annotations
import hashlib
import json
from pathlib import Path
import re
import stat
import subprocess

CONTRACT="mad4b.company-resource-cas.original313-independent-readback.v1"
HOST_RECEIPTS=Path("/opt/mad4b-company-transport/native-313-independent/receipts")
JOB=re.compile(r"^[a-f0-9]{32}$")
SHA=re.compile(r"^[a-f0-9]{64}$")


class Hold(ValueError):
    pass


def require(ok,reason):
    if not ok:raise Hold(reason)


def verified_host_receipt(job:str,plan:dict,*,legacy_review:bool=False)->dict:
    require(isinstance(job,str) and JOB.fullmatch(job) is not None,
            "ORIGINAL_313_JOB_ID_REQUIRED")
    path=HOST_RECEIPTS/(job+".cas.json")
    statdata=path.lstat()
    require(stat.S_ISREG(statdata.st_mode) and statdata.st_uid==0
            and not statdata.st_mode&0o077 and not path.is_symlink()
            and 100<statdata.st_size<5000,
            "ORIGINAL_313_ROOT_IMMUTABLE_CAS_RECEIPT_REQUIRED")
    raw=path.read_bytes()
    row=json.loads(raw)
    require(row.get("contract")=="mad4b.original-resource-cas-host-receipt.v1"
            and row.get("state")=="HOST_APPLIED_PENDING_INDEPENDENT_ORIGINAL_313"
            and row.get("job_id")==job
            and row.get("plan_sha256")==plan["plan_sha256"]
            and row.get("company")==plan["company"]
            and row.get("environment")==plan["environment"]
            and row.get("site_uuid")==plan["site_uuid"]
            and row.get("origin")==plan["origin"]
            and row.get("before_sha256")==plan["expected_before_sha256"]
            and row.get("after_sha256")==plan["expected_after_sha256"]
            and row.get("company_preservation_sha256")==
                plan["expected_company_preservation_sha256"]
            and row.get("resource_key")=="wordpress.post:"+plan["resource_id"]
            and row.get("original_313_certified") is False
            and row.get("target_cas_verified") is True,
            "HOST_CAS_RECEIPT_POSTIMAGE_SCOPE_CHANGED")
    if legacy_review and not ({"local_precommit_evidence_sha256",
                               "local_precommit_evidence_authorizing"} & row.keys()):
        return {"record":row,"native_receipt_sha256":hashlib.sha256(raw).hexdigest(),
                "legacy_receipt_observed":True}
    # New candidate receipts carry a local precommit witness. It is bound
    # by the existing whole-file receipt hash, not independently certified.
    require(isinstance(row.get("local_precommit_evidence_sha256"),str)
            and SHA.fullmatch(row["local_precommit_evidence_sha256"]) is not None
            and row.get("local_precommit_evidence_authorizing") is False,
            "HOST_CAS_LOCAL_EVIDENCE_MISSING_OR_INVALID")
    return {"record":row,"native_receipt_sha256":hashlib.sha256(raw).hexdigest()}


WP_READBACK=(
  '$id=(string)getenv("MAD4B_VERIFY_CAS_RESOURCE");'
  '$job=(string)getenv("MAD4B_VERIFY_CAS_JOB");'
  '$row=MAD4B_Company_Exact_Resource_Evidence_V1::inspect("wordpress.post",$id);'
  '$once=MAD4B_Company_Executor_Time_CAS_V1::observe_job_evidence($job);'
  'echo wp_json_encode(["resource"=>$row,"job_evidence"=>$once],JSON_UNESCAPED_SLASHES);'
)


def exact_target_readback(
    job:str,plan:dict,container:str,actor:int,runner=subprocess.run,*,legacy_review:bool=False
)->dict:
    require(isinstance(container,str) and
            re.fullmatch(r"[a-f0-9]{64}",container) is not None
            and type(actor) is int and actor>0,
            "ORIGINAL_313_EXACT_PINNED_TENANT_RUNTIME_REQUIRED")
    cmd=["/usr/bin/docker","exec","-u","33:33",
         "-e","MAD4B_VERIFY_CAS_RESOURCE="+plan["resource_id"],
         "-e","MAD4B_VERIFY_CAS_JOB="+job,
         container,"/usr/local/bin/wp","--path=/var/www/html",
         "--user="+str(actor),"eval",WP_READBACK]
    try:
        answer=runner(cmd,capture_output=True,timeout=38,check=False)
    except subprocess.TimeoutExpired as exc:
        raise Hold("ORIGINAL_313_TENANT_WP_READBACK_TIMEOUT") from exc
    require(answer.returncode==0 and not answer.stderr
            and 0<len(answer.stdout)<=6000,
            "ORIGINAL_313_TENANT_READBACK_UNAVAILABLE")
    try:
        data=json.loads(answer.stdout.strip().splitlines()[-1])
    except (ValueError,UnicodeDecodeError,IndexError) as exc:
        raise Hold("ORIGINAL_313_TENANT_READBACK_NOT_JSON") from exc
    require(isinstance(data,dict) and set(data)=={"resource","job_evidence"},
            "ORIGINAL_313_READBACK_SHAPE_INVALID")
    observed=data["resource"]
    require(isinstance(observed,dict)
            and observed.get("state")=="EXACT_RESOURCE_READ_ONLY_OBSERVED"
            and observed.get("site_uuid")==plan["site_uuid"]
            and observed.get("canonical_origin")==plan["origin"]
            and observed.get("environment")==plan["environment"]
            and observed.get("resource_key")==
                "wordpress.post:"+plan["resource_id"]
            and observed.get("before_sha256")==plan["expected_after_sha256"]
            and observed.get("company_preservation_sha256")==
                plan["expected_company_preservation_sha256"],
            "ORIGINAL_313_EXACT_POSTIMAGE_OR_REPLAY_FENCE_DRIFT")
    witness=data["job_evidence"]
    if legacy_review and isinstance(witness,dict) and witness.get("state")=="LEGACY_FENCE_OBSERVED":
        require(witness.get("authorizing") is False
                and witness.get("fence_sha256")==plan["new_meta_value_sha256"],
                "ORIGINAL_313_LEGACY_FENCE_DRIFT")
        return {"state":"LEGACY_TARGET_POSTIMAGE_OBSERVED",
                "resource_key":observed["resource_key"],
                "after_sha256":observed["before_sha256"],
                "company_preservation_sha256":observed["company_preservation_sha256"],
                "legacy_fence_sha256":witness["fence_sha256"],
                "original_313_signed":False}

    require(isinstance(witness,dict)
            and witness.get("state")=="LOCAL_JOB_EVIDENCE_OBSERVED"
            and witness.get("authorizing") is False
            and isinstance(witness.get("record"),dict),
            "ORIGINAL_313_DURABLE_JOB_EVIDENCE_UNAVAILABLE")
    record=witness["record"]
    require(record.get("contract")=="mad4b.original-cas-job-evidence.v1"
            and record.get("job_id")==job
            and record.get("resource_key")=="wordpress.post:"+plan["resource_id"]
            and record.get("site_uuid")==plan["site_uuid"]
            and record.get("source_plan_sha256")==plan["source_plan_sha256"]
            and record.get("before_sha256")==plan["expected_before_sha256"]
            and record.get("after_sha256")==plan["expected_after_sha256"]
            and record.get("fence_sha256")==plan["new_meta_value_sha256"]
            and all(isinstance(record.get(k),str) and SHA.fullmatch(record[k])
                    for k in ("proof_sha256","cache_intent_sha256","local_precommit_evidence_sha256")),
            "ORIGINAL_313_DURABLE_JOB_EVIDENCE_SCOPE_CHANGED")
    return {
        "contract":CONTRACT,
        "state":"INDEPENDENT_TARGET_CAS_POSTIMAGE_VERIFIED_UNSIGNED",
        "company":plan["company"],"environment":plan["environment"],
        "site_uuid":plan["site_uuid"],"origin":plan["origin"],
        "resource_key":observed["resource_key"],
        "before_sha256":plan["expected_before_sha256"],
        "after_sha256":plan["expected_after_sha256"],
        "company_preservation_sha256":
            plan["expected_company_preservation_sha256"],
        "local_precommit_evidence_sha256":record["local_precommit_evidence_sha256"],
        "local_job_evidence_observed":True,
        "local_precommit_evidence_independently_verified":False,
        "original_313_signed":False
    }


def independent_verify(
    job:str,plan:dict,container:str,actor:int,runner=subprocess.run
)->dict:
    receipt=verified_host_receipt(job,plan)
    fresh=exact_target_readback(job,plan,container,actor,runner=runner)
    require(fresh.get("local_job_evidence_observed") is True
            and fresh.get("local_precommit_evidence_sha256")==receipt["record"]["local_precommit_evidence_sha256"],
            "ORIGINAL_313_HOST_AND_TARGET_LOCAL_EVIDENCE_MISMATCH")
    return {**fresh,
        "native_receipt_sha256":receipt["native_receipt_sha256"],
        "local_precommit_evidence_sha256":receipt["record"]["local_precommit_evidence_sha256"],
        "local_precommit_evidence_independently_verified":False,
        "original_313_signed":False,
        "independent_source_readback_verified":True,
    }

def host_receipt_absent(job:str)->bool:
    require(isinstance(job,str) and JOB.fullmatch(job) is not None,
            "ORIGINAL_313_JOB_ID_REQUIRED")
    # Only genuine absence, never a malformed or inaccessible receipt.
    try:
        (HOST_RECEIPTS/(job+".cas.json")).lstat()
    except FileNotFoundError:
        return True
    return False


def review_missing_host_receipt(job:str,plan:dict,container:str,actor:int,
                                runner=subprocess.run)->dict:
    """Read-only recovery candidate; never manufactures a host receipt."""
    require(host_receipt_absent(job),"ORIGINAL_313_HOST_RECEIPT_ALREADY_EXISTS")
    first=exact_target_readback(job,plan,container,actor,runner=runner)
    second=exact_target_readback(job,plan,container,actor,runner=runner)
    require(first==second and first.get("local_job_evidence_observed") is True
            and first.get("original_313_signed") is False
            and host_receipt_absent(job),
            "ORIGINAL_313_MISSING_RECEIPT_REVIEW_CHANGED")
    return {
        "contract":"mad4b.original313.cas-missing-receipt-review.v1",
        "state":"LOCAL_POSTIMAGE_OBSERVED_HOST_RECEIPT_MISSING",
        "job_id":job,"plan_sha256":plan["plan_sha256"],
        "resource_key":first["resource_key"],
        "local_precommit_evidence_sha256":first["local_precommit_evidence_sha256"],
        "independent_source_readback_verified":True,
        "historical_execution_time_verified":False,
        "independent_operation_provenance_verified":False,
        "local_precommit_evidence_independently_verified":False,
        "original_313_signed":False,"host_receipt_created":False,
        "host_execution_replayed":False,"authorizing":False,
        "reconciliation_required":True,
    }

def review_legacy_host_receipt(job:str,plan:dict,container:str,actor:int,
                               command_sha:str,runner=subprocess.run)->dict:
    """Observe old receipt/fence without upgrading it to the new contract."""
    first=verified_host_receipt(job,plan,legacy_review=True)
    require(first.get("legacy_receipt_observed") is True
            and first["record"].get("command_sha256")==command_sha,
            "ORIGINAL_313_LEGACY_RECEIPT_SCOPE_INVALID")
    target=exact_target_readback(job,plan,container,actor,runner=runner,legacy_review=True)
    require(target.get("state")=="LEGACY_TARGET_POSTIMAGE_OBSERVED"
            and target==exact_target_readback(job,plan,container,actor,runner=runner,legacy_review=True)
            and first==verified_host_receipt(job,plan,legacy_review=True),
            "ORIGINAL_313_LEGACY_REVIEW_CHANGED")
    return {"contract":"mad4b.original313.cas-legacy-receipt-review.v1",
            "state":"LEGACY_RECEIPT_AND_FENCE_OBSERVED",
            "job_id":job,"plan_sha256":plan["plan_sha256"],
            "observed_legacy_receipt_sha256":first["native_receipt_sha256"],
            "resource_key":target["resource_key"],
            "local_job_evidence_observed":False,
            "historical_execution_time_verified":False,
            "original_313_signed":False,"host_execution_replayed":False,
            "authorizing":False,"reconciliation_required":True}
