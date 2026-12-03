import copy,hashlib,unittest
from runtime_source_inventory import canonical_sha256,dependency_graph
from runtime_test_receipt_review import review

class ReceiptReviewTests(unittest.TestCase):
    def setUp(self):
        self.env={'python_version':'fixture'}
        self.output=b'fixture test output'
        self.rows=[{'file':'source.py','role':'source','sha256':'a'*64},
                   {'file':'test_source.py','role':'test','sha256':'b'*64,'local_static_imports':['source.py']}]
        self.current=self.observation(self.rows)
        self.receipt={'contract':'mad4b.observed-isolated-test-execution.v1','tests':['test_source.py'],
            'input_files':{r['file']:r['sha256'] for r in self.rows},
            'observed_test_fingerprints':self.current['dependency_graph']['test_input_fingerprints'],
            'environment_observation':self.env,'environment_observation_sha256':canonical_sha256(self.env),
            'output_sha256':hashlib.sha256(self.output).hexdigest(),'state':'PASS','exit_code':0,'expected_test_count':1,
            'source_readback_matches':True,'fixture_readback_matches':True,
            'result_reuse_authorized':False,'production_authorized':False}
    def observation(self,rows,env=None):
        return {'contract':'mad4b.reconciliation-runtime-source-observation.v1','files':rows,
                'dependency_graph':dependency_graph(rows,canonical_sha256(self.env if env is None else env))}
    def check(self,receipt=None,current=None,env=None,output=None):
        return review(self.receipt if receipt is None else receipt,
                      self.current if current is None else current,self.env if env is None else env,
                      self.output if output is None else output)
    def test_match_never_certifies_reuse(self):
        r=self.check()
        self.assertEqual(r['matched_observation_count'],1)
        self.assertTrue(r['full_regression_required'])
        self.assertFalse(r['receipt_origin_authenticated'])
        self.assertFalse(r['result_reuse_authorized'])
    def test_changed_transitive_bytes(self):
        r=self.check(current=self.observation([dict(self.rows[0],sha256='c'*64),self.rows[1]]))
        self.assertIn('INPUT_BYTES_CHANGED',r['tests'][0]['reasons'])
        self.assertEqual(r['tests'][0]['changed_inputs'],['source.py'])
    def test_environment_and_output_changes(self):
        r=self.check(env={'python_version':'changed'},output=b'changed')
        self.assertIn('ENVIRONMENT_OBSERVATION_CHANGED',r['tests'][0]['reasons'])
        self.assertIn('HISTORICAL_OUTPUT_DIGEST_MISMATCH',r['tests'][0]['reasons'])
    def test_removed_dependency_detected(self):
        r=self.check(current=self.observation([self.rows[0],dict(self.rows[1],local_static_imports=[])]))
        self.assertEqual(r['removed_historical_inputs'],['source.py'])
        self.assertEqual(r['retest_indicated_count'],1)
    def test_failure_and_readback(self):
        r=self.check(receipt=dict(self.receipt,state='FAIL',exit_code=1,fixture_readback_matches=False))
        self.assertIn('HISTORICAL_PASS_NOT_RECORDED',r['tests'][0]['reasons'])
        self.assertIn('HISTORICAL_READBACK_NOT_RECORDED',r['tests'][0]['reasons'])
    def test_missing_test(self):
        r=self.check(current=self.observation([self.rows[0]]))
        self.assertIn('TEST_NOT_OBSERVED',r['tests'][0]['reasons'])
    def test_duplicate_names_rejected(self):
        with self.assertRaisesRegex(ValueError,'DUPLICATE_TEST_NAMES'):
            self.check(receipt=dict(self.receipt,tests=['test_source.py','test_source.py']))
    def test_fingerprint_must_bind_supplied_environment(self):
        current=self.observation(self.rows,{'python_version':'other'})
        receipt=copy.deepcopy(self.receipt)
        receipt['observed_test_fingerprints']=current['dependency_graph']['test_input_fingerprints']
        result=self.check(receipt=receipt,current=current)
        self.assertIn('CURRENT_FINGERPRINT_ENVIRONMENT_BINDING_MISMATCH',result['tests'][0]['reasons'])
        self.assertIn('OBSERVED_TEST_FINGERPRINT_CHANGED',result['tests'][0]['reasons'])
        self.assertEqual(result['retest_indicated_count'],1)

    def test_reported_graph_cannot_hide_dependency(self):
        current=copy.deepcopy(self.current)
        current['dependency_graph']['impact']['test_source.py']['dependencies']=[]
        result=self.check(current=current)
        self.assertIn('CURRENT_DEPENDENCY_GRAPH_MISMATCH',result['tests'][0]['reasons'])
        self.assertEqual(result['current_observed_input_count'],2)
        self.assertEqual(result['removed_historical_inputs'],[])

    def test_forged_matching_fingerprint_does_not_hide_changed_edge(self):
        current=self.observation([self.rows[0],dict(self.rows[1],local_static_imports=[])])
        current['dependency_graph']['test_input_fingerprints']=self.current['dependency_graph']['test_input_fingerprints']
        result=self.check(current=current)
        self.assertIn('CURRENT_FINGERPRINT_ENVIRONMENT_BINDING_MISMATCH',result['tests'][0]['reasons'])
        self.assertIn('OBSERVED_TEST_FINGERPRINT_CHANGED',result['tests'][0]['reasons'])
        self.assertEqual(result['removed_historical_inputs'],['source.py'])

    def test_missing_environment_digest_remains_retest_indicated(self):
        current=copy.deepcopy(self.current)
        current['dependency_graph']=dependency_graph(self.rows)
        result=self.check(current=current)
        self.assertIn('CURRENT_ENVIRONMENT_DIGEST_NOT_SUPPLIED',result['tests'][0]['reasons'])
        self.assertFalse(result['result_reuse_authorized'])

    def test_authority_claim_not_accepted(self):
        r=self.check(receipt=dict(self.receipt,result_reuse_authorized=True))
        self.assertIn('RECEIPT_AUTHORITY_FIELDS_INVALID',r['tests'][0]['reasons'])
        self.assertFalse(r['result_reuse_authorized'])
