import sys,unittest,copy
from pathlib import Path
sys.path.insert(0,str(Path(__file__).resolve().parents[1]))
import database_jet_storage as j
class StorageTests(unittest.TestCase):
    def setUp(self):
        self.s={'site_uuid':'source','origin':'https://source.test','environment':'staging','definitions':[]}
        self.t={'site_uuid':'target','origin':'https://target.test','environment':'production','definitions':[]}
        self.c={'contract':'mad4b.database.structural-census-comparison.v1','authorizing':False,'mutation_performed':False,'source_site_uuid':'source','target_site_uuid':'target','target_origin':'https://target.test','target_environment':'production','tables':[{'table':'jet_rel_default','state':'OBSERVED_METADATA_MATCH'}]}
    def row(self,id,shared=True):
        return {'family':'relation','local_definition_id':id,'identity_kind':'local_id_only','definition_sha256':'a'*64,'shared_storage':shared,'tables':['jet_rel_default'],'physical_tables':['jet_rel_default']}
    def test_shared_storage_does_not_match_relation_ids(self):
        self.s['definitions']=[self.row(1),self.row(2)];self.t['definitions']=[self.row(3)]
        row=j.review(self.c,self.s,self.t)['tables'][0]
        self.assertEqual(row['state'],'LOCAL_STORAGE_LINK_OBSERVED');self.assertFalse(row['cross_site_relation_identity_verified']);self.assertFalse(row['migration_eligible'])
    def test_ambiguous_non_shared(self):
        self.s['definitions']=[self.row(1,False),self.row(2,False)]
        self.assertEqual(j.review(self.c,self.s,self.t)['tables'][0]['state'],'AMBIGUOUS_LOCAL_STORAGE_REVIEW')
    def test_identity_mismatch(self):
        with self.assertRaises(ValueError):j.review(self.c,self.s,dict(self.t,site_uuid='foreign'))
    def test_physical_table_not_declared(self):
        self.s['definitions']=[dict(self.row(1),physical_tables=['unrelated'])]
        with self.assertRaises(ValueError):j.review(self.c,self.s,self.t)
