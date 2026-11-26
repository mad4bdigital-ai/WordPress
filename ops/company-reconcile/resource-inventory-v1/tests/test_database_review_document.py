import sys,unittest,tempfile,json
from pathlib import Path
sys.path.insert(0,str(Path(__file__).resolve().parents[1]))
from database_review_document import write,read
from database_schema_checkpoint import checkpoint
from database_schema_batch_plan import plan
from database_schema_batch_progress import review
from database_schema_census import CONTRACT
class ReviewDocumentTests(unittest.TestCase):
    def setUp(self):
        i={'company':'fixture','environment':'staging','site_uuid':'site','origin':'https://fixture.test'}
        row={'table':{'TABLE_TYPE':'BASE TABLE'},'columns':[{'COLUMN_NAME':'id'}],'indexes':[],'constraints':[],'keys':[]}
        s={'contract':CONTRACT,**i,'enrolled':True,'read_only':True,'authorizing':False,'complete_schema_verified':False,
           'tables':{'items_%05d'%x:row for x in range(1200)}}
        self.p=plan(i,s,'wp_',128)
        self.r=review(self.p,[]);self.c=checkpoint(self.p,self.r)
    def test_large_document_roundtrip_and_idempotence(self):
        with tempfile.TemporaryDirectory() as d:
            p=Path(d)
            self.assertGreater(len(json.dumps(self.c)),65536)
            paths=[write(p,x) for x in (self.p,self.r,self.c)]
            self.assertEqual([read(x) for x in paths],[self.p,self.r,self.c])
            self.assertEqual(write(p,self.c),paths[-1])
            self.assertTrue(all(f.stat().st_size<=65536 for f in p.iterdir()))
            self.assertEqual(checkpoint(read(paths[0]),read(paths[1]),read(paths[2]))['changed_batches'],[])
    def test_missing_chunk_fails(self):
        with tempfile.TemporaryDirectory() as d:
            p=Path(d);root=write(p,self.c);head=json.loads(root.read_text())['first_sha256']
            (p/(head+'.json')).unlink()
            with self.assertRaises(OSError):read(root)
    def test_tampered_chunk_fails(self):
        with tempfile.TemporaryDirectory() as d:
            p=Path(d);root=write(p,self.c);head=json.loads(root.read_text())['first_sha256']
            node=p/(head+'.json');data=json.loads(node.read_text());data['index']=9;node.write_text(json.dumps(data))
            with self.assertRaises(ValueError):read(root)
    def test_authorizing_record_rejected(self):
        with tempfile.TemporaryDirectory() as d:
            with self.assertRaises(ValueError):write(Path(d),dict(self.c,authorizing=True))
