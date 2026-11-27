"""FAORE dynamic central selection, observer and broker regression contracts."""
import json
import sys
import unittest
from unittest.mock import patch
from types import SimpleNamespace
from pathlib import Path

sys.path.insert(0, str(Path(__file__).resolve().parents[1]))
import stdio_scope
import stdio_routing
import stdio_probe_auto
import broker_313_readiness

SITE='e5e64bca-ed62-48d2-b2b3-dff693cd702a'
ORIGIN='https://tours.dev.mad4b.com'


def profile(environment='staging', origin=ORIGIN, valid=True):
    return dict(contract='mad4b.site-profile.v2', company_manager_loaded=True, site_uuid=SITE,
                canonical_origin=origin, siteurl=origin, environment=environment,
                configured=valid, origin_match=True,
                environment_match=True, deployment_binding_match=True)


def binding(name):
    return lambda environment: {'provider_locator':name,'site_uuid':SITE,
                                'canonical_origin':ORIGIN}


def fake_inventory(names, rows, inactive=(), calls=None, labels=None):
    def runner(args, **kwargs):
        if calls is not None: calls.append(args)
        if args[:2] == ['docker', 'ps']:
            return '\n'.join(names)
        if args[:2] == ['/usr/bin/docker','inspect']:
            return labels if labels is not None else args[-1].removeprefix('php-')+' php running'
        container=args[4]
        if args[-2] == 'eval':
            return json.dumps(dict(rows[container],
                                   company_manager_loaded=container not in inactive))
        raise AssertionError(args)
    return runner


class ScopeTests(unittest.TestCase):
    def test_unique_staging_runtime(self):
        calls=[]
        runner=fake_inventory(['php-prod','php-stage'],{
            'php-prod':profile('production'),'php-stage':profile()},calls=calls)
        result=stdio_scope.central_target(runner=runner,binding_reader=binding('php-stage'))
        self.assertEqual(result['container'],'php-stage')
        self.assertEqual([a[4] for a in calls if a[:2]==['docker','exec']],['php-stage'])

    def test_duplicate_is_refused(self):
        runner=fake_inventory(['php-first','php-first'],{'php-first':profile()})
        with self.assertRaisesRegex(RuntimeError,'ENROLLED_CENTRAL_CONTAINER_NOT_RUNNING'):
            stdio_scope.central_target(runner=runner,binding_reader=binding('php-first'))

    def test_missing_binding_does_not_probe_other_containers(self):
        calls=[]
        runner=fake_inventory(['php-foreign'],{'php-foreign':profile()},calls=calls)
        with self.assertRaisesRegex(RuntimeError,'ENROLLED_CENTRAL_CONTAINER_NOT_RUNNING'):
            stdio_scope.central_target(runner=runner,binding_reader=binding('php-stage'))
        self.assertEqual(len(calls),1)

    def test_container_label_drift_is_refused(self):
        runner=fake_inventory(['php-stage'],{'php-stage':profile()},labels='foreign php running')
        with self.assertRaisesRegex(RuntimeError,'CENTRAL_COOLIFY_CONTAINER_LABEL_DRIFT'):
            stdio_scope.central_target(runner=runner,binding_reader=binding('php-stage'))

    def test_inactive_manager_is_refused(self):
        runner=fake_inventory(['php-foreign'],{'php-foreign':profile()},
                              inactive={'php-foreign'})
        with self.assertRaisesRegex(RuntimeError,'PROFILE_BINDING_MISMATCH'):
            stdio_scope.central_target(runner=runner,binding_reader=binding('php-foreign'))

    def test_invalid_site_profile_is_refused(self):
        for value in [profile('production'),profile(valid=False),
                      profile(origin='http://example.com'),
                      dict(profile(),site_uuid='not-a-uuid'),
                      dict(profile(),site_uuid='a3a7cc36-db7e-4a14-8456-b41857def05c'),
                      profile(origin='https://foreign.example'),
                      dict(profile(),deployment_binding_match=False)]:
            with self.subTest(value=value):
                runner=fake_inventory(['php-test'],{'php-test':value})
                with self.assertRaisesRegex(RuntimeError,'PROFILE_BINDING_MISMATCH'):
                    stdio_scope.central_target(runner=runner,binding_reader=binding('php-test'))

    def test_unknown_environment_is_refused(self):
        with self.assertRaises(ValueError):
            stdio_scope.central_target('other')

    def test_probe_only_calls_existing_canary_and_does_not_grant_write(self):
        calls=[]
        def execute(uuid,origin,environment,*,target):
            calls.append((uuid,origin,environment,target(uuid,origin,environment)))
            return {'state':'READ_PROBE_RECORDED','authorization_granted':False}
        result=stdio_probe_auto.run_dynamic(
            discover=lambda env: {'site_uuid':SITE,'canonical_origin':ORIGIN,
                                  'environment':env,'container':'php-stage'},
            execute=execute)
        self.assertEqual(calls,[(SITE,ORIGIN,'staging','php-stage')])
        self.assertFalse(result['authorization_granted'])
        self.assertFalse(result['original_313_verified'])

    def test_default_probe_reuses_original_enrolled_target(self):
        from types import ModuleType
        from unittest.mock import Mock
        module=ModuleType('wpcli_dynamic_actor')
        target={'site_uuid':SITE,'canonical_origin':ORIGIN,
                'environment':'staging','container':'php-stage'}
        discover=Mock(return_value=target)
        module.enrolled_target=Mock(side_effect=lambda *,discover:discover('staging'))
        module.resolve_actor=Mock(side_effect=lambda *,target_resolver:
                                  7 if target_resolver()==target else 0)
        def execute(uuid,origin,environment,*,target,actor_resolver):
            self.assertEqual(target(uuid,origin,environment),'php-stage')
            self.assertEqual(actor_resolver(),7)
            return {'state':'READ_PROBE_RECORDED','authorization_granted':False}
        with patch.dict(sys.modules,{'wpcli_dynamic_actor':module}), \
             patch.object(sys,'path',list(sys.path)), \
             patch.object(stdio_probe_auto,'run_once',side_effect=execute):
            result=stdio_probe_auto.run_dynamic(discover=discover)
        discover.assert_called_once_with('staging')
        module.enrolled_target.assert_called_once_with(discover=discover)
        module.resolve_actor.assert_called_once()
        self.assertFalse(result['authorization_granted'])
        self.assertFalse(result['original_313_verified'])

    def test_default_probe_scope_denial_stops_before_read(self):
        from types import ModuleType
        from unittest.mock import Mock
        module=ModuleType('wpcli_dynamic_actor')
        module.enrolled_target=Mock(side_effect=RuntimeError('HOST_SCOPE_SITE_PROFILE_MISMATCH'))
        module.resolve_actor=Mock()
        with patch.dict(sys.modules,{'wpcli_dynamic_actor':module}), \
             patch.object(sys,'path',list(sys.path)), \
             patch.object(stdio_probe_auto,'run_once') as execute:
            with self.assertRaisesRegex(RuntimeError,'HOST_SCOPE_SITE_PROFILE_MISMATCH'):
                stdio_probe_auto.run_dynamic()
        execute.assert_not_called()
        module.resolve_actor.assert_not_called()

    def test_probe_uses_exact_scope(self):
        captured=[]
        def execute(uuid,origin,environment,*,target):
            with self.assertRaisesRegex(RuntimeError,'SCOPE_CHANGED'):
                target('foreign-site',origin,environment)
            captured.append(True)
            return {'state':'READ_PROBE_RECORDED'}
        stdio_probe_auto.run_dynamic(
            discover=lambda env: {'site_uuid':SITE,'canonical_origin':ORIGIN,
                                  'environment':env,'container':'php-stage'},
            execute=execute)
        self.assertTrue(captured)


    def test_central_busy_is_not_missing_identity(self):
        attempts=[]
        def runner(args, **kwargs):
            if args[:2] == ['docker', 'ps']:
                return 'php-live'
            if args[:2] == ['/usr/bin/docker','inspect']:
                return 'live php running'
            attempts.append(args)
            raise RuntimeError('CENTRAL_WORDPRESS_BUSY')
        with patch.object(stdio_scope.time,'sleep') as sleep:
            with self.assertRaisesRegex(RuntimeError,'CENTRAL_WORDPRESS_BUSY'):
                stdio_scope.central_target(runner=runner,binding_reader=binding('php-live'))
        self.assertEqual(len(attempts),3)
        self.assertEqual([c.args[0] for c in sleep.call_args_list],[1,2])

    def test_central_busy_retries_exact_target_once(self):
        attempts=[]
        def runner(args, **kwargs):
            if args[:2] == ['docker','ps']:
                return 'php-live'
            if args[:2] == ['/usr/bin/docker','inspect']:
                return 'live php running'
            attempts.append(args[4])
            if len(attempts)==1:
                raise RuntimeError('CENTRAL_WORDPRESS_BUSY')
            return json.dumps(profile())
        with patch.object(stdio_scope.time,'sleep'):
            self.assertEqual(stdio_scope.central_target(runner=runner,
                 binding_reader=binding('php-live'))['container'],'php-live')
        self.assertEqual(attempts,['php-live','php-live'])

    def test_busy_retries_share_one_wordpress_budget(self):
        ticks=[0]
        budgets=[]
        def runner(args, **kwargs):
            if args[:2] == ['docker','ps']:
                return 'php-live'
            if args[:2] == ['/usr/bin/docker','inspect']:
                return 'live php running'
            budgets.append(kwargs['timeout'])
            ticks[0]+=40
            raise RuntimeError('CENTRAL_WORDPRESS_BUSY')
        with patch.object(stdio_scope.time,'monotonic',side_effect=lambda:ticks[0]), \
             patch.object(stdio_scope.time,'sleep',side_effect=lambda n:ticks.__setitem__(0,ticks[0]+n)):
            with self.assertRaisesRegex(RuntimeError,'CENTRAL_WORDPRESS_BUSY'):
                stdio_scope.central_target(runner=runner,binding_reader=binding('php-live'))
        self.assertEqual(budgets,[45,4])

    def test_exhausted_budget_does_not_launch_second_bootstrap(self):
        ticks=[0]
        calls=[]
        def runner(args, **kwargs):
            if args[:2] == ['docker','ps']:
                return 'php-live'
            if args[:2] == ['/usr/bin/docker','inspect']:
                return 'live php running'
            calls.append(kwargs['timeout'])
            ticks[0]+=44
            raise RuntimeError('CENTRAL_WORDPRESS_BUSY')
        with patch.object(stdio_scope.time,'monotonic',side_effect=lambda:ticks[0]), \
             patch.object(stdio_scope.time,'sleep') as sleep:
            with self.assertRaisesRegex(RuntimeError,'CENTRAL_WORDPRESS_BUSY'):
                stdio_scope.central_target(runner=runner,binding_reader=binding('php-live'))
        self.assertEqual(calls,[45])
        sleep.assert_not_called()

    def test_probe_retries_one_recognized_read_slot_busy(self):
        attempts=[]
        reads=[]
        def discover(environment):
            attempts.append(environment)
            return {'site_uuid':SITE,'canonical_origin':ORIGIN,
                    'environment':'staging','container':'php-live'}
        def execute(uuid,origin,environment,*,target):
            reads.append(target(uuid,origin,environment))
            if len(reads)==1:
                raise RuntimeError('MCP_STDIO_READ_SLOT_BUSY')
            return {'state':'READ_PROBE_RECORDED','authorization_granted':False}
        sleeps=[]
        result=stdio_probe_auto.run_dynamic(discover=discover,execute=execute,
                                             sleeper=sleeps.append)
        self.assertEqual(sleeps,[3])
        self.assertEqual(attempts,['staging','staging'])
        self.assertEqual(reads,['php-live','php-live'])
        self.assertEqual(result['state'],'READ_PROBE_RECORDED')

    def test_probe_does_not_repeat_exhausted_discovery(self):
        calls=[]
        def discover(environment):
            calls.append(environment)
            raise RuntimeError('CENTRAL_WORDPRESS_BUSY')
        with patch.object(stdio_probe_auto.time,'sleep') as sleep:
            with self.assertRaisesRegex(RuntimeError,'CENTRAL_WORDPRESS_BUSY'):
                stdio_probe_auto.run_dynamic(discover=discover,execute=lambda *a,**k:None,sleeper=sleep)
        self.assertEqual(calls,['staging'])
        sleep.assert_not_called()

    def test_probe_nonbusy_error_not_retried(self):
        calls=[]
        def discover(environment):
            calls.append(environment)
            raise RuntimeError('CENTRAL_RUNTIME_AMBIGUOUS')
        with self.assertRaisesRegex(RuntimeError,'AMBIGUOUS'):
            stdio_probe_auto.run_dynamic(discover=discover,execute=lambda *a,**k:None,sleeper=lambda n:None)
        self.assertEqual(len(calls),1)

    def test_probe_busy_max_two_attempts(self):
        calls=[]
        def discover(environment):
            return {'site_uuid':SITE,'canonical_origin':ORIGIN,
                    'environment':'staging','container':'php-live'}
        def execute(*args,**kwargs):
            calls.append(1)
            raise RuntimeError('MCP_STDIO_READ_SLOT_BUSY')
        with self.assertRaisesRegex(RuntimeError,'MCP_STDIO_READ_SLOT_BUSY'):
            stdio_probe_auto.run_dynamic(discover=discover,execute=execute,sleeper=lambda n:None)
        self.assertEqual(len(calls),2)


    def test_transport_busy_distinguished_from_other_errors(self):
        failure=SimpleNamespace(returncode=1,stdout='',stderr='STAGING_WPCLI_BUSY: slots full')
        with patch.object(stdio_routing.subprocess,'run',return_value=failure):
            with self.assertRaisesRegex(RuntimeError,'MCP_STDIO_READ_SLOT_BUSY'):
                stdio_routing.run(['wp','mcp-adapter','list'])

    def test_host_scope_busy_distinguished_from_missing_site(self):
        failure=SimpleNamespace(returncode=1,stdout='',stderr='STAGING_WPCLI_BUSY: slots full')
        with patch.object(stdio_scope.subprocess,'run',return_value=failure):
            with self.assertRaisesRegex(RuntimeError,'CENTRAL_WORDPRESS_BUSY'):
                stdio_scope.run(['docker','ps'])


class BrokerTests(unittest.TestCase):
    def fake(self, count=0, claimed=0, correct=True):
        calls=[]
        def runner(args,**kwargs):
            calls.append(args)
            if args[-3:]==['broker','pending','--limit=10']:
                return json.dumps({'contract':'mad4b.central-vps-broker.v1'
                                   if correct else 'wrong','pending':[{}]*count})
            if args[-3:]==['broker-authority','claimed','--limit=10']:
                return json.dumps({'contract':'mad4b.broker-exact-ssh-authority.v1',
                                   'claimed':[{}]*claimed})
            raise AssertionError(args)
        return runner,calls

    def test_pending_and_claimed_not_313(self):
        runner,calls=self.fake(2,1)
        output=broker_313_readiness.inspect(
            discover=lambda env:{'site_uuid':SITE,'container':'php-stage'},
            actor_resolver=lambda:7,runner=runner)
        self.assertEqual(output['pending_original_306'],2)
        self.assertEqual(output['claimed_original_312'],1)
        self.assertFalse(output['original_313_verified'])
        self.assertFalse(output['mutation_performed'])
        self.assertFalse(output['new_jobs_created'])
        self.assertEqual(len(calls),2)

    def test_default_broker_actor_reuses_original_verified_target(self):
        from types import ModuleType
        from unittest.mock import Mock
        module=ModuleType('wpcli_dynamic_actor')
        target={'container':'php-stage','site_uuid':SITE,
                'canonical_origin':ORIGIN,'environment':'staging'}
        discover=Mock(return_value=target)
        module.enrolled_target=Mock(side_effect=lambda *,discover:discover('staging'))
        module.resolve_actor=Mock(side_effect=lambda *,target_resolver:
                                  7 if target_resolver()==target else 0)
        runner,calls=self.fake(2,1)
        with patch.dict(sys.modules,{'wpcli_dynamic_actor':module}), \
             patch.object(sys,'path',list(sys.path)):
            result=broker_313_readiness.inspect(discover=discover,runner=runner)
        discover.assert_called_once_with('staging')
        module.enrolled_target.assert_called_once_with(discover=discover)
        module.resolve_actor.assert_called_once()
        self.assertEqual(len(calls),2)
        self.assertTrue(all(a[4]=='php-stage' for a in calls))
        self.assertFalse(result['mutation_performed'])

    def test_default_broker_scope_denial_stops_before_actor_and_queue(self):
        from types import ModuleType
        from unittest.mock import Mock
        module=ModuleType('wpcli_dynamic_actor')
        module.enrolled_target=Mock(side_effect=RuntimeError('HOST_SCOPE_SITE_PROFILE_MISMATCH'))
        module.resolve_actor=Mock()
        runner,calls=self.fake()
        with patch.dict(sys.modules,{'wpcli_dynamic_actor':module}), \
             patch.object(sys,'path',list(sys.path)):
            with self.assertRaisesRegex(RuntimeError,'HOST_SCOPE_SITE_PROFILE_MISMATCH'):
                broker_313_readiness.inspect(runner=runner)
        module.resolve_actor.assert_not_called()
        self.assertEqual(calls,[])

    def test_invalid_broker_contract_is_refused(self):
        runner,_=self.fake(correct=False)
        with self.assertRaisesRegex(RuntimeError,'CONTRACT_UNVERIFIED'):
            broker_313_readiness.inspect(
                discover=lambda env:{'site_uuid':SITE,'container':'php-stage'},
                actor_resolver=lambda:7,runner=runner)

    def test_invalid_actor_prevents_queue_access(self):
        runner,calls=self.fake()
        with self.assertRaises(ValueError):
            broker_313_readiness.inspect(
                discover=lambda env:{'site_uuid':SITE,'container':'php-stage'},
                actor_resolver=lambda:0,runner=runner)
        self.assertEqual(calls,[])
