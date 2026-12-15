import copy,hashlib,json,sys,unittest,subprocess,tempfile,os,stat
from contextlib import nullcontext,contextmanager
from pathlib import Path
from types import SimpleNamespace
from unittest.mock import Mock,patch
sys.path.insert(0,str(Path(__file__).resolve().parents[1]))
# CI uses the exact worker source with fixture transport. Host modules are
# independently imported on VPS, not copied or simulated in production.
deps={'mutation_guard':SimpleNamespace(atomic_json=Mock(),exclusive_run=Mock(),
        stable_sha=lambda d:hashlib.sha256(json.dumps(d,sort_keys=True).encode()).hexdigest()),
      'wpml_census':SimpleNamespace(census=Mock()),
      'environment_target':SimpleNamespace(catalogue=Mock()),
      'presentation_browser_assets':SimpleNamespace()}
with patch.dict(sys.modules,deps):
    import native_asset_qualification_worker as worker
    import asset_observation_dispatch as dispatcher
    import asset_observation_service as service
from registered_asset_scope import checkpoint_directory

@contextmanager
def fixture_root_metadata(root,*,uid=0,mode=0o700):
    # Simulate only the isolated fixture directory's ownership. CI runners
    # are unprivileged; the production guard and all other stat calls remain
    # unchanged. Keep actual file descriptors, paths and locks in the test.
    original=Path.stat
    def fixture_stat(path,*args,**kwargs):
        info=original(path,*args,**kwargs)
        if path!=root:return info
        fields=list(info)
        fields[0]=stat.S_IFMT(info.st_mode)|mode
        fields[4]=uid
        return os.stat_result(fields)
    with patch.object(Path,'stat',fixture_stat):
        yield

class Integration(unittest.TestCase):
    def fixture(self,env):
        scope='fixture:'+env
        rec=SimpleNamespace(target=scope,environment=env,site_uuid='uuid-'+env,
             origin='https://'+env+'.fixture.test',root='/srv/'+env+'/wp',
             transport='fixture-'+env,transport_ready=True)
        live={'site':rec.origin+'/', 'environment':env,'wp_root':rec.root,
              'identity':{'uuid':rec.site_uuid,'host':env+'.fixture.test','environment':env},
              'epoch':4,'breakpoints':{'complete':True,'digest':'a','viewports':[{'width':390}], 'breakpoints':{'mobile':{'value':767}}},
              'mobile_plan':{'digest':'b','breakpoint_digest':'a','qa_widths':[390,768],'capture_widths':[390]},
              'jobs':[{'id':'1','path':'/public/','state':'pending','source_token':'a'*32,'next_attempt_at':0}]}
        return scope,rec,live

    def test_live_snapshot_and_context_parity(self):
        keys=set()
        for env in ('staging','production','development','local'):
            scope,rec,live=self.fixture(env)
            with patch.object(worker,'catalogue',return_value={scope:rec}),patch.object(worker,'census',return_value=live):
                snap=worker.snapshot(scope)
                contexts,unresolved=worker.plan(snap,now=1)
            self.assertEqual(snap['scope'],scope);self.assertFalse(unresolved)
            self.assertTrue(contexts)
            self.assertTrue(all(c['scope']==scope and c['network_policy']==worker.POLICY for c in contexts))
            self.assertFalse(keys.intersection(c['key'] for c in contexts))
            keys.update(c['key'] for c in contexts)

    def test_source_drift_reports_exact_changed_dimensions_without_tokens(self):
        scope,rec,live=self.fixture('staging');before=dict(live,scope=scope)
        c=worker.plan(before,now=1)[0][0]
        after=copy.deepcopy(before)
        after['epoch']+=1
        after['jobs'][0]['source_token']='b'*32
        contexts=worker.plan(after,now=1)[0]
        index={(x['path'],x['width']):x for x in contexts}
        self.assertNotIn(c['key'],{x['key'] for x in contexts})
        reasons=worker.source_change_reasons(c,after,index)
        self.assertEqual(reasons,['CSS_EPOCH_CHANGED','ROUTE_SOURCE_TOKENS_CHANGED'])
        self.assertNotIn('b'*32,json.dumps(reasons))

    def test_breakpoint_change_and_removed_context_not_misreported_as_epoch(self):
        scope,rec,live=self.fixture('staging');before=dict(live,scope=scope)
        c=worker.plan(before,now=1)[0][0]
        after=copy.deepcopy(before)
        after['breakpoints']['digest']='next'
        after['mobile_plan'].update(digest='next-mobile',breakpoint_digest='next')
        after['jobs']=[]
        self.assertEqual(worker.source_change_reasons(c,after,{}),
            ['BREAKPOINT_PLAN_CHANGED','MOBILE_PLAN_CHANGED','ROUTE_VIEWPORT_NOT_CURRENTLY_ELIGIBLE'])

    def test_unclassified_context_change_is_never_positive_evidence(self):
        scope,rec,live=self.fixture('staging');before=dict(live,scope=scope)
        c=worker.plan(before,now=1)[0][0]
        self.assertEqual(worker.source_change_reasons(c,before,{(c['path'],c['width']):c}),
            ['UNCLASSIFIED_CONTEXT_CHANGE'])

    def test_diagnostic_listener_never_weakens_javascript_rejection(self):
        c={'path':'/public/'}
        good={'http':200,'same_origin_final':True,'final_url':'https://fixture.test/public/',
              'page_error_count':0,'after':{'language':'en','viewport_width':390,
                'scroll_width':390,'fonts_status':'loaded','font_errors':0,'grids':[]}}
        with patch.object(worker.observer,'classify_asset_request_failures',return_value={'unresolved':[]},create=True):
            self.assertEqual(worker.assess(c,good),[])
            self.assertEqual(worker.assess(c,dict(good,page_error_diagnostics={'count':0})),[])
            for bad in (dict(good,page_error_count=1,page_error_diagnostics={'count':0}),
                        dict(good,page_error_diagnostics={'count':1}),
                        dict(good,page_error_diagnostics={'count':False}),
                        dict(good,page_error_diagnostics={}),
                        dict(good,page_error_diagnostics='unknown')):
                self.assertIn('JS_ERROR_OR_UNKNOWN',worker.assess(c,bad))

    def test_initial_read_failure_is_bound_and_redacted(self):
        scope,_,_=self.fixture('staging')
        raw={'target':scope,'transport':'ssh','exit_code':255,
             'stderr_tail':'private diagnostic','stdout_tail':''}
        with patch.object(worker,'snapshot',side_effect=RuntimeError('WPCLI_CENSUS_FAILED:'+json.dumps(raw))):
            with self.assertRaises(worker.InitialSourceUnavailable) as err:worker.initial_snapshot(scope)
        exc=err.exception
        receipt=dispatcher.initial_failure_receipt({'target':scope,'certificate_issued':False,'publication_authorized':False},
            {'target':scope,'started_at':123},exc)
        self.assertEqual(receipt['state'],'source_review_required')
        self.assertFalse(receipt['browser_execution_performed'])
        self.assertEqual(receipt['source_failure']['exit_code'],255)
        self.assertNotIn('private diagnostic',json.dumps(receipt))
        for bad in (dict(raw,target='other:staging'),dict(raw,stdout_tail='partial'),dict(raw,exit_code=True)):
            with patch.object(worker,'snapshot',side_effect=RuntimeError('WPCLI_CENSUS_FAILED:'+json.dumps(bad))):
                with self.assertRaises(RuntimeError):worker.initial_snapshot(scope)

    def test_initial_timeout_no_browser_and_no_permanent_scope_hold(self):
        scope,_,_=self.fixture('staging')
        with patch.object(worker,'snapshot',side_effect=subprocess.TimeoutExpired('private command',65)):
            with self.assertRaises(worker.InitialSourceUnavailable) as err:worker.initial_snapshot(scope)
        receipt=dispatcher.initial_failure_receipt({'target':scope},{'target':scope,'started_at':123},err.exception)
        self.assertEqual(receipt['state'],'deferred_source_timeout')
        self.assertFalse(receipt['execution_performed'])
        self.assertNotIn('private command',json.dumps(receipt))

    def test_scope_hold_preserves_other_registered_work_and_uncertainty(self):
        a,ra,_=self.fixture('staging');b,rb,_=self.fixture('production')
        records={a:ra,b:rb};holds={a:{'started_at':123,'reason':'INITIAL_SOURCE_READ_FAILED','exit_code':255}}
        state=dispatcher.finish_state({},a,holds)
        self.assertEqual(dispatcher.review(records,[a,b],state)['target'],b)
        self.assertEqual(dispatcher.review(records,[a],state)['state'],'hold_source_review')
        self.assertEqual(dispatcher.finish_state(state,b,holds)['source_holds'],holds)
        state['inflight']={'target':b,'started_at':124}
        self.assertEqual(dispatcher.review(records,[a,b],state)['state'],'hold_uncertain_dispatch')

    def test_dispatch_persists_bound_receipt_before_releasing_intent(self):
        scope,record,_=self.fixture('staging')
        initial={'contract':dispatcher.CONTRACT,'last_scope':None,'inflight':None}
        writes=[]
        with tempfile.TemporaryDirectory() as d:
            root=Path(d)
            with fixture_root_metadata(root),patch.object(dispatcher,'ROOT',root),patch.object(dispatcher,'LOCK',root/'browser.lock'),patch.object(dispatcher,'exclusive_run',return_value=nullcontext()),patch.object(dispatcher,'read_state',return_value=initial),patch.object(dispatcher,'catalogue',return_value={scope:record}),patch.object(dispatcher.subprocess,'run',return_value=SimpleNamespace(returncode=0)),patch.object(dispatcher,'atomic_json',side_effect=lambda p,v,**kw:writes.append((p.name,copy.deepcopy(v)))),patch.object(dispatcher,'run',side_effect=worker.InitialSourceUnavailable(scope,'INITIAL_SOURCE_READ_FAILED',255)),patch.object(dispatcher,'route_inventory') as inventory:
                result=dispatcher.dispatch([scope],2)
            self.assertEqual(result['state'],'source_review_required')
            self.assertFalse(result['browser_execution_performed'])
            self.assertEqual([n for n,_ in writes],['state.json',str(result['started_at'])+'.json','state.json'])
            self.assertEqual(writes[0][1]['inflight']['target'],scope)
            self.assertIsNone(writes[-1][1]['inflight'])
            self.assertEqual(writes[-1][1]['source_holds'][scope]['exit_code'],255)
            inventory.assert_not_called()

    def test_untyped_post_admission_failure_keeps_intent(self):
        scope,record,_=self.fixture('staging')
        initial={'contract':dispatcher.CONTRACT,'last_scope':None,'inflight':None}
        writes=[]
        with tempfile.TemporaryDirectory() as d:
            root=Path(d)
            with fixture_root_metadata(root),patch.object(dispatcher,'ROOT',root),patch.object(dispatcher,'LOCK',root/'browser.lock'),patch.object(dispatcher,'exclusive_run',return_value=nullcontext()),patch.object(dispatcher,'read_state',return_value=initial),patch.object(dispatcher,'catalogue',return_value={scope:record}),patch.object(dispatcher.subprocess,'run',return_value=SimpleNamespace(returncode=0)),patch.object(dispatcher,'atomic_json',side_effect=lambda p,v,**kw:writes.append(copy.deepcopy(v))),patch.object(dispatcher,'run',side_effect=RuntimeError('post-browser snapshot unavailable')):
                with self.assertRaisesRegex(RuntimeError,'post-browser'):dispatcher.dispatch([scope],2)
            self.assertEqual(len(writes),1)
            self.assertEqual(writes[0]['inflight']['target'],scope)

    def test_dispatch_rejects_nonroot_or_nonprivate_fixture_before_execution(self):
        scope,record,_=self.fixture('staging')
        with tempfile.TemporaryDirectory() as d:
            root=Path(d)
            for uid,mode in ((65534,0o700),(0,0o755)):
                with self.subTest(uid=uid,mode=mode),fixture_root_metadata(root,uid=uid,mode=mode),patch.object(dispatcher,'ROOT',root),patch.object(dispatcher,'exclusive_run') as locked,patch.object(dispatcher,'run') as run:
                    with self.assertRaisesRegex(ValueError,'PRIVATE_ASSET_SCHEDULER_ROOT_REQUIRED'):
                        dispatcher.dispatch([scope],2)
                    locked.assert_not_called()
                    run.assert_not_called()

    def test_explicit_source_hold_recovery_preserves_other_holds_and_rotation(self):
        scope,record,live=self.fixture('staging');other,other_record,_=self.fixture('production')
        hold={'started_at':123,'reason':'INITIAL_SOURCE_READ_FAILED','exit_code':255}
        initial={'contract':dispatcher.CONTRACT,'last_scope':other,'inflight':None,'source_holds':{scope:hold,other:dict(hold,started_at=124)}}
        writes=[]
        with tempfile.TemporaryDirectory() as d:
            root=Path(d);lock=root/'browser.lock';lock.touch()
            with fixture_root_metadata(root),patch.object(dispatcher,'ROOT',root),patch.object(dispatcher,'LOCK',lock),patch.object(dispatcher,'exclusive_run',return_value=nullcontext()),patch.object(dispatcher,'read_state',return_value=initial),patch.object(dispatcher,'catalogue',return_value={scope:record,other:other_record}),patch.object(dispatcher,'read_hold_receipt',return_value='a'*64),patch.object(dispatcher.os,'getloadavg',return_value=(1,1,1)),patch.object(dispatcher.subprocess,'run',return_value=SimpleNamespace(returncode=0)),patch.object(dispatcher,'atomic_json',side_effect=lambda p,v,**kw:writes.append((p.name,copy.deepcopy(v)))),patch.object(dispatcher,'snapshot',return_value=dict(live,scope=scope)) as read,patch.object(dispatcher,'run') as browser:
                result=dispatcher.recover_source_hold(scope,123)
            read.assert_called_once_with(scope);browser.assert_not_called()
            self.assertTrue(result['hold_released']);self.assertFalse(result['certificate_issued'])
            self.assertEqual(writes[0][1]['state'],'source_verified_hold_release_ready')
            self.assertEqual(writes[1],('state.json',dict(initial,source_holds={other:dict(hold,started_at=124)})))
            self.assertIn(scope,initial['source_holds'])

    def test_source_hold_recovery_refuses_uncertainty_and_failed_read(self):
        scope,record,_=self.fixture('staging');hold={'started_at':123,'reason':'INITIAL_SOURCE_READ_FAILED','exit_code':255}
        initial={'contract':dispatcher.CONTRACT,'last_scope':None,'inflight':None,'source_holds':{scope:hold}}
        writes=[]
        with tempfile.TemporaryDirectory() as d:
            root=Path(d);lock=root/'browser.lock';lock.touch()
            with fixture_root_metadata(root),patch.object(dispatcher,'ROOT',root),patch.object(dispatcher,'LOCK',lock),patch.object(dispatcher,'exclusive_run',return_value=nullcontext()),patch.object(dispatcher,'read_state',return_value=initial),patch.object(dispatcher,'catalogue',return_value={scope:record}),patch.object(dispatcher,'read_hold_receipt',return_value='a'*64),patch.object(dispatcher.os,'getloadavg',return_value=(1,1,1)),patch.object(dispatcher.subprocess,'run',return_value=SimpleNamespace(returncode=0)),patch.object(dispatcher,'atomic_json',side_effect=lambda p,v,**kw:writes.append((p.name,copy.deepcopy(v)))),patch.object(dispatcher,'snapshot',side_effect=RuntimeError('private source failure')) as read:
                with self.assertRaisesRegex(ValueError,'EXPECTED_HOLD_CHANGED'):dispatcher.recover_source_hold(scope,124)
                initial['inflight']={'target':scope,'started_at':125}
                self.assertEqual(dispatcher.recover_source_hold(scope,123)['state'],'hold_uncertain_dispatch')
                read.assert_not_called();initial['inflight']=None
                result=dispatcher.recover_source_hold(scope,123)
            self.assertEqual(result['state'],'source_review_required');self.assertFalse(result['hold_released'])
            self.assertEqual(len(writes),1);self.assertNotEqual(writes[0][0],'state.json')
            self.assertNotIn('private source failure',json.dumps(result));self.assertEqual(initial['source_holds'][scope],hold)

    def test_source_hold_receipt_requires_exact_private_failure_evidence(self):
        scope,_,_=self.fixture('staging');hold={'started_at':123,'reason':'INITIAL_SOURCE_READ_FAILED','exit_code':255}
        receipt=dispatcher.initial_failure_receipt({'contract':dispatcher.CONTRACT,'target':scope,'certificate_issued':False,'publication_authorized':False},
            {'target':scope,'started_at':123},worker.InitialSourceUnavailable(scope,hold['reason'],255))
        with tempfile.TemporaryDirectory() as d:
            root=Path(d);directory=root/'receipts';directory.mkdir(mode=0o700);p=directory/'123.json'
            original=os.fstat
            def fixture_fstat(fd):
                fields=list(original(fd));fields[4]=0;return os.stat_result(fields)
            with fixture_root_metadata(directory),patch.object(dispatcher.os,'fstat',side_effect=fixture_fstat):
                for row in (receipt,dict(receipt,target='other:staging'),dict(receipt,browser_execution_performed=True),dict(receipt,source_failure={'phase':'post_snapshot','reason':hold['reason'],'exit_code':255})):
                    raw=json.dumps(row).encode();p.write_bytes(raw);p.chmod(0o600)
                    if row==receipt:self.assertEqual(dispatcher.read_hold_receipt(root,scope,hold),hashlib.sha256(raw).hexdigest())
                    else:
                        with self.assertRaisesRegex(ValueError,'RECEIPT_UNBOUND'):dispatcher.read_hold_receipt(root,scope,hold)
                p.chmod(0o644)
                with self.assertRaisesRegex(ValueError,'NOT_PRIVATE'):dispatcher.read_hold_receipt(root,scope,hold)
                p.unlink();p.symlink_to(root/'nonexistent')
                with self.assertRaises(OSError):dispatcher.read_hold_receipt(root,scope,hold)

    def test_failure_receipt_rejects_cross_scope(self):
        a,_,_=self.fixture('staging')
        with self.assertRaisesRegex(ValueError,'UNBOUND'):
            dispatcher.initial_failure_receipt({'target':a},{'target':a,'started_at':123},
                worker.InitialSourceUnavailable('other:staging','INITIAL_SOURCE_READ_FAILED',255))

    def test_wrong_registry_or_identity_never_observed(self):
        scope,rec,live=self.fixture('production')
        rec.transport_ready=False
        with patch.object(worker,'catalogue',return_value={scope:rec}),patch.object(worker,'census') as read:
            with self.assertRaises(ValueError):worker.snapshot(scope)
            read.assert_not_called()
        rec.transport_ready=True;live['identity']['uuid']='other'
        with patch.object(worker,'catalogue',return_value={scope:rec}),patch.object(worker,'census',return_value=live):
            with self.assertRaisesRegex(ValueError,'IDENTITY_MISMATCH'):worker.snapshot(scope)

    def test_registry_change_during_snapshot_rejected(self):
        scope,rec,live=self.fixture('production')
        other=copy.copy(rec);other.site_uuid='changed'
        with patch.object(worker,'catalogue',side_effect=[{scope:rec},{scope:other}]),patch.object(worker,'census',return_value=live):
            with self.assertRaisesRegex(ValueError,'REGISTRATION_CHANGED'):worker.snapshot(scope)

    def test_service_config_is_explicit_environment_neutral_and_bounded(self):
        scopes=['fixture:'+e for e in ('staging','production','development','local')]
        config={'contract':service.CONTRACT,'scopes':scopes,'limit':2}
        self.assertEqual(service.parse_config(config),(scopes,2))
        for bad in (dict(config,scopes=[]),dict(config,scopes=['fixture:staging']*2),
                    dict(config,scopes=['fixture:unknown']),dict(config,limit=True),dict(config,limit=5)):
            with self.assertRaises(ValueError):service.parse_config(bad)
        with patch.object(service,'catalogue',return_value={}),patch.object(service,'read_state',return_value={}),patch.object(service,'review',return_value={'state':'ready'}) as preview,patch.object(service,'dispatch') as run:
            self.assertEqual(service.execute((scopes,2)),{'state':'ready'})
            preview.assert_called_once()
            run.assert_not_called()
            service.execute((scopes,2),apply=True)
            run.assert_called_once_with(scopes,2,service_cycle=True)

    def test_route_inventory_uses_current_scope_and_no_admission(self):
        scope,rec,live=self.fixture('staging');records={scope:rec}
        with patch.object(dispatcher,'snapshot',return_value=dict(live,scope=scope)),patch.object(dispatcher,'catalogue',return_value=records),patch.object(dispatcher,'private_observation',return_value=None):
            result=dispatcher.route_inventory(scope,records)
        self.assertEqual(result['scope'],scope)
        self.assertFalse(result['queue_modified'])
        self.assertEqual(result['eligible_routes'],0)
        self.assertEqual([r['path'] for r in result['routes']],['/public/'])

    def test_explicit_preview_is_inert_and_uncertainty_holds(self):
        scopes=[];records={}
        for env in ('staging','production','development','local'):
            scope,rec,_=self.fixture(env);scopes.append(scope);records[scope]=rec
        state={'contract':dispatcher.CONTRACT,'last_scope':None,'inflight':None}
        row=dispatcher.review(records,['fixture:production'],state)
        self.assertEqual(row['target'],'fixture:production')
        self.assertFalse(row['execution_performed'])
        self.assertFalse(row['publication_authorized'])
        self.assertEqual(dispatcher.review(records,[],state)['state'],'inventory')
        state['inflight']={'target':'fixture:production'}
        self.assertEqual(dispatcher.review(records,scopes,state)['state'],'hold_uncertain_dispatch')

if __name__=='__main__':unittest.main()
