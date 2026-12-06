#!/usr/bin/env python3
"""Rehearse Linux RENAME_EXCHANGE on private copies, never on live enrollment."""
import ctypes
import errno
import importlib.util
import json
import os
from pathlib import Path
import shutil
import tempfile

FENCE_SOURCE=Path(__file__).with_name('registry_swap_fence.py')
fence_spec=importlib.util.spec_from_file_location('registry_exchange_fence',FENCE_SOURCE)
fence_module=importlib.util.module_from_spec(fence_spec)
fence_spec.loader.exec_module(fence_module)

BASE=Path(__file__).with_name('qualify_runtime_component_candidate.py')
spec=importlib.util.spec_from_file_location('registry_exchange_qualifier',BASE)
qualifier=importlib.util.module_from_spec(spec)
spec.loader.exec_module(qualifier)
AT_FDCWD=-100
RENAME_EXCHANGE=2

def exchange_at(parent_fd,first_name,second_name):
    """Atomically exchange two sibling names relative to one pinned parent."""
    libc=ctypes.CDLL(None,use_errno=True)
    func=getattr(libc,'renameat2',None)
    if func is None:raise OSError(errno.ENOSYS,'renameat2 unavailable')
    func.argtypes=(ctypes.c_int,ctypes.c_char_p,ctypes.c_int,ctypes.c_char_p,ctypes.c_uint)
    func.restype=ctypes.c_int
    if func(parent_fd,os.fsencode(first_name),parent_fd,os.fsencode(second_name),RENAME_EXCHANGE)!=0:
        code=ctypes.get_errno();raise OSError(code,os.strerror(code))

def exchange(first,second):
    libc=ctypes.CDLL(None,use_errno=True)
    func=getattr(libc,'renameat2',None)
    if func is None:
        raise OSError(errno.ENOSYS,'renameat2 unavailable')
    func.argtypes=(ctypes.c_int,ctypes.c_char_p,ctypes.c_int,ctypes.c_char_p,ctypes.c_uint)
    func.restype=ctypes.c_int
    if func(AT_FDCWD,os.fsencode(first),AT_FDCWD,os.fsencode(second),RENAME_EXCHANGE)!=0:
        code=ctypes.get_errno()
        raise OSError(code,os.strerror(code))

def rehearse(source=qualifier.parity.SOURCE,installed=qualifier.parity.INSTALLED,
             repo=qualifier.parity.REPO):
    qualification=qualifier.qualify(source,installed,repo)
    with tempfile.TemporaryDirectory(prefix='mad4b-registry-exchange-') as td:
        root=Path(td)
        active=root/'enrolled'
        staged=root/'candidate'
        shutil.copytree(installed,active,symlinks=True)
        shutil.copytree(installed,staged,symlinks=True)
        originals={name:(active/name).read_bytes() for name in qualifier.parity.COMPONENTS}
        desired={name:(source/name).read_bytes() for name in qualifier.parity.COMPONENTS}
        for name,blob in desired.items():
            (staged/name).write_bytes(blob)
        baseline=(active/'index.json').read_bytes()
        # One exclusive lease covers exchange, verification and rollback.
        # Releasing it between steps would let a new worker load the
        # candidate before rollback, creating an inconsistent generation.
        with fence_module.fence(root/'registry-swap.lock',exclusive=True):
            exchange(active,staged)
            try:
                if any((active/name).read_bytes()!=blob for name,blob in desired.items()):
                    raise ValueError('EXCHANGED_COMPONENT_MISMATCH')
                if any((staged/name).read_bytes()!=blob for name,blob in originals.items()):
                    raise ValueError('EXCHANGED_BACKUP_MISMATCH')
            finally:
                # Always attempt rollback while still holding the fence.
                exchange(active,staged)
            if any((active/name).read_bytes()!=blob for name,blob in originals.items()):
                raise ValueError('ROLLBACK_COMPONENT_MISMATCH')
            if (active/'index.json').read_bytes()!=baseline:
                raise ValueError('ROLLBACK_INDEX_MISMATCH')
        if any((installed/name).read_bytes()!=blob for name,blob in originals.items()):
            raise ValueError('LIVE_COMPONENT_CHANGED')
    return {'state':'ISOLATED_DIRECTORY_EXCHANGE_REHEARSAL_PASSED',
            'provider_count':qualification['candidate_provider_count'],
            'plan_discovery_count':qualification['plan_discovery_count'],
            'exchange_and_rollback_verified':True,'live_mutated':False,
            'deployment_authorized':False,
            'reader_lifecycle_compatibility_verified':False}

if __name__=='__main__':
    print(json.dumps(rehearse(),sort_keys=True))
