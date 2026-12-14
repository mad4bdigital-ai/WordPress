import base64,importlib.util,json,subprocess,sys,tempfile,unittest
from pathlib import Path
p=Path(__file__).resolve().parents[1]/'renderer-remote-source.py'
spec=importlib.util.spec_from_file_location('remote_source',p)
m=importlib.util.module_from_spec(spec);spec.loader.exec_module(m)
class RemoteSource(unittest.TestCase):
    def setUp(self):
        self.host='fixture.invalid';self.origin='https://'+self.host
        self.route={'id':1,'revision':2,'path':'/about/','language':'en','type':'page'}
        self.catalog={'contract':'mad4b.public-critical-css.routes.v1','host':self.host,'wpml_languages':['en'],'routes':[self.route]}
        self.binding={'identity_verified':True,'wordpress_root_verified':True,'mutation_performed':False,'binding':{'origin':self.origin,'environment':'staging','scope':'fixture:staging','site_uuid':'fixture-uuid'}}
        self.html='<html><head><link rel="stylesheet" href="/wp-content/css/a.css?ver=1"><style>h1{color:red}</style><link rel="stylesheet" href="/wp-includes/css/b.css"></head></html>'
        self.files={'/wp-content/css/a.css':b'a{color:red}','/wp-includes/css/b.css':b'b{color:blue}'}
    def observe(self,reader=None):
        return m.observe(self.binding,self.catalog,self.route,self.html,reader or (lambda paths:{p:self.files[p] for p in paths}),origin_status={'cache':'HIT'})
    def test_phase_timeout_is_typed_redacted_and_bounded(self):
        from unittest.mock import patch
        def timeout():raise subprocess.TimeoutExpired('private-command',45,output='private-output')
        with patch.object(m.time,'monotonic_ns',side_effect=[1_000_000,45_001_000_000]):
            with self.assertRaises(m.SourcePhaseTimeout) as raised:
                m.source_phase('css_batch_second',timeout)
        self.assertEqual(raised.exception.phase,'css_batch_second')
        self.assertEqual(raised.exception.elapsed_ms,45000)
        self.assertEqual(str(raised.exception),'SOURCE_PHASE_TIMEOUT')
        self.assertTrue(raised.exception.__suppress_context__)
    def test_phase_preserves_non_timeout_errors_and_success(self):
        self.assertEqual(m.source_phase('https_html',lambda:42),42)
        with self.assertRaisesRegex(ValueError,'original'):
            m.source_phase('catalog_initial',lambda:(_ for _ in ()).throw(ValueError('original')))
        with self.assertRaisesRegex(ValueError,'TELEMETRY_INVALID'):
            m.source_phase('unknown',lambda:42)
    def test_exact_local_parity(self):
        with tempfile.TemporaryDirectory() as d:
            root=Path(d)
            for path,raw in self.files.items():
                f=root/path.lstrip('/');f.parent.mkdir(parents=True,exist_ok=True);f.write_bytes(raw)
            result=self.observe()
            self.assertEqual(result['manifest'],m.ordered.inspect(self.html,self.host,root/'wp-content'))
            self.assertEqual([r['slot'] for r in result['manifest']['files']],[0,1])
            self.assertFalse(result['origin_freshness_verified'])
            self.assertFalse(result['publication_authorized'])
    def test_drift(self):
        reads=iter([self.files,dict(self.files,**{'/wp-content/css/a.css':b'a{color:green}'})])
        with self.assertRaisesRegex(ValueError,'SOURCE_CHANGED'):self.observe(lambda _:next(reads))
    def test_missing_source(self):
        with self.assertRaisesRegex(ValueError,'BATCH_INCOMPLETE'):self.observe(lambda _: {})
    def test_registered_environment_parity(self):
        for env in ('staging','production','development','local'):
            self.binding['binding'].update(environment=env,scope='fixture:'+env)
            result=self.observe()
            self.assertEqual(result['scope'],'fixture:'+env)
            self.assertFalse(result['publication_authorized'])
            self.assertFalse(result['mutation_performed'])
    def test_environment_mismatch_and_unknown_denied(self):
        self.binding['binding']['environment']='production'
        with self.assertRaisesRegex(ValueError,'REGISTERED_SCOPE'):self.observe()
        self.binding['binding'].update(environment='unknown',scope='fixture:unknown')
        with self.assertRaisesRegex(ValueError,'REGISTERED_SCOPE'):self.observe()
    def test_identity(self):
        self.binding['identity_verified']=False
        with self.assertRaisesRegex(ValueError,'IDENTITY_UNVERIFIED'):self.observe()
    def test_foreign_link(self):
        self.html=self.html.replace('/wp-content/css/a.css','https://foreign.invalid/a.css')
        with self.assertRaises(ValueError):self.observe()
    def test_private_path(self):
        self.route['path']='/checkout/'
        with self.assertRaisesRegex(ValueError,'PRIVATE_OR_INVALID'):self.observe()
    def test_decode(self):
        raw=json.dumps({p:base64.b64encode(v).decode() for p,v in self.files.items()}).encode()
        self.assertEqual(m.decode_batch(raw),self.files)
        with self.assertRaisesRegex(ValueError,'DUPLICATE'):m.decode_batch(b'{"a":"YQ==","a":"Yg=="}')
    def test_remote_reader(self):
        with tempfile.TemporaryDirectory() as d:
            root=Path(d);(root/'wp-load.php').touch()
            for path,raw in self.files.items():
                f=root/path.lstrip('/');f.parent.mkdir(parents=True,exist_ok=True);f.write_bytes(raw)
            def run(paths):
                return subprocess.run([sys.executable,'-c',m.REMOTE_READ,str(root)],input=json.dumps(paths).encode(),capture_output=True)
            r=run(list(self.files));self.assertEqual(r.returncode,0,r.stderr);self.assertEqual(m.decode_batch(r.stdout),self.files)
            self.assertNotEqual(run(['/wp-content/../../secret.css']).returncode,0)
            outside=root/'outside.css';outside.write_bytes(b'x')
            (root/'wp-content/css/escape.css').symlink_to(outside)
            self.assertNotEqual(run(['/wp-content/css/escape.css']).returncode,0)
if __name__=='__main__':unittest.main()
