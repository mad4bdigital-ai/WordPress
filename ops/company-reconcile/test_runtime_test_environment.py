import hashlib,tempfile,unittest
from pathlib import Path
from runtime_test_environment import binary_digest,import_roots,classify_imports,observe_environment
from runtime_source_inventory import canonical_sha256

class EnvironmentTests(unittest.TestCase):
    def test_import_syntax_no_execution(self):
        self.assertEqual(import_roots(b'import os, json as j\nfrom foo.bar import baz\nfrom . import thing\nraise RuntimeError()'),(['foo','json','os'],1))
    def test_ambiguous_import_not_bound(self):
        rows=classify_imports(['json','local','missing','vendor'],{'json','local'},{'json'},{'vendor':['vendor-dist']})
        self.assertEqual([r['state'] for r in rows],['ambiguous_candidates','local_source_candidate','unresolved','distribution_metadata_candidate'])
        self.assertTrue(all(not r['runtime_binding_verified'] for r in rows))
    def test_binary_hash(self):
        with tempfile.TemporaryDirectory() as d:
            p=Path(d)/'binary';p.write_bytes(b'fixture')
            self.assertEqual(binary_digest(p),hashlib.sha256(b'fixture').hexdigest())
    def test_environment_scope_and_digest(self):
        with tempfile.TemporaryDirectory() as d:
            p=Path(d);(p/'test_fixture.py').write_text('import json\n')
            r=observe_environment(p,['test_fixture.py']);env=r['environment_observation']
            self.assertEqual(r['environment_observation_sha256'],canonical_sha256(env))
            self.assertFalse(env['environment_complete'])
            self.assertFalse(env['runner_identity_authenticated'])
            self.assertFalse(env['result_reuse_authorized'])
    def test_path_and_duplicate_rejected(self):
        with tempfile.TemporaryDirectory() as d:
            for files in (['../test.py'],['test.py','test.py']):
                with self.assertRaises(ValueError):observe_environment(d,files)
