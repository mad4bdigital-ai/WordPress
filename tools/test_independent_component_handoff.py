"""Hermetic review handoff tests. No deployment or network."""
import hashlib
import json
from pathlib import Path
import subprocess
import tempfile
import unittest
import zipfile

from tools.component_release_evidence import PACKAGE_CHECK
from tools.independent_component_handoff import bind


class IndependentHandoffTests(unittest.TestCase):
    def setUp(self):
        tmp = tempfile.TemporaryDirectory()
        self.addCleanup(tmp.cleanup)
        self.repo = Path(tmp.name)
        self.slug = 'example-component'
        self.path = self.repo / 'wp-content/plugins' / self.slug
        self.path.mkdir(parents=True)
        self.data = b'<?php\n/**\n * Plugin Name: Example\n * Version: 1.0.1\n */\n'
        (self.path / 'main.php').write_bytes(self.data)
        self.git('init', '-q')
        self.git('add', '.')
        self.commit()
        self.source = self.git('rev-parse', 'HEAD')
        self.master = self.source
        self.git('update-ref', 'refs/remotes/origin/master', self.master)
        self.package = self.repo / (self.slug + '-1.0.1.zip')
        with zipfile.ZipFile(self.package, 'w') as z:
            z.writestr(self.slug + '/main.php', self.data)
        self.verdict = self.repo / 'verdict.json'
        self.v = {'contract': 'mad4b.repository-release-verdict.v1',
                  'source_commit_sha': self.source,
                  'owner_attestation_required_for_exact_head': False,
                  'repository_merge_gate_ready': True, 'repository_governance_ready': True,
                  'production_authorized': False, 'critical_check_count': 1,
                  'critical_checks': {PACKAGE_CHECK: {'status': 'completed', 'conclusion': 'success'}},
                  'component_release_evidence': {self.slug: {
                      'source_commit_sha': self.source, 'version': '1.0.1',
                      'archive_sha256': hashlib.sha256(self.package.read_bytes()).hexdigest(),
                      'package_verified': True, 'ready': True, 'review_only': True,
                      'deployment_authorized': False, 'workflow_run_id': 1, 'verified_files': 1}}}

    def git(self, *args):
        return subprocess.check_output(['git', '-C', str(self.repo), *args], text=True).strip()

    def commit(self):
        self.git('-c', 'user.name=Fixture', '-c', 'user.email=fixture@example.invalid',
                 'commit', '-qm', 'fixture')

    def observe(self, **changes):
        raw = json.dumps(self.v).encode()
        self.verdict.write_bytes(raw)
        args = dict(slug=self.slug, source=self.source, master=self.master, version='1.0.1',
                    verdict_digest=hashlib.sha256(raw).hexdigest())
        args.update(changes)
        return bind(self.repo, self.package, self.verdict, **args)

    def advance(self, path, data):
        path.write_bytes(data)
        self.git('add', str(path))
        self.commit()
        self.master = self.git('rev-parse', 'HEAD')
        self.git('update-ref', 'refs/remotes/origin/master', self.master)

    def test_exact_review_never_authorizes(self):
        r = self.observe()
        self.assertTrue(r['review_ready'])
        self.assertFalse(r['deployment_authorized'])
        self.assertFalse(r['production_authorized'])

    def test_unchanged_component_on_new_master(self):
        self.advance(self.repo / 'other.txt', b'unrelated')
        self.assertTrue(self.observe()['review_ready'])

    def test_changed_component_requires_new_evidence(self):
        self.advance(self.path / 'main.php', b'changed')
        with self.assertRaisesRegex(ValueError, 'component source changed'):
            self.observe()

    def test_stale_master(self):
        self.advance(self.repo / 'other.txt', b'unrelated')
        with self.assertRaisesRegex(ValueError, 'origin/master'):
            self.observe(master=self.source)

    def test_verdict_tampering(self):
        with self.assertRaisesRegex(ValueError, 'verdict digest'):
            self.observe(verdict_digest='0' * 64)

    def test_non_green_checks(self):
        self.v['critical_checks'][PACKAGE_CHECK]['conclusion'] = 'failure'
        with self.assertRaisesRegex(ValueError, 'critical check'):
            self.observe()

    def test_package_tampering(self):
        self.package.write_bytes(b'wrong')
        with self.assertRaisesRegex(ValueError, 'component evidence'):
            self.observe()

    def test_false_authority_claim(self):
        self.v['component_release_evidence'][self.slug]['deployment_authorized'] = True
        with self.assertRaisesRegex(ValueError, 'component evidence'):
            self.observe()

    def test_source_header_version_mismatch(self):
        self.package.rename(self.repo / (self.slug + '-1.0.2.zip'))
        self.package = self.repo / (self.slug + '-1.0.2.zip')
        self.v['component_release_evidence'][self.slug]['version'] = '1.0.2'
        with self.assertRaisesRegex(ValueError, 'source plugin header version mismatch'):
            self.observe(version='1.0.2')

    def test_source_bytes_mismatch_even_with_new_digest(self):
        with zipfile.ZipFile(self.package, 'w') as z:
            z.writestr(self.slug + '/main.php', b'wrong')
        self.v['component_release_evidence'][self.slug]['archive_sha256'] = hashlib.sha256(self.package.read_bytes()).hexdigest()
        with self.assertRaisesRegex(ValueError, 'EXACT_PACKAGE_DRIFT'):
            self.observe()

    def test_specialized_lane_preserved(self):
        with self.assertRaisesRegex(ValueError, 'specialized lane'):
            self.observe(slug='mad4b-site-control-plane')

    def test_unready_verdict(self):
        self.v['repository_governance_ready'] = False
        with self.assertRaisesRegex(ValueError, 'master verdict'):
            self.observe()


if __name__ == '__main__':
    unittest.main()
