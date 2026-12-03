import copy,hashlib,unittest
from runtime_source_inventory import canonical_sha256,dependency_graph
from runtime_test_execution_bundle import assemble,validate

class BundleTests(unittest.TestCase):
    def setUp(self):
        self.rows=[{'file':'a.py','sha256':'a'*64,'role':'source'},
                   {'file':'test_a.py','sha256':'b'*64,'role':'test','local_static_imports':['a.py']}]
        inputs={r['file']:r['sha256'] for r in self.rows}
        self.env={'contract':'mad4b.observed-test-environment.v1','source_inputs':inputs,
                  'environment_complete':False,'runner_identity_authenticated':False,'result_reuse_authorized':False}
        graph=dependency_graph(self.rows,canonical_sha256(self.env))
        self.observation={'contract':'mad4b.reconciliation-runtime-source-observation.v1','files':self.rows,'dependency_graph':graph}
        self.output=b'fixture output'
        self.receipt={'contract':'mad4b.observed-isolated-test-execution.v1','tests':['test_a.py'],'input_files':inputs,
                      'observed_test_fingerprints':graph['test_input_fingerprints'],'environment_observation':self.env,
                      'environment_observation_sha256':canonical_sha256(self.env),'output_sha256':hashlib.sha256(self.output).hexdigest(),
                      'state':'PASS','exit_code':0,'expected_test_count':1,'source_readback_matches':True,
                      'fixture_readback_matches':True,'result_reuse_authorized':False,'production_authorized':False}
        self.before={'contract':'mad4b.loaded-test-module-observation.v1','modules':[],
                     'snapshot_complete':False,'runner_authenticated':False,'result_reuse_authorized':False}
        self.after=copy.deepcopy(self.before)
        self.after['modules']=[{'module':'a','state':'FILE_OBSERVED','scope':'fixture','name':'a.py','sha256':'a'*64}]
    def bundle(self):
        return assemble(copy.deepcopy(self.receipt),copy.deepcopy(self.env),copy.deepcopy(self.before),copy.deepcopy(self.after),self.output)
    def check(self,bundle=None,output=None):
        return validate(self.bundle() if bundle is None else bundle,self.observation,self.output if output is None else output)
    def test_consistent_observations_not_authority(self):
        r=self.check()
        self.assertEqual(r['state'],'OBSERVATIONS_CONSISTENT')
        self.assertEqual(r['module_review']['expected_inputs_not_seen_as_modules'],['test_a.py'])
        self.assertFalse(r['result_reuse_authorized'])
        self.assertTrue(r['full_regression_required'])
    def test_member_tampering(self):
        b=self.bundle();b['evidence']['modules_after']['modules']=[]
        self.assertIn('EVIDENCE_DIGEST_MISMATCH:modules_after',self.check(b)['reasons'])
    def test_output_drift(self):
        self.assertIn('BUNDLE_OUTPUT_DIGEST_MISMATCH',self.check(output=b'changed')['reasons'])
    def test_rehashed_environment_does_not_hide_mismatch(self):
        b=self.bundle();b['evidence']['environment']['source_inputs']={}
        b['evidence_sha256']['environment']=canonical_sha256(b['evidence']['environment'])
        self.assertIn('ENVIRONMENT_SOURCE_INPUT_MISMATCH',self.check(b)['reasons'])
    def test_loaded_unexpected_module(self):
        b=self.bundle();m=b['evidence']['modules_after']
        m['modules'].append({'module':'extra','state':'FILE_OBSERVED','scope':'fixture','name':'extra.py','sha256':'c'*64})
        b['evidence_sha256']['modules_after']=canonical_sha256(m)
        self.assertIn('LOADED_FIXTURE_INPUT_MISMATCH',self.check(b)['reasons'])
    def test_authority_claim_rejected(self):
        b=self.bundle();b['runner_authenticated']=True
        with self.assertRaisesRegex(ValueError,'AUTHORITY_INVALID'):self.check(b)
