import copy,gzip,hashlib,sys,tempfile,unittest
from pathlib import Path
sys.path.insert(0,str(Path(__file__).resolve().parents[1]))
from compare import digest
from database_schema_census import CONTRACT as CENSUS
from database_transactional_backup_plan import plan
from database_transactional_readiness import review as readiness
from database_transactional_evidence import CONTRACT
from database_fence_session_review import EVENTS
from database_plan_bound_evidence import review,review_file
class PlanBoundTests(unittest.TestCase):
    def setUp(self):
        self.i={'company':'fixture','environment':'staging','site_uuid':'site','origin':'https://fixture.test'}
        self.t={'contract':'mad4b.faore.native-operator-dynamic-target.v1','company_id':'fixture','environment':'staging','site_uuid':'site','canonical_origin':'https://fixture.test','coolify_service_uuid':'a'*24,'target_container_id':'b'*64,'database_container_id':'c'*64,'read_only':True,'authorization_created':False,'native_execution_performed':False}
        row={'table':{'TABLE_TYPE':'BASE TABLE','ENGINE':'InnoDB'},'columns':[{'COLUMN_NAME':'id'}],'keys':[],'constraints':[],'indexes':[]}
        self.b={'contract':CENSUS,**self.i,'enrolled':True,'read_only':True,'authorizing':False,'complete_schema_verified':False,'tables':{'a':copy.deepcopy(row),'b':copy.deepcopy(row)}}
        self.a=copy.deepcopy(self.b)
        self.p=plan(self.i,self.t,readiness(self.i,self.b),['a','b'],5)
        self.art={'artifact_sha256':'e'*64,'compressed_bytes':10,'expanded_bytes':20,'gzip_stream_verified':True}
        self.r={'contract':CONTRACT,'target':self.i,'before_sha256':digest(self.b),'after_sha256':digest(self.a),'tables':['a','b'],'single_transaction_declared':True,'dump_exit_code':0,'artifact_sha256':'e'*64,'artifact_bytes':10,'authorizing':False,'plan_sha256':digest(self.p),'instance_key':self.p['instance_key']}
        self.e=[{'event':name,'instance_key':self.p['instance_key'],'connection_id':42,'elapsed_seconds':n,'success':True,'plan_sha256':digest(self.p)} for n,name in enumerate(EVENTS)]
        self.rebind()
    def rebind(self):
        self.e[2].update(capture_receipt_sha256=digest(self.r),artifact_sha256=self.r['artifact_sha256'])
    def go(self):return review(self.p,self.i,self.t,self.b,self.a,self.r,self.art,self.e)
    def test_join_not_authority(self):
        r=self.go();self.assertEqual(r['table_count'],2)
        for k in ('authorizing','execution_authorized','provider_enrolled','restore_verified','ddl_exclusion_verified','signed_provenance_verified'):self.assertFalse(r[k])
    def test_changed_preimage(self):
        self.b['tables']['a']['columns'].append({'COLUMN_NAME':'new'})
        with self.assertRaisesRegex(ValueError,'PREIMAGE'):self.go()
    def test_target_replaced(self):
        self.t['database_container_id']='d'*64
        with self.assertRaisesRegex(ValueError,'PREIMAGE'):self.go()
    def test_scope_subset_rejected(self):
        self.r['tables']=['a'];self.rebind()
        with self.assertRaisesRegex(ValueError,'SCOPE_MISMATCH'):self.go()
    def test_replayed_receipt_other_plan(self):
        self.r['plan_sha256']='f'*64;self.rebind()
        with self.assertRaisesRegex(ValueError,'RECEIPT_BINDING'):self.go()
    def test_other_session_plan(self):
        self.e[0]['plan_sha256']='f'*64
        with self.assertRaisesRegex(ValueError,'SESSION_BINDING'):self.go()
    def test_other_session_artifact(self):
        self.e[2]['artifact_sha256']='f'*64
        with self.assertRaisesRegex(ValueError,'ARTIFACT_BINDING'):self.go()
    def test_receipt_changed_after_session(self):
        self.r['additional']='changed'
        with self.assertRaisesRegex(ValueError,'ARTIFACT_BINDING'):self.go()
    def test_watchdog(self):
        self.e[-1]['elapsed_seconds']=6
        with self.assertRaisesRegex(ValueError,'BUDGET_EXCEEDED'):self.go()
    def test_post_capture_drift(self):
        self.a['tables']['a']['columns'].append({'COLUMN_NAME':'new'})
        self.r['after_sha256']=digest(self.a);self.rebind()
        with self.assertRaisesRegex(ValueError,'STRUCTURAL_DRIFT'):self.go()
    def test_private_artifact(self):
        with tempfile.TemporaryDirectory() as d:
            path=Path(d)/'fixture.gz';raw=gzip.compress(b'fixture only');path.write_bytes(raw);path.chmod(0o600)
            self.r.update(artifact_sha256=hashlib.sha256(raw).hexdigest(),artifact_bytes=len(raw));self.rebind()
            self.assertEqual(review_file(self.p,self.i,self.t,self.b,self.a,self.r,path,self.e)['table_count'],2)
            path.write_bytes(gzip.compress(b'other'))
            with self.assertRaisesRegex(ValueError,'ARTIFACT_MISMATCH'):review_file(self.p,self.i,self.t,self.b,self.a,self.r,path,self.e)
