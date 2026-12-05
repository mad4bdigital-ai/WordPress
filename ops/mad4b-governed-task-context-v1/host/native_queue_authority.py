#!/usr/bin/env python3
"""Read-only native WordPress Queue admission probe across registered Docker/SSH sites.

Site identity is sourced from the root-owned Dynamic Site Binding registry.
The probe never claims an MCP task or executes a Queue Job.
"""
import importlib.util
import json
import re
import shlex
import stat
import subprocess
from pathlib import Path

CONTRACT = 'mad4b.native-wordpress-queue-authority.v1'
BASE = Path('/opt/mad4b-company-transport')
BINDING_REGISTRY = BASE / 'dynamic-site-binding-v1/registry.json'
CONTAINER_RE = re.compile(r'^[A-Za-z0-9][A-Za-z0-9_.-]{0,127}$')
CENTRAL_RESOURCE = {
    ('tours-central', 'staging', 'control-plane'): 'tours-dev-central-staging',
}


def _run(runner, argv, timeout):
    return runner(argv, capture_output=True, text=True, timeout=timeout, check=False)


def _registered_target(company, environment, site_id=None, registry_path=BINDING_REGISTRY):
    """Return one exact enrolled binding; observed candidates never qualify."""
    path = Path(registry_path)
    st = path.lstat()
    if not stat.S_ISREG(st.st_mode) or st.st_uid != 0 or st.st_mode & 0o022:
        raise ValueError('DYNAMIC_SITE_BINDING_REGISTRY_UNTRUSTED')
    data = json.loads(path.read_text())
    if data.get('contract') != 'mad4b.dynamic-infrastructure-site-binding.registry.v1':
        raise ValueError('DYNAMIC_SITE_BINDING_CONTRACT_MISMATCH')
    hosts = data.get('host_registry')
    bindings = data.get('site_bindings')
    if not isinstance(hosts, dict) or not isinstance(bindings, list):
        raise ValueError('DYNAMIC_SITE_BINDING_REGISTRY_INVALID')
    matches = [b for b in bindings if isinstance(b, dict)
               and b.get('company_id') == company
               and b.get('environment') == environment
               and (site_id is None or b.get('site_id') == site_id)]
    if len(matches) != 1:
        return None, 'WORDPRESS_SITE_BINDING_AMBIGUOUS' if matches else 'WORDPRESS_TARGET_PRINCIPAL_NOT_ENROLLED'
    binding = matches[0]
    if binding.get('registration_status') != 'enrolled':
        return None, 'WORDPRESS_TARGET_PRINCIPAL_NOT_ENROLLED'
    host = hosts.get(binding.get('host_id'))
    if not isinstance(host, dict) or host.get('host_status') not in ('enrolled', 'observed', 'AUTHENTICATED_READ_ONLY'):
        return None, 'WORDPRESS_HOST_BINDING_UNAVAILABLE'
    if binding.get('provider') not in ('docker_wpcli', 'registry_ssh_wpcli'):
        return None, 'WORDPRESS_PROVIDER_NOT_SUPPORTED'
    if not all(isinstance(binding.get(k), str) and binding.get(k)
               for k in ('canonical_origin', 'site_uuid', 'wp_root', 'provider_locator')):
        return None, 'WORDPRESS_SITE_BINDING_INVALID'
    return (binding, host), ''


def _resolve_container(binding, runner):
    """Discover one live PHP container using the registered Coolify identity."""
    resource = CENTRAL_RESOURCE.get((binding['company_id'], binding['environment'], binding['site_id']))
    if not resource:
        # Other Coolify candidates require an exact enrolled resource identity.
        return None, 'WORDPRESS_QUEUE_CONTAINER_RESOURCE_IDENTITY_MISSING'
    filters = [
        '/usr/bin/docker', 'ps',
        '--filter', 'label=coolify.resourceName=' + resource,
        '--filter', 'label=coolify.environmentName=' + binding['environment'],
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
            'wp', '--path=' + binding['wp_root'], '--skip-plugins', '--skip-themes',
            'option', 'get', 'siteurl',
        ], 18)
        if identity.returncode != 0 or len(identity.stdout) > 4096:
            return None, 'WORDPRESS_QUEUE_CONTAINER_IDENTITY_UNAVAILABLE'
        if identity.stdout.strip().rstrip('/') != binding['canonical_origin'].rstrip('/'):
            return None, 'WORDPRESS_QUEUE_TARGET_ORIGIN_MISMATCH'
        return container, ''
    except (OSError, subprocess.TimeoutExpired, TypeError, ValueError):
        return None, 'WORDPRESS_QUEUE_CONTAINER_DISCOVERY_UNAVAILABLE'


def _load_ssh_provider(host):
    module_path = Path(host.get('registry_module', ''))
    st = module_path.lstat()
    if not stat.S_ISREG(st.st_mode) or st.st_uid != 0 or st.st_mode & 0o022:
        raise ValueError('SSH_PROVIDER_MODULE_UNTRUSTED')
    spec = importlib.util.spec_from_file_location('mad4b_native_queue_ssh_provider', module_path)
    if spec is None or spec.loader is None:
        raise ValueError('SSH_PROVIDER_MODULE_UNAVAILABLE')
    module = importlib.util.module_from_spec(spec)
    spec.loader.exec_module(module)
    return module


def _ssh_command(provider, binding, host, actor, command):
    route = binding['provider_locator']
    target = provider.TARGETS.get(route)
    if (not target or target.get('root') != binding['wp_root']
            or target.get('site_uuid') != binding['site_uuid']
            or provider.ORIGINS.get(route) != binding['canonical_origin']):
        raise ValueError('SSH_HOST_OR_SITE_SCOPE_DRIFT')
    provider.guard(route)
    return provider.remote(route, shlex.join([
        'wp', '--path=' + binding['wp_root'], '--skip-plugins', '--skip-themes',
        '--user=' + str(actor), 'mad4b', 'hub', *command,
    ]), timeout=18)


def _verify_ssh_identity(provider, binding, actor):
    route = binding['provider_locator']
    target = provider.TARGETS.get(route)
    if (not target or target.get('root') != binding['wp_root']
            or target.get('site_uuid') != binding['site_uuid']
            or provider.ORIGINS.get(route) != binding['canonical_origin']):
        return False
    provider.guard(route)
    code = ("$p=get_option('mad4b_scp_site_profile_v2',[]);"
            "if(!is_array($p))$p=[];"
            "echo wp_json_encode(['siteurl'=>get_option('siteurl'),"
            "'home'=>get_option('home'),'site_uuid'=>$p['site_uuid']??'',"
            "'environment'=>$p['environment']??'',"
            "'wp_environment'=>wp_get_environment_type()]);")
    raw = provider.remote(route, shlex.join([
        'wp', '--path=' + binding['wp_root'], '--skip-plugins', '--skip-themes',
        'eval', code,
    ]), timeout=20)
    rows = [line for line in raw.splitlines() if line.strip()]
    if len(rows) != 1:
        return False
    facts = json.loads(rows[0])
    return (facts.get('siteurl') == binding['canonical_origin']
            and facts.get('home') == binding['canonical_origin']
            and facts.get('site_uuid') == binding['site_uuid']
            and facts.get('environment') == binding['environment']
            and facts.get('wp_environment') == binding['environment'])


def probe(policy, company='tours-central', environment='staging', runner=subprocess.run,
          ssh_provider_loader=_load_ssh_provider, registry_path=BINDING_REGISTRY):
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
        scope.get('allow_operator') is True and scope.get('allow_mutation') is True
    ):
        result['state'] = 'HOST_SCOPE_NOT_GRANTED'
        return result
    actor = scope.get('wordpress_actor_user_id')
    if type(actor) is not int or actor < 1 or actor > 2147483647:
        result['state'] = 'WORDPRESS_TARGET_PRINCIPAL_NOT_ENROLLED'
        return result
    site_id = scope.get('site_id')
    if site_id is not None and (not isinstance(site_id, str) or not site_id):
        result['state'] = 'WORDPRESS_TARGET_PRINCIPAL_NOT_ENROLLED'
        return result
    try:
        resolved, reason = _registered_target(company, environment, site_id, registry_path)
    except (OSError, ValueError, TypeError, KeyError):
        result['state'] = 'WORDPRESS_SITE_BINDING_REGISTRY_UNAVAILABLE'
        return result
    if not resolved:
        result['state'] = reason
        return result
    binding, host = resolved
    target_origin = binding['canonical_origin']
    if scope.get('canonical_origin') != target_origin:
        result['state'] = 'WORDPRESS_TARGET_ORIGIN_NOT_ENROLLED'
        return result
    result['site_id'] = binding['site_id']
    result['site_uuid'] = binding['site_uuid']
    result['provider'] = binding['provider']
    try:
        if binding['provider'] == 'docker_wpcli':
            container, reason = _resolve_container(binding, runner)
            if not container:
                result['state'] = reason
                return result
            base = ['/usr/bin/docker', 'exec', '-u', 'www-data', container,
                    'wp', '--path=' + binding['wp_root'], '--user=' + str(actor),
                    'mad4b', 'hub']
            checks = []
            for command in (['fallback', 'queue-list'], ['bulk', 'status']):
                call = _run(runner, base + command, 15)
                if call.returncode != 0 or len(call.stdout) > 2_000_000:
                    result['state'] = 'WORDPRESS_QUEUE_PROBE_FAILED'
                    return result
                checks.append(json.loads(call.stdout))
            result['provider_route'] = 'registered_coolify_docker'
            result['container_discovered_by'] = 'coolify_resource_identity'
        else:
            provider = ssh_provider_loader(host)
            if not _verify_ssh_identity(provider, binding, actor):
                result['state'] = 'WORDPRESS_QUEUE_TARGET_IDENTITY_MISMATCH'
                return result
            checks = [
                json.loads(_ssh_command(provider, binding, host, actor, ['fallback', 'queue-list'])),
                json.loads(_ssh_command(provider, binding, host, actor, ['bulk', 'status'])),
            ]
            result['provider_route'] = 'registered_pinned_ssh'
    except (OSError, subprocess.TimeoutExpired, TimeoutError):
        result['state'] = 'WORDPRESS_QUEUE_PROBE_UNAVAILABLE'
        return result
    except json.JSONDecodeError:
        result['state'] = 'WORDPRESS_QUEUE_PROBE_UNAVAILABLE'
        return result
    except (ValueError, TypeError, KeyError, RuntimeError):
        result['state'] = 'WORDPRESS_QUEUE_PROVIDER_UNAVAILABLE'
        return result
    except json.JSONDecodeError:
        result['state'] = 'WORDPRESS_QUEUE_PROBE_UNAVAILABLE'
        return result
    identity, queue = checks
    if (identity.get('authenticated_via') != 'verified_wordpress_wpcli' or
        identity.get('chatgpt_oauth_verified') is not False or
        identity.get('site_origin') != target_origin or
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
    result['execution_performed'] = False
    return result
