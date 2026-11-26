import copy,sys,unittest
from pathlib import Path
sys.path.insert(0,str(Path(__file__).resolve().parents[1]))
from database_schema_batch_plan import plan
from database_schema_census import CONTRACT
class BatchTests(unittest.TestCase):
    def setUp(self):
        self.i={'company':'example','environment':'staging','site_uuid':'site','origin':'https://fixture.test'}
        self.row={'table':{'TABLE_TYPE':'BASE TABLE'},'columns':[{'COLUMN_NAME':'id'}],'indexes':[],'constraints':[],'keys':[]}
        self.s={'contract':CONTRACT,**self.i,'enrolled':True,'read_only':True,'authorizing':False,'complete_schema_verified':False,
                'tables':{'item_%04d'%i:copy.deepcopy(self.row) for i in range(1200)}}
    def test_no_total_count_cap(self):
        r=plan(self.i,self.s,'wp_',500000)
        self.assertEqual(r['planned_tables'],1200)
        self.assertTrue(all(len(b['tables'])<=32 for b in r['batches']))
        self.assertFalse(r['authorizing'])
    def test_budget_changes_batch_size_not_coverage(self):
        small=plan(self.i,self.s,'wp_',500);large=plan(self.i,self.s,'wp_',5000)
        self.assertGreater(len(small['batches']),len(large['batches']))
        self.assertEqual(small['planned_tables'],large['planned_tables'])
    def test_oversize_and_view_not_silently_dropped(self):
        self.s['tables']['view']=copy.deepcopy(self.row);self.s['tables']['view']['table']['TABLE_TYPE']='VIEW'
        self.s['tables']['huge']=copy.deepcopy(self.row);self.s['tables']['huge']['columns']=[{'COLUMN_NAME':'x'*2000}]
        r=plan(self.i,self.s,'wp_',500)
        self.assertEqual(r['pending_review_tables'],2);self.assertEqual(r['observed_tables'],1202)
    def test_cross_bundle_reference_visible(self):
        self.s['tables']['item_0000']['keys']=[{'reference_scope':'same_site_prefix','reference_table':'item_1199'}]
        r=plan(self.i,self.s,'wp_',500000)
        self.assertIn('item_1199',r['batches'][0]['reference_tables_outside_batch'])
        self.assertFalse(r['dependency_closure_verified'])
    def test_identity_mismatch(self):
        with self.assertRaises(ValueError):plan(dict(self.i,site_uuid='foreign'),self.s,'wp_',500)
