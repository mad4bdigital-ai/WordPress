import subprocess
import tempfile
import unittest
from pathlib import Path
import sys
sys.path.insert(0, str(Path(__file__).resolve().parents[1] / 'tools'))
from repository_branch_inventory import Inventory


class BranchInventoryTests(unittest.TestCase):
    def setUp(self):
        self.tmp = tempfile.TemporaryDirectory()
        self.addCleanup(self.tmp.cleanup)
        self.root = Path(self.tmp.name)
        self.git('init', '-b', 'master')
        self.git('config', 'user.email', 'fixture@example.invalid')
        self.git('config', 'user.name', 'Fixture')
        self.put('wp-content/plugins/example/custom.php', '<?php\n/*\n * Plugin Name: Example\n * Version: 1.0.0\n */\n')
        self.put('common.txt', 'base')
        self.save('base')
        self.git('branch', 'candidate')
        self.inv = Inventory(str(self.root))

    def git(self, *args):
        return subprocess.check_output(['git', '-C', str(self.root), *args], stderr=subprocess.STDOUT).decode().strip()

    def put(self, path, content):
        file = self.root / path
        file.parent.mkdir(parents=True, exist_ok=True)
        file.write_text(content)

    def save(self, message):
        self.git('add', '-A')
        self.git('commit', '-m', message)

    def report(self):
        return self.inv.report('master', {'candidate': self.inv.commit('candidate')})['branches']['candidate']

    def test_ancestor_and_read_only(self):
        self.assertEqual(self.report()['state'], 'ANCESTOR_MERGED')
        self.assertFalse(self.report()['retirement_authorized'])
        self.assertEqual(self.git('status', '--porcelain'), '')

    def test_conflict_unique_and_plugin_header_discovery(self):
        self.put('common.txt', 'master')
        self.save('master change')
        self.git('checkout', 'candidate')
        self.put('common.txt', 'branch')
        self.put('wp-content/plugins/example/custom.php', '<?php\n/*\n * Plugin Name: Example\n * Version: 1.0.1\n */\n')
        self.save('candidate change')
        row = self.report()
        self.assertEqual(row['state'], 'REVIEW_REQUIRED')
        self.assertEqual({p['state'] for p in row['paths']}, {'CANDIDATE_ONLY', 'DIVERGENT_CONTENT'})
        self.assertEqual(row['plugins']['example']['branch']['headers'][0]['version'], '1.0.1')
        self.assertEqual(row['plugins']['example']['master']['headers'][0]['version'], '1.0.0')
        self.assertFalse(row['authorizing'])

    def test_identical_delta_not_retirement_permission(self):
        self.git('checkout', 'candidate')
        self.put('new.txt', 'same')
        self.save('branch change')
        self.git('checkout', 'master')
        self.put('new.txt', 'same')
        self.put('master-only.txt', 'keep')
        self.save('independent master change')
        row = self.report()
        self.assertEqual(row['state'], 'BRANCH_DELTA_REPRESENTED')
        self.assertFalse(row['retirement_authorized'])

    def test_plugin_census_single_file_and_unknown_entrypoint(self):
        self.put('wp-content/plugins/single.php', '<?php\n/*\n * Plugin Name: Single\n * Version: 2.0.0\n */\n')
        self.put('wp-content/plugins/unknown/data.json', '{}')
        self.save('more plugins')
        report = self.inv.report('master', self.inv.refs())
        self.assertEqual(report['base_plugins']['single.php']['headers'][0]['version'], '2.0.0')
        self.assertEqual(report['base_plugins']['unknown']['headers'], [])
        self.assertIn('refs/heads/master', report['branches'])

    def test_exact_tree_equivalence_and_mu_theme_scope(self):
        self.git('checkout', 'candidate')
        self.put('wp-content/mu-plugins/owner.php', '<?php')
        self.put('wp-content/themes/brand/style.css', 'body {}')
        self.save('branch content')
        self.git('checkout', 'master')
        self.put('wp-content/mu-plugins/owner.php', '<?php')
        self.put('wp-content/themes/brand/style.css', 'body {}')
        self.save('master equivalent')
        row = self.report()
        self.assertEqual(row['state'], 'EXACT_TREE_EQUIVALENT')
        self.assertEqual({p['scope'] for p in row['paths']}, {'mu-plugin', 'theme'})

    def test_shallow_repository_refused(self):
        self.put('common.txt', 'new')
        self.save('second commit')
        with tempfile.TemporaryDirectory() as temp:
            subprocess.check_output(['git', 'clone', '--depth', '1', self.root.as_uri(), temp], stderr=subprocess.STDOUT)
            with self.assertRaisesRegex(ValueError, 'Complete Git history'):
                Inventory(temp).report('master', {})

    def plugin_header(self, slug, requires=''):
        self.put('wp-content/plugins/' + slug + '/main.php',
                 '<?php\n/*\n * Plugin Name: ' + slug + '\n * Version: 1.0.0\n * Requires Plugins: ' + requires + '\n */\n')

    def test_transitive_dependency_and_removed_edge_impact(self):
        self.plugin_header('provider')
        self.plugin_header('middle', 'provider')
        self.plugin_header('consumer', 'middle')
        self.save('dependency chain')
        self.git('branch', '-f', 'candidate')
        self.git('checkout', 'candidate')
        self.put('wp-content/plugins/provider/data.php', '<?php // changed')
        self.plugin_header('middle')
        self.save('change provider and remove dependency')
        impact = self.report()['change_impact']
        self.assertEqual(impact['declared_impacted_plugins'], ['consumer', 'middle', 'provider'])
        self.assertIn('plugin:consumer', impact['snapshots']['base']['declared_impacted'])
        self.assertFalse(impact['dependency_coverage_complete'])
        self.assertFalse(impact['authorizing'])

    def test_cycles_missing_and_ambiguous_dependencies(self):
        self.plugin_header('a', 'b, outside, bad/path')
        self.plugin_header('b', 'a')
        self.plugin_header('duplicate')
        self.put('wp-content/plugins/duplicate/other.php', '<?php\n/*\n * Plugin Name: Duplicate\n */')
        self.plugin_header('c', 'duplicate')
        self.save('cycle and unknowns')
        self.git('branch', '-f', 'candidate')
        self.git('checkout', 'candidate')
        self.put('wp-content/plugins/a/changed.php', '<?php')
        self.save('changed cycle')
        impact = self.report()['change_impact']
        self.assertEqual(impact['snapshots']['head']['cycles'], [['plugin:a', 'plugin:b']])
        self.assertEqual(impact['declared_impacted_plugins'], ['a', 'b'])
        reasons = {g['reason'] for g in impact['snapshots']['head']['gaps']}
        self.assertEqual(reasons, {'INVALID_DECLARED_DEPENDENCY', 'ENTRYPOINT_MISSING_OR_AMBIGUOUS',
                                   'DEPENDENCY_NOT_IN_SOURCE_OR_AMBIGUOUS'})

    def test_deep_chain_has_no_fixed_depth(self):
        self.plugin_header('p0')
        for i in range(1, 90):
            self.plugin_header('p' + str(i), 'p' + str(i - 1))
        self.save('deep chain')
        self.git('branch', '-f', 'candidate')
        self.git('checkout', 'candidate')
        self.put('wp-content/plugins/p0/data.php', '<?php')
        self.save('root change')
        self.assertEqual(len(self.report()['change_impact']['declared_impacted_plugins']), 90)

    def test_architecture_candidates_remain_distinct_and_exact(self):
        self.plugin_header('consumer')
        self.plugin_header('downstream', 'consumer')
        self.save('consumer chain')
        self.git('branch', '-f', 'candidate')
        self.git('checkout', 'candidate')
        self.put('wp-content/plugins/example/custom.php', '<?php\n/*\n * Plugin Name: Example\n * Version: 1.0.1\n */')
        self.save('candidate change')
        head = self.inv.commit('candidate')
        a = 'source_file:wp-content/plugins/example/custom.php'
        b = 'source_file:wp-content/plugins/consumer/call.php'
        graph = {'contract': 'mad4b.architecture.evidence-graph.v1', 'source_commit': head,
                 'transfer_authorized': False, 'nodes': [{'id': a}, {'id': b}],
                 'edges': [{'source': b, 'target': a, 'relation': 'CALLS_CANDIDATE'}]}
        row = self.inv.report('master', {'candidate': head}, {head: graph})['branches']['candidate']['change_impact']
        self.assertEqual(row['declared_impacted_plugins'], ['example'])
        self.assertEqual(row['candidate_impacted_plugins'], ['consumer', 'downstream', 'example'])
        self.assertEqual(len(row['impact_sha256']), 64)
        self.assertEqual(row['impact_sha256'], self.inv.report('master', {'candidate': head},
                         {head: graph})['branches']['candidate']['change_impact']['impact_sha256'])
        graph['source_commit'] = self.inv.commit('master')
        with self.assertRaisesRegex(ValueError, 'exact revision'):
            self.inv.report('master', {'candidate': head}, {head: graph})

    def test_removed_provider_and_new_external_provider_are_impact_roots(self):
        self.plugin_header('provider')
        self.plugin_header('consumer', 'provider, external')
        self.save('provider chain')
        self.git('branch', '-f', 'candidate')
        self.git('checkout', 'candidate')
        (self.root / 'wp-content/plugins/provider/main.php').unlink()
        self.plugin_header('external')
        self.save('provider removal and newly available dependency')
        row = self.report()['change_impact']
        self.assertEqual(row['declared_impacted_plugins'], ['consumer', 'external', 'provider'])
        self.assertIn('unresolved-plugin:external', row['snapshots']['base']['roots'])
        self.assertIn('unresolved-plugin:provider', row['snapshots']['head']['roots'])

    def test_ancestor_does_not_propose_master_reversion(self):
        self.put('wp-content/plugins/example/new.php', '<?php')
        self.save('new master source')
        impact = self.report()['change_impact']
        self.assertEqual(impact['direct_plugins'], [])
        self.assertEqual(impact['candidate_impacted_plugins'], [])

    def test_deletion_is_visible(self):
        self.git('checkout', 'candidate')
        (self.root / 'common.txt').unlink()
        self.save('delete')
        self.assertEqual(self.report()['paths'][0]['branch'][0], '000000')


if __name__ == '__main__':
    unittest.main()
