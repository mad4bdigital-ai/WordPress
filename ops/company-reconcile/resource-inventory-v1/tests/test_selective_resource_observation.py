import copy,sys,unittest
from pathlib import Path
sys.path.insert(0,str(Path(__file__).resolve().parents[1]))
from test_compare import ReadonlyInventory
from compare import plan, resources

class Selective(unittest.TestCase):
    def setUp(self):
        self.a=ReadonlyInventory().fixture()
        self.a['resources']=[
            {'type':'elementor_library','kind':'section','slug':'header','lang':'en','id':1,'data_sha256':'a'},
            {'type':'jet-engine','slug':'query','lang':'en','id':2}]
        self.a['resource_meta_keys']={'jet-engine':['query'], 'elementor_library':['_elementor_data']}
        self.b=copy.deepcopy(self.a)
        self.b.update(origin='https://staging.example.test',site_uuid='target')
        self.policy={'contract':'mad4b.company-start-reconcile-completeness.v1',
                     'stages':{'functional':['jetengine_queries_options','elementor_theme_conditions','dynamic_tag_bindings']},
                     'check_dependencies':{'dynamic_tag_bindings':['elementor_theme_conditions']}}
    def run_plan(self,previous=None):
        return plan(self.a,self.b,self.policy,'target',self.b['origin'],previous)
    def test_template_change_does_not_reinspect_query(self):
        baseline=self.run_plan()['inventory_baseline']
        self.b['resources'][0]['data_sha256']='b'
        self.assertEqual(self.run_plan(baseline)['reinspection_order'],
                         ['elementor_theme_conditions','dynamic_tag_bindings'])
    def test_query_metadata_change_invalidates_owner(self):
        baseline=self.run_plan()['inventory_baseline']
        self.b['resource_meta_keys']['jet-engine'].append('new_field')
        report=self.run_plan(baseline)
        self.assertEqual(report['reinspection_order'],['jetengine_queries_options'])
        self.assertEqual(report['observations']['resource_meta_keys']['jet-engine']['target_only'],['new_field'])
        self.assertFalse(report['mutation_performed'])
    def test_order_only_change_is_stable(self):
        self.b['resources'].reverse()
        self.b['resource_meta_keys']['jet-engine']=['one','two']
        baseline=self.run_plan()['inventory_baseline']
        self.b['resources'].reverse()
        self.b['resource_meta_keys']['jet-engine'].reverse()
        self.assertEqual(self.run_plan(baseline)['reinspection_order'],[])
    def test_missing_metadata_not_equal_empty(self):
        baseline=self.run_plan()['inventory_baseline']
        del self.b['resource_meta_keys']['jet-engine']
        report=self.run_plan(baseline)
        self.assertEqual(report['observations']['resource_meta_keys']['jet-engine']['state'],'NOT_OBSERVED')
        self.assertEqual(report['reinspection_order'],['jetengine_queries_options'])
    def test_one_sided_duplicate_not_unique(self):
        row={'slug':'duplicate','lang':'en'}
        self.assertEqual(resources([row,row],[],('slug','lang'))['ambiguous_keys'],1)
