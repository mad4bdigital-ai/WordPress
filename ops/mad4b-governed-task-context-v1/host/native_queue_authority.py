#!/usr/bin/env python3
"""Read-only native WordPress Queue admission probe for MAD4B's SSH operator.

Resolve the central WordPress container from its current Coolify identity labels.
Never assumes a generated container name, claims an mcp_client task, or derives
WordPress authority from root alone.
"""
import json
import re
import subprocess

CONTRACT = 'mad4b.native-wordpress-queue-authority.v1'
TARGETS = {
    ('tours-central', 'staging'): {
        'resource_name': 'tours-dev-central-staging',
        'environment': 'staging',
        'origin': 'https://tours.dev.mad4b.com',
    },
}
CONTAINER_RE = re.compile(r'^[A-Za-z0-9][A-Za-z0-9_.-]{0,127}$')


def _run(runner, argv, timeout):
    return runner(argv, capture_output=True, text=True, timeout=timeout, check=False)


def _resolve_container(target, runner):
    """Find one live PHP service by Coolify resource identity, then bind siteurl."""
    filters = [
        '/usr/bin/docker', 'ps',
        '--filter', 'label=coolify.resourceName=' + target['resource_name'],
        '--filter', 'label=coolify.environmentName=' + target['environment'],
        '--filter', 'label=coolify.service.subType=application',
        '--filter', 'label=com.docker.compose.service=php',
        '--format', '{{.Names}}',
    ]
    try:
        listing = _run(runner, filters, 12)
        if listing.returncode != 0 or len(listing.stdout) > 32768:
            return None, 'WORDPRESS_QUEUE_CONTAINER_DISCOVERY_FAILED'
        names = [line.strip() for line in listing.stdout.splitlines() if line.strip()]
        if not names:
            return None, 'WORDPRESS_QUEUE_CONTAINER_NOT_FOUND'
        if len(names) != 1 or not CONTAINER_RE.fullmatch(names[0]):
            return None, 'WORDPRESS_QUEUE_CONTAINER_AMBIGUOUS'
        container = names[0]
        identity = _run(runner, [
            '/usr/bin/docker', 'exec', '-u', 'www-data', container,
            'wp', '--path=/var/www/html', '--skip-plugins', '--skip-themes',
            'option', 'get', 'siteurl',
        ], 18)
        if identity.returncode != 0 or len(identity.stdout) > 4096:
            return None, 'WORDPRESS_QUEUE_CONTAINER_IDENTITY_UNAVAILABLE'
        if identity.stdout.strip().rstrip('/') != target['origin'].rstrip('/'):
            return None, 'WORDPRESS_QUEUE_TARGET_ORIGIN_MISMATCH'
        return container, ''
    except (OSError, subprocess.TimeoutExpired, TypeError, ValueError):
        return None, 'WORDPRESS_QUEUE_CONTAINER_DISCOVERY_UNAVAILABLE'


def probe(policy, company='tours-central', environment='staging', runner=subprocess.run):
    result = {
        'contract': CONTRACT, 'company': company, 'environment': environment,
        'wordpress_queue_execution_allowed': False,
        'state': 'NOT_EVALUATED',
        'claim_scope': 'vps_runner_assigned_tasks_only',
        'mcp_client_claim_allowed': False,
        'execution_performed': False,
        'source': 'native_wpcli_ability_and_queue_status',
    }
    scope = (policy.get('scopes') or {}).get(company + ':' + environment, {})
    if policy.get('revoked') is True or not (
        scope.get('allow_operator') is True and
        scope.get('allow_mutation') is True
    ):
        result['state'] = 'HOST_SCOPE_NOT_GRANTED'
        return result
    target = TARGETS.get((company, environment))
    if target is None:
        result['state'] = 'WORDPRESS_TARGET_PRINCIPAL_NOT_ENROLLED'
        return result
    actor = scope.get('wordpress_actor_user_id')
    if type(actor) is not int or actor < 1 or actor > 2147483647:
        result['state'] = 'WORDPRESS_TARGET_PRINCIPAL_NOT_ENROLLED'
        return result
    if scope.get('canonical_origin') != target['origin']:
        result['state'] = 'WORDPRESS_TARGET_ORIGIN_NOT_ENROLLED'
        return result
    container, reason = _resolve_container(target, runner)
    if not container:
        result['state'] = reason
        return result
    base = ['/usr/bin/docker', 'exec', '-u', 'www-data', container,
            'wp', '--path=/var/www/html', '--user=' + str(actor), 'mad4b', 'hub']
    try:
        checks = []
        for command in (['fallback', 'queue-list'], ['bulk', 'status']):
            call = _run(runner, base + command, 15)
            if call.returncode != 0 or len(call.stdout) > 2_000_000:
                result['state'] = 'WORDPRESS_QUEUE_PROBE_FAILED'
                return result
            checks.append(json.loads(call.stdout))
        identity, queue = checks
    except (OSError, subprocess.TimeoutExpired, ValueError, TypeError):
        result['state'] = 'WORDPRESS_QUEUE_PROBE_UNAVAILABLE'
        return result
    if (identity.get('authenticated_via') != 'verified_wordpress_wpcli' or
        identity.get('chatgpt_oauth_verified') is not False or
        identity.get('site_origin') != target['origin'] or
        identity.get('site_environment') != environment or
        identity.get('actor_wp_user_id') != actor or
        identity.get('ability') != 'mad4b/hub-bulk-list-queue'):
        result['state'] = 'WORDPRESS_PRINCIPAL_OR_ORIGIN_MISMATCH'
        return result
    if (queue.get('contract') != 'mad4b.hub.bulk-vps-runner.v1' or
        queue.get('registered_executor') != 'vps_runner' or
        queue.get('wordpress_queue_execution_allowed') is not True or
        queue.get('queue_authorization_source') !=
            'verified_wpcli_actor_and_native_queue_policy' or
        queue.get('claim_scope') != 'vps_runner_assigned_tasks_only' or
        queue.get('mcp_client_task_claim_allowed') is not False):
        result['state'] = 'WORDPRESS_QUEUE_RUNNER_NOT_AUTHORIZED'
        return result
    result['wordpress_queue_execution_allowed'] = True
    result['state'] = 'VERIFIED_VPS_ASSIGNED_QUEUE_LANE'
    result['container_discovered_by'] = 'coolify_resource_identity'
    return result
