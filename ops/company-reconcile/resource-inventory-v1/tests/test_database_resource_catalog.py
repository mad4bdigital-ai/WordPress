import sys,unittest,copy
from pathlib import Path
sys.path.insert(0,str(Path(__file__).resolve().parents[1]))
from database_resource_catalog import catalog,digest
class CatalogTests(unittest.TestCase):
    def setUp(self):
        self.c={'contract':'mad4b.database.structural-census-comparison.v1','authorizing':False,'mutation_performed':False,'source_site_uuid':'s','target_site_uuid':'t','target_environment':'production','tables':[{'table':'items','state':'SOURCE_ONLY_PROVIDER_REVIEW','source_sha256':'a','target_sha256':None}]}
        self.j={'contract':'mad4b.database.jet-storage-review.v1','census_sha256':digest(self.c),'authorizing':False,'mutation_performed':False,'tables':[{'table':'items','source_links':[{}],'target_links':[{}]}]}
    def test_different_physical_observations(self):
        r=catalog(self.c,{'jet':self.j});row=r['tables'][0]
        self.assertEqual(row['state'],'EVIDENCE_REVIEW_REQUIRED')
        self.assertIn('TARGET_PHYSICAL_OBSERVATIONS_DIFFER',row['review_reasons'])
        self.assertFalse(row['migration_eligible'])
    def test_census_digest_mismatch(self):
        self.j['census_sha256']='bad'
        with self.assertRaises(ValueError):catalog(self.c,{'jet':self.j})
    def test_missing_is_not_absent(self):
        r=catalog(self.c,{})
        self.assertEqual(len(r['missing_evidence_channels']),5)
        self.assertEqual(r['tables'][0]['state'],'PROVIDER_UNOBSERVED')
        self.assertFalse(r['single_live_snapshot_verified'])
    def test_unknown_table_rejected(self):
        self.j['tables'][0]['table']='foreign'
        with self.assertRaises(ValueError):catalog(self.c,{'jet':self.j})

    def test_token_is_not_provider_ownership(self):
        from database_ddl_source_review import table_token_review
        doc=table_token_review(self.c,{'items':[{'component':'fixture'}]}, {})
        row=catalog(self.c,{'installed_tokens':doc})['tables'][0]
        self.assertEqual(row['state'],'STATIC_CANDIDATE_ONLY')
        self.assertEqual(row['signals'],['INSTALLED_TABLE_NAME_TOKEN'])
        self.assertFalse(row['owner_verified'])
        self.assertFalse(row['migration_eligible'])

    def test_local_storage_drift_survives_catalog_projection(self):
        self.j['tables'][0].update(state='LOCAL_RELATION_STORAGE_CONTRACT_DRIFT',target_links=[])
        row=catalog(self.c,{'jet':self.j})['tables'][0]
        self.assertEqual(row['state'],'EVIDENCE_REVIEW_REQUIRED')
        self.assertIn('LOCAL_RELATION_STORAGE_CONTRACT_DRIFT',row['review_reasons'])
        self.assertFalse(row['owner_verified'])
        self.assertFalse(row['migration_eligible'])
