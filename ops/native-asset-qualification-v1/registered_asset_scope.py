"""Environment-neutral identity and storage contracts for native asset QA."""
import re
from pathlib import Path, PurePosixPath
from urllib.parse import urlsplit

SCOPE=re.compile(r'[a-z0-9][a-z0-9-]*:(?:staging|production|development|local)')

def scope_environment(target):
    if not isinstance(target,str) or not SCOPE.fullmatch(target):
        raise ValueError('INVALID_ASSET_SCOPE')
    return target.rsplit(':',1)[1]

def registered_target(target,records):
    env=scope_environment(target)
    record=records.get(target)
    if record is None or record.target!=target or record.environment!=env:
        raise ValueError('ASSET_SCOPE_NOT_REGISTERED')
    if not record.transport_ready or not record.transport:
        raise ValueError('ASSET_TRANSPORT_NOT_READY')
    return record

def ready_targets(records):
    return [name for name in sorted(records)
            if SCOPE.fullmatch(name) and records[name].target==name
            and records[name].environment==scope_environment(name)
            and records[name].transport_ready and records[name].transport]

def canonical_origin(value):
    u=urlsplit(value)
    if (u.scheme!='https' or not u.hostname or u.username or u.password
        or u.port is not None or u.query or u.fragment or u.path not in ('','/')):
        raise ValueError('ASSET_ORIGIN_INVALID')
    return 'https://'+u.hostname

def bind_snapshot(target,record,live):
    env=scope_environment(target)
    ident=live['identity']
    expected=canonical_origin(record.origin)
    if (record.target!=target or record.environment!=env
        or canonical_origin(live['site'])!=expected
        or live['environment']!=env or ident.get('environment')!=env
        or ident.get('uuid')!=record.site_uuid or not record.site_uuid
        or ident.get('host')!=urlsplit(expected).hostname):
        raise ValueError('ASSET_SCOPE_IDENTITY_MISMATCH')
    if record.root:
        root=live.get('wp_root')
        if not isinstance(root,str) or not root.startswith('/') or '..' in PurePosixPath(root).parts or PurePosixPath(root)!=PurePosixPath(record.root):
            raise ValueError('ASSET_SCOPE_ROOT_MISMATCH')
    return live

def checkpoint_directory(root,target):
    # Full scope key, not the company prefix; no cross-environment reuse.
    scope_environment(target)
    return Path(root)/'by-scope'/target

def select_scope(records,scopes,previous=None):
    if not scopes or len(set(scopes))!=len(scopes):
        raise ValueError('EXACT_ASSET_SCOPE_LIST_REQUIRED')
    choices=sorted(registered_target(target,records).target for target in scopes)
    return choices[(choices.index(previous)+1)%len(choices)] if previous in choices else choices[0]

def inventory(records):
    ready=set(ready_targets(records))
    return [{'target':name,'environment':record.environment,
             'transport_ready':name in ready,
             'browser_execution_authorized':False,'publication_authorized':False}
            for name,record in sorted(records.items())]
