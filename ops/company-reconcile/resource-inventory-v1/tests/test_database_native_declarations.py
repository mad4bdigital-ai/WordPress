import sys,unittest,copy
from pathlib import Path
sys.path.insert(0,str(Path(__file__).resolve().parents[1]))
import database_native_declarations as d
class DeclarationTests(unittest.TestCase):
    def setUp(self):
        self.a={'contract':d.CONTRACT,'site_uuid':'source','origin':'https://source.test','environment':'staging','enrolled':True,'read_only':True,'authorizing':False,'providers':[{'provider':'one','tables':['items'],'declaration_observed':True,'migration_executed':False,'plugin_entries':[]}]}
        self.b=copy.deepcopy(self.a);self.b.update(site_uuid='target',origin='https://target.test',environment='production')
        self.c={'contract':'mad4b.database.structural-census-comparison.v1','source_site_uuid':'source','target_site_uuid':'target','target_origin':'https://target.test','target_environment':'production','authorizing':False,'mutation_performed':False,'tables':[{'table':'items','state':'METADATA_DIFFERENCE_REVIEW'}]}
    def test_native_match_never_authorizes(self):
        d.validate(self.b,self.b)
        row=d.review(self.c,self.a,self.b)['tables'][0]
        self.assertEqual(row['state'],'NATIVE_DECLARATION_MATCH')
        self.assertFalse(row['owner_verified']);self.assertFalse(row['migration_eligible'])
    def test_drift_not_observed(self):
        self.b['providers'][0].update(declaration_observed=False,tables=[])
        self.assertEqual(d.review(self.c,self.a,self.b)['tables'][0]['state'],'NATIVE_DECLARATION_DIFFERENCE_REVIEW')
    def test_conflict_never_selects_owner(self):
        self.b['providers'].append(dict(self.b['providers'][0],provider='two'))
        self.assertEqual(d.review(self.c,self.a,self.b)['tables'][0]['state'],'DECLARATION_CONFLICT_REVIEW')
    def test_wrong_identity_denied(self):
        with self.assertRaises(ValueError):d.review(self.c,self.a,dict(self.b,site_uuid='wrong'))
    def test_unobserved_cannot_supply_tables(self):
        self.b['providers'][0]['declaration_observed']=False
        with self.assertRaises(ValueError):d.validate(self.b,self.b)

    def test_same_provider_name_cannot_hide_declaration_drift(self):
        self.a['providers'][0]['declaration_sha256']='a'*64
        self.b['providers'][0]['declaration_sha256']='b'*64
        row=d.review(self.c,self.a,self.b)['tables'][0]
        self.assertEqual(row['state'],'NATIVE_DECLARATION_DIFFERENCE_REVIEW')
        self.assertEqual(row['declaration_identity_state'],'STATIC_DECLARATION_DIFFERS')
        self.assertFalse(row['full_provider_source_parity_verified'])
    def test_exact_static_declaration_not_full_source_parity(self):
        self.a['providers'][0]['declaration_sha256']='a'*64
        self.b['providers'][0]['declaration_sha256']='a'*64
        row=d.review(self.c,self.a,self.b)['tables'][0]
        self.assertEqual(row['declaration_identity_state'],'EXACT_STATIC_DECLARATION_MATCH')
        self.assertFalse(row['full_provider_source_parity_verified'])
