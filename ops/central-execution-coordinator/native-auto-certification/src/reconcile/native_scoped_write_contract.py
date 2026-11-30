"""Original Native 305/312 company-scoped write witness validation.

No second Executor. Owner-issued, Ed25519 signed *intent* witness is necessary
in addition to an original 305 Job, original 312 and enrolled exact target.
Nothing here dispatches or executes WordPress commands.
"""
from __future__ import annotations

import base64
import hashlib
import json
import re
import time
from dataclasses import dataclass
from typing import Mapping, Any
from uuid import UUID
from urllib.parse import urlsplit

from cryptography.exceptions import InvalidSignature
from cryptography.hazmat.primitives.asymmetric.ed25519 import Ed25519PublicKey
from .signed_wpcli import canonical

CONTRACT = "mad4b.original-native-scoped-write-witness.v1"
HEX32 = re.compile(r"^[a-f0-9]{32}$")
HEX64 = re.compile(r"^[a-f0-9]{64}$")
COMPANY = re.compile(r"^[a-z][a-z0-9-]{2,47}$")
KEY = re.compile(r"^[a-z][a-z0-9_]{4,63}$")
INTENTS = ("content.write", "strategy.write", "operations.write", "commerce.write")
FIELDS = (
    "contract", "job_id", "grant_id", "transport_id", "host_id",
    "company_code", "environment", "site_uuid",
    "canonical_origin", "transport_operation", "intent", "resource",
    "argv", "readback_argv", "rollback_argv", "command_sha256",
    "expected_before_sha256", "expected_after_sha256", "issued_epoch",
    "expires_epoch", "nonce",
)
ALL_FIELDS = set(FIELDS) | {"signature"}


class ScopeRejected(ValueError):
    """Scoped intent cannot be admitted by original 312."""


@dataclass(frozen=True)
class ScopedPlan:
    job_id: str
    grant_id: str
    transport_id: str
    company_code: str
    environment: str
    site_uuid: str
    canonical_origin: str
    intent: str
    resource: dict
    argv: tuple[str, ...]
    readback_argv: tuple[str, ...]
    rollback_argv: tuple[str, ...]
    command_sha256: str
    expected_before_sha256: str
    expected_after_sha256: str
    prestate_mode: str = "exists"


def canonical_witness(proof: Mapping[str, Any]) -> bytes:
    if not isinstance(proof, dict) or set(proof) != ALL_FIELDS:
        raise ScopeRejected("EXACT_ORIGINAL_SCOPED_WITNESS_FIELDS_REQUIRED")
    try:
        raw = json.dumps(
            {k: proof[k] for k in FIELDS},
            ensure_ascii=False, separators=(",", ":"), sort_keys=True,
        ).encode("utf-8")
    except (TypeError, ValueError) as e:
        raise ScopeRejected("INVALID_SIGNED_WITNESS_JSON") from e
    if len(raw) > 12000:
        raise ScopeRejected("SIGNED_SCOPED_WITNESS_TOO_LARGE")
    return raw


def _canonical_sha(parts: Any) -> str:
    try:
        return hashlib.sha256(canonical(parts)).hexdigest()
    except (ValueError, TypeError) as e:
        raise ScopeRejected("INVALID_SIGNED_WPCLI_ARGV") from e


def _scope_resource(intent: str, resource: Any, argv: list[str],
                    read: list[str], rollback: list[str], job_id: str) -> None:
    if not isinstance(resource, dict):
        raise ScopeRejected("SCOPED_RESOURCE_REQUIRED")
    mode=resource.get("prestate_mode","exists")
    if mode not in ("exists","absent"):
        raise ScopeRejected("SIGNED_PRESTATE_MODE_NOT_SUPPORTED")
    extras={"prestate_mode"} if "prestate_mode" in resource else set()
    if intent in ("strategy.write", "operations.write"):
        prefix = "mad4b_strategy_draft_" if intent == "strategy.write" else "mad4b_operations_draft_"
        if set(resource) != {"kind", "option_key", "lifecycle"} | extras or (
            resource["kind"] != "draft_option"
            or resource["lifecycle"] != "unpublished"
            or not isinstance(resource["option_key"], str)
            or not re.fullmatch(prefix + r"[a-z0-9_]{4,64}", resource["option_key"])
        ):
            raise ScopeRejected("SIGNED_DRAFT_OPTION_RESOURCE_REQUIRED")
        key=resource["option_key"]
        if mode=="absent" and not key.endswith(job_id):
            raise ScopeRejected("FIRST_TOUCH_OPTION_NOT_EXACT_JOB_SCOPED")
        expected_action="add" if mode=="absent" else "update"
        if (argv[:3]!=["option",expected_action,key]
            or (len(argv)!=5 or argv[4]!="--autoload=off" if mode=="absent"
                else len(argv)!=4)
            or read!=["option","get",key]):
            raise ScopeRejected("CROSS_SCOPE_OPTION_WRITE_OR_READBACK_DENIED")
        if mode=="absent":
            if rollback!=["option","delete",key]:
                raise ScopeRejected("SIGNED_FIRST_TOUCH_OPTION_DELETE_REQUIRED")
        elif (len(rollback)!=4 or rollback[:3]!=["option","update",key]):
            raise ScopeRejected("CROSS_SCOPE_OPTION_ROLLBACK_DENIED")
        new_value=argv[3]
    else:
        key=("_mad4b_content_draft_review" if intent=="content.write"
             else "_mad4b_commerce_draft_policy")
        allowed_types=(("post","page","tours-and-activities")
                       if intent=="content.write" else ("tour-rates",))
        if (set(resource)!={"kind","post_id","post_type","post_status","meta_key"} | extras
            or resource["kind"]!="draft_post_meta"
            or type(resource["post_id"]) is not int
            or not 1<=resource["post_id"]<=2147483647
            or resource["post_type"] not in allowed_types
            or resource["post_status"]!="draft"
            or resource["meta_key"]!=key):
            raise ScopeRejected("EXACT_UNPUBLISHED_POST_RESOURCE_REQUIRED")
        ident=str(resource["post_id"])
        if (read!=["post","meta","get",ident,key]):
            raise ScopeRejected("CROSS_SCOPE_POST_META_READBACK_DENIED")
        if mode=="absent":
            if (argv[:5]!=["post","meta","add",ident,key]
                or len(argv)!=7 or argv[-1]!="--unique"
                or rollback!=["post","meta","delete",ident,key]):
                raise ScopeRejected("SIGNED_FIRST_TOUCH_UNIQUE_POST_META_REQUIRED")
            new_value=argv[5]
        else:
            if (len(argv)!=6 or argv[:5]!=["post","meta","update",ident,key]
                or len(rollback)!=6
                or rollback[:5]!=["post","meta","update",ident,key]):
                raise ScopeRejected("CROSS_SCOPE_POST_META_OR_ROLLBACK_DENIED")
            new_value=argv[5]
    if (not isinstance(new_value,str)
        or len(new_value.encode("utf-8"))>1024
        or (mode=="exists" and (
            not isinstance(rollback[-1],str)
            or len(rollback[-1].encode("utf-8"))>1024
            or new_value==rollback[-1]))):
        raise ScopeRejected("MUTATION_PAYLOAD_OR_COMPENSATION_INVALID")


def validate_witness(
    proof: Mapping[str, Any], *,
    pinned_305_public_key: bytes,
    original_312: Mapping[str, Any],
    current_site: Mapping[str, Any],
    now: int | None = None,
) -> ScopedPlan:
    raw = canonical_witness(proof)
    if not isinstance(pinned_305_public_key, bytes) or len(pinned_305_public_key) != 32:
        raise ScopeRejected("PINNED_ORIGINAL_BROKER_KEY_REQUIRED")
    try:
        sig = base64.b64decode(proof["signature"], validate=True)
        if len(sig) != 64:
            raise ValueError("invalid signature length")
        Ed25519PublicKey.from_public_bytes(pinned_305_public_key).verify(sig, raw)
    except (InvalidSignature, ValueError, TypeError) as e:
        raise ScopeRejected("ORIGINAL_BROKER_SCOPED_WITNESS_SIGNATURE_INVALID") from e
    ts = int(time.time()) if now is None else now
    if (
        proof.get("contract") != CONTRACT
        or proof.get("intent") not in INTENTS
        or proof.get("transport_operation") != "company.remote.wpcli.full"
        or not isinstance(proof.get("job_id"), str)
        or not HEX32.fullmatch(proof["job_id"])
        or not isinstance(proof.get("grant_id"), str)
        or not HEX32.fullmatch(proof["grant_id"])
        or not isinstance(proof.get("transport_id"), str)
        or not HEX32.fullmatch(proof["transport_id"])
        or proof.get("host_id") != "srv2030908"
        or not isinstance(proof.get("company_code"), str)
        or not COMPANY.fullmatch(proof["company_code"])
        or proof.get("environment") not in ("production", "staging")
        or not isinstance(proof.get("nonce"), str)
        or not HEX32.fullmatch(proof["nonce"])
        or type(proof.get("issued_epoch")) is not int
        or type(proof.get("expires_epoch")) is not int
        or not ts - 300 <= proof["issued_epoch"] <= ts + 10
        or not ts < proof["expires_epoch"] <= proof["issued_epoch"] + 300
    ):
        raise ScopeRejected("SCOPED_ORIGINAL_305_WITNESS_EXPIRED_OR_INVALID")
    try:
        if str(UUID(proof["site_uuid"])) != proof["site_uuid"]:
            raise ValueError("wrong canonical UUID")
        u = urlsplit(proof["canonical_origin"])
        if (u.scheme != "https" or not u.hostname or u.netloc != u.hostname
            or u.path or u.query or u.fragment or u.username or u.password):
            raise ValueError("bad origin")
    except (TypeError, ValueError, AttributeError) as e:
        raise ScopeRejected("EXACT_COMPANY_SITE_IDENTITY_REQUIRED") from e
    expected = {
        "company": proof["company_code"], "environment": proof["environment"],
        "site_uuid": proof["site_uuid"], "origin": proof["canonical_origin"],
        "job_id": proof["job_id"], "operation": proof["transport_operation"],
        "target_scope": "wordpress", "target_id": proof["host_id"],
        "grant_id": proof["grant_id"], "transport_id": proof["transport_id"],
    }
    if (not isinstance(original_312, Mapping)
        or any(original_312.get(k) != v for k, v in expected.items())
        or original_312.get("eligible") is not True
        or original_312.get("verified") is not True
        or original_312.get("owner_enrolled_wpcli") is not True
        or not isinstance(original_312.get("expires_epoch"), int)
        or original_312["expires_epoch"] < ts + 90
        or not isinstance(current_site, Mapping)
        or current_site.get("company_code") != proof["company_code"]
        or current_site.get("environment") != proof["environment"]
        or current_site.get("site_uuid") != proof["site_uuid"]
        or current_site.get("canonical_origin") != proof["canonical_origin"]):
        raise ScopeRejected("EXACT_ORIGINAL_312_AND_SITE_IDENTITY_REQUIRED")
    for name in ("argv", "readback_argv", "rollback_argv"):
        if not isinstance(proof[name], list):
            raise ScopeRejected("SCOPED_WPCLI_ARGV_LIST_REQUIRED")
        _canonical_sha(proof[name])
    argv, read, rollback = (proof["argv"], proof["readback_argv"], proof["rollback_argv"])
    _scope_resource(proof["intent"], proof["resource"], argv, read, rollback, proof["job_id"])
    if (not isinstance(proof.get("command_sha256"), str)
        or proof["command_sha256"] != _canonical_sha(argv)
        or original_312.get("command_sha256") != proof["command_sha256"]
        or any(not isinstance(proof.get(k), str) or not HEX64.fullmatch(proof[k])
               for k in ("expected_before_sha256", "expected_after_sha256"))
        or proof["expected_before_sha256"] == proof["expected_after_sha256"]
        or proof["expected_before_sha256"] != hashlib.sha256(
            ("ABSENT\n" if proof["resource"].get("prestate_mode")=="absent"
             else rollback[-1]+"\n").encode()).hexdigest()
        or proof["expected_after_sha256"] != hashlib.sha256(
            (argv[-2] + "\n" if proof["resource"].get("prestate_mode")=="absent"
             and proof["resource"]["kind"]=="draft_post_meta"
             else (argv[3] if proof["resource"].get("prestate_mode")=="absent"
                    and proof["resource"]["kind"]=="draft_option"
                    else argv[-1]) + "\n").encode()).hexdigest()):
        raise ScopeRejected("ORIGINAL_COMMAND_DIGEST_AND_POSTCONDITION_MISMATCH")
    return ScopedPlan(
        job_id=proof["job_id"], grant_id=proof["grant_id"],
        transport_id=proof["transport_id"],
        company_code=proof["company_code"],
        environment=proof["environment"], site_uuid=proof["site_uuid"],
        canonical_origin=proof["canonical_origin"], intent=proof["intent"],
        resource=proof["resource"], argv=tuple(argv),
        readback_argv=tuple(read), rollback_argv=tuple(rollback),
        command_sha256=proof["command_sha256"],
        expected_before_sha256=proof["expected_before_sha256"],
        expected_after_sha256=proof["expected_after_sha256"],
        prestate_mode=proof["resource"].get("prestate_mode","exists"),
    )


def verify_live_draft_target(plan: ScopedPlan, live: Mapping[str, Any]) -> None:
    """Re-check target at execution time; a signed draft flag is not enough.

    'live' must come from an independently resolved original host WP-Core
    readback, NEVER the original caller's JSON payload.
    """
    if not isinstance(plan, ScopedPlan) or not isinstance(live, Mapping):
        raise ScopeRejected("NATIVE_LIVE_DRAFT_RESOURCE_READBACK_REQUIRED")
    if (live.get("site_uuid") != plan.site_uuid
            or live.get("canonical_origin") != plan.canonical_origin
            or live.get("environment") != plan.environment):
        raise ScopeRejected("LIVE_COMPANY_SITE_BINDING_DRIFT")
    if plan.resource["kind"] == "draft_post_meta":
        for key in ("post_id", "post_type", "post_status"):
            if live.get(key) != plan.resource.get(key):
                raise ScopeRejected("LIVE_DRAFT_POST_IDENTITY_OR_STATUS_CHANGED")
    elif plan.resource["kind"] == "draft_option":
        if live.get("option_key") != plan.resource["option_key"]:
            raise ScopeRejected("LIVE_UNPUBLISHED_OPTION_IDENTITY_DRIFT")
        if live.get("published") is not False:
            raise ScopeRejected("LIVE_OPTION_MUST_REMAIN_UNPUBLISHED")
    else:
        raise ScopeRejected("SCOPED_RESOURCE_KIND_UNSUPPORTED")
    if plan.prestate_mode=="absent":
        if plan.resource["kind"]=="draft_post_meta" and live.get("meta_exists") is not False:
            raise ScopeRejected("FIRST_TOUCH_DRAFT_META_ALREADY_EXISTS")
        if plan.resource["kind"]=="draft_option" and live.get("option_exists") is not False:
            raise ScopeRejected("FIRST_TOUCH_PRIVATE_OPTION_ALREADY_EXISTS")
    if live.get("before_sha256") != plan.expected_before_sha256:
        raise ScopeRejected("LIVE_BEFORE_STATE_CHANGED")
