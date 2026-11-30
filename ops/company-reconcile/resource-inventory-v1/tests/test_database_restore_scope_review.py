import copy,sys,unittest
from pathlib import Path
sys.path.insert(0,str(Path(__file__).resolve().parents[1]))
import test_database_plan_bound_evidence as fixture
from compare import digest
from database_restore_scope_review import compare_tables,review,split_fixture

class RestoreScopeTests(unittest.TestCase):
    def setUp(self):
        self.f=fixture.PlanBoundTests();self.f.setUp()
        row={'schema_sha256':'a'*64,'rows_sha256':'b'*64,'row_count':0}
        self.s={'a':dict(row,row_count=4),'b':dict(row)}
        self.r=copy.deepcopy(self.s)
        self.f.r['table_manifest_sha256']=digest(self.s);self.f.rebind()
        self.record={'contract':'mad4b.database.declared-restore-record.v1','plan_sha256':digest(self.f.p),
                     'capture_receipt_sha256':digest(self.f.r),'artifact_sha256':self.f.art['artifact_sha256'],
                     'source_instance_id':self.f.t['database_container_id'],'restore_instance_id':'d'*64,
                     'table_manifest_sha256':digest(self.s),'authorizing':False}
    def go(self):
        f=self.f
        return review(f.p,f.i,f.t,f.b,f.a,f.r,f.art,f.e,self.s,self.r,self.record)
    def test_exact_scope_not_authority(self):
        r=self.go();self.assertEqual(r['row_count'],4);self.assertFalse(r['restore_verified']);self.assertFalse(r['execution_authorized'])
    def test_empty_table_valid(self):
        self.assertEqual(compare_tables(['b'],{'b':self.s['b']},{'b':self.r['b']})['row_count'],0)
    def test_extra_table(self):
        self.r['c']=self.r['b']
        with self.assertRaisesRegex(ValueError,'SCOPE_MISMATCH'):self.go()
    def test_missing_table(self):
        self.r.pop('b')
        with self.assertRaisesRegex(ValueError,'SCOPE_MISMATCH'):self.go()
    def test_same_total_different_rows(self):
        self.r['a']['row_count']=3;self.r['b']['row_count']=1
        with self.assertRaisesRegex(ValueError,'CONTENT_MISMATCH'):self.go()
    def test_same_count_different_rows_digest(self):
        self.r['a']['rows_sha256']='f'*64
        with self.assertRaisesRegex(ValueError,'CONTENT_MISMATCH'):self.go()
    def test_changed_schema(self):
        self.r['b']['schema_sha256']='f'*64
        with self.assertRaisesRegex(ValueError,'CONTENT_MISMATCH'):self.go()
    def test_same_manifest_but_not_capture_bound(self):
        self.s['a']['row_count']=3;self.r=copy.deepcopy(self.s)
        with self.assertRaisesRegex(ValueError,'CAPTURE_MANIFEST'):self.go()
    def test_same_instance(self):
        self.record['restore_instance_id']=self.record['source_instance_id']
        with self.assertRaisesRegex(ValueError,'RECORD_BINDING'):self.go()
    def test_wrong_artifact(self):
        self.record['artifact_sha256']='f'*64
        with self.assertRaisesRegex(ValueError,'RECORD_BINDING'):self.go()
    def test_wrong_plan(self):
        self.record['plan_sha256']='f'*64
        with self.assertRaisesRegex(ValueError,'RECORD_BINDING'):self.go()
    def test_duplicate_fixture_observation(self):
        line=('TABLE a schema='+'a'*64+' rows='+'b'*64+' count=0\n').encode()
        with self.assertRaises(ValueError):split_fixture(line+line)
    def test_dynamic_scope(self):
        m={f't{i}':dict(self.s['a']) for i in range(1200)}
        self.assertEqual(compare_tables(list(m),m,copy.deepcopy(m))['table_count'],1200)
