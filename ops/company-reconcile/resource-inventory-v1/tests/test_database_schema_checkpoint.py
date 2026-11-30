import sys,unittest,tempfile,copy
from pathlib import Path
sys.path.insert(0,str(Path(__file__).resolve().parents[1]))
from database_schema_checkpoint import checkpoint,save
from database_schema_batch_progress import review
from database_schema_batch_plan import plan
from database_schema_census import CONTRACT
from compare import digest
class CheckpointTests(unittest.TestCase):
    def setUp(self):
        i={'company':'fixture','environment':'staging','site_uuid':'site','origin':'https://fixture.test'}
        r={'table':{'TABLE_TYPE':'BASE TABLE'},'columns':[{'COLUMN_NAME':'id'}],'indexes':[],'constraints':[],'keys':[]}
        s={'contract':CONTRACT,**i,'enrolled':True,'read_only':True,'authorizing':False,'complete_schema_verified':False,'tables':{'items':r}}
        self.p=plan(i,s,'wp_',10000);self.r=review(self.p,[])
    def test_lineage_preserves_no_execution_authority(self):
        a=checkpoint(self.p,self.r);b=checkpoint(self.p,self.r,a)
        self.assertEqual(b['previous_sha256'],digest(a));self.assertEqual(b['revision'],2)
        self.assertEqual(b['changed_batches'],[]);self.assertFalse(b['execution_resume_authorized'])
    def test_foreign_plan_rejected(self):
        a=checkpoint(self.p,self.r);a['plan_sha256']='a'*64
        with self.assertRaises(ValueError):checkpoint(self.p,self.r,a)
    def test_missing_batch_rejected(self):
        self.r['batches']=[]
        with self.assertRaises(ValueError):checkpoint(self.p,self.r)
    def test_invalid_state_rejected(self):
        self.r['batches'][0]['state']='CAPTURE_EVIDENCE_CONSISTENT'
        with self.assertRaises(ValueError):checkpoint(self.p,self.r)
    def test_private_immutable_idempotent_store(self):
        with tempfile.TemporaryDirectory() as d:
            r=checkpoint(self.p,self.r);path=save(Path(d),r)
            self.assertEqual(path,save(Path(d),r));self.assertEqual(path.stat().st_mode&0o777,0o600)
            path.write_text('{}')
            with self.assertRaises(ValueError):save(Path(d),r)
