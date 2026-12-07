import hashlib,json,tempfile,unittest
from pathlib import Path
from runtime_source_inventory import canonical_sha256,dependency_graph
from runtime_test_receipt_catalog import catalog,strict_json

class CatalogTests(unittest.TestCase):
    def setUp(self):
        temp=tempfile.TemporaryDirectory()
        self.addCleanup(temp.cleanup)
        self.root=Path(temp.name)
        self.env={'python_version':'fixture'}
        rows=[{'file':'a.py','role':'source','sha256':'a'*64},
              {'file':'test_a.py','role':'test','sha256':'b'*64,'local_static_imports':['a.py']}]
        graph=dependency_graph(rows,canonical_sha256(self.env))
        self.observation={'contract':'mad4b.reconciliation-runtime-source-observation.v1',
                          'files':rows,'dependency_graph':graph}
        self.output=b'fixture output'
        self.receipt={'contract':'mad4b.observed-isolated-test-execution.v1',
            'tests':['test_a.py'],'input_files':{r['file']:r['sha256'] for r in rows},
            'observed_test_fingerprints':graph['test_input_fingerprints'],
            'environment_observation':self.env,'environment_observation_sha256':canonical_sha256(self.env),
            'output_sha256':hashlib.sha256(self.output).hexdigest(),'state':'PASS','exit_code':0,
            'expected_test_count':1,'source_readback_matches':True,'fixture_readback_matches':True,
            'result_reuse_authorized':False,'production_authorized':False}
    def bundle(self,name,receipt=None,output=None):
        p=self.root/name;p.mkdir()
        (p/'receipt.json').write_text(json.dumps(self.receipt if receipt is None else receipt))
        (p/'test-output.txt').write_bytes(self.output if output is None else output)
        return p
    def check(self,*bundles):
        return catalog(bundles,self.observation,self.env)
    def test_duplicate_bytes_deduplicated(self):
        r=self.check(self.bundle('a'),self.bundle('b'))
        self.assertEqual(r['bundle_count'],1)
        self.assertEqual(r['duplicate_bundle_count'],1)
        self.assertEqual(r['test_state_counts'],{'OBSERVED_MATCHES_ONLY':1})
        self.assertFalse(r['result_reuse_authorized'])
    def test_mixed_history_not_promoted(self):
        r=self.check(self.bundle('pass'),self.bundle('fail',dict(self.receipt,state='FAIL',exit_code=1)))
        self.assertEqual(r['test_state_counts'],{'MIXED_EVIDENCE_REVIEW_REQUIRED':1})
        self.assertTrue(r['full_regression_required'])
    def test_same_receipt_different_output(self):
        r=self.check(self.bundle('a'),self.bundle('b',output=b'changed'))
        self.assertEqual(len(r['receipt_output_conflicts']),1)
        self.assertEqual(r['test_state_counts'],{'MIXED_EVIDENCE_REVIEW_REQUIRED':1})
    def test_invalid_bundle_visible(self):
        r=self.check(self.bundle('a'),self.root/'absent')
        self.assertEqual(r['invalid_bundle_count'],1)
        self.assertEqual(r['test_state_counts'],{'MIXED_EVIDENCE_REVIEW_REQUIRED':1})
    def test_symlink_receipt_not_read(self):
        a=self.bundle('a');b=self.root/'b';b.mkdir()
        (b/'receipt.json').symlink_to(a/'receipt.json')
        (b/'test-output.txt').write_bytes(self.output)
        self.assertEqual(self.check(b)['invalid_bundle_count'],1)
    def test_duplicate_json_rejected(self):
        with self.assertRaisesRegex(ValueError,'DUPLICATE_JSON_KEY'):
            strict_json(b'{"a":1,"a":2}')
    def test_missing_history_not_certified(self):
        r=self.check()
        self.assertEqual(r['bundle_count'],0)
        self.assertFalse(r['history_complete'])
        self.assertTrue(r['full_regression_required'])
