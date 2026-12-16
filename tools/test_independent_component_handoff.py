"""Hermetic review handoff tests. No deployment or network."""
import hashlib
import json
from pathlib import Path
import subprocess
import tempfile
import unittest
from unittest.mock import patch
import zipfile

from tools.component_release_evidence import PACKAGE_CHECK
from tools.independent_component_handoff import bind
from tools.master_component_certification_intake import prepare, prepare_all, retrieve_master_packages, match_native_update_plan, verify_attested_master_evidence, prepare_distribution, inspect_distribution, historical_intake, exact_historical_run, fetch_historical_artifact, prepare_historical_distribution, inspect_historical_distribution, observe_first_party_catalog, review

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


    def automatic(self, **changes):
        raw = json.dumps(self.v).encode()
        self.verdict.write_bytes(raw)
        args = dict(master=self.master, verdict_digest=hashlib.sha256(raw).hexdigest())
        args.update(changes)
        return prepare_all(self.repo, self.repo, self.verdict, **args)

    def test_automatic_intake_reuses_verdict_without_manual_registry_pin(self):
        result = self.automatic()
        self.assertEqual(set(result['components']), {self.slug})
        self.assertEqual(result['components'][self.slug]['archive_sha256'],
                         hashlib.sha256(self.package.read_bytes()).hexdigest())
        self.assertFalse(result['manual_evidence_review_required'])
        self.assertFalse(result['deployment_authorized'])
        self.assertFalse(result['production_authorized'])
        self.assertFalse(result['mutation_performed'])
        self.assertFalse((self.repo / 'registry.json').exists())

    def test_automatic_intake_rejects_missing_or_tampered_package(self):
        self.package.write_bytes(b'wrong')
        with self.assertRaises((ValueError, zipfile.BadZipFile)):
            self.automatic()
        self.package.unlink()
        with self.assertRaisesRegex(ValueError, 'exact official package missing'):
            self.automatic()

    def test_automatic_intake_rejects_failed_component_evidence(self):
        self.v['component_release_errors'] = {self.slug: 'failed'}
        with self.assertRaisesRegex(ValueError, 'unresolved component'):
            self.automatic()

    def test_automatic_intake_rejects_untrusted_or_stale_verdict(self):
        with self.assertRaisesRegex(ValueError, 'verdict digest'):
            self.automatic(verdict_digest='0'*64)
        self.advance(self.repo / 'other.txt', b'unrelated')
        with self.assertRaisesRegex(ValueError, 'stale Master'):
            self.automatic(master=self.source)
        self.v['critical_checks'][PACKAGE_CHECK]['conclusion'] = 'failure'
        with self.assertRaisesRegex(ValueError, 'critical check'):
            self.automatic()

    def test_automatic_intake_reports_specialized_lanes_without_admitting(self):
        self.v['component_release_evidence']['mad4b-site-control-plane'] = {}
        self.v['component_release_evidence']['dynamic-filter-seo-bridge'] = {}
        result = self.automatic()
        self.assertEqual(result['specialized_lanes'],
                         ['dynamic-filter-seo-bridge', 'mad4b-site-control-plane'])
        self.assertEqual(set(result['components']), {self.slug})
        self.assertFalse(result['deployment_authorized'])

    def test_automatic_intake_rejects_invalid_component_identity(self):
        self.v['component_release_evidence']['../outside'] = self.v['component_release_evidence'][self.slug]
        with self.assertRaisesRegex(ValueError, 'invalid component identity'):
            self.automatic()

    def test_automatic_empty_inventory_still_checks_verdict(self):
        self.v['component_release_evidence'] = {}
        self.v['critical_checks'][PACKAGE_CHECK]['status'] = 'in_progress'
        with self.assertRaisesRegex(ValueError, 'critical check'):
            self.automatic()

    def test_provider_identity_derived_from_exact_entry_and_archive(self):
        row = self.automatic()['components'][self.slug]['provider_identity']
        self.assertEqual(row['provider_id'], self.slug)
        self.assertEqual(row['plugin_file'], self.slug + '/main.php')
        self.assertEqual(row['archive'], self.package.name)
        self.assertEqual(row['archive_sha256'], hashlib.sha256(self.package.read_bytes()).hexdigest())
        self.assertEqual(row['archive_bytes'], self.package.stat().st_size)
        self.assertEqual(row['source_commit_sha'], self.source)
        files = {'main.php': hashlib.sha256(self.data).hexdigest()}
        self.assertEqual(row['file_manifest_sha256'], hashlib.sha256(
            json.dumps(files, sort_keys=True, separators=(',', ':')).encode()).hexdigest())
        self.assertEqual(row['file_count'], 1)
        self.assertTrue(row['evidence_only'])
        self.assertFalse(row['provider_certificate_issued'])
        self.assertFalse(row['authorizing'])

    def test_provider_identity_separates_multiple_component_entries(self):
        slug = 'mad4b-platform'
        path = self.repo / 'wp-content/plugins' / slug
        path.mkdir(parents=True)
        entry = path / 'platform.php'
        data = b'<?php\n/**\n * Plugin Name: Platform fixture\n * Version: 1.0.1\n */\n'
        self.advance(entry, data)
        self.source = self.master
        self.v['source_commit_sha'] = self.source
        first = self.v['component_release_evidence'][self.slug]
        first['source_commit_sha'] = self.source
        archive = self.repo / (slug + '-1.0.1.zip')
        with zipfile.ZipFile(archive, 'w') as z:
            z.writestr(slug + '/platform.php', data)
        self.v['component_release_evidence'][slug] = dict(first, archive_sha256=hashlib.sha256(archive.read_bytes()).hexdigest())
        components = self.automatic()['components']
        self.assertEqual(set(components), {self.slug, slug})
        self.assertEqual(components[slug]['provider_identity']['plugin_file'], slug + '/platform.php')
        self.assertNotEqual(components[slug]['provider_identity']['plugin_file'],
                            components[self.slug]['provider_identity']['plugin_file'])

    def native_plan_fixture(self):
        row = self.automatic()['components'][self.slug]['provider_identity']
        manifest = {self.slug + '/main.php': hashlib.sha256(self.data).hexdigest()}
        plan = {'contract': 'mad4b.plugin-remote-update-plan.v1', 'operation': 'remote_update',
                'authorizing': False, 'mutation_performed': False,
                'plugin_file': row['plugin_file'], 'target_version': row['version'],
                'package_sha256': row['archive_sha256'], 'package_bytes': row['archive_bytes'],
                'archive_manifest_sha256': hashlib.sha256(json.dumps(
                    manifest, sort_keys=True, separators=(',', ':')).encode()).hexdigest(),
                'archive_file_count': 1, 'eligible': True, 'blockers': [],
                'plan_sha256': 'a'*64, 'source': {'server_resolved_update_offer': True,
                    'caller_supplied_package_allowed': False, 'archive_identity_verified': True,
                    'package_sha256_verified': True}}
        return row, plan

    def test_native_plan_matches_exact_provider_identity_without_granting_authority(self):
        row, plan = self.native_plan_fixture()
        result = match_native_update_plan(row, plan)
        self.assertTrue(result['artifact_matches'])
        self.assertTrue(result['native_plan_eligible'])
        self.assertEqual(result['native_plan_sha256'], plan['plan_sha256'])
        self.assertFalse(result['deployment_authorized'])
        self.assertFalse(result['authorizing'])

    def test_native_plan_rejects_all_identity_mismatches(self):
        row, plan = self.native_plan_fixture()
        for key in ('plugin_file', 'target_version', 'package_sha256', 'package_bytes',
                    'archive_manifest_sha256', 'archive_file_count'):
            with self.subTest(key=key):
                result = match_native_update_plan(row, dict(plan, **{key: 'wrong'}))
                self.assertFalse(result['artifact_matches'])
                self.assertIn(key, result['mismatches'])
                self.assertEqual(result['native_plan_sha256'], '')

    def test_native_plan_blockers_remain_effective(self):
        row, plan = self.native_plan_fixture()
        result = match_native_update_plan(row, dict(plan, eligible=False,
                                         blockers=['update_plugins_capability_required']))
        self.assertTrue(result['artifact_matches'])
        self.assertFalse(result['native_plan_eligible'])
        self.assertEqual(result['native_plan_sha256'], '')
        self.assertIn('update_plugins_capability_required', result['native_blockers'])

    def test_missing_native_offer_is_distribution_gap_not_install_authority(self):
        row, plan = self.native_plan_fixture()
        plan.update(target_version='', package_sha256='', package_bytes=0,
                    archive_manifest_sha256='', archive_file_count=0, eligible=False,
                    blockers=['wordpress_update_offer_missing', 'wordpress_update_package_missing',
                              'wordpress_update_target_version_missing'])
        plan['source'].update(archive_identity_verified=False, package_sha256_verified=False)
        result = match_native_update_plan(row, plan)
        self.assertEqual(result['channel_state'], 'native_update_offer_missing')
        self.assertFalse(result['native_plan_eligible'])
        self.assertFalse(result['native_offer_registration_performed'])
        self.assertFalse(result['deployment_authorized'])
        self.assertEqual(result['native_plan_sha256'], '')

    def test_native_channel_state_distinguishes_mismatch_and_authority(self):
        row, plan = self.native_plan_fixture()
        self.assertEqual(match_native_update_plan(row, plan)['channel_state'],
                         'native_update_plan_matches')
        self.assertEqual(match_native_update_plan(row, dict(plan, target_version='9.9.9'))['channel_state'],
                         'native_update_artifact_mismatch')
        self.assertEqual(match_native_update_plan(row, dict(plan, eligible=False,
                         blockers=['update_plugins_capability_required']))['channel_state'],
                         'native_plan_blocked')

    def test_native_plan_rejects_caller_supplied_source(self):
        row, plan = self.native_plan_fixture()
        plan['source']['caller_supplied_package_allowed'] = True
        self.assertIn('native_source', match_native_update_plan(row, plan)['mismatches'])

    def test_native_plan_rejects_forged_authority(self):
        row, plan = self.native_plan_fixture()
        with self.assertRaisesRegex(ValueError, 'invalid evidence or native plan contract'):
            match_native_update_plan(dict(row, provider_certificate_issued=True), plan)
        with self.assertRaisesRegex(ValueError, 'invalid evidence or native plan contract'):
            match_native_update_plan(row, dict(plan, authorizing=True))

    def attested_fixture(self):
        evidence = self.automatic()
        signed = self.repo / 'component-evidence.json'
        signed.write_text(json.dumps(evidence))
        bundle = self.repo / 'attestation-bundle.json'
        bundle.write_text('fixture only')
        return signed, bundle

    def verify_attested_fixture(self, signed, bundle, reject=False):
        real_run = subprocess.run
        calls = []
        def run(args, **kwargs):
            if args[:3] == ['gh', 'attestation', 'verify']:
                calls.append(args)
                if reject:
                    raise subprocess.CalledProcessError(1, args)
                return subprocess.CompletedProcess(args, 0, stdout=b'[]', stderr=b'')
            return real_run(args, **kwargs)
        with patch('tools.master_component_certification_intake.subprocess.run', side_effect=run):
            result = verify_attested_master_evidence(
                self.repo, self.repo, self.verdict, signed, bundle, master=self.master,
                verdict_digest=hashlib.sha256(self.verdict.read_bytes()).hexdigest())
        return result, calls

    def test_attested_consumer_verifies_every_subject_with_fixed_signer(self):
        signed, bundle = self.attested_fixture()
        result, calls = self.verify_attested_fixture(signed, bundle)
        self.assertEqual({Path(c[3]).name for c in calls},
                         {signed.name, self.verdict.name, self.package.name})
        for c in calls:
            self.assertEqual(c[c.index('--repo')+1], 'mad4bdigital-ai/WordPress')
            self.assertEqual(c[c.index('--signer-workflow')+1],
                             'mad4bdigital-ai/WordPress/.github/workflows/mad4b-release-verdict.yml')
            self.assertEqual(c[c.index('--source-ref')+1], 'refs/heads/master')
            self.assertEqual(c[c.index('--signer-digest')+1], self.source)
            self.assertIn('--deny-self-hosted-runners', c)
        self.assertTrue(result['attestation_observation']['signature_verified'])
        self.assertFalse(result['deployment_authorized'])

    def test_attested_consumer_rejects_failed_signature(self):
        signed, bundle = self.attested_fixture()
        with self.assertRaises(subprocess.CalledProcessError):
            self.verify_attested_fixture(signed, bundle, reject=True)

    def test_attested_consumer_rejects_forged_evidence_even_with_signature_stub(self):
        signed, bundle = self.attested_fixture()
        obj = json.loads(signed.read_text())
        obj['components'][self.slug]['provider_identity']['provider_certificate_issued'] = True
        signed.write_text(json.dumps(obj))
        with self.assertRaisesRegex(ValueError, 'signed evidence does not match'):
            self.verify_attested_fixture(signed, bundle)

    def test_attested_consumer_requires_regular_bundle(self):
        signed, bundle = self.attested_fixture()
        bundle.unlink()
        with self.assertRaisesRegex(ValueError, 'regular attestation inputs'):
            self.verify_attested_fixture(signed, bundle)

    def test_distribution_preserves_original_zip_and_signed_documents(self):
        signed, bundle = self.attested_fixture()
        packages = self.repo / 'distribution-input'
        packages.mkdir()
        (packages / self.package.name).write_bytes(self.package.read_bytes())
        dest = self.repo / 'distribution-output'
        real_run = subprocess.run
        def run(args, **kwargs):
            if args[:3] == ['gh', 'attestation', 'verify']:
                return subprocess.CompletedProcess(args, 0, stdout=b'[]', stderr=b'')
            return real_run(args, **kwargs)
        with patch('tools.master_component_certification_intake.subprocess.run', side_effect=run):
            result = prepare_distribution(self.repo, packages, self.verdict, signed, bundle, dest,
                master=self.master, verdict_digest=hashlib.sha256(self.verdict.read_bytes()).hexdigest())
        self.assertFalse(result['authorizing'])
        self.assertFalse(result['publication_performed'])
        self.assertFalse(result['deployment_authorized'])
        package = dest / result['components'][self.slug]['package_asset']
        self.assertEqual(package.read_bytes(), self.package.read_bytes())
        for name, digest in result['assets'].items():
            self.assertTrue(name.endswith(digest + '.zip'))
            self.assertEqual(hashlib.sha256((dest / name).read_bytes()).hexdigest(), digest)
        with zipfile.ZipFile(dest / result['evidence_asset']) as z:
            self.assertEqual(z.read('MAD4B-RELEASE-VERDICT.json'), self.verdict.read_bytes())
            self.assertEqual(z.read('component-evidence.json'), signed.read_bytes())
            self.assertEqual(z.read('attestation-bundle.json'), bundle.read_bytes())

    def test_published_distribution_roundtrip_and_tamper_rejection(self):
        signed, bundle = self.attested_fixture()
        packages = self.repo / 'published-input'
        packages.mkdir()
        (packages / self.package.name).write_bytes(self.package.read_bytes())
        dest = self.repo / 'published-output'
        real_run = subprocess.run
        def run(args, **kwargs):
            if args[:3] == ['gh', 'attestation', 'verify']:
                return subprocess.CompletedProcess(args, 0, stdout=b'[]', stderr=b'')
            return real_run(args, **kwargs)
        with patch('tools.master_component_certification_intake.subprocess.run', side_effect=run):
            result = prepare_distribution(self.repo, packages, self.verdict, signed, bundle, dest,
                master=self.master, verdict_digest=hashlib.sha256(self.verdict.read_bytes()).hexdigest())
            evidence = dest / result['evidence_asset']
            checked = inspect_distribution(self.repo, evidence, dest, master=self.master)
            self.assertTrue(checked['attestation_observation']['signature_verified'])
            self.assertEqual(checked['distribution_observation']['verified_original_packages'], 1)
            self.assertFalse(checked['distribution_observation']['native_offer_registration_performed'])
            self.assertFalse(checked['deployment_authorized'])
            package = dest / result['components'][self.slug]['package_asset']
            original = package.read_bytes()
            package.write_bytes(original + b'tampered')
            with self.assertRaisesRegex(ValueError, 'published original package digest mismatch'):
                inspect_distribution(self.repo, evidence, dest, master=self.master)
            package.write_bytes(original)
            evidence.write_bytes(evidence.read_bytes() + b'tampered')
            with self.assertRaisesRegex(ValueError, 'published evidence digest mismatch'):
                inspect_distribution(self.repo, evidence, dest, master=self.master)

    def test_distribution_never_overwrites_existing_destination(self):
        signed, bundle = self.attested_fixture()
        with self.assertRaisesRegex(ValueError, 'destination must be new'):
            prepare_distribution(self.repo, self.repo, self.verdict, signed, bundle, self.repo,
                master=self.master, verdict_digest=hashlib.sha256(self.verdict.read_bytes()).hexdigest())

    def test_historical_candidate_retrieves_original_runs_after_unrelated_master_change(self):
        self.discover()
        def run(run_id, workflow):
            return {'id': run_id, 'head_sha': self.source, 'head_branch': 'master',
                    'event': 'push', 'status': 'completed', 'conclusion': 'success',
                    'path': '.github/workflows/' + workflow,
                    'head_repository': {'full_name': 'mad4bdigital-ai/WordPress'}}
        def api(path):
            if path.startswith('actions/workflows/'):
                return [{'workflow_runs': [run(9, 'mad4b-release-verdict.yml')]}]
            self.assertEqual(path, 'actions/runs/1')
            return [run(1, 'mad4b-plugin-version-packages.yml')]
        calls = []
        def fetch(run_id, name, root):
            calls.append((run_id, name))
            if run_id == 9:
                (root / 'MAD4B-RELEASE-VERDICT.json').write_bytes(self.verdict.read_bytes())
            else:
                (root / self.package.name).write_bytes(self.package.read_bytes())
            return {'artifact_id': run_id, 'name': name, 'github_digest': 'sha256:' + 'a'*64}
        with patch('tools.master_component_certification_intake.github_api', side_effect=api), \
             patch('tools.master_component_certification_intake.fetch_historical_artifact', side_effect=fetch):
            result = historical_intake(self.repo, master=self.master)
        self.assertTrue(result['all_candidates_verified'], result)
        self.assertEqual(result['components'][self.slug]['handoff']['source_commit_sha'], self.source)
        self.assertEqual(len(calls), 2)
        self.assertFalse(result['deployment_authorized'])
        self.assertFalse(result['publication_performed'])

    def historical_export_fixture(self, *, verified=True):
        self.discover()
        def run(run_id, workflow):
            return {'id': run_id, 'head_sha': self.source, 'head_branch': 'master',
                    'event': 'push', 'status': 'completed', 'conclusion': 'success',
                    'path': '.github/workflows/' + workflow,
                    'head_repository': {'full_name': 'mad4bdigital-ai/WordPress'}}
        def api(path):
            if path.startswith('actions/workflows/'):
                return [{'workflow_runs': [run(9, 'mad4b-release-verdict.yml')]}]
            self.assertEqual(path, 'actions/runs/1')
            return [run(1, 'mad4b-plugin-version-packages.yml')]
        def fetch(run_id, name, root):
            if run_id == 9:
                (root / 'MAD4B-RELEASE-VERDICT.json').write_bytes(self.verdict.read_bytes())
            else:
                (root / self.package.name).write_bytes(self.package.read_bytes())
            return {'artifact_id': run_id, 'name': name, 'github_digest': 'sha256:' + 'a'*64,
                    'workflow_run_id': run_id, 'outer_digest_verified': verified}
        export = self.repo / 'historical-export'
        with patch('tools.master_component_certification_intake.github_api', side_effect=api), \
             patch('tools.master_component_certification_intake.fetch_historical_artifact', side_effect=fetch):
            result = historical_intake(self.repo, master=self.master, export_dir=export)
        return export, result

    def test_historical_export_refuses_unverified_outer_artifacts(self):
        export, result = self.historical_export_fixture(verified=False)
        self.assertFalse(result['all_candidates_verified'])
        self.assertEqual(list(export.iterdir()), [])
        row = result['components'][self.slug]
        self.assertEqual(row['state'], 'HISTORICAL_INTAKE_REJECTED')
        self.assertEqual(row['phase'], 'export')
        self.assertEqual(row['source_commit_sha'], self.source)
        self.assertEqual(row['version'], '1.0.1')
        self.assertIn('requires verified original outer artifacts', row['reason'])
        self.assertFalse(row['deployment_authorized'])

    def test_historical_intake_reports_exact_candidate_and_failed_phase(self):
        self.discover()
        with patch('tools.master_component_certification_intake.github_api',
                   return_value=[{'workflow_runs': []}]):
            result = historical_intake(self.repo, master=self.master)
        row = result['components'][self.slug]
        self.assertEqual(row['state'], 'HISTORICAL_INTAKE_REJECTED')
        self.assertEqual(row['phase'], 'verdict_run_lookup')
        self.assertEqual(row['source_commit_sha'], self.source)
        self.assertEqual(row['version'], '1.0.1')
        self.assertEqual(row['reason'], 'historical verdict run missing or ambiguous')
        self.assertFalse(result['all_candidates_verified'])
        self.assertFalse(row['deployment_authorized'])
        self.assertFalse(result['authorizing'])

    def test_historical_distribution_preserves_source_and_verifies_current_signer(self):
        export, result = self.historical_export_fixture()
        self.assertTrue(result['all_candidates_verified'], result)
        bundle = self.repo / 'historical-bundle.json'
        bundle.write_text('test fixture only')
        out = self.repo / 'historical-distribution'
        real_run = subprocess.run
        calls = []
        def run(args, **kwargs):
            if args[:3] == ['gh', 'attestation', 'verify']:
                calls.append(args)
                return subprocess.CompletedProcess(args, 0)
            return real_run(args, **kwargs)
        with patch('tools.master_component_certification_intake.subprocess.run', side_effect=run):
            report = prepare_historical_distribution(self.repo, export, bundle, out, master=self.master)
        self.assertEqual(len(calls), 3)
        for args in calls:
            self.assertEqual(args[args.index('--signer-digest')+1], self.master)
            self.assertEqual(args[args.index('--source-ref')+1], 'refs/heads/master')
            self.assertIn('--deny-self-hosted-runners', args)
        self.assertNotEqual(self.source, self.master)
        self.assertFalse(report['deployment_authorized'])
        self.assertFalse(report['publication_performed'])
        self.assertEqual(len(report['assets']), 2)
        for name, digest in report['assets'].items():
            self.assertEqual(hashlib.sha256((out / name).read_bytes()).hexdigest(), digest)
            self.assertIn(self.source, name)
            if name.startswith('mad4b-component-history-'):
                with zipfile.ZipFile(out / name) as z:
                    receipt = json.loads(z.read('historical-receipt.json'))
                    self.assertEqual(receipt['source_commit_sha'], self.source)
                    self.assertEqual(receipt['signer_master_sha'], self.master)
                    self.assertFalse(receipt['rebuilt'])
                    self.assertEqual(z.read('MAD4B-RELEASE-VERDICT.json'), self.verdict.read_bytes())
            else:
                self.assertEqual((out / name).read_bytes(), self.package.read_bytes())
        with self.assertRaisesRegex(ValueError, 'invalid historical distribution paths'):
            prepare_historical_distribution(self.repo, export, bundle, out, master=self.master)

    def test_catalog_observation_requires_exact_baseline_and_critical_bytes(self):
        identity, _ = self.native_plan_fixture()
        path = self.repo / 'wp-content/plugins/mad4b-site-control-plane/config/certified-providers.json'
        path.parent.mkdir(parents=True, exist_ok=True)
        def observe(rows):
            self.advance(path, json.dumps({'contract': 'mad4b.site-control-plane.certified-providers.v1',
                                            'providers': rows}).encode())
            return observe_first_party_catalog(self.repo, self.master, identity, self.package)
        self.assertEqual(observe({})['blockers'], ['provider_contract_missing'])
        asset = 'mad4b-component-' + self.slug + '-' + self.source + '-' + identity['archive_sha256'] + '.zip'
        row = {k: identity[k] for k in ('plugin_file', 'version', 'archive_sha256', 'archive_bytes')}
        row.update(archive=asset, certification_authority='first_party_master_release:' + self.source,
                   package_url='https://github.com/mad4bdigital-ai/WordPress/releases/download/mad4b-site-control-plane-update-channel/' + asset,
                   critical_files={'main.php': hashlib.sha256(self.data).hexdigest()})
        good = observe({self.slug: row})
        self.assertEqual(good['blockers'], [])
        self.assertTrue(good['baseline_metadata_matches'])
        self.assertTrue(good['critical_file_hashes_match'])
        self.assertFalse(good['provider_certificate_issued'])
        self.assertFalse(good['deployment_authorized'])
        self.assertFalse(good['authorizing'])
        self.assertEqual(observe({self.slug: dict(row, version='1.0.0')})['blockers'],
                         ['exact_version_profile_review_required'])
        self.assertIn('baseline_package_url_mismatch', observe({self.slug: dict(row, package_url='https://example.invalid/x.zip')})['blockers'])
        self.assertIn('critical_file_hash_mismatch', observe({self.slug: dict(row, critical_files={'main.php': 'a'*64})})['blockers'])
        self.assertIn('critical_file_inventory_missing', observe({self.slug: dict(row, critical_files={})})['blockers'])
        self.advance(path, b'{invalid json')
        self.assertEqual(observe_first_party_catalog(self.repo, self.master, identity, self.package)['blockers'], ['provider_catalog_invalid'])

    def test_permanent_historical_evidence_survives_unrelated_master_advance(self):
        export, result = self.historical_export_fixture()
        self.assertTrue(result['all_candidates_verified'], result)
        signer = self.master
        bundle = self.repo / 'attestation-bundle.json'
        bundle.write_text('test fixture only')
        out = self.repo / 'historical-distribution'
        real_run = subprocess.run
        calls = []
        def run(args, **kwargs):
            if args[:3] == ['gh', 'attestation', 'verify']:
                calls.append(args)
                return subprocess.CompletedProcess(args, 0)
            return real_run(args, **kwargs)
        with patch('tools.master_component_certification_intake.subprocess.run', side_effect=run):
            report = prepare_historical_distribution(self.repo, export, bundle, out, master=signer)
            evidence = next(out / name for name in report['assets'] if name.startswith('mad4b-component-history-'))
            (self.repo / 'unrelated.txt').write_text('unrelated Master advance')
            self.git('add', 'unrelated.txt')
            self.commit()
            master = self.git('rev-parse', 'HEAD')
            self.git('update-ref', 'refs/remotes/origin/master', master)
            self.master = master
            identity, native = self.native_plan_fixture()
            inspection = inspect_historical_distribution(self.repo, evidence, out, master=master, native_plan=native)
            self.assertEqual(inspection['provider_identity'], identity)
            self.assertFalse(inspection['provider_catalog_observation']['authorizing'])
            self.assertEqual(inspection['provider_catalog_observation']['blockers'], ['provider_catalog_unavailable'])
            comparison = inspection['native_update_plan_comparison']
            self.assertTrue(comparison['artifact_matches'])
            self.assertFalse(comparison['deployment_authorized'])
            blocked = match_native_update_plan(identity, dict(native, eligible=False, blockers=['wordpress_update_offer_missing']))
            self.assertEqual(blocked['channel_state'], 'native_update_offer_missing')
            self.assertFalse(blocked['native_plan_eligible'])
        self.assertEqual(inspection['signer_master_sha'], signer)
        self.assertEqual(inspection['observed_master_sha'], master)
        self.assertEqual(inspection['source_commit_sha'], self.source)
        self.assertTrue(inspection['signature_verified'])
        self.assertFalse(inspection['deployment_authorized'])
        self.assertFalse(inspection['provider_certificate_issued'])
        self.assertEqual(len(calls), 6)
        self.assertEqual(calls[-1][calls[-1].index('--signer-digest')+1], signer)
        package_asset = out / inspection['package_asset']
        package_asset.write_bytes(b'tampered')
        with self.assertRaisesRegex(ValueError, 'original historical package digest mismatch'):
            inspect_historical_distribution(self.repo, evidence, out, master=master)
        evidence.write_bytes(b'tampered')
        with self.assertRaisesRegex(ValueError, 'historical evidence asset digest mismatch'):
            inspect_historical_distribution(self.repo, evidence, out, master=master)

    def test_historical_distribution_rejects_forged_receipt_even_with_signature_stub(self):
        export, result = self.historical_export_fixture()
        self.assertTrue(result['all_candidates_verified'], result)
        bundle = self.repo / 'historical-bundle.json'
        bundle.write_text('test fixture only')
        receipt_path = export / self.slug / 'historical-receipt.json'
        receipt = json.loads(receipt_path.read_text())
        receipt['handoff']['archive_sha256'] = '0'*64
        receipt_path.write_text(json.dumps(receipt))
        real_run = subprocess.run
        def run(args, **kwargs):
            if args[:3] == ['gh', 'attestation', 'verify']:
                return subprocess.CompletedProcess(args, 0)
            return real_run(args, **kwargs)
        out = self.repo / 'historical-distribution'
        with patch('tools.master_component_certification_intake.subprocess.run', side_effect=run):
            with self.assertRaisesRegex(ValueError, 'historical receipt differs'):
                prepare_historical_distribution(self.repo, export, bundle, out, master=self.master)
        self.assertFalse(out.exists())

    def test_historical_workflow_rejects_wrong_branch_or_event(self):
        row = {'id': 1, 'head_sha': self.source, 'head_branch': 'master',
               'event': 'push', 'status': 'completed', 'conclusion': 'success',
               'path': '.github/workflows/mad4b-release-verdict.yml',
               'head_repository': {'full_name': 'mad4bdigital-ai/WordPress'}}
        self.assertEqual(exact_historical_run(row, self.source, 'mad4b-release-verdict.yml'), 1)
        for key, value in (('head_branch', 'other'), ('event', 'pull_request'),
                           ('conclusion', 'failure'), ('head_sha', '0'*40),
                           ('path', '.github/workflows/other.yml')):
            with self.subTest(key=key), self.assertRaisesRegex(ValueError, 'historical workflow identity'):
                exact_historical_run(dict(row, **{key: value}), self.source, 'mad4b-release-verdict.yml')

    def test_historical_artifact_verifies_outer_bytes_before_reading_members(self):
        import io
        archive = io.BytesIO()
        with zipfile.ZipFile(archive, 'w') as z:
            z.writestr('plugins/' + self.package.name, self.package.read_bytes())
        raw = archive.getvalue()
        root = self.repo / 'historical-download'
        root.mkdir()
        meta = {'id': 21, 'name': 'exact-artifact', 'expired': False,
                'digest': 'sha256:' + hashlib.sha256(raw).hexdigest()}
        def fetch(args, **kwargs):
            self.assertEqual(args, ['gh', 'api', 'repos/mad4bdigital-ai/WordPress/actions/artifacts/21/zip'])
            kwargs['stdout'].write(raw)
            return subprocess.CompletedProcess(args, 0)
        with patch('tools.master_component_certification_intake.github_api',
                   return_value=[{'artifacts': [meta]}]), patch(
                   'tools.master_component_certification_intake.subprocess.run', side_effect=fetch):
            result = fetch_historical_artifact(1, 'exact-artifact', root)
        self.assertTrue(result['outer_digest_verified'])
        self.assertEqual((root / 'plugins' / self.package.name).read_bytes(), self.package.read_bytes())
        bad = self.repo / 'historical-bad'
        bad.mkdir()
        with patch('tools.master_component_certification_intake.github_api',
                   return_value=[{'artifacts': [dict(meta, digest='sha256:' + '0'*64)]}]), patch(
                   'tools.master_component_certification_intake.subprocess.run', side_effect=fetch):
            with self.assertRaisesRegex(ValueError, 'outer artifact digest mismatch'):
                fetch_historical_artifact(1, 'exact-artifact', bad)
        self.assertEqual(list(bad.iterdir()), [])

    def test_historical_artifact_rejects_unsafe_member_even_with_matching_digest(self):
        import io
        archive = io.BytesIO()
        with zipfile.ZipFile(archive, 'w') as z:
            z.writestr('../outside.zip', b'fixture')
        raw = archive.getvalue()
        root = self.repo / 'historical-unsafe'
        root.mkdir()
        meta = {'id': 22, 'name': 'exact-artifact', 'expired': False,
                'digest': 'sha256:' + hashlib.sha256(raw).hexdigest()}
        def fetch(args, **kwargs):
            kwargs['stdout'].write(raw)
            return subprocess.CompletedProcess(args, 0)
        with patch('tools.master_component_certification_intake.github_api',
                   return_value=[{'artifacts': [meta]}]), patch(
                   'tools.master_component_certification_intake.subprocess.run', side_effect=fetch):
            with self.assertRaisesRegex(ValueError, 'unsafe historical artifact member'):
                fetch_historical_artifact(1, 'exact-artifact', root)
        self.assertEqual(list(root.iterdir()), [])
        self.assertFalse((self.repo / 'outside.zip').exists())

    def test_original_retrieval_roundtrip(self):
        self.observe()
        dest = self.repo / 'retrieved'
        def download_original(run_id, name, root):
            self.assertEqual(run_id, 1)
            self.assertEqual(name, 'mad4b-changed-plugin-packages-' + self.source)
            (root / self.package.name).write_bytes(self.package.read_bytes())
        with patch('tools.master_component_certification_intake.download', download_original):
            self.assertEqual(retrieve_master_packages(self.verdict, dest), 1)
        result = prepare_all(self.repo, dest, self.verdict, master=self.master,
                             verdict_digest=hashlib.sha256(self.verdict.read_bytes()).hexdigest())
        self.assertEqual(set(result['components']), {self.slug})
        self.assertEqual((dest / self.package.name).read_bytes(), self.package.read_bytes())

    def test_original_retrieval_rejects_invalid_run(self):
        self.observe()
        self.v['component_release_evidence'][self.slug]['workflow_run_id'] = 0
        self.verdict.write_text(json.dumps(self.v))
        with patch('tools.master_component_certification_intake.download') as fetch:
            with self.assertRaisesRegex(ValueError, 'invalid component retrieval'):
                retrieve_master_packages(self.verdict, self.repo / 'bad')
            fetch.assert_not_called()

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
