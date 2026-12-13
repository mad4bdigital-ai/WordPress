import hashlib,importlib.util,json,tempfile,unittest
from pathlib import Path
from unittest.mock import patch

p=Path(__file__).resolve().parents[1]/'public-v2-existing-readback.py'
spec=importlib.util.spec_from_file_location('readback',p)
m=importlib.util.module_from_spec(spec);spec.loader.exec_module(m)
sha=lambda b:hashlib.sha256(b).hexdigest()

class Readback(unittest.TestCase):
    def setUp(self):
        self.tmp=tempfile.TemporaryDirectory();self.addCleanup(self.tmp.cleanup)
        self.root=Path(self.tmp.name);self.host='tours.dev.mad4b.com';self.site='source'
        self.route={'type':'page','id':93,'language':'fr','path':'/fr/about/','revision':7,'route_key':'a'*64}
        self.catalog={'contract':m.queue.CATALOG,'host':self.host,'wpml_languages':['en','fr'],
                      'default_language':'en','routes':[self.route]}
        self.names=('422-mad4b-public-critical-css-runtime.php','422-mad4b-public-critical-css-v2-consumer.php')
        self.files={}
        for n in self.names:
            f=self.root/(m.owner.PREFIXES['native']+n);f.parent.mkdir(parents=True,exist_ok=True);f.write_bytes(n.encode());self.files[n]=f
        self.state={'site_host':self.host,'environment':'staging','wpml_languages':['en','fr'],
                    'critical_css':'on','all_public_css':'on','wcml_multi_currency':False,
                    'enabled_currencies':['USD'],'base_currency':'USD','css_epoch':129,
                    'runtime_sha':sha(self.names[0].encode()),'consumer_v2_sha':sha(self.names[1].encode()),
                    'global_generation':4,'listing_generation':8}
        self.cert={'contract':'mad4b.public-critical-css.route-certificate.v2','status':'certified','host':self.host,
                   'type':'page','path':self.route['path'],'language':'fr','object_id':93,'market_country':'static',
                   'currency':'USD','css_epoch':129,'runtime_sha':self.state['runtime_sha'],
                   'consumer_sha':self.state['consumer_v2_sha'],'dependencies':{'global_generation':4,'route_generation':7},
                   'source_manifest':{'files':[{},{}]},'source_manifest_sha256':'b'*64,
                   'critical_slots':[{'critical_bytes':20}],'elementor_doc_fingerprint':sha(b'93')}
        key=sha((self.host+'|fr|'+self.route['path']+'|static|USD').encode())
        self.file=self.root/'mad4b-public-critical-css-v1/certs-v2'/(key+'.json')
        self.file.parent.mkdir(parents=True);self.file.write_text(json.dumps(self.cert))
        self.headers={'Content-Type':'text/html','Cache-Control':'private, no-store','X-MAD4B-Preset-Cache':'BYPASS',
                      'X-MAD4B-Public-CCSS-Ready':'1','X-MAD4B-Public-CCSS-Phase':'qualified',
                      'X-MAD4B-Public-CCSS-Currency':'USD','X-MAD4B-Public-CCSS-Market':'static'}
        self.html=('<html><head><style data-mad4b-ccss-v2-critical="1">x</style>'
                   '<link data-mad4b-ccss-v2-rest="1"><link data-mad4b-ccss-v2-rest="1">'
                   '<script id="mad4b-public-ccss-v2-recovery"></script></head><body class="elementor-93">'
                   +'x'*2100+'</body></html>').encode()
        self.url='https://'+self.host+self.route['path']
        self.addCleanup(patch.stopall)
        patch.dict(m.ROOTS,{self.site:(self.host,self.root)}).start()
        patch.object(m.css,'compile_manifest',return_value={'manifest_sha256':'b'*64}).start()

    def verify(self):
        case=self
        class Response:
            status=200
            headers=case.headers
            def geturl(self):return case.url
            def read(self,limit):return case.html
            def __enter__(self):return self
            def __exit__(self,*args):pass
        class Opener:
            def open(self,request,timeout):
                if request.full_url!=case.url:raise AssertionError('wrong request')
                return Response()
        with patch.object(m.urllib.request,'build_opener',return_value=Opener()):
            return m.verify(self.site,self.root,self.catalog,self.route,self.state,runtime_files=self.files)

    def test_configured_site_and_language(self):
        self.assertTrue(self.verify()['source_reused'])

    def test_cached_rejected(self):
        self.headers['X-MAD4B-Preset-Cache']='HIT'
        with self.assertRaisesRegex(ValueError,'did-not-qualify'):self.verify()

    def test_wrong_phase_rejected(self):
        self.headers['X-MAD4B-Public-CCSS-Phase']='provisional'
        with self.assertRaisesRegex(ValueError,'did-not-qualify'):self.verify()

    def test_unenrolled_language_rejected(self):
        self.state['wpml_languages']=['en']
        with self.assertRaisesRegex(ValueError,'language-unenrolled'):self.verify()

    def test_multi_currency_not_assumed(self):
        self.state['wcml_multi_currency']=True
        with self.assertRaisesRegex(ValueError,'market-partition'):self.verify()

    def test_wrong_runtime_rejected(self):
        self.files[self.names[0]].write_bytes(b'changed')
        with self.assertRaisesRegex(ValueError,'hash-drift'):self.verify()

    def test_misleading_cache_control(self):
        self.headers['Cache-Control']='x-no-store'
        with self.assertRaisesRegex(ValueError,'did-not-qualify'):self.verify()

    def test_wrong_environment(self):
        self.state['environment']='production'
        with self.assertRaisesRegex(ValueError,'market-partition'):self.verify()

if __name__=='__main__':unittest.main()
