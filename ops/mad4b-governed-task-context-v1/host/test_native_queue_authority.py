#!/usr/bin/env python3
"""No-network host authority admission regression. Does not execute any Queue Job."""
import json
import pathlib
import subprocess
import sys
import unittest
from unittest import mock
from types import SimpleNamespace

sys.path.insert(0, str(pathlib.Path(__file__).resolve().parent))
from native_queue_authority import probe

POLICY = {'revoked': False, 'scopes': {
    'tours-central:staging': {'allow_operator': True, 'allow_mutation': True,
        'canonical_origin': 'https://tours.dev.mad4b.com', 'wordpress_actor_user_id': 7}
}}
ID = {
    'authenticated_via': 'verified_wordpress_wpcli',
    'chatgpt_oauth_verified': False,
    'site_origin': 'https://tours.dev.mad4b.com',
    'site_environment': 'staging',
    'actor_wp_user_id': 7,
    'ability': 'mad4b/hub-bulk-list-queue',
}
QUEUE = {
    'contract': 'mad4b.hub.bulk-vps-runner.v1',
    'registered_executor': 'vps_runner',
    'wordpress_queue_execution_allowed': True,
    'queue_authorization_source': 'verified_wpcli_actor_and_native_queue_policy',
    'claim_scope': 'vps_runner_assigned_tasks_only',
    'mcp_client_task_claim_allowed': False,
}


def fake_runner(identity=None, queue=None, first_exit=0, corrupt=False,
                expected_actor=7, container='php-dynamic-name'):
    values = [dict(ID if identity is None else identity),
              dict(QUEUE if queue is None else queue)]
    called = []
    def run(argv, **kwargs):
        assert kwargs.get('capture_output') is True
        assert kwargs.get('text') is True
        assert kwargs.get('check') is False
        if argv[:2] == ['/usr/bin/docker', 'ps']:
            assert 'label=coolify.environmentName=staging' in argv
            assert 'label=coolify.service.subType=application' in argv
            assert 'label=com.docker.compose.service=php' in argv
            return SimpleNamespace(returncode=0, stdout=container + '\n')
        if argv[:4] == ['/usr/bin/docker', 'exec', '-u', 'www-data']:
            if 'option' in argv:
                assert '--skip-plugins' in argv and '--skip-themes' in argv
                return SimpleNamespace(returncode=0,
                    stdout='https://tours.dev.mad4b.com\n')
            assert '--user=' + str(expected_actor) in argv
            assert '--path=/var/www/html' in argv
            assert kwargs.get('timeout') == 15
            called.append(argv[-2:])
            answer = values[len(called)-1]
            return SimpleNamespace(
                returncode=first_exit if len(called)==1 else 0,
                stdout='broken' if corrupt else json.dumps(answer))
        raise AssertionError('unexpected command: ' + repr(argv))
    return run, called


class NativeWordpressQueueAuthorityTest(unittest.TestCase):
    def setUp(self):
        # Unit tests must not consume the VPS production registry.
        binding = dict(company_id='tours-central', site_id='control-plane',
                       environment='staging', canonical_origin=ID['site_origin'],
                       site_uuid='00000000-0000-4000-8000-000000000001',
                       wp_root='/var/www/html', provider='docker_wpcli',
                       provider_locator='fixture')
        patcher = mock.patch('native_queue_authority._registered_target',
                             return_value=((binding, {}), ''))
        patcher.start()
        self.addCleanup(patcher.stop)

    def test_missing_registry_fails_closed(self):
        import native_queue_authority as authority
        with mock.patch.object(authority, '_registered_target',
                               side_effect=FileNotFoundError):
            state = probe(POLICY, runner=lambda *a, **k: self.fail('unexpected transport'))
        self.assertEqual(state['state'], 'WORDPRESS_SITE_BINDING_REGISTRY_UNAVAILABLE')
        self.assertFalse(state['wordpress_queue_execution_allowed'])

    def test_verified_vps_lane_is_admitted_as_diagnostic_only(self):
        runner, calls = fake_runner()
        state = probe(POLICY, runner=runner)
        self.assertTrue(state['wordpress_queue_execution_allowed'])
        self.assertFalse(state['mcp_client_claim_allowed'])
        self.assertFalse(state['execution_performed'])
        self.assertEqual(state['state'], 'VERIFIED_VPS_ASSIGNED_QUEUE_LANE')
        self.assertEqual(state['container_discovered_by'], 'coolify_resource_identity')
        self.assertEqual(calls, [['fallback','queue-list'],['bulk','status']])

    def test_registered_ssh_provider_admits_exact_staging_queue_lane(self):
        import native_queue_authority as authority
        binding = {
            'company_id': 'egypt-tour-gates', 'site_id': 'primary',
            'environment': 'staging',
            'canonical_origin': 'https://staging.egypttourgates.com',
            'site_uuid': 'd745d81f-6fc4-5c6a-99dd-d953c92137bf',
            'wp_root': '/home/site/public_html/staging',
            'provider': 'registry_ssh_wpcli',
            'provider_locator': 'hosting-3:staging',
        }
        host = {'registry_module': '/root/registered-provider.py'}
        policy = {'scopes': {'egypt-tour-gates:staging': {
            'allow_operator': True, 'allow_mutation': True,
            'canonical_origin': binding['canonical_origin'],
            'site_id': 'primary', 'wordpress_actor_user_id': 91}}}
        profile = {'siteurl': binding['canonical_origin'],
                   'home': binding['canonical_origin'],
                   'site_uuid': binding['site_uuid'],
                   'environment': 'staging', 'wp_environment': 'staging'}
        calls = []
        class Provider:
            TARGETS = {'hosting-3:staging': {
                'root': binding['wp_root'], 'site_uuid': binding['site_uuid']}}
            ORIGINS = {'hosting-3:staging': binding['canonical_origin']}
            @staticmethod
            def guard(route):
                calls.append(('guard', route))
            @staticmethod
            def remote(route, command, timeout=45):
                calls.append(('remote', route, command))
                if ' eval ' in (' ' + command + ' '):
                    if '--skip-plugins' not in command:
                        raise AssertionError('identity must skip plugins')
                    return json.dumps(profile)
                if '--skip-plugins' in command:
                    raise AssertionError('native Hub commands require active plugins')
                if 'fallback queue-list' in command:
                    return json.dumps(dict(ID,
                        site_origin=binding['canonical_origin'],
                        site_environment='staging', actor_wp_user_id=91))
                if 'bulk status' in command:
                    return json.dumps(QUEUE)
                raise AssertionError('unexpected SSH command: ' + command)
        with mock.patch.object(authority, '_registered_target',
                               return_value=((binding, host), '')):
            state = probe(policy, company='egypt-tour-gates',
                          ssh_provider_loader=lambda _host: Provider)
        self.assertEqual(state['state'], 'VERIFIED_VPS_ASSIGNED_QUEUE_LANE')
        self.assertEqual(state['provider_route'], 'registered_pinned_ssh')
        self.assertFalse(state['execution_performed'])
        self.assertFalse(state['mcp_client_claim_allowed'])
        self.assertEqual([x[2].split()[-2:] for x in calls
                          if x[0] == 'remote' and ' eval ' not in (' ' + x[2] + ' ')],
                         [['fallback', 'queue-list'], ['bulk', 'status']])

    def test_observed_production_binding_never_reaches_provider(self):
        import native_queue_authority as authority
        policy = {'scopes': {'wayfatours:production': {
            'allow_operator': True, 'allow_mutation': True,
            'canonical_origin': 'https://wayfatours.com',
            'site_id': 'primary', 'wordpress_actor_user_id': 91}}}
        def forbidden(_host):
            raise AssertionError('unenrolled Production must not load provider')
        with mock.patch.object(authority, '_registered_target',
                               return_value=(None, 'WORDPRESS_TARGET_PRINCIPAL_NOT_ENROLLED')):
            state = probe(policy, company='wayfatours',
                          environment='production',
                          ssh_provider_loader=forbidden)
        self.assertEqual(state['state'], 'WORDPRESS_TARGET_PRINCIPAL_NOT_ENROLLED')
        self.assertFalse(state['wordpress_queue_execution_allowed'])

    def test_ambiguous_site_binding_fails_closed_before_provider(self):
        import native_queue_authority as authority
        policy = {'scopes': {'wayfatours:staging': {
            'allow_operator': True, 'allow_mutation': True,
            'canonical_origin': 'https://staging.wayfatours.com',
            'wordpress_actor_user_id': 91}}}
        with mock.patch.object(authority, '_registered_target',
                               return_value=(None, 'WORDPRESS_SITE_BINDING_AMBIGUOUS')):
            state = probe(policy, company='wayfatours',
                          ssh_provider_loader=lambda _host: self.fail('provider must not load'))
        self.assertEqual(state['state'], 'WORDPRESS_SITE_BINDING_AMBIGUOUS')

    def test_container_name_is_discovered_not_hardcoded(self):
        runner, _ = fake_runner(container='php-new-random-suffix')
        self.assertEqual(probe(POLICY, runner=runner)['state'],
                         'VERIFIED_VPS_ASSIGNED_QUEUE_LANE')

    def test_no_matching_container_fails_closed(self):
        runner, _ = fake_runner(container='')
        self.assertEqual(probe(POLICY, runner=runner)['state'],
                         'WORDPRESS_QUEUE_CONTAINER_NOT_FOUND')

    def test_ambiguous_container_candidates_fail_closed(self):
        runner, _ = fake_runner()
        def duplicate(argv, **kwargs):
            if argv[:2] == ['/usr/bin/docker', 'ps']:
                return SimpleNamespace(returncode=0, stdout='php-one\nphp-two\n')
            return runner(argv, **kwargs)
        self.assertEqual(probe(POLICY, runner=duplicate)['state'],
                         'WORDPRESS_QUEUE_CONTAINER_AMBIGUOUS')

    def test_wrong_site_origin_fails_before_queue_commands(self):
        runner, _ = fake_runner()
        def wrong_origin(argv, **kwargs):
            result = runner(argv, **kwargs)
            if 'option' in argv:
                result.stdout = 'https://wrong.example\n'
            return result
        self.assertEqual(probe(POLICY, runner=wrong_origin)['state'],
                         'WORDPRESS_QUEUE_TARGET_ORIGIN_MISMATCH')

    def test_revoked_host_denied_before_wordpress(self):
        def forbidden(*_args, **_kwargs):
            raise AssertionError('must not inspect Docker after revocation')
        state = probe(dict(POLICY, revoked=True), runner=forbidden)
        self.assertEqual(state['state'], 'HOST_SCOPE_NOT_GRANTED')

    def test_unenrolled_tenant_denied_before_wordpress(self):
        runner, _ = fake_runner()
        state = probe(POLICY, company='unknown', runner=runner)
        self.assertEqual(state['state'], 'HOST_SCOPE_NOT_GRANTED')

    def test_unenrolled_environment_fail_closed(self):
        p = {'scopes': {'tours-central:production': {
            'allow_operator': True, 'allow_mutation': True}}}
        state = probe(p, environment='production', runner=fake_runner()[0])
        self.assertEqual(state['state'], 'WORDPRESS_TARGET_PRINCIPAL_NOT_ENROLLED')

    def test_no_host_mutation_scope(self):
        p = {'scopes': {'tours-central:staging': {
            'allow_operator': True, 'allow_mutation': False}}}
        self.assertEqual(probe(p,runner=fake_runner()[0])['state'],
                         'HOST_SCOPE_NOT_GRANTED')

    def test_wrong_origin_denied(self):
        identity = dict(ID, site_origin='https://another.example')
        self.assertEqual(probe(POLICY,runner=fake_runner(identity=identity)[0])['state'],
                         'WORDPRESS_PRINCIPAL_OR_ORIGIN_MISMATCH')

    def test_wrong_user_denied(self):
        identity = dict(ID, actor_wp_user_id=2)
        self.assertEqual(probe(POLICY,runner=fake_runner(identity=identity)[0])['state'],
                         'WORDPRESS_PRINCIPAL_OR_ORIGIN_MISMATCH')

    def test_site_specific_actor_not_one_is_verified(self):
        runner, calls = fake_runner(expected_actor=7)
        self.assertTrue(probe(POLICY, runner=runner)['wordpress_queue_execution_allowed'])
        self.assertEqual(calls, [['fallback','queue-list'], ['bulk','status']])

    def test_second_enrolled_actor_uses_distinct_site_id(self):
        local = {'scopes': {'tours-central:staging': dict(
            POLICY['scopes']['tours-central:staging'], wordpress_actor_user_id=43)}}
        identity = dict(ID, actor_wp_user_id=43)
        runner, _ = fake_runner(identity=identity, expected_actor=43)
        self.assertTrue(probe(local, runner=runner)['wordpress_queue_execution_allowed'])

    def test_actor_missing_from_policy_denied_without_wpcli(self):
        policy = {'scopes': {'tours-central:staging': {
            'allow_operator': True, 'allow_mutation': True,
            'canonical_origin': 'https://tours.dev.mad4b.com'}}}
        def forbidden(*_args, **_kwargs):
            raise AssertionError('must not inspect Docker without actor')
        self.assertEqual(probe(policy, runner=forbidden)['state'],
                         'WORDPRESS_TARGET_PRINCIPAL_NOT_ENROLLED')

    def test_invalid_actor_ids_denied(self):
        for bad in (0, -1, '1', True, 2147483648):
            policy = {'scopes': {'tours-central:staging': dict(
                POLICY['scopes']['tours-central:staging'],
                wordpress_actor_user_id=bad)}}
            def forbidden(*_args, **_kwargs):
                raise AssertionError('invalid actor must fail before Docker')
            self.assertEqual(probe(policy, runner=forbidden)['state'],
                             'WORDPRESS_TARGET_PRINCIPAL_NOT_ENROLLED')

    def test_policy_origin_mismatch_denied(self):
        policy = {'scopes': {'tours-central:staging': dict(
            POLICY['scopes']['tours-central:staging'],
            canonical_origin='https://different.example')}}
        def forbidden(*_args, **_kwargs):
            raise AssertionError('wrong origin must fail before Docker')
        self.assertEqual(probe(policy, runner=forbidden)['state'],
                         'WORDPRESS_TARGET_ORIGIN_NOT_ENROLLED')

    def test_oauth_impersonation_denied(self):
        identity = dict(ID, chatgpt_oauth_verified=True)
        self.assertEqual(probe(POLICY,runner=fake_runner(identity=identity)[0])['state'],
                         'WORDPRESS_PRINCIPAL_OR_ORIGIN_MISMATCH')

    def test_invalid_ability_denied(self):
        identity = dict(ID, ability='mad4b/hub-bulk-list_queue')
        self.assertEqual(probe(POLICY,runner=fake_runner(identity=identity)[0])['state'],
                         'WORDPRESS_PRINCIPAL_OR_ORIGIN_MISMATCH')

    def test_queue_claim_lane_mismatch_denied(self):
        queue = dict(QUEUE, claim_scope='mcp_client')
        self.assertEqual(probe(POLICY,runner=fake_runner(queue=queue)[0])['state'],
                         'WORDPRESS_QUEUE_RUNNER_NOT_AUTHORIZED')

    def test_static_false_diagnostic_denied(self):
        queue = dict(QUEUE, wordpress_queue_execution_allowed=False)
        self.assertEqual(probe(POLICY,runner=fake_runner(queue=queue)[0])['state'],
                         'WORDPRESS_QUEUE_RUNNER_NOT_AUTHORIZED')

    def test_probe_unavailable_on_command_failure(self):
        self.assertEqual(probe(POLICY,runner=fake_runner(first_exit=1)[0])['state'],
                         'WORDPRESS_QUEUE_PROBE_FAILED')

    def test_corrupt_response_fail_closed(self):
        self.assertEqual(probe(POLICY,runner=fake_runner(corrupt=True)[0])['state'],
                         'WORDPRESS_QUEUE_PROBE_UNAVAILABLE')

    def test_timeout_fail_closed(self):
        def raise_timeout(*_args, **_kwargs):
            raise subprocess.TimeoutExpired('wp', 15)
        self.assertEqual(probe(POLICY,runner=raise_timeout)['state'],
                         'WORDPRESS_QUEUE_CONTAINER_DISCOVERY_UNAVAILABLE')


if __name__ == '__main__':
    unittest.main()
