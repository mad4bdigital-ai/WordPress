import copy,sys,unittest
from pathlib import Path
sys.path.insert(0,str(Path(__file__).resolve().parents[1]))
from compare import table_schema_review,digest

class DatabaseSchemaReview(unittest.TestCase):
    def setUp(self):
        self.a={'site_uuid':'source','origin':'https://source.test','environment':'staging',
            'definition_tables':{'jet_cct_items':[['id','bigint','NO','PRI'],['label','text','YES','']]}}
        self.b=copy.deepcopy(self.a)
        self.b.update(site_uuid='target',origin='https://target.test')
    def review(self):
        return table_schema_review(self.a,self.b,{})
    def test_equal_partial_schema_never_certifies_full_schema(self):
        r=self.review()
        self.assertEqual(r['tables'][0]['state'],'COLUMN_OBSERVATIONS_MATCH')
        self.assertFalse(r['complete_schema_verified'])
        self.assertFalse(r['authorizing'])
    def test_column_changes_and_tenant_only_preserve(self):
        self.b['definition_tables']['jet_cct_items']=[['id','int','NO','PRI'],['local','text','YES','']]
        row,=self.review()['tables']
        self.assertEqual({x['column']:x['state'] for x in row['columns']},
            {'id':'COLUMN_MIGRATION_REVIEW','label':'ADDITIVE_COLUMN_REVIEW','local':'PRESERVE_TARGET_ONLY_COLUMN'})
        self.assertTrue(row['preserve_local_rows'])
        self.assertFalse(row['ddl_ready'])
        self.assertEqual(row['candidate_sha256'],digest({k:v for k,v in row.items() if k!='candidate_sha256'}))
    def test_source_only_and_target_only_tables(self):
        self.b['definition_tables']={'jet_cct_local':[['id','int','NO','PRI']]}
        states={x['table_identity']:x['state'] for x in self.review()['tables']}
        self.assertEqual(states,{'jet_cct_items':'SOURCE_ONLY_TABLE_VERIFY_PROVIDER_AND_MIGRATION',
                                 'jet_cct_local':'PRESERVE_TARGET_ONLY_TABLE'})
    def test_duplicate_or_empty_or_invalid_not_absent(self):
        for value in ([],None,[['id','int','NO','PRI']]*2,[['id','int','?', 'PRI']]):
            self.b['definition_tables']['jet_cct_items']=value
            row,=self.review()['tables']
            self.assertEqual(row['state'],'INCOMPLETE_OR_AMBIGUOUS_SCHEMA')
            self.assertEqual(row['columns'],[])
    def test_missing_inventory(self):
        self.b.pop('definition_tables')
        self.assertEqual(self.review()['state'],'NOT_OBSERVED')
    def test_column_order_is_not_exact(self):
        self.b['definition_tables']['jet_cct_items'].reverse()
        self.assertEqual(self.review()['tables'][0]['state'],'COLUMN_ORDER_REVIEW')
