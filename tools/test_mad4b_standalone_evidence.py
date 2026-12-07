#!/usr/bin/env python3
"""Negative policy tests for observed, non-signing standalone native evidence."""
import tempfile
import shutil
import subprocess
from pathlib import Path
import unittest
from unittest.mock import patch
from types import SimpleNamespace

import mad4b_standalone_evidence as native
import mad4b_standalone_runner_receipt as signer
import json
import hashlib
import zipfile


class EvidencePolicyTests(unittest.TestCase):
    @unittest.skipUnless(shutil.which("php"), "PHP unavailable")
    def test_isolated_zip_runtime_observation(self):
        root = Path(__file__).resolve().parents[1]
        with tempfile.TemporaryDirectory(dir=root) as temp:
            archive = Path(temp) / "fixture.zip"
            member = "mad4b-site-control-plane/includes/class-mad4b-scp-functional-gap-evidence.php"
            for valid, expected in (("true", "PASS"), ("false", "FAIL")):
                with self.subTest(valid=valid):
                    with zipfile.ZipFile(archive, "w") as z:
                        z.writestr(member, "<?php class MAD4B_SCP_Functional_Gap_Evidence {"
                            " public static function package_integrity_status() { return ["
                            "'valid'=>" + valid + ",'integrity_level'=>'self_consistent_package']; }}")
                    self.assertEqual(native.isolated_zip_runtime_integrity(root, archive, "php"), expected)
            self.assertEqual(native.isolated_zip_runtime_integrity(root, archive, "missing-php-fixture"), "BLOCKED")

    @unittest.skipUnless(shutil.which("php"), "PHP unavailable")
    def test_historical_target_without_fixture_manager(self):
        runner_root = Path(__file__).resolve().parents[1]
        with tempfile.TemporaryDirectory(dir=runner_root) as temp:
            root = Path(temp)
            archive = root / "fixture.zip"
            self.assertFalse((root / native.build.PLUGIN / "tests/test_fixture_manager.py").exists())
            with zipfile.ZipFile(archive, "w") as z:
                z.writestr("mad4b-site-control-plane/includes/class-mad4b-scp-functional-gap-evidence.php",
                    "<?php class MAD4B_SCP_Functional_Gap_Evidence {"
                    " public static function package_integrity_status() { return ["
                    "'valid'=>true,'integrity_level'=>'self_consistent_package']; }}")
            self.assertEqual(native.isolated_zip_runtime_integrity(root, archive, "php"), "PASS")
            self.assertEqual(sorted(p.name for p in root.iterdir()), ["fixture.zip"])

    def test_isolated_zip_missing_fixture_owner_blocks(self):
        with tempfile.TemporaryDirectory() as temp:
            root = Path(temp)
            with patch.object(native.importlib.util, "spec_from_file_location", return_value=None):
                self.assertEqual(native.isolated_zip_runtime_integrity(root, root / "missing.zip", "php"), "BLOCKED")

    def test_states_fail_closed(self):
        self.assertEqual(native.status_from_checks([]), "BLOCKED")
        self.assertEqual(native.status_from_checks([{"state": "BLOCKED"}]), "BLOCKED")
        self.assertEqual(native.status_from_checks([{"state": "PASS"}, {"state": "FAIL"}]), "FAIL")
        self.assertEqual(native.status_from_checks([{"state": "FAIL"}, {"state": "BLOCKED"}]), "FAIL")
        self.assertEqual(native.status_from_checks([{"state": "PASS"}]), "PASS")

    def test_missing_source_cannot_yield_pass(self):
        with tempfile.TemporaryDirectory() as d:
            root = Path(d)
            results, evidence = native.evidence(root, "a" * 40,
                root / "missing.zip", root / "receipt.json", "php")
            self.assertEqual(set(results), set(native.GATES))
            self.assertFalse(any(x == "PASS" for x in results.values()))
            self.assertFalse(evidence["external_owner_review_required"] is False)
            self.assertFalse(evidence["github_ci_certified"])
            self.assertFalse(evidence["production_authorized"])

    def test_clean_git_head_alone_cannot_pass_exact_source_gate(self):
        with tempfile.TemporaryDirectory() as d:
            root = Path(d)
            archive = root / "candidate.zip"
            archive.write_bytes(b"fixture")
            receipt = root / "receipt.json"
            receipt.write_text(json.dumps({"build_fingerprint":"a"*64, "package_manifest_digest":"b"*64}))
            for reason, state in (("git_package_blob_mismatch:example.php", "FAIL"),
                                  ("git_package_membership_mismatch", "FAIL"),
                                  ("git_package_observation_unavailable", "BLOCKED")):
                with self.subTest(reason=reason), patch.object(native.build, "source_identity"), \
                     patch.object(native.build, "verify_zip"), \
                     patch.object(native.build, "verify_git_package_bytes", side_effect=native.build.BuildBlocked(reason)), \
                     patch.object(native, "check_command") as check:
                    gates, notes = native.evidence(root, "c"*40, archive, receipt, "php")
                    self.assertEqual(gates["exact_source_verification"], state)
                    self.assertEqual(gates["canonical_package_receipt"], "PASS")
                    self.assertEqual(notes["blocker"], reason)
                    self.assertFalse(notes["trusted_signer_verified"])
                    check.assert_not_called()

    def test_no_signature_or_deployment_capability(self):
        self.assertEqual(native.CONTRACT, "mad4b.standalone-native-evidence.v1")
        self.assertEqual(len(native.GATES), 6)
        self.assertIn("php74_tree_syntax", native.GATES)
        self.assertFalse(hasattr(native, "sign_release"))
        self.assertFalse(hasattr(native, "deploy_to_wordpress"))


    def test_php74_requires_actual_compatible_cli(self):
        with tempfile.TemporaryDirectory() as d:
            root = Path(d)
            self.assertEqual(native.php74_syntax(root, None)["result"], "BLOCKED")
            with patch.object(native.shutil, "which", return_value="/fixture/php"), \
                 patch.object(native.build, "command", return_value=SimpleNamespace(returncode=0, stdout="8.3")), \
                 patch.object(native, "check_command") as lint:
                self.assertEqual(native.php74_syntax(root, "php")["result"], "BLOCKED")
                lint.assert_not_called()

    def test_php74_checks_entire_tree_and_propagates_failure(self):
        with tempfile.TemporaryDirectory() as d:
            root = Path(d)
            plugin = root / native.build.PLUGIN
            plugin.mkdir(parents=True)
            (plugin / "a.php").write_text("<?php")
            (plugin / "b.php").write_text("<?php")
            with patch.object(native.shutil, "which", return_value="/fixture/php"), \
                 patch.object(native.build, "command", return_value=SimpleNamespace(returncode=0, stdout="7.4")), \
                 patch.object(native, "check_command", side_effect=["PASS", "FAIL"]) as lint:
                result = native.php74_syntax(root, "php74")
                self.assertEqual(result["result"], "FAIL")
                self.assertEqual(result["files_checked"], 2)
                self.assertEqual(lint.call_count, 2)
            with patch.object(native.shutil, "which", return_value="/fixture/php"), \
                 patch.object(native.build, "command", return_value=SimpleNamespace(returncode=0, stdout="7.4")), \
                 patch.object(native, "check_command", return_value="PASS"):
                self.assertEqual(native.php74_syntax(root, "php74")["result"], "PASS")



class RunnerReceiptTests(unittest.TestCase):
    def setUp(self):
        now = 1800000000
        self.now = now
        self.head = "a" * 40
        self.payload = {
            "contract": "mad4b.standalone-build-control.v1.job.v1",
            "expected_head": self.head, "plan_sha256": "b" * 64,
            "profile": "build-only", "site_uuid": "site-1",
            "profile_digest": "profile-1", "origin": "https://staging.example.test",
        }
        self.claim = {"job": {
            "job_id": "11111111-1111-4111-8111-111111111111",
            "operation_id": "standalone_source_build", "status": "claimed",
            "executor_id": "runner_staging_01", "claim_generation": 3,
            "lease_expires_at_epoch": now + 600, "provider_checkpoint": "provider_returned",
            "cancel_requested_at": "", "payload": self.payload,
        }}
        self.policy = {
            "contract": "mad4b.standalone-build-runner-enrollment.v1",
            "environment": "staging", "owner_approval": "EXACT STAGING SOURCE BUILD",
            "executor_id": "runner_staging_01", "allowed_source_sha": self.head,
            "profile": "build-only", "site_uuid": "site-1",
            "profile_digest": "profile-1", "origin": "https://staging.example.test",
        }
        self.report = {"source_commit_sha": self.head, "profile": "build-only",
            "build_state": "BUILT_UNVERIFIED", "production_authorized": False,
            "archive_sha256": "c" * 64, "build_fingerprint": "d" * 64,
            "package_manifest_digest": "e" * 64}

    def test_exact_fenced_receipt_fields(self):
        c = signer.make_claims(self.claim, self.policy, self.report, self.now)
        self.assertEqual(c["claim_generation"], 3)
        self.assertEqual(c["job_id"], self.claim["job"]["job_id"])
        self.assertEqual(c["target_source_sha"], self.head)
        self.assertFalse(c["production_authorized"])
        self.assertEqual(c["build_state"], "BUILT_UNVERIFIED")
        self.assertEqual(c["expires_at_epoch"], self.now + 300)
        self.assertNotIn("lease_token", c)

    def test_receipt_rejects_cancel_and_expired_lease(self):
        self.claim["job"]["cancel_requested_at"] = "2026-10-11T00:00:00Z"
        with self.assertRaisesRegex(signer.Refusal, "active_finished_lease_required"):
            signer.make_claims(self.claim, self.policy, self.report, self.now)
        self.claim["job"]["cancel_requested_at"] = ""
        self.claim["job"]["lease_expires_at_epoch"] = self.now - 1
        with self.assertRaisesRegex(signer.Refusal, "active_finished_lease_required"):
            signer.make_claims(self.claim, self.policy, self.report, self.now)

    def test_receipt_rejects_wrong_site_and_head(self):
        self.policy["origin"] = "https://wrong.example.test"
        with self.assertRaisesRegex(signer.Refusal, "site_enrollment_mismatch"):
            signer.make_claims(self.claim, self.policy, self.report, self.now)
        self.policy["origin"] = self.payload["origin"]
        self.policy["allowed_source_sha"] = "f" * 40
        with self.assertRaisesRegex(signer.Refusal, "unapproved_source_or_profile"):
            signer.make_claims(self.claim, self.policy, self.report, self.now)

    def test_receipt_rejects_production_and_fake_result(self):
        self.policy["environment"] = "production"
        with self.assertRaisesRegex(signer.Refusal, "trusted_runner_policy_mismatch"):
            signer.make_claims(self.claim, self.policy, self.report, self.now)
        self.policy["environment"] = "staging"
        self.report["build_state"] = "SIGNED_RELEASE"
        with self.assertRaisesRegex(signer.Refusal, "build_report_untrusted"):
            signer.make_claims(self.claim, self.policy, self.report, self.now)

    def test_ephemeral_ed25519_receipt_roundtrip_and_tamper(self):
        from cryptography.hazmat.primitives import serialization
        from cryptography.hazmat.primitives.asymmetric.ed25519 import Ed25519PrivateKey
        from cryptography.exceptions import InvalidSignature
        key = Ed25519PrivateKey.generate()
        with tempfile.TemporaryDirectory() as tmp:
            keyfile = Path(tmp) / "enrolled-key.pem"
            keyfile.write_bytes(key.private_bytes(
                serialization.Encoding.PEM,
                serialization.PrivateFormat.PKCS8,
                serialization.NoEncryption()))
            keyfile.chmod(0o600)
            claims = signer.make_claims(self.claim, self.policy, self.report, self.now)
            signature = signer.sign_claims(claims, keyfile)
            import base64
            raw = base64.b64decode(signature["claims_b64"], validate=True)
            sig = base64.b64decode(signature["signature_b64"], validate=True)
            key.public_key().verify(sig, raw)
            with self.assertRaises(InvalidSignature):
                key.public_key().verify(sig, raw + b"tamper")
            self.assertNotIn("lease_token", raw.decode())

    def archive_fixture(self, out, provenance_source=None):
        file_name = "includes/test.php"
        raw = b"<?php return true;\n"
        digest = hashlib.sha256(raw).hexdigest()
        manifest = (file_name + chr(0) + str(len(raw)) + chr(0) + digest + "\n").encode()
        msha = hashlib.sha256(manifest).hexdigest()
        provenance = {"package_files": [{"path": file_name,
            "sha256": digest, "bytes": len(raw)}],
            "build_fingerprint": "d" * 64,
            "source_commit_sha": self.head if provenance_source is None else provenance_source,
            "package_manifest_digest": msha}
        archive = out / "sample.zip"
        import stat
        with zipfile.ZipFile(archive, "w") as z:
            for name, data in (
                ("mad4b-site-control-plane/" + file_name, raw),
                ("mad4b-site-control-plane/MAD4B-BUILD-PROVENANCE.json",
                 json.dumps(provenance).encode()),
            ):
                item = zipfile.ZipInfo(name)
                item.compress_type = zipfile.ZIP_STORED
                item.external_attr = (stat.S_IFREG | 0o644) << 16
                z.writestr(item, data)
        self.report["archive_sha256"] = hashlib.sha256(archive.read_bytes()).hexdigest()
        self.report["package_manifest_digest"] = msha
        canonical = {"archive_sha256": self.report["archive_sha256"],
            "contract": "mad4b.deterministic-control-plane-package.v1",
            "source_commit_sha": self.head, "archive_bytes": archive.stat().st_size,
            "archive_compression": "stored",
            "build_fingerprint": self.report["build_fingerprint"],
            "package_manifest_digest": msha, "archive_file_count": 2,
            "manifest_file_count": 1}
        return archive, canonical

    def test_archive_hash_manifest_verified_before_signing(self):
        with tempfile.TemporaryDirectory() as tmp:
            archive, canonical = self.archive_fixture(Path(tmp))
            signer.verify_archive(archive, canonical, self.report)
            canonical["archive_sha256"] = "f" * 64
            with self.assertRaisesRegex(signer.Refusal, "archive_digest_mismatch"):
                signer.verify_archive(archive, canonical, self.report)

    def test_receipt_cannot_relabel_archive_from_another_source(self):
        with tempfile.TemporaryDirectory() as tmp:
            archive, canonical = self.archive_fixture(Path(tmp), "f" * 40)
            # ZIP hash and all content fingerprints remain internally valid.
            with self.assertRaisesRegex(signer.Refusal, "embedded_source_mismatch"):
                signer.verify_archive(archive, canonical, self.report)

    def test_canonical_receipt_must_match_report_source(self):
        with tempfile.TemporaryDirectory() as tmp:
            archive, canonical = self.archive_fixture(Path(tmp))
            for source in ("f" * 40, "", None):
                with self.subTest(source=source):
                    canonical["source_commit_sha"] = source
                    with self.assertRaisesRegex(signer.Refusal, "canonical_source_mismatch"):
                        signer.verify_archive(archive, canonical, self.report)

    def test_report_source_must_be_an_exact_sha(self):
        with tempfile.TemporaryDirectory() as tmp:
            archive, canonical = self.archive_fixture(Path(tmp))
            canonical["source_commit_sha"] = self.report["source_commit_sha"] = "x" * 40
            with self.assertRaisesRegex(signer.Refusal, "canonical_source_mismatch"):
                signer.verify_archive(archive, canonical, self.report)

    def test_canonical_archive_metadata_cannot_drift(self):
        with tempfile.TemporaryDirectory() as tmp:
            archive, canonical = self.archive_fixture(Path(tmp))
            for field, wrong in (("contract", "fixture/other"),
                                 ("archive_bytes", canonical["archive_bytes"] + 1),
                                 ("archive_compression", "deflated")):
                with self.subTest(field=field):
                    changed = dict(canonical, **{field: wrong})
                    with self.assertRaisesRegex(signer.Refusal, "canonical_archive_identity_invalid"):
                        signer.verify_archive(archive, changed, self.report)


class AutomaticTechnicalReviewTests(unittest.TestCase):
    def test_complete_exact_gate_result_does_not_authorize_release(self):
        notes={"contract":native.CONTRACT,"source_commit_sha":"a"*40,"archive_sha256":"b"*64,
               "build_fingerprint":"c"*64,"package_manifest_digest":"d"*64,
               **{k:False for k in ("trusted_signer_verified","github_ci_certified","staging_certified","production_authorized","authorizing")}}
        results=dict.fromkeys(native.GATES,"PASS")
        review=native.qualification(results,notes)
        self.assertEqual(review["state"],"TECHNICALLY_VALIDATED")
        self.assertTrue(review["eligible_for_independent_release_review"])
        self.assertFalse(review["release_certified"])
        self.assertFalse(review["deployment_authorized"])
        self.assertEqual(review["deployment_mode"],"on_demand")
        for gate in native.GATES:
            self.assertFalse(native.qualification(dict(results,**{gate:"BLOCKED"}),notes)["eligible_for_independent_release_review"])
            self.assertEqual(native.qualification(dict(results,**{gate:"FAIL"}),notes)["state"],"TECHNICAL_VALIDATION_FAILED")
        self.assertFalse(native.qualification(dict(results,unknown="PASS"),notes)["eligible_for_independent_release_review"])
        self.assertFalse(native.qualification(results,dict(notes,archive_sha256="bad"))["eligible_for_independent_release_review"])
        self.assertFalse(native.qualification(results,dict(notes,production_authorized=True))["eligible_for_independent_release_review"])
    def test_unknown_check_never_passes(self):
        self.assertEqual(native.status_from_checks([{"state":"SKIPPED"}]),"BLOCKED")

    def test_python_contract_failure_preserved_without_php(self):
        with tempfile.TemporaryDirectory() as d:
            root=Path(d)
            fixture=root/native.build.PLUGIN/"tests/g9-delivery-contract.py"
            fixture.parent.mkdir(parents=True)
            fixture.write_text("raise AssertionError('fixture failure')")
            archive=root/"candidate.zip";archive.write_bytes(b"fixture")
            receipt=root/"receipt.json";receipt.write_text(json.dumps({"build_fingerprint":"a"*64,"package_manifest_digest":"b"*64}))
            with patch.object(native.build,"source_identity"),patch.object(native.build,"verify_zip"),patch.object(native.build,"verify_git_package_bytes",return_value={"observation_only":True}),patch.object(native.shutil,"which",return_value=None):
                gates,notes=native.evidence(root,"c"*40,archive,receipt,"missing")
            self.assertEqual(gates["g9_delivery_contract"],"FAIL")
            self.assertEqual(gates["php83_tree_syntax"],"BLOCKED")
            self.assertEqual(notes["checks"],[{"name":"g9-delivery-contract.py","state":"FAIL"}])
            self.assertEqual(native.qualification(gates,notes)["state"],"TECHNICAL_VALIDATION_FAILED")

class LocalBuildReuseReviewTests(unittest.TestCase):
    def test_exact_report_is_observation_not_gate(self):
        with tempfile.TemporaryDirectory() as d:
            root=Path(d); plugin=root/native.build.PLUGIN;plugin.mkdir(parents=True)
            (plugin/"fixture.php").write_text("<?php")
            archive=root/"candidate.zip";archive.write_bytes(b"fixture")
            source="a"*40
            identity={"source_commit_sha":source,"archive_sha256":native.build.sha(archive),
                      "build_fingerprint":"b"*64,"package_manifest_digest":"c"*64}
            syntax={"state":"PASS","complete_lint":True,"php_version":"8.3","files_checked":1,
                    "execution_environment":{"mode":"isolated_readonly_source","image":native.build.PHP_COMPAT_IMAGE,
                     "source_mount_readonly":True,"network_disabled":True,"source_path":native.build.PLUGIN.as_posix()}}
            report={**identity,"contract":native.build.CONTRACT,"profile":"local-checks","build_state":"BUILT_UNVERIFIED",
                    "zip_filename":archive.name,"archive_bytes":archive.stat().st_size,"php83_syntax_gate":syntax,
                    **{k:False for k in ("github_ci_certified","staging_certified","production_authorized","publish_authorized")},
                    "tests":{"checks":[dict(syntax,gate="php83_tree_syntax")]+[{"gate":k,"state":"PASS"} for k in native.build.TESTS],
                             "local_tests_passed":True,"release_certified":False,"staging_certified":False,"external_runner_trust_verified":False}}
            path=root/"STANDALONE-BUILD-REPORT.json";path.write_text(json.dumps(report))
            r=native.build_evidence_reuse_review(root,source,archive,identity)
            self.assertEqual(r["state"],"EXACT_LOCAL_BUILD_OBSERVATIONS_MATCHED")
            self.assertEqual(len(r["matching_local_checks"]),len(native.build.TESTS)+1)
            self.assertFalse(r["mandatory_gate_reuse_authorized"])
            report["source_commit_sha"]="d"*40;path.write_text(json.dumps(report))
            self.assertEqual(native.build_evidence_reuse_review(root,source,archive,identity)["state"],"PRIOR_BUILD_IDENTITY_MISMATCH")
            report["source_commit_sha"]=source;report["tests"]["checks"].pop();path.write_text(json.dumps(report))
            self.assertEqual(native.build_evidence_reuse_review(root,source,archive,identity)["state"],"PRIOR_BUILD_CHECK_COVERAGE_UNVERIFIED")

    def test_cross_head_scope_reuse_is_advisory_and_invalidated_by_change(self):
        source,target="a"*40,"b"*40
        prior={"contract":"mad4b.local-build-evidence-reuse-review.v1","source_commit_sha":source,
               "state":"EXACT_LOCAL_BUILD_OBSERVATIONS_MATCHED","authorizing":False,
               "mandatory_gate_reuse_authorized":False,"report_sha256":"c"*64,
               "runner_image":native.build.PHP_COMPAT_IMAGE,"matching_local_checks":["php83_tree_syntax"]}
        def fixture(root,*args):
            if args[0]=="cat-file":return b"commit"
            if args[0]=="merge-base":return b""
            return b"same exact tree"
        with patch.object(native.build,"source_identity"),patch("g9_incremental_review.git",side_effect=fixture):
            r=native.cross_head_build_review(Path("."),source,target,prior)
            self.assertEqual(r["state"],"UNCHANGED_LOCAL_BUILD_SCOPE")
            self.assertEqual(len(r["scopes"]),3)
            self.assertFalse(r["target_archive_verified"])
            self.assertFalse(r["mandatory_gate_reuse_authorized"])
        def changed(root,*args):
            if args[0]=="ls-tree" and args[2]==target:return b"changed tree"
            return fixture(root,*args)
        with patch.object(native.build,"source_identity"),patch("g9_incremental_review.git",side_effect=changed):
            r=native.cross_head_build_review(Path("."),source,target,prior)
            self.assertEqual(r["state"],"CHANGED_BUILD_SCOPE_RETEST_REQUIRED")
            self.assertEqual(r["matching_local_checks"],[])

class G9RuntimeMatrixTests(unittest.TestCase):
    def test_matrix_runs_exact_16_and_does_not_grant_authority(self):
        with tempfile.TemporaryDirectory() as d:
            root=Path(d)
            tests=root/native.build.PLUGIN/"tests";tests.mkdir(parents=True)
            for args in native.G9_RUNTIME_TESTS:
                (tests/args[0]).write_text("<?php")
            def command(argv,root,timeout):
                if "-r" in argv:
                    version=next(k for k,v in native.G9_RUNTIME_IMAGES.items() if v in argv)
                    return subprocess.CompletedProcess(argv,0,version,"")
                return subprocess.CompletedProcess(argv,0,"PASS","")
            with patch.object(native.build,"source_identity"),patch.object(native.shutil,"which",return_value="/usr/bin/docker"),patch.object(native.build,"command",side_effect=command) as run:
                r=native.g9_runtime_matrix(root,"a"*40,"b"*64)
            self.assertEqual(r["state"],"PASS")
            self.assertEqual(len(r["checks"]),16)
            self.assertEqual(run.call_count,18)
            self.assertFalse(r["authorizing"])
            self.assertFalse(r["release_certified"])
            self.assertFalse(r["historical_delivery_gate_changed"])
            for c in run.call_args_list:
                argv=c.args[0]
                self.assertIn("--network=none",argv)
                self.assertIn("--read-only",argv)
                self.assertIn("--user=65534:65534",argv)
    def test_missing_runner_is_blocked_not_pass(self):
        with tempfile.TemporaryDirectory() as d:
            root=Path(d);(root/native.build.PLUGIN).mkdir(parents=True)
            with patch.object(native.build,"source_identity"),patch.object(native.shutil,"which",return_value=None):
                r=native.g9_runtime_matrix(root,"a"*40,"b"*64)
            self.assertEqual(r["state"],"BLOCKED")
            self.assertEqual(len(r["checks"]),16)
            self.assertFalse(r["all_checks_pass"])




class SelectedEventBindingTests(unittest.TestCase):
    def test_exact_event_rechecks_original_selection_and_artifact(self):
        with tempfile.TemporaryDirectory() as d:
            z=Path(d)/"fixture.zip";z.write_bytes(b"fixture")
            head="a"*40;sha=native.build.sha(z)
            identity={"request_sha":"b"*64,"source_commit":head,"archive_sha256":sha}
            key=hashlib.sha256((json.dumps(identity,sort_keys=True,separators=(",",":"))+"\n").encode()).hexdigest()
            event={**identity,"event_key":key,"contract":"mad4b.selected-source-qualification-event.v1",
                   "state":"EXACT_PACKAGE_QUALIFICATION_REQUIRED","original_evidence_engine":"mad4b_standalone_evidence",
                   "observation_only":True,**{k:False for k in ("authorizing","execution_dispatched","mandatory_gate_reuse_authorized","release_certified")}}
            selection={"contract":"mad4b.selected-control-plane-source-status.v1","source_commit_sha":head,
                       "source_generation":"b"*64,"selected_ref":"refs/heads/main","observation_only":True,
                       "authorizing":False,"write_authorized":False,"release_certified":False}
            artifact={"contract":"mad4b.selected-release-artifact-review.v1","state":"VERIFIED_UNSIGNED_BUILD",
                      "selected_commit":head,"artifact_sha256":sha,"observation_only":True,
                      **{k:False for k in ("authorizing","write_authorized","release_certified","eligible_to_install_on_site")}}
            def run(e=event,s=selection,a=artifact):
                return native.selected_event_binding(e,head,z,read_selection=lambda:s,read_artifact=lambda _:a)
            self.assertTrue(run()["original_exact_artifact_verified"])
            for e,s,a in ((dict(event,state="WAITING_EXACT_PACKAGE"),selection,artifact),
                          (dict(event,event_key="d"*64),selection,artifact),
                          (event,dict(selection,source_commit_sha="d"*40),artifact),
                          (event,dict(selection,source_generation="d"*64),artifact),
                          (event,selection,dict(artifact,state="EXACT_RELEASE_ARTIFACT_REQUIRED")),
                          (event,selection,dict(artifact,eligible_to_install_on_site=True))):
                with self.assertRaises(native.build.BuildBlocked):run(e,s,a)

if __name__ == "__main__":
    unittest.main()
