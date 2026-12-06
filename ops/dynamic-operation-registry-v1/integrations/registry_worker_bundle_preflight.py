#!/usr/bin/env python3
"""Fail-closed source bundle preflight before original worker release.

This is an inventory and integrity check, not an installer or publisher.
"""
import ast
import hashlib
import json
import os
from pathlib import Path
import re
import stat

BASE=Path(__file__).resolve().parent
WORKER='claimed-job-worker-private-v5-hostreadiness.py'
HELPERS=('registry_digest_subprocess.py','registry_claimed_execution_subprocess.py',
         'registry_metadata_subprocess.py','registry_grant_preclaim_subprocess.py')
DEPENDENCIES=('registry_fence_policy.py','registry_pinned_import.py','registry_swap_fence.py',
             'registry_recovery_journal.py','rehearse_registry_directory_exchange.py')
GUARD='guard_original_313_worker_hostreadiness_release.py'

def preflight(base=BASE):
    base=Path(base)
    if base.is_symlink() or not base.is_dir():raise RuntimeError('REGISTRY_BUNDLE_DIRECTORY_INVALID')
    inventory={}
    contents={}
    try:
        directory_fd=os.open(base,os.O_RDONLY|os.O_DIRECTORY|os.O_NOFOLLOW|os.O_CLOEXEC)
    except OSError as exc:
        raise RuntimeError('REGISTRY_BUNDLE_DIRECTORY_INVALID') from exc
    try:
        directory=os.fstat(directory_fd)
        named=base.lstat()
        if (directory.st_dev,directory.st_ino)!=(named.st_dev,named.st_ino):
            raise RuntimeError('REGISTRY_BUNDLE_DIRECTORY_CHANGED')
        for name in (WORKER,*HELPERS,*DEPENDENCIES,GUARD):
            try:
                fd=os.open(name,os.O_RDONLY|os.O_NOFOLLOW|os.O_CLOEXEC,dir_fd=directory_fd)
                try:
                    pinned=os.fstat(fd)
                    named=os.stat(name,dir_fd=directory_fd,follow_symlinks=False)
                    if (not stat.S_ISREG(pinned.st_mode) or pinned.st_nlink!=1
                        or (pinned.st_dev,pinned.st_ino)!=(named.st_dev,named.st_ino)):
                        raise RuntimeError('REGISTRY_BUNDLE_FILE_MISSING_OR_LINKED:'+name)
                    with os.fdopen(os.dup(fd),'rb') as stream:
                        data=stream.read()
                finally:
                    os.close(fd)
            except OSError as exc:
                raise RuntimeError('REGISTRY_BUNDLE_FILE_MISSING_OR_LINKED:'+name) from exc
            ast.parse(data,filename=name)
            contents[name]=data
            inventory[name]=hashlib.sha256(data).hexdigest()
        named=base.lstat()
        if (directory.st_dev,directory.st_ino)!=(named.st_dev,named.st_ino):
            raise RuntimeError('REGISTRY_BUNDLE_DIRECTORY_CHANGED')
    finally:
        os.close(directory_fd)
    source=contents[WORKER].decode('utf-8')
    for name in HELPERS:
        if source.count("'"+name+"'")!=1:
            raise RuntimeError('REGISTRY_BUNDLE_WORKER_HELPER_REFERENCE_INVALID:'+name)
    # Source qualification must prevent the worker from recreating bytecode
    # inside the exact-inventory installed helper directory.
    for helper in ('DYNAMIC_METADATA_HELPER','DYNAMIC_DIGEST_HELPER',
                   'DYNAMIC_GRANT_HELPER','DYNAMIC_EXECUTION_HELPER'):
        if source.count("[sys.executable,'-I','-B',str("+helper+")")!=1:
            raise RuntimeError('REGISTRY_BUNDLE_WORKER_BYTECODE_WRITES_NOT_DISABLED:'+helper)
    guard=contents[GUARD].decode('utf-8')
    if 'guard.EXPECTED_NEW="'+inventory[WORKER]+'"' not in guard:
        raise RuntimeError('REGISTRY_BUNDLE_WORKER_GUARD_DIGEST_MISMATCH')
    for name in HELPERS:
        helper=contents[name].decode('utf-8')
        if 'registry_pinned_import.py' not in helper:
            raise RuntimeError('REGISTRY_BUNDLE_FENCED_IMPORT_MISSING:'+name)
        if 'registry_fence_policy.py' not in helper:
            raise RuntimeError('REGISTRY_BUNDLE_LOCK_POLICY_MISSING:'+name)
    return {'contract':'mad4b.registry.worker-bundle-preflight.v1',
            'files':inventory,'ready_for_candidate_qualification':True}

def installed_readiness(installed,source=BASE):
    """Read-only exact inventory comparison; reject extra files and hardlinks."""
    expected=preflight(source)['files']
    target=Path(installed)
    names=(*HELPERS,*DEPENDENCIES)
    rows={}
    directory_fd=None
    directory_trusted=False
    present=set()
    try:
        directory_fd=os.open(target,os.O_RDONLY|os.O_DIRECTORY|os.O_NOFOLLOW|os.O_CLOEXEC)
        directory=os.fstat(directory_fd)
        named=target.lstat()
        directory_trusted=(stat.S_ISDIR(directory.st_mode) and directory.st_uid==0
                           and not directory.st_mode&0o022
                           and (directory.st_dev,directory.st_ino)==(named.st_dev,named.st_ino))
        if directory_trusted:
            present=set(os.listdir(directory_fd))
    except OSError:
        directory_trusted=False
    try:
        for name in names:
            if not directory_trusted:
                rows[name]='MISSING_OR_SYMLINK'
                continue
            try:
                info=os.stat(name,dir_fd=directory_fd,follow_symlinks=False)
                if not stat.S_ISREG(info.st_mode):
                    rows[name]='MISSING_OR_SYMLINK'
                elif info.st_uid!=0 or info.st_mode&0o022 or info.st_nlink!=1:
                    rows[name]='UNTRUSTED_PERMISSIONS'
                else:
                    fd=os.open(name,os.O_RDONLY|os.O_NOFOLLOW|os.O_CLOEXEC,dir_fd=directory_fd)
                    try:
                        pinned=os.fstat(fd)
                        named=os.stat(name,dir_fd=directory_fd,follow_symlinks=False)
                        if (not stat.S_ISREG(pinned.st_mode) or pinned.st_nlink!=1
                            or pinned.st_uid!=0 or pinned.st_mode&0o022
                            or (pinned.st_dev,pinned.st_ino)!=(info.st_dev,info.st_ino)
                            or (named.st_dev,named.st_ino)!=(pinned.st_dev,pinned.st_ino)):
                            rows[name]='UNTRUSTED_PERMISSIONS'
                        else:
                            with os.fdopen(os.dup(fd),'rb') as stream:
                                digest=hashlib.file_digest(stream,'sha256').hexdigest()
                            rows[name]='MATCH' if digest==expected[name] else 'DIGEST_MISMATCH'
                    finally:
                        os.close(fd)
            except OSError:
                rows[name]='MISSING_OR_SYMLINK'
        if directory_trusted:
            try:
                named=target.lstat()
                directory_trusted=((directory.st_dev,directory.st_ino)==(named.st_dev,named.st_ino)
                                   and set(os.listdir(directory_fd))==present)
            except OSError:
                directory_trusted=False
    finally:
        if directory_fd is not None:os.close(directory_fd)
    unexpected=sorted(present-set(names))
    return {'contract':'mad4b.registry.worker-install-readiness.v1',
            'ready':directory_trusted and not unexpected and all(value=='MATCH' for value in rows.values()),
            'files':rows,'unexpected_files':unexpected,'directory_trusted':directory_trusted,'read_only':True}

if __name__=='__main__':
    print(json.dumps(preflight(),sort_keys=True))
