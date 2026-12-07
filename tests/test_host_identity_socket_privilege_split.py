import base64
import json
import os
import subprocess
import sys
import tempfile
import unittest
from pathlib import Path
from unittest.mock import patch

ROOT = Path(__file__).resolve().parents[1]
sys.path.insert(0, str(ROOT / "tools"))
sys.path.insert(0, str(ROOT / "tools"))

import mad4b_host_identity_socket as socket_service
import mad4b_host_runner as runner


class HostIdentitySocketPrivilegeSplitTests(unittest.TestCase):
    def test_preloaded_enrolled_key_signs_without_reopening_root_key(self):
        from cryptography.hazmat.primitives.asymmetric.ed25519 import Ed25519PrivateKey
        from cryptography.hazmat.primitives import serialization

        private = Ed25519PrivateKey.generate()
        profile = {
            "environment": "staging",
            "site_uuid": "e5e64bca-ed62-48d2-b2b3-dff693cd702a",
            "profile_id": "existing-staging-runner",
            "target_fingerprint": "f" * 64,
        }
        challenge = {
            "contract": "mad4b.host-identity-challenge.v1",
            "nonce": "a" * 64,
            "site_uuid": profile["site_uuid"],
            "origin": "https://staging.example.test",
            "environment": "staging",
            "profile_revision": 7,
            "profile_digest": "b" * 64,
            "target_fingerprint": profile["target_fingerprint"],
        }
        raw = (json.dumps(challenge, separators=(",", ":")) + "\n").encode()
        proof = socket_service.sign_request(raw, profile, peer_uid=33,
                                            expected_uid=33, private_key=private)
        with patch.object(runner, "_wp_environment_receipt_signing_key", return_value=private):
            reference = runner.sign_live_host_identity_challenge(profile, challenge, now=1700000000)
        proof = socket_service.sign_challenge_with_preloaded_key(profile, challenge, private, now=1700000000)
        self.assertEqual(proof["payload"], reference["payload"])
        public = private.public_key()
        public.verify(base64.b64decode(proof["signature_b64"]), runner.canonical_json(proof["payload"]))
        self.assertEqual(proof["payload"]["runner_profile_id"], profile["profile_id"])

    def test_verifier_attestation_binds_kernel_peer_and_exact_readback(self):
        from cryptography.hazmat.primitives.asymmetric.ed25519 import Ed25519PrivateKey
        private = Ed25519PrivateKey.generate()
        profile = {
            "environment": "staging",
            "site_uuid": "e5e64bca-ed62-48d2-b2b3-dff693cd702a",
            "profile_id": "existing-staging-runner",
            "target_fingerprint": "f" * 64,
        }
        challenge = {
            "contract": "mad4b.integrity-verifier-process-challenge.v1",
            "nonce": "a" * 64, "site_uuid": profile["site_uuid"],
            "origin": "https://staging.example.test", "environment": "staging",
            "runner_profile_id": profile["profile_id"],
            "target_fingerprint": profile["target_fingerprint"],
            "plan_sha256": "b" * 64, "before_snapshot_sha256": "c" * 64,
            "after_snapshot_sha256": "d" * 64, "readback_sha256": "e" * 64,
            "verifier_program_sha256": "9" * 64, "executor_uid": 0,
        }
        raw = (json.dumps(challenge, separators=(",", ":")) + "\n").encode()
        proof = socket_service.sign_request(
            raw, profile, peer_pid=1234, peer_uid=33, peer_gid=33,
            expected_uid=33, expected_gid=33,
            expected_program_sha256="9" * 64, private_key=private)
        payload = proof["payload"]
        self.assertEqual(payload["peer_pid"], 1234)
        self.assertEqual(payload["peer_uid"], 33)
        self.assertEqual(payload["peer_gid"], 33)
        self.assertEqual(payload["executor_uid"], 0)
        private.public_key().verify(
            base64.b64decode(proof["signature_b64"]), runner.canonical_json(payload))

    def test_verifier_attestation_rejects_same_executor_uid(self):
        from cryptography.hazmat.primitives.asymmetric.ed25519 import Ed25519PrivateKey
        challenge = {
            "contract": "mad4b.integrity-verifier-process-challenge.v1",
            "nonce": "a" * 64, "site_uuid": "uuid",
            "origin": "https://staging.example.test", "environment": "staging",
            "runner_profile_id": "runner", "target_fingerprint": "f" * 64,
            "plan_sha256": "b" * 64, "before_snapshot_sha256": "c" * 64,
            "after_snapshot_sha256": "d" * 64, "readback_sha256": "e" * 64,
            "verifier_program_sha256": "9" * 64, "executor_uid": 33,
        }
        raw = (json.dumps(challenge, separators=(",", ":")) + "\n").encode()
        with self.assertRaisesRegex(ValueError, "Unix process identity is not distinct"):
            socket_service.sign_request(
                raw, {"environment": "staging", "site_uuid": "uuid",
                      "profile_id": "runner", "target_fingerprint": "f" * 64},
                peer_pid=1234, peer_uid=33, peer_gid=33,
                expected_uid=33, expected_gid=33,
                expected_program_sha256="9" * 64,
                private_key=Ed25519PrivateKey.generate())

    def test_root_and_foreign_peers_are_rejected(self):
        challenge = {"contract": "mad4b.host-identity-challenge.v1"}
        raw = (json.dumps(challenge) + "\n").encode()
        for uid in (0, 34, 995):
            with self.subTest(uid=uid), self.assertRaisesRegex(ValueError, "exact non-root site worker"):
                socket_service.sign_request(raw, {}, peer_uid=uid, expected_uid=33)

    @unittest.skipUnless(os.geteuid() == 0, "requires root to verify irreversible privilege drop in a child")
    def test_privilege_drop_is_permanent_and_sets_exact_worker_group(self):
        code = (
            "import os,sys,ctypes; sys.path.insert(0,sys.argv[1]); "
            "ctypes.CDLL(None).prctl(38,1,0,0,0); "
            "from mad4b_host_identity_socket import _drop_to_signer; "
            "_drop_to_signer(995,33); "
            "assert os.geteuid()==995 and os.getegid()==33 and os.getuid()!=0; "
            "print(str(os.geteuid())+':'+str(os.getegid()))"
        )
        result = subprocess.run([sys.executable, "-B", "-c", code, str(ROOT / "tools")],
                                check=True, capture_output=True, text=True, timeout=5)
        self.assertEqual(result.stdout.strip(), "995:33")

    @unittest.skipUnless(os.geteuid() == 0, "requires root to validate runtime socket directory ownership")
    def test_systemd_root_private_runtime_directory_is_handed_to_signer(self):
        with tempfile.TemporaryDirectory() as temp:
            directory = Path(temp) / "mad4b-host-runner"
            directory.mkdir(mode=0o700)
            socket_service._prepare_socket_directory(directory / "identity.sock",
                                                     service_uid=995, worker_gid=33)
            info = directory.stat()
            self.assertEqual((info.st_uid, info.st_gid), (995, 33))
            self.assertEqual(info.st_mode & 0o777, 0o750)

    @unittest.skipUnless(os.geteuid() == 0, "requires root to validate runtime socket directory ownership")
    def test_socket_directory_is_signer_owned_and_worker_group_readable_only(self):
        with tempfile.TemporaryDirectory() as temp:
            directory = Path(temp) / "mad4b-host-runner"
            socket_path = directory / "identity.sock"
            socket_service._prepare_socket_directory(socket_path, service_uid=995, worker_gid=33)
            info = directory.stat()
            self.assertEqual((info.st_uid, info.st_gid), (995, 33))
            self.assertEqual(info.st_mode & 0o777, 0o750)


if __name__ == "__main__":
    unittest.main()
