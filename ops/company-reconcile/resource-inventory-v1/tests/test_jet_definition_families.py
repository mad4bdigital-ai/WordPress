import copy,sys,unittest
from pathlib import Path
sys.path.insert(0,str(Path(__file__).resolve().parents[1]))
from compare import plan

class DefinitionFamilies(unittest.TestCase):
    def setUp(self):
        self.a={'contract':'mad4b.company.resource.inventory.readonly.v1','origin':'https://tours.dev.mad4b.com','site_uuid':'source','enrolled':True,'environment':'staging','plugins':{},'post_types':{},'taxonomies':{},'definition_tables':{},'wpml_translation_policy':{},'selected_definition_options':{},'languages':['en'],'registered_widgets':[],'definition_option_names':[],'default_language':'en','theme':'test','resources':[],'jet_definitions':{'jet_post_types':[]}}
        self.a['jet_definition_families']={
          'post_type':[{'identity':'tour','field_types':{'days':'repeater','days/title':'text'},'definition_sha256':'a'}],
          'query':[{'identity':'Published tours','field_types':{},'definition_sha256':'q'}],
          'options_page':[{'identity':'pricing','field_types':{'enabled':'switcher'},'definition_sha256':'p'}]}
        self.b=copy.deepcopy(self.a);self.b.update(origin='https://staging.example.test',site_uuid='target')
        self.policy={'contract':'mad4b.company-start-reconcile-completeness.v1',
          'stages':{'functional':['post_taxonomy_schema','tenant_field_mapping','jetengine_queries_options']},
          'check_dependencies':{'tenant_field_mapping':['post_taxonomy_schema'],'jetengine_queries_options':['post_taxonomy_schema']}}
    def result(self,baseline=None):
        return plan(self.a,self.b,self.policy,'target',self.b['origin'],baseline)
    def test_query_change_only_query_owner(self):
        baseline=self.result()['inventory_baseline']
        self.b['jet_definition_families']['query'][0]['definition_sha256']='new'
        r=self.result(baseline)
        self.assertEqual(r['reinspection_order'],['jetengine_queries_options'])
        self.assertEqual(r['observations']['jet_definition_families']['query']['identity_kind'],'candidate_label_only')
        self.assertFalse(r['observations']['jet_definition_families']['query']['mutation_eligible'])
    def test_nested_field_type_drift(self):
        self.b['jet_definition_families']['post_type'][0]['field_types']['days/title']='number'
        r=self.result()['observations']['jet_definition_families']['post_type']['meta_field_types']
        self.assertEqual(r['differences'][0]['field'],'days/title')
        self.assertEqual(r['differences'][0]['target_type'],'number')
    def test_options_page_changes_own_lanes(self):
        baseline=self.result()['inventory_baseline']
        self.b['jet_definition_families']['options_page'][0]['definition_sha256']='changed'
        self.assertEqual(set(self.result(baseline)['reinspection_order']),{'tenant_field_mapping','jetengine_queries_options'})
    def test_unknown_family_is_observed_not_authorized(self):
        baseline=self.result()['inventory_baseline']
        self.b['jet_definition_families']['unclassified:custom']=[{'identity':None,'field_types':None,'definition_sha256':'n'}]
        r=self.result(baseline)
        self.assertIn('post_taxonomy_schema',r['reinspection_order'])
        self.assertFalse(r['observations']['jet_definition_families']['unclassified:custom']['mutation_eligible'])
    def test_missing_family_observation(self):
        del self.b['jet_definition_families']
        self.assertEqual(self.result()['observations']['jet_definition_families']['state'],'NOT_OBSERVED')
