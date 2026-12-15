import json
import subprocess
import tempfile
import unittest
from pathlib import Path
import sys
sys.path.insert(0, str(Path(__file__).resolve().parents[1] / 'tools'))
from repository_branch_inventory import Inventory
from repository_qualification_plan import qualification_plan, package_reference, COVERAGE, blob


class QualificationPlanTests(unittest.TestCase):
    def setUp(self):
        self.tmp = tempfile.TemporaryDirectory()
        self.addCleanup(self.tmp.cleanup)
        self.root = Path(self.tmp.name)
        self.git('init', '-b', 'master')
        self.git('config', 'user.email', 'fixture@example.invalid')
        self.git('config', 'user.name', 'Fixture')
        self.plugin('provider')
        self.plugin('consumer', 'provider')
        self.plugin('unrelated')
        self.put('tests/provider.py', 'print("fixture")\n')
        self.save('baseline')
        self.inv = Inventory(str(self.root))

    def git(self, *args):
        return subprocess.check_output(['git', '-C', str(self.root), *args], stderr=subprocess.STDOUT).decode().strip()

    def put(self, path, content):
        file = self.root / path
        file.parent.mkdir(parents=True, exist_ok=True)
        file.write_text(content)

    def plugin(self, slug, requires='', version='1.0.0'):
        self.put('wp-content/plugins/' + slug + '/main.php',
                 '<?php\n/*\n * Plugin Name: ' + slug + '\n * Version: ' + version +
                 ('\n * Requires Plugins: ' + requires if requires else '') + '\n */\n')

    def save(self, msg):
        self.git('add', '-A')
        self.git('commit', '-m', msg)
        return self.git('rev-parse', 'HEAD')

    def test_incremental_plan_uses_original_release_set_and_keeps_ci(self):
        path = 'wp-content/plugins/provider/main.php'
        original = self.inv.commit('HEAD')
        self.put(COVERAGE, json.dumps({'reviewed_changes': [{'path': path,
            'source_blob_sha': blob(self.inv, original, path), 'status': 'reviewed_for_ci_only',
            'regression_tests': ['tests/provider.py']}]}))
        base = self.save('review map')
        self.plugin('provider', version='1.0.1')
        head = self.save('provider update')
        result = qualification_plan(self.inv, base, head)
        rows = {r['plugin']: r for r in result['components']}
        self.assertEqual(set(rows), {'provider', 'consumer'})
        self.assertEqual(rows['provider']['package_action'], 'ORIGINAL_PACKAGE_QUALIFICATION_REQUIRED')
        self.assertEqual(rows['consumer']['package_action'], 'EXISTING_PACKAGE_AND_DEPENDENCY_REVALIDATION_REQUIRED')
        self.assertIn('unrelated', result['outside_observed_impact'])
        self.assertTrue(result['mandatory_ci_unchanged'])
        self.assertEqual(result['tests_skipped'], [])
        self.assertFalse(result['release_authorized'])
        self.assertEqual(result['regression_mapping'][0]['tests'][0]['path'], 'tests/provider.py')
        self.assertFalse(result['regression_mapping'][0]['tests'][0]['pass_verified'])
        self.assertEqual(result['plan_sha256'], qualification_plan(self.inv, base, head)['plan_sha256'])

    def test_registry_pin_is_not_package_verification(self):
        sha = self.inv.commit('HEAD')
        row = {'source_tree': self.inv.plugin(sha, 'provider')['tree'],
               'source_version': '1.0.0', 'entry_path': 'wp-content/plugins/provider/main.php'}
        record = {'id': 'provider', 'repository': 'mad4bdigital-ai/WordPress',
                  'plugin_file': 'provider/main.php', 'plugin_subdirectory': 'wp-content/plugins/provider',
                  'build_contract': 'github-master-package.v1', 'review_state': 'source_reviewed_artifact_pending',
                  'candidate_state': 'REVIEW_ONLY_SOURCE_PINNED', 'candidate_source_commit_sha': sha,
                  'candidate_artifact_version': '1.0.0', 'candidate_archive_sha256': 'a'*64}
        result = package_reference(self.inv, sha, sha, 'provider', row, record)
        self.assertEqual(result['state'], 'EXACT_SOURCE_MATCH_ARCHIVE_VERIFICATION_REQUIRED')
        self.assertTrue(result['official_master_intake_required'])
        self.assertFalse(result['archive_verified'])
        self.assertFalse(result['package_reuse_authorized'])
        row['source_version'] = '1.0.1'
        self.assertEqual(package_reference(self.inv, sha, sha, 'provider', row, record)['state'],
                         'SOURCE_OR_VERSION_CHANGED')

    def test_previous_literal_consumer_stays_in_qualification_scope(self):
        self.put('wp-content/plugins/provider/feature.php', '<?php\nclass MAD4B_Fixture_Provider {}\n')
        self.plugin('consumer')
        self.put('wp-content/plugins/consumer/use.php', '<?php\nMAD4B_Fixture_Provider::run();\n')
        base = self.save('original lexical consumer')
        # Delete the provider class, leaving the unchanged consumer with an
        # unresolved reference in the new source graph.
        self.put('wp-content/plugins/provider/feature.php', '<?php\n// removed provider\n')
        head = self.save('removed provider declaration')
        result = qualification_plan(self.inv, base, head)
        rows = {r['plugin']: r for r in result['components']}
        self.assertEqual(rows['consumer']['scope'], 'DEPENDENT')
        self.assertFalse(rows['consumer']['live_compatibility_verified'])
        self.assertEqual(len(result['baseline_dependency_observation_sha256']), 64)

    def test_divergent_baseline_cannot_be_release_plan(self):
        base = self.inv.commit('HEAD')
        self.git('branch', 'other')
        self.put('master.txt', 'master')
        master = self.save('master change')
        self.git('checkout', 'other')
        self.put('other.txt', 'other')
        head = self.save('other change')
        with self.assertRaises(subprocess.CalledProcessError):
            qualification_plan(self.inv, master, head)


if __name__ == '__main__':
    unittest.main()
