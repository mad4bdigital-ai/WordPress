import sys,unittest,copy
from pathlib import Path
sys.path.insert(0,str(Path(__file__).resolve().parents[1]))
from database_resource_catalog import catalog,digest
class CatalogTests(unittest.TestCase):
    def setUp(self):
        self.c={'contract':'mad4b.database.structural-census-comparison.v1','authorizing':False,'mutation_performed':False,'source_site_uuid':'s','target_site_uuid':'t','target_environment':'production','tables':[{'table':'items','state':'SOURCE_ONLY_PROVIDER_REVIEW','source_sha256':'a','target_sha256':None}]}
        self.j={'contract':'mad4b.database.jet-storage-review.v1','census_sha256':digest(self.c),'authorizing':False,'mutation_performed':False,'tables':[{'table':'items','source_links':[{}],'target_links':[{}]}]}
    def test_different_physical_observations(self):
        r=catalog(self.c,{'jet':self.j});row=r['tables'][0]
        self.assertEqual(row['state'],'EVIDENCE_REVIEW_REQUIRED')
        self.assertIn('TARGET_PHYSICAL_OBSERVATIONS_DIFFER',row['review_reasons'])
        self.assertFalse(row['migration_eligible'])
    def test_census_digest_mismatch(self):
        self.j['census_sha256']='bad'
        with self.assertRaises(ValueError):catalog(self.c,{'jet':self.j})
    def test_missing_is_not_absent(self):
        r=catalog(self.c,{})
        self.assertEqual(len(r['missing_evidence_channels']),5)
        self.assertEqual(r['tables'][0]['state'],'PROVIDER_UNOBSERVED')
        self.assertFalse(r['single_live_snapshot_verified'])
    def test_unknown_table_rejected(self):
        self.j['tables'][0]['table']='foreign'
        with self.assertRaises(ValueError):catalog(self.c,{'jet':self.j})

    def test_token_is_not_provider_ownership(self):
        from database_ddl_source_review import table_token_review
        doc=table_token_review(self.c,{'items':[{'component':'fixture'}]}, {})
        row=catalog(self.c,{'installed_tokens':doc})['tables'][0]
        self.assertEqual(row['state'],'STATIC_CANDIDATE_ONLY')
        self.assertEqual(row['signals'],['INSTALLED_TABLE_NAME_TOKEN'])
        self.assertFalse(row['owner_verified'])
        self.assertFalse(row['migration_eligible'])

    def test_local_storage_drift_survives_catalog_projection(self):
        self.j['tables'][0].update(state='LOCAL_RELATION_STORAGE_CONTRACT_DRIFT',target_links=[])
        row=catalog(self.c,{'jet':self.j})['tables'][0]
        self.assertEqual(row['state'],'EVIDENCE_REVIEW_REQUIRED')
        self.assertIn('LOCAL_RELATION_STORAGE_CONTRACT_DRIFT',row['review_reasons'])
        self.assertFalse(row['owner_verified'])
        self.assertFalse(row['migration_eligible'])

    def impact_fixture(self):
        self.c['tables'].extend([
            {'table':'rates','state':'OBSERVED_METADATA_MATCH','source_sha256':'b','target_sha256':'b'},
            {'table':'local','state':'PRESERVE_TARGET_ONLY','source_sha256':None,'target_sha256':'c'}])
        def side(seeds,affected):
            return {'seed_tables':seeds,'affected_tables':affected,
                'visited_count':len(seeds)+len(affected),'unresolved_reference_count':0,
                'scope':'observed_site_local_column_pairs','dependency_closure_verified':False,'authorizing':False}
        self.c['dependency_impact']={
            'source':side(['items'],[{'table':'rates','distance':1}]),
            'target':side(['local'],[])}
    def test_impact_projection_preserves_schema_and_owner_states(self):
        self.impact_fixture()
        result=catalog(self.c,{})
        rows={r['table']:r for r in result['tables']}
        self.assertEqual(rows['items']['dependency_review']['source'],{'state':'CHANGED_TABLE_SEED','distance':0})
        self.assertEqual(rows['rates']['dependency_review']['source'],{'state':'OBSERVED_DEPENDENT','distance':1})
        self.assertEqual(rows['rates']['dependency_review']['target'],{'state':'NO_OBSERVED_IMPACT','distance':None})
        self.assertEqual(rows['local']['state'],'PRESERVE_TARGET_ONLY')
        self.assertFalse(rows['rates']['migration_eligible'])
        self.assertFalse(rows['rates']['owner_verified'])
    def test_legacy_census_distinct_from_empty_impact(self):
        row=catalog(self.c,{})['tables'][0]
        self.assertEqual(row['dependency_review']['source']['state'],'NOT_OBSERVED')
    def test_foreign_side_or_duplicate_impact_not_projected(self):
        self.impact_fixture()
        impact=self.c['dependency_impact']['source']
        for rows in ([{'table':'local','distance':1}],
                     [{'table':'rates','distance':1},{'table':'rates','distance':2}],
                     [{'table':'rates','distance':True}]):
            impact['affected_tables']=rows;impact['visited_count']=1+len(rows)
            result=catalog(self.c,{})
            self.assertEqual(result['tables'][0]['dependency_review']['source']['state'],'INVALID_OBSERVATION')
    def test_incorrect_seed_set_is_not_accepted(self):
        self.impact_fixture()
        self.c['dependency_impact']['source']['seed_tables']=[]
        result=catalog(self.c,{})
        self.assertEqual(result['tables'][0]['dependency_review']['source']['state'],'INVALID_OBSERVATION')

    def test_storage_context_disagreement_remains_visible(self):
        self.j['tables'][0].update(source_links=[],target_links=[],
            state='LOCAL_STORAGE_OBSERVATION_DISAGREEMENT',
            custom_meta_census_disagreement=['source'])
        row=catalog(self.c,{'jet':self.j})['tables'][0]
        self.assertIn('LOCAL_STORAGE_OBSERVATION_DISAGREEMENT',row['review_reasons'])
        self.assertEqual(row['state'],'EVIDENCE_REVIEW_REQUIRED')
        self.assertFalse(row['migration_eligible'])
    def test_target_only_context_disagreement_preserves_target(self):
        self.c['tables'][0].update(state='PRESERVE_TARGET_ONLY',source_sha256=None,target_sha256='b')
        self.j['census_sha256']=digest(self.c)
        self.j['tables'][0].update(source_links=[],target_links=[],
            state='PRESERVE_TARGET_ONLY',custom_meta_census_disagreement=['target'])
        row=catalog(self.c,{'jet':self.j})['tables'][0]
        self.assertIn('LOCAL_STORAGE_OBSERVATION_DISAGREEMENT',row['review_reasons'])
        self.assertEqual(row['state'],'PRESERVE_TARGET_ONLY')

    def test_shared_post_context_reason_independent_of_state(self):
        for state in ('LOCAL_RELATION_STORAGE_CONTRACT_DRIFT','AMBIGUOUS_LOCAL_STORAGE_REVIEW'):
            with self.subTest(state=state):
                self.j['tables'][0].update(state=state,target_links=[],
                    shared_post_context_review={'source':['hotel','tour'],'target':[]})
                row=catalog(self.c,{'jet':self.j})['tables'][0]
                self.assertIn('SHARED_POST_STORAGE_CONTEXT_REVIEW',row['review_reasons'])
                self.assertFalse(row['owner_verified'])

    def test_empty_shared_contexts_do_not_report_conflict(self):
        self.j['tables'][0].update(target_links=[],shared_post_context_review={'source':[],'target':[]})
        row=catalog(self.c,{'jet':self.j})['tables'][0]
        self.assertNotIn('SHARED_POST_STORAGE_CONTEXT_REVIEW',row['review_reasons'])
