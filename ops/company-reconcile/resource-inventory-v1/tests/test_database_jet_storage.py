import sys,unittest,copy
from pathlib import Path
sys.path.insert(0,str(Path(__file__).resolve().parents[1]))
import database_jet_storage as j
class StorageTests(unittest.TestCase):
    def setUp(self):
        self.s={'site_uuid':'source','origin':'https://source.test','environment':'staging','definitions':[]}
        self.t={'site_uuid':'target','origin':'https://target.test','environment':'production','definitions':[]}
        self.c={'contract':'mad4b.database.structural-census-comparison.v1','authorizing':False,'mutation_performed':False,'source_site_uuid':'source','target_site_uuid':'target','target_origin':'https://target.test','target_environment':'production','tables':[{'table':'jet_rel_default','state':'OBSERVED_METADATA_MATCH'}]}
    def row(self,id,shared=True):
        return {'family':'relation','local_definition_id':id,'identity_kind':'local_id_only','definition_sha256':'a'*64,'shared_storage':shared,'tables':['jet_rel_default'],'physical_tables':['jet_rel_default']}
    def test_shared_storage_does_not_match_relation_ids(self):
        self.s['definitions']=[self.row(1),self.row(2)];self.t['definitions']=[self.row(3)]
        row=j.review(self.c,self.s,self.t)['tables'][0]
        self.assertEqual(row['state'],'LOCAL_STORAGE_LINK_OBSERVED');self.assertFalse(row['cross_site_relation_identity_verified']);self.assertFalse(row['migration_eligible'])
    def test_ambiguous_non_shared(self):
        self.s['definitions']=[self.row(1,False),self.row(2,False)]
        self.assertEqual(j.review(self.c,self.s,self.t)['tables'][0]['state'],'AMBIGUOUS_LOCAL_STORAGE_REVIEW')
    def test_identity_mismatch(self):
        with self.assertRaises(ValueError):j.review(self.c,self.s,dict(self.t,site_uuid='foreign'))
    def test_physical_table_not_declared(self):
        self.s['definitions']=[dict(self.row(1),physical_tables=['unrelated'])]
        with self.assertRaises(ValueError):j.review(self.c,self.s,self.t)

    def test_runtime_relation_objects_link_even_without_named_definition(self):
        self.s.update(reviewed_source_rules_match=True,plugin_active=True,runtime_observation={
            'state':'REGISTERED_OBJECTS_OBSERVED','relation_storage':[{
                'local_definition_id':42,'observation_kind':'registered_relation_db_object','tables':[
                    {'role':'db','table':'jet_rel_default','physical_table_observed':True},
                    {'role':'meta_db','table':'jet_rel_default_meta','physical_table_observed':True}]}]})
        result=j.review(self.c,self.s,self.t)
        row=result['tables'][0]
        self.assertEqual(row['source_runtime_links'][0]['local_definition_id'],42)
        self.assertTrue(row['runtime_binding_observed'])
        self.assertFalse(row['cross_site_relation_identity_verified'])
        self.assertEqual(result['runtime_tables_outside_census']['source'],['jet_rel_default_meta'])
    def test_runtime_links_require_reviewed_rules(self):
        self.s['runtime_observation']={'state':'REGISTERED_OBJECTS_OBSERVED'}
        with self.assertRaises(ValueError):j.runtime_index(self.s)

    def test_local_relation_runtime_drift_is_not_cross_site_identity(self):
        self.s['definitions']=[self.row(42)]
        self.s.update(reviewed_source_rules_match=True,plugin_active=True,runtime_observation={
            'state':'REGISTERED_OBJECTS_OBSERVED','relation_storage':[{
                'local_definition_id':42,'observation_kind':'registered_relation_db_object','tables':[
                    {'role':'db','table':'jet_rel_42','physical_table_observed':True},
                    {'role':'meta_db','table':'jet_rel_42_meta','physical_table_observed':True}]}]})
        result=j.review(self.c,self.s,self.t)
        self.assertEqual(result['tables'][0]['state'],'LOCAL_RELATION_STORAGE_CONTRACT_DRIFT')
        self.assertEqual(result['local_relation_storage_drift']['source'][0]['local_definition_id'],42)
        self.assertEqual(result['local_relation_storage_drift']['target'],[])
        self.assertEqual(result['runtime_tables_outside_census']['source'],['jet_rel_42','jet_rel_42_meta'])
        self.assertFalse(result['tables'][0]['migration_eligible'])
        self.s['runtime_observation']['relation_storage'][0]['tables'][0]['physical_table_observed']=False
        self.s['runtime_observation']['relation_storage'][0]['tables'][1]['physical_table_observed']=False
        self.assertEqual(j.review(self.c,self.s,self.t)['local_relation_storage_drift']['source'],[])

    def test_configuration_physical_links_outside_census_are_retained(self):
        self.s['definitions']=[self.row(1)]
        self.c['tables']=[]
        result=j.review(self.c,self.s,self.t)
        self.assertEqual(result['configuration_tables_outside_census']['source'],['jet_rel_default'])
        self.assertEqual(result['tables'],[])
        self.assertFalse(result['authorizing'])

    def test_source_only_table_cannot_cover_target_storage_observation(self):
        self.c['tables'][0]['state']='SOURCE_ONLY_PROVIDER_REVIEW'
        self.t['definitions']=[self.row(3)]
        self.t.update(reviewed_source_rules_match=True,plugin_active=True,runtime_observation={
            'state':'REGISTERED_OBJECTS_OBSERVED','custom_meta_storage':[{
                'observation_kind':'registered_metadata_callback_object','table':'jet_rel_default',
                'object_type':'post','object_slug':'tour','physical_table_observed':True}]})
        result=j.review(self.c,self.s,self.t)
        self.assertEqual(result['configuration_tables_outside_census']['target'],['jet_rel_default'])
        self.assertEqual(result['runtime_tables_outside_census']['target'],['jet_rel_default'])
        self.assertEqual(result['tables'][0]['census_coverage'],{'source':True,'target':False})
        self.assertFalse(result['tables'][0]['migration_eligible'])
    def test_target_only_table_cannot_cover_source_storage_observation(self):
        self.c['tables'][0]['state']='PRESERVE_TARGET_ONLY'
        self.s['definitions']=[self.row(1)]
        result=j.review(self.c,self.s,self.t)
        self.assertEqual(result['configuration_tables_outside_census']['source'],['jet_rel_default'])
        self.assertEqual(result['tables'][0]['census_coverage'],{'source':False,'target':True})
        self.assertEqual(result['tables'][0]['state'],'PRESERVE_TARGET_ONLY')
    def test_matched_table_covers_both_sites(self):
        self.s['definitions']=[self.row(1)]
        self.t['definitions']=[self.row(2)]
        result=j.review(self.c,self.s,self.t)
        self.assertEqual(result['configuration_tables_outside_census'],{'source':[],'target':[]})
        self.assertEqual(result['tables'][0]['census_coverage'],{'source':True,'target':True})
    def test_unknown_census_state_does_not_imply_coverage(self):
        self.c['tables'][0]['state']='UNKNOWN'
        self.s['definitions']=[self.row(1)]
        with self.assertRaisesRegex(ValueError,'CENSUS_TABLE_STATE_INVALID'):
            j.review(self.c,self.s,self.t)

    def custom_meta(self,table,slug='tour',present=True,object_type='post'):
        return {'observation_kind':'registered_metadata_callback_object',
                'table':table,'object_type':object_type,'object_slug':slug,
                'physical_table_observed':present}
    def custom_snapshot(self,snapshot,rows):
        snapshot.update(reviewed_source_rules_match=True,plugin_active=True,
            runtime_observation={'state':'REGISTERED_OBJECTS_OBSERVED','custom_meta_storage':rows})
    def test_multiple_tables_for_post_context(self):
        self.custom_snapshot(self.s,[self.custom_meta('jet_rel_default'),self.custom_meta('other_table')])
        r=j.review(self.c,self.s,self.t)
        row,=r['custom_meta_owner_review']['source']['contexts']
        self.assertEqual(row['state'],'MULTIPLE_STORAGE_OBJECTS_REVIEW')
        self.assertEqual(row['tables'],['jet_rel_default','other_table'])
        self.assertEqual(r['tables'][0]['state'],'AMBIGUOUS_LOCAL_STORAGE_REVIEW')
    def test_same_table_duplicate_objects_are_not_unique_owner(self):
        self.custom_snapshot(self.s,[self.custom_meta('jet_rel_default')]*2)
        row=j.review(self.c,self.s,self.t)['custom_meta_owner_review']['source']['contexts'][0]
        self.assertEqual(row['state'],'MULTIPLE_STORAGE_OBJECTS_REVIEW')
        self.assertEqual(row['observation_count'],2)
        self.assertFalse(row['field_mapping_verified'])
    def test_unobserved_physical_table_retains_context(self):
        self.custom_snapshot(self.s,[self.custom_meta('missing_table',present=False)])
        row=j.review(self.c,self.s,self.t)['custom_meta_owner_review']['source']['contexts'][0]
        self.assertEqual(row['state'],'PHYSICAL_TABLE_UNOBSERVED')
        self.assertEqual(row['unobserved_tables'],['missing_table'])
    def test_sites_and_object_types_are_not_merged(self):
        self.custom_snapshot(self.s,[self.custom_meta('jet_rel_default'),self.custom_meta('other_table',object_type='term')])
        self.custom_snapshot(self.t,[self.custom_meta('other_table')])
        r=j.review(self.c,self.s,self.t)['custom_meta_owner_review']
        self.assertEqual(len(r['source']['contexts']),1)
        self.assertEqual(r['source']['contexts'][0]['state'],'SINGLE_STORAGE_OBJECT_OBSERVED')
        self.assertEqual(r['target']['contexts'][0]['tables'],['other_table'])
    def test_unavailable_registry_not_empty(self):
        r=j.review(self.c,self.s,self.t)['custom_meta_owner_review']['source']
        self.assertEqual(r['state'],'NOT_OBSERVED')
        self.custom_snapshot(self.s,[])
        r=j.review(self.c,self.s,self.t)['custom_meta_owner_review']['source']
        self.assertEqual(r['state'],'OBSERVED')
        self.assertEqual(r['contexts'],[])

    def test_unobserved_runtime_table_retains_census_context(self):
        self.custom_snapshot(self.s,[self.custom_meta('jet_rel_default',present=False)])
        result=j.review(self.c,self.s,self.t)
        row,=result['tables']
        self.assertEqual(row['source_runtime_links'],[])
        self.assertEqual(row['custom_meta_contexts']['source'][0]['object_slug'],'tour')
        self.assertEqual(row['custom_meta_contexts']['target'],[])
        self.assertEqual(row['custom_meta_census_disagreement'],['source'])
        self.assertEqual(row['state'],'LOCAL_STORAGE_OBSERVATION_DISAGREEMENT')
        self.assertFalse(row['migration_eligible'])
    def test_contexts_on_two_sites_remain_independent(self):
        self.custom_snapshot(self.s,[self.custom_meta('jet_rel_default',slug='source_tours')])
        self.custom_snapshot(self.t,[self.custom_meta('jet_rel_default',slug='target_tours')])
        row,=j.review(self.c,self.s,self.t)['tables']
        self.assertEqual(row['custom_meta_contexts']['source'][0]['object_slug'],'source_tours')
        self.assertEqual(row['custom_meta_contexts']['target'][0]['object_slug'],'target_tours')
        self.assertEqual(row['custom_meta_census_disagreement'],[])
    def test_preserve_target_only_with_unobserved_runtime_table(self):
        self.c['tables'][0]['state']='PRESERVE_TARGET_ONLY'
        self.custom_snapshot(self.t,[self.custom_meta('jet_rel_default',present=False)])
        row,=j.review(self.c,self.s,self.t)['tables']
        self.assertEqual(row['state'],'PRESERVE_TARGET_ONLY')
        self.assertEqual(row['custom_meta_census_disagreement'],['target'])

    def test_multiple_post_contexts_same_local_table_reported(self):
        self.custom_snapshot(self.s,[self.custom_meta('jet_rel_default',slug='tour'),
                                     self.custom_meta('jet_rel_default',slug='hotel')])
        result=j.review(self.c,self.s,self.t)
        row,=result['tables']
        self.assertEqual(row['shared_post_context_review']['source'],['hotel','tour'])
        self.assertEqual(row['shared_post_context_review']['target'],[])
        self.assertEqual(row['state'],'AMBIGUOUS_LOCAL_STORAGE_REVIEW')
        self.assertFalse(row['migration_eligible'])

    def test_shared_post_contexts_do_not_merge_sites(self):
        self.custom_snapshot(self.s,[self.custom_meta('jet_rel_default',slug='tour')])
        self.custom_snapshot(self.t,[self.custom_meta('jet_rel_default',slug='hotel')])
        row,=j.review(self.c,self.s,self.t)['tables']
        self.assertEqual(row['shared_post_context_review'],{'source':[],'target':[]})
        self.assertEqual(row['state'],'LOCAL_STORAGE_LINK_OBSERVED')

    def test_shared_post_contexts_preserve_target_only(self):
        self.c['tables'][0]['state']='PRESERVE_TARGET_ONLY'
        self.custom_snapshot(self.t,[self.custom_meta('jet_rel_default',slug='tour'),
                                     self.custom_meta('jet_rel_default',slug='hotel',present=False)])
        row,=j.review(self.c,self.s,self.t)['tables']
        self.assertEqual(row['shared_post_context_review']['target'],['hotel','tour'])
        self.assertEqual(row['state'],'PRESERVE_TARGET_ONLY')
        self.assertFalse(row['migration_eligible'])

    def test_shared_post_contexts_exclude_other_object_types(self):
        self.custom_snapshot(self.s,[self.custom_meta('jet_rel_default',slug='tour'),
                                     self.custom_meta('jet_rel_default',slug='city',object_type='term')])
        row,=j.review(self.c,self.s,self.t)['tables']
        self.assertEqual(row['shared_post_context_review']['source'],[])
