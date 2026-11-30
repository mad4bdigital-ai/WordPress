import sys,unittest,copy
from pathlib import Path
sys.path.insert(0,str(Path(__file__).resolve().parents[1]))
from database_schema_batch_plan import plan
from database_schema_batch_progress import review
from database_schema_census import CONTRACT
from compare import digest
class ProgressTests(unittest.TestCase):
    def setUp(self):
        self.i={'company':'example','environment':'staging','site_uuid':'site','origin':'https://fixture.test'}
        self.row={'table':{'TABLE_TYPE':'BASE TABLE'},'columns':[{'COLUMN_NAME':'id'}],'indexes':[],'constraints':[],'keys':[]}
        s={'contract':CONTRACT,**self.i,'enrolled':True,'read_only':True,'authorizing':False,'complete_schema_verified':False,'tables':{'a':self.row,'b':self.row}}
        self.p=plan(self.i,s,'wp_',10000)
        self.r={'contract':'mad4b.database.staging-schema-capture.v2','state':'SCHEMA_ARTIFACT_CAPTURED',**self.i,
                'tables':['a','b'],'observed_schema_sha256_by_table':{'a':digest(self.row),'b':digest(self.row)},
                'schema_only':True,'table_rows_captured':False,'endpoint_observations_match':True,
                'authorizing':False,'mutation_performed':False,'artifact_sha256':'a'*64,'artifact_bytes':10}
        self.a={'artifact_sha256':'a'*64,'compressed_bytes':10,'gzip_stream_verified':True}
    def test_exact_evidence_not_resume_authority(self):
        r=review(self.p,[(self.r,self.a)])
        self.assertEqual(r['tables_with_matching_capture_evidence'],2);self.assertFalse(r['resume_execution_authorized'])
    def test_partial_evidence_not_completed(self):
        self.r['tables']=['a'];self.r['observed_schema_sha256_by_table'].pop('b')
        r=review(self.p,[(self.r,self.a)])
        self.assertEqual(r['tables_with_matching_capture_evidence'],0);self.assertEqual(len(r['unassigned_capture_evidence']),1)
    def test_changed_schema_not_completed(self):
        self.r['observed_schema_sha256_by_table']['a']='b'*64
        self.assertEqual(review(self.p,[(self.r,self.a)])['tables_without_matching_capture_evidence'],2)
    def test_duplicate_evidence_review(self):
        r=review(self.p,[(self.r,self.a),(self.r,self.a)])
        self.assertEqual(r['batch_state_counts'],{'MULTIPLE_CAPTURE_EVIDENCE_REVIEW':1})
    def test_bad_artifact_rejected(self):
        self.a['compressed_bytes']=20
        with self.assertRaises(ValueError):review(self.p,[(self.r,self.a)])
    def test_no_evidence(self):
        self.assertEqual(review(self.p,[])['batch_state_counts'],{'PENDING_CAPTURE':1})
    def test_global_capacity_not_available_slots(self):
        from database_schema_batch_progress import capacity_review
        r=capacity_review(review(self.p,[]),{'contract':'mad4b.hub.adaptive-concurrency.v1',
            'global_scope':'site_all_batches_all_executors','never_preempts_running_tasks':True,
            'maximum':2,'effective':1,'reason':'host_load_elevated'})
        self.assertEqual(r['observed_global_effective'],1)
        self.assertFalse(r['available_worker_slots_verified'])
        self.assertFalse(r['execution_admitted'])
    def test_invalid_capacity_not_usable(self):
        from database_schema_batch_progress import capacity_review
        r=capacity_review(review(self.p,[]),{'maximum':2,'effective':99})
        self.assertIsNone(r['observed_global_effective'])
