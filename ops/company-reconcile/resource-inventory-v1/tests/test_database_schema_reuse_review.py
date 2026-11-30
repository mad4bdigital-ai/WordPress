import sys,unittest,copy,gzip,hashlib,json,tempfile
from pathlib import Path
sys.path.insert(0,str(Path(__file__).resolve().parents[1]))
from database_schema_reuse_review import review
from database_schema_census import CONTRACT
from compare import digest
class ReuseTests(unittest.TestCase):
    def setUp(self):
        self.i={'company':'example','environment':'staging','site_uuid':'site','origin':'https://fixture.test'}
        self.row={'table':{'TABLE_TYPE':'BASE TABLE'},'columns':[{'COLUMN_NAME':'id'}],'indexes':[],'constraints':[],'keys':[]}
        self.s={'contract':CONTRACT,**self.i,'enrolled':True,'read_only':True,'authorizing':False,'complete_schema_verified':False,'tables':{'a':copy.deepcopy(self.row),'b':copy.deepcopy(self.row)}}
        self.r={'contract':'mad4b.database.staging-schema-capture.v2','state':'SCHEMA_ARTIFACT_CAPTURED',**self.i,
                'tables':['a'],'physical_tables':['wp_a'],'observed_schema_sha256_by_table':{'a':digest(self.row)},
                'schema_only':True,'table_rows_captured':False,'endpoint_observations_match':True,
                'authorizing':False,'mutation_performed':False,'artifact_sha256':'a'*64,'artifact_bytes':10}
        self.a={'artifact_sha256':'a'*64,'compressed_bytes':10,'gzip_stream_verified':True}
        self.e=[(self.r,self.a,'b'*64)]
    def run_review(self):return review(self.i,self.s,'wp_',10000,self.e)
    def test_partial_bundle_reuse_candidate(self):
        r=self.run_review()
        self.assertEqual(r['matching_historical_schema_candidates'],1)
        self.assertEqual(r['remaining_review_plan']['planned_tables'],1)
        self.assertFalse(r['skip_capture_authorized'])
    def test_changed_table_retained(self):
        self.s['tables']['a']['indexes']=[{'INDEX_NAME':'changed'}]
        r=self.run_review()
        self.assertEqual(r['remaining_review_plan']['planned_tables'],2)
    def test_duplicate_evidence_retained(self):
        self.e*=2
        r=self.run_review()
        self.assertEqual(r['remaining_review_plan']['planned_tables'],2)
        self.assertEqual(len(r['ambiguous_evidence']),1)
    def test_prefix_mismatch_rejected(self):
        self.r['physical_tables']=['other_a']
        with self.assertRaises(ValueError):self.run_review()
    def test_foreign_receipt_rejected(self):
        self.r['site_uuid']='foreign'
        with self.assertRaises(ValueError):self.run_review()

    def test_restore_log_binds_uncompressed_artifact(self):
        from database_schema_reuse_review import read_restore_evidence
        with tempfile.TemporaryDirectory() as d:
            p=Path(d);raw=b'synthetic schema fixture'
            data=gzip.compress(raw)
            self.r.update(artifact_sha256=hashlib.sha256(data).hexdigest(),artifact_bytes=len(data))
            files={'schema.sql.gz':data,'receipt.json':json.dumps(self.r).encode(),
                   'restore-result.txt':('RESTORED_TABLE_COUNT=1\nRESTORED_ROW_COUNT=0\nREDUMP_SHA256='+hashlib.sha256(raw).hexdigest()+'\nEXACT_SCHEMA_REDUMP_MATCH=true\n').encode()}
            for name,content in files.items():
                f=p/name;f.write_bytes(content);f.chmod(0o600)
            self.assertEqual(read_restore_evidence(p,p/'restore-result.txt')[0],self.r)
            (p/'restore-result.txt').write_bytes(files['restore-result.txt'].replace(b'RESTORED_ROW_COUNT=0',b'RESTORED_ROW_COUNT=1'))
            with self.assertRaises(ValueError):read_restore_evidence(p,p/'restore-result.txt')
