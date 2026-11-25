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
    need(not (hasattr(os, "geteuid") and os.geteuid() == 0)
         and not Path("/opt/mad4b-company-transport").exists(), "RUN_ONLY_ON_OWNER_DEVICE")
    p = argparse.ArgumentParser(description=__doc__)
    p.add_argument("action", choices=["init", "export-proof", "sign-registration"])
    p.add_argument("--device-dir", type=Path, default=Path.home() / "MAD4B-Owner")
    p.add_argument("--candidate", type=Path)
    args = p.parse_args()
    d = args.device_dir.expanduser().absolute()
    keypath = d / PRIVATE
    need(not d.is_symlink() and not keypath.is_symlink(), "DEVICE_PATH_INVALID")
    if args.action == "init":
        need(not keypath.exists() and not (d / PUBLIC).exists(), "EXISTING_KEY_DO_NOT_REPLACE")
        password = getpass("Choose local encryption passphrase (12+ characters): ")
        need(len(password) >= 12 and password == getpass("Confirm passphrase: "), "PASSPHRASE_INVALID")
        key = Ed25519PrivateKey.generate()
        write_new(keypath, key.private_bytes(Encoding.PEM, PrivateFormat.PKCS8,
                                             BestAvailableEncryption(password.encode())))
    else:
        key = load_pem_private_key(keypath.read_bytes(), password=getpass("Local passphrase: ").encode())
        need(isinstance(key, Ed25519PrivateKey), "DEVICE_KEY_TYPE_INVALID")
    if args.action in ("init", "export-proof"):
        path = d / PUBLIC
        if args.action == "export-proof":
            path = d / ("mad4b-owner-device-public-proof-" + os.urandom(6).hex() + ".json")
        write_new(path, canonical(proof(key)) + b"\n")
        print("Public proof (share only this file):", path)
        print("State: DEVICE_POSSESSION_ONLY_NOT_ENROLLED")
    else:
        need(args.candidate is not None and args.candidate.is_file()
             and args.candidate.stat().st_size <= 16384, "CANDIDATE_REQUIRED")
        doc = json.loads(args.candidate.read_text(encoding="utf-8"))
        if "registration_candidate" in doc:
            doc = doc["registration_candidate"]
        validate_candidate(doc, key)
        print("Scope:", SCOPE, "\nGenesis revision: 1\nOriginal role fingerprints verified.")
        print("This requests identity enrollment only, not a tenant grant.")
        need(input("Type APPROVE MAD4B OWNER ENROLLMENT: ").strip()
             == "APPROVE MAD4B OWNER ENROLLMENT", "EXPLICIT_OWNER_CONFIRMATION_REQUIRED")
        path = d / "mad4b-owner-signed-registration.json"
        write_new(path, canonical(sign_candidate(doc, key)) + b"\n")
        print("Share only:", path)
        print("State: OWNER_SIGNED_PENDING_ORIGINAL305_312_313")

if __name__ == "__main__":
    main()
