#!/usr/bin/env python3
"""Offline adversarial tests for the canonical standalone ZIP orchestrator."""
import hashlib
import importlib.util
import json
from pathlib import Path
import shutil
import subprocess
import sys
import tempfile
import unittest
from unittest import mock
import zipfile

ROOT = Path(__file__).resolve().parents[1]
HERE = ROOT / "tools/mad4b_standalone_build.py"
SPEC = importlib.util.spec_from_file_location("mad4b_standalone_build", HERE)
builder = importlib.util.module_from_spec(SPEC)
SPEC.loader.exec_module(builder)

# Preserve the real gate for refusal tests while fixture builders mock it.
REAL_PHP_SYNTAX_GATE = builder.require_php_syntax


def run(*args, cwd):
    return subprocess.check_output(list(args), cwd=str(cwd), text=True).strip()


class StandalonePackageTests(unittest.TestCase):
    def setUp(self):
        self.tmp = tempfile.TemporaryDirectory()
        self.addCleanup(self.tmp.cleanup)
        self.temp_root = Path(self.tmp.name)
        self.root = self.temp_root / "source"
        self.root.mkdir()
        plugin = self.root / builder.PLUGIN
        (plugin / "tests").mkdir(parents=True)
        (plugin / "config").mkdir(parents=True)
        (plugin / "includes").mkdir()
        (plugin / "mad4b-site-control-plane.php").write_text(
            "<?php\n/**\n * Version: 0.4.0-rc.96\n */\n", encoding="utf-8")
        (plugin / "includes/example.php").write_text("<?php\nreturn true;\n", encoding="utf-8")
        shutil.copyfile(ROOT / builder.CANONICAL_BUILDER,
                        self.root / builder.CANONICAL_BUILDER)
        self.adapter = self.temp_root / "mcp-adapter.zip"
        with zipfile.ZipFile(self.adapter, "w") as z:
            z.writestr("mcp-adapter/manifest.txt", "fixed official profile test bytes")
        digest = builder.sha(self.adapter)
        (self.root / builder.POLICY).write_text(json.dumps({
            "contract": "mad4b.runtime-release-policy.v1",
            "adapter_release_target_source": "certified_runtime_release_set.mcp_adapter"}), encoding="utf-8")
        (self.root / builder.PROFILES).write_text(json.dumps({
            "providers": {"mcp_adapter": {"0.7.0": {
                "version": "0.7.0", "archive_sha256": digest,
                "archive_bytes": self.adapter.stat().st_size}}}}), encoding="utf-8")
        run("git", "init", "-q", cwd=self.root)
        run("git", "config", "user.name", "MAD4B Test", cwd=self.root)
        run("git", "config", "user.email", "test@example.invalid", cwd=self.root)
        run("git", "add", ".", cwd=self.root)
        run("git", "commit", "-qm", "fixture", cwd=self.root)
        self.head = run("git", "rev-parse", "HEAD", cwd=self.root)
        self.out = self.temp_root / "dist"
        # Synthetic ZIP fixtures test deterministic behavior, not host PHP 8.3.
        # The real CLI never accepts this injected test-only bypass.
        self.lint_stub = mock.patch.object(builder, "require_php_syntax",
            return_value={"state": "PASS", "php_version": "8.3",
                          "files_checked": 2, "complete_lint": True})
        self.lint_stub.start()
        self.addCleanup(self.lint_stub.stop)


    def test_real_php_gate_refuses_missing_php(self):
        with mock.patch.object(builder.shutil, "which", return_value=None):
            with self.assertRaisesRegex(builder.BuildBlocked, "php83_cli_required_before_packaging"):
                REAL_PHP_SYNTAX_GATE(self.root, "nonexistent-php83")

    def test_real_php_gate_refuses_parse_error(self):
        def run_checked(argv, cwd, timeout=120):
            if "-r" in argv:
                return subprocess.CompletedProcess(argv, 0, stdout="8.3", stderr="")
            if "-l" in argv:
                return subprocess.CompletedProcess(argv, 255, stdout="", stderr="PHP Parse error")
            raise AssertionError("Unexpected command")
        with mock.patch.object(builder.shutil, "which", return_value="/trusted/php83"), \
             mock.patch.object(builder, "command", side_effect=run_checked):
            with self.assertRaisesRegex(builder.BuildBlocked, "php_syntax_invalid_or_incomplete:"):
                REAL_PHP_SYNTAX_GATE(self.root, "php")

    def test_real_php_gate_checks_every_php_source(self):
        calls = []
        def run_checked(argv, cwd, timeout=120):
            if "-r" in argv:
                return subprocess.CompletedProcess(argv, 0, stdout="8.3", stderr="")
            if "-l" in argv:
                batch = argv[argv.index("-l")+1:]
                calls.extend(batch)
                return subprocess.CompletedProcess(argv, 0, stdout="\n".join("No syntax errors detected in "+f for f in batch)+"\n", stderr="")
            raise AssertionError("Unexpected command")
        with mock.patch.object(builder.shutil, "which", return_value="/trusted/php83"), \
             mock.patch.object(builder, "command", side_effect=run_checked):
            summary = REAL_PHP_SYNTAX_GATE(self.root, "php")
        expected = sorted(str(x) for x in (self.root / builder.PLUGIN).rglob("*.php"))
        self.assertEqual(sorted(calls), expected)
        self.assertTrue(summary["complete_lint"])

    def test_build_twice_reproducible_and_source_unmodified(self):
        first = builder.build(self.root, self.out, self.head, self.adapter)
        second = builder.build(self.root, self.temp_root / "other", self.head, self.adapter)
        self.assertEqual(first["archive_sha256"], second["archive_sha256"])
        self.assertEqual(first["build_fingerprint"], second["build_fingerprint"])
        self.assertEqual(first["build_state"], "BUILT_UNVERIFIED")
        self.assertFalse(first["github_ci_certified"])
        self.assertFalse(first["staging_certified"])
        self.assertFalse(first["production_authorized"])
        self.assertFalse(first["publish_authorized"])
        self.assertFalse(first["tests"]["local_tests_passed"])
        self.assertEqual(run("git", "status", "--porcelain", cwd=self.root), "")
        self.assertTrue((self.out / "CANONICAL-PACKAGE-RECEIPT.json").is_file())

    def test_git_byte_review_is_non_authorizing(self):
        result = builder.build(self.root, self.out, self.head, self.adapter)
        review = result["git_package_byte_review"]
        self.assertEqual(review["source_blob_matches"], 4)
        self.assertTrue(review["observation_only"])
        self.assertFalse(review["release_authorized"])
        self.assertFalse(review["deployment_performed"])

    def test_self_consistent_wrong_source_archive_is_rejected(self):
        stage = self.temp_root / "modified"
        shutil.copytree(self.root / builder.PLUGIN, stage)
        shutil.rmtree(stage / "tests")
        (stage / "includes/example.php").write_text("<?php return false;")
        archive = self.temp_root / "wrong.zip"
        receipt = self.temp_root / "receipt.json"
        version, digest = builder.certified_adapter(self.root, self.adapter)
        subprocess.run([sys.executable, str(self.root / builder.CANONICAL_BUILDER),
                        "--root", str(stage), "--output-zip", str(archive),
                        "--version", "0.4.0-rc.96", "--source-sha", self.head,
                        "--adapter-version", version, "--adapter-sha", digest,
                        "--receipt-output", str(receipt)], check=True, capture_output=True)
        builder.verify_zip(archive, json.loads(receipt.read_text()), self.head)
        with self.assertRaisesRegex(builder.BuildBlocked, "git_package_blob_mismatch:includes/example.php"):
            builder.verify_git_package_bytes(self.root, archive, self.head)

    def test_git_byte_review_detects_extra_or_missing_member(self):
        result = builder.build(self.root, self.out, self.head, self.adapter)
        archive = self.out / result["zip_filename"]
        with zipfile.ZipFile(archive, "a") as z:
            z.writestr("mad4b-site-control-plane/untracked.php", "<?php")
        with self.assertRaisesRegex(builder.BuildBlocked, "git_package_membership_mismatch"):
            builder.verify_git_package_bytes(self.root, archive, self.head)

    def test_wrong_head_rejected(self):
        with self.assertRaisesRegex(builder.BuildBlocked, "source_head_mismatch"):
            builder.build(self.root, self.out, "f" * 40, self.adapter)

    def test_dirty_source_rejected(self):
        (self.root / builder.PLUGIN / "includes/example.php").write_text("<?php echo 1;")
        with self.assertRaisesRegex(builder.BuildBlocked, "source_worktree_dirty"):
            builder.build(self.root, self.out, self.head, self.adapter)

    def test_retired_fixed_adapter_target_cannot_be_resurrected(self):
        policy_path = self.root / builder.POLICY
        old = json.loads(policy_path.read_text())
        old['target_adapter_version'] = '0.7.0'
        policy_path.write_text(json.dumps(old))
        with self.assertRaisesRegex(builder.BuildBlocked, "source_worktree_dirty"):
            builder.build(self.root, self.out, self.head, self.adapter)
        # Even a deliberately direct resolver call rejects this obsolete key.
        with self.assertRaisesRegex(builder.BuildBlocked, "retired_adapter_version_floor_reintroduced"):
            builder.certified_adapter(self.root, self.adapter)

    def test_ambiguous_certified_archive_identity_denied(self):
        profile_path = self.root / builder.PROFILES
        catalog = json.loads(profile_path.read_text())
        duplicate = dict(catalog['providers']['mcp_adapter']['0.7.0'])
        duplicate['version'] = '0.7.1'
        catalog['providers']['mcp_adapter']['0.7.1'] = duplicate
        profile_path.write_text(json.dumps(catalog))
        with self.assertRaisesRegex(builder.BuildBlocked, "certified_adapter_archive_identity_unmatched_or_ambiguous"):
            builder.certified_adapter(self.root, self.adapter)

    def test_modified_adapter_rejected(self):
        self.adapter.write_bytes(b"tampered")
        with self.assertRaises(builder.BuildBlocked):
            builder.build(self.root, self.out, self.head, self.adapter)

    def test_output_inside_checkout_rejected(self):
        with self.assertRaisesRegex(builder.BuildBlocked, "output_must_be_outside_source_checkout"):
            builder.build(self.root, self.root / "dist", self.head, self.adapter)

    def test_existing_dist_refused(self):
        self.out.mkdir()
        (self.out / "old.zip").write_bytes(b"stale")
        with self.assertRaisesRegex(builder.BuildBlocked, "output_must_be_empty"):
            builder.build(self.root, self.out, self.head, self.adapter)

    def test_tampered_archive_rejected(self):
        first = builder.build(self.root, self.out, self.head, self.adapter)
        receipt = json.loads((self.out / "CANONICAL-PACKAGE-RECEIPT.json").read_text())
        (self.out / first["zip_filename"]).write_bytes(b"corrupted")
        with self.assertRaisesRegex(builder.BuildBlocked, "archive_hash_or_size_mismatch"):
            builder.verify_zip(self.out / first["zip_filename"], receipt, self.head)

    def test_unsupported_profile_prevents_untrusted_elevation(self):
        self.assertEqual(builder.CONTRACT, "mad4b.standalone-source-build.v1")
        self.assertTrue(builder.SHA40.fullmatch(self.head))
        self.assertFalse(builder.SHA40.fullmatch("x" * 40))


class SelectedBuildTests(unittest.TestCase):
    def test_exact_selection_and_post_build_drift(self):
        with tempfile.TemporaryDirectory() as d:
            root=Path(d);out=root/"output";out.mkdir()
            (out/"STANDALONE-BUILD-REPORT.json").write_text("{}")
            selection={"contract":"mad4b.selected-control-plane-source-status.v1",
                       "source_commit_sha":"a"*40,"source_generation":"b"*64,
                       "selected_ref":"refs/heads/main","observation_only":True,
                       "authorizing":False,"write_authorized":False,"release_certified":False}
            with mock.patch.object(builder,"source_identity"),mock.patch.object(builder,"build",return_value={"archive_sha256":"c"*64}) as build:
                r=builder.selected_build(root,out,root/"adapter",read_selection=lambda:selection)
                build.assert_called_once_with(root,out,"a"*40,root/"adapter",run_tests=False,php="auto")
                self.assertFalse(r["selected_source_build_observation"]["release_registered"])
                self.assertFalse(r["selected_source_build_observation"]["installation_authorized"])
                reader=mock.Mock(side_effect=[selection,dict(selection,source_commit_sha="d"*40)])
                with self.assertRaisesRegex(builder.BuildBlocked,"selected_source_changed_during_build"):
                    builder.selected_build(root,out,root/"adapter",read_selection=reader)
            with mock.patch.object(builder,"source_identity"),mock.patch.object(builder,"build") as build:
                with self.assertRaises(builder.BuildBlocked):
                    builder.selected_build(root,out,root/"adapter",read_selection=lambda:dict(selection,authorizing=True))
                build.assert_not_called()


class SelectedBuildDeferralTests(unittest.TestCase):
    def test_deferral_is_distinct_and_does_not_build(self):
        from mad4b_local_release_router import RouteBlocked
        with mock.patch.object(builder,"build") as build:
            with self.assertRaisesRegex(builder.BuildDeferred,"selected_source_read_deferred"):
                builder.selected_build(Path("."),Path("output"),Path("adapter"),
                    read_selection=mock.Mock(side_effect=RouteBlocked("central_source_observation_deferred")))
            build.assert_not_called()
    def test_resume_reuses_only_exact_unsigned_build_and_rechecks_selection(self):
        with tempfile.TemporaryDirectory() as d:
            root=Path(d);out=root/"output";out.mkdir()
            (out/"STANDALONE-BUILD-REPORT.json").write_text("{}")
            row={"contract":"mad4b.selected-control-plane-source-status.v1","source_commit_sha":"a"*40,
                 "source_generation":"b"*64,"selected_ref":"refs/heads/main","observation_only":True,
                 "authorizing":False,"write_authorized":False,"release_certified":False}
            with mock.patch.object(builder,"source_identity"),mock.patch.object(builder,"build") as fresh,mock.patch.object(builder,"resume_unsigned_build",return_value={"archive_sha256":"c"*64}) as resume:
                reader=mock.Mock(return_value=row)
                r=builder.selected_build(root,out,root/"adapter",run_tests=True,resume=True,read_selection=reader)
                resume.assert_called_once()
                fresh.assert_not_called()
                self.assertEqual(reader.call_count,2)
                self.assertFalse(r["selected_source_build_observation"]["release_certified"])
                with self.assertRaisesRegex(builder.BuildBlocked,"resume_requires_original"):
                    builder.selected_build(root,out,root/"adapter",resume=True,read_selection=reader)


class LocalQualificationCycleTests(unittest.TestCase):
    def test_original_evidence_failure_retained_and_source_bound(self):
        import mad4b_standalone_evidence as native
        with tempfile.TemporaryDirectory() as d:
            root=Path(d);output=root/"dist";output.mkdir()
            source="a"*40
            archive=output/("mad4b-site-control-plane-"+source+".zip")
            archive.write_bytes(b"fixture")
            receipt=output/"CANONICAL-PACKAGE-RECEIPT.json";receipt.write_text("{}")
            report={"source_commit_sha":source,"archive_sha256":builder.sha(archive)}
            gates={k:"PASS" for k in native.GATES};gates["g9_delivery_contract"]="FAIL"
            notes={"contract":native.CONTRACT,"source_commit_sha":source,
                   "archive_sha256":report["archive_sha256"],"build_fingerprint":"b"*64,
                   "package_manifest_digest":"c"*64,"gate_results":gates,
                   **{k:False for k in ("trusted_signer_verified","github_ci_certified","staging_certified","production_authorized","authorizing")}}
            notes["technical_release_review"]=native.qualification(gates,notes)
            def command(argv,root,timeout):
                dest=Path(argv[argv.index("--output-dir")+1]);dest.mkdir()
                (dest/"NATIVE-TEST-EVIDENCE-BUNDLE.json").write_text(json.dumps(notes))
                return subprocess.CompletedProcess(argv,2,"","")
            with mock.patch.object(builder,"source_identity"),mock.patch.object(builder,"verify_zip"),mock.patch.object(builder,"command",side_effect=command) as run:
                r=builder.qualify_unsigned_build(root,output,report)
                self.assertEqual(r["state"],"TECHNICAL_VALIDATION_FAILED")
                self.assertEqual(r["gate_results"]["g9_delivery_contract"],"FAIL")
                self.assertFalse(r["release_certified"])
                self.assertFalse(r["release_registered"])
                run.assert_called_once()
                with self.assertRaisesRegex(builder.BuildBlocked,"qualification_output_must_be_empty"):
                    builder.qualify_unsigned_build(root,output,report)
                run.assert_called_once()


class RetainedQualificationTests(unittest.TestCase):
    def test_resume_reuses_observation_without_new_qualification_or_authority(self):
        import mad4b_standalone_evidence as native
        with tempfile.TemporaryDirectory() as d:
            root=Path(d);out=root/"dist";out.mkdir();dest=out/"technical-evidence";dest.mkdir()
            head="a"*40;archive=out/("mad4b-site-control-plane-"+head+".zip");archive.write_bytes(b"zip")
            report={"source_commit_sha":head,"archive_sha256":builder.sha(archive),"build_fingerprint":"b"*64,"package_manifest_digest":"c"*64}
            (out/"CANONICAL-PACKAGE-RECEIPT.json").write_text(json.dumps(report))
            (out/"STANDALONE-BUILD-REPORT.json").write_text(json.dumps(report))
            gates={k:"PASS" for k in native.GATES}
            notes={**report,"contract":native.CONTRACT,"evidence_state":"OBSERVED_NOT_SIGNED","gate_results":gates,
                   **{k:False for k in ("trusted_signer_verified","github_ci_certified","staging_certified","production_authorized","authorizing")}}
            notes["technical_release_review"]=native.qualification(gates,notes)
            path=dest/"NATIVE-TEST-EVIDENCE-BUNDLE.json";path.write_text(json.dumps(notes))
            (dest/"GATE-RESULTS.json").write_text(json.dumps(gates))
            selection={"contract":"mad4b.selected-control-plane-source-status.v1","source_commit_sha":head,
                       "source_generation":"d"*64,"selected_ref":"refs/heads/main","observation_only":True,
                       "authorizing":False,"write_authorized":False,"release_certified":False}
            with mock.patch.object(builder,"source_identity"),mock.patch.object(builder,"verify_zip"),mock.patch.object(builder,"resume_unsigned_build",return_value=report),mock.patch.object(builder,"qualify_unsigned_build") as qualify:
                r=builder.selected_build(root,out,root/"adapter",run_tests=True,resume=True,qualify_local=True,read_selection=lambda:selection)
                qualify.assert_not_called()
                retained=r["local_technical_qualification"]
                self.assertEqual(retained["state"],"RETAINED_TECHNICAL_OBSERVATION")
                self.assertEqual(retained["previous_state"],"TECHNICALLY_VALIDATED")
                self.assertFalse(retained["mandatory_gate_reuse_authorized"])
                self.assertFalse(retained["release_certified"])
                (dest/"GATE-RESULTS.json").write_text(json.dumps(dict(gates,g9_delivery_contract="FAIL")))
                with self.assertRaisesRegex(builder.BuildBlocked,"retained_evidence_identity_mismatch"):
                    builder.retained_qualification_observation(root,out,report)


if __name__ == "__main__":
    unittest.main()
