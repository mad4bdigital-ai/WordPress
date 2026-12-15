import copy,sys,unittest
from pathlib import Path
from types import SimpleNamespace
sys.path.insert(0,str(Path(__file__).resolve().parents[1]))
import filtered_archive_preflight as m
import native_asset_public_browser as browser

class FilteredArchive(unittest.TestCase):
    path='/tours-and-activities/jsf/jet-engine:tours_query_archive/tax/tour-types:day-tours;tour-styles:city-tours/'
    def fixture(self,env='staging'):
        scope='fixture:'+env;origin='https://fixture.test';record=SimpleNamespace(target=scope,environment=env,origin=origin,site_uuid='uuid',root='/srv/wp')
        d={'site':origin+'/','environment':env,'wp_root':'/srv/wp','identity':{'uuid':'uuid','host':'fixture.test','environment':env},'path':self.path,'provider':'jet-engine/tours_query_archive','entity_type':'tours-and-activities','taxonomies':['tour-types','tour-styles'],'parsed':{'active':True,'provider':'jet-engine','query_id':'tours_query_archive','filters':m.parse(self.path)['filters'],'request_path':self.path,'archive_path':'/tours-and-activities/'},'language':'en','default_language':'en','languages':['en','ar'],'language_before':'en','language_after':'en','term_source':{'available':True,'result':{'language':'en','terms':{'tour-types':[192],'tour-styles':[287]}}},'faq_documents':{k:{'id':i,'status':'publish','sha256':'a'*64} for k,i in [('mad4b_taxonomy_faq_template_id',1),('mad4b_taxonomy_faq_listing_id',2)]}}
        return scope,record,d
    def test_all_environments_source_only(self):
        for env in ('staging','production','development','local'):
            s,r,d=self.fixture(env);v=m.qualify(s,r,self.path,d);self.assertTrue(v['source_qualified']);self.assertTrue(v['faq_binding_ready']);self.assertFalse(v['browser_admission_authorized']);self.assertFalse(v['publication_authorized']);self.assertFalse(v['asset_queue_modified']);self.assertFalse(browser.allowed_request(r.origin+self.path,'GET','document',True,r.origin,self.path))
    def test_reject_ambiguous_and_private_shapes(self):
        for p in (self.path+'?x=1',self.path+'#fragment',self.path.replace(';','%3B'),self.path.replace('day-tours','../cart'),self.path.replace('tour-styles','tour-types'),self.path.replace('jet-engine:','other:'),self.path.replace('/tours-and-activities/','/checkout/'),self.path.replace('day-tours','a,b')):
            with self.subTest(path=p),self.assertRaises(ValueError):m.parse(p)
    def test_source_binding_fails_closed(self):
        s,r,d=self.fixture()
        for k,v in [('provider','other'),('path','/'),('language_after','ar'),('taxonomies',[]),('language','ar'),('identity',{'uuid':'wrong'})]:
            with self.subTest(field=k),self.assertRaises(ValueError):m.qualify(s,r,self.path,dict(d,**{k:v}))
        for ids in ([],[1,2],[True]):
            x=copy.deepcopy(d);x['term_source']['result']['terms']['tour-types']=ids
            with self.assertRaises(ValueError):m.qualify(s,r,self.path,x)
    def test_missing_faq_is_reported_not_invented(self):
        s,r,d=self.fixture();d['faq_documents']={};self.assertFalse(m.qualify(s,r,self.path,d)['faq_binding_ready'])
    def test_locale_prefix_and_source_digest(self):
        s,r,d=self.fixture();path='/ar'+self.path;d.update(path=path,language='ar');d['parsed'].update(request_path=path,archive_path='/ar/tours-and-activities/');d['term_source']['result']['language']='ar';a=m.qualify(s,r,path,d);self.assertEqual(a['language'],'ar');self.assertNotEqual(a['source_digest'],m.qualify(*self.fixture()[:2],self.path,self.fixture()[2])['source_digest'])
