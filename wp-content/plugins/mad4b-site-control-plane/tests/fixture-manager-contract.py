"""Contract tests for selection, dependency staging, isolation and cleanup."""
import tempfile
import shutil
import unittest
from pathlib import Path
from test_fixture_manager import FixtureManager, runtime_visibility, php_visibility

class FixtureContract(unittest.TestCase):
    def setUp(self):
        self.tmp = tempfile.TemporaryDirectory(dir=Path(__file__).resolve().parents[1], prefix='fixture-contract-')
        self.addCleanup(self.tmp.cleanup)
        self.source = Path(self.tmp.name)
        for name in ('includes','config','tests'):
            (self.source/name).mkdir()
        (self.source/'includes/provider.php').write_text('<?php echo "fixture";')
        (self.source/'config/settings.json').write_text('{}')
        (self.source/'tests/nested').mkdir()
        (self.source/'tests/nested/helper.php').write_text('<?php')
    def manager(self, **kwargs):
        return FixtureManager(self.source, location='workspace', **kwargs)
    def test_live_workspace_visibility(self):
        with self.manager() as m:
            self.assertEqual(m.selected,'workspace')
            root=m.root
        self.assertFalse(root.exists())
    def test_unknown_runtime(self):
        with self.assertRaisesRegex(ValueError,'FIXTURE_RUNTIME_UNSUPPORTED'):
            runtime_visibility('unknown')
    @unittest.skipUnless(shutil.which('node'), 'Node.js unavailable')
    def test_node_workspace(self):
        with self.manager(probe=runtime_visibility('node')) as m:
            self.assertEqual(m.selected,'workspace')
    @unittest.skipUnless(shutil.which('sh'), 'shell unavailable')
    def test_shell_workspace(self):
        with self.manager(probe=runtime_visibility('shell')) as m:
            self.assertEqual(m.selected,'workspace')
    @unittest.skipUnless(shutil.which('node') and shutil.which('sh'), 'Node.js or shell unavailable')
    def test_all_runtimes_auto(self):
        with FixtureManager(self.source,probe=runtime_visibility('php','node','shell')) as m:
            self.assertTrue(runtime_visibility('php','node','shell')(m.root))
    def test_relative_php_invocation(self):
        with FixtureManager(self.source, probe=lambda p: php_visibility(p, relative=True)) as m:
            self.assertTrue(php_visibility(m.root, relative=True))
    def test_dynamic_nested_files(self):
        with self.manager(probe=lambda p:True) as m:
            with m.case() as p:
                self.assertTrue((p/'tests/nested/helper.php').is_file())
    def test_explicit_members(self):
        with self.manager(probe=lambda p:True,members=['includes/provider.php']) as m:
            with m.case() as p:
                self.assertTrue((p/'includes/provider.php').is_file())
                self.assertFalse((p/'config').exists())
    def test_isolated_state(self):
        with self.manager(probe=lambda p:True) as m:
            with m.case() as p:
                (p/'includes/provider.php').write_text('changed')
            self.assertFalse(p.exists())
            with m.case() as q:
                self.assertEqual((q/'includes/provider.php').read_text(),'<?php echo "fixture";')
    def test_shared_reuse(self):
        with self.manager(probe=lambda p:True) as m:
            with m.case(isolation='shared') as first: pass
            with m.case(isolation='shared') as second:
                self.assertEqual(first,second)
    def test_shared_drift(self):
        with self.manager(probe=lambda p:True) as m:
            with self.assertRaisesRegex(RuntimeError,'SHARED_FIXTURE_CHANGED'):
                with m.case(isolation='shared') as p:
                    (p/'config/settings.json').write_text('changed')
    def test_shared_recovery(self):
        with self.manager(probe=lambda p:True) as m:
            with self.assertRaisesRegex(RuntimeError,'SHARED_FIXTURE_CHANGED'):
                with m.case(isolation='shared') as first:
                    (first/'config/settings.json').write_text('changed')
            with m.case(isolation='shared') as second:
                self.assertNotEqual(first,second)
                self.assertEqual((second/'config/settings.json').read_text(),'{}')
            root=m.root
        self.assertFalse(root.exists())
    def test_drift_before_reuse(self):
        with self.manager(probe=lambda p:True) as m:
            with m.case(isolation='shared') as first:pass
            (first/'tests/empty-dir').mkdir()
            with self.assertRaisesRegex(RuntimeError,'SHARED_FIXTURE_CHANGED'):
                with m.case(isolation='shared'):self.fail('modified fixture admitted')
            with m.case(isolation='shared') as second:
                self.assertNotEqual(first,second)
    def test_shared_test_failure_preserved(self):
        with self.manager(probe=lambda p:True) as m:
            with self.assertRaisesRegex(ValueError,'original test failure'):
                with m.case(isolation='shared') as first:
                    raise ValueError('original test failure')
            with m.case(isolation='shared') as second:
                self.assertNotEqual(first,second)
    def test_closed_manager(self):
        m=self.manager(probe=lambda p:True)
        with m:pass
        with self.assertRaisesRegex(RuntimeError,'FIXTURE_MANAGER_NOT_OPEN'):
            with m.case():pass
    def test_invalid_directory(self):
        with self.assertRaisesRegex(ValueError,'FIXTURE_DIRECTORY_SCOPE'):
            FixtureManager(self.source,directories=['..'])
    def test_auto_selection(self):
        calls=[]
        def probe(p):
            calls.append(p)
            return len(calls)==2
        with FixtureManager(self.source,probe=probe) as m:
            self.assertEqual(m.selected,'workspace')
            self.assertFalse(calls[0].exists())
        self.assertFalse(calls[1].exists())
    def test_system_selection(self):
        with FixtureManager(self.source,location='system',probe=lambda p:True) as m:
            self.assertEqual(m.selected,'system')
    def test_probe_failure_no_fallback(self):
        calls=[]
        def probe(p):
            calls.append(p)
            raise RuntimeError('unexpected failure')
        with self.assertRaisesRegex(RuntimeError,'unexpected failure'):
            with FixtureManager(self.source,probe=probe):pass
        self.assertEqual(len(calls),1)
        self.assertFalse(calls[0].exists())
    def test_missing_member(self):
        with self.manager(probe=lambda p:True,members=['includes/missing.php']) as m:
            with self.assertRaisesRegex(ValueError,'FIXTURE_MEMBER_MISSING'):
                with m.case():pass
    def test_parent_traversal(self):
        with self.manager(probe=lambda p:True,members=['includes/../config/settings.json']) as m:
            with self.assertRaisesRegex(ValueError,'FIXTURE_MEMBER_SCOPE'):
                with m.case():pass
    def test_symlink_refused(self):
        (self.source/'includes/alias').symlink_to(self.source/'config')
        with self.manager(probe=lambda p:True) as m:
            with self.assertRaisesRegex(ValueError,'FIXTURE_SYMLINK'):
                with m.case():pass

if __name__=='__main__':unittest.main(verbosity=2)
