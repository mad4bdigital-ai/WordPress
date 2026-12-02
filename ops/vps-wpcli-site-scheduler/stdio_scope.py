"""Resolve a single current Central WordPress runtime from live Site Profile facts.

Discovery provides no job-level authority. Reject missing, ambiguous or foreign sites.
"""
import json
import fcntl
import os
import re
import stat
import subprocess
import time
from pathlib import Path
from typing import Callable
from urllib.parse import urlsplit
from uuid import UUID

NAME = re.compile(r"^[A-Za-z0-9][A-Za-z0-9_.-]{0,127}$")


def run(argv: list[str], *, payload: str | None = None, timeout: int = 25) -> str:
    p = subprocess.run(argv, input=payload, text=True, capture_output=True,
                       check=False, timeout=timeout)
    if p.returncode:
        if "WPCLI_BUSY" in ((p.stderr or "") + (p.stdout or "")):
            raise RuntimeError("CENTRAL_WORDPRESS_BUSY")
        raise RuntimeError("EXACT_HOST_READBACK_UNAVAILABLE")
    if len(p.stdout) > 1_000_000:
        raise RuntimeError("EXACT_HOST_READBACK_UNAVAILABLE")
    return p.stdout.strip()


def _json_last_line(value: str) -> dict:
    try:
        row = json.loads(value.strip().splitlines()[-1])
    except (IndexError, ValueError):
        raise RuntimeError("WORDPRESS_PROFILE_READBACK_INVALID")
    if not isinstance(row, dict):
        raise RuntimeError("WORDPRESS_PROFILE_READBACK_INVALID")
    return row


PROFILE_CODE = """
$s = class_exists('MAD4B_SCP_Site_Profile', false)
  ? MAD4B_SCP_Site_Profile::status() : array();
echo wp_json_encode(array(
 'company_manager_loaded'=>class_exists('MAD4B_Company_Portfolio_Manager_V1',false),
 'contract'=>$s['contract']??null,
 'site_uuid'=>$s['site_uuid']??null,
 'canonical_origin'=>$s['canonical_origin']??null,
 'environment'=>$s['environment']??null,
 'configured'=>$s['configured']??false,
 'origin_match'=>$s['origin_match']??false,
 'environment_match'=>$s['environment_match']??false,
 'deployment_binding_match'=>$s['deployment_binding_match']??false,
 'siteurl'=>get_option('siteurl')
));"""


def _valid_site_row(row: dict, environment: str) -> bool:
    if row.get('company_manager_loaded') is not True:
        return False
    if row.get('contract') != 'mad4b.site-profile.v2':
        return False
    if row.get('environment') != environment:
        return False
    if not all(row.get(k) is True for k in
               ('configured', 'origin_match', 'environment_match',
                'deployment_binding_match')):
        return False
    try:
        site_uuid = row.get('site_uuid', '')
        if not isinstance(site_uuid, str) or str(UUID(site_uuid)) != site_uuid:
            return False
        origin = row.get('canonical_origin', '')
        if not isinstance(origin, str) or origin != row.get('siteurl'):
            return False
        parsed = urlsplit(origin)
        if (parsed.scheme != 'https' or not parsed.hostname or parsed.username
                or parsed.password or parsed.query or parsed.fragment
                or parsed.path not in ('', '/') or parsed.port):
            return False
    except (ValueError, TypeError):
        return False
    return True


BINDINGS = Path(os.environ.get("MAD4B_SITE_BINDING_REGISTRY",
    "/opt/mad4b-company-transport/dynamic-site-binding-v1/registry.json"))

def enrolled_central_binding(path: Path = BINDINGS, environment="staging") -> dict:
    """Read only the enrolled Central docker_wpcli binding from the root registry."""
    st = path.lstat()
    if (path.is_symlink() or not stat.S_ISREG(st.st_mode)
            or st.st_uid != 0 or st.st_mode & 0o022 or st.st_size > 262144):
        raise RuntimeError("CENTRAL_REGISTRY_ROOT_OWNERSHIP_REQUIRED")
    data = json.loads(path.read_text())
    if data.get('contract') != 'mad4b.dynamic-infrastructure-site-binding.registry.v1':
        raise RuntimeError("CENTRAL_BINDING_CONTRACT_INVALID")
    # Optional selectors narrow discovery; without them the enrolled registry
    # must still identify exactly one site. Never assume a Central tenant.
    company_id = os.environ.get('MAD4B_COMPANY_ID')
    site_id = os.environ.get('MAD4B_SITE_ID')
    host_id = os.environ.get('MAD4B_HOST_ID')
    matches = [b for b in data.get('site_bindings', []) if
               isinstance(b, dict)
               and (not company_id or b.get('company_id') == company_id)
               and (not site_id or b.get('site_id') == site_id)
               and (not host_id or b.get('host_id') == host_id)
               and b.get('environment') == environment
               and b.get('provider') == 'docker_wpcli'
               and b.get('registration_status') == 'enrolled']
    if len(matches) != 1:
        raise RuntimeError("CENTRAL_BINDING_NOT_UNIQUE")
    b = matches[0]
    if (not NAME.fullmatch(str(b.get('host_id', '')))
            or not isinstance(b.get('wp_root'), str)
            or not b['wp_root'].startswith('/')
            or '..' in Path(b['wp_root']).parts
            or not NAME.fullmatch(str(b.get('provider_locator', '')))
            or not re.fullmatch(r'php-[a-z0-9]{20,40}', b['provider_locator'])):
        raise RuntimeError("CENTRAL_DOCKER_BINDING_SCOPE_INVALID")
    return b

def central_target(environment: str = 'staging', *, runner: Callable = run,
                   binding_reader: Callable = enrolled_central_binding) -> dict:
    if environment not in ('staging', 'production'):
        raise ValueError('CENTRAL_ENVIRONMENT_NOT_ALLOWED')
    binding = binding_reader(environment=environment)
    inventory = runner(['docker', 'ps',
                        '--filter', 'label=com.docker.compose.service=php',
                        '--format', '{{.Names}}']).splitlines()
    if not inventory or len(inventory) > 30:
        raise RuntimeError('CENTRAL_RUNTIME_INVENTORY_UNBOUNDED')
    name = binding['provider_locator']
    if inventory.count(name) != 1:
        raise RuntimeError('ENROLLED_CENTRAL_CONTAINER_NOT_RUNNING')
    project = name.removeprefix('php-')
    expected = project + ' php running'
    observed = runner(['/usr/bin/docker', 'inspect', '--format',
                       '{{index .Config.Labels "com.docker.compose.project"}} '
                       '{{index .Config.Labels "com.docker.compose.service"}} '
                       '{{.State.Status}}', name], timeout=10)
    if observed.strip() != expected:
        raise RuntimeError('CENTRAL_COOLIFY_CONTAINER_LABEL_DRIFT')
    argv = ['docker', 'exec', '-u', 'www-data', name, 'wp',
            '--path=' + binding['wp_root'], '--skip-themes']
    # Retry only transient WP-CLI concurrency denial from the EXACT enrolled
    # Central runtime. Never treat a cache or a Docker label as an identity proof.
    # Serialize identical live identity probes across host-side callers.
    # No cached identity is trusted: every caller performs its own fresh
    # WordPress readback after acquiring the lock.
    lock_path = Path('/run/lock/mad4b-central-site-profile-readback.lock')
    lock_fd = os.open(lock_path, os.O_CREAT | os.O_RDWR | os.O_NOFOLLOW, 0o600)
    try:
        deadline = time.monotonic() + 25
        while True:
            try:
                fcntl.flock(lock_fd, fcntl.LOCK_EX | fcntl.LOCK_NB)
                break
            except BlockingIOError:
                if time.monotonic() >= deadline:
                    raise RuntimeError('CENTRAL_PROFILE_READBACK_BUSY')
                time.sleep(0.2)
        row = _read_live_profile(argv, runner)
    finally:
        os.close(lock_fd)
    if (not _valid_site_row(row, environment)
            or row['site_uuid'] != binding.get('site_uuid')
            or row['canonical_origin'] != binding.get('canonical_origin')):
        raise RuntimeError('ENROLLED_CENTRAL_PROFILE_BINDING_MISMATCH')
    return {'container': name, 'site_uuid': row['site_uuid'],
            'canonical_origin': row['canonical_origin'],
            'environment': environment}


def _read_live_profile(argv: list[str], runner: Callable) -> dict:
    row = None
    for attempt in range(3):
        try:
            row = _json_last_line(runner(argv + ['eval', PROFILE_CODE], timeout=45))
            break
        except RuntimeError as exc:
            if str(exc) != 'CENTRAL_WORDPRESS_BUSY':
                raise RuntimeError('ENROLLED_CENTRAL_WORDPRESS_IDENTITY_UNAVAILABLE') from exc
            if attempt == 2:
                raise RuntimeError('CENTRAL_WORDPRESS_BUSY') from exc
            time.sleep(attempt + 1)
        except (subprocess.TimeoutExpired, ValueError, TypeError) as exc:
            raise RuntimeError('ENROLLED_CENTRAL_WORDPRESS_IDENTITY_UNAVAILABLE') from exc
    return row
