import json
import subprocess
import tempfile
import unittest
from pathlib import Path
import sys
sys.path.insert(0, str(Path(__file__).resolve().parents[1] / 'tools'))
from repository_branch_inventory import Inventory
from repository_retirement_review import retirement_report, SOURCE_REGISTRY


class RetirementReviewTests(unittest.TestCase):
    def setUp(self):
        temp = tempfile.TemporaryDirectory()
        self.addCleanup(temp.cleanup)
        self.root = Path(temp.name)
        self.git('init', '-b', 'master')
        self.git('config', 'user.email', 'fixture@example.invalid')
        self.git('config', 'user.name', 'Fixture')
        for name in ('legacy', 'replacement', 'consumer'):
            dependency = '\n * Requires Plugins: legacy' if name == 'consumer' else ''
            self.put('wp-content/plugins/' + name + '/main.php',
                     '<?php\n/*\n * Plugin Name: ' + name + '\n * Version: 1.0.0' + dependency + '\n */\n')
        self.put(SOURCE_REGISTRY, json.dumps({'contract': 'mad4b.cross-plugin-sources.v1', 'sources': [
            {'id': 'legacy', 'repository': 'mad4bdigital-ai/WordPress',
             'plugin_subdirectory': 'wp-content/plugins/legacy', 'review_state': 'legacy_retirement_pending',
             'replacement_source_id': 'replacement'},
            {'id': 'replacement', 'repository': 'mad4bdigital-ai/WordPress',
             'plugin_subdirectory': 'wp-content/plugins/replacement', 'plugin_file': 'replacement/main.php',
             'review_state': 'source_reviewed_artifact_pending', 'package_certification': 'pending'}]}))
        self.save('baseline')
        self.git('branch', 'represented')
        self.git('branch', 'candidate')
        self.inv = Inventory(str(self.root))

    def git(self, *args):
        return subprocess.check_output(['git', '-C', str(self.root), *args], stderr=subprocess.STDOUT).decode().strip()

    def put(self, path, value):
        file = self.root / path
        file.parent.mkdir(parents=True, exist_ok=True)
        file.write_text(value)

    def save(self, msg):
        self.git('add', '-A')
        self.git('commit', '-m', msg)

    def report(self):
        return retirement_report(self.inv, 'master', self.inv.refs())

    def test_pending_replacement_and_consumer_remain(self):
        report = self.report()
        row = report['legacy_plugins'][0]
        self.assertEqual(row['observed_consumers']['declared_or_literal_consumers'], ['consumer'])
        self.assertIn('REPLACEMENT_PACKAGE_CERTIFICATION_PENDING', row['gaps'])
        self.assertIn('LEGACY_CONSUMERS_REMAIN_OBSERVED', row['gaps'])
        self.assertFalse(row['retirement_authorized'])
        self.assertEqual(report['removed_plugins'], [])
        self.assertEqual(report['report_sha256'], self.report()['report_sha256'])

    def test_branch_unique_changes_and_ancestor_preserved(self):
        self.git('checkout', 'candidate')
        self.put('unique.txt', 'unique')
        self.save('candidate only')
        self.git('checkout', 'master')
        self.put('new.txt', 'new master')
        self.save('master update')
        report = self.report()
        rows = {r['ref']: r for r in report['branches']}
        self.assertEqual(rows['refs/heads/candidate']['decision'], 'UNREPRESENTED_SOURCE_RETAIN')
        self.assertEqual(rows['refs/heads/represented']['decision'], 'SOURCE_HISTORY_REVIEW_CANDIDATE')
        self.assertEqual(rows['refs/heads/master']['decision'], 'BASELINE_OR_ALIAS_RETAIN')
        self.assertFalse(any(r['retirement_authorized'] for r in rows.values()))
        self.assertEqual(self.git('status', '--porcelain'), '')

    def test_duplicate_source_does_not_admit_removal(self):
        raw = (self.root / 'wp-content/plugins/replacement/main.php').read_text()
        self.put('wp-content/plugins/duplicate/main.php', raw)
        self.save('duplicate')
        row = self.report()['duplicate_plugin_trees'][0]
        self.assertEqual(row['plugins'], ['duplicate', 'replacement'])
        self.assertFalse(row['retirement_authorized'])

    def test_missing_registry_is_unknown(self):
        (self.root / SOURCE_REGISTRY).unlink()
        self.save('missing registry')
        report = self.report()
        self.assertFalse(report['source_registry_observed'])
        self.assertFalse(report['retirement_authorized'])


if __name__ == '__main__':
    unittest.main()
