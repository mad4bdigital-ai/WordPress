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

    def test_deletion_is_visible(self):
        self.git('checkout', 'candidate')
        (self.root / 'common.txt').unlink()
        self.save('delete')
        self.assertEqual(self.report()['paths'][0]['branch'][0], '000000')


if __name__ == '__main__':
    unittest.main()
