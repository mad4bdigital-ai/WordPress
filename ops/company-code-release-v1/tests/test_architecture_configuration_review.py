import pathlib,sys,unittest,copy
sys.path.insert(0,str(pathlib.Path(__file__).resolve().parents[1]))
from architecture_configuration_review import review_configuration,CONTRACT
class ConfigurationReviewTest(unittest.TestCase):
    def setUp(self):
        self.identity={'site_uuid':'fixture','origin':'https://fixture.invalid','environment':'production'}
        self.path='wp-content/plugins/example/tag.php'; f='source_file:'+self.path
        self.graph={'source_commit':'a'*40,'edges':[{'source':'placement:example','target':f,'relation':'CONTAINS','evidence':{'blob':'b'*40}},{'source':f,'target':'php_class:tag','relation':'DEFINES_SYMBOL'},{'source':f,'target':'term_meta_key:excerpt','relation':'READS'}]}
        self.snapshot={**self.identity,'contract':CONTRACT,'enrolled':True,'registered_widgets':None,'registered_dynamic_tags':['tag','drift'],'registered_dynamic_tag_providers':{k:{'state':'REFLECTED_SOURCE','source_path':self.path,'class':'tag','git_blob_candidate':h*40} for k,h in [('tag','b'),('drift','c')]},'jet_definitions':{'jet_taxonomies':[{'slug':'places','definition_sha256':'d'*64,'field_types':{'excerpt':'text'}}]},'jet_definition_families':{'future_family':[{'identity':'x','identity_kind':'candidate_label_only','field_types':{}}]},'resources':[{'type':'elementor_library','id':10,'elementor_bindings':{'widgets':['unknown'],'tags':['tag','missing'],'candidate_references':[{'tag':'tag','field':'excerpt','taxonomy':'places'}]},'theme_conditions':[]}],'wpml_translation_policy':{'custom_fields_translation':{'excerpt':2}}}
    def test_source_binding_and_scope(self):
        r=review_configuration(self.graph,self.snapshot,self.identity)
        self.assertEqual(r['provider_counts'],{'SOURCE_BLOB_DRIFT':1,'EXACT_SOURCE_PROVIDER_MATCH':1})
        self.assertEqual(r['templates'][0]['used_providers'][0]['state'],'REGISTRY_UNOBSERVED')
        self.assertEqual(len(r['templates'][0]['field_references'][0]['definition_candidates']),1)
        self.assertEqual(r['wpml']['field_policies'][0]['source_key_candidates'],['term_meta_key:excerpt'])
        self.assertTrue(any(x['family']=='future_family' for x in r['jet_definitions']))
        self.assertFalse(r['transfer_authorized'])
        self.assertFalse(r['coverage']['glossary_definitions_verified'])
        with self.assertRaises(ValueError):review_configuration(self.graph,self.snapshot,{**self.identity,'site_uuid':'other'})
    def test_duplicate_definition_remains_ambiguous(self):
        self.snapshot['jet_definitions']['jet_taxonomies']*=2
        r=review_configuration(self.graph,self.snapshot,self.identity)
        self.assertTrue(all(x['state']=='AMBIGUOUS_OR_LABEL_ONLY' for x in r['jet_definitions']))
        self.assertEqual(len(r['templates'][0]['field_references'][0]['definition_candidates']),2)
