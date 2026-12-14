import base64,copy,hashlib,importlib.util,json,os,subprocess,tempfile,unittest
from pathlib import Path
from types import SimpleNamespace
spec=importlib.util.spec_from_file_location('local_source',Path(__file__).resolve().parents[1]/'renderer-local-source.py')
m=importlib.util.module_from_spec(spec);spec.loader.exec_module(m)

class LocalSource(unittest.TestCase):
    def fixture(self,env='staging',root='/var/www/html'):
        origin='https://fixture.invalid'
        record=SimpleNamespace(target='fixture:'+env,environment=env,origin=origin,site_uuid='fixture-uuid',
            transport_ready=True,transport='central_execution_adapter',root=None)
        live={'site':origin+'/','siteurl':origin,'environment':env,'root':root,'content_root':root+'/wp-content',
            'identity':{'uuid':record.site_uuid,'host':'fixture.invalid','environment':env},
            'profile':{'contract':'mad4b.site-profile.v2','canonical_origin':origin,'environment':env,'site_uuid':record.site_uuid}}
        return record,live
    def test_registered_environment_parity(self):
        for env in ('staging','production','development','local'):
            r,x=self.fixture(env)
            evidence=m.identity(r,lambda *a:x)
            self.assertEqual(evidence['binding']['scope'],r.target)
            self.assertEqual(evidence['binding']['provider'],'local-wpcli')
            self.assertFalse(evidence['mutation_performed'])
    def test_drift(self):
        r,x=self.fixture()
        for key,value in [('siteurl','https://other.invalid'),('environment','production'),('root','/var/../tmp'),('content_root','/tmp')]:
            with self.assertRaises(ValueError):m.bind(r,dict(x,**{key:value}))
        y=copy.deepcopy(x);y['identity']['uuid']='other'
        with self.assertRaises(ValueError):m.bind(r,y)
        y=copy.deepcopy(x);y['profile']['site_uuid']='other'
        with self.assertRaises(ValueError):m.bind(r,y)
        r.transport_ready=False
        with self.assertRaises(ValueError):m.bind(r,x)
    def test_payload(self):
        r,x=self.fixture();b=m.bind(r,x);path='/wp-content/a.css';raw=b'a{color:red}'
        x['rows']={path:{'payload':base64.b64encode(raw).decode(),'size':len(raw),'sha256':hashlib.sha256(raw).hexdigest()}}
        self.assertEqual(m.read_batch(r,b,[path],lambda *a:x),{path:raw})
        x['rows'][path]['sha256']='0'*64
        with self.assertRaisesRegex(ValueError,'DIGEST_MISMATCH'):m.read_batch(r,b,[path],lambda *a:x)
        for paths in ([path,path],['/wp-content/../a.css'],['/wp-config.php'],['https://fixture.invalid/a.css']):
            with self.assertRaises(ValueError):m.read_batch(r,b,paths,lambda *a:self.fail('reader called'))
    def test_real_php_reader(self):
        with tempfile.TemporaryDirectory(dir=Path.cwd()) as temp:
            # The VPS PHP CLI is a read-only container with CWD at /source.
            # CI uses a native PHP binary; the fixture mapping is explicit.
            mapped=os.environ.get('MAD4B_TEST_PHP_CWD')
            php_root=str(Path(mapped)/Path(temp).name) if mapped else temp
            r,x=self.fixture(root=php_root);binding=m.bind(r,x)
            root=Path(temp);(root/'wp-content').mkdir();(root/'wp-includes').mkdir()
            (root/'wp-content/a.css').write_bytes(b'a{color:red}')
            (root/'wp-includes/b.css').write_bytes(b'b{color:blue}')
            (root/'outside.css').write_bytes(b'outside')
            (root/'wp-content/escape.css').symlink_to('../outside.css')
            def census(target,code,marker):
                program='<?php\n$fixture='+m.literal(x)+';\n'+r'''
function home_url($p){global $fixture;return $fixture['site'];}
function get_option($k){global $fixture;return $k==='siteurl'?$fixture['siteurl']:$fixture['profile'];}
function wp_get_environment_type(){global $fixture;return $fixture['environment'];}
function wp_json_encode($v){return json_encode($v);}
class MAD4B_SCP_Adaptive_Asset_Intelligence {static function identity(){global $fixture;return $fixture['identity'];}}
define('ABSPATH',$fixture['root']);define('WP_CONTENT_DIR',$fixture['content_root']);
'''+code
                cp=subprocess.run(['php'],input=program,text=True,capture_output=True)
                if cp.returncode:raise ValueError(cp.stderr+cp.stdout)
                return json.loads(next(line[len(marker):] for line in cp.stdout.splitlines() if line.startswith(marker)))
            self.assertEqual(m.identity(r,census)['binding'],binding)
            self.assertEqual(m.read_batch(r,binding,['/wp-content/a.css','/wp-includes/b.css'],census),
                {'/wp-content/a.css':b'a{color:red}','/wp-includes/b.css':b'b{color:blue}'})
            with self.assertRaisesRegex(ValueError,'PATH_INVALID'):
                m.read_batch(r,binding,['/wp-content/escape.css'],census)
            x['identity']['uuid']='other'
            with self.assertRaisesRegex(ValueError,'IDENTITY_DRIFT'):
                m.read_batch(r,binding,['/wp-content/a.css'],census)
if __name__=='__main__':unittest.main()
