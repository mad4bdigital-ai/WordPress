import copy,sys,unittest
from pathlib import Path
sys.path.insert(0,str(Path(__file__).resolve().parents[1]))
import compare

class NativeDefinitionCoverage(unittest.TestCase):
    def setUp(self):
        self.a={'contract':compare.CONTRACT,'origin':'https://tours.dev.mad4b.com','site_uuid':'source','enrolled':True,'environment':'staging','plugins':{},'post_types':{},'taxonomies':{},'definition_tables':{},'wpml_translation_policy':{},'selected_definition_options':{},'languages':['en'],'registered_widgets':[],'definition_option_names':[],'default_language':'en','theme':'test','resources':[],'jet_definitions':{},'jet_definition_families':{'content_type':[{'identity':'departures','field_types':{'date':'date'},'definition_sha256':'a'}]},'jet_meta_boxes':[{'identity':'Tour fields','field_types':{'days':'number'},'definition_sha256':'b'}],'fluent_form_definitions':[{'identity':'Booking','field_types':{'arrival':'input_date'},'definition_sha256':'c'}]}
        self.b=copy.deepcopy(self.a);self.b.update(origin='https://staging.example.test',site_uuid='target')
        self.policy={'contract':'mad4b.company-start-reconcile-completeness.v1','stages':{'functional':['post_taxonomy_schema','tenant_field_mapping','fluent_form_definitions','jetengine_queries_options']},'check_dependencies':{'tenant_field_mapping':['post_taxonomy_schema'],'fluent_form_definitions':['tenant_field_mapping']}}
    def result(self,baseline=None):
        return compare.plan(self.a,self.b,self.policy,'target',self.b['origin'],baseline)
    def test_cct_recognized_as_native_schema(self):
        self.b['jet_definition_families']['content_type'][0]['field_types']['date']='text'
        r=self.result()['observations']['jet_definition_families']['content_type']
        self.assertEqual(r['identity_kind'],'slug')
        self.assertEqual(r['meta_field_types']['differences'][0]['field'],'date')
        self.assertFalse(r['mutation_eligible'])
    def test_form_change_only_reinspects_form_owner(self):
        baseline=self.result()['inventory_baseline']
        self.b['fluent_form_definitions'][0]['definition_sha256']='new'
        r=self.result(baseline)
        self.assertEqual(r['reinspection_order'],['fluent_form_definitions'])
        self.assertEqual(r['observations']['fluent_form_definitions']['raw_definition_hash_different'],1)
        self.assertFalse(r['authorizing'])
    def test_meta_box_change_reinspects_dependents(self):
        baseline=self.result()['inventory_baseline']
        self.b['jet_meta_boxes'][0]['field_types']['days']='text'
        r=self.result(baseline)
        self.assertEqual(r['reinspection_order'],['tenant_field_mapping','fluent_form_definitions'])
        self.assertEqual(r['observations']['jet_meta_boxes']['identity_kind'],'candidate_label_only')
    def test_missing_form_table_is_not_empty_inventory(self):
        self.b['fluent_form_definitions']=None
        r=self.result()
        self.assertEqual(r['observations']['fluent_form_definitions']['state'],'NOT_OBSERVED')
        self.assertEqual(next(c for c in r['checks'] if c['check']=='fluent_form_definitions')['state'],'NOT_OBSERVED')
        self.b['fluent_form_definitions']=[]
        self.assertEqual(self.result()['observations']['fluent_form_definitions']['source_only_keys'],1)
    def test_duplicate_names_are_unresolved(self):
        self.b['fluent_form_definitions']*=2
        r=self.result()['observations']['fluent_form_definitions']
        self.assertEqual(r['ambiguous_keys'],1)
        self.assertEqual(r['unique_candidate_pairs'],0)
