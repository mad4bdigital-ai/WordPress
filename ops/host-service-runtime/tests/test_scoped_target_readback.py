import importlib.util
import json
import pathlib
import subprocess
import sys
import types
import unittest
from unittest.mock import patch

ROOT = pathlib.Path(__file__).resolve().parents[3]

def load(name, path):
    spec = importlib.util.spec_from_file_location(name, path)
    module = importlib.util.module_from_spec(spec)
    spec.loader.exec_module(module)
    return module

with patch.dict(sys.modules, {'central_staging_container': types.SimpleNamespace(resolve_container=lambda: 'central-fixture')}):
    READ = load('readback_fixture', ROOT/'ops/host-service-runtime/bin/company-plugin-target-readback.py')
with patch.dict(sys.modules, {'central_staging_container': types.SimpleNamespace(resolve_container=lambda: 'central-fixture')}):
    PUBLISH = load('publisher_fixture', ROOT/'ops/host-service-runtime/bin/company-plugin-target-readback-publish.py')
REFRESH = load('refresh_fixture', ROOT/'ops/company-reconcile/price-presentation-v1/company-reconcile-inventory-refresh-v1.py')
EXTERNAL = load('external_provider_fixture', ROOT/'ops/host-service-runtime/bin/company-native-external-enrollment-readback.py')

class ScopedReadbackTests(unittest.TestCase):
    def test_external_provider_observation_exact_identity_only(self):
        site={'company_id':'fixture-company','environment':'staging','origin':'https://fixture.test'}
        uuid='11111111-1111-4111-8111-111111111111'
        central={'site_uuid':uuid,'profile_digest':'a'*64}
        scope={'contract':'mad4b.provider-observation-scope.v1','state':'EXACT_PROFILE_OBSERVED',
               'site_uuid':uuid,'canonical_origin':site['origin'],'environment':'staging',
               'profile_digest':'a'*64,'read_only':True,'authorizing':False,'mutation_performed':False}
        inv={'contract':'mad4b.provider-compatibility-certification.v1','read_only':True,'authorizing':False,
             'providers':{},'provider_count':0,'catalog_digest':'b'*64,'observation_scope':scope}
        remote={'site_profile_uuid':uuid,'site_profile_origin':site['origin'],'site_profile_environment':'staging',
                'home':site['origin'],'siteurl':site['origin'],'wordpress_environment':'staging',
                'provider_compatibility_inventory':inv,'provider_compatibility_observed_epoch':1000}
        obs=EXTERNAL.provider_observation(site,central,remote,True,now=1001)
        self.assertEqual(obs['transport'],'pinned_ssh_wpcli')
        self.assertFalse(obs['authorizing'])
        self.assertIsNone(EXTERNAL.provider_observation(site,central,remote,False,now=1001))
        self.assertIsNone(EXTERNAL.provider_observation(site,central,remote,True,now=4601))
        self.assertIsNone(EXTERNAL.provider_observation(site,dict(central,profile_digest=None),remote,True,now=1001))
        self.assertIsNone(EXTERNAL.provider_observation(site,central,dict(remote,site_profile_uuid='other'),True,now=1001))
        self.assertIsNone(EXTERNAL.provider_observation(site,central,dict(remote,provider_compatibility_inventory=None),True,now=1001))
    def test_external_publisher_independent_of_legacy_or_missing_local_reader(self):
        from unittest.mock import Mock
        loader=Mock(side_effect=AssertionError('local reader must not load'))
        record={'contract':'mad4b.external-native-principal-observations.v1','observations':[]}
        self.assertEqual(PUBLISH.select_observation(['--publish-external-observations'],
            load_reader=loader,read_external=lambda:record),('external',record))
        loader.assert_not_called()
    def test_old_local_reader_never_invoked_for_scoped_discovery_or_publish(self):
        from unittest.mock import Mock
        old=types.SimpleNamespace(inspect=Mock())
        for argv in (['--list-scopes'],['--company','fixture-company','--environment','staging'],[]):
            with self.assertRaisesRegex(RuntimeError,'SCOPED_TARGET_READER_VERSION_UNSUPPORTED'):
                PUBLISH.select_observation(argv,load_reader=lambda:old)
        old.inspect.assert_not_called()
    def test_new_local_reader_preserves_exact_scope(self):
        from unittest.mock import Mock
        record={'production_mutated':False,'original_305_issued':False,'target_identity_verified':True,'coolify_runtime_verified':True}
        reader=types.SimpleNamespace(scope_args=READ.scope_args,inspect=Mock(return_value=record))
        self.assertEqual(PUBLISH.select_observation(['--company','fixture-company','--environment','staging'],
            load_reader=lambda:reader),('local',record))
        reader.inspect.assert_called_once_with('fixture-company','staging')
    def test_legacy_publisher_not_executed_with_new_flags(self):
        from unittest.mock import Mock
        with patch.object(REFRESH,'readback_interfaces',return_value=frozenset()), patch.object(REFRESH.subprocess,'run') as run:
            self.assertIsNone(REFRESH.discover_plugin_readback_scopes())
            self.assertEqual(REFRESH.collect_plugin_readbacks([('fixture-company','staging')])[0]['state'],'READBACK_INTERFACE_NOT_OBSERVED')
            self.assertEqual(REFRESH.observe_external_publication()['reason'],'READBACK_INTERFACE_NOT_OBSERVED')
            run.assert_not_called()
    def test_declared_interface_read_without_execution(self):
        import tempfile
        with tempfile.TemporaryDirectory() as td:
            p=pathlib.Path(td)/'publisher.py'
            p.write_text('raise RuntimeError("must not execute")')
            self.assertEqual(REFRESH.readback_interfaces(p),frozenset())
            p.write_text('READBACK_INTERFACE_V1=("external_observations",)\nraise RuntimeError("must not execute")')
            self.assertEqual(REFRESH.readback_interfaces(p),frozenset({'external_observations'}))
            p.write_text('READBACK_INTERFACE_V1=("external_observations","external_observations")')
            self.assertEqual(REFRESH.readback_interfaces(p),frozenset())
        self.assertEqual(REFRESH.readback_interfaces(ROOT/'ops/host-service-runtime/bin/company-plugin-target-readback-publish.py'),frozenset(PUBLISH.READBACK_INTERFACE_V1))
    def test_external_only_interface_independent_of_local(self):
        from unittest.mock import Mock
        reply={'state':'EXTERNAL_OBSERVATIONS_PUBLISHED','accepted':2,'tenant_mutated':False,'authorizing':False}
        run=Mock(return_value=subprocess.CompletedProcess([],0,json.dumps(reply),''))
        with patch.object(REFRESH,'readback_interfaces',return_value=frozenset({'external_observations'})):
            self.assertIsNone(REFRESH.discover_plugin_readback_scopes())
            self.assertEqual(REFRESH.observe_external_publication(runner=run),reply)
            run.assert_called_once()
            provider_reply=dict(reply,accepted=0,provider_accepted=3)
            run.return_value=subprocess.CompletedProcess([],0,json.dumps(provider_reply),'')
            self.assertEqual(REFRESH.observe_external_publication(runner=run),provider_reply)
            for bad in [dict(reply,authorizing=True),dict(reply,accepted=-1),dict(reply,accepted=True),
                        dict(reply,provider_accepted=-1),dict(reply,provider_accepted=True),
                        dict(reply,provider_accepted=31),dict(reply,provider_accepted="3"),[]]:
                run.return_value=subprocess.CompletedProcess([],0,json.dumps(bad),'')
                self.assertEqual(REFRESH.observe_external_publication(runner=run)['state'],'EXTERNAL_OBSERVATIONS_DEFERRED')
            run.side_effect=subprocess.TimeoutExpired('fixture',60)
            self.assertEqual(REFRESH.observe_external_publication(runner=run)['state'],'EXTERNAL_OBSERVATIONS_DEFERRED')
    def test_explicit_scope_and_legacy(self):
        self.assertEqual(READ.scope_args([]), ('wayfatours','production'))
        self.assertEqual(READ.scope_args(['--company','fixture-company','--environment','staging']), ('fixture-company','staging'))
        self.assertIn('$company="fixture-company";$environment="staging";', READ.plan_code('fixture-company','staging'))

    def test_invalid_scope_rejected(self):
        for company, env in [('bad:name','production'), ('fixture-company','unknown'), (None,'staging')]:
            with self.assertRaises(RuntimeError):
                READ.plan_code(company,env)

    def test_plan_scope_mismatch_rejected_before_target_discovery(self):
        plan={'contract':'mad4b.company-plugin-sync-plan.v1','company':'other-company','environment':'staging','plan_hash':'a'*64}
        with patch.object(READ,'cli',return_value=plan):
            with self.assertRaisesRegex(RuntimeError,'CENTRAL_PLAN_IDENTITY_NOT_VERIFIED'):
                READ.inspect('fixture-company','staging')

    def test_solution_inventory_keeps_exact_target_readback(self):
        plan={'contract':'mad4b.company-plugin-sync-plan.v1','company':'fixture-company','environment':'staging',
              'plan_hash':'a'*64,'origin':'https://fixture.test','site_uuid':'fixture-site','portable_plugins':[]}
        inventory={'contract':'mad4b.managed-solution-runtime-inventory.v1','state':'catalog_unavailable','solutions':[],'authorizing':False}
        target={'origin':plan['origin'],'site_uuid':plan['site_uuid'],'environment':'staging','configured':True,
                'origin_match':True,'deployment_binding_match':True,'environment_match':True,
                'active_plugins':[],'managed_solution_inventory':inventory,'managed_solution_observed_epoch':123}
        provider=types.SimpleNamespace(discover=lambda origin,uuid:'target-fixture')
        with patch.object(READ,'cli',side_effect=[plan,target]) as cli, patch.object(READ,'runtime_provider',return_value=provider):
            result=READ.inspect('fixture-company','staging')
        self.assertEqual(result['managed_solution_inventory'],inventory)
        self.assertEqual(result['managed_solution_observed_epoch'],123)
        self.assertIn('managed_solution_inventory',cli.call_args_list[1].args[0][-1])
        self.assertFalse(result['production_mutated'])
        self.assertIsNone(result['provider_compatibility_inventory'])
        self.assertIsNone(result['provider_compatibility_observed_epoch'])
        compat={'contract':'mad4b.provider-compatibility-certification.v1','providers':{}}
        target.update(provider_compatibility_inventory=compat,provider_compatibility_observed_epoch=456)
        with patch.object(READ,'cli',side_effect=[plan,target]) as cli, patch.object(READ,'runtime_provider',return_value=provider):
            result=READ.inspect('fixture-company','staging')
        self.assertEqual(result['provider_compatibility_inventory'],compat)
        self.assertEqual(result['provider_compatibility_observed_epoch'],456)
        self.assertIn('provider_compatibility_inventory',cli.call_args_list[1].args[0][-1])

    def test_refresh_uses_exact_scope_and_does_not_relabel_reply(self):
        pairs=[('first-company','production'),('second-company','staging')]
        replies=[
            subprocess.CompletedProcess([],0,json.dumps({'state':'SCOPED_TARGET_READBACK_PUBLISHED','company':'first-company','environment':'production','tenant_mutated':False,'original_313_certified':False}), ''),
            subprocess.CompletedProcess([],0,json.dumps({'state':'SCOPED_TARGET_READBACK_PUBLISHED','company':'first-company','environment':'production','tenant_mutated':False,'original_313_certified':False}), ''),
        ]
        with patch.object(REFRESH,'readback_interfaces',return_value=frozenset(PUBLISH.READBACK_INTERFACE_V1)), patch.object(REFRESH.subprocess,'run',side_effect=replies) as run:
            rows=REFRESH.collect_plugin_readbacks(pairs)
        self.assertEqual([x['state'] for x in rows],['LIVE_WPCLI_INVENTORY_PUBLISHED','READBACK_DEFERRED'])
        self.assertEqual(run.call_args_list[1].args[0][-4:],['--company','second-company','--environment','staging'])

    def test_discovery_uses_original_host_binding_not_distribution_policy(self):
        rows=[{'company':'first-company','environment':'production','site_uuid':'first','canonical_origin':'https://first.test'},
              {'company':'second-company','environment':'staging','site_uuid':'second','canonical_origin':'https://second.test'},
              {'company':'third-company','environment':'production','site_uuid':'third','canonical_origin':'https://third.test'}]
        provider=types.SimpleNamespace(original_scope=lambda origin,uuid: {
            'first':('first-company','production'),'second':('second-company','staging'),
            'third':('other-company','production')}[uuid])
        with patch.object(READ,'cli',return_value={'state':'CENTRAL_REGISTRY_PLAN_SCOPES','targets':rows}), patch.object(READ,'runtime_provider',return_value=provider):
            result=READ.observation_scopes()
        self.assertEqual([r['state'] for r in result['targets']],['HOST_BINDING_MATCHED','HOST_BINDING_MATCHED','HOST_BINDING_NOT_OBSERVED'])
        self.assertFalse(result['authorizing'])

    def test_refresh_discovery_rejects_duplicate_scopes(self):
        row={'company':'first-company','environment':'production','state':'HOST_BINDING_MATCHED'}
        data={'state':'SCOPED_OBSERVATION_DISCOVERY','read_only':True,'authorizing':False,'targets':[row,row]}
        with patch.object(REFRESH,'readback_interfaces',return_value=frozenset(PUBLISH.READBACK_INTERFACE_V1)),patch.object(REFRESH.subprocess,'run',return_value=subprocess.CompletedProcess([],0,json.dumps(data),'')):
            self.assertIsNone(REFRESH.discover_plugin_readback_scopes())

    def test_refresh_discovery_accepts_independent_scopes(self):
        rows=[{'company':'first-company','environment':'production','state':'HOST_BINDING_MATCHED'},
              {'company':'second-company','environment':'staging','state':'HOST_BINDING_NOT_OBSERVED'}]
        data={'state':'SCOPED_OBSERVATION_DISCOVERY','read_only':True,'authorizing':False,'targets':rows}
        with patch.object(REFRESH,'readback_interfaces',return_value=frozenset(PUBLISH.READBACK_INTERFACE_V1)),patch.object(REFRESH.subprocess,'run',return_value=subprocess.CompletedProcess([],0,json.dumps(data),'')):
            self.assertEqual(REFRESH.discover_plugin_readback_scopes(),rows)

    def test_refresh_isolates_failed_scope(self):
        pairs=[('first-company','production'),('second-company','staging')]
        replies=[subprocess.TimeoutExpired('fixture',85), subprocess.CompletedProcess([],0,json.dumps({'state':'SCOPED_TARGET_READBACK_PUBLISHED','company':'second-company','environment':'staging','tenant_mutated':False,'original_313_certified':False}), '')]
        with patch.object(REFRESH,'readback_interfaces',return_value=frozenset(PUBLISH.READBACK_INTERFACE_V1)), patch.object(REFRESH.subprocess,'run',side_effect=replies):
            rows=REFRESH.collect_plugin_readbacks(pairs)
        self.assertEqual([x['state'] for x in rows],['READBACK_DEFERRED','LIVE_WPCLI_INVENTORY_PUBLISHED'])

if __name__=='__main__':
    unittest.main()
