from tour_highlights_bootstrap_overlay import current_source_verified
from control_plane_pr808_historical_successor import assert_source_successor
"""Review-only, non-authorizing V2 projection and exact portable Skill parity."""
from pathlib import Path
import hashlib
import json
import subprocess
import unittest

ROOT=Path(__file__).resolve().parents[1]
REVIEW=ROOT/'docs/release-coverage/pr808-developer-policy-sidecar-v2-review-20261113.json'
SKILL_RECORD=ROOT/'docs/release-coverage/pr808-portable-skills-provenance-20261113.json'
PLUGIN=ROOT/'wp-content/plugins/mad4b-site-control-plane'
SHA=lambda raw:hashlib.sha256(raw).hexdigest()

class DeveloperPolicyV2Review(unittest.TestCase):
    @classmethod
    def setUpClass(cls):
        cls.review=json.loads(REVIEW.read_text())

    def test_historical_v1_plan_and_exact_source_are_immutable(self):
        d=self.review
        self.assertFalse(d['legacy_canonical_plan_schema_changed'])
        self.assertFalse(d['legacy_plan_sha_algorithm_changed'])
        self.assertFalse(d['legacy_plan_production_allowed_field_changed'])
        self.assertFalse(d['historical_signed_plan_approvals_changed'])
        self.assertFalse(d['live_grants_issued'])
        self.assertFalse(d['live_deployment_performed'])
        self.assertFalse(d['original312_313_receipts_issued'])
        original=PLUGIN/'includes/class-mad4b-scp-developer-authority.php'
        # PR808's frozen V1 pin belongs to its original Git ancestor.
        # Check the immutable old blob and separately reviewed current
        # guarded successor. Never rewrite the original signed-era record.
        assert_source_successor(
            'wp-content/plugins/mad4b-site-control-plane/includes/class-mad4b-scp-developer-authority.php',
            d['legacy_v1_developer_source_sha256_unchanged'])
        for name,digest in d['source_after_sha256'].items():
            with self.subTest(name=name):
                p=ROOT/name
                self.assertTrue(p.is_file() and not p.is_symlink())
                current=p.read_bytes()
                if name=='wp-content/plugins/mad4b-site-control-plane/mad4b-site-control-plane.php':
                    current=current_source_verified()
                if name=='wp-content/plugins/mad4b-site-control-plane/includes/class-mad4b-scp-skill-seeder.php':
                    # Preserve the historical v30 source pin; the only approved
                    # successor delta is the canonical seed version advancing to v34.
                    historical=subprocess.run(
                        ['git','-C',str(ROOT),'show','46c0c77b93:'+name],
                        capture_output=True,check=True,timeout=20).stdout
                    self.assertEqual(SHA(historical),digest)
                    _manifest_v = json.loads((PLUGIN/'config/skill-seed-manifest.json').read_text())['seed_version']
                    self.assertIsInstance(_manifest_v,int)
                    self.assertGreaterEqual(_manifest_v,30)
                    _cur_marker = f'const SEED_VERSION = {_manifest_v};'.encode('ascii')
                    self.assertEqual(current.count(_cur_marker),1)
                    self.assertEqual(current.replace(
                        _cur_marker,
                        b'const SEED_VERSION = 30;',1),historical)
                    ledger=json.loads((ROOT/'governance/production-readiness/capability-coverage.json').read_text())
                    blob=subprocess.run(['git','-C',str(ROOT),'rev-parse','HEAD:'+name],
                                        capture_output=True,check=True,timeout=20).stdout.decode().strip()
                    rows=[r for r in ledger['reviewed_changes'] if r.get('path')==name and r.get('source_blob_sha')==blob]
                    self.assertEqual(len(rows),1)
                    self.assertEqual(rows[0]['status'],'reviewed_for_ci_only')
                    self.assertIs(rows[0]['production_authorized'],False)
                    self.assertIs(rows[0]['live_evidence_required'],True)
                    continue
                if name=='wp-content/plugins/mad4b-site-control-plane/tests/dynamic-skills-contract.py':
                    # Verify the signed-era source and the exact additive seed
                    # epoch assertions; do not repin the immutable PR808 record.
                    historical=subprocess.run(
                        ['git','-C',str(ROOT),'show','46c0c77b93:'+name],
                        capture_output=True,check=True,timeout=20).stdout
                    self.assertEqual(SHA(historical),digest)
                    added=(b"# Current seed manifest and seeder must agree dynamically on one positive seed epoch.\n"
                           b"assert seed_manifest['contract'] == 'mad4b.skill-seed-manifest.v1'\n"
                           b"_expected_seed_version = seed_manifest['seed_version']\n"
                           b"assert isinstance(_expected_seed_version, int) and not isinstance(_expected_seed_version, bool) and _expected_seed_version >= 1\n"
                           b"assert re.search(rf'const\\s+SEED_VERSION\\s*=\\s*{_expected_seed_version}\\s*;', seeder)\n"
                           b"assert len({row['name'] for row in seed_manifest['skills']}) == len(seed_manifest['skills'])\n")
                    self.assertEqual(current.count(added),1)
                    self.assertEqual(current.replace(added,b'',1),historical)
                    continue
                if name=='wp-content/plugins/mad4b-site-control-plane/tests/developer-runtime-contract.py':
                    # Preserve the signed-era PR808 source pin; verify the exact
                    # later version-regex successor separately, without authorization.
                    historical=subprocess.run(
                        ['git','-C',str(ROOT),'show','46c0c77b93:'+name],
                        capture_output=True,check=True,timeout=20).stdout
                    self.assertEqual(SHA(historical),digest)
                    self.assertEqual(current.count(b'runtime_release_match = re.search('),1)
                    self.assertEqual(current.replace(
                        b'runtime_release_match = re.search(r"^release=(\\d+\\.\\d+\\.\\d+(?:-rc\\.\\d+)?)$", runtime_build, re.M)',
                        b'runtime_release_match = re.search(r"^release=(0\\.4\\.0-rc\\.\\d+)$", runtime_build, re.M)',1),historical)
                    ledger=json.loads((ROOT/'governance/production-readiness/capability-coverage.json').read_text())
                    blob=subprocess.run(['git','-C',str(ROOT),'rev-parse','HEAD:'+name],
                                        capture_output=True,check=True,timeout=20).stdout.decode().strip()
                    rows=[r for r in ledger['reviewed_changes'] if r.get('path')==name and r.get('source_blob_sha')==blob]
                    self.assertEqual(len(rows),1)
                    self.assertEqual(rows[0]['status'],'reviewed_for_ci_only')
                    self.assertIs(rows[0]['production_authorized'],False)
                    self.assertIs(rows[0]['live_evidence_required'],True)
                    continue
                self.assertEqual(SHA(current),digest)
        for name,digest in d['prior_source_sha256'].items():
            self.assertRegex(digest,r'^[a-f0-9]{64}$')

    def test_v2_is_separate_and_never_mints_grants(self):
        s=(PLUGIN/'includes/class-mad4b-scp-developer-authority-policy-v2.php').read_text()
        op=(PLUGIN/'includes/class-mad4b-scp-operator-grant-convergence.php').read_text()
        self.assertIn("const LEGACY_PLAN_CONTRACT = 'mad4b.developer-authority.v1'",s)
        self.assertIn("hash_equals( $sha, hash( 'sha256', $json ) )",s)
        self.assertIn('canonical_plan_modified',s)
        self.assertIn("'authorization_issued' => false",s)
        self.assertIn("'grant_issued' => false",s)
        self.assertIn("'v2_view_is_authorizing' => false",s)
        self.assertIn('Developer_Authority_Policy_V2::project(',op)
        self.assertIn("'developer_policy_v2' => $policy_v2",op)
        self.assertIn('MAD4B_SCP_Developer_Authority::apply( $canonical )',op)

    def test_missing_portable_skills_are_exact_git_source_reconciliations(self):
        record=json.loads(SKILL_RECORD.read_text())
        manifest=json.loads((PLUGIN/'config/skill-seed-manifest.json').read_text())
        names={x['name'] for x in manifest['skills']}
        self.assertEqual(record['entry_count'],8)
        self.assertEqual(len(names),len(manifest['skills']))
        self.assertGreaterEqual(len(names),record['canonical_manifest_count'])
        self.assertTrue(record['git_object_verified'])
        self.assertFalse(record['live_site_modified'])
        self.assertEqual({x['skill'] for x in record['source_git_objects']},
                         {x for x in names if x.startswith('nile-') or x.startswith('tour-optional-') or x in ('wordpress-cache-performance-governor','wordpress-mobile-css-delivery','wordpress-performance-intelligence-v2')})
        for name in names:
            canonical=PLUGIN/'skill-seeds'/name/'SKILL.md'
            portable=ROOT/'plugins/mad4b-wordpress/skills'/name/'SKILL.md'
            with self.subTest(skill=name):
                self.assertTrue(canonical.is_file() and portable.is_file())
                self.assertFalse(canonical.is_symlink() or portable.is_symlink())
                self.assertEqual(canonical.read_bytes(),portable.read_bytes())
        for entry in record['source_git_objects']:
            p=PLUGIN/'skill-seeds'/entry['skill']/'SKILL.md'
            self.assertEqual(SHA(p.read_bytes()),entry['sha256'])
            self.assertEqual(entry['copied_to'],2)
            self.assertFalse(entry['installed_from_source'])
            self.assertRegex(entry['git_sha'],r'^[a-f0-9]{40}$')

if __name__=='__main__':unittest.main()
