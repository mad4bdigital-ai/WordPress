import hashlib,tempfile,types,unittest
from pathlib import Path
from runtime_test_module_observation import module_snapshot,compare

class ModuleObservationTests(unittest.TestCase):
    def setUp(self):
        self.tmp=tempfile.TemporaryDirectory()
        self.addCleanup(self.tmp.cleanup)
        self.root=Path(self.tmp.name)
        self.fixture=self.root/'fixture';self.fixture.mkdir()
        self.stdlib=self.root/'stdlib';self.stdlib.mkdir()
    def module(self,name,path):
        m=types.ModuleType(name);m.__file__=str(path);return m
    def snapshot(self,modules):
        return module_snapshot(modules,self.fixture,self.stdlib)
    def test_fixture_file_observed_without_import(self):
        p=self.fixture/'a.py';p.write_text('raise RuntimeError("not executed")')
        expected={'a.py':hashlib.sha256(p.read_bytes()).hexdigest()}
        r=compare(self.snapshot({}),self.snapshot({'a':self.module('a',p)}),expected)
        self.assertEqual(r['added_modules'],['a'])
        self.assertEqual(r['observed_fixture_files'],['a.py'])
        self.assertTrue(r['observed_input_matches'])
        self.assertFalse(r['dependency_coverage_complete'])
        self.assertFalse(r['result_reuse_authorized'])
    def test_missing_and_extra_not_conflated(self):
        p=self.fixture/'extra.py';p.write_text('pass')
        r=compare(self.snapshot({}),self.snapshot({'extra':self.module('extra',p)}),{'absent.py':'a'*64})
        self.assertEqual(r['unexpected_fixture_modules'],['extra.py'])
        self.assertEqual(r['expected_inputs_not_seen_as_modules'],['absent.py'])
        self.assertFalse(r['observed_input_matches'])
    def test_changed_origin_and_removed_module(self):
        p=self.fixture/'a.py';p.write_text('x=1')
        m=self.module('a',p)
        first=self.snapshot({'a':m,'removed':None})
        p.write_text('x=2')
        second=self.snapshot({'a':m})
        r=compare(first,second,{'a.py':'a'*64})
        self.assertEqual(r['changed_module_origins'],['a'])
        self.assertEqual(r['removed_modules'],['removed'])
        self.assertEqual(r['fixture_digest_mismatches'],['a.py'])
    def test_unknown_and_relative_origin(self):
        rows=self.snapshot({'a':types.ModuleType('a'),'b':self.module('b',Path('relative.py'))})['modules']
        self.assertEqual([r['state'] for r in rows],['ORIGIN_UNOBSERVED','RELATIVE_ORIGIN_UNRESOLVED'])
    def test_duplicate_rows_rejected(self):
        first=self.snapshot({'a':None});first['modules']*=2
        with self.assertRaisesRegex(ValueError,'DUPLICATE_MODULE'):
            compare(first,self.snapshot({}),{})
