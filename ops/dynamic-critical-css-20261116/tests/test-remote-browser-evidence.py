import importlib.util,os,tempfile,unittest,json
from pathlib import Path
p=Path(__file__).resolve().parents[1]/'renderer-remote-browser-evidence.py'
s=importlib.util.spec_from_file_location('evidence',p);m=importlib.util.module_from_spec(s);s.loader.exec_module(m)
class Evidence(unittest.TestCase):
    def setUp(self):
        self.html='<html><head><link rel="stylesheet" href="/wp-content/css/a.css"><style>p{color:red}</style><link rel="stylesheet" href="/wp-includes/css/b.css"></head></html>'
        self.files={'/wp-content/css/a.css':b'a{color:blue}','/wp-includes/css/b.css':b'b{color:green}'}
        self.manifest=m.ordered.inspect_from_reader(self.html,'fixture.invalid',self.files.__getitem__)
        self.result={'contract':'mad4b.renderer.remote-source-observation.v1','scope':'fixture:staging',
                     'origin':'https://fixture.invalid','site_uuid':'fixture','route':{'path':'/about/'},
                     'source_bytes_stable':True,'catalog_stable':True,'rendered_object_verified':True,
                     'publication_authorized':False,'mutation_performed':False,'manifest':self.manifest}
        tmp=tempfile.TemporaryDirectory();self.addCleanup(tmp.cleanup);self.root=Path(tmp.name)
    def test_exact_bundle(self):
        r=m.prepare(self.result,self.html,self.files,self.root)
        self.assertEqual(r['cascade_slots'],2);self.assertFalse(r['publication_authorized'])
        self.assertFalse(r['origin_freshness_verified'])
        self.assertFalse((self.root/'multi-css-source-report.json').exists())
        self.assertEqual(json.loads((self.root/'css-dependencies.json').read_text()),self.manifest)
        self.assertTrue(all(f.stat().st_mode&0o777==0o600 for f in self.root.iterdir()))
    def test_drift(self):
        self.files['/wp-content/css/a.css']=b'changed'
        with self.assertRaisesRegex(ValueError,'MANIFEST_DRIFT'):m.prepare(self.result,self.html,self.files,self.root)
    def test_incomplete(self):
        self.result['catalog_stable']=False
        with self.assertRaisesRegex(ValueError,'NOT_BOUND'):m.prepare(self.result,self.html,self.files,self.root)
    def test_nonempty(self):
        (self.root/'existing').touch()
        with self.assertRaisesRegex(ValueError,'EMPTY_JOB'):m.prepare(self.result,self.html,self.files,self.root)
    def test_compiler_parity(self):
        with tempfile.TemporaryDirectory() as d:
            root=Path(d)
            for path,raw in self.files.items():
                f=root/path.lstrip('/');f.parent.mkdir(parents=True,exist_ok=True);f.write_bytes(raw)
            self.assertEqual(m.ordered.compile_from_reader(self.manifest,self.files.__getitem__),
                             m.ordered.compile_manifest(self.manifest,root/'wp-content'))
    def test_resource_guard_defers_without_browser_launch(self):
        from unittest.mock import patch,mock_open
        import subprocess
        denied=subprocess.CompletedProcess([],75,stdout='DEFER cpu_headroom_insufficient')
        with patch('builtins.open',mock_open()),patch.object(m.fcntl,'flock'),patch.object(m.subprocess,'run',return_value=denied) as run:
            r=m.chromium_diagnostics(self.root,{})
        self.assertEqual(r['qa_state'],'deferred_resource_budget')
        self.assertFalse(r['chromium_executed'])
        self.assertEqual(run.call_count,1)
    def test_busy_browser_defers(self):
        from unittest.mock import patch,mock_open
        with patch('builtins.open',mock_open()),patch.object(m.fcntl,'flock',side_effect=BlockingIOError),patch.object(m.subprocess,'run') as run:
            r=m.chromium_diagnostics(self.root,{})
        self.assertEqual(r['qa_state'],'deferred_browser_busy')
        run.assert_not_called()
if __name__=='__main__':unittest.main()
