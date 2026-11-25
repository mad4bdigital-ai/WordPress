#!/usr/bin/env python3
"""MAD4B owner device enrollment: local encrypted key and exact registration consent."""
import argparse, base64, hashlib, json, os, time
from getpass import getpass
from pathlib import Path
from cryptography.hazmat.primitives.asymmetric.ed25519 import Ed25519PrivateKey
from cryptography.hazmat.primitives.serialization import (
    Encoding, PublicFormat, PrivateFormat, BestAvailableEncryption, load_pem_private_key)

SCOPE = "mad4b-central:staging"
SITE = "e5e64bca-ed62-48d2-b2b3-dff693cd702a"
PINS = {
    "original305": "4e4630b58f94bf437c34acf3d23bee07eaedc4fe3492e390a45a2350fe7c7a11",
    "original312": "70ee0a3a682696521427b65ae32a715acf28dbd86d9831757eb485982f640975",
    "original313": "63120a3b6b7f2dd82113a2a5791c6cdbd5396222962a2efc8cdc8cd538a06d5f",
}
PRIVATE = "mad4b-owner-device-ed25519-private.pem"
PUBLIC = "mad4b-owner-device-public-proof.json"

def need(ok, reason):
    if not ok:
        raise ValueError(reason)

def canonical(value):
    return json.dumps(value, sort_keys=True, separators=(",", ":"), ensure_ascii=False).encode()

def b64(value):
    return base64.b64encode(value).decode()

def public(key):
    return key.public_key().public_bytes(Encoding.Raw, PublicFormat.Raw)

def write_new(path, data):
    path.parent.mkdir(mode=0o700, parents=True, exist_ok=True)
    fd = os.open(path, os.O_WRONLY | os.O_CREAT | os.O_EXCL | getattr(os, "O_NOFOLLOW", 0), 0o600)
    with os.fdopen(fd, "wb") as f:
        f.write(data)
        f.flush()
        os.fsync(f.fileno())

def proof(key):
    doc = dict(contract="mad4b.owner-v143.local-device-proof-only.v1",
               company="mad4b-central", environment="staging", site_uuid=SITE,
               target_host_id="hostinger-primary", owner_model_requested="SINGLE_OWNER",
               owner_device_public_b64=b64(public(key)), nonce=os.urandom(16).hex(),
               issued_epoch=int(time.time()),
               state="UNENROLLED_PENDING_FIRSTPARTY_OWNER_IDENTITY_REGISTRAR")
    doc["signature"] = b64(key.sign(b"MAD4B_OWNER_V143_DEVICE_KEY_POSSESSION_ONLY\n" + canonical(doc)))
    return doc

def validate_candidate(doc, key):
    fields = {"contract", "scope", "revision", "prior_sha256", "state",
              "expires_epoch", "role_public_b64", "owner_stepup_public_b64", "signatures"}
    need(type(doc) is dict and set(doc) == fields, "REGISTRATION_SHAPE_INVALID")
    need(doc["contract"] == "mad4b.original-v3.provider-role-registration.v1"
         and doc["scope"] == SCOPE and doc["state"] == "ACTIVE"
         and doc["expires_epoch"] is None and type(doc["revision"]) is int
         and doc["revision"] == 1 and doc["prior_sha256"] == "0"*64,
         "EXACT_GENESIS_REGISTRATION_REQUIRED")
    need(doc["owner_stepup_public_b64"] == b64(public(key)), "OWNER_DEVICE_MISMATCH")
    need(type(doc["role_public_b64"]) is dict and set(doc["role_public_b64"]) == set(PINS),
         "ORIGINAL_ROLE_SET_MISMATCH")
    for role, fingerprint in PINS.items():
        raw = base64.b64decode(doc["role_public_b64"][role], validate=True)
        need(len(raw) == 32 and hashlib.sha256(raw).hexdigest() == fingerprint
             and raw != public(key), "ORIGINAL_ROLE_PIN_MISMATCH")
    need(doc["signatures"] == {}, "EXPECTED_UNSIGNED_REGISTRATION_CANDIDATE")

def sign_candidate(doc, key):
    validate_candidate(doc, key)
    body = b"MAD4B_ORIGINAL_V3_PROVIDER_ROLE_REGISTRATION_V1\n" + canonical(
        {k: v for k, v in doc.items() if k != "signatures"})
    return dict(doc, signatures={"owner_stepup": b64(key.sign(body))})

def main():
    # The original signed registrar remains authoritative. Do not solicit a
    # device key, generate a new owner identity or offer an unsigned fallback.
    print(json.dumps({"state":"OWNER_DEVICE_ENROLLMENT_RETIRED",
        "next_step":"USE_ORIGINAL_V3_REGISTRAR_AND_VERIFIED_HOSTED_DELEGATION",
        "authorization_conferred":False,"tenant_grants_created":False}))
    raise SystemExit(3)

if __name__ == "__main__":
    main()
