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
from tools.master_component_certification_intake import prepare, review
from tools.dynamic_component_release_plan import plan, REGISTRY
from tools.component_release_journal import record_verified, read_record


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

    def intake(self, edit=None):
        self.observe()
        row = {'id': self.slug, 'repository': 'mad4bdigital-ai/WordPress',
               'plugin_subdirectory': 'wp-content/plugins/' + self.slug,
               'plugin_file': self.slug + '/main.php', 'provider_id': self.slug,
               'review_state': 'source_reviewed_artifact_pending',
               'candidate_source_commit_sha': self.source, 'candidate_artifact_version': '1.0.1',
               'build_contract': 'github-master-package.v1',
               'candidate_archive_sha256': hashlib.sha256(self.package.read_bytes()).hexdigest(),
               'package_certification': 'pending', 'source_commit_sha': '',
               'artifact_sha256': '', 'artifact_version': '', 'production_promotion_attestation': ''}
        row.update(edit or {})
        registry = self.repo / 'registry.json'
        registry.write_text(json.dumps({'contract': 'mad4b.cross-plugin-sources.v1', 'sources': [row]}))
        return prepare(self.repo, registry, self.package, self.verdict, slug=self.slug,
                       source=self.source, master=self.master, version='1.0.1',
                       verdict_digest=hashlib.sha256(self.verdict.read_bytes()).hexdigest())

    def discover(self, edit=None, *, unregistered=False):
        self.intake()
        doc = json.loads((self.repo / 'registry.json').read_text())
        if unregistered:
            doc['sources'] = []
        else:
            doc['sources'][0].update(edit or {})
        path = self.repo / REGISTRY
        path.parent.mkdir(parents=True, exist_ok=True)
        self.advance(path, json.dumps(doc).encode())
        return plan(self.repo, self.repo, self.verdict, source=self.source,
                    master=self.master, verdict_digest=hashlib.sha256(self.verdict.read_bytes()).hexdigest())

    def journal(self):
        path = self.repo / 'journal'
        path.mkdir(mode=0o700, exist_ok=True)
        return record_verified(self.repo, self.repo, self.verdict, path,
            source=self.source, master=self.master,
            verdict_digest=hashlib.sha256(self.verdict.read_bytes()).hexdigest())

    def test_journal_record_replay_preserves_original_bytes(self):
        self.discover()
        self.assertEqual(self.journal()['components'][0]['state'], 'RECORDED_REVIEW_ONLY')
        p = self.repo / 'journal' / (self.slug + '--1.0.1.json')
        first = p.read_bytes()
        self.advance(self.repo / 'unrelated.txt', b'later master')
        self.assertEqual(self.journal()['components'][0]['state'], 'ALREADY_RECORDED')
        self.assertEqual(p.read_bytes(), first)
        self.assertFalse(read_record(p)['deployment_authorized'])

    def test_journal_corrupt_record_refused(self):
        self.discover()
        self.journal()
        p = self.repo / 'journal' / (self.slug + '--1.0.1.json')
        p.write_bytes(p.read_bytes().replace(b'"authorizing":false', b'"authorizing":true'))
        with self.assertRaisesRegex(ValueError, 'integrity mismatch'):
            self.journal()

    def test_journal_rejects_symlink(self):
        self.discover()
        p = self.repo / 'journal'
        p.symlink_to(self.repo, target_is_directory=True)
        with self.assertRaisesRegex(ValueError, 'protected journal'):
            self.journal()

    def test_journal_rejects_writable_directory(self):
        self.discover()
        p = self.repo / 'journal'
        p.mkdir()
        p.chmod(0o777)
        with self.assertRaisesRegex(ValueError, 'not group/world writable'):
            self.journal()

    def journal_new_source(self, version):
        self.data = self.data.replace(b'Version: 1.0.1', ('Version: '+version).encode()) + b'// changed'
        self.advance(self.path / 'main.php', self.data)
        self.source = self.master
        self.package = self.repo / (self.slug + '-' + version + '.zip')
        with zipfile.ZipFile(self.package, 'w') as z:
            z.writestr(self.slug + '/main.php', self.data)
        self.v['source_commit_sha'] = self.source
        self.v['component_release_evidence'][self.slug].update(
            source_commit_sha=self.source, version=version,
            archive_sha256=hashlib.sha256(self.package.read_bytes()).hexdigest())
        self.verdict.write_text(json.dumps(self.v))

    def test_journal_same_version_changed_source_conflict(self):
        self.discover(unregistered=True)
        self.journal()
        p = self.repo / 'journal' / (self.slug + '--1.0.1.json')
        before = p.read_bytes()
        self.journal_new_source('1.0.1')
        self.assertEqual(self.journal()['components'][0]['state'],
                         'IMMUTABLE_RELEASE_IDENTITY_CONFLICT')
        self.assertEqual(p.read_bytes(), before)

    def test_journal_rejects_older_than_previous_observation(self):
        self.discover(unregistered=True)
        self.journal()
        self.journal_new_source('1.0.0')
        self.assertEqual(self.journal()['components'][0]['state'],
                         'OLDER_THAN_JOURNALED_RELEASE')
        self.assertEqual(len(list((self.repo / 'journal').glob('*.json'))), 1)

    def test_journal_new_version_retains_prior_record(self):
        self.discover(unregistered=True)
        self.journal()
        self.journal_new_source('1.0.2')
        self.assertEqual(self.journal()['components'][0]['state'], 'RECORDED_REVIEW_ONLY')
        self.assertEqual(len(list((self.repo / 'journal').glob('*.json'))), 2)

    def test_journal_missing_package_not_recorded(self):
        self.discover()
        self.package.unlink()
        self.assertEqual(self.journal()['components'][0]['state'], 'NOT_RECORDABLE')
        self.assertEqual(list((self.repo / 'journal').glob('*.json')), [])

    def test_discovery_exact_registered_candidate(self):
        result = self.discover()
        row = result['components'][0]
        self.assertEqual(row['state'], 'EXACT_PENDING_CANDIDATE_VERIFIED')
        self.assertFalse(row['certification_review']['staging_apply_authorized'])
        self.assertFalse(result['deployment_authorized'])

    def repeat_discovery(self):
        return plan(self.repo, self.repo, self.verdict, source=self.source,
                    master=self.master, verdict_digest=hashlib.sha256(self.verdict.read_bytes()).hexdigest())

    def test_discovery_ignores_dirty_registry(self):
        self.discover()
        (self.repo / REGISTRY).write_text('{"sources":[]}')
        self.assertEqual(self.repeat_discovery()['components'][0]['state'],
                         'EXACT_PENDING_CANDIDATE_VERIFIED')

    def test_discovery_missing_package_is_not_ready(self):
        self.discover()
        self.package.unlink()
        result = self.repeat_discovery()
        self.assertEqual(result['components'][0]['state'], 'ORIGINAL_PACKAGE_REQUIRED')
        self.assertFalse(result['all_candidates_exactly_reviewed'])

    def test_discovery_specialized_lane_untouched(self):
        self.discover()
        self.v['component_release_evidence']['mad4b-site-control-plane'] = {}
        self.verdict.write_text(json.dumps(self.v))
        result = self.repeat_discovery()
        row = next(x for x in result['components'] if x['plugin']=='mad4b-site-control-plane')
        self.assertEqual(row['state'], 'SPECIALIZED_LANE_REQUIRED')

    def test_discovery_non_green_verdict_rejected(self):
        self.discover()
        self.v['critical_checks'][PACKAGE_CHECK]['conclusion'] = 'failure'
        self.verdict.write_text(json.dumps(self.v))
        with self.assertRaisesRegex(ValueError, 'verdict not ready'):
            self.repeat_discovery()

    def test_discovery_new_version_is_proposal_only(self):
        row = self.discover({'candidate_artifact_version': '1.0.0'})['components'][0]
        self.assertEqual(row['state'], 'NEW_VERSION_REVIEW_REQUIRED')
        self.assertFalse(row['candidate_proposal']['certification_granted'])

    def test_discovery_unregistered_component_requires_review(self):
        row = self.discover(unregistered=True)['components'][0]
        self.assertEqual(row['state'], 'NEW_COMPONENT_SOURCE_REVIEW_REQUIRED')
        self.assertFalse(row['deployment_authorized'])

    def test_discovery_collision_never_promotes(self):
        row = self.discover({'candidate_archive_sha256': '0'*64})['components'][0]
        self.assertEqual(row['state'], 'VERSION_DIGEST_COLLISION')

    def test_discovery_older_than_observed_refused(self):
        row = self.discover({'artifact_version': '2.0.0', 'artifact_sha256': 'a'*64})['components'][0]
        self.assertEqual(row['state'], 'OLDER_THAN_OBSERVED_RELEASE')

    def test_discovery_existing_foreign_lane_preserved(self):
        row = self.discover({'build_contract': 'wordpress-source-zip.v1'})['components'][0]
        self.assertEqual(row['state'], 'EXISTING_SOURCE_LANE_REVIEW_REQUIRED')

    def test_discovery_incomplete_version_history_refused(self):
        row = self.discover({'artifact_version': 'legacy-dev'})['components'][0]
        self.assertEqual(row['state'], 'EVIDENCE_REJECTED')

    def test_official_package_uses_existing_certification_review(self):
        before = self.package.read_bytes()
        result = self.intake()
        self.assertEqual(result['certification_review']['state'], 'VERIFIED_CANDIDATE_NEEDS_INDEPENDENT_REVIEW')
        self.assertFalse(result['certification_review']['staging_apply_authorized'])
        self.assertFalse(result['deployment_authorized'])
        self.assertEqual(self.package.read_bytes(), before)

    def test_official_package_not_rebuilt_by_candidate_matrix(self):
        self.intake()
        script = Path(__file__).with_name('mad4b-cross-plugin-candidates.py')
        cmd = ['python3', str(script), '--manifest', str(self.repo / 'registry.json')]
        self.assertEqual(json.loads(subprocess.check_output(cmd, text=True)), {'include': []})
        selected = subprocess.run(cmd + ['--source-id', self.slug], capture_output=True, text=True)
        self.assertNotEqual(selected.returncode, 0)
        self.assertIn('rebuilding is prohibited', selected.stderr)

    def test_receipt_alone_cannot_verify_official_master(self):
        result = self.intake()
        receipt = self.repo / 'candidate.json'
        receipt.write_text(json.dumps(result['candidate_receipt']))
        with self.assertRaisesRegex(ValueError, 'independently retrieved'):
            review.verify(self.repo / 'registry.json', self.slug, self.package, receipt)

    def test_forged_master_receipt_rejected_even_with_real_package(self):
        result = self.intake()
        receipt = self.repo / 'candidate.json'
        row = result['candidate_receipt']
        row['package_workflow_run_id'] += 1
        receipt.write_text(json.dumps(row))
        with self.assertRaisesRegex(ValueError, 'independently verified evidence'):
            review.verify(self.repo / 'registry.json', self.slug, self.package, receipt,
                          official_context={'repo':self.repo,'verdict':self.verdict,
                              'master':self.master,'verdict_digest':hashlib.sha256(self.verdict.read_bytes()).hexdigest()})

    def test_registry_cannot_claim_certification(self):
        with self.assertRaisesRegex(ValueError, 'registry identity'):
            self.intake({'package_certification': 'certified'})

    def test_registry_pin_must_match(self):
        with self.assertRaisesRegex(ValueError, 'registry identity'):
            self.intake({'candidate_archive_sha256': '0'*64})

    def test_foreign_registry_refused(self):
        with self.assertRaisesRegex(ValueError, 'registry identity'):
            self.intake({'repository': 'other/repo'})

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
