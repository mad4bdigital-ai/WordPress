import sys,unittest,copy
from pathlib import Path
sys.path.insert(0,str(Path(__file__).resolve().parents[1]))
from database_transactional_readiness import review
from database_schema_census import CONTRACT
class TransactionalReadinessTests(unittest.TestCase):
    def setUp(self):
        self.i={'company':'fixture','site_uuid':'site','origin':'https://fixture.test','environment':'staging'}
        self.row={'table':{'TABLE_TYPE':'BASE TABLE','ENGINE':'InnoDB'},'columns':[{'COLUMN_NAME':'id'}],'keys':[],'constraints':[],'indexes':[]}
        self.s={'contract':CONTRACT,**self.i,'enrolled':True,'read_only':True,'authorizing':False,'complete_schema_verified':False,'tables':{'a':copy.deepcopy(self.row),'b':copy.deepcopy(self.row)}}
    def test_all_candidates_not_authority(self):
        r=review(self.i,self.s);self.assertTrue(r['all_observed_innodb_candidates']);self.assertFalse(r['transaction_snapshot_verified']);self.assertFalse(r['authorizing'])
    def test_mixed_engines(self):
        self.s['tables']['b']['table']['ENGINE']='MyISAM'
        r=review(self.i,self.s);self.assertEqual(r['state_counts']['ENGINE_CONSISTENCY_REVIEW'],1);self.assertFalse(r['all_observed_innodb_candidates'])
    def test_missing_and_external_reference(self):
        for k in ({'reference_scope':'same_site_prefix','reference_table':'missing'},{'reference_scope':'external_or_unresolved'}):
            self.s['tables']['b']['keys']=[k];self.assertEqual(review(self.i,self.s)['state_counts']['UNRESOLVED_REFERENCE_REVIEW'],1)
    def test_view_and_unknown_engine(self):
        self.s['tables']['a']['table']['TABLE_TYPE']='VIEW';self.s['tables']['b']['table']['ENGINE']=None
        self.assertEqual(review(self.i,self.s)['state_counts'],{'NON_BASE_TABLE_REVIEW':1,'ENGINE_CONSISTENCY_REVIEW':1})
    def test_identity_mismatch(self):
        with self.assertRaises(ValueError):review(dict(self.i,site_uuid='other'),self.s)
