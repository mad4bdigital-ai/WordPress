#!/usr/bin/env python3
"""Single-source, local-only signed MAD4B Host identity challenge service.

Only the existing enrolled Host Runner's Ed25519 key signs. Never exposes
private keys, generic commands, URLs, credentials, filesystem writes or
WordPress grants. Operator must provision and start this service on Staging.
"""
from __future__ import annotations

import argparse
import base64
import json
import os
import pwd
from datetime import datetime, timezone
from pathlib import Path
import re
import signal
import socket
import stat
import struct

from mad4b_host_runner import load_profile, canonical_json, sha256_bytes

SOCKET_PATTERN = re.compile(r"^/(?:var/run|run)/mad4b-host-runner/[A-Za-z0-9._-]{1,80}\.sock$")
MAX_REQUEST = 3072
MAX_REPLY = 8192


def reject_duplicates(pairs):
    result = {}
    for key, value in pairs:
        if key in result:
            raise ValueError("Host challenge contains duplicate keys")
        result[key] = value
    return result


def sign_challenge_with_preloaded_key(profile, challenge, private_key, *, now=None):
    """Use the already-loaded enrolled key without reopening its root-only file."""
    expected = {
        "contract", "nonce", "site_uuid", "origin", "environment",
        "profile_revision", "profile_digest", "target_fingerprint",
    }
    if not isinstance(challenge, dict) or set(challenge) != expected:
        raise ValueError("Exact Host challenge shape required")
    if profile.get("environment") != "staging" or challenge["environment"] != "staging":
        raise ValueError("Only enrolled Staging Host Runner identity is eligible")
    if challenge["contract"] != "mad4b.host-identity-challenge.v1":
        raise ValueError("Host identity challenge protocol mismatch")
    if challenge["site_uuid"] != profile.get("site_uuid"):
        raise ValueError("Challenge and enrolled Host Runner site identity mismatch")
    if challenge["target_fingerprint"] != profile.get("target_fingerprint"):
        raise ValueError("Challenge does not match enrolled physical WordPress install")
    if not isinstance(challenge["nonce"], str) or not re.fullmatch(r"[a-f0-9]{64}", challenge["nonce"]):
        raise ValueError("Host challenge nonce malformed")
    if not isinstance(challenge["profile_revision"], int) or isinstance(challenge["profile_revision"], bool) or challenge["profile_revision"] <= 0:
        raise ValueError("Host challenge Site Profile revision invalid")
    if not isinstance(challenge["profile_digest"], str) or not re.fullmatch(r"[a-f0-9]{64}", challenge["profile_digest"]):
        raise ValueError("Host challenge profile digest invalid")
    if not isinstance(challenge["origin"], str) or not re.fullmatch(
        r"https://[a-z0-9.-]+(?::[0-9]{2,5})?(?:/[A-Za-z0-9._~%-]+)*/?", challenge["origin"]
    ):
        raise ValueError("Host challenge exact HTTPS origin invalid")
    if not re.fullmatch(r"[A-Za-z0-9._-]{3,120}", str(profile.get("profile_id") or "")):
        raise ValueError("Enrolled Host Runner profile identity invalid")
    if not re.fullmatch(r"[a-f0-9]{64}", str(profile.get("target_fingerprint") or "")):
        raise ValueError("Enrolled Host Runner target fingerprint invalid")
    issued = int(datetime.now(timezone.utc).timestamp()) if now is None else int(now)
    payload = {
        "contract": "mad4b.host-identity-challenge-proof.v1",
        "nonce_sha256": sha256_bytes(challenge["nonce"].encode("ascii")),
        "site_uuid": profile["site_uuid"],
        "origin": challenge["origin"],
        "environment": "staging",
        "profile_revision": challenge["profile_revision"],
        "profile_digest": challenge["profile_digest"],
        "runner_profile_id": profile["profile_id"],
        "target_fingerprint": profile["target_fingerprint"],
        "issued_at": issued,
        "expires_at": issued + 30,
    }
    return {
        "contract": "mad4b.host-identity-live.v1",
        "algorithm": "Ed25519",
        "payload": payload,
        "signature_b64": base64.b64encode(private_key.sign(canonical_json(payload))).decode("ascii"),
    }


def sign_request(raw, profile, *, peer_uid, expected_uid, private_key=None):
    if not isinstance(peer_uid, int) or not isinstance(expected_uid, int) or peer_uid == 0 or peer_uid != expected_uid:
        raise ValueError("Host identity requires the exact non-root site worker Unix peer")
    if not isinstance(raw, bytes) or not raw or len(raw) > MAX_REQUEST or not raw.endswith(b"\n"):
        raise ValueError("Host identity request framing invalid")
    try:
        challenge = json.loads(raw[:-1].decode("utf-8"), object_pairs_hook=reject_duplicates)
    except (UnicodeError, json.JSONDecodeError) as exc:
        raise ValueError("Host challenge JSON invalid") from exc
    if not isinstance(challenge, dict):
        raise ValueError("Host identity accepts a single challenge object only")
    if private_key is None:
        raise ValueError("Host signer private key was not preloaded from enrolled profile")
    return sign_challenge_with_preloaded_key(profile, challenge, private_key)


def verify_socket_location(path):
    if not SOCKET_PATTERN.fullmatch(str(path)):
        raise ValueError("Only private MAD4B Host Runner run-directory sockets are supported")
    root = path.parent
    if root.is_symlink() or not root.is_dir():
        raise ValueError("Host socket directory must be an existing real directory")
    stats = root.stat()
    if stats.st_uid != os.geteuid() or stat.S_IMODE(stats.st_mode) & 0o022:
        raise ValueError("Host socket directory must be owned by Runner and not group/world writable")
    if path.exists() or path.is_symlink():
        raise ValueError("Host identity socket exists; never unlink a possible active service")


def _prepare_socket_directory(socket_path, *, service_uid, worker_gid):
    root = socket_path.parent
    if root.is_symlink():
        raise ValueError("Host socket directory cannot be a symlink")
    if not root.exists():
        root.mkdir(mode=0o700, parents=False)
    if not root.is_dir():
        raise ValueError("Host socket directory must be a real directory")
    info = root.stat()
    mode = stat.S_IMODE(info.st_mode)
    # systemd RuntimeDirectory is created root:root mode 0700 before ExecStart.
    # Only that exact private bootstrap directory may be handed to the signer.
    if info.st_uid == 0 and info.st_gid == 0 and mode == 0o700:
        # Set mode while root still owns the directory; then transfer ownership.
        os.chmod(root, 0o750)
        os.chown(root, service_uid, worker_gid)
        info = root.stat()
        mode = stat.S_IMODE(info.st_mode)
    if info.st_uid != service_uid or info.st_gid != worker_gid or mode != 0o750:
        raise ValueError("Host socket directory ownership/mode is not the enrolled service policy")


def _drop_to_signer(service_uid, worker_gid):
    if os.geteuid() != 0:
        raise ValueError("Host signer bootstrap must start as root to read the existing root-owned enrollment")
    os.setgroups([worker_gid])
    os.setgid(worker_gid)
    os.setuid(service_uid)
    if os.getresuid() != (service_uid, service_uid, service_uid):
        raise ValueError("Host signer real/effective/saved UID drop did not complete")
    if os.getresgid() != (worker_gid, worker_gid, worker_gid):
        raise ValueError("Host signer real/effective/saved GID drop did not complete")
    try:
        status = {line.split(":", 1)[0]: line.split(":", 1)[1].strip()
                  for line in Path("/proc/self/status").read_text().splitlines()
                  if ":" in line}
        if int(status.get("CapEff", "1"), 16) != 0 or status.get("NoNewPrivs") != "1":
            raise ValueError("Host signer retained capabilities or lacks no_new_privs")
    except OSError as exc:
        raise ValueError("Host signer cannot verify post-drop kernel credentials") from exc


def serve(profile_path, socket_path, *, service_uid):
    if not hasattr(socket, "SO_PEERCRED") or not hasattr(os, "geteuid") or os.geteuid() != 0:
        raise ValueError("Host signer bootstrap requires root to load the existing enrolled profile/key before dropping privileges")
    if not isinstance(service_uid, int) or service_uid <= 0:
        raise ValueError("A dedicated non-root signer UID is required")
    try:
        pwd.getpwuid(service_uid)
    except KeyError as exc:
        raise ValueError("Dedicated Host signer account does not exist") from exc
    profile = load_profile(profile_path)
    if profile.get("environment") != "staging":
        raise ValueError("Only trusted Staging enrollment is supported")
    wordpress_stat = os.stat(profile["wordpress_root"])
    expected_uid = wordpress_stat.st_uid
    worker_gid = wordpress_stat.st_gid
    if expected_uid == 0 or expected_uid == service_uid:
        raise ValueError("Host signer and non-root WordPress worker must use distinct Unix UIDs")
    if not SOCKET_PATTERN.fullmatch(str(socket_path)):
        raise ValueError("Only private MAD4B Host Runner run-directory sockets are supported")
    # Load the existing root-owned private key once, before permanently
    # dropping privileges. No key copy, second enrollment or root listener.
    from mad4b_host_runner import _wp_environment_receipt_signing_key
    private_key = _wp_environment_receipt_signing_key(profile)
    _prepare_socket_directory(socket_path, service_uid=service_uid, worker_gid=worker_gid)
    _drop_to_signer(service_uid, worker_gid)
    verify_socket_location(socket_path)
    server = socket.socket(socket.AF_UNIX, socket.SOCK_STREAM)
    bound_inode = None
    try:
        server.bind(str(socket_path))
        os.chmod(socket_path, 0o660)
        bound_inode = os.lstat(socket_path).st_ino
        server.listen(4)
        server.settimeout(1.0)
        # systemd restart/stop must execute the cleanup finally block so a
        # persistent RuntimeDirectory never retains a stale socket inode.
        def _graceful_stop(signum, frame):
            raise SystemExit(0)
        signal.signal(signal.SIGTERM, _graceful_stop)
        signal.signal(signal.SIGINT, _graceful_stop)
        while True:
            try:
                conn, _ = server.accept()
            except socket.timeout:
                continue
            with conn:
                conn.settimeout(1.0)
                try:
                    credentials = conn.getsockopt(socket.SOL_SOCKET, socket.SO_PEERCRED, 12)
                    _, peer_uid, _ = struct.unpack("3i", credentials)
                    raw = bytearray()
                    while len(raw) <= MAX_REQUEST:
                        part = conn.recv(1)
                        if not part:
                            break
                        raw.extend(part)
                        if part == b"\n":
                            break
                    proof = sign_request(bytes(raw), profile, peer_uid=peer_uid,
                                         expected_uid=expected_uid, private_key=private_key)
                    reply = (json.dumps(proof, separators=(",", ":"), ensure_ascii=False) + "\n").encode()
                    if len(reply) > MAX_REPLY:
                        raise ValueError("Host signed reply size over budget")
                    conn.sendall(reply)
                except (ValueError, OSError, TimeoutError, KeyError, TypeError):
                    try:
                        conn.sendall(b'{"state":"BLOCKED","verified":false}\n')
                    except OSError:
                        pass
    finally:
        server.close()
        if bound_inode is not None:
            try:
                if socket_path.is_socket() and socket_path.lstat().st_ino == bound_inode:
                    socket_path.unlink()
            except OSError:
                pass


def main():
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument("--profile", required=True, type=Path)
    parser.add_argument("--socket", required=True, type=Path)
    parser.add_argument("--service-user", required=True)
    options = parser.parse_args()
    try:
        service_uid = pwd.getpwnam(options.service_user).pw_uid
    except KeyError as exc:
        raise ValueError("Dedicated Host signer account does not exist") from exc
    serve(options.profile, options.socket, service_uid=service_uid)


if __name__ == "__main__":
    main()
