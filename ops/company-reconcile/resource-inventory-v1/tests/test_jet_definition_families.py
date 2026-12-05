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

class ExactDefinitionReview(DefinitionFamilies):
    def setUp(self):
        super().setUp()
        self.policy['ownership_rules']={'shareable':['provider_definitions']}
        self.policy['field_inheritance']={'missing_shared_definition':'inherit','company_text':'preserve',
          'company_option_activation':'preserve','stored_value':'preserve'}
        self.a['jet_definition_families']['post_type'][0]['definition_sha256']='a'*64
        self.b['jet_definition_families']['post_type'][0]['definition_sha256']='b'*64
    def review(self):
        return self.result()['observations']['definition_reconciliation_review']
    def test_additive_exact_bound_candidate_is_not_authority(self):
        from compare import digest
        del self.b['jet_definition_families']['post_type'][0]['field_types']['days/title']
        row,=self.review()['families']['post_type']['candidates']
        self.assertEqual(row['field_path'],'days/title')
        self.assertEqual(row['target_site_uuid'],'target')
        self.assertEqual(row['source_definition_sha256'],'a'*64)
        self.assertEqual(row['target_definition_sha256'],'b'*64)
        self.assertTrue(row['preserve_stored_values'])
        self.assertFalse(row['mutation_eligible'])
        self.assertEqual(row['candidate_sha256'],digest({k:v for k,v in row.items() if k!='candidate_sha256'}))
    def test_absent_parent_is_not_nested_repair(self):
        self.b['jet_definition_families']['post_type'][0]['field_types']={}
        rows=self.review()['families']['post_type']['candidates']
        self.assertEqual([r['field_path'] for r in rows],['days'])
    def test_unobserved_is_not_missing(self):
        self.b['jet_definition_families'].pop('post_type')
        row=self.review()['families']['post_type']
        self.assertEqual(row['state'],'NOT_OBSERVED')
        self.assertEqual(row['candidates'],[])
    def test_duplicate_or_bad_hash_not_candidate(self):
        row=self.b['jet_definition_families']['post_type'][0]
        del row['field_types']['days/title']
        row['definition_sha256']='bad'
        self.assertEqual(self.review()['candidate_count'],0)
        row['definition_sha256']='b'*64
        self.b['jet_definition_families']['post_type'].append(copy.deepcopy(row))
        self.assertEqual(self.review()['candidate_count'],0)
    def test_local_field_and_type_migration_not_additive(self):
        self.b['jet_definition_families']['post_type'][0]['field_types']['days/title']='number'
        self.b['jet_definition_families']['post_type'][0]['field_types']['local']='text'
        self.assertEqual(self.review()['candidate_count'],0)
    def test_taxonomy_definition_not_post_value(self):
        self.a['jet_definitions']['jet_taxonomies']=[{'slug':'good-for','field_types':{'excerpt':'text'},'definition_sha256':'a'*64}]
        self.b['jet_definitions']['jet_taxonomies']=[{'slug':'good-for','field_types':{},'definition_sha256':'b'*64}]
        row,=self.review()['families']['taxonomy']['candidates']
        self.assertEqual((row['identity'],row['field_path']),('good-for','excerpt'))
        self.assertFalse(row['descriptor_complete'])


class NestedFieldObservation(unittest.TestCase):
    def compare(self,left,right):
        from compare import field_type_drift
        return field_type_drift({('tour',):[{'field_types':left}]},{('tour',):[{'field_types':right}]})
    def test_orphan_child_not_comparable(self):
        result=self.compare({'days':'repeater','days/title':'text'},{'days/title':'number'})
        self.assertEqual(result['matched_definitions_unresolved'],1)
        self.assertEqual(result['differences'],[])
    def test_non_repeater_parent_not_comparable(self):
        result=self.compare({'days':'text','days/title':'text'},{'days':'repeater','days/title':'number'})
        self.assertEqual(result['matched_definitions_unresolved'],1)
        self.assertEqual(result['differences'],[])
    def test_nested_path_and_escaped_name(self):
        result=self.compare({'days':'repeater','days/parts':'repeater','days/parts/a~1b':'text'},
                            {'days':'repeater','days/parts':'repeater','days/parts/a~1b':'number'})
        self.assertEqual(result['matched_definitions_compared'],1)
        self.assertEqual(result['differences'][0]['field'],'days/parts/a~1b')
    def test_invalid_path_encoding(self):
        for key in ('days/','/days','days//title','days~2','days~'):
            with self.subTest(key=key):
                result=self.compare({key:'text'}, {})
                self.assertEqual(result['matched_definitions_unresolved'],1)
    def test_malformed_type(self):
        for value in (None,[],{},''):
            with self.subTest(value=value):
                self.assertEqual(self.compare({'days':value},{})['matched_definitions_unresolved'],1)
    def test_absent_parent_with_no_children_is_valid(self):
        result=self.compare({'days':'repeater','days/title':'text'}, {})
        self.assertEqual(result['matched_definitions_compared'],1)
        self.assertEqual(len(result['differences']),2)


class FieldCoverageReview(DefinitionFamilies):
    def test_unobserved_field_inventory_reports_exact_scope(self):
        baseline=self.result()['inventory_baseline']
        self.b['jet_definition_families']['post_type'][0]['field_types']=None
        report=self.result(baseline)
        item,=report['observations']['field_inventory_reinspection']['items']
        self.assertEqual((item['family'],item['identity'],item['side'],item['reason']),
                         ('post_type','tour','target','field_inventory_unobserved'))
        self.assertEqual(item['policy_checks'],['post_taxonomy_schema','tenant_field_mapping'])
        self.assertFalse(item['mutation_eligible'])
        self.assertEqual(report['observations']['jet_definition_families']['post_type']['meta_field_types']['differences'],[])
        self.assertNotIn('jetengine_queries_options',item['policy_checks'])
    def test_invalid_nested_paths_and_duplicate_owner(self):
        self.a['jet_definition_families']['post_type'][0]['field_types']={'days/title':'text'}
        self.b['jet_definition_families']['options_page'].append(copy.deepcopy(self.b['jet_definition_families']['options_page'][0]))
        items=self.result()['observations']['field_inventory_reinspection']['items']
        self.assertEqual([(r['family'],r['side'],r['reason']) for r in items],
                         [('options_page','target','ambiguous_definition'),('post_type','source','field_inventory_invalid')])
    def test_empty_observed_map_is_not_unobserved(self):
        self.b['jet_definition_families']['post_type'][0]['field_types']={}
        report=self.result()
        self.assertEqual(report['observations']['field_inventory_reinspection']['items'],[])
        self.assertEqual(len(report['observations']['jet_definition_families']['post_type']['meta_field_types']['differences']),2)
    def test_unchanged_incomplete_scope_remains_visible_without_rescheduling(self):
        self.b['jet_definition_families']['post_type'][0]['field_types']=None
        report=self.result()
        later=self.result(report['inventory_baseline'])
        self.assertEqual(later['reinspection_order'],[])
        self.assertEqual(later['observations']['field_inventory_reinspection'],report['observations']['field_inventory_reinspection'])


class OneSidedFieldCoverage(unittest.TestCase):
    def test_invalid_source_only_definition_is_reported(self):
        from compare import field_type_drift
        r=field_type_drift({('tour',):[{'field_types':None}]},{})
        self.assertEqual(r['unresolved_definitions'],[
            {'identity':'tour','side':'source','reason':'field_inventory_unobserved'}])
        self.assertEqual(r['matched_definitions_unresolved'],0)
        self.assertEqual(r['differences'],[])
    def test_ambiguous_target_only_definition_is_reported(self):
        from compare import field_type_drift
        r=field_type_drift({}, {('tour',):[{'field_types':{}},{'field_types':{}}]})
        self.assertEqual(r['unresolved_definitions'],[
            {'identity':'tour','side':'target','reason':'ambiguous_definition'}])
    def test_valid_unmatched_definition_does_not_create_field_drift(self):
        from compare import field_type_drift
        r=field_type_drift({('tour',):[{'field_types':{'days':'repeater','days/title':'text'}}]}, {})
        self.assertEqual(r['unresolved_definitions'],[])
        self.assertEqual(r['differences'],[])
