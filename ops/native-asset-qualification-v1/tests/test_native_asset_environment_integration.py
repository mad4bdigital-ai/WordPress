import copy,hashlib,json,sys,unittest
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
