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
    def test_source_busy_is_structured_before_browser(self):
        from types import SimpleNamespace
        from unittest.mock import patch
        args=SimpleNamespace(scope='fixture:staging',path='/about/',qa=True)
        exc=RuntimeError('WPCLI_CENSUS_FAILED:'+json.dumps(
            {'exit_code':75,'stderr_tail':'STAGING_WPCLI_BUSY private-value'}))
        with patch.object(m.remote,'observe_registered_scope',side_effect=exc),patch.object(m.subprocess,'run') as run:
            r=m._run_evidence(args,self.root)
        run.assert_not_called()
        self.assertEqual(r['qa_state'],'deferred_source_busy')
        self.assertEqual(r['preparation_reason'],'WPCLI_SOURCE_BUSY')
        self.assertNotIn('private-value',json.dumps(r))
        self.assertFalse(r['chromium_executed'])

    def test_source_failure_is_not_uncertain_or_retried(self):
        from types import SimpleNamespace
        from unittest.mock import patch
        args=SimpleNamespace(scope='fixture:staging',path='/about/',qa=True)
        with patch.object(m.remote,'observe_registered_scope',side_effect=ValueError('REMOTE_CATALOG_CHANGED')):
            r=m._run_evidence(args,self.root)
        self.assertEqual(r['qa_state'],'hold_source_preparation')
        self.assertEqual(r['preparation_reason'],'REMOTE_CATALOG_CHANGED')
        self.assertFalse(r['publication_authorized'])

    def test_input_validation_failure_redacts_stderr(self):
        from types import SimpleNamespace
        from unittest.mock import patch
        import subprocess
        args=SimpleNamespace(scope='fixture:staging',path='/about/',qa=True)
        def observe(scope,path,snapshot):snapshot(self.result,self.html,self.files)
        with patch.object(m.remote,'observe_registered_scope',side_effect=observe),patch.object(m.subprocess,'run',return_value=subprocess.CompletedProcess([],1,stdout='',stderr='private-secret')):
            r=m._run_evidence(args,self.root)
        self.assertEqual(r['qa_state'],'hold_input_validation')
        self.assertEqual(r['preparation_reason'],'BROWSER_INPUT_VALIDATION_FAILED')
        self.assertNotIn('private-secret',json.dumps(r))
        self.assertFalse(r['chromium_executed'])

    def test_source_timeout_telemetry_propagates(self):
        from types import SimpleNamespace
        args=SimpleNamespace(scope='fixture:staging',path='/about/',qa=True)
        exc=m.remote.SourcePhaseTimeout('https_html',25001)
        r=m.preparation_failure(args,'source',exc)
        self.assertEqual(r['qa_state'],'deferred_source_timeout')
        self.assertEqual(r['source_timeout_phase'],'https_html')
        self.assertEqual(r['source_timeout_elapsed_ms'],25001)
        self.assertFalse(r['chromium_executed'])
        self.assertFalse(r['mutation_performed'])
    def test_source_timeout_is_retryable_before_browser(self):
        from types import SimpleNamespace
        from unittest.mock import patch
        import subprocess
        args=SimpleNamespace(scope='fixture:staging',path='/about/',qa=True)
        exc=subprocess.TimeoutExpired('private-command',45)
        with patch.object(m.remote,'observe_registered_scope',side_effect=exc),patch.object(m.subprocess,'run') as run:
            r=m._run_evidence(args,self.root)
        run.assert_not_called()
        self.assertEqual(r['qa_state'],'deferred_source_timeout')
        self.assertEqual(r['preparation_reason'],'PREPARATION_TIMEOUT')
        self.assertFalse(r['chromium_executed'])
        self.assertNotIn('private-command',json.dumps(r))

    def test_input_validation_timeout_not_retried(self):
        from types import SimpleNamespace
        from unittest.mock import patch
        import subprocess
        args=SimpleNamespace(scope='fixture:staging',path='/about/',qa=True)
        def observe(scope,path,snapshot):snapshot(self.result,self.html,self.files)
        with patch.object(m.remote,'observe_registered_scope',side_effect=observe),patch.object(m.subprocess,'run',side_effect=subprocess.TimeoutExpired('validator',30)):
            r=m._run_evidence(args,self.root)
        self.assertEqual(r['qa_state'],'hold_input_validation')
        self.assertEqual(r['preparation_reason'],'PREPARATION_TIMEOUT')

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
    def guest_fixture(self):
        return {'contract':'mad4b.guest-negotiation-isolation.v1','mode':'local_fixture_only',
                'fixture_responses':1,'fixture_origin_requests':0,
                'live_negotiation_verified':False,'publication_authorized':False}
    def checkpoint_fixture(self):
        r=m.prepare(self.result,self.html,self.files,self.root)
        raw=b'a{color:red}';digest=m.ordered.sha(raw)
        (self.root/(digest+'.css')).write_bytes(raw)
        artifact=self.root/'ordered-critical-candidate.json'
        candidate={'contract':'mad4b.public-css.ordered-critical-candidate.v1',
                   'manifest_sha256':r['manifest_sha256'],'host':'fixture.invalid','path':'/about/',
                   'observation_count':5,'viewports':[320,390,414,767,768],
                   'public_route_certificate_issued':False,'guest_negotiation':self.guest_fixture(),
                   'critical_slots':[{'critical_bytes':len(raw),'critical_sha256':digest,'critical_file':digest+'.css'}]}
        artifact.write_text(json.dumps(candidate))
        row=m.artifact_row(self.root,r,m.STEPS[0][0],m.STEPS[0][2],0)
        self.assertTrue(row['artifact_contract_valid'])
        m.checkpoint_write(self.root,r,[row])
        return r,row,digest

    def test_checkpoint_resume_skips_completed_capture(self):
        r,row,_=self.checkpoint_fixture()
        from unittest.mock import patch,mock_open
        import subprocess
        denied=subprocess.CompletedProcess([],75,stdout='DEFER cpu_headroom_insufficient')
        with patch('builtins.open',mock_open()),patch.object(m.fcntl,'flock'),patch.object(m.subprocess,'run',return_value=denied) as run:
            result=m.chromium_diagnostics(self.root,r,resume=True)
        self.assertEqual(result['stages'],[row])
        self.assertFalse(result['chromium_executed'])
        self.assertEqual(result['qa_state'],'deferred_resource_budget')
        self.assertEqual(run.call_count,1)

    def test_checkpoint_artifact_drift(self):
        r,_,digest=self.checkpoint_fixture()
        (self.root/(digest+'.css')).write_bytes(b'drift')
        with self.assertRaisesRegex(ValueError,'ARTIFACT_DRIFT'):m.checkpoint_read(self.root,r)

    def test_checkpoint_scope_change(self):
        r,_,_=self.checkpoint_fixture()
        with self.assertRaisesRegex(ValueError,'EXPIRED_OR_CHANGED'):
            m.checkpoint_read(self.root,dict(r,source_html_sha256='0'*64))

    def test_checkpoint_expiry(self):
        r,_,_=self.checkpoint_fixture()
        f=self.root/'qa-checkpoint.json';doc=json.loads(f.read_text());doc['created']=1;f.write_text(json.dumps(doc))
        with self.assertRaisesRegex(ValueError,'EXPIRED_OR_CHANGED'):m.checkpoint_read(self.root,r)

    def test_failure_receipt_private_and_redacted(self):
        r=m.prepare(self.result,self.html,self.files,self.root)
        f=m.failure_receipt(self.root,r,m.STEPS[0][0],4,'capture progress',
            'HOLD_MULTI_CSS_CRITICAL_CAPTURE Error: PUBLIC_CSS_CAPTURE_BROWSER_FAILED https://fixture.invalid/?secret=private')
        self.assertEqual(f['codes'],['PUBLIC_CSS_CAPTURE_BROWSER_FAILED'])
        p=self.root/f['receipt_file']
        self.assertEqual(p.stat().st_mode&0o777,0o600)
        self.assertNotIn('secret',p.read_text())
        self.assertEqual(f['stderr_sha256'],m.ordered.sha(b'HOLD_MULTI_CSS_CRITICAL_CAPTURE Error: PUBLIC_CSS_CAPTURE_BROWSER_FAILED https://fixture.invalid/?secret=private'))
        self.assertFalse(f['publication_authorized'])
    def test_timeout_receipt_preserves_byte_digests(self):
        r=m.prepare(self.result,self.html,self.files,self.root)
        f=m.failure_receipt(self.root,r,m.STEPS[0][0],None,b'partial',None,timed_out=True)
        self.assertEqual(f['codes'],['stage_timeout'])
        self.assertEqual(f['stdout_bytes'],7)
        self.assertIsNone(f['exit_code'])

    def test_preflight_busy_skips_source(self):
        from unittest.mock import patch, Mock
        import subprocess
        allowed=subprocess.CompletedProcess([],0,stdout='ADMIT')
        slot=self.root/'browser.lock'
        work=Mock()
        with slot.open('a+') as owner:
            m.fcntl.flock(owner,m.fcntl.LOCK_EX|m.fcntl.LOCK_NB)
            with patch.object(m,'BROWSER_LOCK',str(slot)),patch.object(m.subprocess,'run',return_value=allowed):
                r=m.run_reserved_qa('fixture:staging','/about/',work)
        work.assert_not_called()
        self.assertEqual(r['qa_state'],'deferred_browser_busy')
        self.assertEqual(r['reason'],'shared_browser_slot_busy_before_source')
        self.assertFalse(r['chromium_executed'])
        self.assertFalse(r['publication_authorized'])

    def test_preflight_budget_before_lock(self):
        from unittest.mock import patch, Mock
        import subprocess
        denied=subprocess.CompletedProcess([],75,stdout='DEFER')
        work=Mock()
        with patch.object(m.subprocess,'run',return_value=denied),patch('builtins.open') as probe:
            r=m.run_reserved_qa('fixture:staging','/about/',work)
        probe.assert_not_called()
        work.assert_not_called()
        self.assertEqual(r['qa_state'],'deferred_resource_budget')

    def test_reservation_retained_across_work_and_released(self):
        from unittest.mock import patch
        import subprocess,sys
        slot=self.root/'browser.lock'
        allowed=subprocess.CompletedProcess([],0,stdout='ADMIT')
        child_code="""import fcntl,sys
with open(sys.argv[1],'a+') as lock:
    try:fcntl.flock(lock,fcntl.LOCK_EX|fcntl.LOCK_NB)
    except BlockingIOError:sys.exit(75)
"""
        def competitor():
            with subprocess.Popen([sys.executable,'-c',child_code,str(slot)]) as proc:
                return proc.wait(timeout=5)
        def work():
            self.assertEqual(competitor(),75)
            self.assertEqual(competitor(),75)
            return {'qa_state':'fixture_complete'}
        with patch.object(m,'BROWSER_LOCK',str(slot)),patch.object(m.subprocess,'run',return_value=allowed):
            self.assertEqual(m.run_reserved_qa('fixture:staging','/about/',work)['qa_state'],'fixture_complete')
        self.assertEqual(competitor(),0)

    def test_reservation_released_on_exception_and_timeout(self):
        from unittest.mock import patch,Mock
        import subprocess
        slot=self.root/'browser.lock'
        allowed=subprocess.CompletedProcess([],0,stdout='ADMIT')
        for failure in (ValueError('source failed'),subprocess.TimeoutExpired('source',45)):
            with self.subTest(failure=type(failure).__name__):
                with patch.object(m,'BROWSER_LOCK',str(slot)),patch.object(m.subprocess,'run',return_value=allowed):
                    with self.assertRaises(type(failure)):
                        m.run_reserved_qa('fixture:staging','/about/',Mock(side_effect=failure))
                with slot.open('a+') as other:
                    m.fcntl.flock(other,m.fcntl.LOCK_EX|m.fcntl.LOCK_NB)

    def test_reserved_diagnostics_rechecks_guard_without_reacquiring(self):
        from unittest.mock import patch
        import subprocess
        slot=self.root/'browser.lock'
        allowed=subprocess.CompletedProcess([],0,stdout='ADMIT')
        denied=subprocess.CompletedProcess([],75,stdout='DEFER')
        original=m.fcntl.flock
        with patch.object(m,'BROWSER_LOCK',str(slot)),patch.object(m.subprocess,'run',side_effect=[allowed,denied]) as run,patch.object(m.fcntl,'flock',wraps=original) as acquire:
            result=m.run_reserved_qa('fixture:staging','/about/',lambda:m._chromium_diagnostics_reserved(self.root,{}))
        self.assertEqual(result['qa_state'],'deferred_resource_budget')
        self.assertFalse(result['chromium_executed'])
        self.assertEqual(run.call_count,2)
        self.assertEqual(acquire.call_count,1)
    def test_legacy_capture_index_error_classified(self):
        r=m.prepare(self.result,self.html,self.files,self.root)
        f=m.failure_receipt(self.root,r,'capture-ordered-critical.js',1,b'',
            b"Error: ENOENT: no such file or directory, open '/out/capture-index.json'")
        self.assertEqual(f['codes'],['legacy_capture_index_missing'])
        self.assertFalse(f['publication_authorized'])
        self.assertNotIn('/out/capture-index.json',(self.root/f['receipt_file']).read_text())
    def test_structured_capture_failure_receipt(self):
        r=m.prepare(self.result,self.html,self.files,self.root)
        doc={'contract':'mad4b.capture.failure-observation.v1','width':390,'status':200,
             'css_policy_blocked':0,'css_transport_failed':0,'css_http_failed':0,'page_js_errors':1,
             'blocked_types':dict.fromkeys(('document','stylesheet','script','image','font','media','xhr','fetch','other'),0),
             'error_names':dict.fromkeys(('TypeError','ReferenceError','SyntaxError','RangeError','URIError','EvalError','Error','other'),0),
             'codes':['CAPTURE_PAGE_JS_ERROR']}
        doc['blocked_types']['xhr']=2;doc['error_names']['TypeError']=1
        line='MAD4B_CAPTURE_FAILURE_OBSERVATION '+json.dumps(doc)
        f=m.failure_receipt(self.root,r,m.STEPS[0][0],4,'',line+'\nPUBLIC_CSS_CAPTURE_BROWSER_FAILED')
        self.assertEqual(f['capture_observation'],doc)
        self.assertEqual(f['codes'],['PUBLIC_CSS_CAPTURE_BROWSER_FAILED','CAPTURE_PAGE_JS_ERROR'])
        self.assertFalse(f['publication_authorized'])
        for bad in (dict(doc,secret='private'),dict(doc,page_js_errors=2),dict(doc,codes=['private']),dict(doc,width=999)):
            self.assertIsNone(m.capture_failure_observation(('MAD4B_CAPTURE_FAILURE_OBSERVATION '+json.dumps(bad)).encode()))
        self.assertIsNone(m.capture_failure_observation((line+'\n'+line).encode()))
    def test_guest_fixture_evidence_required(self):
        r,row,_=self.checkpoint_fixture()
        self.assertEqual(row['guest_negotiation'],self.guest_fixture())
        artifact=self.root/'ordered-critical-candidate.json'
        doc=json.loads(artifact.read_text())
        for invalid in (None,dict(self.guest_fixture(),fixture_origin_requests=1),
                        dict(self.guest_fixture(),live_negotiation_verified=True),
                        dict(self.guest_fixture(),publication_authorized=True),
                        dict(self.guest_fixture(),mode='disabled')):
            doc['guest_negotiation']=invalid;artifact.write_text(json.dumps(doc))
            self.assertFalse(m.artifact_row(self.root,r,m.STEPS[0][0],m.STEPS[0][2],0)['artifact_contract_valid'])
    def test_guest_fixture_failure_receipt(self):
        r=m.prepare(self.result,self.html,self.files,self.root)
        line='MAD4B_GUEST_NEGOTIATION_ISOLATION '+json.dumps(self.guest_fixture())
        f=m.failure_receipt(self.root,r,m.STEPS[0][0],4,'',line+'\nPUBLIC_CSS_CAPTURE_BROWSER_FAILED')
        self.assertEqual(f['guest_negotiation'],self.guest_fixture())
        self.assertFalse(f['publication_authorized'])
        f=m.failure_receipt(self.root,r,m.STEPS[0][0],4,'',line+'\n'+line)
        self.assertNotIn('guest_negotiation',f)
if __name__=='__main__':unittest.main()
