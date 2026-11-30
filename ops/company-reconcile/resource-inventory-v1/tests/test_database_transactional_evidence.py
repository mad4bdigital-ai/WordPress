import copy,gzip,hashlib,sys,tempfile,unittest
from pathlib import Path
sys.path.insert(0,str(Path(__file__).resolve().parents[1]))
from compare import digest
from database_schema_census import CONTRACT as CENSUS
from database_transactional_evidence import CONTRACT,review,review_file
class TransactionalEvidenceTests(unittest.TestCase):
    def setUp(self):
        self.i={'company':'fixture','site_uuid':'site','origin':'https://fixture.test','environment':'staging'}
        row={'table':{'TABLE_TYPE':'BASE TABLE','ENGINE':'InnoDB'},'columns':[{'COLUMN_NAME':'id'}],'keys':[],'constraints':[],'indexes':[]}
        self.b={'contract':CENSUS,**self.i,'enrolled':True,'read_only':True,'authorizing':False,'complete_schema_verified':False,'tables':{'a':copy.deepcopy(row),'b':copy.deepcopy(row)}}
        self.a=copy.deepcopy(self.b)
        self.art={'artifact_sha256':'a'*64,'compressed_bytes':10,'expanded_bytes':20,'gzip_stream_verified':True}
        self.r={'contract':CONTRACT,'target':self.i,'before_sha256':digest(self.b),'after_sha256':digest(self.a),'tables':['a','b'],'single_transaction_declared':True,'dump_exit_code':0,'artifact_sha256':'a'*64,'artifact_bytes':10,'authorizing':False}
    def invoke(self):return review(self.i,self.b,self.a,self.r,self.art)
    def rebind(self):self.r.update(before_sha256=digest(self.b),after_sha256=digest(self.a))
    def test_consistent_declaration_not_proof(self):
        r=self.invoke();self.assertEqual(r['table_count'],2)
        for k in ('authorizing','ddl_exclusion_verified','restore_verified','migration_eligible','single_transaction_independently_verified'):self.assertFalse(r[k])
    def test_ddl_drift_even_with_success_exit(self):
        self.a['tables']['b']['columns'].append({'COLUMN_NAME':'changed'});self.rebind()
        with self.assertRaisesRegex(ValueError,'STRUCTURAL_DRIFT'):self.invoke()
    def test_unbound_observation(self):
        self.a['tables']['b']['columns'].append({'COLUMN_NAME':'changed'})
        with self.assertRaisesRegex(ValueError,'OBSERVATION_BINDING'):self.invoke()
    def test_missing_dependency(self):
        self.b['tables']['a']['keys']=[{'reference_scope':'same_site_prefix','reference_table':'b'}];self.a=copy.deepcopy(self.b);self.rebind();self.r['tables']=['a']
        with self.assertRaisesRegex(ValueError,'DEPENDENCY_UNQUALIFIED'):self.invoke()
    def test_mixed_engine(self):
        self.b['tables']['a']['table']['ENGINE']='MyISAM';self.a=copy.deepcopy(self.b);self.rebind()
        with self.assertRaisesRegex(ValueError,'DEPENDENCY_UNQUALIFIED'):self.invoke()
    def test_failed_or_nontransactional_dump(self):
        self.r['dump_exit_code']=1
        with self.assertRaisesRegex(ValueError,'DUMP_NOT_SUCCESSFUL'):self.invoke()
        self.r['dump_exit_code']=0;self.r['single_transaction_declared']=False
        with self.assertRaisesRegex(ValueError,'DUMP_NOT_SUCCESSFUL'):self.invoke()
    def test_artifact_mismatch(self):
        self.art['artifact_sha256']='b'*64
        with self.assertRaisesRegex(ValueError,'ARTIFACT_MISMATCH'):self.invoke()
    def test_scope_and_identity(self):
        self.r['tables']=['a','a']
        with self.assertRaisesRegex(ValueError,'EXACT_SCOPE_REQUIRED'):self.invoke()
        self.r['tables']=['a'];self.r['target']=dict(self.i,site_uuid='other')
        with self.assertRaisesRegex(ValueError,'RECEIPT_BINDING'):self.invoke()
    def test_private_gzip_and_tamper(self):
        with tempfile.TemporaryDirectory() as directory:
            path=Path(directory)/'fixture.gz';raw=gzip.compress(b'fixture only');path.write_bytes(raw);path.chmod(0o600)
            self.r.update(artifact_sha256=hashlib.sha256(raw).hexdigest(),artifact_bytes=len(raw))
            self.assertEqual(review_file(self.i,self.b,self.a,self.r,path)['state'],'DECLARED_CAPTURE_EVIDENCE_CONSISTENT')
            path.write_bytes(gzip.compress(b'changed fixture'))
            with self.assertRaisesRegex(ValueError,'ARTIFACT_MISMATCH'):review_file(self.i,self.b,self.a,self.r,path)
