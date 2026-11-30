import copy,sys,unittest
from pathlib import Path
sys.path.insert(0,str(Path(__file__).resolve().parents[1]))
import database_schema_preimage as p
from database_schema_census import compare,CONTRACT
class PreimageTests(unittest.TestCase):
    def setUp(self):
        self.identity={'site_uuid':'t','origin':'https://target.test','environment':'production'}
        self.row={'table':{'ENGINE':'InnoDB'},'columns':[{'COLUMN_NAME':'id'}],'indexes':[],'constraints':[],'keys':[]}
        self.t={'contract':CONTRACT,**self.identity,'enrolled':True,'read_only':True,'authorizing':False,'complete_schema_verified':False,'tables':{'items':self.row}}
        self.s=copy.deepcopy(self.t);self.s.update(site_uuid='s',origin='https://source.test',environment='staging')
        self.s['tables']['missing']=copy.deepcopy(self.row)
        self.c=compare(self.s,self.t)
    def test_match_not_atomic_or_authority(self):
        r=p.review(self.c,self.t,self.identity)
        self.assertEqual(r['state_counts'],{'OBSERVED_PREIMAGE_MATCH':1,'EXPECTED_ABSENCE_UNCHANGED':1})
        self.assertFalse(r['atomic_cas_verified']);self.assertFalse(r['authorizing'])
    def test_changed_table(self):
        self.t['tables']['items']['indexes']=[{'INDEX_NAME':'changed'}]
        self.assertEqual(p.review(self.c,self.t,self.identity)['state'],'OBSERVED_PREIMAGE_DRIFT')
    def test_appeared_disappeared_and_unexpected(self):
        self.t['tables']={'missing':self.row,'new':self.row}
        self.assertEqual(p.review(self.c,self.t,self.identity)['state_counts'],
                         {'TABLE_DISAPPEARED':1,'TABLE_APPEARED':1,'NEW_TABLE_OUTSIDE_BASELINE':1})
    def test_foreign_identity(self):
        with self.assertRaises(ValueError):p.review(self.c,dict(self.t,site_uuid='foreign'),self.identity)
    def test_invalid_baseline(self):
        self.c['tables'][0]['target_sha256']=None
        with self.assertRaises(ValueError):p.review(self.c,self.t,self.identity)
    def test_duplicate_baseline(self):
        self.c['tables'].append(self.c['tables'][0])
        with self.assertRaises(ValueError):p.review(self.c,self.t,self.identity)
