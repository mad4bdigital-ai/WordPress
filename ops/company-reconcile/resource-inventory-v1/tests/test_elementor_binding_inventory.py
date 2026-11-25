import copy,sys,unittest
from pathlib import Path
sys.path.insert(0,str(Path(__file__).resolve().parents[1]))
from compare import plan,CONTRACT

class BindingInventory(unittest.TestCase):
    def setUp(self):
        self.a={'contract':CONTRACT,'origin':'https://tours.dev.mad4b.com','site_uuid':'source','enrolled':True,'environment':'staging','plugins':{},'post_types':{},'taxonomies':{},'definition_tables':{},'wpml_translation_policy':{'custom_fields_translation':{'title':2},'mad4b_design_auto_sync':'yes'},'selected_definition_options':{},'languages':['en'],'registered_widgets':['heading'],'registered_dynamic_tags':['jet-post-custom-field'],'definition_option_names':[],'default_language':'en','theme':'test','resources':[{'type':'elementor_library','kind':'single','slug':'tour','lang':'en','elementor_bindings':{'tags':['jet-post-custom-field'],'candidate_references':[{'field':'title'}],'unresolved_tag_count':0},'theme_conditions':[]}],'jet_definitions':{}}
        self.b=copy.deepcopy(self.a);self.b.update(origin='https://staging.example.test',site_uuid='target')
        self.policy={'contract':'mad4b.company-start-reconcile-completeness.v1','stages':{'functional':['dynamic_tag_bindings','elementor_theme_conditions','wpml_translations']},'check_dependencies':{'dynamic_tag_bindings':['elementor_theme_conditions']}}
    def result(self,baseline=None):
        return plan(self.a,self.b,self.policy,'target',self.b['origin'],baseline)
    def test_missing_runtime_tag_detected(self):
        baseline=self.result()['inventory_baseline']
        self.b['registered_dynamic_tags']=[]
        r=self.result(baseline)
        self.assertEqual(r['observations']['elementor_bindings']['target']['unregistered_used_tags'],['jet-post-custom-field'])
        self.assertEqual(r['reinspection_order'],['dynamic_tag_bindings'])
    def test_binding_change_same_count_detected(self):
        baseline=self.result()['inventory_baseline']
        self.b['resources'][0]['elementor_bindings']['candidate_references'][0]['field']='subtitle'
        r=self.result(baseline)
        self.assertIn('dynamic_tag_bindings',r['reinspection_order'])
        self.assertFalse(r['observations']['elementor_bindings']['target']['semantic_binding_verified'])
    def test_condition_change_detected(self):
        baseline=self.result()['inventory_baseline']
        self.b['resources'][0]['theme_conditions']=[{'kind':'exclude','scope':'singular'}]
        self.assertEqual(self.result(baseline)['reinspection_order'],['elementor_theme_conditions','dynamic_tag_bindings'])
    def test_wpml_field_and_design_policy(self):
        baseline=self.result()['inventory_baseline']
        self.b['wpml_translation_policy']['custom_fields_translation']['title']=1
        self.b['wpml_translation_policy']['mad4b_design_auto_sync']='no'
        r=self.result(baseline)
        self.assertEqual(r['reinspection_order'],['wpml_translations'])
        self.assertEqual(r['observations']['wpml_policy_maps']['custom_fields_translation']['different'],['title'])
        self.assertFalse(r['observations']['wpml_policy_maps']['mad4b_design_auto_sync']['exact'])
    def test_unknown_registry_distinct_from_empty(self):
        del self.b['registered_dynamic_tags']
        self.assertIsNone(self.result()['observations']['elementor_bindings']['target']['unregistered_used_tags'])
