"""Composition tests for existing CREATE/REPLACE primitives; no live paths."""
import os
import tempfile
import unittest
from pathlib import Path
import host_source_create_filesystem as create
import native_host_source_transaction as replace
import host_component_catalog_review as review

SOURCE = Path(__file__).resolve().parents[1] / 'release-source-host-v1'


@unittest.skipUnless(os.geteuid() == 0, 'root-owned fixture required')
class WorkerBundleFixture(unittest.TestCase):
    def setUp(self):
        self.tmp = tempfile.TemporaryDirectory(prefix='mad4b-worker-bundle-fixture-')
        self.addCleanup(self.tmp.cleanup)
        self.root = Path(self.tmp.name) / 'worker'
        self.journal = Path(self.tmp.name) / 'journal'
        self.root.mkdir(mode=0o700)
        self.journal.mkdir(mode=0o700)
        self.fd = os.open(self.root, os.O_RDONLY | os.O_DIRECTORY)
        self.jfd = os.open(self.journal, os.O_RDONLY | os.O_DIRECTORY)
        self.addCleanup(os.close, self.fd)
        self.addCleanup(os.close, self.jfd)
        self.manifest = (SOURCE / 'SHA256SUMS').read_bytes()
        self.members = review.worker_manifest_members(self.manifest)
        self.new = {name: (SOURCE / name).read_bytes() for name in self.members}
        self.created = {'incremental_source_review.py', 'persistent_source_review.py'}
        self.old = {name: data for name, data in self.new.items() if name not in self.created}
        self.old['host_worker.py'] = b'# old fixture\n'
        self.old['source_preflight.py'] = b'# old fixture\n'
        self.old['SHA256SUMS'] = ''.join(
            review.original.digest(data) + '  ' + name + '\n'
            for name, data in sorted(self.old.items())).encode()
        for name, data in self.old.items():
            (self.root / name).write_bytes(data)
            (self.root / name).chmod(0o600)
        self.plan = review.original.digest(self.manifest)

    def snapshot(self):
        return {p.name: p.read_bytes() for p in self.root.iterdir()}

    def assert_manifest(self):
        members = review.worker_manifest_members((self.root / 'SHA256SUMS').read_bytes())
        self.assertEqual(set(members) | {'SHA256SUMS'}, set(self.snapshot()))
        for name, digest in members.items():
            self.assertEqual(review.original.digest((self.root / name).read_bytes()), digest)

    def create_members(self):
        return {name: create._atomic_create(self.fd, name, self.new[name], self.members[name],
                    journal_fd=self.jfd, plan_sha256=self.plan) for name in sorted(self.created)}

    def replace_members(self):
        for name in sorted(set(self.new) - self.created):
            self.assertEqual((self.root / name).read_bytes(), self.old[name])
            replace.atomic(self.root, Path(name), self.new[name], 0o600)
        replace.atomic(self.root, Path('SHA256SUMS'), self.manifest, 0o600)

    def test_exact_worker_component_composition(self):
        self.assert_manifest()
        for name, data in self.new.items():
            self.assertEqual(review.original.digest(data), self.members[name])
            if name.endswith('.py'):
                compile(data, name, 'exec')
        policy = review.worker_policy_format_review(self.old['policy.json'], self.new['policy.json'])
        self.assertTrue(policy['format_validated'])
        self.assertFalse(policy['publication_authorized'])
        proofs = self.create_members()
        self.replace_members()
        self.assert_manifest()
        self.assertEqual(self.snapshot(), dict(self.new, SHA256SUMS=self.manifest))
        for name, proof in proofs.items():
            self.assertTrue(create._verify_created(self.fd, name, proof))

    def test_reverse_operations_restore_exact_fixture(self):
        proofs = self.create_members()
        self.replace_members()
        self.assert_manifest()
        for name in reversed(sorted(set(self.new) - self.created)):
            self.assertEqual((self.root / name).read_bytes(), self.new[name])
            replace.atomic(self.root, Path(name), self.old[name], 0o600)
        for name, proof in reversed(list(proofs.items())):
            self.assertTrue(create._rollback_created(self.fd, name, proof))
        replace.atomic(self.root, Path('SHA256SUMS'), self.old['SHA256SUMS'], 0o600)
        self.assert_manifest()
        self.assertEqual(self.snapshot(), self.old)

    def test_create_conflict_preserves_existing_bytes(self):
        name = sorted(self.created)[0]
        (self.root / name).write_bytes(b'concurrent fixture')
        with self.assertRaises(FileExistsError):
            create._atomic_create(self.fd, name, self.new[name], self.members[name],
                journal_fd=self.jfd, plan_sha256=self.plan)
        self.assertEqual((self.root / name).read_bytes(), b'concurrent fixture')
        self.assertEqual((self.root / 'SHA256SUMS').read_bytes(), self.old['SHA256SUMS'])
