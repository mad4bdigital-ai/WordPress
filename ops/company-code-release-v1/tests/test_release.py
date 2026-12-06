"""Hermetic Git-to-tenant release tests: no live WordPress or remote mutations."""
import base64
import datetime as dt
import hashlib
import importlib.util
import json
import os
from pathlib import Path
import subprocess
import tempfile
import unittest
import sys

from cryptography.hazmat.primitives import serialization
from cryptography.hazmat.primitives.asymmetric.ed25519 import Ed25519PrivateKey

MODULE = Path(__file__).resolve().parents[1] / "company_code_release.py"
spec = importlib.util.spec_from_file_location("company_code_release", MODULE)
release = importlib.util.module_from_spec(spec)
sys.modules[spec.name] = release
spec.loader.exec_module(release)


def shell(*args):
    return subprocess.check_output(args, stderr=subprocess.DEVNULL).decode().strip()


class CodeReleaseTests(unittest.TestCase):
    def setUp(self):
        self.tmp = tempfile.TemporaryDirectory()
        base = Path(self.tmp.name)
        self.repo = base / "git-source"
        self.site = base / "wordpress"
        self.receipts = base / "receipts"
        self.repo.mkdir()
        self.site.mkdir()
        self.receipts.mkdir(mode=0o700)
        # Production still requires root (UID 0); hermetic CI tests running as
        # an unprivileged runner exercise the exact SAME path/mode/CAS guard,
        # swapping only the expected owner UID in test scope.
        self.real_receipt_guard = release.assert_pinned_receipt_directory
        if os.geteuid() != 0:
            from unittest.mock import patch
            self.owner_fixture = patch.object(
                release, 'assert_pinned_receipt_directory',
                lambda policy, receipts: release._verify_receipt_directory_owner(
                    policy, receipts, required_uid=os.geteuid()))
            self.owner_fixture.start()
            self.addCleanup(self.owner_fixture.stop)
        (self.repo / "ops" / "artifacts").mkdir(parents=True)
        (self.site / "wp-content" / "mu-plugins").mkdir(parents=True)
        self.source = self.repo / "ops" / "artifacts" / "approved.php"
        self.source.write_text("<?php echo 'NEW';\n")
        self.target = self.site / "wp-content" / "mu-plugins" / "mad4b-approved.php"
        self.target.write_text("<?php echo 'OLD';\n")
        shell("git", "-C", str(self.repo), "init", "-q")
        shell("git", "-C", str(self.repo), "-c", "user.name=Test",
              "-c", "user.email=test@example.invalid", "add", ".")
        shell("git", "-C", str(self.repo), "-c", "user.name=Test",
              "-c", "user.email=test@example.invalid", "commit", "-qm", "fixture")
        self.commit = shell("git", "-C", str(self.repo), "rev-parse", "HEAD")
        self.private = Ed25519PrivateKey.generate()
        public = self.private.public_key().public_bytes(
            serialization.Encoding.Raw, serialization.PublicFormat.Raw
        )
        self.policy = {
            "contract": release.POLICY_CONTRACT, "source_git_root": str(self.repo),
            "receipt_dir": str(self.receipts),
            "broker_public_key_b64": base64.b64encode(public).decode(),
            "targets": {"demo:staging": {
                "root": str(self.site), "container": "demo-php",
                "site_uuid": "c01aa1c0-1111-4444-8888-0123456789ab",
                "origin": "https://demo.example.invalid",
                "allowed_targets": [
                    "wp-content/mu-plugins/mad4b-approved.php",
                    "wp-content/mu-plugins/mad4b-new.php",
                ],
            }},
        }
        self.request = {
            "contract": release.SPEC_CONTRACT,
            "company": "demo", "environment": "staging",
            "site_uuid": self.policy["targets"]["demo:staging"]["site_uuid"],
            "git_commit": self.commit,
            "files": [{
                "source": "ops/artifacts/approved.php",
                "target": "wp-content/mu-plugins/mad4b-approved.php",
                "expected_before_sha256": release.digest(self.target.read_bytes()),
            }],
        }
        self.plan = release.make_plan(self.request, self.policy)

    def tearDown(self):
        self.tmp.cleanup()

    def grant(self, action="apply"):
        item = {
            "contract": release.AUTH_CONTRACT,
            "issuer": "mad4b-company-broker",
            "action": action, "plan_sha256": self.plan["plan_sha256"],
            "company": "demo", "environment": "staging",
            "site_uuid": self.request["site_uuid"],
            "nonce": "fixture_nonce_0123456789",
            "expires_at": (dt.datetime.now(dt.timezone.utc)
                           + dt.timedelta(minutes=10)).isoformat(),
        }
        item["signature"] = base64.b64encode(
            self.private.sign(release.grant_message(item))
        ).decode()
        return item

    def authorized_apply(self, grant=None, *, validator=None, preflight=None):
        return release.apply_release(self.plan, self.policy, grant or self.grant(),
                                     self.receipts,
                                     runtime_check=lambda p, cfg: None,
                                     validate_code=validator or (lambda p: None),
                                     preflight_code=preflight or (lambda p: None))

    def test_target_specific_source_root_is_plan_bound_and_rechecked(self):
        import copy
        from unittest.mock import patch
        alternate = Path(self.tmp.name) / "alternate-source"
        (alternate / "ops" / "artifacts").mkdir(parents=True)
        (alternate / "ops" / "artifacts" / "approved.php").write_text("<?php echo 'ALTERNATE';\n")
        shell("git", "-C", str(alternate), "init", "-q")
        shell("git", "-C", str(alternate), "-c", "user.name=Test",
              "-c", "user.email=test@example.invalid", "add", ".")
        shell("git", "-C", str(alternate), "-c", "user.name=Test",
              "-c", "user.email=test@example.invalid", "commit", "-qm", "alternate source")
        request = copy.deepcopy(self.request)
        request["git_commit"] = shell("git", "-C", str(alternate), "rev-parse", "HEAD")
        self.policy["targets"]["demo:staging"]["source_git_root"] = str(alternate)
        # Test the binding contract without weakening production's root-owned
        # source-root check for unprivileged CI temporary directories.
        with patch.object(release, "bound_source_root",
                          side_effect=lambda entry, policy: Path(
                              entry.get("source_git_root", policy["source_git_root"])
                          ).resolve()):
            plan = release.make_plan(request, self.policy)
            self.assertEqual(plan["git_root"], str(alternate.resolve()))
            release.confirm_plan(plan, self.policy, expect_preimage=True)
            self.policy["targets"]["demo:staging"]["source_git_root"] = str(self.repo)
            with self.assertRaisesRegex(release.Denied, "PLAN_SCOPE_CHANGED"):
                release.confirm_plan(plan, self.policy, expect_preimage=True)

    def test_registered_release_catalog_reads_target_specific_source_root(self):
        import json
        from unittest.mock import patch
        entry = {"allowed_targets": [],
                 "release_catalog": "ops/company-code-release-v1/catalog/mad4b-release-components.json",
                 "source_git_root": str(self.repo)}
        component = {"id": "mad4b-demo",
                     "files": ["wp-content/mu-plugins/mad4b-demo.php"]}
        catalog = {"contract": "mad4b.company-release-components.v1",
                   "components": [component]}
        observed = []
        def read_git(repo, commit, relative):
            observed.append((Path(repo), relative))
            self.assertEqual(relative, entry["release_catalog"])
            return json.dumps(catalog).encode()
        with patch.object(release, "git_bytes", side_effect=read_git), \
             patch.object(release, "registered_component_files",
                          return_value=["wp-content/mu-plugins/mad4b-demo.php"]):
            targets = release.registered_release_targets(
                self.policy, entry, self.commit, Path(self.repo))
        self.assertIn("wp-content/mu-plugins/mad4b-demo.php", targets)
        self.assertEqual(observed[0][0], self.repo)

    def test_original_receipt_guard_never_trusts_unprivileged_ci_uid(self):
        if os.geteuid() == 0:
            self.real_receipt_guard(self.policy, self.receipts)
        else:
            with self.assertRaisesRegex(release.Denied,
                                        'RECEIPTS_MUST_BE_ROOT_PRIVATE'):
                self.real_receipt_guard(self.policy, self.receipts)

    def signed_grant_with_nonce(self, action: str, nonce: str) -> dict:
        data = self.grant(action=action)
        data["nonce"] = nonce
        data["signature"] = base64.b64encode(
            self.private.sign(release.grant_message(data))).decode()
        return data

    def two_file_transaction(self):
        second = self.site / "wp-content/mu-plugins/mad4b-new.php"
        second.write_text("<?php echo 'ORIGINAL SECOND';\n")
        candidate = self.repo / "ops/artifacts/second.php"
        candidate.write_text("<?php echo 'NEW SECOND';\n")
        shell("git", "-C", str(self.repo), "add", ".")
        shell("git", "-C", str(self.repo), "-c", "user.name=Test",
              "-c", "user.email=test@example.invalid", "commit", "-qm", "two files")
        self.request["git_commit"] = shell("git", "-C", str(self.repo), "rev-parse", "HEAD")
        self.request["files"].append({
            "source": "ops/artifacts/second.php",
            "target": "wp-content/mu-plugins/mad4b-new.php",
            "expected_before_sha256": release.digest(second.read_bytes()),
        })
        self.plan = release.make_plan(self.request, self.policy)
        return second

    def crash_after_first_written(self):
        second = self.two_file_transaction()
        original_atomic = release.atomic_write
        def crash(path, data, mode=0o644,**kwargs):
            result = original_atomic(path, data, mode, **kwargs)
            if path == self.target:
                raise KeyboardInterrupt('simulated killed worker after first file')
            return result
        from unittest.mock import patch
        with patch.object(release, 'atomic_write', side_effect=crash):
            with self.assertRaisesRegex(KeyboardInterrupt, 'simulated killed worker'):
                self.authorized_apply()
        self.assertIn('NEW', self.target.read_text())
        self.assertIn('ORIGINAL SECOND', second.read_text())
        return second

    def setup_62_file_transaction(self):
        from unittest.mock import patch
        original = {}
        for i in range(62):
            source_rel = f'ops/artifacts/bulk-{i}.php'
            target_rel = f'wp-content/mu-plugins/mad4b-bulk-{i}.php'
            before = f'<?php echo "BEFORE-{i}";\n'.encode()
            (self.repo / source_rel).write_bytes(f'<?php echo "AFTER-{i}";\n'.encode())
            target = self.site / target_rel
            target.write_bytes(before)
            original[target_rel] = before
            self.policy['targets']['demo:staging']['allowed_targets'].append(target_rel)
        shell('git', '-C', str(self.repo), 'add', '.')
        shell('git', '-C', str(self.repo), '-c', 'user.name=Test',
              '-c', 'user.email=test@example.invalid', 'commit', '-qm', 'bulk fixtures')
        self.request['git_commit'] = shell('git', '-C', str(self.repo), 'rev-parse', 'HEAD')
        self.request['files'] = [
            {'source': f'ops/artifacts/bulk-{i}.php',
             'target': f'wp-content/mu-plugins/mad4b-bulk-{i}.php',
             'expected_before_sha256': release.digest(original[f'wp-content/mu-plugins/mad4b-bulk-{i}.php'])}
            for i in range(62)]
        self.plan = release.make_plan(self.request, self.policy)
        self.assertEqual(len(self.plan['files']), 62)
        return original

    def test_62_file_signed_apply_and_rollback_restores_every_preimage(self):
        from unittest.mock import patch
        original = self.setup_62_file_transaction()
        with patch.object(release, 'php_lint', return_value=None):
            result = self.authorized_apply()
        self.assertEqual(result['state'], 'APPLIED_VERIFIED', result)
        for i in range(62):
            self.assertIn(f'AFTER-{i}', (self.site / f'wp-content/mu-plugins/mad4b-bulk-{i}.php').read_text())
        rollback = self.signed_grant_with_nonce('rollback', 'bulk_62_rollback_nonce_2026')
        restored = release.rollback_release(self.plan, self.policy, rollback,
                                            self.receipts, runtime_check=lambda p, c: None)
        self.assertEqual(restored['state'], 'ROLLBACK_VERIFIED', restored)
        for target, before in original.items():
            self.assertEqual((self.site / target).read_bytes(), before)

    def test_62_file_interrupted_apply_requires_signed_recovery(self):
        from unittest.mock import patch
        original = self.setup_62_file_transaction()
        real_write = release.atomic_write
        written = []
        def interrupted_write(path, data, mode=0o644, **kwargs):
            result = real_write(path, data, mode, **kwargs)
            if path.parent == self.site / 'wp-content/mu-plugins':
                written.append(path)
                if len(written) == 31:
                    raise KeyboardInterrupt('simulated worker crash mid-bulk-apply')
            return result
        with patch.object(release, 'atomic_write', side_effect=interrupted_write), \
             patch.object(release, 'php_lint', return_value=None):
            with self.assertRaisesRegex(KeyboardInterrupt, 'mid-bulk-apply'):
                self.authorized_apply()
        self.assertEqual(len(written), 31)
        self.assertEqual(len(release.open_apply_intents(self.plan, self.receipts)), 1)
        with self.assertRaisesRegex(release.Denied, 'GRANT_ALREADY_USED'):
            self.authorized_apply()
        new_grant = self.signed_grant_with_nonce('apply', 'bulk_62_new_apply_nonce_2026')
        with self.assertRaisesRegex(release.Denied, 'UNRESOLVED_APPLY_INTENT'):
            self.authorized_apply(grant=new_grant)
        rollback = self.signed_grant_with_nonce('rollback', 'bulk_62_recovery_nonce_2026')
        restored = release.rollback_release(self.plan, self.policy, rollback,
                                            self.receipts, runtime_check=lambda p, c: None)
        self.assertEqual(restored['state'], 'RECOVERY_ROLLBACK_VERIFIED', restored)
        self.assertEqual(release.open_apply_intents(self.plan, self.receipts), [])
        for target, before in original.items():
            self.assertEqual((self.site / target).read_bytes(), before)

    def test_safe_regular_rejects_oversized_file(self):
        candidate = self.receipts / 'oversized.bin'
        candidate.write_bytes(b'abcdef')
        with self.assertRaisesRegex(release.Denied, 'FILE_SIZE_LIMIT'):
            release.safe_regular(candidate, max_size=5)
        self.assertEqual(release.safe_regular(candidate, max_size=6), b'abcdef')

    def test_safe_regular_rejects_symlink(self):
        candidate = self.receipts / 'real.bin'
        candidate.write_bytes(b'hello')
        link = self.receipts / 'link.bin'
        link.symlink_to(candidate)
        with self.assertRaisesRegex(release.Denied, 'SYMLINK_PATH_DENIED'):
            release.safe_regular(link)

    def test_journal_capacity_preflight_rejects_before_backup(self):
        from unittest.mock import patch
        with patch.object(release, 'RELEASE_JOURNAL_MAX_BYTES', 128):
            with self.assertRaisesRegex(release.Denied, 'RELEASE_JOURNAL_CAPACITY_EXCEEDED'):
                self.authorized_apply()
        self.assertIn('OLD', self.target.read_text())
        self.assertFalse(list(self.receipts.glob('*.backup.json')))
        self.assertFalse(list(self.receipts.glob('*.intent.json')))

    def test_journal_preflight_uses_exact_identity_size(self):
        from unittest.mock import patch
        plan = {"plan_sha256": "a" * 64, "company": "company-long-name",
                "environment": "staging", "site_uuid": "site-identity",
                "files": [{"target": "plugins/example.php"}]}
        nonce = "b" * 32
        intent = {"contract": "mad4b.company-code-release.intent.v1",
                  "state": "APPLY_STARTED", "plan_sha256": plan["plan_sha256"],
                  "company": plan["company"], "environment": plan["environment"],
                  "site_uuid": plan["site_uuid"], "nonce": nonce,
                  "backup_sha256": "f" * 64,
                  "files": ["plugins/example.php"],
                  "at": "9999-12-31T23:59:59.999999+00:00"}
        exact = len(release.canonical(intent)) + 1
        with patch.object(release, 'RELEASE_JOURNAL_MAX_BYTES', exact):
            release.preflight_release_journal_capacity(plan, nonce)
        with patch.object(release, 'RELEASE_JOURNAL_MAX_BYTES', exact - 1):
            with self.assertRaisesRegex(release.Denied, 'RELEASE_JOURNAL_CAPACITY_EXCEEDED'):
                release.preflight_release_journal_capacity(plan, nonce)

    def test_intent_writer_rejects_unreadable_journal(self):
        from unittest.mock import patch
        path = self.receipts / 'oversized.intent.json'
        with patch.object(release, 'RELEASE_JOURNAL_MAX_BYTES', 16):
            with self.assertRaisesRegex(release.Denied, 'RELEASE_JOURNAL_CAPACITY_EXCEEDED'):
                release.persist_release_intent(path, {'files': ['example.php']})
        self.assertFalse(path.exists())

    def test_intent_writer_persists_readable_journal(self):
        path = self.receipts / 'bounded.intent.json'
        value = {'files': ['example.php']}
        release.persist_release_intent(path, value)
        self.assertEqual(json.loads(release.safe_regular(path)), value)

    def test_git_source_size_rejected_before_materializing_blob(self):
        from unittest.mock import patch
        original = release.run
        calls = []
        def checked_run(command, timeout=15):
            calls.append(command)
            if command[3] == 'cat-file' and command[4] == '-s':
                return b'4000001\n'
            return original(command, timeout=timeout)
        with patch.object(release, 'run', side_effect=checked_run):
            with self.assertRaisesRegex(release.Denied, 'SOURCE_ARTIFACT_TOO_LARGE'):
                release.git_bytes(self.repo, self.commit, 'ops/artifacts/approved.php')
        self.assertFalse(any('show' in call for call in calls))

    def test_plan_above_1000_files_reaches_catalog_validation(self):
        from unittest.mock import patch
        request = dict(self.request)
        request['files'] = [dict(self.request['files'][0]) for _ in range(1001)]
        with patch.object(release, 'registered_release_targets',
                          side_effect=release.Denied('CATALOG_VALIDATION_REACHED')):
            with self.assertRaisesRegex(release.Denied,
                                        'CATALOG_VALIDATION_REACHED'):
                release.make_plan(request, self.policy)

    def test_provider_postimage_digest_accepts_large_signed_target(self):
        content = b'<?php ' + b'D' * (4_000_000 + 1)
        self.target.write_bytes(content)
        observed = release.verified_postimage_digests({
            'target_root': str(self.site),
            'files': [{'target': 'wp-content/mu-plugins/mad4b-approved.php'}]})
        self.assertEqual(observed['wp-content/mu-plugins/mad4b-approved.php'],
                         release.digest(content))

    def test_make_plan_accepts_large_existing_target_with_bounded_reader(self):
        before = b'<?php ' + b'C' * (4_000_000 + 1)
        self.target.write_bytes(before)
        self.request['files'][0]['expected_before_sha256'] = release.digest(before)
        plan = release.make_plan(self.request, self.policy)
        self.assertEqual(plan['files'][0]['expected_before_sha256'],
                         release.digest(before))

    def test_jit_preimage_accepts_file_larger_than_default_reader_limit(self):
        before = b'<?php ' + b'B' * (4_000_000 + 1)
        self.target.write_bytes(before)
        row = {'target': 'wp-content/mu-plugins/mad4b-approved.php',
               'expected_before_sha256': release.digest(before),
               'expected_before_mode': self.target.stat().st_mode & 0o777,
               'expected_before_uid': self.target.stat().st_uid,
               'expected_before_gid': self.target.stat().st_gid}
        release.assert_target_preimage(self.site, row)

    def test_restore_accepts_preimage_larger_than_default_reader_limit(self):
        target = 'wp-content/mu-plugins/mad4b-approved.php'
        before = b'<?php ' + b'A' * (4_000_000 + 1)
        after = b'<?php echo "new";'
        self.target.write_bytes(after)
        mode = self.target.stat().st_mode & 0o777
        plan = {'target_root': str(self.site), 'files': [{
            'target': target, 'source_sha256': release.digest(after),
            'expected_before_sha256': release.digest(before),
            'expected_before_mode': mode, 'source_mode': mode,
            'expected_before_uid': None}]}
        backup = {'files': [{'target': target, 'mode': mode,
                             'bytes_b64': base64.b64encode(before).decode()}]}
        release.restore_backup(plan, backup, workspace=self.receipts,
                               transaction_nonce='large_restore_fixture')
        self.assertEqual(self.target.read_bytes(), before)

    def test_rollback_streaming_cas_avoids_materializing_live_target(self):
        from unittest.mock import patch
        before = b'<?php echo "old";'
        after = b'<?php ' + b'X' * (4_000_000 + 1)
        self.target.write_bytes(after)
        mode = self.target.stat().st_mode & 0o777
        row = {'target': 'wp-content/mu-plugins/mad4b-approved.php',
               'source_sha256': release.digest(after),
               'expected_before_sha256': release.digest(before),
               'expected_before_mode': mode, 'source_mode': mode,
               'expected_before_uid': None}
        backup = {'files': [{'target': row['target'], 'mode': mode,
                             'bytes_b64': base64.b64encode(before).decode()}]}
        with patch.object(release, 'safe_regular',
                          side_effect=AssertionError('materialized live file')):
            release.restore_backup({'target_root': str(self.site), 'files': [row]},
                                   backup, workspace=self.receipts,
                                   transaction_nonce='stream_cas_fixture')
        self.assertEqual(self.target.read_bytes(), before)

    def test_streaming_backup_digest_rejects_symlink_and_growth(self):
        from unittest.mock import patch
        blob = b'Z' * (4_000_000 + 1)
        target = self.receipts / 'large-backup.fixture'
        target.write_bytes(blob)
        self.assertEqual(release.digest_regular_stream(target, max_size=len(blob)),
                         (release.digest(blob), len(blob)))
        with self.assertRaisesRegex(release.Denied, 'FILE_SIZE_LIMIT'):
            release.digest_regular_stream(target, max_size=len(blob) - 1)
        link = self.receipts / 'linked-backup.fixture'
        link.symlink_to(target)
        with self.assertRaises(release.Denied):
            release.digest_regular_stream(link, max_size=len(blob))

    def test_backup_capacity_preflight_rejects_directory_target(self):
        from unittest.mock import patch
        self.target.unlink()
        self.target.mkdir()
        plan = {'target_root': str(self.site), 'files': [
            {'target': 'wp-content/mu-plugins/mad4b-approved.php'}]}
        with self.assertRaisesRegex(release.Denied, 'BACKUP_TARGET_NOT_REGULAR'):
            release.preflight_backup_capacity(plan, self.receipts)

    def test_recovered_workspace_archive_streams_large_verified_bytes(self):
        from unittest.mock import patch
        nonce = 'large_workspace_archive_nonce_2026'
        payload = b'Z' * 5_000_000
        staged = self.receipts / ('.mad4b-code-release-' + nonce + '-abcdefgh')
        staged.write_bytes(payload)
        plan = {'plan_sha256': 'a' * 64,
                'files': [{'source_sha256': release.digest(payload),
                           'expected_before_sha256': None}]}
        recovery = {'nonce': 'recovery_archive_nonce_2026'}
        intents = [{'nonce': nonce, 'state': 'APPLY_STARTED'}]
        with patch.object(release, 'workspace_recovery_match', return_value=recovery), \
             patch.object(release, 'safe_regular', side_effect=AssertionError('unbounded read')):
            release.archive_recovered_workspace(plan, self.receipts, recovery, intents)
        self.assertFalse(staged.exists())
        archives = list(self.receipts.glob('.workspace-archive-*'))
        self.assertEqual(len(archives), 1)
        self.assertEqual((archives[0] / 'staged-bytes').stat().st_size, len(payload))
        self.assertTrue((archives[0] / 'archive-receipt.json').is_file())

    def test_backup_reader_rejects_nonfinite_json_numbers(self):
        path = release.backup_path(self.receipts, self.plan)
        for number in ('NaN', 'Infinity', '-Infinity'):
            with self.subTest(number=number):
                path.write_text('{"unexpected":' + number + '}')
                path.chmod(0o600)
                with self.assertRaisesRegex(release.Denied,
                                            'BACKUP_JSON_NONFINITE_NUMBER'):
                    release.load_backup(self.plan, self.receipts)

    def test_backup_reader_uses_single_mutable_buffer_for_json(self):
        release.prepare_backup(self.plan, self.policy, self.receipts,
                               runtime_check=lambda p, c: None)
        path = release.backup_path(self.receipts, self.plan)
        buffer = release.read_stable_backup_json(path)
        self.assertIsInstance(buffer, bytearray)
        self.assertEqual(bytes(buffer), path.read_bytes())
        self.assertEqual(release.load_backup(self.plan, self.receipts)[
            'plan_sha256'], self.plan['plan_sha256'])

    def test_backup_reader_rejects_group_drift_during_read(self):
        from types import SimpleNamespace
        from unittest.mock import patch
        release.prepare_backup(self.plan, self.policy, self.receipts,
                               runtime_check=lambda p, c: None)
        original = os.fstat
        calls = 0
        def changed_group(fd):
            nonlocal calls
            metadata = original(fd)
            calls += 1
            if calls == 2:
                fields = {name: getattr(metadata, name) for name in
                          ('st_dev', 'st_ino', 'st_size', 'st_mtime_ns',
                           'st_ctime_ns', 'st_mode', 'st_uid', 'st_gid')}
                fields['st_gid'] += 1
                return SimpleNamespace(**fields)
            return metadata
        with patch.object(release.os, 'fstat', side_effect=changed_group):
            with self.assertRaisesRegex(release.Denied,
                                        'BACKUP_READ_CONCURRENT_DRIFT'):
                release.load_backup(self.plan, self.receipts)
        self.assertGreaterEqual(calls, 2)

    def test_backup_reader_rejects_path_timestamp_drift(self):
        from types import SimpleNamespace
        from unittest.mock import patch
        release.prepare_backup(self.plan, self.policy, self.receipts,
                               runtime_check=lambda p, c: None)
        path = release.backup_path(self.receipts, self.plan)
        original = Path.lstat
        def changed_path_timestamp(candidate, *args, **kwargs):
            metadata = original(candidate, *args, **kwargs)
            if candidate == path:
                fields = {name: getattr(metadata, name) for name in
                          ('st_dev', 'st_ino', 'st_size', 'st_mtime_ns',
                           'st_ctime_ns', 'st_mode', 'st_uid', 'st_gid')}
                fields['st_mtime_ns'] += 1
                return SimpleNamespace(**fields)
            return metadata
        with patch.object(Path, 'lstat', changed_path_timestamp):
            with self.assertRaisesRegex(release.Denied,
                                        'BACKUP_READ_CONCURRENT_DRIFT'):
                release.load_backup(self.plan, self.receipts)

    def test_backup_reader_rejects_path_group_identity_drift(self):
        from types import SimpleNamespace
        from unittest.mock import patch
        release.prepare_backup(self.plan, self.policy, self.receipts,
                               runtime_check=lambda p, c: None)
        path = release.backup_path(self.receipts, self.plan)
        original = Path.lstat
        def changed_path_group(candidate, *args, **kwargs):
            metadata = original(candidate, *args, **kwargs)
            if candidate == path:
                fields = {name: getattr(metadata, name) for name in
                          ('st_dev', 'st_ino', 'st_size', 'st_mtime_ns',
                           'st_ctime_ns', 'st_mode', 'st_uid', 'st_gid')}
                fields['st_gid'] += 1
                return SimpleNamespace(**fields)
            return metadata
        with patch.object(Path, 'lstat', changed_path_group):
            with self.assertRaisesRegex(release.Denied,
                                        'BACKUP_READ_CONCURRENT_DRIFT'):
                release.load_backup(self.plan, self.receipts)

    def test_backup_reader_rejects_chmod_drift_after_open(self):
        from unittest.mock import patch
        release.prepare_backup(self.plan, self.policy, self.receipts,
                               runtime_check=lambda p, c: None)
        path = release.backup_path(self.receipts, self.plan)
        original = os.fdopen
        class ChmodReader:
            def __init__(self, source):
                self.source = source
                self.changed = False
            def __enter__(self):
                self.source.__enter__()
                return self
            def __exit__(self, *args):
                return self.source.__exit__(*args)
            def read(self, count):
                data = self.source.read(count)
                if not self.changed:
                    self.changed = True
                    path.chmod(0o644)
                return data
        def fdopen(fd, mode, *args, **kwargs):
            source = original(fd, mode, *args, **kwargs)
            return ChmodReader(source) if mode == 'rb' else source
        with patch.object(release.os, 'fdopen', side_effect=fdopen):
            with self.assertRaisesRegex(release.Denied,
                                        'BACKUP_READ_CONCURRENT_DRIFT'):
                release.load_backup(self.plan, self.receipts)
        self.assertEqual(path.stat().st_mode & 0o777, 0o644)

    def test_backup_reader_rejects_atomic_path_replacement_during_read(self):
        from unittest.mock import patch
        release.prepare_backup(self.plan, self.policy, self.receipts,
                               runtime_check=lambda p, c: None)
        path = release.backup_path(self.receipts, self.plan)
        original = os.fdopen
        class SwappingReader:
            def __init__(self, source):
                self.source = source
                self.swapped = False
            def __enter__(self):
                self.source.__enter__()
                return self
            def __exit__(self, *args):
                return self.source.__exit__(*args)
            def read(self, count):
                data = self.source.read(count)
                if not self.swapped:
                    self.swapped = True
                    replacement = path.with_suffix('.replacement')
                    replacement.write_bytes(path.read_bytes())
                    os.replace(replacement, path)
                return data
        def fdopen(fd, mode, *args, **kwargs):
            source = original(fd, mode, *args, **kwargs)
            return SwappingReader(source) if mode == 'rb' else source
        with patch.object(release.os, 'fdopen', side_effect=fdopen):
            with self.assertRaisesRegex(release.Denied,
                                        'BACKUP_READ_CONCURRENT_DRIFT'):
                release.load_backup(self.plan, self.receipts)

    def test_backup_reader_accepts_short_reads_without_false_drift(self):
        from unittest.mock import patch
        release.prepare_backup(self.plan, self.policy, self.receipts,
                               runtime_check=lambda p, c: None)
        original = os.fdopen
        class ShortReader:
            def __init__(self, source):
                self.source = source
            def __enter__(self):
                self.source.__enter__()
                return self
            def __exit__(self, *args):
                return self.source.__exit__(*args)
            def read(self, count):
                return self.source.read(min(count, 7))
        def fdopen(fd, mode, *args, **kwargs):
            source = original(fd, mode, *args, **kwargs)
            return ShortReader(source) if mode == 'rb' else source
        with patch.object(release.os, 'fdopen', side_effect=fdopen):
            backup = release.load_backup(self.plan, self.receipts)
        self.assertEqual(backup['plan_sha256'], self.plan['plan_sha256'])

    def test_backup_reader_rejects_deleted_path_during_read(self):
        from unittest.mock import patch
        release.prepare_backup(self.plan, self.policy, self.receipts,
                               runtime_check=lambda p, c: None)
        path = release.backup_path(self.receipts, self.plan)
        original = os.fdopen
        class RemovingReader:
            def __init__(self, source):
                self.source = source
                self.removed = False
            def __enter__(self):
                self.source.__enter__()
                return self
            def __exit__(self, *args):
                return self.source.__exit__(*args)
            def read(self, count):
                data = self.source.read(count)
                if not self.removed:
                    self.removed = True
                    path.unlink()
                return data
        def fdopen(fd, mode, *args, **kwargs):
            source = original(fd, mode, *args, **kwargs)
            return RemovingReader(source) if mode == 'rb' else source
        with patch.object(release.os, 'fdopen', side_effect=fdopen):
            with self.assertRaisesRegex(release.Denied,
                                        'BACKUP_READ_CONCURRENT_DRIFT'):
                release.load_backup(self.plan, self.receipts)

    def test_backup_reader_rejects_concurrent_in_place_rewrite(self):
        from unittest.mock import patch
        release.prepare_backup(self.plan, self.policy, self.receipts,
                               runtime_check=lambda p, c: None)
        path = release.backup_path(self.receipts, self.plan)
        original = os.fdopen
        class MutatingReader:
            def __init__(self, source):
                self.source = source
                self.mutated = False
            def __enter__(self):
                self.source.__enter__()
                return self
            def __exit__(self, *args):
                return self.source.__exit__(*args)
            def read(self, count):
                contents = self.source.read(count)
                if not self.mutated:
                    self.mutated = True
                    with open(path, 'ab') as out:
                        out.write(b' ')
                return contents
        def fdopen(fd, mode, *args, **kwargs):
            source = original(fd, mode, *args, **kwargs)
            return MutatingReader(source) if mode == 'rb' else source
        with patch.object(release.os, 'fdopen', side_effect=fdopen):
            with self.assertRaisesRegex(release.Denied,
                                        'BACKUP_READ_CONCURRENT_DRIFT'):
                release.load_backup(self.plan, self.receipts)

    def test_exclusive_backup_retries_after_directory_sync_failure(self):
        from unittest.mock import patch
        path = release.backup_path(self.receipts, self.plan)
        original = release.fsync_parent_directory
        calls = [0]
        def interrupt(target):
            calls[0] += 1
            if calls[0] == 1:
                raise OSError('simulated directory sync failure')
            return original(target)
        with patch.object(release, 'fsync_parent_directory', side_effect=interrupt):
            with self.assertRaisesRegex(OSError, 'directory sync failure'):
                release.prepare_backup(self.plan, self.policy, self.receipts,
                                       runtime_check=lambda p, c: None)
        self.assertTrue(path.exists())
        self.assertFalse(list(self.receipts.glob('.mad4b-code-release-*')))
        receipt = release.prepare_backup(self.plan, self.policy, self.receipts,
                                         runtime_check=lambda p, c: None)
        self.assertEqual(receipt['backup_sha256'], release.digest(path.read_bytes()))

    def test_exclusive_backup_retries_after_temp_cleanup_sync_failure(self):
        from unittest.mock import patch
        path = release.backup_path(self.receipts, self.plan)
        original = release.fsync_parent_directory
        calls = [0]
        def interrupt(target):
            calls[0] += 1
            if calls[0] == 2:
                raise OSError('simulated temp cleanup sync failure')
            return original(target)
        with patch.object(release, 'fsync_parent_directory', side_effect=interrupt):
            with self.assertRaisesRegex(OSError, 'temp cleanup sync failure'):
                release.prepare_backup(self.plan, self.policy, self.receipts,
                                       runtime_check=lambda p, c: None)
        self.assertTrue(path.exists())
        self.assertFalse(list(self.receipts.glob('.mad4b-code-release-*')))
        receipt = release.prepare_backup(self.plan, self.policy, self.receipts,
                                         runtime_check=lambda p, c: None)
        self.assertEqual(receipt['backup_sha256'], release.digest(path.read_bytes()))
        self.assertEqual(release.load_backup(self.plan, self.receipts)[
            'plan_sha256'], self.plan['plan_sha256'])

    def test_exclusive_backup_publish_fsyncs_temp_cleanup(self):
        from unittest.mock import patch
        path = release.backup_path(self.receipts, self.plan)
        observed = []
        original = release.fsync_parent_directory
        def record(target):
            observed.append(Path(target).parent)
            return original(target)
        with patch.object(release, 'fsync_parent_directory', side_effect=record):
            release.prepare_backup(self.plan, self.policy, self.receipts,
                                   runtime_check=lambda p, c: None)
        self.assertTrue(path.exists())
        self.assertGreaterEqual(observed.count(self.receipts), 2)
        self.assertFalse(list(self.receipts.glob('.mad4b-code-release-*')))

    def test_stream_digest_handles_short_reads_without_false_drift(self):
        from unittest.mock import patch
        target = self.receipts / 'short-read-digest.bin'
        payload = b'checksum-data' * 1000
        target.write_bytes(payload)
        original = os.fdopen
        class ShortReader:
            def __init__(self, source):
                self.source = source
            def __enter__(self):
                self.source.__enter__()
                return self
            def __exit__(self, *args):
                return self.source.__exit__(*args)
            def read(self, count):
                return self.source.read(min(count, 7))
        def fdopen(fd, mode, *args, **kwargs):
            source = original(fd, mode, *args, **kwargs)
            return ShortReader(source) if mode == 'rb' else source
        with patch.object(release.os, 'fdopen', side_effect=fdopen):
            digest, size = release.digest_regular_stream(target, max_size=20000)
        self.assertEqual((digest, size),
                         (hashlib.sha256(payload).hexdigest(), len(payload)))

    def test_stream_digest_rejects_chmod_during_read(self):
        from unittest.mock import patch
        target = self.receipts / 'chmod-digest.bin'
        target.write_bytes(b'original-digest-payload')
        target.chmod(0o600)
        original = os.fdopen
        class ChmodReader:
            def __init__(self, source):
                self.source = source
                self.changed = False
            def __enter__(self):
                self.source.__enter__()
                return self
            def __exit__(self, *args):
                return self.source.__exit__(*args)
            def read(self, count):
                data = self.source.read(count)
                if not self.changed:
                    self.changed = True
                    target.chmod(0o640)
                return data
        def fdopen(fd, mode, *args, **kwargs):
            source = original(fd, mode, *args, **kwargs)
            return ChmodReader(source) if mode == 'rb' else source
        with patch.object(release.os, 'fdopen', side_effect=fdopen):
            with self.assertRaisesRegex(release.Denied,
                                        'FILE_READ_CONCURRENT_DRIFT'):
                release.digest_regular_stream(target, max_size=1024)

    def test_stream_digest_rejects_same_size_in_place_rewrite(self):
        from unittest.mock import patch
        target = self.receipts / 'same-size-digest.bin'
        target.write_bytes(b'original-payload')
        original = os.fdopen
        class RewritingReader:
            def __init__(self, source):
                self.source = source
                self.rewritten = False
            def __enter__(self):
                self.source.__enter__()
                return self
            def __exit__(self, *args):
                return self.source.__exit__(*args)
            def read(self, count):
                data = self.source.read(count)
                if not self.rewritten:
                    self.rewritten = True
                    target.write_bytes(b'changed--payload')
                    stat_info = target.stat()
                    os.utime(target, ns=(stat_info.st_atime_ns,
                                         stat_info.st_mtime_ns - 2_000_000_000))
                return data
        def fdopen(fd, mode, *args, **kwargs):
            source = original(fd, mode, *args, **kwargs)
            return RewritingReader(source) if mode == 'rb' else source
        with patch.object(release.os, 'fdopen', side_effect=fdopen):
            with self.assertRaisesRegex(release.Denied,
                                        'FILE_READ_CONCURRENT_DRIFT'):
                release.digest_regular_stream(target, max_size=1024)

    def test_stream_digest_rejects_in_place_rewrite_during_read(self):
        from unittest.mock import patch
        target = self.receipts / 'in-place-digest.bin'
        target.write_bytes(b'original-digest-payload')
        original = os.fdopen
        class MutatingReader:
            def __init__(self, source):
                self.source = source
                self.mutated = False
            def __enter__(self):
                self.source.__enter__()
                return self
            def __exit__(self, *args):
                return self.source.__exit__(*args)
            def read(self, count):
                data = self.source.read(count)
                if not self.mutated:
                    self.mutated = True
                    with target.open('ab') as sink:
                        sink.write(b'!')
                return data
        def fdopen(fd, mode, *args, **kwargs):
            source = original(fd, mode, *args, **kwargs)
            return MutatingReader(source) if mode == 'rb' else source
        with patch.object(release.os, 'fdopen', side_effect=fdopen):
            with self.assertRaisesRegex(release.Denied,
                                        'FILE_READ_CONCURRENT_DRIFT'):
                release.digest_regular_stream(target, max_size=1024)

    def test_stream_digest_rejects_removed_path_during_read(self):
        from unittest.mock import patch
        target = self.receipts / 'removed-digest.bin'
        target.write_bytes(b'original-digest-payload')
        original = os.fdopen
        class RemovingReader:
            def __init__(self, source):
                self.source = source
                self.removed = False
            def __enter__(self):
                self.source.__enter__()
                return self
            def __exit__(self, *args):
                return self.source.__exit__(*args)
            def read(self, count):
                data = self.source.read(count)
                if not self.removed:
                    self.removed = True
                    target.unlink()
                return data
        def fdopen(fd, mode, *args, **kwargs):
            source = original(fd, mode, *args, **kwargs)
            return RemovingReader(source) if mode == 'rb' else source
        with patch.object(release.os, 'fdopen', side_effect=fdopen):
            with self.assertRaisesRegex(release.Denied,
                                        'FILE_READ_CONCURRENT_DRIFT'):
                release.digest_regular_stream(target, max_size=1024)

    def test_stream_digest_rejects_atomic_path_replacement_during_read(self):
        from unittest.mock import patch
        target = self.receipts / 'digest-source.bin'
        target.write_bytes(b'identity-bound-data')
        original = os.fdopen
        class SwappingReader:
            def __init__(self, source):
                self.source = source
            def __enter__(self):
                self.source.__enter__()
                return self
            def __exit__(self, *args):
                return self.source.__exit__(*args)
            def read(self, count):
                data = self.source.read(count)
                replacement = target.with_suffix('.new')
                replacement.write_bytes(target.read_bytes())
                os.replace(replacement, target)
                return data
        def fdopen(fd, mode, *args, **kwargs):
            source = original(fd, mode, *args, **kwargs)
            return SwappingReader(source) if mode == 'rb' else source
        with patch.object(release.os, 'fdopen', side_effect=fdopen):
            with self.assertRaisesRegex(release.Denied,
                                        'FILE_READ_CONCURRENT_DRIFT'):
                release.digest_regular_stream(target, max_size=1024)

    def test_backup_exclusive_publish_accepts_identical_concurrent_evidence(self):
        from unittest.mock import patch
        path = release.backup_path(self.receipts, self.plan)
        original_link = release.os.link
        def competitor(source, destination, **kwargs):
            path.write_bytes(Path(source).read_bytes())
            path.chmod(0o600)
            return original_link(source, destination, **kwargs)
        with patch.object(release.os, 'link', side_effect=competitor):
            receipt = release.prepare_backup(self.plan, self.policy, self.receipts,
                                             runtime_check=lambda p, c: None)
        self.assertEqual(receipt['backup_sha256'], release.digest(path.read_bytes()))
        self.assertEqual(release.load_backup(self.plan, self.receipts)[
            'plan_sha256'], self.plan['plan_sha256'])
        self.assertFalse(list(self.receipts.glob('.mad4b-code-release-*')))

    def test_backup_exclusive_publish_never_overwrites_concurrent_evidence(self):
        from unittest.mock import patch
        path = release.backup_path(self.receipts, self.plan)
        original_link = release.os.link
        def competitor(source, destination, **kwargs):
            path.write_bytes(b'concurrent backup evidence')
            path.chmod(0o600)
            return original_link(source, destination, **kwargs)
        with patch.object(release.os, 'link', side_effect=competitor):
            with self.assertRaisesRegex(release.Denied,
                                        'PREPARED_BACKUP_MISMATCH'):
                release.prepare_backup(self.plan, self.policy, self.receipts,
                                       runtime_check=lambda p, c: None)
        self.assertEqual(path.read_bytes(), b'concurrent backup evidence')
        self.assertFalse(list(self.receipts.glob('.mad4b-code-release-*')))

    def test_backup_reader_rejects_permission_change_during_read(self):
        from unittest.mock import patch
        release.prepare_backup(self.plan, self.policy, self.receipts,
                               runtime_check=lambda p, c: None)
        path = release.backup_path(self.receipts, self.plan)
        original = os.fdopen
        class PermissionChangingReader:
            def __init__(self, source):
                self.source = source
                self.changed = False
            def __enter__(self):
                self.source.__enter__()
                return self
            def __exit__(self, *args):
                return self.source.__exit__(*args)
            def read(self, count):
                data = self.source.read(count)
                if not self.changed:
                    self.changed = True
                    path.chmod(0o644)
                return data
        def fdopen(fd, mode, *args, **kwargs):
            source = original(fd, mode, *args, **kwargs)
            return PermissionChangingReader(source) if mode == 'rb' else source
        with patch.object(release.os, 'fdopen', side_effect=fdopen):
            with self.assertRaisesRegex(release.Denied,
                                        'BACKUP_READ_CONCURRENT_DRIFT'):
                release.load_backup(self.plan, self.receipts)

    def test_existing_backup_removed_before_privacy_check_is_denied(self):
        from unittest.mock import patch
        release.prepare_backup(self.plan, self.policy, self.receipts,
                               runtime_check=lambda p, c: None)
        path = release.backup_path(self.receipts, self.plan)
        original = release.assert_private_backup_file
        def remove_before_check(candidate):
            candidate.unlink()
            return original(candidate)
        with patch.object(release, 'assert_private_backup_file',
                          side_effect=remove_before_check):
            with self.assertRaisesRegex(release.Denied,
                                        'BACKUP_READ_CONCURRENT_DRIFT'):
                release.prepare_backup(self.plan, self.policy, self.receipts,
                                       runtime_check=lambda p, c: None)
        self.assertFalse(path.exists())

    def test_existing_backup_rejects_world_readable_permissions(self):
        release.prepare_backup(self.plan, self.policy, self.receipts,
                               runtime_check=lambda p, c: None)
        path = release.backup_path(self.receipts, self.plan)
        path.chmod(0o644)
        with self.assertRaisesRegex(release.Denied, 'BACKUP_FILE_NOT_PRIVATE'):
            release.prepare_backup(self.plan, self.policy, self.receipts,
                                   runtime_check=lambda p, c: None)
        with self.assertRaisesRegex(release.Denied, 'BACKUP_FILE_NOT_PRIVATE'):
            release.load_backup(self.plan, self.receipts)
        self.assertEqual(path.stat().st_mode & 0o777, 0o644)

    def test_exclusive_backup_retry_does_not_delete_orphan_from_crashed_writer(self):
        from unittest.mock import patch
        path = release.backup_path(self.receipts, self.plan)
        pid = os.fork()
        if pid == 0:
            try:
                original = release.os.fsync
                def terminate_before_publish(fd):
                    if os.path.isfile(f'/proc/self/fd/{fd}'):
                        os._exit(76)
                    return original(fd)
                with patch.object(release.os, 'fsync', side_effect=terminate_before_publish):
                    release.prepare_backup(self.plan, self.policy, self.receipts,
                                           runtime_check=lambda p, c: None)
            except BaseException:
                os._exit(77)
            os._exit(78)
        _, status = os.waitpid(pid, 0)
        self.assertTrue(os.WIFEXITED(status))
        self.assertEqual(os.WEXITSTATUS(status), 76)
        self.assertFalse(path.exists())
        orphans = list(self.receipts.glob('.mad4b-code-release-*'))
        self.assertEqual(len(orphans), 1)
        orphan = orphans[0]
        self.assertTrue(orphan.is_file())
        receipt = release.prepare_backup(self.plan, self.policy, self.receipts,
                                         runtime_check=lambda p, c: None)
        self.assertEqual(receipt['backup_sha256'], release.digest(path.read_bytes()))
        self.assertTrue(orphan.exists())  # Do not erase unknown crash evidence.
        self.assertEqual(release.load_backup(self.plan, self.receipts)[
            'plan_sha256'], self.plan['plan_sha256'])

    def test_exclusive_backup_survives_process_exit_after_publication(self):
        # A separate interpreter exits without unwinding atomic_write's finally.
        # The published backup must remain usable on the next invocation.
        from unittest.mock import patch
        path = release.backup_path(self.receipts, self.plan)
        original = release.fsync_parent_directory
        marker = self.receipts / 'child-exited-after-publish'
        pid = os.fork()
        if pid == 0:
            try:
                def terminate_on_first_directory_sync(target):
                    if path.exists():
                        marker.write_text('published')
                        os._exit(73)
                    return original(target)
                with patch.object(release, 'fsync_parent_directory',
                                  side_effect=terminate_on_first_directory_sync):
                    release.prepare_backup(self.plan, self.policy, self.receipts,
                                           runtime_check=lambda p, c: None)
            except BaseException:
                os._exit(74)
            os._exit(75)
        _, status = os.waitpid(pid, 0)
        self.assertTrue(os.WIFEXITED(status))
        self.assertEqual(os.WEXITSTATUS(status), 73)
        self.assertEqual(marker.read_text(), 'published')
        self.assertTrue(path.exists())
        orphan_links = list(self.receipts.glob('.mad4b-code-release-*'))
        self.assertEqual(len(orphan_links), 1)
        self.assertTrue(os.path.samefile(orphan_links[0], path))
        self.assertEqual(path.stat().st_nlink, 2)
        receipt = release.prepare_backup(self.plan, self.policy, self.receipts,
                                         runtime_check=lambda p, c: None)
        self.assertEqual(receipt['backup_sha256'], release.digest(path.read_bytes()))
        self.assertTrue(os.path.samefile(orphan_links[0], path))
        self.assertEqual(release.load_backup(self.plan, self.receipts)[
            'plan_sha256'], self.plan['plan_sha256'])

    def test_exclusive_backup_retries_after_file_sync_failure(self):
        from unittest.mock import patch
        path = release.backup_path(self.receipts, self.plan)
        original = release.os.fsync
        interrupted = [False]
        def fail_once(fd):
            if not interrupted[0] and os.path.isfile(f'/proc/self/fd/{fd}'):
                interrupted[0] = True
                raise OSError('simulated backup file sync failure')
            return original(fd)
        with patch.object(release.os, 'fsync', side_effect=fail_once):
            with self.assertRaisesRegex(OSError, 'backup file sync failure'):
                release.prepare_backup(self.plan, self.policy, self.receipts,
                                       runtime_check=lambda p, c: None)
        self.assertTrue(interrupted[0])
        self.assertFalse(path.exists())
        self.assertFalse(list(self.receipts.glob('.mad4b-code-release-*')))
        receipt = release.prepare_backup(self.plan, self.policy, self.receipts,
                                         runtime_check=lambda p, c: None)
        self.assertEqual(receipt['backup_sha256'], release.digest(path.read_bytes()))
        self.assertEqual(release.load_backup(self.plan, self.receipts)[
            'plan_sha256'], self.plan['plan_sha256'])

    def test_streamed_backup_recovers_after_interrupted_first_attempt(self):
        from unittest.mock import patch
        original = release.iter_regular_base64_chunks
        attempts = [0]
        def fail_once(*args, **kwargs):
            attempts[0] += 1
            if attempts[0] == 1:
                yield b'partial'
                raise OSError('simulated backup interruption')
            yield from original(*args, **kwargs)
        with patch.object(release, 'iter_regular_base64_chunks',
                          side_effect=fail_once):
            with self.assertRaisesRegex(OSError, 'simulated backup interruption'):
                release.prepare_backup(self.plan, self.policy, self.receipts,
                                       runtime_check=lambda p, c: None)
            prepared = release.prepare_backup(
                self.plan, self.policy, self.receipts,
                runtime_check=lambda p, c: None)
        backup = release.load_backup(self.plan, self.receipts)
        self.assertEqual(backup['plan_sha256'], self.plan['plan_sha256'])
        self.assertEqual(prepared['backup_sha256'], release.digest(
            release.backup_path(self.receipts, self.plan).read_bytes()))
        self.assertEqual(attempts[0], 2)
        self.assertFalse(list(self.receipts.glob('.mad4b-code-release-*')))

    def test_streamed_backup_write_failure_leaves_no_partial_evidence(self):
        from unittest.mock import patch
        original = release.iter_regular_base64_chunks
        def interrupted(*args, **kwargs):
            yield from ()
            yield b'partial'
            raise OSError('simulated backup source read interruption')
        with patch.object(release, 'iter_regular_base64_chunks',
                          side_effect=interrupted):
            with self.assertRaisesRegex(OSError, 'simulated backup source'):
                release.prepare_backup(self.plan, self.policy, self.receipts,
                                       runtime_check=lambda p, c: None)
        self.assertFalse(release.backup_path(self.receipts, self.plan).exists())
        self.assertFalse(list(self.receipts.glob('.mad4b-code-release-*')))
        self.assertIn('OLD', self.target.read_text())

    def test_prepared_streamed_backup_preserves_canonical_v1_bytes(self):
        prepared = release.prepare_backup(self.plan, self.policy, self.receipts,
                                          runtime_check=lambda p, c: None)
        raw = release.backup_path(self.receipts, self.plan).read_bytes()
        expected = release.canonical({
            'contract': 'mad4b.company-code-release.backup.v1',
            'plan_sha256': self.plan['plan_sha256'],
            'files': [{
                'target': row['target'],
                'sha256': row['expected_before_sha256'],
                'mode': row['expected_before_mode'],
                'bytes_b64': base64.b64encode(
                    (self.site / row['target']).read_bytes()).decode()
                if row['expected_before_sha256'] is not None else None,
            } for row in self.plan['files']],
        }) + b'\n'
        self.assertEqual(raw, expected)
        self.assertEqual(prepared['backup_sha256'], release.digest(expected))
        again = release.prepare_backup(self.plan, self.policy, self.receipts,
                                       runtime_check=lambda p, c: None)
        self.assertEqual(again['backup_sha256'], prepared['backup_sha256'])

    def test_streaming_backup_encoder_handles_short_reads(self):
        from unittest.mock import patch
        target = self.receipts / 'short-read-source'
        payload = b'1234567' * 1000 + b'xy'
        target.write_bytes(payload)
        real_fdopen = os.fdopen
        class ShortReader:
            def __init__(self, source):
                self.source = source
            def __enter__(self):
                self.source.__enter__()
                return self
            def __exit__(self, *args):
                return self.source.__exit__(*args)
            def read(self, count):
                return self.source.read(min(count, 5))
        def fdopen(fd, mode, *args, **kwargs):
            source = real_fdopen(fd, mode, *args, **kwargs)
            return ShortReader(source) if mode == 'rb' else source
        with patch.object(release.os, 'fdopen', side_effect=fdopen):
            encoded = b''.join(release.iter_regular_base64_chunks(
                target, expected_sha256=release.digest(payload),
                max_size=len(payload)))
        self.assertEqual(base64.b64decode(encoded, validate=True), payload)

    def test_streaming_backup_encoder_rejects_permission_drift(self):
        from unittest.mock import patch
        target = self.receipts / 'streaming-source-chmod'
        payload = b'verified source bytes' * 100
        target.write_bytes(payload)
        target.chmod(0o600)
        real_fdopen = os.fdopen
        class ChmodReader:
            def __init__(self, source):
                self.source = source
                self.changed = False
            def __enter__(self):
                self.source.__enter__()
                return self
            def __exit__(self, *args):
                return self.source.__exit__(*args)
            def read(self, count):
                chunk = self.source.read(count)
                if not self.changed:
                    self.changed = True
                    target.chmod(0o640)
                return chunk
        def fdopen(fd, mode, *args, **kwargs):
            source = real_fdopen(fd, mode, *args, **kwargs)
            return ChmodReader(source) if mode == 'rb' else source
        with patch.object(release.os, 'fdopen', side_effect=fdopen):
            with self.assertRaisesRegex(release.Denied, 'PREPARE_PREIMAGE_CHANGED'):
                b''.join(release.iter_regular_base64_chunks(
                    target, expected_sha256=release.digest(payload),
                    max_size=len(payload)))

    def test_streaming_backup_encoder_rejects_source_unlink_during_read(self):
        from unittest.mock import patch
        target = self.receipts / 'streaming-source-unlink'
        payload = b'original source bytes' * 100
        target.write_bytes(payload)
        real_fdopen = os.fdopen
        class UnlinkingReader:
            def __init__(self, source):
                self.source = source
                self.removed = False
            def __enter__(self):
                self.source.__enter__()
                return self
            def __exit__(self, *args):
                return self.source.__exit__(*args)
            def read(self, count):
                chunk = self.source.read(count)
                if not self.removed:
                    self.removed = True
                    target.unlink()
                return chunk
        def fdopen(fd, mode, *args, **kwargs):
            source = real_fdopen(fd, mode, *args, **kwargs)
            return UnlinkingReader(source) if mode == 'rb' else source
        with patch.object(release.os, 'fdopen', side_effect=fdopen):
            with self.assertRaisesRegex(release.Denied, 'PREPARE_PREIMAGE_CHANGED'):
                b''.join(release.iter_regular_base64_chunks(
                    target, expected_sha256=release.digest(payload),
                    max_size=len(payload)))

    def test_streaming_backup_encoder_rejects_atomic_source_replacement(self):
        from unittest.mock import patch
        target = self.receipts / 'streaming-source-swap'
        payload = b'verified preimage' * 100
        target.write_bytes(payload)
        real_fdopen = os.fdopen
        class SwappingReader:
            def __init__(self, source):
                self.source = source
                self.swapped = False
            def __enter__(self):
                self.source.__enter__()
                return self
            def __exit__(self, *args):
                return self.source.__exit__(*args)
            def read(self, count):
                chunk = self.source.read(count)
                if not self.swapped:
                    self.swapped = True
                    replacement = target.with_name(target.name + '-replacement')
                    replacement.write_bytes(payload)
                    os.replace(replacement, target)
                return chunk
        def fdopen(fd, mode, *args, **kwargs):
            source = real_fdopen(fd, mode, *args, **kwargs)
            return SwappingReader(source) if mode == 'rb' else source
        with patch.object(release.os, 'fdopen', side_effect=fdopen):
            with self.assertRaisesRegex(release.Denied, 'PREPARE_PREIMAGE_CHANGED'):
                b''.join(release.iter_regular_base64_chunks(
                    target, expected_sha256=release.digest(payload),
                    max_size=len(payload)))

    def test_streaming_backup_encoder_roundtrip_and_digest_drift(self):
        import base64
        target = self.receipts / 'streaming-preimage'
        payload = b'nonaligned-chunk\0' * 400_001
        target.write_bytes(payload)
        encoded = b''.join(release.iter_regular_base64_chunks(
            target, expected_sha256=release.digest(payload),
            max_size=len(payload)))
        self.assertEqual(base64.b64decode(encoded, validate=True), payload)
        with self.assertRaisesRegex(release.Denied, 'PREPARE_PREIMAGE_CHANGED'):
            list(release.iter_regular_base64_chunks(
                target, expected_sha256=release.digest(b'foreign'),
                max_size=len(payload)))
        with self.assertRaisesRegex(release.Denied, 'BACKUP_CAPACITY_EXCEEDED'):
            list(release.iter_regular_base64_chunks(
                target, expected_sha256=release.digest(payload), max_size=2))

    def test_atomic_restore_rejects_digest_drift_before_replace(self):
        import base64
        target = self.receipts / 'restore-digest-cas'
        target.write_bytes(b'previous verified bytes')
        encoded = base64.b64encode(b'foreign replacement').decode()
        with self.assertRaisesRegex(release.Denied, 'BACKUP_DIGEST_INVALID'):
            release.atomic_write(target, release.iter_backup_base64_chunks(
                encoded, expected_sha256=release.digest(b'expected original')),
                0o600)
        self.assertEqual(target.read_bytes(), b'previous verified bytes')

    def test_atomic_restore_interrupted_stream_preserves_original(self):
        target = self.receipts / 'interrupted-restore-target'
        target.write_bytes(b'original verified content')
        def interrupted_chunks():
            yield b'replacement first chunk'
            raise OSError('simulated interrupted restore stream')
        with self.assertRaisesRegex(OSError, 'simulated interrupted restore stream'):
            release.atomic_write(target, interrupted_chunks(), 0o600)
        self.assertEqual(target.read_bytes(), b'original verified content')
        self.assertEqual(list(self.receipts.glob('.mad4b-code-release-*')), [])

    def test_restore_stream_rejects_oversized_encoded_payload(self):
        from unittest.mock import patch
        with patch.object(release, 'BACKUP_MAX_BYTES', 3):
            with self.assertRaisesRegex(release.Denied, 'BACKUP_CAPACITY_EXCEEDED'):
                list(release.iter_backup_base64_chunks('YWJjZA=='))

    def test_atomic_restore_streams_large_base64_without_full_decode(self):
        import base64
        payload = b'backup-stream\0' * 400_000
        encoded = base64.b64encode(payload).decode()
        target = self.receipts / 'streaming-restored-file'
        release.atomic_write(target, release.iter_backup_base64_chunks(encoded),
                             0o600)
        self.assertEqual(target.read_bytes(), payload)
        self.assertEqual(target.stat().st_mode & 0o777, 0o600)
        target.write_bytes(b'unchanged')
        with self.assertRaisesRegex(release.Denied, 'BACKUP_ENCODING_INVALID'):
            release.atomic_write(target,
                                 release.iter_backup_base64_chunks(encoded[:-1] + '!'),
                                 0o600)
        self.assertEqual(target.read_bytes(), b'unchanged')

    def test_backup_base64_streaming_digest_large_and_corrupt(self):
        payload = b'large backup preimage\0' * 300_000
        encoded = base64.b64encode(payload).decode()
        self.assertEqual(release.digest_backup_base64_stream(
            encoded, max_size=len(payload)), release.digest(payload))
        with self.assertRaisesRegex(release.Denied, 'BACKUP_CAPACITY_EXCEEDED'):
            release.digest_backup_base64_stream(encoded, max_size=len(payload) - 1)
        with self.assertRaisesRegex(release.Denied, 'BACKUP_ENCODING_INVALID'):
            release.digest_backup_base64_stream(encoded[:-1] + '!',
                                                max_size=len(payload))
        with self.assertRaisesRegex(release.Denied, 'BACKUP_ENCODING_INVALID'):
            release.digest_backup_base64_stream(encoded[:-1],
                                                max_size=len(payload))
        with self.assertRaisesRegex(release.Denied, 'BACKUP_CAPACITY_EXCEEDED'):
            release.digest_backup_base64_stream(encoded, max_size=1024)

    def test_backup_reader_rejects_excessive_json_nesting(self):
        path = release.backup_path(self.receipts, self.plan)
        path.write_text('[' * 1500 + '0' + ']' * 1500)
        path.chmod(0o600)
        with self.assertRaisesRegex(release.Denied, 'BACKUP_JSON_INVALID'):
            release.load_backup(self.plan, self.receipts)

    def test_backup_reader_rejects_duplicate_json_keys(self):
        path = release.backup_path(self.receipts, self.plan)
        payload = ('{"contract":"mad4b.company-code-release.backup.v1",'
                   '"contract":"mad4b.company-code-release.backup.v1",'
                   '"plan_sha256":"' + self.plan['plan_sha256'] + '","files":[]}')
        path.write_text(payload)
        path.chmod(0o600)
        with self.assertRaisesRegex(release.Denied, 'BACKUP_JSON_DUPLICATE_KEY'):
            release.load_backup(self.plan, self.receipts)

    def test_backup_reader_rejects_invalid_json_and_nonobject_root(self):
        path = release.backup_path(self.receipts, self.plan)
        for payload in (b'{', b'[]', b'null', b'\xff'):
            with self.subTest(payload=payload):
                path.write_bytes(payload)
                path.chmod(0o600)
                with self.assertRaisesRegex(release.Denied, 'BACKUP_JSON_INVALID'):
                    release.load_backup(self.plan, self.receipts)

    def test_backup_reader_rejects_duplicate_entries_and_invalid_mode(self):
        plan = self.plan
        row = plan['files'][0]
        before = self.target.read_bytes()
        entry = {'target': row['target'], 'sha256': row['expected_before_sha256'],
                 'mode': self.target.stat().st_mode & 0o777,
                 'bytes_b64': base64.b64encode(before).decode()}
        path = release.backup_path(self.receipts, plan)
        backup = {'contract': 'mad4b.company-code-release.backup.v1',
                  'plan_sha256': plan['plan_sha256'], 'files': [entry, dict(entry)]}
        path.write_bytes(release.canonical(backup) + b'\n')
        path.chmod(0o600)
        with self.assertRaisesRegex(release.Denied, 'BACKUP_FILE_SET_MISMATCH'):
            release.load_backup(plan, self.receipts)
        backup['files'] = [dict(entry, mode=-1)]
        path.write_bytes(release.canonical(backup) + b'\n')
        path.chmod(0o600)
        with self.assertRaisesRegex(release.Denied, 'BACKUP_MODE_INVALID'):
            release.load_backup(plan, self.receipts)
        backup['files'] = [dict(entry, mode=0o777)]
        path.write_bytes(release.canonical(backup) + b'\n')
        path.chmod(0o600)
        with self.assertRaisesRegex(release.Denied, 'BACKUP_MODE_DRIFT'):
            release.load_backup(plan, self.receipts)
        backup['files'] = [dict(entry, bytes_b64='invalid!')]
        path.write_bytes(release.canonical(backup) + b'\n')
        path.chmod(0o600)
        with self.assertRaisesRegex(release.Denied, 'BACKUP_ENCODING_INVALID'):
            release.load_backup(plan, self.receipts)

    def test_backup_capacity_rejected_before_receipt_or_target_mutation(self):
        from unittest.mock import patch
        with patch.object(release, 'BACKUP_MAX_BYTES', 1024):
            with self.assertRaisesRegex(release.Denied, 'BACKUP_CAPACITY_EXCEEDED'):
                self.authorized_apply()
        self.assertIn('OLD', self.target.read_text())
        self.assertFalse(list(self.receipts.glob('*.backup.json')))
        self.assertFalse(list(self.receipts.glob('*.intent.json')))

    def test_serialized_backup_size_is_authoritative_even_if_estimate_is_low(self):
        from unittest.mock import patch
        with patch.object(release, 'preflight_backup_capacity', return_value=0), \
             patch.object(release, 'BACKUP_MAX_BYTES', 50):
            with self.assertRaisesRegex(release.Denied, 'BACKUP_CAPACITY_EXCEEDED'):
                self.authorized_apply()
        self.assertIn('OLD', self.target.read_text())
        self.assertFalse(list(self.receipts.glob('*.backup.json')))
        self.assertFalse(list(self.receipts.glob('*.intent.json')))

    def test_preimage_growth_after_preflight_is_bounded(self):
        from unittest.mock import patch
        with patch.object(release, 'preflight_backup_capacity', return_value=0), \
             patch.object(release, 'BACKUP_MAX_BYTES', 1):
            with self.assertRaisesRegex(release.Denied, 'FILE_SIZE_LIMIT'):
                self.authorized_apply()
        self.assertIn('OLD', self.target.read_text())
        self.assertFalse(list(self.receipts.glob('*.backup.json')))

    def test_disk_space_drop_after_preflight_rejected_before_mutation(self):
        from unittest.mock import patch
        from types import SimpleNamespace
        with patch.object(release, 'preflight_backup_capacity', return_value=0), \
             patch('shutil.disk_usage', return_value=SimpleNamespace(free=0)):
            with self.assertRaisesRegex(release.Denied, 'BACKUP_DISK_SPACE_INSUFFICIENT'):
                self.authorized_apply()
        self.assertIn('OLD', self.target.read_text())
        self.assertFalse(list(self.receipts.glob('*.backup.json')))
        self.assertFalse(list(self.receipts.glob('*.intent.json')))

    def test_backup_disk_capacity_rejected_before_mutation(self):
        from unittest.mock import patch
        from types import SimpleNamespace
        with patch('shutil.disk_usage', return_value=SimpleNamespace(free=0)):
            with self.assertRaisesRegex(release.Denied, 'BACKUP_DISK_SPACE_INSUFFICIENT'):
                self.authorized_apply()
        self.assertIn('OLD', self.target.read_text())
        self.assertFalse(list(self.receipts.glob('*.backup.json')))

    def test_preflight_rejects_candidate_before_first_target_write(self):
        def reject(_):
            raise release.Denied('CANDIDATE_PHP_SYNTAX_NOT_PROVEN')
        with self.assertRaisesRegex(release.Denied,
                                    'CANDIDATE_PHP_SYNTAX_NOT_PROVEN'):
            self.authorized_apply(preflight=reject)
        self.assertIn('OLD', self.target.read_text())
        self.assertFalse(list(self.receipts.glob('*.intent.json')))
        self.assertFalse([f for f in self.receipts.glob('*.json')
                          if not f.name.endswith('.backup.json')])

    def test_php_candidate_preflight_uses_exact_git_blob_and_bound_php(self):
        from unittest.mock import patch
        with patch.object(release.subprocess, 'run') as runner:
            runner.return_value = subprocess.CompletedProcess(
                args=[],returncode=0,stdout=b'No syntax errors detected in Standard input code',stderr=b'')
            with patch.object(release, 'git_bytes',
                              return_value=b"<?php echo 'NEW';\n"):
                release.preflight_candidate_php(self.plan)
            kwargs=runner.call_args.kwargs
            self.assertEqual(runner.call_args.args[0],
                ['docker','exec','-i',self.plan['container'],'php','-l'])
            self.assertEqual(kwargs['input'],b"<?php echo 'NEW';\n")
            self.assertFalse(kwargs['check'])
        self.assertIn('OLD',self.target.read_text())

    def test_php_candidate_preflight_rejects_invalid_php(self):
        from unittest.mock import patch
        with patch.object(release.subprocess, 'run') as runner:
            runner.return_value = subprocess.CompletedProcess(
                args=[],returncode=255,stdout=b'Errors parsing Standard input code',stderr=b'parse error')
            with patch.object(release, 'git_bytes',
                              return_value=b"<?php echo 'NEW';\n"):
                with self.assertRaisesRegex(release.Denied,'CANDIDATE_PHP_SYNTAX_NOT_PROVEN'):
                    release.preflight_candidate_php(self.plan)
        self.assertIn('OLD',self.target.read_text())

    def test_jit_cas_stops_external_writer_before_first_file(self):
        from unittest.mock import patch
        original = release.assert_target_preimage
        def external_edit(root, row):
            self.target.write_text('<?php echo "foreign newest";')
            return original(root, row)
        with patch.object(release,'assert_target_preimage',side_effect=external_edit):
            outcome = self.authorized_apply()
        self.assertEqual(outcome['state'],'ABORTED_NO_MUTATION',outcome)
        self.assertIn('TARGET_JIT_PREIMAGE_DRIFT',outcome['failed_reason'])
        self.assertIn('foreign newest',self.target.read_text())
        self.assertFalse(outcome['original_313_receipt'])

    def test_jit_cas_blocks_external_writer_mid_multi_file_release(self):
        second = self.two_file_transaction()
        original_atomic=release.atomic_write
        from unittest.mock import patch
        def write_with_external_edit(path,data,mode=0o644,**kwargs):
            value=original_atomic(path,data,mode,**kwargs)
            if path==self.target:
                second.write_text('<?php echo "foreign second file";')
            return value
        with patch.object(release,'atomic_write',side_effect=write_with_external_edit):
            result=self.authorized_apply()
        self.assertEqual(result['state'],'ROLLBACK_UNVERIFIED',result)
        self.assertIn('TARGET_JIT_PREIMAGE_DRIFT',result['failed_reason'])
        self.assertIn('foreign second file',second.read_text())
        self.assertIn('NEW',self.target.read_text())
        self.assertTrue((self.receipts/(self.grant()['nonce']+'.intent.json')).exists())
        self.assertFalse(result['original_313_receipt'])

    def test_interrupted_apply_has_signed_crash_recovery(self):
        second = self.crash_after_first_written()
        open_intents = release.open_apply_intents(self.plan,self.receipts)
        self.assertEqual(len(open_intents),1)
        self.assertEqual(open_intents[0]['state'],'APPLY_STARTED')
        with self.assertRaisesRegex(release.Denied,'GRANT_ALREADY_USED'):
            self.authorized_apply()
        new_apply=self.signed_grant_with_nonce('apply','fresh_same_plan_signed_nonce_2026')
        with self.assertRaisesRegex(release.Denied,'UNRESOLVED_APPLY_INTENT'):
            self.authorized_apply(grant=new_apply)
        rollback=self.signed_grant_with_nonce('rollback','recovery_rollback_nonce_2026')
        result=release.rollback_release(self.plan,self.policy,rollback,self.receipts,
                                        runtime_check=lambda p,c:None)
        self.assertEqual(result['state'],'RECOVERY_ROLLBACK_VERIFIED',result)
        self.assertEqual(result['recovered_apply_nonce'],self.grant()['nonce'])
        self.assertIn('OLD',self.target.read_text())
        self.assertIn('ORIGINAL SECOND',second.read_text())
        self.assertEqual(release.open_apply_intents(self.plan,self.receipts),[])
        self.assertFalse(result['original_313_receipt'])
        again=self.signed_grant_with_nonce('rollback','second_recovery_nonce_2026')
        with self.assertRaisesRegex(release.Denied,'NO_VERIFIED_APPLY_TO_ROLLBACK'):
            release.rollback_release(self.plan,self.policy,again,self.receipts,
                                     runtime_check=lambda p,c:None)

    def test_signed_recovery_refuses_foreign_concurrent_bytes(self):
        second=self.crash_after_first_written()
        second.write_text('<?php echo "foreign after crash";')
        rollback=self.signed_grant_with_nonce('rollback','recovery_rejects_foreign_2026')
        with self.assertRaisesRegex(release.Denied,'TARGET_CONTENT_DRIFT'):
            release.rollback_release(self.plan,self.policy,rollback,self.receipts,
                                     runtime_check=lambda p,c:None)
        self.assertIn('NEW',self.target.read_text())
        self.assertIn('foreign after crash',second.read_text())
        self.assertEqual(len(release.open_apply_intents(self.plan,self.receipts)),1)

    def test_signed_recovery_refuses_tampered_backup_evidence(self):
        self.crash_after_first_written()
        path=release.backup_path(self.receipts,self.plan)
        path.write_text(path.read_text()+'\n')
        rollback=self.signed_grant_with_nonce('rollback','tamper_backup_check_2026')
        with self.assertRaisesRegex(release.Denied,'APPLY_INTENT_BACKUP_CHANGED'):
            release.rollback_release(self.plan,self.policy,rollback,self.receipts,
                                     runtime_check=lambda p,c:None)
        self.assertIn('NEW',self.target.read_text())

    def crash_during_signed_rollback(self):
        second=self.two_file_transaction()
        result=self.authorized_apply()
        self.assertEqual(result['state'],'APPLIED_VERIFIED',result)
        from unittest.mock import patch
        atomic_original=release.atomic_write
        def crash(path,data,mode=0o644,**kwargs):
            response=atomic_original(path,data,mode,**kwargs)
            if path==second:
                raise KeyboardInterrupt('simulate SIGKILL during rollback')
            return response
        first_rollback=self.signed_grant_with_nonce('rollback',
            'first_rollback_crash_nonce_2026')
        with patch.object(release,'atomic_write',side_effect=crash):
            with self.assertRaisesRegex(KeyboardInterrupt,'simulate SIGKILL'):
                release.rollback_release(self.plan,self.policy,first_rollback,
                    self.receipts,runtime_check=lambda p,c:None)
        self.assertIn('NEW',self.target.read_text())
        self.assertIn('ORIGINAL SECOND',second.read_text())
        return second,first_rollback

    def test_signed_rollback_interruption_is_recoverable_without_old_grant_replay(self):
        second,old_grant=self.crash_during_signed_rollback()
        open_intents=release.open_rollback_intents(self.plan,self.receipts)
        self.assertEqual(len(open_intents),1)
        self.assertEqual(open_intents[0]['state'],'ROLLBACK_STARTED')
        with self.assertRaisesRegex(release.Denied,'GRANT_ALREADY_USED'):
            release.rollback_release(self.plan,self.policy,old_grant,
                self.receipts,runtime_check=lambda p,c:None)
        new_grant=self.signed_grant_with_nonce('rollback',
            'second_signed_rollback_nonce_2026')
        result=release.rollback_release(self.plan,self.policy,new_grant,
            self.receipts,runtime_check=lambda p,c:None)
        self.assertEqual(result['state'],'ROLLBACK_VERIFIED',result)
        self.assertIn(old_grant['nonce'],result['recovered_rollback_nonces'])
        self.assertEqual(release.open_rollback_intents(self.plan,self.receipts),[])
        self.assertIn('OLD',self.target.read_text())
        self.assertIn('ORIGINAL SECOND',second.read_text())
        self.assertFalse(result['original_313_receipt'])

    def test_rollback_crash_recovery_rejects_external_concurrent_code(self):
        second,_=self.crash_during_signed_rollback()
        self.target.write_text('<?php echo "external after crash";')
        grant=self.signed_grant_with_nonce('rollback',
            'rollback_crash_foreign_code_2026')
        with self.assertRaisesRegex(release.Denied,'TARGET_CONTENT_DRIFT'):
            release.rollback_release(self.plan,self.policy,grant,self.receipts,
                runtime_check=lambda p,c:None)
        self.assertIn('external after crash',self.target.read_text())
        self.assertEqual(len(release.open_rollback_intents(self.plan,self.receipts)),1)

    def test_failed_rollback_unverified_is_recoverable_after_external_reconcile(self):
        def fail_with_external_edit(_):
            self.target.write_text('<?php echo "external conflict";')
            raise RuntimeError('validator failure after external edit')
        outcome=self.authorized_apply(validator=fail_with_external_edit)
        self.assertEqual(outcome['state'],'ROLLBACK_UNVERIFIED',outcome)
        self.assertEqual(len(release.open_apply_intents(self.plan,self.receipts)),1)
        # A human reconciles the foreign edit back to exactly the signed
        # postimage. No success is inferred until an independent signed rollback.
        self.target.write_bytes(self.source.read_bytes())
        signed=self.signed_grant_with_nonce('rollback',
            'rollback_unverified_recovery_2026')
        result=release.rollback_release(self.plan,self.policy,signed,self.receipts,
            runtime_check=lambda p,c:None)
        self.assertEqual(result['state'],'RECOVERY_ROLLBACK_VERIFIED',result)
        self.assertIn('OLD',self.target.read_text())
        self.assertFalse(release.open_apply_intents(self.plan,self.receipts))

    def test_workspace_observation_does_not_initialize_lock(self):
        report=release.transaction_workspace_status(self.policy,self.receipts)
        self.assertEqual(report["state"],"LOCK_NOT_INITIALIZED")
        self.assertFalse(list(self.receipts.iterdir()))

    def test_workspace_observation_busy_lock_does_not_guess_active_nonce(self):
        import fcntl
        with (self.receipts/".company-code-release.lock").open("a+") as lock:
            fcntl.flock(lock,fcntl.LOCK_EX)
            report=release.transaction_workspace_status(self.policy,self.receipts)
            self.assertEqual(report["state"],"RELEASE_LOCK_BUSY")
            self.assertEqual(report["residue"],[])
            self.assertFalse(report["authorizing"])

    def test_workspace_observation_classifies_terminal_and_unbound_residue(self):
        self.authorized_apply()
        name=".mad4b-code-release-"+self.grant()["nonce"]+"-abcd1234"
        linked=self.receipts/name
        linked.write_bytes(b"fixture")
        orphan=self.receipts/".mad4b-code-release-unknown_nonce_123456-abcd1234"
        orphan.write_bytes(b"orphan")
        symlink=self.receipts/".mad4b-code-release-unsafe_nonce_123456-abcd1234"
        symlink.symlink_to(self.target)
        before=linked.read_bytes()
        report=release.transaction_workspace_status(self.policy,self.receipts)
        rows={r["name"]:r for r in report["residue"]}
        self.assertEqual(rows[name]["state"],"TERMINAL_RECEIPT_PRESENT_REVIEW")
        self.assertEqual(rows[orphan.name]["state"],"UNBOUND_RESIDUE_REVIEW")
        self.assertEqual(rows[symlink.name]["state"],"UNTRUSTED_RESIDUE_REVIEW")
        self.assertFalse(report["cleanup_authorized"])
        self.assertEqual(linked.read_bytes(),before)

    def test_workspace_observation_interrupted_and_mismatched_terminal(self):
        self.crash_after_first_written()
        nonce=self.grant()["nonce"]
        residue=self.receipts/(".mad4b-code-release-"+nonce+"-abcd1234")
        residue.write_bytes(b"interrupted")
        report=release.transaction_workspace_status(self.policy,self.receipts)
        self.assertEqual(report["residue"][0]["state"],"INTERRUPTED_TRANSACTION_REVIEW")
        intent=json.loads(release.apply_intent_path(self.receipts,nonce).read_text())
        receipt=dict(intent,contract=release.RECEIPT_CONTRACT,state="APPLIED_VERIFIED",site_uuid="foreign-site")
        (self.receipts/(nonce+".json")).write_text(json.dumps(receipt))
        report=release.transaction_workspace_status(self.policy,self.receipts)
        self.assertEqual(report["residue"][0]["state"],"JOURNAL_EVIDENCE_INVALID_REVIEW")
        self.assertTrue(residue.is_file())

    def test_workspace_reuses_exact_recovery_receipt_for_interrupted_apply(self):
        self.crash_after_first_written()
        nonce=self.grant()["nonce"]
        residue=self.receipts/(".mad4b-code-release-"+nonce+"-abcd1234")
        residue.write_bytes(b"interrupted")
        grant=self.signed_grant_with_nonce("rollback","fixture_recovery_workspace")
        outcome=release.rollback_release(self.plan,self.policy,grant,self.receipts,runtime_check=lambda p,c:None)
        self.assertEqual(outcome["state"],"RECOVERY_ROLLBACK_VERIFIED")
        row=release.transaction_workspace_status(self.policy,self.receipts)["residue"][0]
        self.assertEqual(row["state"],"RECOVERED_BY_LATER_RECEIPT_REVIEW")
        self.assertEqual(row["recovery_nonce"],grant["nonce"])
        self.assertFalse(row["cleanup_authorized"])
        self.assertEqual(residue.read_bytes(),b"interrupted")
        backup=release.backup_path(self.receipts,self.plan)
        backup.write_bytes(backup.read_bytes()+b" ")
        row=release.transaction_workspace_status(self.policy,self.receipts)["residue"][0]
        self.assertEqual(row["state"],"JOURNAL_EVIDENCE_INVALID_REVIEW")

    def test_workspace_reuses_recovery_for_interrupted_rollback(self):
        _,previous=self.crash_during_signed_rollback()
        residue=self.receipts/(".mad4b-code-release-"+previous["nonce"]+"-abcd1234")
        residue.write_bytes(b"interrupted rollback")
        grant=self.signed_grant_with_nonce("rollback","fixture_recovery_rollback")
        outcome=release.rollback_release(self.plan,self.policy,grant,self.receipts,runtime_check=lambda p,c:None)
        self.assertEqual(outcome["state"],"ROLLBACK_VERIFIED")
        row=release.transaction_workspace_status(self.policy,self.receipts)["residue"][0]
        self.assertEqual(row["state"],"RECOVERED_BY_LATER_RECEIPT_REVIEW")
        self.assertEqual(row["recovery_nonce"],grant["nonce"])

    def test_recovery_archives_only_exact_known_staging_bytes(self):
        self.crash_after_first_written()
        nonce=self.grant()["nonce"]
        exact=self.receipts/(".mad4b-code-release-"+nonce+"-abcd1234")
        unknown=self.receipts/(".mad4b-code-release-"+nonce+"-abcd1235")
        exact.write_bytes(self.source.read_bytes())
        unknown.write_bytes(b"unknown bytes")
        expected=exact.read_bytes()
        grant=self.signed_grant_with_nonce("rollback","fixture_archive_recovery")
        result=release.rollback_release(self.plan,self.policy,grant,self.receipts,runtime_check=lambda p,c:None)
        self.assertEqual(result["state"],"RECOVERY_ROLLBACK_VERIFIED")
        self.assertFalse(exact.exists())
        self.assertEqual(unknown.read_bytes(),b"unknown bytes")
        archives=list(self.receipts.glob(".workspace-archive-*"))
        self.assertEqual(len(archives),1)
        archive=archives[0]
        self.assertEqual((archive/"staged-bytes").read_bytes(),expected)
        proof=json.loads((archive/"archive-receipt.json").read_text())
        self.assertEqual(proof["state"],"ARCHIVED_VERIFIED")
        self.assertEqual(proof["sha256"],release.digest(expected))
        self.assertEqual(proof["recovery_nonce"],grant["nonce"])
        self.assertFalse(proof["authorizing"])
        self.assertEqual(release.transaction_workspace_status(self.policy,self.receipts)["residue_count"],1)
        self.assertFalse(list(self.site.rglob(".workspace-archive-*")))

    def test_target_writes_use_private_transaction_workspace(self):
        from unittest.mock import patch
        original=release.os.replace
        observed=[]
        def record(src,dst):
            if Path(dst)==self.target:
                observed.append(Path(src))
                self.assertEqual(Path(src).parent,self.receipts)
                self.assertTrue(Path(src).name.startswith(".mad4b-code-release-"+self.grant()["nonce"]+"-"))
                self.assertFalse(list(self.site.rglob(".mad4b-code-release-*")))
            return original(src,dst)
        with patch.object(release.os,"replace",side_effect=record):
            result=self.authorized_apply()
        self.assertEqual(result["state"],"APPLIED_VERIFIED")
        self.assertEqual(len(observed),1)
        self.assertFalse(list(self.receipts.glob(".mad4b-code-release-*")))

    def test_signed_rollback_uses_same_private_workspace(self):
        from unittest.mock import patch
        self.authorized_apply()
        grant=self.signed_grant_with_nonce("rollback","fixture_workspace_rollback")
        original=release.os.replace
        observed=[]
        def record(src,dst):
            if Path(dst)==self.target:
                observed.append(Path(src))
                self.assertEqual(Path(src).parent,self.receipts)
                self.assertTrue(Path(src).name.startswith(".mad4b-code-release-"+grant["nonce"]+"-"))
            return original(src,dst)
        with patch.object(release.os,"replace",side_effect=record):
            result=release.rollback_release(self.plan,self.policy,grant,self.receipts,runtime_check=lambda p,c:None)
        self.assertEqual(result["state"],"ROLLBACK_VERIFIED")
        self.assertEqual(len(observed),1)
        self.assertIn("OLD",self.target.read_text())
        self.assertFalse(list(self.site.rglob(".mad4b-code-release-*")))

    def test_workspace_real_cross_device_rejected(self):
        other=Path("/dev/shm")
        if not other.is_dir() or other.stat().st_dev==self.site.stat().st_dev:
            self.skipTest("independent filesystem unavailable")
        with tempfile.TemporaryDirectory(dir=other) as path:
            with self.assertRaisesRegex(release.Denied,"TRANSACTION_WORKSPACE_DEVICE_MISMATCH"):
                release.transaction_workspace(self.plan,Path(path))
        self.assertIn("OLD",self.target.read_text())

    def test_workspace_rejects_inside_site(self):
        with self.assertRaisesRegex(release.Denied,"TRANSACTION_WORKSPACE_INSIDE_SITE"):
            release.transaction_workspace(self.plan,self.site)

    def test_workspace_requires_same_device_before_apply(self):
        from unittest.mock import patch
        with patch.object(release,"transaction_workspace",side_effect=release.Denied("TRANSACTION_WORKSPACE_DEVICE_MISMATCH")):
            with self.assertRaisesRegex(release.Denied,"TRANSACTION_WORKSPACE_DEVICE_MISMATCH"):
                self.authorized_apply()
        self.assertIn("OLD",self.target.read_text())
        self.assertFalse(list(self.receipts.glob("*.intent.json")))

    def test_durable_atomic_write_syncs_file_and_parent_directory(self):
        from unittest.mock import patch
        target=Path(self.tmp.name)/'durable-test-receipt.json'
        fsyncs=[]
        actual=release.os.fsync
        def tracked(fd):
            fsyncs.append(fd)
            return actual(fd)
        with patch.object(release.os,'fsync',side_effect=tracked):
            release.atomic_write(target,b'{"durable":true}\n',0o600)
        self.assertEqual(target.read_bytes(),b'{"durable":true}\n')
        self.assertGreaterEqual(len(fsyncs),2)

    def test_signed_rollback_uses_jit_cas_and_preserves_foreign_writer(self):
        second,_=self.crash_during_signed_rollback()
        original=release.atomic_write
        from unittest.mock import patch
        def concurrent(path,data,mode=0o644,**kwargs):
            result=original(path,data,mode,**kwargs)
            if path==second:
                self.target.write_text('<?php echo "foreign while restoring";')
            return result
        grant=self.signed_grant_with_nonce('rollback',
            'jit_rollback_guard_nonce_2026')
        with patch.object(release,'atomic_write',side_effect=concurrent):
            with self.assertRaisesRegex(release.Denied,'ROLLBACK_JIT_CONCURRENT_DRIFT'):
                release.rollback_release(self.plan,self.policy,grant,self.receipts,
                    runtime_check=lambda p,c:None)
        self.assertIn('foreign while restoring',self.target.read_text())
        self.assertIn('ORIGINAL SECOND',second.read_text())
        self.assertGreaterEqual(len(release.open_rollback_intents(self.plan,self.receipts)),2)

    def test_apply_intent_cannot_cross_company_identity(self):
        self.crash_after_first_written()
        file=release.apply_intent_path(self.receipts,self.grant()['nonce'])
        item=json.loads(file.read_text())
        item['company']='different-site'
        file.write_text(json.dumps(item))
        with self.assertRaisesRegex(release.Denied,'APPLY_INTENT_IDENTITY_DRIFT'):
            release.open_apply_intents(self.plan,self.receipts)
        self.assertIn('NEW',self.target.read_text())

    def test_apply_and_signed_rollback_preserve_tenant_file_owner_and_mode(self):
        import os, stat
        os.chmod(self.target,0o664)
        self.plan=release.make_plan(self.request,self.policy)
        before=self.target.stat()
        outcome=self.authorized_apply()
        self.assertEqual(outcome['state'],'APPLIED_VERIFIED',outcome)
        after=self.target.stat()
        self.assertEqual((after.st_uid,after.st_gid,stat.S_IMODE(after.st_mode)),
                         (before.st_uid,before.st_gid,0o664))
        signed=self.signed_grant_with_nonce('rollback',
            'tenant_metadata_rollback_2026')
        result=release.rollback_release(self.plan,self.policy,signed,self.receipts,
                                       runtime_check=lambda p,c:None)
        self.assertEqual(result['state'],'ROLLBACK_VERIFIED',result)
        restored=self.target.stat()
        self.assertEqual((restored.st_uid,restored.st_gid,
                          stat.S_IMODE(restored.st_mode)),
                         (before.st_uid,before.st_gid,0o664))
        self.assertIn('OLD',self.target.read_text())

    def test_signed_plan_blocks_tenant_chmod_without_content_change(self):
        import os
        os.chmod(self.target,0o664)
        with self.assertRaisesRegex(release.Denied,'TARGET_METADATA_DRIFT'):
            self.authorized_apply()
        self.assertIn('OLD',self.target.read_text())
        self.assertFalse(list(self.receipts.glob('*.intent.json')))

    def test_jit_cas_blocks_metadata_edit_after_backup(self):
        import os
        from unittest.mock import patch
        actual=release.assert_target_preimage
        def changed(root,row):
            os.chmod(self.target,0o664)
            return actual(root,row)
        with patch.object(release,'assert_target_preimage',side_effect=changed):
            result=self.authorized_apply()
        self.assertEqual(result['state'],'ABORTED_NO_MUTATION',result)
        self.assertIn('TARGET_JIT_METADATA_DRIFT',result['failed_reason'])
        self.assertIn('OLD',self.target.read_text())

    def test_rollback_of_new_file_fsyncs_deletion_directory(self):
        from unittest.mock import patch
        new_file=self.site/'wp-content/mu-plugins/mad4b-new.php'
        request=json.loads(json.dumps(self.request))
        request['files'][0]['target']='wp-content/mu-plugins/mad4b-new.php'
        request['files'][0]['expected_before_sha256']=None
        self.plan=release.make_plan(request,self.policy)
        result=self.authorized_apply()
        self.assertEqual(result['state'],'APPLIED_VERIFIED',result)
        self.assertTrue(new_file.exists())
        original=release.fsync_parent_directory
        seen=[]
        def observed(path):
            seen.append(path)
            return original(path)
        signed=self.signed_grant_with_nonce('rollback','signed_new_file_rollback_2026')
        with patch.object(release,'fsync_parent_directory',side_effect=observed):
            rolled=release.rollback_release(self.plan,self.policy,signed,self.receipts,
                                           runtime_check=lambda p,c:None)
        self.assertEqual(rolled['state'],'ROLLBACK_VERIFIED',rolled)
        self.assertFalse(new_file.exists())
        self.assertIn(new_file,seen)

    def test_other_signed_plan_cannot_overwrite_interrupted_file(self):
        self.crash_after_first_written()
        other_request=json.loads(json.dumps(self.request))
        other_request['files'][0]['expected_before_sha256']=release.digest(
            self.target.read_bytes())
        next_plan=release.make_plan(other_request,self.policy)
        self.assertNotEqual(next_plan['plan_sha256'],self.plan['plan_sha256'])
        self.plan=next_plan
        signed=self.signed_grant_with_nonce('apply','different_plan_nonce_2026')
        with self.assertRaisesRegex(release.Denied,
                                    'OVERLAPPING_UNRESOLVED_RELEASE_TRANSACTION'):
            self.authorized_apply(grant=signed)
        self.assertIn('NEW',self.target.read_text())
        self.assertFalse((self.receipts/(signed['nonce']+'.intent.json')).exists())

    def test_unrelated_signed_plan_can_continue_without_touching_paused_release(self):
        self.crash_after_first_written()
        rel='wp-content/mu-plugins/mad4b-independent.php'
        source=self.repo/'ops/artifacts/independent.php'
        source.write_text('<?php echo "independent";\n')
        self.policy['targets']['demo:staging']['allowed_targets'].append(rel)
        shell('git','-C',str(self.repo),'add','.')
        shell('git','-C',str(self.repo),'-c','user.name=Test',
              '-c','user.email=test@example.invalid','commit','-qm','independent')
        other_request=json.loads(json.dumps(self.request))
        other_request['git_commit']=shell('git','-C',str(self.repo),'rev-parse','HEAD')
        other_request['files']=[{'source':'ops/artifacts/independent.php',
                                 'target':rel,'expected_before_sha256':None}]
        self.plan=release.make_plan(other_request,self.policy)
        signed=self.signed_grant_with_nonce('apply','unrelated_file_nonce_2026')
        outcome=self.authorized_apply(grant=signed)
        self.assertEqual(outcome['state'],'APPLIED_VERIFIED',outcome)
        self.assertEqual((self.site/rel).read_text(),source.read_text())
        self.assertIn('NEW',self.target.read_text())

    def test_other_plan_blocks_while_rollback_is_interrupted(self):
        self.crash_during_signed_rollback()
        changed=json.loads(json.dumps(self.request))
        changed['files'][0]['expected_before_sha256']=release.digest(self.target.read_bytes())
        self.plan=release.make_plan(changed,self.policy)
        signed=self.signed_grant_with_nonce('apply','other_during_rollback_2026')
        with self.assertRaisesRegex(release.Denied,
                                    'OVERLAPPING_UNRESOLVED_RELEASE_TRANSACTION'):
            self.authorized_apply(grant=signed)

    def test_site_uuid_blocks_overlapping_plan_under_different_environment_label(self):
        self.crash_after_first_written()
        self.policy['targets']['demo:qa'] = dict(
            self.policy['targets']['demo:staging'])
        next_req=json.loads(json.dumps(self.request))
        next_req['environment']='qa'
        next_req['files'][0]['expected_before_sha256']=release.digest(
            self.target.read_bytes())
        other=release.make_plan(next_req,self.policy)
        self.assertNotEqual(other['environment'],self.plan['environment'])
        self.assertEqual(other['site_uuid'],self.plan['site_uuid'])
        self.plan=other
        grant=self.signed_grant_with_nonce('apply','same_site_qa_alias_nonce_2026')
        grant['environment']='qa'
        grant['signature']=base64.b64encode(
            self.private.sign(release.grant_message(grant))).decode()
        with self.assertRaisesRegex(release.Denied,
                                    'OVERLAPPING_UNRESOLVED_RELEASE_TRANSACTION'):
            self.authorized_apply(grant=grant)
        self.assertIn('NEW',self.target.read_text())

    def test_closed_previous_plan_does_not_block_follow_up(self):
        original_plan=self.plan
        outcome=self.authorized_apply()
        self.assertEqual(outcome['state'],'APPLIED_VERIFIED',outcome)
        request=json.loads(json.dumps(self.request))
        request['files'][0]['expected_before_sha256']=release.digest(self.target.read_bytes())
        self.plan=release.make_plan(request,self.policy)
        self.assertNotEqual(self.plan['plan_sha256'],original_plan['plan_sha256'])
        self.assertFalse(release.overlapping_unresolved_transactions(
            self.plan,self.receipts))
        signed=self.signed_grant_with_nonce('apply','fresh_after_success_2026')
        result=self.authorized_apply(grant=signed)
        self.assertEqual(result['state'],'APPLIED_VERIFIED',result)

    def test_postrename_fsync_failure_must_restore_real_changes(self):
        # The atomic rename has already updated the target when fsync raises.
        # A failed atomic_write() return is NOT evidence of zero mutations.
        from unittest.mock import patch
        original=release.fsync_parent_directory
        triggered=[]
        def fail_after_rename(path):
            if path==self.target and not triggered:
                triggered.append(True)
                raise OSError('disk sync unavailable after atomic rename')
            return original(path)
        with patch.object(release,'fsync_parent_directory',side_effect=fail_after_rename):
            result=self.authorized_apply()
        self.assertEqual(result['state'],'ROLLED_BACK',result)
        self.assertIn('disk sync unavailable',result['failed_reason'])
        self.assertIn('OLD',self.target.read_text())
        self.assertTrue(triggered)

    def test_postrename_fsync_and_rollback_failure_reports_incident(self):
        from unittest.mock import patch
        original=release.fsync_parent_directory
        def fail_after_rename(path):
            if path==self.target:
                raise OSError('storage sync interrupted')
            return original(path)
        with patch.object(release,'fsync_parent_directory',side_effect=fail_after_rename):
            result=self.authorized_apply()
        self.assertEqual(result['state'],'ROLLBACK_UNVERIFIED',result)
        # Bytes can look restored after atomic rename, but directory fsync
        # failed: do not report a verified durable rollback.
        self.assertIn('OLD',self.target.read_text())
        self.assertIn('rollback=',result['failed_reason'])
        self.assertEqual(len(release.open_apply_intents(self.plan,self.receipts)),1)

    def test_cross_plan_recovery_closed_after_signed_restore(self):
        self.crash_after_first_written()
        old_plan=self.plan
        recovery=self.signed_grant_with_nonce('rollback','signed_cross_plan_recovery_2026')
        result=release.rollback_release(self.plan,self.policy,recovery,self.receipts,
                                        runtime_check=lambda p,c:None)
        self.assertEqual(result['state'],'RECOVERY_ROLLBACK_VERIFIED',result)
        request=json.loads(json.dumps(self.request))
        request['files']=request['files'][:1]
        next_plan=release.make_plan(request,self.policy)
        self.assertNotEqual(next_plan['plan_sha256'],old_plan['plan_sha256'])
        self.assertEqual(release.overlapping_unresolved_transactions(
            next_plan,self.receipts),[])
        self.plan=next_plan
        signed=self.signed_grant_with_nonce('apply','apply_after_recovered_plan_2026')
        outcome=self.authorized_apply(grant=signed)
        self.assertEqual(outcome['state'],'APPLIED_VERIFIED',outcome)

    def test_plan_is_non_mutating_and_from_git_commit(self):
        self.assertEqual(self.target.read_text(), "<?php echo 'OLD';\n")
        self.source.write_text("<?php echo 'uncommitted';\n")
        self.assertEqual(self.plan["files"][0]["source_sha256"],
                         release.digest(b"<?php echo 'NEW';\n"))
        self.assertEqual(self.target.read_text(), "<?php echo 'OLD';\n")

    def test_exact_scope_authorized_apply_and_readback(self):
        result = self.authorized_apply()
        self.assertEqual(result["state"], "APPLIED_VERIFIED")
        self.assertEqual(self.target.read_text(), "<?php echo 'NEW';\n")
        self.assertEqual(release.check_sha_readback(self.plan, self.policy)["state"],
                         "READBACK_VERIFIED")
        self.assertTrue(list(self.receipts.glob("*.json")))
        self.assertTrue(result["broker_grant_signature_verified"])
        self.assertFalse(result["broker_receipt_verified"])
        self.assertFalse(result["original_313_receipt"])
        with self.assertRaisesRegex(release.Denied, "GRANT_ALREADY_USED"):
            self.authorized_apply()

    def test_invalid_broker_signature_rejected(self):
        grant = self.grant()
        grant["signature"] = base64.b64encode(b"invalid").decode()
        with self.assertRaisesRegex(release.Denied, "BROKER_SIGNATURE"):
            self.authorized_apply(grant)
        self.assertIn("OLD", self.target.read_text())

    def test_nonce_replay_blocked_in_alternate_private_receipt_directory(self):
        self.authorized_apply()
        alternate = self.repo / "fresh-receipts"
        alternate.mkdir(mode=0o700)
        with self.assertRaisesRegex(release.Denied,
                                    "RECEIPT_DIRECTORY_NOT_PINNED"):
            release.apply_release(
                self.plan, self.policy, self.grant(), alternate,
                runtime_check=lambda p, cfg: None,
                validate_code=lambda p: None
            )
        self.assertEqual(self.target.read_text(), "<?php echo 'NEW';\n")

    def test_missing_receipt_root_policy_denied(self):
        self.policy.pop("receipt_dir")
        with self.assertRaisesRegex(release.Denied,
                                    "RECEIPT_ROOT_NOT_CONFIGURED"):
            self.authorized_apply()
        self.assertEqual(self.target.read_text(), "<?php echo 'OLD';\n")

    def test_broker_action_scope_rejected(self):
        grant = self.grant()
        grant["company"] = "other"
        with self.assertRaisesRegex(release.Denied, "BROKER_GRANT_NOT_BOUND"):
            self.authorized_apply(grant)

    def test_preimage_drift_blocks_write(self):
        self.target.write_text("<?php echo 'someone else changed this';")
        with self.assertRaisesRegex(release.Denied, "TARGET_CONTENT_DRIFT"):
            self.authorized_apply()
        self.assertIn("someone else", self.target.read_text())

    def test_validator_failure_rolls_back_and_records_receipt(self):
        def fail(_):
            raise RuntimeError("syntax failure fixture")
        result = self.authorized_apply(validator=fail)
        self.assertEqual(result["state"], "ROLLED_BACK")
        self.assertEqual(self.target.read_text(), "<?php echo 'OLD';\n")
        self.assertFalse(result["original_313_receipt"])

    def test_unenrolled_target_denied(self):
        request = json.loads(json.dumps(self.request))
        request["files"][0]["target"] = "wp-content/plugins/other/unsafe.php"
        with self.assertRaisesRegex(release.Denied, "TARGET_FILE_NOT_ALLOWED"):
            release.make_plan(request, self.policy)

    def test_symlink_denied(self):
        self.target.unlink()
        self.target.symlink_to(self.source)
        with self.assertRaisesRegex(release.Denied, "SYMLINK_PATH_DENIED"):
            release.make_plan(self.request, self.policy)

    def test_target_uuid_mismatch_denied(self):
        request = json.loads(json.dumps(self.request))
        request["site_uuid"] = "00000000-0000-0000-0000-000000000000"
        with self.assertRaisesRegex(release.Denied, "SITE_UUID_DRIFT"):
            release.make_plan(request, self.policy)

    def test_no_new_file_without_explicit_allowlist(self):
        self.request["files"][0]["target"] = "wp-content/mu-plugins/mad4b-new.php"
        self.request["files"][0]["expected_before_sha256"] = None
        plan = release.make_plan(self.request, self.policy)
        self.assertEqual(plan["changed_count"], 1)
        self.assertFalse((self.site / "wp-content/mu-plugins/mad4b-new.php").exists())

    def capability_portability_fixture(self, relative="src/presentation/modules/374-mad4b-owner-bridge.php"):
        """The example class moved to a plugin; a MU path isn't a permanent owner."""
        plugin = self.site / "wp-content/plugins/mad4b-experience"
        replacement = plugin / relative
        replacement.parent.mkdir(parents=True)
        replacement.write_text("<?php echo 'PLUGIN';\n")
        manifest = plugin / "mad4b-portability.json"
        manifest.write_text(json.dumps({
            "contract": "mad4b.plugin-portability-profile.v1",
            "plugin": "mad4b-experience",
            "company_specific_legacy_mu_replacements": [{
                "legacy_file": "mad4b-approved.php",
                "replacement": relative,
                "reconcile_contract": "mad4b.option-owner-v1",
            }],
        }))
        target = "wp-content/plugins/mad4b-experience/" + relative
        self.policy["targets"]["demo:staging"]["allowed_targets"].append(target)
        return manifest, replacement, target

    def test_legacy_mu_file_is_not_permanently_protected(self):
        manifest, new_file, target = self.capability_portability_fixture()
        # Legitimate legacy maintenance may continue while the canonical
        # module is parked. The record does not infer the active hook owner.
        plan = release.make_plan(self.request, self.policy)
        self.assertEqual(len(plan["owner_reconciliation"]["relations"]), 1)
        entry = plan["owner_reconciliation"]["relations"][0]
        self.assertEqual(entry["selected_role"], "legacy")
        self.assertTrue(entry["replacement_present"])
        self.assertFalse(entry["runtime_owner_inferred"])
        self.assertFalse(entry["retirement_authorized"])
        release.confirm_plan(plan, self.policy, expect_preimage=True)

    def test_replacement_with_existing_legacy_owner_requires_proof(self):
        _, new_file, target = self.capability_portability_fixture()
        request = json.loads(json.dumps(self.request))
        request["files"][0]["target"] = target
        request["files"][0]["expected_before_sha256"] = release.digest(
            new_file.read_bytes())
        with self.assertRaisesRegex(release.Denied,
                                    "OWNER_TRANSITION_RUNTIME_PROOF_REQUIRED"):
            release.make_plan(request, self.policy)
        self.assertIn("OLD", self.target.read_text())

    def test_retired_mu_file_does_not_block_canonical_plugin_update(self):
        _, new_file, target = self.capability_portability_fixture()
        self.target.unlink()  # Retirement is represented, not performed by planner.
        request = json.loads(json.dumps(self.request))
        request["files"][0]["target"] = target
        request["files"][0]["expected_before_sha256"] = release.digest(
            new_file.read_bytes())
        plan = release.make_plan(request, self.policy)
        relation = plan["owner_reconciliation"]["relations"][0]
        self.assertFalse(relation["legacy_present"])
        self.assertTrue(relation["replacement_present"])
        self.assertEqual(relation["selected_role"], "canonical")
        release.confirm_plan(plan, self.policy, expect_preimage=True)
        # A concurrent reintroduction of the old MU owner MUST invalidate
        # the pinned release even when the plugin's own preimage is unchanged.
        self.target.write_text("<?php echo 'unexpected second owner';")
        with self.assertRaisesRegex(release.Denied,
                                    "OWNER_TRANSITION_RUNTIME_PROOF_REQUIRED"):
            release.confirm_plan(plan, self.policy, expect_preimage=True)

    def test_native_modules_layout_preserves_owner_fence(self):
        _, new_file, target = self.capability_portability_fixture("modules/operations/native-owner.php")
        request = json.loads(json.dumps(self.request))
        request["files"][0]["target"] = target
        request["files"][0]["expected_before_sha256"] = release.digest(new_file.read_bytes())
        with self.assertRaisesRegex(release.Denied, "OWNER_TRANSITION_RUNTIME_PROOF_REQUIRED"):
            release.make_plan(request, self.policy)
        self.target.unlink()  # Fixture only: represent prior retirement.
        plan = release.make_plan(request, self.policy)
        self.assertEqual(plan["owner_reconciliation"]["relations"][0]["selected_role"], "canonical")
        self.assertFalse(plan["owner_reconciliation"]["relations"][0]["retirement_authorized"])
        self.target.write_text("<?php // owner returned")
        with self.assertRaisesRegex(release.Denied, "OWNER_TRANSITION_RUNTIME_PROOF_REQUIRED"):
            release.confirm_plan(plan, self.policy, expect_preimage=True)

    def test_commerce_adapter_layout_keeps_original_owner_transition_fence(self):
        _, new_file, target = self.capability_portability_fixture(
            "legacy-mu-tree/shared-product-core/adapters/presentation-transport-context-v1.php")
        request = json.loads(json.dumps(self.request))
        request["files"][0]["target"] = target
        request["files"][0]["expected_before_sha256"] = release.digest(new_file.read_bytes())
        with self.assertRaisesRegex(release.Denied, "OWNER_TRANSITION_RUNTIME_PROOF_REQUIRED"):
            release.make_plan(request, self.policy)
        self.target.unlink()
        plan = release.make_plan(request, self.policy)
        relation = plan["owner_reconciliation"]["relations"][0]
        self.assertEqual(relation["selected_role"], "canonical")
        self.assertFalse(relation["retirement_authorized"])
        release.confirm_plan(plan, self.policy, expect_preimage=True)
        self.target.write_text("<?php // returned owner")
        with self.assertRaisesRegex(release.Denied, "OWNER_TRANSITION_RUNTIME_PROOF_REQUIRED"):
            release.confirm_plan(plan, self.policy, expect_preimage=True)

    def test_native_owner_layout_rejects_non_runtime_subtrees(self):
        manifest, _, _ = self.capability_portability_fixture()
        data = json.loads(manifest.read_text())
        for relative in ["modules/tests/fake.php", "modules/vendor/fake.php",
                         "modules/.hidden/fake.php", "modules//fake.php",
                         "modules/../fake.php", "unrelated/fake.php",
                         "legacy-mu-tree/shared-product-core/pricing/fake.php",
                         "legacy-mu-tree/shared-product-core/adapters/tests/fake.php"]:
            with self.subTest(relative=relative):
                data["company_specific_legacy_mu_replacements"][0]["replacement"] = relative
                manifest.write_text(json.dumps(data))
                with self.assertRaisesRegex(release.Denied, "PATH"):
                    release.make_plan(self.request, self.policy)

    def test_cannot_transfer_both_owners_via_unsigned_file_pair(self):
        _, new_file, target = self.capability_portability_fixture()
        request = json.loads(json.dumps(self.request))
        request["files"].append({
            "source": "ops/artifacts/approved.php", "target": target,
            "expected_before_sha256": release.digest(new_file.read_bytes()),
        })
        with self.assertRaisesRegex(release.Denied,
                                    "DUAL_OWNER_MIGRATION_NOT_CERTIFIED"):
            release.make_plan(request, self.policy)

    def test_portability_manifest_drift_blocks_original_release(self):
        manifest, _, _ = self.capability_portability_fixture()
        plan = release.make_plan(self.request, self.policy)
        record = json.loads(manifest.read_text())
        record["company_specific_legacy_mu_replacements"][0][
            "reconcile_contract"] = "later-owner-revision"
        manifest.write_text(json.dumps(record))
        with self.assertRaisesRegex(release.Denied,
                                    "CAPABILITY_OWNER_STATE_DRIFT"):
            release.confirm_plan(plan, self.policy, expect_preimage=True)

    def test_unrelated_mu_patch_does_not_impose_legacy_file_retention(self):
        self.capability_portability_fixture()
        request = json.loads(json.dumps(self.request))
        request["files"][0]["target"] = "wp-content/mu-plugins/mad4b-new.php"
        request["files"][0]["expected_before_sha256"] = None
        plan = release.make_plan(request, self.policy)
        self.assertEqual(plan["owner_reconciliation"]["relations"], [])
        release.confirm_plan(plan, self.policy, expect_preimage=True)

    def source_portability_fixture(self):
        """An immutable source can declare MU -> plugin migration before Wayfa does."""
        root = self.repo / "wp-content/plugins/mad4b-experience"
        root.mkdir(parents=True, exist_ok=True)
        replacement = "src/presentation/modules/374-mad4b-owner-bridge.php"
        path = root / "mad4b-portability.json"
        path.write_text(json.dumps({
            "contract": "mad4b.plugin-portability-profile.v1",
            "plugin": "mad4b-experience",
            "company_specific_legacy_mu_replacements": [{
                "legacy_file": "mad4b-approved.php",
                "replacement": replacement,
                "reconcile_contract": "mad4b.owner-transition-v1",
            }],
        }))
        shell("git", "-C", str(self.repo), "add", ".")
        shell("git", "-C", str(self.repo), "-c", "user.name=Test",
              "-c", "user.email=test@example.invalid", "commit", "-qm", "profile")
        self.commit = shell("git", "-C", str(self.repo), "rev-parse", "HEAD")
        self.request["git_commit"] = self.commit
        target = "wp-content/plugins/mad4b-experience/" + replacement
        self.policy["targets"]["demo:staging"]["allowed_targets"].append(target)
        return path, target

    def test_git_source_only_migration_blocks_late_target_plugin_copy(self):
        _, target = self.source_portability_fixture()
        self.assertFalse((self.site / "wp-content/plugins/mad4b-experience/mad4b-portability.json").exists())
        request = json.loads(json.dumps(self.request))
        request["files"][0]["target"] = target
        request["files"][0]["expected_before_sha256"] = None
        with self.assertRaisesRegex(release.Denied,
                                    "OWNER_TRANSITION_RUNTIME_PROOF_REQUIRED"):
            release.make_plan(request, self.policy)
        # Source Git is a candidate lineage, never permission to take over
        # an existing MU hook owner on the target tenant.
        self.assertIn("OLD", self.target.read_text())

    def test_source_only_owner_mapping_is_discovered_without_global_mu_block(self):
        _, _ = self.source_portability_fixture()
        plan = release.make_plan(self.request, self.policy)
        migration = plan["owner_reconciliation"]["relations"][0]
        self.assertEqual(migration["selected_role"], "legacy")
        self.assertIsNotNone(migration["source_manifest_sha256"])
        self.assertIsNone(migration["target_manifest_sha256"])
        release.confirm_plan(plan, self.policy, expect_preimage=True)
        # Working-tree edits cannot rewrite the source proof pinned by Git.
        source = self.repo / "wp-content/plugins/mad4b-experience/mad4b-portability.json"
        source.write_text("{bad uncommitted JSON}")
        release.confirm_plan(plan, self.policy, expect_preimage=True)

    def test_divergent_source_and_tenant_successor_is_not_silently_overridden(self):
        self.source_portability_fixture()
        target = self.site / "wp-content/plugins/mad4b-experience"
        target.mkdir(parents=True, exist_ok=True)
        (target / "mad4b-portability.json").write_text(json.dumps({
            "contract": "mad4b.plugin-portability-profile.v1",
            "plugin": "mad4b-experience",
            "company_specific_legacy_mu_replacements": [{
                "legacy_file": "mad4b-approved.php",
                "replacement": "src/presentation/modules/another-owner.php",
                "reconcile_contract": "mad4b.owner-transition-v1",
            }],
        }))
        with self.assertRaisesRegex(release.Denied,
                                    "PORTABILITY_OWNER_MIGRATION_CONFLICT"):
            release.make_plan(self.request, self.policy)

    def test_canonical_plugin_release_readback_after_legacy_retirement(self):
        _, new_file, target = self.capability_portability_fixture()
        self.target.unlink()
        request = json.loads(json.dumps(self.request))
        request["files"][0]["target"] = target
        request["files"][0]["expected_before_sha256"] = release.digest(new_file.read_bytes())
        plan = release.make_plan(request, self.policy)
        self.plan = plan
        result = self.authorized_apply()
        self.assertEqual(result["state"], "APPLIED_VERIFIED")
        self.assertEqual(new_file.read_text(), "<?php echo 'NEW';\n")
        release.confirm_plan(plan, self.policy, expect_preimage=False)
        self.assertFalse(self.target.exists())

    def test_cannot_install_source_only_owner_manifest_over_active_mu(self):
        _, _ = self.source_portability_fixture()
        target = "wp-content/plugins/mad4b-experience/mad4b-portability.json"
        self.policy["targets"]["demo:staging"]["allowed_targets"].append(target)
        request = json.loads(json.dumps(self.request))
        request["files"][0].update(source=target, target=target,
                                   expected_before_sha256=None)
        with self.assertRaisesRegex(release.Denied,
                                    "OWNER_PROFILE_MIGRATION_REQUIRES_PROOF"):
            release.make_plan(request, self.policy)

    def test_portability_manifest_can_install_after_mu_retired(self):
        _, _ = self.source_portability_fixture()
        (self.site / "wp-content/plugins/mad4b-experience").mkdir(parents=True)
        target = "wp-content/plugins/mad4b-experience/mad4b-portability.json"
        self.policy["targets"]["demo:staging"]["allowed_targets"].append(target)
        self.target.unlink()
        request = json.loads(json.dumps(self.request))
        request["files"][0].update(source=target, target=target,
                                   expected_before_sha256=None)
        plan = release.make_plan(request, self.policy)
        self.assertEqual(plan["owner_reconciliation"]["relations"][0][
            "selected_role"], "profile")
        self.assertTrue(plan["owner_reconciliation"]["relations"][0][
            "manifest_target_selected"])
        release.confirm_plan(plan, self.policy, expect_preimage=True)
        self.plan = plan
        result = self.authorized_apply()
        self.assertEqual(result["state"], "APPLIED_VERIFIED", result)
        release.confirm_plan(plan, self.policy, expect_preimage=False)

    def test_existing_dynamic_catalog_stays_functional_with_owner_gate(self):
        # The original registered host Provider has a newer dynamic catalog
        # than the source branch. The feature must preserve that authority
        # contract, not regress to a fixed MU allowlist.
        target = "wp-content/mu-plugins/mad4b-catalog-migration-test.php"
        source = self.repo / target
        source.parent.mkdir(parents=True, exist_ok=True)
        source.write_text("<?php echo 'catalog target';\n")
        catalog = self.repo / "ops/company-code-release-v1/catalog/mad4b-release-components.json"
        catalog.parent.mkdir(parents=True, exist_ok=True)
        catalog.write_text(json.dumps({
            "contract": "mad4b.company-release-components.v1",
            "components": [{"id": "mad4b-catalog-source-test", "files": [target]}],
        }))
        shell("git", "-C", str(self.repo), "add", ".")
        shell("git", "-C", str(self.repo), "-c", "user.name=Test",
              "-c", "user.email=test@example.invalid", "commit", "-qm", "catalog")
        self.commit = shell("git", "-C", str(self.repo), "rev-parse", "HEAD")
        self.policy["targets"]["demo:staging"]["release_catalog"] = (
            "ops/company-code-release-v1/catalog/mad4b-release-components.json")
        request = json.loads(json.dumps(self.request))
        request["git_commit"] = self.commit
        request["files"][0].update(source=target, target=target,
                                   expected_before_sha256=None)
        plan = release.make_plan(request, self.policy)
        self.assertEqual(plan["release_catalog"],
                         self.policy["targets"]["demo:staging"]["release_catalog"])
        self.assertEqual(plan["owner_reconciliation"]["relations"], [])
        release.confirm_plan(plan, self.policy, expect_preimage=True)
        self.plan = plan
        result = self.authorized_apply()
        self.assertEqual(result["state"], "APPLIED_VERIFIED", result)
        self.assertEqual((self.site / target).read_text(), source.read_text())

    def test_retired_legacy_mu_cannot_be_recreated_by_ordinary_release(self):
        self.capability_portability_fixture()
        self.target.unlink()
        request = json.loads(json.dumps(self.request))
        request["files"][0]["expected_before_sha256"] = None
        with self.assertRaisesRegex(release.Denied,
                                    "LEGACY_OWNER_REINTRODUCTION_NOT_CERTIFIED"):
            release.make_plan(request, self.policy)

    def test_plugin_new_install_with_legacy_absent_keeps_cas_readback(self):
        _, canonical, target = self.capability_portability_fixture()
        self.target.unlink()
        canonical.unlink()  # A new owner module has not been installed yet.
        request = json.loads(json.dumps(self.request))
        request["files"][0]["target"] = target
        request["files"][0]["expected_before_sha256"] = None
        plan = release.make_plan(request, self.policy)
        self.assertFalse(plan["owner_reconciliation"]["relations"][0][
            "replacement_present"])
        self.plan = plan
        outcome = self.authorized_apply()
        self.assertEqual(outcome["state"], "APPLIED_VERIFIED", outcome)
        self.assertTrue(canonical.is_file())
        release.confirm_plan(plan, self.policy, expect_preimage=False)

    def test_second_source_successor_cannot_take_tenant_owner(self):
        path, canonical, target = self.capability_portability_fixture()
        root = self.repo / "wp-content/plugins/mad4b-alternate"
        root.mkdir(parents=True,exist_ok=True)
        (root / "mad4b-portability.json").write_text(json.dumps({
            "contract": "mad4b.plugin-portability-profile.v1",
            "plugin": "mad4b-alternate",
            "company_specific_legacy_mu_replacements": [{
                "legacy_file":"mad4b-approved.php",
                "replacement":"src/other-owner.php",
                "reconcile_contract":"mad4b.option-owner-v1",
            }]
        }))
        shell("git", "-C", str(self.repo), "add", ".")
        shell("git", "-C", str(self.repo), "-c", "user.name=Test",
              "-c", "user.email=test@example.invalid", "commit", "-qm", "alternate")
        self.request["git_commit"] = shell("git", "-C", str(self.repo), "rev-parse", "HEAD")
        request = json.loads(json.dumps(self.request))
        request["files"][0]["target"] = target
        request["files"][0]["expected_before_sha256"] = release.digest(canonical.read_bytes())
        with self.assertRaisesRegex(release.Denied,
                                    "PORTABILITY_OWNER_MIGRATION_CONFLICT"):
            release.make_plan(request, self.policy)

    def test_unrelated_portability_feature_label_changes_not_owner_transfer(self):
        profile, canonical, target = self.capability_portability_fixture()
        contents=json.loads(profile.read_text())
        contents["features"]=["new-unrelated-feature"]
        profile.write_text(json.dumps(contents))
        # Do not infer an ownership migration from unrelated feature metadata.
        source_profile = self.repo / "wp-content/plugins/mad4b-experience/mad4b-portability.json"
        source_profile.parent.mkdir(parents=True,exist_ok=True)
        source_profile.write_text(json.dumps({
            "contract":"mad4b.plugin-portability-profile.v1",
            "plugin":"mad4b-experience",
            "features":["a-different-feature"],
            "company_specific_legacy_mu_replacements":contents[
                "company_specific_legacy_mu_replacements"],
        }))
        shell("git", "-C", str(self.repo), "add", ".")
        shell("git", "-C", str(self.repo), "-c", "user.name=Test",
              "-c", "user.email=test@example.invalid", "commit", "-qm", "unrelated")
        self.request["git_commit"] = shell("git", "-C", str(self.repo), "rev-parse", "HEAD")
        self.policy["targets"]["demo:staging"]["allowed_targets"].append(
            "wp-content/plugins/mad4b-experience/mad4b-portability.json")
        request=json.loads(json.dumps(self.request))
        request["files"][0].update(
            source="wp-content/plugins/mad4b-experience/mad4b-portability.json",
            target="wp-content/plugins/mad4b-experience/mad4b-portability.json",
            expected_before_sha256=release.digest(profile.read_bytes()))
        plan = release.make_plan(request, self.policy)
        self.assertEqual(plan["owner_reconciliation"]["relations"][0][
            "selected_role"], "profile")
        self.plan=plan
        result=self.authorized_apply()
        self.assertEqual(result["state"], "APPLIED_VERIFIED", result)

    def test_owner_manifest_behavior_contract_change_needs_independent_proof(self):
        profile,_,_=self.capability_portability_fixture()
        target= "wp-content/plugins/mad4b-experience/mad4b-portability.json"
        self.policy["targets"]["demo:staging"]["allowed_targets"].append(target)
        remote=self.repo / target
        remote.parent.mkdir(parents=True, exist_ok=True)
        data=json.loads(profile.read_text())
        data["company_specific_legacy_mu_replacements"][0][
            "replacement_activation_check"]="must-prove-runtime-reflection"
        remote.write_text(json.dumps(data))
        shell("git", "-C", str(self.repo), "add", ".")
        shell("git", "-C", str(self.repo), "-c", "user.name=Test",
              "-c", "user.email=test@example.invalid", "commit", "-qm", "behavior-change")
        self.request["git_commit"] = shell("git", "-C", str(self.repo), "rev-parse", "HEAD")
        request=json.loads(json.dumps(self.request))
        request["files"][0].update(source=target,target=target,
            expected_before_sha256=release.digest(profile.read_bytes()))
        with self.assertRaisesRegex(release.Denied,
                                    "OWNER_PROFILE_MIGRATION_REQUIRES_PROOF"):
            release.make_plan(request, self.policy)

    def source_literal_include_fixture(self):
        prefix="wp-content/plugins/mad4b-commerce"
        source = prefix + "/modules/compat/shared-core-loader.php"
        dependency = prefix + "/runtime-phases/00-foundation.php"
        old_loader=self.site / source
        old_loader.parent.mkdir(parents=True,exist_ok=True)
        old_loader.write_text("<?php echo 'old loader';\n")
        new_loader=self.repo / source
        new_loader.parent.mkdir(parents=True,exist_ok=True)
        new_loader.write_text("<?php\nrequire __DIR__ . '/../../runtime-phases/00-foundation.php';\n")
        shell("git", "-C", str(self.repo), "add", ".")
        shell("git", "-C", str(self.repo), "-c", "user.name=Test",
              "-c", "user.email=test@example.invalid", "commit", "-qm", "source-load")
        self.request["git_commit"]=shell("git", "-C", str(self.repo), "rev-parse", "HEAD")
        self.policy["targets"]["demo:staging"]["allowed_targets"].extend(
            [source,dependency])
        request=json.loads(json.dumps(self.request))
        request["files"][0].update(source=source,target=source,
            expected_before_sha256=release.digest(old_loader.read_bytes()))
        return request,dependency

    def test_missing_source_phase_dependency_blocked_before_site_write(self):
        request,dep=self.source_literal_include_fixture()
        with self.assertRaisesRegex(release.Denied,"PHP_STATIC_INCLUDE_MISSING"):
            release.make_plan(request,self.policy)
        self.assertIn("old loader",(self.site/request["files"][0]["target"]).read_text())

    def test_existing_source_phase_dependency_hash_pinned_and_rechecked(self):
        request,dep=self.source_literal_include_fixture()
        d=self.site/dep;d.parent.mkdir(parents=True,exist_ok=True);d.write_text("<?php echo 'old module';\n")
        plan=release.make_plan(request,self.policy)
        self.assertEqual(plan["dependency_snapshot"]["dependencies"][0]["path"],dep)
        release.confirm_plan(plan,self.policy,expect_preimage=True)
        d.write_text("<?php echo 'concurrent';\n")
        with self.assertRaisesRegex(release.Denied,"PHP_LITERAL_DEPENDENCY_STATE_DRIFT"):
            release.confirm_plan(plan,self.policy,expect_preimage=True)

    def test_source_phase_dependency_can_ship_in_same_signed_release(self):
        request,dep=self.source_literal_include_fixture()
        source=self.repo/dep;source.parent.mkdir(parents=True,exist_ok=True)
        source.write_text("<?php echo 'native phase';\n")
        shell("git", "-C", str(self.repo), "add", ".")
        shell("git", "-C", str(self.repo), "-c", "user.name=Test",
              "-c", "user.email=test@example.invalid", "commit", "-qm", "phase")
        request["git_commit"]=shell("git", "-C", str(self.repo), "rev-parse", "HEAD")
        (self.site/dep).parent.mkdir(parents=True,exist_ok=True)
        request["files"].append({'source':dep,'target':dep,
                                  'expected_before_sha256':None})
        plan=release.make_plan(request,self.policy)
        self.assertEqual(plan["dependency_snapshot"]["dependencies"],[])
        self.plan=plan
        result=self.authorized_apply()
        self.assertEqual(result["state"],"APPLIED_VERIFIED",result)
        self.assertTrue((self.site/dep).is_file())
        release.confirm_plan(plan,self.policy,expect_preimage=False)

    def test_untrusted_literal_include_cannot_escape_site(self):
        request,dep=self.source_literal_include_fixture()
        code=self.repo/request["files"][0]["source"]
        code.write_text("<?php\nrequire __DIR__ . '/../../../../../../../etc/passwd.php';\n")
        shell("git", "-C", str(self.repo), "add", ".")
        shell("git", "-C", str(self.repo), "-c", "user.name=Test",
              "-c", "user.email=test@example.invalid", "commit", "-qm", "escape")
        request["git_commit"]=shell("git", "-C", str(self.repo), "rev-parse", "HEAD")
        with self.assertRaisesRegex(release.Denied,
                                    "PHP_STATIC_INCLUDE_OUTSIDE_DEPLOY_SCOPE"):
            release.make_plan(request,self.policy)

    def test_concurrent_target_edit_requires_unverified_rollback_incident(self):
        def validator(_):
            self.target.write_text("<?php echo 'concurrent external edit';\n")
            raise RuntimeError("deliberate post-apply validation failure")
        result=self.authorized_apply(validator=validator)
        self.assertEqual(result["state"],"ROLLBACK_UNVERIFIED",result)
        self.assertIn("concurrent external edit",self.target.read_text())
        self.assertTrue(result["broker_grant_signature_verified"])
        self.assertFalse(result["original_313_receipt"])
        receipt=self.receipts / (self.grant()["nonce"]+".json")
        self.assertTrue(receipt.exists(),"do not lose a partial-state failure receipt")
        self.assertEqual(json.loads(receipt.read_text())["state"],"ROLLBACK_UNVERIFIED")
        with self.assertRaisesRegex(release.Denied,"GRANT_ALREADY_USED"):
            self.authorized_apply()

    def test_dependency_drift_during_rollback_reports_unverified_readback(self):
        request,dependency=self.source_literal_include_fixture()
        module=self.site/dependency;module.parent.mkdir(parents=True,exist_ok=True)
        module.write_text("<?php echo 'original';\n")
        self.plan=release.make_plan(request,self.policy)
        def validator(_):
            module.write_text("<?php echo 'externally updated';\n")
            raise RuntimeError("WordPress bootstrap failed")
        result=self.authorized_apply(validator=validator)
        self.assertEqual(result["state"],"ROLLBACK_UNVERIFIED",result)
        self.assertIn("old loader",(self.site/request["files"][0]["target"]).read_text())
        self.assertIn("externally updated",module.read_text())
        self.assertIn("PHP_LITERAL_DEPENDENCY_STATE_DRIFT",result["failed_reason"])

    def native_plugin_catalog_fixture(self, *, feature='trust-support-dynamic',
                                     has_profile=True, eligible=True,
                                     with_capabilities=True):
        plugin="mad4b-experience"
        rel=f'wp-content/plugins/{plugin}/src/presentation/modules/373-native.php'
        css=f'wp-content/plugins/{plugin}/src/presentation/assets/mad4b-card.css'
        manifest=f'wp-content/plugins/{plugin}/mad4b-portability.json'
        for path,content in [(rel,"<?php echo 'source native';\n"),
                             (css,'.mad4b-consult { display:grid; }\n')]:
            artifact=self.repo/path;artifact.parent.mkdir(parents=True,exist_ok=True)
            artifact.write_text(content)
            (self.site/path).parent.mkdir(parents=True,exist_ok=True)
        if has_profile:
            profile={'contract':'mad4b.plugin-portability-profile.v1',
                     'plugin':plugin,'scope':'tenant-portable',
                     'features':['trust-support-dynamic'],
                     'sensitive_central_authority_not_included':eligible,
                     'financial_or_customer_data_automatic_write':False,
                     'company_specific_legacy_mu_replacements':[]}
            artifact=self.repo/manifest
            artifact.parent.mkdir(parents=True,exist_ok=True)
            artifact.write_text(json.dumps(profile))
        catalog=self.repo/'ops/company-code-release-v1/catalog/mad4b-release-components.json'
        catalog.parent.mkdir(parents=True,exist_ok=True)
        component={'id':'mad4b-consultation-card','files':[rel,css]}
        if with_capabilities:component['capabilities']=[feature]
        catalog.write_text(json.dumps({'contract':'mad4b.company-release-components.v1',
                                       'components':[component]}))
        shell("git", "-C", str(self.repo), "add", ".")
        shell("git", "-C", str(self.repo), "-c", "user.name=Test",
              "-c", "user.email=test@example.invalid", "commit", "-qm", "plugin catalog")
        commit=shell('git','-C',str(self.repo),'rev-parse','HEAD')
        self.policy['targets']['demo:staging']['release_catalog']=(
            'ops/company-code-release-v1/catalog/mad4b-release-components.json')
        request=json.loads(json.dumps(self.request))
        request['git_commit']=commit
        request['files']=[{'source':rel,'target':rel,'expected_before_sha256':None},
                          {'source':css,'target':css,'expected_before_sha256':None}]
        return request,rel,css

    def commerce_composition_catalog_fixture(self, plugin='commerce-composition'):
        rel='wp-content/plugins/'+plugin+'/includes/CompanyManagementRest.php'
        profile='wp-content/plugins/'+plugin+'/mad4b-portability.json'
        for path,data in [(rel,"<?php echo 'new onboarding';"),
                          (profile,json.dumps({'contract':'mad4b.plugin-portability-profile.v1',
                           'plugin':plugin,'scope':'tenant-portable','features':['commerce-onboarding'],
                           'release_files':['includes/CompanyManagementRest.php','mad4b-portability.json'],
                           'sensitive_central_authority_not_included':True,
                           'financial_or_customer_data_automatic_write':False,
                           'company_specific_legacy_mu_replacements':[]}))]:
            p=self.repo/path;p.parent.mkdir(parents=True,exist_ok=True);p.write_text(data)
        old=self.site/rel;old.parent.mkdir(parents=True,exist_ok=True);old.write_text("<?php echo 'old onboarding';")
        catalog=self.repo/'ops/company-code-release-v1/catalog/mad4b-release-components.json'
        catalog.parent.mkdir(parents=True,exist_ok=True)
        catalog.write_text(json.dumps({'contract':'mad4b.company-release-components.v1','components':[
            {'id':'mad4b-commerce-composition-onboarding','files':[rel,profile],
             'capabilities':['commerce-onboarding']}]}))
        shell('git','-C',str(self.repo),'add','.')
        shell('git','-C',str(self.repo),'-c','user.name=Test','-c','user.email=test@example.invalid','commit','-qm','native commerce owner')
        entry=self.policy['targets']['demo:staging']
        entry['release_catalog']='ops/company-code-release-v1/catalog/mad4b-release-components.json'
        entry['allowed_targets'].extend([rel,profile])
        request=json.loads(json.dumps(self.request))
        request['git_commit']=shell('git','-C',str(self.repo),'rev-parse','HEAD')
        request['files']=[{'source':rel,'target':rel,'expected_before_sha256':release.digest(old.read_bytes())}]
        return request,rel,profile

    def test_commerce_legacy_slug_exact_owner_catalog_and_host_enrollment(self):
        request,rel,profile=self.commerce_composition_catalog_fixture()
        plan=release.make_plan(request,self.policy)
        self.assertEqual(plan['tenant_plugin_profiles']['profiles'][0]['plugin'],'commerce-composition')
        release.confirm_plan(plan,self.policy,expect_preimage=True)
        self.policy['targets']['demo:staging']['allowed_targets'].remove(rel)
        with self.assertRaisesRegex(release.Denied,'PLAN_TARGET_NO_LONGER_ALLOWED'):
            release.confirm_plan(plan,self.policy,expect_preimage=True)

    def test_commerce_catalog_alone_never_enrolls_host_target(self):
        request,rel,_=self.commerce_composition_catalog_fixture()
        self.policy['targets']['demo:staging']['allowed_targets'].remove(rel)
        with self.assertRaisesRegex(release.Denied,'TARGET_FILE_NOT_ALLOWED'):
            release.make_plan(request,self.policy)

    def test_commerce_host_allowlist_alone_never_replaces_catalog(self):
        request,rel,_=self.commerce_composition_catalog_fixture()
        del self.policy['targets']['demo:staging']['release_catalog']
        with self.assertRaisesRegex(release.Denied,'TARGET_FILE_NOT_ALLOWED'):
            release.make_plan(request,self.policy)

    def test_commerce_legacy_slug_cannot_redirect_static_source(self):
        request,rel,_=self.commerce_composition_catalog_fixture()
        request['files'][0]['source']='ops/artifacts/approved.php'
        with self.assertRaisesRegex(release.Denied,'CATALOG_SOURCE_TARGET_MISMATCH'):
            release.make_plan(request,self.policy)

    def test_commerce_legacy_slug_not_general_plugin_permission(self):
        request,rel,_=self.commerce_composition_catalog_fixture()
        for path in ['wp-content/plugins/commerce-composition/includes/RequestCheckout.php',
                     'wp-content/plugins/other-commerce/includes/CompanyManagementRest.php']:
            self.assertFalse(release.permitted_target(path))
            self.policy['targets']['demo:staging']['allowed_targets'].append(path)
            request['files']=[{'source':path,'target':path,'expected_before_sha256':None}]
            with self.assertRaisesRegex(release.Denied,'TARGET_FILE_NOT_ALLOWED'):
                release.make_plan(request,self.policy)

    def test_commerce_existing_tenant_profile_is_frozen(self):
        request,rel,profile=self.commerce_composition_catalog_fixture()
        p=self.site/profile;p.write_bytes((self.repo/profile).read_bytes())
        plan=release.make_plan(request,self.policy)
        self.assertTrue(plan['tenant_plugin_profiles']['profiles'][0]['profile_present_preimage'])
        obj=json.loads(p.read_text());obj['features'].append('another-feature');p.write_text(json.dumps(obj))
        with self.assertRaisesRegex(release.Denied,'TENANT_PLUGIN_PROFILE_STATE_DRIFT'):
            release.confirm_plan(plan,self.policy,expect_preimage=True)

    def repin_legacy_fixture(self, request):
        shell('git','-C',str(self.repo),'add','.')
        shell('git','-C',str(self.repo),'-c','user.name=Test',
              '-c','user.email=test@example.invalid','commit','-qm','review plugin metadata')
        request['git_commit']=shell('git','-C',str(self.repo),'rev-parse','HEAD')

    def test_generic_legacy_plugin_identity_without_name_special_case(self):
        request,rel,profile=self.commerce_composition_catalog_fixture('booking-experience')
        plan=release.make_plan(request,self.policy)
        self.assertEqual(plan['tenant_plugin_profiles']['profiles'][0]['plugin'],'booking-experience')
        self.assertFalse(release.permitted_target(rel))
        release.confirm_plan(plan,self.policy,expect_preimage=True)
        self.policy['targets']['demo:staging']['allowed_targets'].remove(rel)
        with self.assertRaisesRegex(release.Denied,'PLAN_TARGET_NO_LONGER_ALLOWED'):
            release.confirm_plan(plan,self.policy,expect_preimage=True)

    def test_generic_legacy_profile_must_declare_exact_files(self):
        request,rel,profile=self.commerce_composition_catalog_fixture('booking-experience')
        p=self.repo/profile;obj=json.loads(p.read_text());del obj['release_files'];p.write_text(json.dumps(obj))
        self.repin_legacy_fixture(request)
        with self.assertRaisesRegex(release.Denied,'PORTABLE_PLUGIN_EXACT_FILES_REQUIRED'):
            release.make_plan(request,self.policy)

    def test_generic_legacy_profile_cannot_authorize_undeclared_file(self):
        request,rel,profile=self.commerce_composition_catalog_fixture('booking-experience')
        p=self.repo/profile;obj=json.loads(p.read_text());obj['release_files']=['mad4b-portability.json'];p.write_text(json.dumps(obj))
        self.repin_legacy_fixture(request)
        with self.assertRaisesRegex(release.Denied,'PORTABLE_PLUGIN_FILE_NOT_DECLARED'):
            release.make_plan(request,self.policy)

    def test_generic_legacy_profile_cannot_escape_owner_directory(self):
        request,rel,profile=self.commerce_composition_catalog_fixture('booking-experience')
        p=self.repo/profile;obj=json.loads(p.read_text());obj['release_files'].append('../other/foreign.php');p.write_text(json.dumps(obj))
        self.repin_legacy_fixture(request)
        with self.assertRaisesRegex(release.Denied,'UNSAFE_FILE_PATH'):
            release.make_plan(request,self.policy)

    def test_generic_legacy_identity_must_match_directory(self):
        request,rel,profile=self.commerce_composition_catalog_fixture('booking-experience')
        p=self.repo/profile;obj=json.loads(p.read_text());obj['plugin']='foreign-owner';p.write_text(json.dumps(obj))
        self.repin_legacy_fixture(request)
        with self.assertRaisesRegex(release.Denied,'PORTABLE_PLUGIN_PROFILE_NOT_ELIGIBLE'):
            release.make_plan(request,self.policy)

    def test_generic_legacy_profile_without_catalog_is_not_authority(self):
        request,rel,profile=self.commerce_composition_catalog_fixture('booking-experience')
        del self.policy['targets']['demo:staging']['release_catalog']
        with self.assertRaisesRegex(release.Denied,'TARGET_FILE_NOT_ALLOWED'):
            release.make_plan(request,self.policy)

    def test_generic_legacy_profile_cannot_admit_financial_execution(self):
        request,rel,profile=self.commerce_composition_catalog_fixture('booking-experience')
        p=self.repo/profile;obj=json.loads(p.read_text());obj['financial_or_customer_data_automatic_write']=True;p.write_text(json.dumps(obj))
        self.repin_legacy_fixture(request)
        with self.assertRaisesRegex(release.Denied,'PORTABLE_PLUGIN_PROFILE_NOT_ELIGIBLE'):
            release.make_plan(request,self.policy)

    def test_dynamic_catalog_registered_tenant_portable_plugin_and_assets(self):
        request,mod,css=self.native_plugin_catalog_fixture()
        plan=release.make_plan(request,self.policy)
        self.assertEqual(len(plan['files']),2)
        self.assertEqual(plan['owner_reconciliation']['relations'],[])
        self.plan=plan
        result=self.authorized_apply()
        self.assertEqual(result['state'],'APPLIED_VERIFIED',result)
        self.assertTrue((self.site/mod).is_file())
        self.assertTrue((self.site/css).is_file())
        release.confirm_plan(plan,self.policy,expect_preimage=False)

    def test_dynamic_plugin_catalog_denies_missing_portability_profile(self):
        request,_,_=self.native_plugin_catalog_fixture(has_profile=False)
        with self.assertRaisesRegex(release.Denied,'GIT_SOURCE_MUST_BE_REGULAR_FILE'):
            release.make_plan(request,self.policy)

    def test_dynamic_plugin_catalog_denies_unknown_capability(self):
        request,_,_=self.native_plugin_catalog_fixture(feature='unregistered-feature')
        with self.assertRaisesRegex(release.Denied,'RELEASE_PLUGIN_CAPABILITY_NOT_REGISTERED'):
            release.make_plan(request,self.policy)

    def test_dynamic_plugin_catalog_denies_sensitive_central_authority(self):
        request,_,_=self.native_plugin_catalog_fixture(eligible=False)
        with self.assertRaisesRegex(release.Denied,'PORTABLE_PLUGIN_PROFILE_NOT_ELIGIBLE'):
            release.make_plan(request,self.policy)

    def test_dynamic_plugin_catalog_requires_typed_capability_membership(self):
        request,_,_=self.native_plugin_catalog_fixture(with_capabilities=False)
        with self.assertRaisesRegex(release.Denied,'RELEASE_PLUGIN_CAPABILITY_CONTRACT_REQUIRED'):
            release.make_plan(request,self.policy)

    def test_plugin_catalog_cannot_redirect_source_path(self):
        request,mod,css=self.native_plugin_catalog_fixture()
        request['files'][0]['source']='ops/artifacts/approved.php'
        with self.assertRaisesRegex(release.Denied,'CATALOG_SOURCE_TARGET_MISMATCH'):
            release.make_plan(request,self.policy)

    def test_duplicate_component_membership_not_a_release_privilege(self):
        request,mod,css=self.native_plugin_catalog_fixture()
        catalog=self.repo/'ops/company-code-release-v1/catalog/mad4b-release-components.json'
        obj=json.loads(catalog.read_text())
        obj['components'].append({'id':'mad4b-another-owning-module','files':[mod],
                                  'capabilities':['trust-support-dynamic']})
        catalog.write_text(json.dumps(obj))
        shell('git','-C',str(self.repo),'add','.')
        shell('git','-C',str(self.repo),'-c','user.name=Test',
              '-c','user.email=test@example.invalid','commit','-qm','duplicate module')
        request['git_commit']=shell('git','-C',str(self.repo),'rev-parse','HEAD')
        with self.assertRaisesRegex(release.Denied,'RELEASE_COMPONENT_SCOPE_OR_DUPLICATE_INVALID'):
            release.make_plan(request,self.policy)

    def test_tenant_plugin_profile_change_invalidates_pending_release(self):
        request,mod,css=self.native_plugin_catalog_fixture()
        profile=self.site/'wp-content/plugins/mad4b-experience/mad4b-portability.json'
        profile.parent.mkdir(parents=True,exist_ok=True)
        profile.write_text(json.dumps({
            'contract':'mad4b.plugin-portability-profile.v1',
            'plugin':'mad4b-experience','scope':'tenant-portable',
            'features':['trust-support-dynamic'],'company_field':'Wayfa-owned value'}))
        plan=release.make_plan(request,self.policy)
        self.assertEqual(plan['tenant_plugin_profiles']['profiles'][0]['plugin'],
                         'mad4b-experience')
        release.confirm_plan(plan,self.policy,expect_preimage=True)
        payload=json.loads(profile.read_text());payload['company_field']='newer live value'
        profile.write_text(json.dumps(payload))
        with self.assertRaisesRegex(release.Denied,'TENANT_PLUGIN_PROFILE_STATE_DRIFT'):
            release.confirm_plan(plan,self.policy,expect_preimage=True)

    def test_unregistered_tenant_plugin_profile_identity_fails_closed(self):
        request,mod,css=self.native_plugin_catalog_fixture()
        profile=self.site/'wp-content/plugins/mad4b-experience/mad4b-portability.json'
        profile.write_text(json.dumps({'contract':'mad4b.plugin-portability-profile.v1',
                                       'plugin':'mad4b-foreign','scope':'tenant-portable'}))
        with self.assertRaisesRegex(release.Denied,
                                    'TENANT_PORTABILITY_IDENTITY_MISMATCH|PORTABILITY_PLUGIN_IDENTITY_INVALID'):
            release.make_plan(request,self.policy)

    def test_legacy_tenant_profile_without_features_is_compatible(self):
        request,mod,css=self.native_plugin_catalog_fixture()
        profile=self.site/'wp-content/plugins/mad4b-experience/mad4b-portability.json'
        profile.write_text(json.dumps({'contract':'mad4b.plugin-portability-profile.v1',
                                       'plugin':'mad4b-experience'}))
        plan=release.make_plan(request,self.policy)
        self.assertEqual(plan['tenant_plugin_profiles']['profiles'][0]['features_preimage'],[])
        release.confirm_plan(plan,self.policy,expect_preimage=True)

    def test_dynamic_component_cannot_grant_two_plugins_together(self):
        request,mod,css=self.native_plugin_catalog_fixture()
        other='wp-content/plugins/mad4b-second/src/other.php'
        source=self.repo/other;source.parent.mkdir(parents=True,exist_ok=True)
        source.write_text('<?php echo "second";')
        catalog=self.repo/'ops/company-code-release-v1/catalog/mad4b-release-components.json'
        record=json.loads(catalog.read_text())
        record['components'][0]['files'].append(other)
        catalog.write_text(json.dumps(record))
        shell('git','-C',str(self.repo),'add','.')
        shell('git','-C',str(self.repo),'-c','user.name=Test',
              '-c','user.email=test@example.invalid','commit','-qm','cross owner')
        request['git_commit']=shell('git','-C',str(self.repo),'rev-parse','HEAD')
        with self.assertRaisesRegex(release.Denied,'RELEASE_COMPONENT_CROSSES_PLUGIN_OWNERS'):
            release.make_plan(request,self.policy)

    def test_untrusted_portability_path_is_rejected(self):
        manifest, _, _ = self.capability_portability_fixture()
        record = json.loads(manifest.read_text())
        record["company_specific_legacy_mu_replacements"][0][
            "replacement"] = "src/../../other-plugin/untrusted.php"
        manifest.write_text(json.dumps(record))
        with self.assertRaisesRegex(release.Denied,
                                    "NONCANONICAL_FILE_PATH|UNSAFE_FILE_PATH"):
            release.make_plan(self.request, self.policy)

    def test_production_plan_uses_exact_binding_without_environment_waiver(self):
        # Production is no longer categorically denied, but its site profile,
        # per-file preimage and separate signature remain mandatory.
        self.policy["targets"]["demo:production"] = dict(
            self.policy["targets"]["demo:staging"])
        self.request["environment"] = "production"
        plan = release.make_plan(self.request, self.policy)
        self.assertEqual(plan["environment"], "production")
        release.confirm_plan(plan, self.policy, expect_preimage=True)
        with self.assertRaisesRegex(release.Denied,
                                    "BROKER_GRANT_NOT_BOUND_TO_RELEASE"):
            release.verify_grant(plan, self.policy, self.grant(), "apply")
        production_grant = self.grant()
        production_grant.update(
            environment="production", plan_sha256=plan["plan_sha256"],
        )
        production_grant["signature"] = base64.b64encode(
            self.private.sign(release.grant_message(production_grant))
        ).decode()
        outcome = release.apply_release(
            plan, self.policy, production_grant, self.receipts,
            runtime_check=lambda p,c:None, validate_code=lambda p:None,
            preflight_code=lambda p:None
        )
        self.assertEqual(outcome["state"], "APPLIED_VERIFIED")
        self.assertEqual(self.target.read_text(), "<?php echo 'NEW';\n")
        self.assertFalse(outcome["original_313_receipt"])

    def test_custom_environment_plan_and_signed_exact_scope(self):
        self.policy["targets"]["demo:qa"] = dict(
            self.policy["targets"]["demo:staging"])
        self.request["environment"] = "qa"
        plan = release.make_plan(self.request, self.policy)
        self.assertEqual(plan["environment"], "qa")
        release.confirm_plan(plan, self.policy, expect_preimage=True)
        self.policy["targets"].pop("demo:qa")
        with self.assertRaisesRegex(release.Denied, "TARGET_NOT_ENROLLED"):
            release.confirm_plan(plan, self.policy, expect_preimage=True)

    def test_named_environment_no_longer_sets_authority(self):
        self.request["environment"] = "production"
        with self.assertRaisesRegex(release.Denied, "TARGET_NOT_ENROLLED"):
            release.make_plan(self.request, self.policy)

    def test_signed_grant_cannot_cross_environment(self):
        self.policy["targets"]["demo:production"] = dict(
            self.policy["targets"]["demo:staging"])
        self.request["environment"] = "production"
        prod = release.make_plan(self.request, self.policy)
        signed_staging = self.grant()
        with self.assertRaisesRegex(release.Denied,
                                    "BROKER_GRANT_NOT_BOUND_TO_RELEASE"):
            release.verify_grant(prod, self.policy, signed_staging, "apply")

    def test_shared_release_lock_denies_inode_swap_before_mutation(self):
        from unittest.mock import patch
        lock = self.receipts / ".company-code-release.lock"
        original_flock = release.fcntl.flock
        swapped = []
        def swap_after_lock(fd, operation):
            result = original_flock(fd, operation)
            if not swapped:
                swapped.append(True)
                lock.unlink()
                lock.write_text("replacement")
            return result
        with patch.object(release.fcntl, "flock", side_effect=swap_after_lock):
            with self.assertRaisesRegex(release.Denied, "RELEASE_LOCK_INODE_CHANGED"):
                self.authorized_apply()
        self.assertEqual(self.target.read_text(), "<?php echo 'OLD';\n")

    def test_shared_release_lock_rejects_untrusted_inode(self):
        lock = self.receipts / ".company-code-release.lock"
        lock.write_text("LOCK")
        lock.chmod(0o666)
        with self.assertRaisesRegex(release.Denied, "RELEASE_LOCK_UNTRUSTED"):
            self.authorized_apply()
        lock.chmod(0o600)
        sibling = self.receipts / "hardlink"
        sibling.hardlink_to(lock)
        with self.assertRaisesRegex(release.Denied, "RELEASE_LOCK_UNTRUSTED"):
            self.authorized_apply()
        self.assertEqual(self.target.read_text(), "<?php echo 'OLD';\n")

    def test_signed_apply_and_rollback_reject_symlink_release_lock(self):
        lock = self.receipts / ".company-code-release.lock"
        lock.unlink(missing_ok=True)
        destination = self.receipts / "sentinel"
        destination.write_text("SAFE")
        lock.symlink_to(destination)
        with self.assertRaisesRegex(release.Denied, "SYMLINK_PATH_DENIED"):
            self.authorized_apply()
        with self.assertRaisesRegex(release.Denied, "SYMLINK_PATH_DENIED"):
            release.rollback_release(
                self.plan, self.policy, self.grant("rollback"), self.receipts,
                runtime_check=lambda plan, policy: None)
        self.assertEqual(destination.read_text(), "SAFE")
        self.assertEqual(self.target.read_text(), "<?php echo 'OLD';\n")

    def test_separate_signed_rollback_restores_original(self):
        result = self.authorized_apply()
        self.assertEqual(result["state"], "APPLIED_VERIFIED")
        grant = self.grant("rollback")
        grant["nonce"] = "rollback_nonce_abcdef12345678"
        grant["signature"] = base64.b64encode(
            self.private.sign(release.grant_message(grant))
        ).decode()
        undo = release.rollback_release(
            self.plan, self.policy, grant, self.receipts,
            runtime_check=lambda p, cfg: None
        )
        self.assertEqual(undo["state"], "ROLLBACK_VERIFIED")
        self.assertEqual(self.target.read_text(), "<?php echo 'OLD';\n")
        self.assertEqual(undo["plan_sha256"], self.plan["plan_sha256"])

    def test_rollback_denied_after_policy_target_revocation(self):
        self.authorized_apply()
        self.policy["targets"]["demo:staging"]["allowed_targets"] = []
        grant = self.grant("rollback")
        grant["nonce"] = "rollback_revoked_abcdef1234"
        grant["signature"] = base64.b64encode(
            self.private.sign(release.grant_message(grant))
        ).decode()
        with self.assertRaisesRegex(release.Denied, "INCOMPLETE_TARGET_BINDING|PLAN_TARGET_NO_LONGER_ALLOWED"):
            release.rollback_release(self.plan, self.policy, grant, self.receipts,
                                     runtime_check=lambda p, cfg: None)
        self.assertEqual(self.target.read_text(), "<?php echo 'NEW';\n")

    def test_rollback_denied_if_git_source_hash_drift(self):
        self.authorized_apply()
        source_row = self.plan["files"][0]
        source_row["source_sha256"] = "0" * 64
        grant = self.grant("rollback")
        grant["nonce"] = "rollback_drift_abcdef12345"
        grant["signature"] = base64.b64encode(
            self.private.sign(release.grant_message(grant))
        ).decode()
        with self.assertRaisesRegex(release.Denied, "PLAN_TAMPERED"):
            release.rollback_release(self.plan, self.policy, grant, self.receipts,
                                     runtime_check=lambda p, cfg: None)
        self.assertEqual(self.target.read_text(), "<?php echo 'NEW';\n")

    def test_rollback_without_prior_verified_apply_denied(self):
        grant = self.grant("rollback")
        with self.assertRaisesRegex(release.Denied, "NO_VERIFIED_APPLY"):
            release.rollback_release(
                self.plan, self.policy, grant, self.receipts,
                runtime_check=lambda p, cfg: None
            )

    def test_backup_written_before_target_change(self):
        self.authorized_apply()
        path = release.backup_path(self.receipts, self.plan)
        self.assertTrue(path.exists())
        self.assertEqual(path.stat().st_mode & 0o777, 0o600)
        backup = release.load_backup(self.plan, self.receipts)
        self.assertEqual(backup["files"][0]["sha256"],
                         self.plan["files"][0]["expected_before_sha256"])

    def test_rollback_rejects_concurrent_edit(self):
        self.authorized_apply()
        self.target.write_text("<?php echo 'THIRD PARTY';\\n")
        grant = self.grant("rollback")
        grant["nonce"] = "rollback_nonce_abcdef12345678"
        grant["signature"] = base64.b64encode(
            self.private.sign(release.grant_message(grant))
        ).decode()
        with self.assertRaisesRegex(release.Denied, "TARGET_CONTENT_DRIFT"):
            release.rollback_release(self.plan, self.policy, grant, self.receipts,
                                     runtime_check=lambda p, cfg: None)
        self.assertIn("THIRD PARTY", self.target.read_text())

    def test_readback_rejects_unapplied_plan(self):
        with self.assertRaisesRegex(release.Denied, "TARGET_CONTENT_DRIFT"):
            release.check_sha_readback(self.plan, self.policy)

    def test_acceptance_checks_are_immutable_named_functions(self):
        self.request["acceptance_checks"] = ["wp_boot", "copy_coverage_readiness"]
        plan = release.make_plan(self.request, self.policy)
        self.assertEqual(plan["acceptance_checks"],
                         ["wp_boot", "copy_coverage_readiness"])
        release.confirm_plan(plan, self.policy, expect_preimage=True)
        plan["acceptance_checks"] = ["wp_boot"]
        with self.assertRaisesRegex(release.Denied, "PLAN_TAMPERED"):
            release.confirm_plan(plan, self.policy, expect_preimage=True)

    def test_unknown_or_injected_acceptance_check_denied(self):
        for value in ([ "wp_boot", "shell:rm -rf /" ],
                      [ "wp_boot", "wp_boot" ],
                      [ "copy_coverage_readiness" ],
                      [ "wp_boot", { "php": "exit(0);" } ]):
            with self.subTest(value=value):
                self.request["acceptance_checks"] = value
                with self.assertRaisesRegex(release.Denied,
                                            "UNREGISTERED_ACCEPTANCE_CHECK"):
                    release.make_plan(self.request, self.policy)

    def test_copy_coverage_runtime_acceptance_uses_fixed_wp_evaluation(self):
        self.plan["acceptance_checks"] = ["wp_boot", "copy_coverage_readiness"]
        calls = []
        original = release.run
        def fake(command, timeout=20):
            calls.append(command)
            if command[-2:] == ["php", "-l"]:
                return b"No syntax errors detected"
            if "php" in command and "-l" in command:
                return b"No syntax errors detected"
            if "MAD4B_CODE_RELEASE_COPY_READINESS_PASS" in command[-1]:
                return b"MAD4B_CODE_RELEASE_COPY_READINESS_PASS"
            return b"MAD4B_CODE_RELEASE_WP_BOOT_OK"
        try:
            release.run = fake
            release.php_lint(self.plan)
            self.assertEqual(len(calls), 3)
            self.assertIn("mad4b_copy_coverage_readiness_advisories", calls[-1][-1])
            self.assertNotIn("shell:", " ".join(" ".join(item) for item in calls))
        finally:
            release.run = original

    def test_copy_coverage_acceptance_ignores_unrelated_incomplete_scan(self):
        plan = dict(self.plan)
        plan["acceptance_checks"] = ["wp_boot", "copy_coverage_readiness"]
        cmds = []
        before = release.run
        def fake_run(command, timeout=20):
            cmds.append(command)
            if "php" in command and "-l" in command:
                return b"No syntax errors detected"
            if "MAD4B_CODE_RELEASE_COPY_READINESS_PASS" in command[-1]:
                return b"MAD4B_CODE_RELEASE_COPY_READINESS_PASS"
            return b"MAD4B_CODE_RELEASE_WP_BOOT_OK"
        try:
            release.run = fake_run
            release.php_lint(plan)
        finally:
            release.run = before
        script = cmds[-1][-1]
        self.assertIn('mad4b.content-readiness.discovery.v1', script)
        self.assertIn('mad4b-elementor-copy-coverage', script)
        self.assertIn('apply_filters("mad4b/content_readiness/external_issues",'
                      '[],["post_types"=>["elementor_library"]])', script)
        self.assertNotIn('apply_filters("mad4b/content_readiness/external_issues",[])',
                         script)
        self.assertNotIn('$r["complete"]', script)
        self.assertNotIn("exit(3);'\n            'echo", script)

    def test_copy_coverage_acceptance_failure_blocks_release(self):
        self.plan["acceptance_checks"] = ["wp_boot", "copy_coverage_readiness"]
        original = release.run
        def fake(command, timeout=20):
            if "php" in command and "-l" in command:
                return b"No syntax errors detected"
            if "MAD4B_CODE_RELEASE_COPY_READINESS_PASS" in command[-1]:
                return b""
            return b"MAD4B_CODE_RELEASE_WP_BOOT_OK"
        try:
            release.run = fake
            with self.assertRaisesRegex(release.Denied,
                                        "COPY_COVERAGE_RUNTIME_ACCEPTANCE_NOT_PROVEN"):
                release.php_lint(self.plan)
        finally:
            release.run = original

    def test_malicious_paths_denied(self):
        for value in ("../wp-config.php", "/etc/passwd", "foo//bar.php",
                      "foo\\bar.php", "wp-content/mu-plugins/x.php/../y.php"):
            with self.subTest(value=value):
                with self.assertRaises(release.Denied):
                    release.exact_relative(value)

    def test_broker_expired_grant_denied(self):
        grant = self.grant()
        grant["expires_at"] = (dt.datetime.now(dt.timezone.utc)
                               - dt.timedelta(seconds=5)).isoformat()
        grant["signature"] = base64.b64encode(
            self.private.sign(release.grant_message(grant))
        ).decode()
        with self.assertRaisesRegex(release.Denied, "BROKER_SIGNATURE_OR_EXPIRY_INVALID"):
            self.authorized_apply(grant)

    def runtime_fixture(self):
        registry = {
            "contract": "mad4b.company-native-target-runtime-bindings.v1",
            "targets": {"demo:staging": {
                "site_uuid": self.request["site_uuid"],
                "canonical_origin": "https://demo.example.invalid",
                "target_container": "legacy-renamed-container",
                "coolify_service_uuid": "example123service",
            }},
        }
        observed = {
            "contract": "mad4b.faore.native-operator-dynamic-target.v1",
            "company_id": "demo", "environment": "staging",
            "site_uuid": self.request["site_uuid"],
            "canonical_origin": "https://demo.example.invalid",
            "target_container": "demo-php",
            "coolify_service_uuid": "example123service",
            "read_only": True, "authorization_created": False,
            "native_execution_performed": False,
        }
        mounts = [{
            "Type": "bind", "RW": True,
            "Destination": "/var/www/html",
            "Source": str(self.site),
        }]
        return registry, observed, mounts

    def test_verified_dynamic_container_rotates_old_registry_alias(self):
        registry, observed, mounts = self.runtime_fixture()
        release.assert_runtime_binding(
            self.plan, self.policy,
            read_registry=lambda: registry,
            read_original_target=lambda c, e: observed,
            read_mounts=lambda name: mounts,
        )
        self.assertEqual(registry["targets"]["demo:staging"]["target_container"],
                         "legacy-renamed-container")

    def test_dynamic_binding_rejects_stale_git_plan_container(self):
        registry, observed, mounts = self.runtime_fixture()
        self.plan["container"] = "outdated-php"
        with self.assertRaisesRegex(release.Denied, "DYNAMIC_CONTAINER_RELEASE_PLAN_DRIFT"):
            release.assert_runtime_binding(
                self.plan, self.policy,
                read_registry=lambda: registry,
                read_original_target=lambda c, e: observed,
                read_mounts=lambda name: mounts,
            )

    def test_dynamic_binding_rejects_unverified_site_identity(self):
        registry, observed, mounts = self.runtime_fixture()
        observed["site_uuid"] = "00000000-0000-0000-0000-000000000000"
        with self.assertRaisesRegex(release.Denied, "ORIGINAL_DYNAMIC_TARGET_IDENTITY_INVALID"):
            release.assert_runtime_binding(
                self.plan, self.policy,
                read_registry=lambda: registry,
                read_original_target=lambda c, e: observed,
                read_mounts=lambda name: mounts,
            )

    def test_dynamic_binding_rejects_foreign_mount(self):
        registry, observed, mounts = self.runtime_fixture()
        mounts[0]["Source"] = str(self.repo)
        with self.assertRaisesRegex(release.Denied, "TARGET_CONTAINER_MOUNT_MISMATCH"):
            release.assert_runtime_binding(
                self.plan, self.policy,
                read_registry=lambda: registry,
                read_original_target=lambda c, e: observed,
                read_mounts=lambda name: mounts,
            )

    def test_dynamic_binding_rejects_coolify_service_drift(self):
        registry, observed, mounts = self.runtime_fixture()
        observed["coolify_service_uuid"] = "foreign123service"
        with self.assertRaisesRegex(release.Denied, "ORIGINAL_COOLIFY_SERVICE_DRIFT"):
            release.assert_runtime_binding(
                self.plan, self.policy,
                read_registry=lambda: registry,
                read_original_target=lambda c, e: observed,
                read_mounts=lambda name: mounts,
            )

    def test_doctor_distinguishes_305_312_from_missing_release_handler(self):
        original = {
            "contract": "mad4b.company-code-release.lifecycle-bridge.v1",
            "company": "demo", "environment": "staging",
            "site_uuid": self.request["site_uuid"],
            "original_305_standing_wpcli_verified": True,
            "original_312_verifier_registered": True,
            "original_313_code_release_handler_registered": False,
            "company_code_release_dispatch_ability_registered": False,
            "blockers": ["ORIGINAL_313_COMPANY_CODE_RELEASE_HANDLER_NOT_REGISTERED"],
        }
        result = release.release_admission_doctor(
            self.plan,self.policy,
            fixed_policy_path=self.repo/"no-installed-policy",
            runtime_check=lambda p,c: None, original_broker_status=original)
        self.assertEqual(result["state"],"HOLD_CODE_RELEASE_OPERATION_ENROLLMENT")
        self.assertTrue(result["original_305_standing_wpcli_verified"])
        self.assertTrue(result["original_312_verifier_registered"])
        self.assertFalse(result["production_execution_authorized"])
        self.assertFalse(result["production_mutated"])

    def test_original_broker_doctor_refuses_other_company_identity(self):
        foreign = {
            "contract": "mad4b.company-code-release.lifecycle-bridge.v1",
            "company": "foreign", "environment": "staging",
            "site_uuid": self.request["site_uuid"],
        }
        with self.assertRaisesRegex(release.Denied,
                                    "ORIGINAL_BROKER_STATUS_SCOPE_INVALID"):
            release.release_admission_doctor(
                self.plan,self.policy,
                fixed_policy_path=self.repo/"no-installed-policy",
                runtime_check=lambda p,c: None,
                original_broker_status=foreign)

    def test_admission_doctor_reports_unregistered_broker_without_grant(self):
        report = release.release_admission_doctor(
            self.plan, self.policy,
            fixed_policy_path=self.repo / "absent-policy.json",
            runtime_check=lambda plan, policy: None
        )
        self.assertTrue(report["git_plan_verified"])
        self.assertTrue(report["original_runtime_binding_verified"])
        self.assertFalse(report["host_policy_installed_and_pinned"])
        self.assertEqual(report["state"], "HOLD_ORIGINAL_BROKER_ENROLLMENT")
        self.assertFalse(report["production_execution_authorized"])
        self.assertFalse(report["production_mutated"])
        self.assertIn("PINNED_HOST_RELEASE_POLICY_NOT_ENROLLED",
                      report["blockers"])

    def test_admission_doctor_separates_native_user_from_broker_authority(self):
        report = release.release_admission_doctor(
            self.plan, self.policy,
            fixed_policy_path=self.repo / "absent-policy.json",
            runtime_check=lambda plan, policy: None
        )
        contexts = report["authority_contexts"]
        native = contexts["native_user_release"]
        broker = contexts["independent_broker_release"]
        self.assertEqual(native["state"], "EXECUTION_PROVIDER_NOT_VERIFIED")
        self.assertFalse(native["broker_enrollment_diagnostic_applicable"])
        self.assertFalse(native["user_session_verified"])
        self.assertFalse(native["operation_authorized"])
        self.assertEqual(broker["state"], report["state"])
        self.assertEqual(broker["blockers"], report["blockers"])
        self.assertFalse(broker["operation_authorized"])
        self.assertFalse(contexts["automatic_route_switch_allowed"])
        self.assertFalse(contexts["authorizing"])
        self.assertFalse(report["production_execution_authorized"])

    def test_direct_preflight_cli_does_not_require_broker_grant(self):
        import io
        from contextlib import redirect_stdout
        from unittest.mock import patch
        args = ["company_code_release.py", "direct-preflight", "--plan", "fixture-plan.json",
                "--receipts", str(self.receipts)]
        with patch("sys.argv", args), patch.object(release, "trusted_config", return_value=self.policy), \
             patch.object(release, "parse_json", return_value=self.plan), \
             patch.object(release.os, "geteuid", return_value=0), \
             patch.object(release, "assert_runtime_binding", return_value=None), \
             patch.object(release, "direct_host_release_preflight", return_value={"state": "PRECHECK_PASS", "operation_authorized": False}) as preflight:
            with redirect_stdout(io.StringIO()) as output:
                self.assertEqual(release.main(), 0)
            self.assertFalse(json.loads(output.getvalue())["operation_authorized"])
            preflight.assert_called_once()
        with patch("sys.argv", args + ["--grant", "grant.json"]), \
             patch.object(release, "trusted_config", return_value=self.policy), \
             patch.object(release, "parse_json", return_value=self.plan), \
             patch.object(release.os, "geteuid", return_value=0):
            with self.assertRaisesRegex(release.Denied, "DIRECT_PREFLIGHT_REJECTS_BROKER_GRANT"):
                release.main()

    def test_direct_host_authority_requires_explicit_policy_scope(self):
        from unittest.mock import patch
        with patch.object(release.os, "geteuid", return_value=0), \
             patch.object(release, "trusted_config", side_effect=lambda path: self.policy):
            with self.assertRaisesRegex(release.Denied, "DIRECT_HOST_AUTHORITY_NOT_ENABLED"):
                release.verify_direct_host_authority(self.plan, self.policy, "apply")
            self.policy["direct_host_release"] = {
                "enabled": True, "targets": {"demo:staging": {
                    "site_uuid": self.plan["site_uuid"],
                    "target_root": self.plan["target_root"],
                    "actions": ["apply"]}}}
            result = release.verify_direct_host_authority(self.plan, self.policy, "apply")
            self.assertEqual(result["state"], "HOST_POLICY_SCOPE_VERIFIED")
            self.assertFalse(result["operation_executed"])
            self.assertFalse(result["broker_grant_signature_verified"])
            with self.assertRaisesRegex(release.Denied, "DIRECT_HOST_SCOPE_MISMATCH"):
                release.verify_direct_host_authority(self.plan, self.policy, "rollback")
            self.policy["direct_host_release"]["targets"]["demo:staging"]["target_root"] = "/different"
            with self.assertRaisesRegex(release.Denied, "DIRECT_HOST_SCOPE_MISMATCH"):
                release.verify_direct_host_authority(self.plan, self.policy, "apply")
        self.assertEqual(self.target.read_text(), "<?php echo 'OLD';\n")

    def test_direct_host_authority_rejects_drift_even_with_explicit_scope(self):
        from unittest.mock import patch
        self.policy["direct_host_release"] = {
            "enabled": True, "targets": {"demo:staging": {
                "site_uuid": self.plan["site_uuid"],
                "target_root": self.plan["target_root"],
                "actions": ["apply"]}}}
        self.target.write_text("<?php echo 'FOREIGN';\n")
        with patch.object(release.os, "geteuid", return_value=0), \
             patch.object(release, "trusted_config", side_effect=lambda path: self.policy):
            with self.assertRaisesRegex(release.Denied, "TARGET_CONTENT_DRIFT"):
                release.verify_direct_host_authority(self.plan, self.policy, "apply")
        self.assertEqual(self.target.read_text(), "<?php echo 'FOREIGN';\n")

    def test_direct_host_authority_rejects_unpinned_policy(self):
        from unittest.mock import patch
        with patch.object(release.os, "geteuid", return_value=0), \
             patch.object(release, "trusted_config", return_value={"different": True}):
            with self.assertRaisesRegex(release.Denied, "DIRECT_HOST_POLICY_NOT_PINNED"):
                release.verify_direct_host_authority(self.plan, self.policy, "apply")

    def test_direct_host_apply_nonce_replay_is_rejected(self):
        from unittest.mock import patch
        self.policy["direct_host_release"] = {
            "enabled": True, "targets": {"demo:staging": {
                "site_uuid": self.plan["site_uuid"],
                "target_root": self.plan["target_root"],
                "actions": ["apply"]}}}
        request = {"contract": "mad4b.company-code-release.direct-request.v1",
                   "action": "apply", "plan_sha256": self.plan["plan_sha256"],
                   "nonce": "directhostreplay123456"}
        with patch.object(release.os, "geteuid", return_value=0), \
             patch.object(release, "trusted_config", side_effect=lambda path: self.policy):
            applied = release.apply_release(
                self.plan, self.policy, request, self.receipts,
                authority_route="direct_host", runtime_check=lambda p, cfg: None,
                preflight_code=lambda p: None, validate_code=lambda p: None)
            self.assertEqual(applied["state"], "APPLIED_VERIFIED")
            with self.assertRaises(release.Denied):
                release.apply_release(
                    self.plan, self.policy, request, self.receipts,
                    authority_route="direct_host", runtime_check=lambda p, cfg: None,
                    preflight_code=lambda p: None, validate_code=lambda p: None)
        self.assertEqual(self.target.read_text(), "<?php echo 'NEW';\n")

    def test_direct_host_interrupted_apply_recovers_with_fresh_rollback(self):
        from unittest.mock import patch
        self.policy["direct_host_release"] = {
            "enabled": True, "targets": {"demo:staging": {
                "site_uuid": self.plan["site_uuid"],
                "target_root": self.plan["target_root"],
                "actions": ["apply", "rollback"]}}}
        request = {"contract": "mad4b.company-code-release.direct-request.v1",
                   "action": "apply", "plan_sha256": self.plan["plan_sha256"],
                   "nonce": "directhostcrash123456"}
        original = release.atomic_write
        def interrupted_write(path, data, mode=0o644, **kwargs):
            result = original(path, data, mode, **kwargs)
            if path == self.target:
                raise KeyboardInterrupt("simulated process interruption")
            return result
        with patch.object(release.os, "geteuid", return_value=0), \
             patch.object(release, "trusted_config", side_effect=lambda path: self.policy):
            with patch.object(release, "atomic_write", side_effect=interrupted_write):
                with self.assertRaisesRegex(KeyboardInterrupt, "simulated process interruption"):
                    release.apply_release(
                        self.plan, self.policy, request, self.receipts,
                        authority_route="direct_host", runtime_check=lambda p, cfg: None,
                        preflight_code=lambda p: None, validate_code=lambda p: None)
            self.assertEqual(self.target.read_text(), "<?php echo 'NEW';\n")
            self.assertEqual(len(release.open_apply_intents(self.plan, self.receipts)), 1)
            with self.assertRaises(release.Denied):
                release.apply_release(
                    self.plan, self.policy, request, self.receipts,
                    authority_route="direct_host", runtime_check=lambda p, cfg: None,
                    preflight_code=lambda p: None, validate_code=lambda p: None)
            recovery = {**request, "action": "rollback", "nonce": "directhostrecovery123456"}
            rolled = release.rollback_release(
                self.plan, self.policy, recovery, self.receipts,
                authority_route="direct_host", runtime_check=lambda p, cfg: None)
            self.assertEqual(rolled["state"], "RECOVERY_ROLLBACK_VERIFIED")
            self.assertEqual(rolled["recovered_apply_nonce"], request["nonce"])
            self.assertFalse(rolled["broker_grant_signature_verified"])
            self.assertEqual(release.open_apply_intents(self.plan, self.receipts), [])
            self.assertEqual(self.target.read_text(), "<?php echo 'OLD';\n")

    def test_direct_host_recovery_rejects_foreign_concurrent_edit(self):
        from unittest.mock import patch
        self.policy["direct_host_release"] = {
            "enabled": True, "targets": {"demo:staging": {
                "site_uuid": self.plan["site_uuid"],
                "target_root": self.plan["target_root"],
                "actions": ["apply", "rollback"]}}}
        request = {"contract": "mad4b.company-code-release.direct-request.v1",
                   "action": "apply", "plan_sha256": self.plan["plan_sha256"],
                   "nonce": "directhostforeign123456"}
        original = release.atomic_write
        def interrupted_write(path, data, mode=0o644, **kwargs):
            result = original(path, data, mode, **kwargs)
            if path == self.target:
                raise KeyboardInterrupt("simulated crash")
            return result
        with patch.object(release.os, "geteuid", return_value=0), \
             patch.object(release, "trusted_config", side_effect=lambda path: self.policy):
            with patch.object(release, "atomic_write", side_effect=interrupted_write):
                with self.assertRaisesRegex(KeyboardInterrupt, "simulated crash"):
                    release.apply_release(
                        self.plan, self.policy, request, self.receipts,
                        authority_route="direct_host", runtime_check=lambda p, cfg: None,
                        preflight_code=lambda p: None, validate_code=lambda p: None)
            self.target.write_text("<?php echo 'FOREIGN';\n")
            recovery = {**request, "action": "rollback", "nonce": "directhostforeignrollback123456"}
            with self.assertRaisesRegex(release.Denied, "TARGET_CONTENT_DRIFT"):
                release.rollback_release(
                    self.plan, self.policy, recovery, self.receipts,
                    authority_route="direct_host", runtime_check=lambda p, cfg: None)
        self.assertEqual(self.target.read_text(), "<?php echo 'FOREIGN';\n")
        self.assertEqual(len(release.open_apply_intents(self.plan, self.receipts)), 1)

    def test_direct_host_rejects_unbound_capability_acceptance(self):
        from unittest.mock import patch
        self.policy["direct_host_release"] = {
            "enabled": True, "targets": {"demo:staging": {
                "site_uuid": self.plan["site_uuid"],
                "target_root": self.plan["target_root"],
                "actions": ["apply"]}}}
        self.plan["capability_acceptance"] = {"checks": ["wp_boot"]}
        request = {"contract": "mad4b.company-code-release.direct-request.v1",
                   "action": "apply", "plan_sha256": self.plan["plan_sha256"],
                   "nonce": "directhostproducer123456"}
        with patch.object(release.os, "geteuid", return_value=0), \
             patch.object(release, "trusted_config", side_effect=lambda path: self.policy):
            with self.assertRaisesRegex(release.Denied,
                                        "PLAN_TAMPERED"):
                release.apply_release(
                    self.plan, self.policy, request, self.receipts,
                    authority_route="direct_host", runtime_check=lambda p, cfg: None,
                    preflight_code=lambda p: None, validate_code=lambda p: None,
                    producer_check=lambda p, cfg: None)
        self.assertEqual(self.target.read_text(), "<?php echo 'OLD';\n")
        self.assertEqual(release.open_apply_intents(self.plan, self.receipts), [])

    def test_direct_host_failed_validation_restores_preimage(self):
        from unittest.mock import patch
        self.policy["direct_host_release"] = {
            "enabled": True, "targets": {"demo:staging": {
                "site_uuid": self.plan["site_uuid"],
                "target_root": self.plan["target_root"],
                "actions": ["apply"]}}}
        request = {"contract": "mad4b.company-code-release.direct-request.v1",
                   "action": "apply", "plan_sha256": self.plan["plan_sha256"],
                   "nonce": "directhostfailure123456"}
        def fail_validation(plan):
            raise release.Denied("TEST_POSTWRITE_VALIDATION_FAILURE")
        with patch.object(release.os, "geteuid", return_value=0), \
             patch.object(release, "trusted_config", side_effect=lambda path: self.policy):
            result = release.apply_release(
                self.plan, self.policy, request, self.receipts,
                authority_route="direct_host", runtime_check=lambda p, cfg: None,
                preflight_code=lambda p: None, validate_code=fail_validation)
        self.assertEqual(result["state"], "ROLLED_BACK")
        self.assertFalse(result["broker_grant_signature_verified"])
        self.assertIn("TEST_POSTWRITE_VALIDATION_FAILURE", result["failed_reason"])
        self.assertEqual(self.target.read_text(), "<?php echo 'OLD';\n")

    def test_direct_host_apply_and_rollback_hermetic_roundtrip(self):
        from unittest.mock import patch
        self.policy["direct_host_release"] = {
            "enabled": True, "targets": {"demo:staging": {
                "site_uuid": self.plan["site_uuid"],
                "target_root": self.plan["target_root"],
                "actions": ["apply", "rollback"]}}}
        request = {"contract": "mad4b.company-code-release.direct-request.v1",
                   "action": "apply", "plan_sha256": self.plan["plan_sha256"],
                   "nonce": "directhostapply123456"}
        with patch.object(release.os, "geteuid", return_value=0), \
             patch.object(release, "trusted_config", side_effect=lambda path: self.policy):
            applied = release.apply_release(
                self.plan, self.policy, request, self.receipts,
                authority_route="direct_host", runtime_check=lambda p, cfg: None,
                preflight_code=lambda p: None, validate_code=lambda p: None)
            self.assertEqual(applied["state"], "APPLIED_VERIFIED")
            self.assertFalse(applied["broker_grant_signature_verified"])
            self.assertEqual(self.target.read_text(), "<?php echo 'NEW';\n")
            recovery = {**request, "action": "rollback", "nonce": "directhostrollback123456"}
            rolled = release.rollback_release(
                self.plan, self.policy, recovery, self.receipts,
                authority_route="direct_host", runtime_check=lambda p, cfg: None)
            self.assertEqual(rolled["state"], "ROLLBACK_VERIFIED")
            self.assertFalse(rolled["broker_grant_signature_verified"])
            self.assertEqual(self.target.read_text(), "<?php echo 'OLD';\n")

    def test_release_authority_routes_are_explicit_and_fail_closed(self):
        from unittest.mock import patch
        request = {"contract": "mad4b.company-code-release.direct-request.v1",
                   "action": "apply", "plan_sha256": self.plan["plan_sha256"],
                   "nonce": "directhostnonce123456"}
        with self.assertRaises(release.Denied):
            release.verify_release_authority(self.plan, self.policy, request, "apply")
        with self.assertRaisesRegex(release.Denied, "RELEASE_AUTHORITY_ROUTE_INVALID"):
            release.verify_release_authority(self.plan, self.policy, request, "apply",
                                             route="automatic")
        with patch.object(release.os, "geteuid", return_value=0), \
             patch.object(release, "trusted_config", side_effect=lambda path: self.policy):
            with self.assertRaisesRegex(release.Denied, "DIRECT_HOST_AUTHORITY_NOT_ENABLED"):
                release.verify_release_authority(self.plan, self.policy, request, "apply",
                                                 route="direct_host")
            self.policy["direct_host_release"] = {
                "enabled": True, "targets": {"demo:staging": {
                    "site_uuid": self.plan["site_uuid"],
                    "target_root": self.plan["target_root"],
                    "actions": ["apply"]}}}
            result = release.verify_release_authority(self.plan, self.policy, request,
                                                      "apply", route="direct_host")
            self.assertEqual(result["route"], "direct_host")
            self.assertFalse(result["broker_grant_signature_verified"])
            with self.assertRaisesRegex(release.Denied, "DIRECT_HOST_REQUEST_INVALID"):
                release.verify_release_authority(self.plan, self.policy,
                    {**request, "plan_sha256": "0" * 64}, "apply", route="direct_host")
        self.assertEqual(self.target.read_text(), "<?php echo 'OLD';\n")

    def test_direct_host_authority_denies_nonroot(self):
        from unittest.mock import patch
        with patch.object(release.os, "geteuid", return_value=1000):
            with self.assertRaisesRegex(release.Denied, "DIRECT_HOST_ROOT_REQUIRED"):
                release.verify_direct_host_authority(self.plan, self.policy, "apply")

    def test_direct_host_preflight_is_read_only_and_non_authorizing(self):
        from unittest.mock import patch
        before = self.target.read_bytes()
        with patch.object(release.os, "geteuid", return_value=0):
            report = release.direct_host_release_preflight(
                self.plan, self.policy, self.receipts,
                runtime_check=lambda plan, policy: None,
                preflight_code=lambda plan: None)
        self.assertEqual(report["state"], "PRECHECK_PASS")
        self.assertFalse(report["operation_authorized"])
        self.assertFalse(report["production_mutated"])
        self.assertGreater(report["backup_estimated_bytes"], 0)
        self.assertFalse(report["independent_acceptance_required"])
        self.assertIn("DIRECT_HOST_EXPLICIT_REQUEST_NOT_PROVIDED", report["execution_blockers"])
        self.assertFalse(report["independent_acceptance_verified"])
        self.assertEqual(before, self.target.read_bytes())

    def test_direct_host_preflight_reports_independent_acceptance_blocker(self):
        from unittest.mock import patch
        with patch.object(release.os, "geteuid", return_value=0), \
             patch.object(release, "confirm_plan", return_value=None):
            self.plan["capability_acceptance"] = {"checks": ["wp_boot"]}
            report = release.direct_host_release_preflight(
                self.plan, self.policy, self.receipts,
                runtime_check=lambda plan, policy: None,
                preflight_code=lambda plan: None,
                producer_check=lambda plan, policy: None)
        self.assertTrue(report["independent_acceptance_required"])
        self.assertIn("INDEPENDENT_CAPABILITY_ACCEPTANCE_NOT_VERIFIED", report["execution_blockers"])
        self.assertFalse(report["operation_authorized"])

    def test_direct_host_preflight_requires_enrolled_capability_provider(self):
        from unittest.mock import patch
        self.plan["capability_acceptance"] = {"checks": ["wp_boot"]}
        with patch.object(release.os, "geteuid", return_value=0), \
             patch.object(release, "confirm_plan", return_value=None):
            with self.assertRaisesRegex(release.Denied, "PRODUCER_NOT_ENROLLED"):
                release.direct_host_release_preflight(
                    self.plan, self.policy, self.receipts,
                    runtime_check=lambda plan, policy: None,
                    preflight_code=lambda plan: None,
                    producer_check=lambda plan, policy: (_ for _ in ()).throw(
                        release.Denied("PRODUCER_NOT_ENROLLED")))
        self.assertEqual(self.target.read_text(), "<?php echo 'OLD';\n")

    def test_direct_host_preflight_denies_invalid_candidate_php(self):
        from unittest.mock import patch
        with patch.object(release.os, "geteuid", return_value=0):
            with self.assertRaisesRegex(release.Denied, "CANDIDATE_PHP_SYNTAX_NOT_PROVEN"):
                release.direct_host_release_preflight(
                    self.plan, self.policy, self.receipts,
                    runtime_check=lambda plan, policy: None,
                    preflight_code=lambda plan: (_ for _ in ()).throw(
                        release.Denied("CANDIDATE_PHP_SYNTAX_NOT_PROVEN")))
        self.assertEqual(self.target.read_text(), "<?php echo 'OLD';\n")

    def test_direct_host_preflight_denies_incompatible_transaction_workspace(self):
        from unittest.mock import patch
        with patch.object(release.os, "geteuid", return_value=0), \
             patch.object(release, "transaction_workspace",
                          side_effect=release.Denied("TRANSACTION_WORKSPACE_DEVICE_MISMATCH")):
            with self.assertRaisesRegex(release.Denied, "TRANSACTION_WORKSPACE_DEVICE_MISMATCH"):
                release.direct_host_release_preflight(
                    self.plan, self.policy, self.receipts,
                    runtime_check=lambda plan, policy: None,
                    preflight_code=lambda plan: None)
        self.assertEqual(self.target.read_text(), "<?php echo 'OLD';\n")

    def test_direct_host_preflight_denies_backup_capacity_failure(self):
        from unittest.mock import patch
        with patch.object(release.os, "geteuid", return_value=0), \
             patch.object(release, "preflight_backup_capacity",
                          side_effect=release.Denied("BACKUP_DISK_SPACE_INSUFFICIENT")):
            with self.assertRaisesRegex(release.Denied, "BACKUP_DISK_SPACE_INSUFFICIENT"):
                release.direct_host_release_preflight(
                    self.plan, self.policy, self.receipts,
                    runtime_check=lambda plan, policy: None,
                preflight_code=lambda plan: None)
        self.assertEqual(self.target.read_text(), "<?php echo 'OLD';\n")

    def test_direct_host_preflight_rejects_symlink_lock(self):
        from unittest.mock import patch
        lock = self.receipts / ".company-code-release.lock"
        lock.unlink(missing_ok=True)
        destination = self.receipts / "untouched-lock-target"
        destination.write_text("SAFE")
        lock.symlink_to(destination)
        with patch.object(release.os, "geteuid", return_value=0):
            with self.assertRaisesRegex(release.Denied, "SYMLINK_PATH_DENIED"):
                release.direct_host_release_preflight(
                    self.plan, self.policy, self.receipts,
                    runtime_check=lambda plan, policy: None,
                    preflight_code=lambda plan: None)
        self.assertEqual(destination.read_text(), "SAFE")

    def test_direct_host_preflight_denies_concurrent_release_lock(self):
        import fcntl
        from unittest.mock import patch
        lock = self.receipts / ".company-code-release.lock"
        with open(lock, "a+") as lockfile:
            fcntl.flock(lockfile, fcntl.LOCK_EX | fcntl.LOCK_NB)
            with patch.object(release.os, "geteuid", return_value=0):
                with self.assertRaisesRegex(release.Denied, "DIRECT_PREFLIGHT_RELEASE_LOCK_BUSY"):
                    release.direct_host_release_preflight(
                        self.plan, self.policy, self.receipts,
                        runtime_check=lambda plan, policy: None,
                preflight_code=lambda plan: None)

    def test_direct_host_preflight_rejects_nonroot_and_drift(self):
        from unittest.mock import patch
        with patch.object(release.os, "geteuid", return_value=1000):
            with self.assertRaisesRegex(release.Denied, "DIRECT_HOST_ROOT_REQUIRED"):
                release.direct_host_release_preflight(self.plan, self.policy, self.receipts)
        self.target.write_text("<?php echo 'DRIFT';\n")
        with patch.object(release.os, "geteuid", return_value=0):
            with self.assertRaises(release.Denied):
                release.direct_host_release_preflight(
                    self.plan, self.policy, self.receipts,
                    runtime_check=lambda plan, policy: None,
                preflight_code=lambda plan: None)

    def test_direct_host_boot_observation_is_non_authorizing(self):
        from unittest.mock import patch
        self.plan["acceptance_checks"] = ["wp_boot"]
        output = b'MAD4B_BOOT_OBSERVATION:{"home":"https://demo.example.invalid","loaded":1}\n'
        with patch.object(release, "run", return_value=output) as mocked:
            result = release.direct_host_wp_boot_observation(self.plan, self.policy)
        self.assertEqual(result["state"], "OBSERVED")
        self.assertTrue(result["observation_only"])
        self.assertFalse(result["independent_verification"])
        self.assertFalse(result["original_313_receipt"])
        self.assertEqual(mocked.call_args.args[0][:5],
                         ["docker", "exec", "-u", "www-data", "demo-php"])

    def test_direct_host_boot_observation_rejects_invalid_and_unscoped_results(self):
        from unittest.mock import patch
        self.plan["acceptance_checks"] = ["wp_boot"]
        for output in (b"", b'MAD4B_BOOT_OBSERVATION:{"home":"https://wrong.invalid","loaded":1}',
                       b'MAD4B_BOOT_OBSERVATION:{"home":"https://demo.example.invalid","loaded":0}',
                       b'MAD4B_BOOT_OBSERVATION:not-json'):
            with self.subTest(output=output), patch.object(release, "run", return_value=output):
                with self.assertRaises(release.Denied):
                    release.direct_host_wp_boot_observation(self.plan, self.policy)
        self.plan["acceptance_checks"] = ["wp_boot", "copy_coverage_readiness"]
        with self.assertRaisesRegex(release.Denied, "DIRECT_WP_BOOT_EXACT_CHECK_REQUIRED"):
            release.direct_host_wp_boot_observation(self.plan, self.policy)

    def test_direct_host_diagnostic_separates_broker_and_acceptance(self):
        report = release.release_admission_doctor(
            self.plan, self.policy,
            fixed_policy_path=self.repo / "absent-policy.json",
            runtime_check=lambda plan, policy: None)
        direct = report["authority_contexts"]["direct_host_release"]
        self.assertFalse(direct["broker_grant_required_by_route"])
        self.assertFalse(direct["operation_authorized"])
        self.assertFalse(direct["original_313_receipt_verified"])
        self.assertIn("DIRECT_HOST_EXPLICIT_REQUEST_NOT_PROVIDED", direct["blockers"])
        self.assertIn("PINNED_HOST_RELEASE_POLICY_NOT_ENROLLED", direct["blockers"])
        self.assertFalse(report["production_execution_authorized"])

    def test_direct_host_diagnostic_requires_independent_capability_acceptance(self):
        self.plan["capability_acceptance"] = {"checks": ["wp_boot"]}
        report = release.release_admission_doctor(
            self.plan, self.policy,
            fixed_policy_path=self.repo / "absent-policy.json",
            runtime_check=lambda plan, policy: None)
        direct = report["authority_contexts"]["direct_host_release"]
        self.assertTrue(direct["independent_acceptance_required"])
        self.assertIn("INDEPENDENT_CAPABILITY_ACCEPTANCE_REQUIRED", direct["blockers"])
        self.assertFalse(direct["operation_authorized"])

    def test_admission_doctor_exposes_preimage_drift_without_write(self):
        self.target.write_text("<?php echo 'OTHER';\n")
        report = release.release_admission_doctor(
            self.plan, self.policy,
            fixed_policy_path=self.repo / "absent-policy.json",
            runtime_check=lambda plan, policy: None
        )
        self.assertFalse(report["git_plan_verified"])
        self.assertEqual(report["state"], "HOLD_GIT_PLAN_OR_TARGET_DRIFT")
        self.assertFalse(report["production_execution_authorized"])
        self.assertIn("OTHER", self.target.read_text())

    def test_plan_mutation_denied(self):
        self.plan["files"][0]["source_sha256"] = "0" * 64
        with self.assertRaisesRegex(release.Denied, "PLAN_TAMPERED"):
            self.authorized_apply()


class NativeLoaderCatalogClosureTests(unittest.TestCase):
    def test_native_contact_details_exact_component(self):
        root = MODULE.parents[2]
        catalog = json.loads((MODULE.parent / "catalog/mad4b-release-components.json").read_text())
        component = next(c for c in catalog["components"]
                         if c["id"] == "mad4b-platform-native-contact-details-owner")
        with tempfile.TemporaryDirectory(dir=root, prefix=".native-details-fixture-") as temporary:
            fixture = Path(temporary)
            test = "tests/mad4b-native-contact-details-hermetic.php"
            for path in component["files"] + [test]:
                target = fixture / path
                target.parent.mkdir(parents=True, exist_ok=True)
                local = root / path
                target.write_bytes(local.read_bytes() if local.is_file() else
                    subprocess.check_output(["git", "-C", str(root), "show", "HEAD:" + path]))
            for case in ("native", "existing", "legacy"):
                result = subprocess.run(["php", str(fixture / test), case], capture_output=True, text=True)
                self.assertEqual(result.returncode, 0, result.stdout + result.stderr)
                self.assertIn("PASS " + case, result.stdout)

    def test_native_contact_delivery_exact_component(self):
        root = MODULE.parents[2]
        catalog = json.loads((MODULE.parent / "catalog/mad4b-release-components.json").read_text())
        component = next(c for c in catalog["components"]
                         if c["id"] == "mad4b-platform-native-contact-delivery-owner")
        with tempfile.TemporaryDirectory(dir=root, prefix=".native-delivery-fixture-") as temporary:
            fixture = Path(temporary)
            test = "tests/mad4b-native-contact-delivery-loader-hermetic.php"
            for path in component["files"] + [test]:
                target = fixture / path
                target.parent.mkdir(parents=True, exist_ok=True)
                local = root / path
                target.write_bytes(local.read_bytes() if local.is_file() else
                    subprocess.check_output(["git", "-C", str(root), "show", "HEAD:" + path]))
            for case in ("native", "existing", "shortcode", "late", "missing"):
                if case == "missing":
                    (fixture / next(f for f in component["files"] if f.endswith("/form-delivery.php"))).unlink()
                result = subprocess.run(["php", str(fixture / test), case], capture_output=True, text=True)
                self.assertEqual(result.returncode, 0, result.stdout + result.stderr)
                self.assertIn("PASS " + case, result.stdout)

    def test_native_contact_presentation_exact_component(self):
        root = MODULE.parents[2]
        catalog = json.loads((MODULE.parent / "catalog/mad4b-release-components.json").read_text())
        component = next(c for c in catalog["components"]
                         if c["id"] == "mad4b-platform-native-contact-presentation-owner")
        with tempfile.TemporaryDirectory(dir=root, prefix=".native-contact-fixture-") as temporary:
            fixture = Path(temporary)
            test = "tests/mad4b-native-contact-presentation-loader-hermetic.php"
            for path in component["files"] + [test]:
                target = fixture / path
                target.parent.mkdir(parents=True, exist_ok=True)
                local = root / path
                target.write_bytes(local.read_bytes() if local.is_file() else
                    subprocess.check_output(["git", "-C", str(root), "show", "HEAD:" + path]))
            for case in ("native", "existing", "existing_title", "partial", "late", "missing"):
                if case == "missing":
                    (fixture / next(f for f in component["files"] if f.endswith("/premium-fields.php"))).unlink()
                result = subprocess.run(["php", str(fixture / test), case],
                                        capture_output=True, text=True)
                self.assertEqual(result.returncode, 0, result.stdout + result.stderr)
                self.assertIn("PASS " + case, result.stdout)

    def test_native_tour_layout_exact_component(self):
        root = MODULE.parents[2]
        catalog = json.loads((MODULE.parent / "catalog/mad4b-release-components.json").read_text())
        component = next(c for c in catalog["components"]
                         if c["id"] == "mad4b-commerce-runtime-policy-presentation")
        with tempfile.TemporaryDirectory(dir=root, prefix=".native-layout-fixture-") as temporary:
            fixture = Path(temporary)
            test = "tests/mad4b-native-tour-layout-loader-hermetic.php"
            for path in component["files"] + [test]:
                target = fixture / path
                target.parent.mkdir(parents=True, exist_ok=True)
                local = root / path
                target.write_bytes(local.read_bytes() if local.is_file() else
                    subprocess.check_output(["git", "-C", str(root), "show", "HEAD:" + path]))
            for case in ("native", "existing", "late", "missing"):
                if case == "missing":
                    (fixture / next(f for f in component["files"] if f.endswith("/tour-content-layout-control.php"))).unlink()
                result = subprocess.run(["php", str(fixture / test), case],
                                        capture_output=True, text=True)
                self.assertEqual(result.returncode, 0, result.stdout + result.stderr)
                self.assertIn("PASS " + case, result.stdout)

    def test_native_destination_activity_exact_component(self):
        root = MODULE.parents[2]
        catalog = json.loads((MODULE.parent / "catalog/mad4b-release-components.json").read_text())
        component = next(c for c in catalog["components"]
                         if c["id"] == "mad4b-platform-native-destination-activity-owner")
        with tempfile.TemporaryDirectory(dir=root, prefix=".native-activity-fixture-") as temporary:
            fixture = Path(temporary)
            test = "tests/mad4b-native-destination-activity-loader-hermetic.php"
            for path in component["files"] + [test]:
                target = fixture / path
                target.parent.mkdir(parents=True, exist_ok=True)
                local = root / path
                target.write_bytes(local.read_bytes() if local.is_file() else
                    subprocess.check_output(["git", "-C", str(root), "show", "HEAD:" + path]))
            for case in ("native", "existing", "missing_owner", "partial", "late"):
                result = subprocess.run(["php", str(fixture / test), case],
                                        capture_output=True, text=True)
                self.assertEqual(result.returncode, 0, result.stdout + result.stderr)
                self.assertIn("PASS " + case, result.stdout)

    def test_native_gallery_owner_exact_component(self):
        root = MODULE.parents[2]
        catalog = json.loads((MODULE.parent / "catalog/mad4b-release-components.json").read_text())
        component = next(c for c in catalog["components"]
                         if c["id"] == "mad4b-platform-native-tour-gallery-owner")
        experience = next(c for c in catalog["components"]
                          if c["id"] == "mad4b-experience-tour-navigation-gallery-owner")
        # Only Experience owns the published gallery asset.
        self.assertFalse(any(f.endswith("/frames.js") for f in component["files"]))
        self.assertEqual(sum(f.endswith("/frames.js") for f in experience["files"]), 1)
        component = {**component, "files": component["files"] + experience["files"]}
        def read(path):
            local = root / path
            return local.read_bytes() if local.is_file() else subprocess.check_output(
                ["git", "-C", str(root), "show", "HEAD:" + path])
        with tempfile.TemporaryDirectory(dir=root, prefix=".native-gallery-fixture-") as temporary:
            fixture = Path(temporary)
            test = "tests/mad4b-native-tour-gallery-loader-hermetic.php"
            bridge = "wp-content/mu-plugins/mad4b-tour-gallery-popup-layout.php"
            for path in component["files"] + [test, bridge]:
                target = fixture / path
                target.parent.mkdir(parents=True, exist_ok=True)
                target.write_bytes(read(path))
            for case in ("native", "existing", "without_layout", "late", "bridge-mu-first", "bridge-late", "missing", "bridge-missing"):
                if case == "missing":
                    (fixture / next(f for f in component["files"] if "mad4b-experience/" in f and f.endswith("/frames.js"))).unlink()
                result = subprocess.run(["php", str(fixture / test), case],
                                        capture_output=True, text=True)
                self.assertEqual(result.returncode, 0, result.stdout + result.stderr)
                self.assertIn("PASS " + case, result.stdout)
        with tempfile.TemporaryDirectory(dir=root, prefix=".native-gallery-standalone-") as temporary:
            fixture = Path(temporary)
            for path in [f for f in component["files"] if "/mad4b-experience/" in f] + [test]:
                target = fixture / path
                target.parent.mkdir(parents=True, exist_ok=True)
                target.write_bytes(read(path))
            result = subprocess.run(["php", str(fixture / test), "standalone"], capture_output=True, text=True)
            self.assertEqual(result.returncode, 0, result.stdout + result.stderr)
            self.assertIn("PASS standalone", result.stdout)
        for path in component["files"]:
            if "/mad4b-platform/modules/presentation/tour-gallery/" in path:
                rel = path.split("/tour-gallery/", 1)[1]
                self.assertEqual(read(path), read("wp-content/mu-plugins/" + rel))

    def test_gallery_historical_overlay_is_exact_owner_source_not_release_input(self):
        root = MODULE.parents[2]
        overlay = root / "ops/site-company-overlays/wayfatours/media-runtime"
        manifest = json.loads((overlay / "manifest.json").read_text())
        self.assertTrue(manifest["not_an_installable_mu_plugins_directory"])
        self.assertTrue(manifest["automatic_release_blocked_until_ownership_and_signed_original_gate"])
        rows = {row["relative_path"]: row for row in manifest["source_files"]}
        owner = root / "wp-content/plugins/mad4b-experience/src/presentation/modules/tour-gallery"
        for rel in ("mad4b-tour-gallery-popup-layout.php",
                    "mad4b-tour-gallery-popup-layout/frame-focus-tag.php",
                    "mad4b-tour-gallery-popup-layout/frames.js"):
            key = "mu-plugins/" + rel
            historical = (overlay / "wp-content" / key).read_bytes()
            self.assertEqual(hashlib.sha256(historical).hexdigest(), rows[key]["sha256"])
            self.assertTrue((owner / rel).is_file())
            self.assertTrue(rows[key]["no_implicit_activation"])
        asset = "mad4b-tour-gallery-popup-layout/frames.js"
        # Historical bytes remain independently pinned; the native owner
        # may evolve without republishing compatibility assets.
        for retired in (root / "wp-content/mu-plugins" / asset,
                        root / "wp-content/plugins/mad4b-platform/modules/presentation/tour-gallery" / asset):
            self.assertFalse(retired.exists() or retired.is_symlink(), str(retired))

    def test_native_tour_navigation_boots_from_exact_component_files(self):
        root = MODULE.parents[2]
        catalog = json.loads((MODULE.parent / "catalog/mad4b-release-components.json").read_text())
        component = next(c for c in catalog["components"]
                         if c["id"] == "mad4b-platform-native-tour-navigation-owner")
        experience = next(c for c in catalog["components"]
                          if c["id"] == "mad4b-experience-tour-navigation-gallery-owner")
        component = {**component, "files": component["files"] + experience["files"]}
        def read(path):
            local = root / path
            return local.read_bytes() if local.is_file() else subprocess.check_output(
                ["git", "-C", str(root), "show", "HEAD:" + path])
        with tempfile.TemporaryDirectory(dir=root, prefix=".native-tour-fixture-") as temporary:
            fixture = Path(temporary)
            test = "tests/mad4b-native-tour-navigation-loader-hermetic.php"
            for path in component["files"] + [test]:
                target = fixture / path
                target.parent.mkdir(parents=True, exist_ok=True)
                target.write_bytes(read(path))
            for case in ("native", "existing", "partial", "late"):
                result = subprocess.run(["php", str(fixture / test), case],
                                        capture_output=True, text=True)
                self.assertEqual(result.returncode, 0, result.stdout + result.stderr)
                self.assertIn("PASS " + case, result.stdout)
            # Standalone must not silently resolve assets or implementation
            # from Platform or any MU module.
            import shutil
            shutil.rmtree(fixture / "wp-content/plugins/mad4b-platform")
            result = subprocess.run(["php", str(fixture / test), "standalone"],
                                    capture_output=True, text=True)
            self.assertEqual(result.returncode, 0, result.stdout + result.stderr)
            self.assertIn("PASS standalone", result.stdout)
        for path in component["files"]:
            if path.startswith("wp-content/plugins/mad4b-platform/") and "/modules/presentation/tour-navigation/" in path:
                self.assertEqual(read(path), read("wp-content/mu-plugins/" + Path(path).name),
                                 "native and existing MU owners diverged: " + path)

    def test_native_presentation_component_includes_relocated_tag_definitions(self):
        import re
        root = MODULE.parents[2]
        catalog = json.loads((MODULE.parent / "catalog/mad4b-release-components.json").read_text())
        component = next(c for c in catalog["components"]
                         if c["id"] == "mad4b-platform-native-presentation-module-owner")
        files = set(component["files"])
        prefix = "wp-content/plugins/mad4b-platform/"
        dependencies = set()
        for path in sorted(files):
            if not path.startswith(prefix + "modules/") or not path.endswith(".php"):
                continue
            file = root / path
            text = file.read_text() if file.is_file() else subprocess.check_output(
                ["git", "-C", str(root), "show", "HEAD:" + path], text=True)
            dependencies.update(prefix + rel.lstrip("/") for rel in re.findall(
                r"""['"]/((?:legacy-mu-tree)/[A-Za-z0-9_./-]+[.]php)['"]""", text))
        self.assertTrue(dependencies, "relocated tag definitions not discovered")
        self.assertFalse(dependencies - files, sorted(dependencies - files))

    def test_catalogued_native_loaders_include_declared_module_paths(self):
        # The loader selects module paths through variables at runtime, so the
        # ordinary literal require(__DIR__) scanner cannot discover them.
        import re
        root = MODULE.parents[2]
        catalog = json.loads((MODULE.parent / "catalog/mad4b-release-components.json").read_text())
        def source(path):
            file = root / path
            if file.is_file():
                return file.read_text()
            return subprocess.check_output(["git", "-C", str(root), "show", "HEAD:" + path], text=True)
        discovered = 0
        for component in catalog["components"]:
            files = set(component["files"])
            for path in sorted(files):
                if not path.endswith("native-presentation-loader.php"):
                    continue
                prefix = path.split("/includes/", 1)[0] + "/"
                text = source(path)
                dependencies = {prefix + rel for rel in re.findall(
                    r"['\x22]/?(modules/[A-Za-z0-9_./-]+\.php)['\x22]", text)}
                self.assertTrue(dependencies, path)
                for dependency in dependencies:
                    self.assertTrue(source(dependency), dependency)
                self.assertFalse(dependencies - files, sorted(dependencies - files))
                discovered += 1
        self.assertGreater(discovered, 0, "native presentation loader catalog entry absent")

if __name__ == "__main__":
    unittest.main(verbosity=2)
