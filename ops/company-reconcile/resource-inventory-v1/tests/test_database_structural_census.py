import copy,sys,unittest
from pathlib import Path
from unittest.mock import patch
sys.path.insert(0,str(Path(__file__).resolve().parents[1]))
import database_schema_census as c
class CensusTests(unittest.TestCase):
    def setUp(self):
        self.identity={'company':'example','site_uuid':'target','origin':'https://example.test','environment':'production'}
        self.row={'table':{'ENGINE':'InnoDB'},'columns':[{'COLUMN_NAME':'id'}],'indexes':[],'constraints':[],'keys':[]}
        self.a={'contract':c.CONTRACT,'site_uuid':'source','origin':'https://source.test','environment':'staging','enrolled':True,'read_only':True,'authorizing':False,'complete_schema_verified':False,'tables':{'items':self.row}}
        self.b=copy.deepcopy(self.a);self.b.update({k:self.identity[k] for k in ('site_uuid','origin','environment')})
    def test_matches_never_authorize(self):
        c.validate(self.b,self.identity)
        r=c.compare(self.a,self.b)
        self.assertEqual(r['tables'][0]['state'],'OBSERVED_METADATA_MATCH')
        self.assertFalse(r['complete_schema_verified'])
        self.assertFalse(r['authorizing'])
    def test_metadata_change_and_preserve_target(self):
        self.b['tables']['items']['indexes']=[{'INDEX_NAME':'new'}]
        self.b['tables']['local']=self.row
        r=c.compare(self.a,self.b)
        self.assertEqual(r['tables'][0]['different_families'],['indexes'])
        self.assertEqual(r['tables'][1]['state'],'PRESERVE_TARGET_ONLY')
    def test_identity_and_incomplete_columns_denied(self):
        with self.assertRaises(ValueError):c.validate(dict(self.b,site_uuid='wrong'),self.identity)
        self.b['tables']['items']['columns']=[]
        with self.assertRaises(ValueError):c.validate(self.b,self.identity)
    def test_no_remote_fallback(self):
        with patch.object(c.live,'reader_selection',return_value='PINNED_STAGING_READ'),patch.object(c.live,'local_operator') as operator:
            with self.assertRaisesRegex(ValueError,'NOT_QUALIFIED'):c.local_snapshot(self.identity,{'scopes':{}},None)
            operator.assert_not_called()

    def test_scope_conflict_rejected_before_reader(self):
        key='example:production'
        scope={'allow_operator':True,'site_uuid':'foreign'}
        binding={'site_uuid':'target','canonical_origin':self.identity['origin'],'target_container':'php-fixture'}
        with patch.object(c.live,'reader_selection',return_value='ORIGINAL_LOCAL_WPCLI_READ'),patch.object(c.live,'local_operator') as op:
            with self.assertRaisesRegex(ValueError,'IDENTITY_CONFLICT'):
                c.local_snapshot(self.identity,{'scopes':{key:scope}},binding)
            op.assert_not_called()
    def test_busy_final_read_discards_snapshot(self):
        from unittest.mock import Mock
        class Deferred(Exception): pass
        class Blocked(Exception): pass
        m=Mock();m.Deferred=Deferred;m.Blocked=Blocked
        m.exact_container.return_value=('resolved',{'proof':'before'})
        m.wp.return_value=self.b
        m.origin_proof.side_effect=Deferred('wpcli_slot_busy')
        key='example:production'
        binding={'site_uuid':'target','canonical_origin':self.identity['origin'],'target_container':'php-fixture'}
        with patch.object(c.live,'reader_selection',return_value='ORIGINAL_LOCAL_WPCLI_READ'),patch.object(c.live,'local_operator',return_value=m):
            with self.assertRaises(c.CensusDeferred):
                c.local_snapshot(self.identity,{'scopes':{key:{'allow_operator':True}}},binding)
        self.assertEqual(m.wp.call_count,1)

    def test_column_identity_and_attribute_drift(self):
        self.a['tables']['items']['columns']=[
            {'COLUMN_NAME':'id','COLUMN_TYPE':'bigint','ORDINAL_POSITION':'1'},
            {'COLUMN_NAME':'label','COLUMN_TYPE':'text','ORDINAL_POSITION':'2'}]
        self.b['tables']['items']['columns']=[
            {'COLUMN_NAME':'id','COLUMN_TYPE':'int','ORDINAL_POSITION':'1'},
            {'COLUMN_NAME':'local','COLUMN_TYPE':'text','ORDINAL_POSITION':'2'}]
        row=c.compare(self.a,self.b)['tables'][0]['column_review']
        self.assertEqual(row['state'],'OBSERVED_COLUMN_DIFFERENCES')
        self.assertEqual(row['source_only'],['label'])
        self.assertEqual(row['target_only'],['local'])
        self.assertEqual(row['different'],[{'column':'id','attributes':['COLUMN_TYPE']}])
        self.assertFalse(row['complete_schema_verified'])
    def test_duplicate_column_identity_is_unresolved(self):
        self.b['tables']['items']['columns']=[{'COLUMN_NAME':'id'},{'COLUMN_NAME':'id'}]
        row=c.compare(self.a,self.b)['tables'][0]['column_review']
        self.assertEqual(row['state'],'COLUMN_IDENTITY_UNRESOLVED')
        self.assertEqual(row['different'],[])
    def test_one_sided_table_is_not_missing_columns(self):
        self.b['tables']={}
        row=c.compare(self.a,self.b)['tables'][0]['column_review']
        self.assertEqual(row['state'],'TABLE_PAIR_NOT_OBSERVED')
        self.assertEqual(row['source_only'],[])
    def test_equal_column_names_do_not_hide_attribute_changes(self):
        self.a['tables']['items']['columns']=[{'COLUMN_NAME':'id','default_sha256':'a'*64}]
        self.b['tables']['items']['columns']=[{'COLUMN_NAME':'id','default_sha256':'b'*64}]
        row=c.compare(self.a,self.b)['tables'][0]['column_review']
        self.assertEqual(row['different'],[{'column':'id','attributes':['default_sha256']}])
        self.assertNotIn('a'*64,str(row))
    def test_column_order_observed(self):
        self.a['tables']['items']['columns']=[{'COLUMN_NAME':'id'},{'COLUMN_NAME':'label'}]
        self.b['tables']['items']['columns']=list(reversed(self.a['tables']['items']['columns']))
        row=c.compare(self.a,self.b)['tables'][0]['column_review']
        self.assertEqual(row['state'],'OBSERVED_COLUMN_DIFFERENCES')
        self.assertTrue(row['order_differs'])
        self.assertEqual(row['different'],[])

    def test_composite_index_member_order(self):
        a=[{'INDEX_NAME':'pair','SEQ_IN_INDEX':'1','COLUMN_NAME':'id'},
           {'INDEX_NAME':'pair','SEQ_IN_INDEX':'2','COLUMN_NAME':'label'}]
        b=[dict(a[0],COLUMN_NAME='label'),dict(a[1],COLUMN_NAME='id')]
        self.a['tables']['items']['indexes']=a
        self.b['tables']['items']['indexes']=b
        review=c.compare(self.a,self.b)['tables'][0]['index_review']
        self.assertEqual(review['state'],'OBSERVED_DIFFERENCES')
        self.assertEqual(review['different'][0]['member_differences'],
            [{'position':1,'attributes':['COLUMN_NAME']},{'position':2,'attributes':['COLUMN_NAME']}])
    def test_index_duplicate_and_gap_unresolved(self):
        for seq in ('1','3'):
            self.b['tables']['items']['indexes']=[
                {'INDEX_NAME':'pair','SEQ_IN_INDEX':'1'},
                {'INDEX_NAME':'pair','SEQ_IN_INDEX':seq}]
            self.assertEqual(c.compare(self.a,self.b)['tables'][0]['index_review']['state'],'IDENTITY_UNRESOLVED')
    def test_constraint_type_and_target_only(self):
        self.a['tables']['items']['constraints']=[{'CONSTRAINT_NAME':'rule','CONSTRAINT_TYPE':'UNIQUE'}]
        self.b['tables']['items']['constraints']=[{'CONSTRAINT_NAME':'rule','CONSTRAINT_TYPE':'CHECK'},
            {'CONSTRAINT_NAME':'local','CONSTRAINT_TYPE':'CHECK'}]
        review=c.compare(self.a,self.b)['tables'][0]['constraint_review']
        self.assertEqual(review['target_only'],['local'])
        self.assertEqual(review['different'][0]['attributes'],['CONSTRAINT_TYPE'])
    def test_composite_foreign_key_reference_drift(self):
        self.a['tables']['items']['keys']=[
            {'CONSTRAINT_NAME':'ref','ORDINAL_POSITION':'1','reference_table':'items','REFERENCED_COLUMN_NAME':'id'},
            {'CONSTRAINT_NAME':'ref','ORDINAL_POSITION':'2','reference_table':'items','REFERENCED_COLUMN_NAME':'label'}]
        self.b['tables']['items']['keys']=copy.deepcopy(self.a['tables']['items']['keys'])
        self.b['tables']['items']['keys'][1]['REFERENCED_COLUMN_NAME']='other'
        review=c.compare(self.a,self.b)['tables'][0]['key_review']
        self.assertEqual(review['different'][0]['member_differences'],[{'position':2,'attributes':['REFERENCED_COLUMN_NAME']}])
        self.assertFalse(review['complete_schema_verified'])
    def test_empty_observed_indexes_and_absent_table(self):
        self.assertEqual(c.compare(self.a,self.b)['tables'][0]['index_review']['state'],'OBSERVED_MATCH')
        self.b['tables']={}
        self.assertEqual(c.compare(self.a,self.b)['tables'][0]['index_review']['state'],'TABLE_PAIR_NOT_OBSERVED')
    def test_index_membership_difference(self):
        self.a['tables']['items']['indexes']=[{'INDEX_NAME':'pair','SEQ_IN_INDEX':'1'},{'INDEX_NAME':'pair','SEQ_IN_INDEX':'2'}]
        self.b['tables']['items']['indexes']=[{'INDEX_NAME':'pair','SEQ_IN_INDEX':'1'}]
        review=c.compare(self.a,self.b)['tables'][0]['index_review']
        self.assertEqual(review['different'][0]['source_only_positions'],[2])

    def reference_fixture(self):
        a=copy.deepcopy(self.a)
        a['tables']['rates']=copy.deepcopy(self.row)
        a['tables']['rates']['keys']=[{
            'CONSTRAINT_NAME':'rate_item','ORDINAL_POSITION':'1','COLUMN_NAME':'id',
            'reference_scope':'same_site_prefix','reference_table':'items','REFERENCED_COLUMN_NAME':'id'}]
        return a
    def test_exact_local_reference_and_direct_dependents(self):
        a=self.reference_fixture()
        r=c.reference_review(a)
        self.assertEqual(r['references'][0]['state'],'LOCAL_COLUMN_PAIR_OBSERVED')
        self.assertEqual(r['direct_dependents'],{'items':['rates']})
        self.assertFalse(r['dependency_closure_verified'])
    def test_target_column_missing_and_ambiguous(self):
        a=self.reference_fixture()
        for columns,state in [([{'COLUMN_NAME':'other'}],'REFERENCED_COLUMN_UNOBSERVED'),
                              ([{'COLUMN_NAME':'id'},{'COLUMN_NAME':'id'}],'REFERENCED_COLUMN_AMBIGUOUS')]:
            a['tables']['items']['columns']=columns
            r=c.reference_review(a)
            self.assertEqual(r['references'][0]['state'],state)
            self.assertEqual(r['direct_dependents'],{})
    def test_source_column_missing(self):
        a=self.reference_fixture()
        a['tables']['rates']['columns']=[{'COLUMN_NAME':'other'}]
        self.assertEqual(c.reference_review(a)['references'][0]['state'],'LOCAL_COLUMN_UNOBSERVED')
    def test_reference_not_resolved_by_other_site(self):
        a=self.reference_fixture()
        b=copy.deepcopy(a);b.update(site_uuid='target',origin='https://target.test')
        del b['tables']['items']
        r=c.compare(a,b)['reference_review']
        self.assertEqual(r['source']['references'][0]['state'],'LOCAL_COLUMN_PAIR_OBSERVED')
        self.assertEqual(r['target']['references'][0]['state'],'REFERENCED_TABLE_UNOBSERVED')
    def test_external_and_non_reference_distinct(self):
        a=self.reference_fixture()
        row=a['tables']['rates']['keys'][0]
        row['reference_scope']='external_or_unresolved'
        r=c.reference_review(a)
        self.assertEqual(r['references'][0]['state'],'EXTERNAL_OR_UNRESOLVED')
        self.assertEqual(r['direct_dependents'],{})
        row['reference_scope']='none'
        row['reference_table']=None;row['REFERENCED_COLUMN_NAME']=None
        self.assertEqual(c.reference_review(a)['references'],[])
    def test_missing_reference_scope_remains_visible(self):
        a=self.reference_fixture()
        del a['tables']['rates']['keys'][0]['reference_scope']
        self.assertEqual(c.reference_review(a)['references'][0]['state'],'REFERENCE_SCOPE_UNOBSERVED')

    def impact_fixture(self):
        a=self.reference_fixture()
        a['tables']['bookings']=copy.deepcopy(self.row)
        a['tables']['bookings']['keys']=[{
            'CONSTRAINT_NAME':'booking_rate','ORDINAL_POSITION':'1','COLUMN_NAME':'id',
            'reference_scope':'same_site_prefix','reference_table':'rates','REFERENCED_COLUMN_NAME':'id'}]
        b=copy.deepcopy(a);b.update(site_uuid='target',origin='https://target.test')
        b['tables']['items']['columns'][0]['COLUMN_TYPE']='bigint'
        return a,b
    def test_transitive_impact_uses_changed_table_seeds(self):
        a,b=self.impact_fixture()
        result=c.compare(a,b)['dependency_impact']['target']
        self.assertEqual(result['seed_tables'],['items'])
        self.assertEqual(result['affected_tables'],[{'table':'rates','distance':1},{'table':'bookings','distance':2}])
        self.assertFalse(result['dependency_closure_verified'])
    def test_cycle_and_self_reference_terminate_without_duplicates(self):
        a,b=self.impact_fixture()
        for doc in (a,b):
            doc['tables']['items']['keys']=[{
                'CONSTRAINT_NAME':'cycle','COLUMN_NAME':'id','reference_scope':'same_site_prefix',
                'reference_table':'bookings','REFERENCED_COLUMN_NAME':'id'},{
                'CONSTRAINT_NAME':'self','COLUMN_NAME':'id','reference_scope':'same_site_prefix',
                'reference_table':'items','REFERENCED_COLUMN_NAME':'id'}]
        result=c.compare(a,b)['dependency_impact']['target']
        self.assertEqual(result['visited_count'],3)
        self.assertEqual([r['table'] for r in result['affected_tables']],['rates','bookings'])
    def test_unresolved_edge_is_not_invented(self):
        a,b=self.impact_fixture()
        for doc in (a,b):
            doc['tables']['bookings']['keys'][0]['REFERENCED_COLUMN_NAME']='missing'
        result=c.compare(a,b)['dependency_impact']['target']
        self.assertEqual(result['affected_tables'],[{'table':'rates','distance':1}])
        self.assertEqual(result['unresolved_reference_count'],1)
    def test_unchanged_graph_has_no_impact_seeds(self):
        a,b=self.impact_fixture()
        b['tables']=copy.deepcopy(a['tables'])
        result=c.compare(a,b)['dependency_impact']['target']
        self.assertEqual(result['seed_tables'],[])
        self.assertEqual(result['affected_tables'],[])
    def test_shortest_distance_and_multiple_seeds(self):
        a,b=self.impact_fixture()
        b['tables']['rates']['columns'][0]['COLUMN_TYPE']='int'
        result=c.compare(a,b)['dependency_impact']['target']
        self.assertEqual(result['seed_tables'],['items','rates'])
        self.assertEqual(result['affected_tables'],[{'table':'bookings','distance':1}])
    def test_one_sided_seed_stays_local(self):
        a,b=self.impact_fixture()
        del b['tables']['items']
        result=c.compare(a,b)['dependency_impact']
        self.assertEqual(result['source']['seed_tables'],['items'])
        self.assertEqual(result['target']['seed_tables'],[])
        self.assertEqual(result['target']['affected_tables'],[])
