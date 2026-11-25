import sys,unittest
from pathlib import Path
sys.path.insert(0,str(Path(__file__).resolve().parents[1]))
from database_backup_provider_review import review
class ProviderReviewTests(unittest.TestCase):
    def setUp(self):
        self.i={'company':'example','environment':'staging','site_uuid':'site','origin':'https://example.test'}
        self.t={'contract':'mad4b.faore.native-operator-dynamic-target.v1','company_id':'example','environment':'staging',
                'site_uuid':'site','canonical_origin':'https://example.test','authorization_created':False,'read_only':True,
                'coolify_service_uuid':'a'*24}
        self.d={'uuid':'b'*24,'name':'db','image':'mariadb:11.8.9','status':'running:healthy'}
        self.s={'data':{'service_uuid':'a'*24,'databases':[self.d,{'uuid':'c'*24,'name':'redis','image':'redis:8-alpine'}]}}
        self.b={'data':[],'_pagination':{'page':1,'total':0,'total_pages':0}}
    def invoke(self):return review(self.i,self.t,self.s,self.b)
    def test_service_component_not_standalone_backup_authority(self):
        r=self.invoke();self.assertEqual(r['state'],'SERVICE_DATABASE_COMPONENT_OBSERVED')
        self.assertFalse(r['service_backup_provider_verified']);self.assertFalse(r['authorizing'])
    def test_mismatched_service(self):
        self.s['data']['service_uuid']='z'*24
        with self.assertRaises(ValueError):self.invoke()
    def test_incomplete_inventory(self):
        self.b['_pagination']['total']=4
        self.assertEqual(self.invoke()['state'],'STANDALONE_INVENTORY_INCOMPLETE')
    def test_ambiguous_component(self):
        self.s['data']['databases'].append(dict(self.d,uuid='d'*24))
        self.assertEqual(self.invoke()['state'],'SERVICE_DATABASE_COMPONENT_UNRESOLVED')
    def test_duplicate_id(self):
        self.s['data']['databases'].append(dict(self.d))
        with self.assertRaises(ValueError):self.invoke()
    def test_type_conflict(self):
        self.b={'data':[{'uuid':self.d['uuid']}],'_pagination':{'page':1,'total':1,'total_pages':1}}
        self.assertEqual(self.invoke()['state'],'RESOURCE_TYPE_CONFLICT_REVIEW')
