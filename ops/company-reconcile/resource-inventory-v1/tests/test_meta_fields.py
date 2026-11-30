import sys
import unittest
from pathlib import Path
sys.path.insert(0,str(Path(__file__).resolve().parents[1]))
from compare import field_type_drift, index

class MetaFields(unittest.TestCase):
    def test_matches_parent_and_field_not_position(self):
        a = index([{'slug':'tour','field_types':{'duration':'number','title':'text'}}],('slug',))
        b = index([{'slug':'tour','field_types':{'title':'text','duration':'text'}}],('slug',))
        result = field_type_drift(a,b)
        self.assertEqual(result['differences'],[{'definition':'tour','field':'duration',
                         'source_type':'number','target_type':'text'}])
        self.assertFalse(result['mutation_eligible'])

    def test_unknown_and_ambiguous_are_not_deletions(self):
        a = {('tour',):[{'field_types':{'price':'number'}}]}
        for row in ([{'field_types':None}], a[('tour',)]*2):
            result = field_type_drift(a,{('tour',):row})
            self.assertEqual(result['differences'],[])
            self.assertEqual(result['matched_definitions_unresolved'],1)

    def test_ownership_review_never_proposes_deleting_local_fields(self):
        from compare import schema_review
        def change(source, target):
            return {'definition':'tour','field':'days','source_type':source,'target_type':target}
        rows = [change(None,'text'),change('number',None),change('number','text')]
        policy = {'ownership_rules':{'shareable':['provider_definitions']}}
        self.assertEqual([x['decision'] for x in schema_review(rows,policy)],
                         ['PRESERVE_TARGET_ONLY','REVIEW_ADDITIVE_DEFINITION','REVIEW_TYPE_MIGRATION'])
        self.assertEqual(schema_review(rows[1:],{})[0]['decision'],'SOURCE_OWNERSHIP_UNCLASSIFIED')

    def test_inherit_definition_even_for_tenant_switch(self):
        from compare import schema_review
        policy = {'ownership_rules':{'shareable':['provider_definitions']},
                  'field_inheritance':{'missing_shared_definition':'inherit','company_text':'preserve',
                                        'company_option_activation':'preserve','stored_value':'preserve'}}
        change = {'definition':'package_levels','field':'package_pricing_enabled',
                  'source_type':'switcher','target_type':None}
        self.assertEqual(schema_review([change],policy)[0]['decision'],'INHERIT_DEFINITION_ONLY')
        del policy['field_inheritance']['company_option_activation']
        self.assertEqual(schema_review([change],policy)[0]['decision'],'REVIEW_ADDITIVE_DEFINITION')

    def test_actual_policy_requires_separate_consumer_evidence(self):
        import json
        from compare import schema_review
        root = Path(__file__).resolve().parents[4]
        policy = json.loads((root / 'wp-content/plugins/mad4b-platform/legacy-mu-tree/company-start-reconcile/policy.json').read_text())
        item = {'source_type':'text','target_type':None}
        row, = schema_review([item],policy)
        surfaces = row['consumer_acceptance']
        self.assertEqual(set(surfaces),{'public_frontend','admin_backend'})
        self.assertIn('authorized_save',surfaces['admin_backend']['required_if_bound'])
        self.assertIn('local_visibility',surfaces['public_frontend']['required_if_bound'])
        self.assertTrue(all(s['state']=='BINDING_NOT_EVALUATED' for s in surfaces.values()))
