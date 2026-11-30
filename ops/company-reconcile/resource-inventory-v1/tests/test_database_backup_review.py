import copy,sys,unittest
from pathlib import Path
sys.path.insert(0,str(Path(__file__).resolve().parents[1]))
from database_backup_review import review,bytes_sha256
from database_schema_preimage import review as preimage_review
from database_schema_census import compare,CONTRACT
from compare import digest
class BackupReviewTests(unittest.TestCase):
    def setUp(self):
        self.identity={'site_uuid':'fixture-target','origin':'https://fixture.test','environment':'staging'}
        row={'table':{'ENGINE':'InnoDB'},'columns':[{'COLUMN_NAME':'id'}],'indexes':[],'constraints':[],'keys':[]}
        self.t={'contract':CONTRACT,**self.identity,'enrolled':True,'read_only':True,'authorizing':False,'complete_schema_verified':False,'tables':{'items':row}}
        s=copy.deepcopy(self.t);s.update(site_uuid='fixture-source',origin='https://source.test')
        s['tables']['absent']=row
        self.c=compare(s,self.t);self.p=preimage_review(self.c,self.t,self.identity)
        self.artifact=bytes_sha256(b'synthetic backup bytes')
        self.m={'contract':'mad4b.database.backup-evidence.v1',**self.identity,'authorizing':False,
            'preimage_sha256':digest(self.p),'artifact_sha256':self.artifact,
            'database_identity_sha256':'a'*64,'tables':{'items':digest(row)}}
    def run_review(self):
        return review(self.c,self.p,self.identity,self.m,self.artifact)
    def test_consistency_never_proves_restore(self):
        r=self.run_review()
        self.assertEqual(r['state'],'DECLARED_SCOPE_AND_DIGESTS_CONSISTENT')
        for k in ('backup_origin_verified','backup_contents_verified','restore_verified','migration_eligible','authorizing'):
            self.assertFalse(r[k])
    def test_wrong_target(self):
        self.m['site_uuid']='foreign'
        with self.assertRaises(ValueError):self.run_review()
    def test_wrong_artifact(self):
        self.artifact='b'*64
        with self.assertRaises(ValueError):self.run_review()
    def test_wrong_table(self):
        self.m['tables']['foreign']='a'*64
        with self.assertRaises(ValueError):self.run_review()
    def test_absent_table_not_backup_coverage(self):
        self.m['tables']['absent']='a'*64
        with self.assertRaises(ValueError):self.run_review()
    def test_changed_preimage(self):
        self.t['tables']['items']['indexes']=[{'INDEX_NAME':'changed'}]
        self.p=preimage_review(self.c,self.t,self.identity)
        self.m['preimage_sha256']=digest(self.p)
        with self.assertRaises(ValueError):self.run_review()
    def test_wrong_census(self):
        self.p['baseline_sha256']='b'*64
        self.m['preimage_sha256']=digest(self.p)
        with self.assertRaises(ValueError):self.run_review()
