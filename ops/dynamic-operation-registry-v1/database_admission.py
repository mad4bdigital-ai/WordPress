"""Native database exact-plan and Original306/312 admission, no dispatcher."""
import base64
import math
import re
import time
from cryptography.exceptions import InvalidSignature
from cryptography.hazmat.primitives.asymmetric.ed25519 import Ed25519PublicKey
import registry as r
from admission import HOST

PROOF="mad4b.original312.native-database-proof.v1"
JOBTYPE="signed_vps_native_database"
CLAIMED="BROKER_CLAIMED_PENDING_INDEPENDENT_HOST_AUTHORITY"
IDENTITY=("company","environment","site_uuid","origin")
TARGET_KEYS=("company_id","environment","site_uuid","canonical_origin","coolify_service_uuid",
             "target_container_id","database_container_id")
HASH=r.SHA
JOB=re.compile(r"[a-f0-9]{32}")
NAME=re.compile(r"[A-Za-z0-9_]{1,64}")
UUID=re.compile(r"[a-f0-9]{8}(?:-[a-f0-9]{4}){3}-[a-f0-9]{12}")
HASH_FIELDS=("target_sha256","instance_key","snapshot_sha256","readiness_sha256")
TRUE_FIELDS=("instance_wide_fence_required","single_transaction_required","independent_restore_required")
FALSE_FIELDS=("instance_impact_verified","application_dependencies_verified","live_preimage_reverified",
              "provider_enrolled","execution_authorized","authorizing","mutation_performed")

def valid_hash(value):
    return isinstance(value,str) and HASH.fullmatch(value) is not None

def digest(value):
    return r.sha(r.canonical(value))

def exact_target(identity,target):
    r.require(isinstance(target,dict)
              and target.get("contract")=="mad4b.faore.native-operator-dynamic-target.v1"
              and target.get("read_only") is True
              and target.get("authorization_created") is False
              and target.get("native_execution_performed") is False
              and all(target.get(k)==identity[v] for k,v in
                      zip(TARGET_KEYS[:4],IDENTITY))
              and all(valid_hash(target.get(k)) for k in TARGET_KEYS[-2:])
              and isinstance(target.get("coolify_service_uuid"),str)
              and re.fullmatch(r"[a-z0-9]{20,64}",target["coolify_service_uuid"]),
              "DATABASE306_EXACT_TARGET_REQUIRED")
    return {k:target[k] for k in TARGET_KEYS}

def execution_plan(reviewed,target,*,wordpress=None):
    """Translate the existing reviewed plan to the immutable original plan store shape."""
    fields={"contract","target","tables","table_count","hold_budget_seconds",
            *HASH_FIELDS,*TRUE_FIELDS,*FALSE_FIELDS}
    r.require(isinstance(reviewed,dict) and set(reviewed)==fields
              and reviewed["contract"]==r.BACKUP_PLAN
              and all(reviewed[k] is True for k in TRUE_FIELDS)
              and all(reviewed[k] is False for k in FALSE_FIELDS)
              and all(valid_hash(reviewed[k]) for k in HASH_FIELDS),
              "DATABASE306_REVIEW_PLAN_INVALID")
    identity=reviewed["target"]
    r.require(isinstance(identity,dict) and set(identity)==set(IDENTITY)
              and identity["environment"]=="staging"
              and isinstance(identity["company"],str) and re.fullmatch(r"[a-z][a-z0-9-]{1,63}",identity["company"])
              and isinstance(identity["site_uuid"],str) and UUID.fullmatch(identity["site_uuid"])
              and isinstance(identity["origin"],str) and re.fullmatch(r"https://[^/\s?#@]+",identity["origin"]),
              "DATABASE306_IDENTITY_INVALID")
    key=exact_target(identity,target)
    r.require(reviewed["target_sha256"]==digest(key)
              and reviewed["instance_key"]==digest({"database_container_id":key["database_container_id"]}),
              "DATABASE306_TARGET_PREIMAGE_CHANGED")
    tables=reviewed["tables"]
    budget=reviewed["hold_budget_seconds"]
    r.require(isinstance(tables,dict) and bool(tables)
              and type(reviewed["table_count"]) is int and reviewed["table_count"]==len(tables)
              and all(isinstance(k,str) and NAME.fullmatch(k) and valid_hash(v) for k,v in tables.items())
              and type(budget) in (int,float) and math.isfinite(budget) and budget>0,
              "DATABASE306_TABLE_SCOPE_OR_BUDGET_INVALID")
    body={"contract":r.BACKUP_PLAN,**identity,"reviewed_plan":reviewed,"target_binding":key}
    if wordpress is not None:
        r.require(isinstance(wordpress,dict)
                  and wordpress.get("contract")=="mad4b.database.wordpress-endpoint-observation.v1"
                  and all(wordpress.get(k)==identity[k] for k in ("site_uuid","origin","environment"))
                  and wordpress.get("enrolled") is True
                  and wordpress.get("read_only") is True
                  and wordpress.get("authorizing") is False
                  and wordpress.get("mutation_performed") is False
                  and valid_hash(wordpress.get("endpoint_sha256"))
                  and isinstance(wordpress.get("table_prefix"),str)
                  and NAME.fullmatch(wordpress["table_prefix"])
                  and all(NAME.fullmatch(wordpress["table_prefix"]+n) for n in tables),
                  "DATABASE306_ENDPOINT_BINDING_INVALID")
        body["endpoint_binding"]={"endpoint_sha256":wordpress["endpoint_sha256"],
                                  "physical_scope_sha256":digest([
                                      wordpress["table_prefix"]+n for n in sorted(tables)])}
    return {**body,"plan_sha256":digest(body)}

def claimed(index,plan,job,pending,target,*,wordpress=None,now=None):
    manifest=index.resolve(r.BACKUP_OPERATION)
    r.require(manifest["command"]["format"]==r.DATABASE_FORMAT
              and manifest.get("execution_enabled") is False,
              "DATABASE306_TYPED_PROVIDER_REQUIRED")
    r.require(isinstance(plan,dict) and plan==execution_plan(plan.get("reviewed_plan"),target,wordpress=wordpress),
              "DATABASE306_PLAN_OR_TARGET_CHANGED")
    sha=plan["plan_sha256"]
    binding={"operation":r.BACKUP_OPERATION,"command_format":r.DATABASE_FORMAT,
             "target_scope":"database","job_type":JOBTYPE,
             "plan_sha256":sha,"command_sha256":index.command_sha256(r.BACKUP_OPERATION,sha),
             "target_sha256":plan["reviewed_plan"]["target_sha256"],
             "instance_key":plan["reviewed_plan"]["instance_key"],
             **{k:plan[k] for k in IDENTITY}}
    instant=int(time.time()) if now is None else now
    r.require(isinstance(job,dict) and isinstance(pending,dict)
              and all(job.get(k)==v for k,v in binding.items())
              and isinstance(job.get("job_id"),str) and JOB.fullmatch(job["job_id"])
              and job.get("broker_host_id")==HOST
              and job.get("target_host_id")==HOST
              and job.get("state")==CLAIMED and job.get("executed") is False
              and pending.get("contract")=="mad4b.central-vps-broker.v1"
              and pending.get("state")==CLAIMED and pending.get("job_id")==job["job_id"]
              and pending.get("host_id")==job["broker_host_id"]
              and pending.get("production_mutation_performed") is False
              and isinstance(pending.get("nonce"),str) and JOB.fullmatch(pending["nonce"])
              and type(job.get("claimed_epoch")) is int
              and pending.get("claimed_epoch")==job["claimed_epoch"]
              and instant-3600<job["claimed_epoch"]<=instant
              and type(job.get("expires_epoch")) is int and instant+120<job["expires_epoch"]<=instant+3600,
              "DATABASE306_ORIGINAL_CLAIM_NOT_BOUND")
    return {"contract":"mad4b.original306.native-database-admission.v1",
            **binding,"job_id":job["job_id"],"host_id":job["broker_host_id"],
            "claim_nonce":pending["nonce"],"state":"DATABASE_CLAIM_MATCHED_NEEDS_ORIGINAL312",
            "original_312_verified":False,"execution_authorized":False}

def verify_original312(index,plan,job,pending,target,proof,*,wordpress=None,now=None):
    """Rebuild claim binding, verify the purpose-pinned original signer, no grant issuance."""
    instant=int(time.time()) if now is None else now
    candidate=claimed(index,plan,job,pending,target,wordpress=wordpress,now=instant)
    key=getattr(index,"database_312_public_key",None)
    r.require(isinstance(key,bytes) and len(key)==32,"DATABASE312_SIGNER_NOT_ENROLLED")
    binding={k:v for k,v in candidate.items() if k not in
             ("contract","state","original_312_verified","execution_authorized")}
    expected={"contract":PROOF,"issuer":"mad4b-original312-native-database",**binding}
    r.require(isinstance(proof,dict) and set(proof)==set(expected)|{"issued_epoch","expires_epoch","signature"}
              and all(proof.get(k)==v for k,v in expected.items())
              and type(proof.get("issued_epoch")) is int and type(proof.get("expires_epoch")) is int
              and instant-45<=proof["issued_epoch"]<=instant
              and instant+100<proof["expires_epoch"]<=min(instant+300,job["expires_epoch"])
              and proof["expires_epoch"]-proof["issued_epoch"]<=300,
              "DATABASE312_PROOF_SCOPE_OR_FRESHNESS_INVALID")
    try:
        signature=base64.b64decode(proof["signature"],validate=True)
        Ed25519PublicKey.from_public_bytes(key).verify(signature,
            (PROOF+"\n").encode()+r.canonical({k:v for k,v in proof.items() if k!="signature"}))
    except (ValueError,TypeError,InvalidSignature) as exc:
        raise r.RegistryDenied("DATABASE312_SIGNATURE_INVALID") from exc
    return {**candidate,"state":"DATABASE312_SIGNATURE_VALID_PENDING_EXECUTOR",
            "original_312_verified":True,"proof_sha256":digest(proof),
            "expires_epoch":proof["expires_epoch"],"execution_authorized":False,
            "grant_issued":False,"original_313_certified":False}


def resolve_plan_context(plan,resolver,deadline):
    """Resolve from original readers at execution time, never from the Job target.
    The resolver is a source-owned internal adapter, not a request argument.
    Unbound historical candidate plans remain reviewable but cannot use this path.
    """
    r.require(isinstance(plan,dict) and isinstance(plan.get("endpoint_binding"),dict)
              and isinstance(plan.get("reviewed_plan"),dict),
              "DATABASE_EXECUTION_ENDPOINT_BOUND_PLAN_REQUIRED")
    reviewed=plan["reviewed_plan"]
    r.require(isinstance(reviewed.get("tables"),dict),"DATABASE_EXECUTION_TABLE_SCOPE_REQUIRED")
    context=resolver(plan["company"],plan["environment"],list(reviewed["tables"]),
                     reviewed["hold_budget_seconds"],deadline)
    rebuilt=execution_plan(context["reviewed_plan"],context["target"],
                           wordpress=context["wordpress"])
    r.require(plan==rebuilt and digest(context["physical_tables"])==
              plan["endpoint_binding"]["physical_scope_sha256"],
              "DATABASE_EXECUTION_LIVE_PREIMAGE_CHANGED")
    return context
