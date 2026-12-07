import sys,unittest
from pathlib import Path
sys.path.insert(0,str(Path(__file__).resolve().parents[1]))
import compare as c
class ReadonlyInventory(unittest.TestCase):
 def fixture(self):
  return {'contract':c.CONTRACT,'origin':'https://tours.dev.mad4b.com','site_uuid':'source','enrolled':True,'environment':'staging','plugins':{'example/a.php':{'active':True}},'post_types':{},'taxonomies':{},'definition_tables':{},'wpml_translation_policy':{},'selected_definition_options':{},'languages':['en'],'registered_widgets':[],'definition_option_names':[],'default_language':'en','theme':'test','resources':[],'jet_definitions':{}}
 def test_id_not_identity(self):
  a={'type':'elementor_library','kind':'section','slug':'header','lang':'en','id':1,'data_sha256':'a'}
  b=dict(a,id=99,data_sha256='b')
  out=c.resources([a],[b],('type','slug','kind','lang'))
  self.assertEqual(out['unique_candidate_pairs'],1);self.assertEqual(out['raw_elementor_hash_different'],1);self.assertFalse(out['mutation_eligible'])
 def test_ambiguous_and_missing_do_not_match(self):
  a={'slug':'x','lang':'en'}
  r=c.resources([a,a,{'slug':'x','lang':None}],[a],('slug','lang'))
  self.assertEqual(r['unique_candidate_pairs'],0);self.assertEqual(r['ambiguous_keys'],1);self.assertEqual(r['unresolved_source_identity'],1)
 def test_policy_is_scope_not_authority(self):
  a=self.fixture();b=dict(a,origin='https://staging.example.test',site_uuid='target',plugins={})
  p={'contract':'mad4b.company-start-reconcile-completeness.v1','stages':{'functional':['plugin_activation','unknown_new_provider','fluent_form_definitions']}}
  r=c.plan(a,b,p,'target',b['origin'])
  self.assertIn('native_dependency_projection',r['observations']);self.assertFalse(r['observations']['native_dependency_projection']['authorizing']);self.assertEqual(len(r['checks']),3);self.assertEqual(r['checks'][1]['state'],'NOT_OBSERVED');self.assertEqual(r['checks'][2]['state'],'NOT_OBSERVED')
  self.assertFalse(r['authorizing']);self.assertFalse(r['reconcile_closure_accepted']);self.assertTrue(all(not x['write_ready'] for x in r['checks']))
  with self.assertRaises(ValueError):c.plan(a,b,p,'other',b['origin'])
  with self.assertRaises(ValueError):c.plan(a,dict(b,environment='production'),p,'target',b['origin'])
 def test_provider_and_consumer_changes_trigger_selective_reinspection(self):
  import copy
  a=self.fixture()
  a['jet_definition_families']={'glossary':[{'identity':'Currencies','local_id':'18','definition_sha256':'a'*64}],
    'post_type':[{'identity':'tour-rates','definition_sha256':'b'*64,'field_types':{'currency':'select'},
                  'option_sources':{'currency':{'source':'glossary','glossary_id':'18'}}}]}
  b=copy.deepcopy(a);b.update(origin='https://fixture.invalid',site_uuid='target')
  p={'contract':'mad4b.company-start-reconcile-completeness.v1',
     'stages':{'functional':['jetengine_queries_options','elementor_theme_conditions']}}
  def plan(target,previous=None):
   return c.plan(a,target,p,'target',b['origin'],previous)
  baseline=plan(b)['inventory_baseline']
  self.assertEqual(plan(b,baseline)['reinspection_order'],[])
  for change in ('glossary','field','taxonomy','meta_box','unrelated'):
   with self.subTest(change=change):
    target=copy.deepcopy(b)
    if change=='glossary':target['jet_definition_families']['glossary'][0]['definition_sha256']='c'*64
    elif change=='field':target['jet_definition_families']['post_type'][0]['option_sources']['currency']['glossary_id']='99'
    elif change=='taxonomy':target['jet_definitions']['jet_taxonomies']=[{'slug':'season','definition_sha256':'d'*64,'option_sources':{'field':{'source':'query','query_id':'4'}}}]
    elif change=='meta_box':target['jet_meta_boxes']=[{'identity':'Rate fields','definition_sha256':'e'*64,'field_types':{'currency':'select'},'option_sources':{'currency':{'source':'glossary','glossary_id':'18'}}}]
    else:target['jet_definition_families']['post_type'][0]['field_types']['unrelated']='text'
    expected=[] if change=='unrelated' else ['jetengine_queries_options']
    self.assertEqual(plan(target,baseline)['reinspection_order'],expected)
if __name__=='__main__':unittest.main()
