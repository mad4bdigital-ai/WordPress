"""Original 305 / 312 sealed WP-CLI command validation.

This is a pure verifier and does not issue Jobs, execute commands, modify
WordPress or grant any permissions. It binds user-supplied argv bytes to the
original signed Job's SHA-256 and exact enrolled site identity.

No single manifest, even validly signed, can authorize a write without a live
positive original 312 authority decision for this same Job and digest.
"""
from __future__ import annotations

import base64
import hashlib
import json
import re
from dataclasses import dataclass
from typing import Mapping, Any

from cryptography.exceptions import InvalidSignature
from cryptography.hazmat.primitives.asymmetric.ed25519 import Ed25519PublicKey

CONTRACT = "mad4b.original-full-wpcli-sealed-command.v1"
COMMAND_FORMAT = "wpcli.argv.json.v1"
HOST = "srv2030908"
HEX32 = re.compile(r"^[a-f0-9]{32}$")
HEX64 = re.compile(r"^[a-f0-9]{64}$")
UUID = re.compile(r"^[a-f0-9]{8}-(?:[a-f0-9]{4}-){3}[a-f0-9]{12}$", re.I)
COMPANY = re.compile(r"^[a-z][a-z0-9-]{2,47}$")
BANNED_GLOBAL = re.compile(r"^--(?:path|url|ssh|http)(?:=|$)", re.I)
BASE_KEYS = (
    "contract", "job_id", "host_id", "company", "environment",
    "site_uuid", "canonical_origin", "grant_id", "transport_id",
    "operation", "command_format", "argv", "command_sha256",
    "readback_argv", "readback_expected_sha256",
    "rollback_argv", "rollback_expected_sha256",
    "issued_epoch", "expires_epoch", "nonce",
)
MAX_ENVELOPE_BYTES = 25000
MAX_COMMAND_BYTES = 4096

class Rejected(ValueError):
    """No authorization inferred; caller must defer."""


@dataclass(frozen=True)
class VerifiedSeal:
    job_id: str
    argv: tuple[str, ...]
    readback_argv: tuple[str, ...]
    rollback_argv: tuple[str, ...]
    command_sha256: str
    expected_after_sha256: str
    expected_rollback_sha256: str
    company: str
    environment: str
    site_uuid: str
    origin: str


def canonical(argv: Any) -> bytes:
    if not isinstance(argv, list) or not 1 <= len(argv) <= 256:
        raise Rejected("INVALID_ARGV_LIST")
    if not all(isinstance(v, str) and len(v) <= 8192 and
               not any(x in v for x in ("\x00", "\n", "\r")) and
               not BANNED_GLOBAL.match(v) for v in argv):
        raise Rejected("INVALID_ARGV_ARGUMENT")
    encoded = json.dumps(argv, ensure_ascii=False, separators=(",", ":")).encode("utf-8")
    if len(encoded) > MAX_COMMAND_BYTES:
        raise Rejected("ARGUMENTS_TOO_LARGE_FOR_ORIGINAL_305")
    return encoded


def hash_argv(argv: Any) -> str:
    return hashlib.sha256(canonical(argv)).hexdigest()


def signing_bytes(seal: Mapping[str, Any]) -> bytes:
    if not isinstance(seal, dict) or set(seal) != set(BASE_KEYS) | {"signature"}:
        raise Rejected("SEALED_ENVELOPE_FIELDS_INVALID")
    body = {key: seal[key] for key in BASE_KEYS}
    value = json.dumps(body, ensure_ascii=False, separators=(",", ":")).encode("utf-8")
    if len(value) > MAX_ENVELOPE_BYTES:
        raise Rejected("SEALED_ENVELOPE_OVERSIZE")
    return value


def validate_seal(seal: Mapping[str, Any], authority: Mapping[str, Any],
                  public_key: bytes, *, now: int) -> VerifiedSeal:
    blob = signing_bytes(seal)
    try:
        signature = base64.b64decode(seal["signature"], validate=True)
        if len(public_key) != 32 or len(signature) != 64:
            raise Rejected("INVALID_BROKER_SIGNER_OR_SIGNATURE")
        Ed25519PublicKey.from_public_bytes(public_key).verify(signature, blob)
    except (InvalidSignature, TypeError, ValueError) as exc:
        raise Rejected("ORIGINAL_SIGNER_SIGNATURE_INVALID") from exc
    if seal.get("contract") != CONTRACT or seal.get("host_id") != HOST or (
            seal.get("command_format") != COMMAND_FORMAT) or (
            seal.get("operation") != "company.remote.wpcli.full"):
        raise Rejected("ORIGINAL_COMMAND_CONTRACT_INVALID")
    if not (isinstance(seal.get("job_id"), str) and HEX32.fullmatch(seal["job_id"]) and
            isinstance(seal.get("grant_id"), str) and HEX32.fullmatch(seal["grant_id"]) and
            isinstance(seal.get("transport_id"), str) and HEX32.fullmatch(seal["transport_id"]) and
            isinstance(seal.get("site_uuid"), str) and UUID.fullmatch(seal["site_uuid"]) and
            isinstance(seal.get("company"), str) and COMPANY.fullmatch(seal["company"]) and
            seal.get("environment") in ("staging", "production") and
            isinstance(seal.get("canonical_origin"), str) and
            seal["canonical_origin"].startswith("https://") and
            seal["canonical_origin"].count("/") == 2):
        raise Rejected("ORIGINAL_ENROLLED_SITE_SCOPE_INVALID")
    if (type(seal.get("issued_epoch")) is not int or
            type(seal.get("expires_epoch")) is not int or
            seal["issued_epoch"] > now + 10 or
            seal["issued_epoch"] < now - 300 or
            seal["expires_epoch"] <= now or
            seal["expires_epoch"] > seal["issued_epoch"] + 300 or
            not isinstance(seal.get("nonce"), str) or
            not HEX32.fullmatch(seal["nonce"])):
        raise Rejected("SEALED_COMMAND_EXPIRED_OR_REPLAY_WINDOW_INVALID")
    digest = hash_argv(seal["argv"])
    if digest != seal.get("command_sha256"):
        raise Rejected("SEALED_COMMAND_305_HASH_MISMATCH")
    readback = seal.get("readback_argv")
    rollback = seal.get("rollback_argv")
    canonical(readback)
    canonical(rollback)
    # This is a proof-type registry, NOT a generic WPCLI write allowlist.
    # Option get preserves the prior Original 312/313 v3-v5 contracts.
    # PostMeta is restricted to one unpublished first-touch key and is
    # independently revalidated under a locked draft row in Original 312.
    option_readback=(len(readback)==3 and readback[:2]==["option","get"])
    argv=seal["argv"]
    postmeta_readback=False
    if len(readback)==5 and readback[:3]==["post","meta","get"]:
        ident,key=readback[3:]
        allowed={"_mad4b_content_draft_review",
                 "_mad4b_commerce_draft_policy"}
        if (isinstance(ident,str) and ident.isascii()
            and ident.isdecimal() and len(ident)<=10
            and str(int(ident))==ident and 1<=int(ident)<=2147483647
            and key in allowed and len(argv)==7
            and argv[:5]==["post","meta","add",ident,key]
            and argv[-1]=="--unique"
            and isinstance(argv[5],str) and argv[5]
            and len(argv[5].encode("utf-8"))<=1024
            and rollback==["post","meta","delete",ident,key]
            and seal.get("rollback_expected_sha256")==hashlib.sha256(
                b"ABSENT\n").hexdigest()
            and seal.get("readback_expected_sha256")==hashlib.sha256(
                (argv[5]+"\n").encode()).hexdigest()):
            postmeta_readback=True
    if not option_readback and not postmeta_readback:
        raise Rejected("EXACT_READBACK_PROVIDER_NOT_YET_SUPPORTED")
    for field in ("readback_expected_sha256", "rollback_expected_sha256"):
        if not isinstance(seal.get(field), str) or not HEX64.fullmatch(seal[field]):
            raise Rejected("POSTSTATE_AND_ROLLBACK_PROOF_REQUIRED")
    if not isinstance(authority, dict) or not all(
        authority.get(key) is True for key in
        ("eligible", "verified", "owner_enrolled_wpcli")
    ):
        raise Rejected("ORIGINAL_SIGNED_312_AUTHORITY_DENIED")
    expected = {
        "job_id": seal["job_id"], "target_id": HOST,
        "company": seal["company"], "environment": seal["environment"],
        "site_uuid": seal["site_uuid"], "origin": seal["canonical_origin"],
        "grant_id": seal["grant_id"], "transport_id": seal["transport_id"],
        "command_sha256": digest,
        "operation": "company.remote.wpcli.full", "target_scope": "wordpress",
    }
    if any(authority.get(field) != value for field, value in expected.items()):
        raise Rejected("ORIGINAL_SIGNED_JOB_SCOPE_OR_DIGEST_MISMATCH")
    if type(authority.get("expires_epoch")) is not int or authority["expires_epoch"] <= now + 75:
        raise Rejected("ORIGINAL_JOB_WINDOW_NOT_LONG_ENOUGH")
    return VerifiedSeal(
        job_id=seal["job_id"], argv=tuple(seal["argv"]),
        readback_argv=tuple(readback), rollback_argv=tuple(rollback),
        command_sha256=digest,
        expected_after_sha256=seal["readback_expected_sha256"],
        expected_rollback_sha256=seal["rollback_expected_sha256"],
        company=seal["company"], environment=seal["environment"],
        site_uuid=seal["site_uuid"], origin=seal["canonical_origin"],
    )
