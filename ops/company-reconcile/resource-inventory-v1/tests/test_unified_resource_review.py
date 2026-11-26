import unittest
from unified_resource_review import combine,review_target,SOURCE

class UnifiedReview(unittest.TestCase):
    def setUp(self):
        self.source={'company':'tours-central','environment':'staging','site_uuid':'source','origin':'https://tours.dev.mad4b.com'}
        self.target={'company':'fixture','environment':'staging','site_uuid':'target','origin':'https://fixture.invalid'}
        self.registry={SOURCE:self.source,'fixture:staging':self.target}
        self.base={'source_site_uuid':'source','target_site_uuid':'target','target_origin':self.target['origin'],'target_environment':'staging',
                   'read_only':True,'authorizing':False,'mutation_performed':False}
        self.resource={**self.base,'contract':'mad4b.company.resource.reconcile.observation.v1','reconcile_closure_accepted':False}
        self.schema={**self.base,'contract':'mad4b.database.structural-census-comparison.v1','complete_schema_verified':False}
    def test_combined_partial_never_closure(self):
        row=review_target(self.target,self.source,self.resource,self.schema)
        doc=combine('a'*40,self.registry,{'fixture:staging':row})
        self.assertEqual(doc['resource_compared_count'],1)
        self.assertEqual(doc['schema_compared_count'],1)
        self.assertFalse(doc['complete_reconciliation_verified'])
        self.assertFalse(row['tenant_business_rows_compared'])
    def test_missing_is_not_parity(self):
        doc=combine('a'*40,self.registry,{})
        self.assertEqual(doc['registered_environment_count'],2)
        self.assertEqual(doc['environments']['fixture:staging']['schema_state'],'NOT_OBSERVED')
    def test_wrong_identity(self):
        with self.assertRaises(ValueError):review_target(self.target,self.source,dict(self.resource,target_site_uuid='other'))
        with self.assertRaises(ValueError):review_target(self.target,self.source,census=dict(self.schema,target_environment='production'))
    def test_metadata_only(self):
        m={'contract':'mad4b.database.inventory-observation.v1','target':self.target,'read_only':True,'authorizing':False,'mutation_performed':False}
        row=review_target(self.target,self.source,metadata=m)
        self.assertEqual(row['schema_state'],'TARGET_METADATA_ONLY')
        self.assertIsNone(row['schema_review'])
    def test_stale_preflight_rejected(self):
        with self.assertRaises(ValueError):combine('a'*40,self.registry,{}, {'contract':'mad4b.release-source-reconciliation-preflight.v1','source':{'immutable_git_sha':'b'*40}})
    def test_authorizing_observation_rejected(self):
        with self.assertRaises(ValueError):review_target(self.target,self.source,dict(self.resource,authorizing=True))
